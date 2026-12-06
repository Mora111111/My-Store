<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

final class StoreBackupFile {
    private mixed $handle;

    public function __construct(string $path, private bool $gzip) {
        $this->handle = $gzip ? @gzopen($path, 'wb6') : @fopen($path, 'wb');
        if ($this->handle === false) {
            throw new RuntimeException('Could not open the temporary backup file.');
        }
    }

    public function write(string $data): void {
        $length = strlen($data);
        for ($offset = 0; $offset < $length; $offset += $written) {
            $part = $offset === 0 ? $data : substr($data, $offset);
            $written = $this->gzip ? @gzwrite($this->handle, $part) : @fwrite($this->handle, $part);
            if ($written === false || $written === 0) {
                throw new RuntimeException('Could not write the backup. Check available disk space.');
            }
        }
    }

    public function close(): void {
        if (!is_resource($this->handle)) {
            return;
        }
        $closed = $this->gzip ? @gzclose($this->handle) : @fclose($this->handle);
        $this->handle = null;
        if (!$closed) {
            throw new RuntimeException('Could not finish writing the backup file.');
        }
    }
}

function backupOptions(array $args): array {
    $options = [];
    foreach ($args as $arg) {
        if (!preg_match('/^--(output-dir|keep|gzip)=(.+)$/sD', $arg, $match) || isset($options[$match[1]])) {
            throw new InvalidArgumentException('Use --help for the supported backup options.');
        }
        $options[$match[1]] = $match[2];
    }

    $keep = filter_var($options['keep'] ?? '14', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 365]]);
    if ($keep === false) {
        throw new InvalidArgumentException('--keep must be an integer from 1 to 365.');
    }
    $gzip = !isset($options['gzip']) || $options['gzip'] === 'true';
    if (isset($options['gzip']) && !in_array($options['gzip'], ['true', 'false'], true)) {
        throw new InvalidArgumentException('Use --gzip=true or --gzip=false.');
    }

    return [$options['output-dir'] ?? null, $keep, $gzip && function_exists('gzopen')];
}

function backupPath(string $path): string {
    $windows = DIRECTORY_SEPARATOR === '\\';
    $path = $windows ? str_replace('\\', '/', $path) : $path;
    if ($path === '' || str_starts_with($path, '//') || preg_match('/[\x00-\x1f\x7f\\\\]/', $path)) {
        throw new InvalidArgumentException('Invalid backup path.');
    }
    if ($windows ? !preg_match('~^[A-Za-z]:/~', $path) : !str_starts_with($path, '/')) {
        $path = str_replace('\\', '/', getcwd()) . '/' . $path;
    }
    $prefix = $windows ? substr($path, 0, 3) : '/';
    $current = rtrim($prefix, '/');
    foreach (explode('/', substr($path, strlen($prefix))) as $segment) {
        if ($segment === '' || $segment === '.') {
            continue;
        }
        if ($segment === '..' || str_contains($segment, ':') || ($windows && rtrim($segment, '. ') !== $segment)) {
            throw new InvalidArgumentException('Invalid backup path segment.');
        }
        $current .= '/' . $segment;
        if (is_link($current)) {
            throw new InvalidArgumentException('Backup paths must not traverse symbolic links.');
        }
        $actual = file_exists($current) ? realpath($current) : $current;
        if ($actual === false || !backupPathEquals(str_replace('\\', '/', $actual), $current)) {
            throw new InvalidArgumentException('Backup paths must resolve without filesystem redirects.');
        }
    }
    return $current !== rtrim($prefix, '/') ? $current : $prefix;
}

function backupPathEquals(string $left, string $right): bool {
    return DIRECTORY_SEPARATOR === '\\' ? strcasecmp($left, $right) === 0 : $left === $right;
}

function backupPathWithin(string $path, string $root): bool {
    $root = rtrim($root, '/');
    return backupPathEquals($path, $root) || backupPathEquals(substr($path, 0, strlen($root) + 1), $root . '/');
}

function backupDirectory(?string $requested, string $root): string {
    $configured = getenv('BACKUP_DIR');
    if ($configured === false) {
        $configured = $_ENV['BACKUP_DIR'] ?? '';
    }
    $root = backupPath($root);
    $privateStorage = $root . '/storage/backups';
    $mount = '/var/backups/store';
    $default = is_dir($mount) && is_writable($mount) ? $mount : $privateStorage;
    $destination = backupPath($requested ?? ($configured !== '' ? $configured : $default));
    $protected = backupPathWithin($destination, $privateStorage);
    if (backupPathWithin($destination, $root) && !$protected) {
        throw new InvalidArgumentException('Backup destination is inside the served document root.');
    }

    $approved = $protected || (DIRECTORY_SEPARATOR !== '\\' && backupPathWithin($destination, $mount));
    foreach (explode(PATH_SEPARATOR, BACKUP_ALLOWED_ROOTS) as $allowed) {
        if (trim($allowed) === '') {
            continue;
        }
        $allowed = backupPath(trim($allowed));
        if (!preg_match('~^(?:[A-Za-z]:)?/$~', $allowed) && backupPathWithin($destination, $allowed)) {
            $approved = true;
        }
    }
    if (!$approved) {
        throw new InvalidArgumentException('Backup destination is outside the approved backup roots.');
    }
    if ((!is_dir($destination) && !@mkdir($destination, 0700, true) && !is_dir($destination))
        || !backupPathEquals(backupPath($destination), $destination) || !is_writable($destination)) {
        throw new RuntimeException('The backup directory is unavailable or unwritable.');
    }
    restrictBackupMode($destination, 0700);
    return $destination;
}

function restrictBackupMode(string $path, int $mode): void {
    if (DIRECTORY_SEPARATOR !== '\\' && !@chmod($path, $mode)) {
        throw new RuntimeException('Could not restrict backup filesystem permissions.');
    }
}

function backupIdentifier(string $value): string {
    return '`' . str_replace('`', '``', $value) . '`';
}

function backupLiteral(mixed $value, bool $binary): string {
    if ($value === null) {
        return 'NULL';
    }

    $value = (string)$value;
    if ($binary) {
        return "X'" . bin2hex($value) . "'";
    }

    if (preg_match('/[\x00-\x1f\x7f\\\\]/', $value)) {
        return "CONVERT(X'" . bin2hex($value) . "' USING utf8mb4)";
    }
    return "'" . str_replace("'", "''", $value) . "'";
}

function backupRows(PDO $db, string $table, array $columns, array $large, array $key): Generator {
    if (!$large) {
        $stmt = $db->query('SELECT ' . implode(', ', $columns) . ' FROM ' . $table);
        try {
            while (($row = $stmt->fetch()) !== false) {
                yield $row;
            }
        } finally {
            $stmt->closeCursor();
        }
        return;
    }

    $selected = [];
    foreach ($columns as $name => $quoted) {
        $selected[] = isset($large[$name]) ? 'OCTET_LENGTH(' . $large[$name] . ') AS ' . $quoted : $quoted;
    }

    $keys = implode(', ', $key);
    $sql = 'SELECT ' . implode(', ', $selected) . ' FROM ' . $table;
    $sort = ' ORDER BY ' . $keys . ' LIMIT 32';
    $placeholders = implode(', ', array_fill(0, count($key), '?'));
    $after = count($key) === 1 ? $keys . ' > ?' : '(' . $keys . ') > (' . $placeholders . ')';
    $next = $db->prepare($sql . ' WHERE ' . $after . $sort);
    $stmt = $db->query($sql . $sort);
    do {
        $page = $stmt->fetchAll();
        $stmt->closeCursor();
        foreach ($page as $row) {
            yield $row;
        }
        if (count($page) < 32) {
            break;
        }
        $next->execute(array_map(static fn(string $column): mixed => $row[$column], array_keys($key)));
        $stmt = $next;
    } while (true);
}

function backupLargeValue(StoreBackupFile $file, PDOStatement $reader, int $length, array $keyValues, bool $binary): void {
    $file->write($binary ? "X'" : "CONVERT(X'");
    $chunkSize = 65536;
    for ($offset = 1; $offset <= $length; $offset += $chunkSize) {
        $reader->execute([$offset, $chunkSize, ...$keyValues]);
        $bytes = $reader->fetchColumn();
        $reader->closeCursor();
        if (!is_string($bytes) || strlen($bytes) !== min($chunkSize, $length - $offset + 1)) {
            throw new RuntimeException('A large value changed or could not be read in full.');
        }
        $file->write(bin2hex($bytes));
    }
    $file->write($binary ? "'" : "' USING utf8mb4)");
}

function backupTable(PDO $db, StoreBackupFile $file, string $name): void {
    $table = backupIdentifier($name);
    $definition = $db->query('SHOW CREATE TABLE ' . $table);
    $ddl = $definition->fetch(PDO::FETCH_NUM);
    $definition->closeCursor();
    if (!isset($ddl[1]) || !is_string($ddl[1])) {
        throw new RuntimeException('Could not read a table definition.');
    }
    $file->write(rtrim($ddl[1], ";\r\n") . ";\n\n");

    if (in_array($name, ['online_users', 'password_reset_tokens', 'password_reset_requests'], true)) {
        return;
    }
    $metadata = $db->query('SHOW FULL COLUMNS FROM ' . $table)->fetchAll();
    $columns = $binary = $large = $key = [];
    foreach ($metadata as $column) {
        if (preg_match('/\b(?:VIRTUAL|STORED|PERSISTENT)\s+GENERATED\b/i', $column['Extra'])) {
            continue;
        }

        $field = $column['Field'];
        $quoted = $columns[$field] = backupIdentifier($field);
        $type = strtolower($column['Type']);
        $blob = preg_match('/^(?:tiny|medium|long)?blob\b/', $type) === 1;
        $binary[$field] = $blob || preg_match('/^(?:var)?binary\b/', $type) === 1;
        if ($column['Key'] === 'PRI') {
            $key[$field] = $quoted;
        } elseif ($blob || preg_match('/^(?:medium|long)text\b/', $type)) {
            $large[$field] = $blob ? $quoted : 'CAST(CONVERT(' . $quoted . ' USING utf8mb4) AS BINARY)';
        }
    }

    if ($large && !$key) {
        throw new RuntimeException('A table with a large-value column has no primary key for streaming.');
    }

    $readers = [];
    $where = implode(' AND ', array_map(static fn(string $col): string => $col . ' = ?', $key));
    foreach ($large as $field => $expression) {
        $readers[$field] = $db->prepare("SELECT SUBSTRING($expression, ?, ?) FROM $table WHERE $where");
    }

    $insert = 'INSERT INTO ' . $table . ' (' . implode(', ', $columns) . ") VALUES\n";
    $rowsInBatch = 0;
    $batchBytes = 0;
    foreach (backupRows($db, $table, $columns, $large, $key) as $row) {
        if ($large) {
            $file->write($insert . '(');
            $keyValues = array_map(static fn(string $column): mixed => $row[$column], array_keys($key));
            $separator = '';
            foreach ($columns as $field => $quoted) {
                $file->write($separator);
                if (isset($readers[$field]) && $row[$field] !== null) {
                    backupLargeValue($file, $readers[$field], (int)$row[$field], $keyValues, $binary[$field]);
                } else {
                    $file->write(backupLiteral($row[$field], $binary[$field]));
                }
                $separator = ', ';
            }
            $file->write(");\n");
            continue;
        }

        $literals = [];
        foreach ($columns as $field => $quoted) {
            $literals[] = backupLiteral($row[$field], $binary[$field]);
        }
        $tuple = '(' . implode(', ', $literals) . ')';
        $bytes = strlen($tuple);
        if ($rowsInBatch > 0 && ($rowsInBatch >= 100 || $batchBytes + $bytes > 262144)) {
            $file->write(";\n");
            $rowsInBatch = $batchBytes = 0;
        }
        $file->write(($rowsInBatch === 0 ? $insert : ",\n") . $tuple);
        $rowsInBatch++;
        $batchBytes += $bytes;
    }

    if ($rowsInBatch > 0) {
        $file->write(";\n");
    }
    $file->write("\n");
}

function exportStoreBackup(PDO $db, StoreBackupFile $file): int {
    $db->exec("SET time_zone = '+00:00'");
    $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $db->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
    try {
        $tables = $db->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
        sort($tables, SORT_STRING);
        $db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        $file->write("SET NAMES utf8mb4;\nSET time_zone = '+00:00';\nSET FOREIGN_KEY_CHECKS=0;\n\n");
        foreach ($tables as $table) {
            backupTable($db, $file, $table);
        }
        $file->write("SET FOREIGN_KEY_CHECKS=1;\n");
        $db->commit();
        return count($tables);
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}

function pruneStoreBackups(string $directory, string $prefix, int $keep): int {
    $files = [];
    $pattern = '/^' . preg_quote($prefix, '/') . '[0-9]{8}T[0-9]{12}Z-[a-f0-9]{12}\.sql(?:\.gz)?$/D';
    foreach (new FilesystemIterator($directory) as $entry) {
        if ($entry->isFile() && !$entry->isLink() && preg_match($pattern, $entry->getFilename())) {
            $files[$entry->getFilename()] = $entry->getPathname();
        }
    }
    krsort($files, SORT_STRING);

    $pruned = 0;
    foreach (array_slice($files, $keep) as $old) {
        if (!@unlink($old)) {
            throw new RuntimeException('The new backup was saved, but an older backup could not be pruned.');
        }
        $pruned++;
    }
    return $pruned;
}

if (array_slice($argv, 1) === ['--help']) {
    echo <<<'USAGE'
Usage: php scripts/backup_db.php [options]

  --output-dir=PATH  Override BACKUP_DIR or the default backup directory
  --keep=COUNT       Retain 1 to 365 backups for this database (default 14)
  --gzip=true|false  Compress with zlib when available (default true)
  --help             Show this help

The default directory is /var/backups/store when writable, otherwise storage/backups.
Additional outside-root destinations require BACKUP_ALLOWED_ROOTS.

USAGE;
    exit(0);
}

$exitCode = 0;
$file = $lock = $temporary = null;
$previousUmask = umask(0077);
try {
    [$output, $keep, $gzip] = backupOptions(array_slice($argv, 1));
    $root = dirname(__DIR__);
    require $root . '/config.php';
    if (DB_NAME === '') {
        throw new InvalidArgumentException('Set DB_NAME to the database to back up.');
    }
    $directory = backupDirectory($output, $root);
    $prefix = 'store-backup-' . substr(hash('sha256', DB_HOST . "\0" . DB_PORT . "\0" . DB_NAME), 0, 12) . '-';
    $lockPath = $directory . DIRECTORY_SEPARATOR . '.' . $prefix . 'lock';
    if (is_link($lockPath) || (file_exists($lockPath) && !is_file($lockPath))) {
        throw new RuntimeException('The backup lock path is invalid.');
    }
    $lock = @fopen($lockPath, 'c+b');
    if ($lock === false || !flock($lock, LOCK_EX)) {
        throw new RuntimeException('Could not lock the backup directory for this database.');
    }

    restrictBackupMode($lockPath, 0600);

    $stamp = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Ymd\THisu\Z');
    $filename = $prefix . $stamp . '-' . bin2hex(random_bytes(6)) . ($gzip ? '.sql.gz' : '.sql');
    $destination = $directory . DIRECTORY_SEPARATOR . $filename;
    $temporary = $directory . DIRECTORY_SEPARATOR . '.' . $filename . '.tmp';
    $reservation = @fopen($temporary, 'x+b');
    if ($reservation === false) {
        $temporary = null;
        throw new RuntimeException('Could not reserve a private temporary file.');
    }
    fclose($reservation);
    restrictBackupMode($temporary, 0600);

    $file = new StoreBackupFile($temporary, $gzip);
    require $root . '/core/Database.php';
    $tables = exportStoreBackup(Database::getInstance()->getConnection(), $file);
    $file->close();
    $size = @filesize($temporary);
    if ($size === false || $size === 0 || !@rename($temporary, $destination)) {
        throw new RuntimeException('Could not publish the completed backup.');
    }
    $temporary = null;
    $pruned = pruneStoreBackups($directory, $prefix, $keep);
    printf("%s | %d bytes | %d tables | %d pruned\n", $filename, $size, $tables, $pruned);
} catch (Throwable $e) {
    $message = $e instanceof PDOException ? 'Database backup failed. Check database access and server logs.' : $e->getMessage();
    fwrite(STDERR, $message . PHP_EOL);
    $exitCode = 1;
} finally {
    if ($file instanceof StoreBackupFile) {
        try {
            $file->close();
        } catch (Throwable $e) {
            $exitCode = 1;
        }
    }
    if ($temporary !== null) {
        @unlink($temporary);
    }
    if (is_resource($lock)) {
        fclose($lock);
    }
    umask($previousUmask);
}
exit($exitCode);
