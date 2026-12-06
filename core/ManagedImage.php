<?php

final class ManagedImage {
    public const MAX_BYTES = 5242880;
    public const BRAND_EXTENSIONS = ['png', 'jpg', 'jpeg', 'webp'];
    private const FORMATS = [
        'jpg' => ['image/jpeg', IMAGETYPE_JPEG],
        'jpeg' => ['image/jpeg', IMAGETYPE_JPEG],
        'png' => ['image/png', IMAGETYPE_PNG],
        'gif' => ['image/gif', IMAGETYPE_GIF],
        'webp' => ['image/webp', IMAGETYPE_WEBP],
        'ico' => ['image/x-icon', IMAGETYPE_ICO],
    ];

    public static function path(mixed $relative, bool $brand = false, bool $createDirectory = false): ?string {
        $prefix = $brand ? 'uploads/brands/' : 'uploads/';
        $extensions = $brand ? self::BRAND_EXTENSIONS : array_keys(self::FORMATS);
        if (!is_string($relative) || !preg_match('~^' . $prefix . '[a-z0-9_][a-z0-9_-]{0,150}\.(' . implode('|', $extensions) . ')$~iD', $relative)) {
            return null;
        }
        $directory = self::directory($brand, $createDirectory);
        if ($directory === null) {
            return null;
        }
        $target = $directory . DIRECTORY_SEPARATOR . basename($relative);
        if (is_link($target) || (file_exists($target) && (!is_file($target) || realpath($target) !== $target))) {
            return null;
        }
        return $target;
    }

    private static function directory(bool $brand, bool $create = false): ?string {
        $root = realpath(ROOT_DIR);
        $directory = $root === false ? false : $root . DIRECTORY_SEPARATOR . 'uploads';
        if ($directory === false || is_link($directory) || !is_dir($directory) || realpath($directory) !== $directory) {
            return null;
        }
        if ($brand) {
            $directory .= DIRECTORY_SEPARATOR . 'brands';
            if ($create && !is_link($directory) && !is_dir($directory)) {
                @mkdir($directory, 0755);
            }
        }
        return !is_link($directory) && is_dir($directory) && realpath($directory) === $directory ? $directory : null;
    }

    public static function store(array $image, bool $brand = false): ?string {
        if (self::directory($brand, true) === null) {
            return null;
        }
        $relative = ($brand ? 'uploads/brands/' : 'uploads/') . bin2hex(random_bytes(20)) . '.' . $image['extension'];
        return self::write($relative, $image['bytes'], $brand) ? $relative : null;
    }

    public static function write(string $relative, string $bytes, bool $brand = false): bool {
        $target = self::path($relative, $brand);
        if ($target === null || ($file = @fopen($target, 'xb')) === false) {
            return false;
        }
        $written = fwrite($file, $bytes);
        fclose($file);
        if ($written !== strlen($bytes)) {
            unlink($target);
            return false;
        }
        return true;
    }

    public static function backUp(PDO $db, string $relative, string $mime, string $bytes): void {
        $db->prepare("INSERT INTO uploaded_files (file_path, mime_type, file_data) VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE mime_type = VALUES(mime_type), file_data = VALUES(file_data)")
            ->execute([$relative, $mime, $bytes]);
    }

    public static function deleteBackup(PDO $db, string $relative): void {
        $db->prepare('DELETE FROM uploaded_files WHERE file_path = ?')->execute([$relative]);
    }

    public static function readUpload(string $field, bool $allowIco = false, bool $brand = false): ?array {
        $file = $_FILES[$field] ?? null;
        if (!is_array($file) || ($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($file['name'] ?? null)
            || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) {
            return null;
        }
        $size = filesize($file['tmp_name']);
        if ($size === false || $size < 1 || $size > self::MAX_BYTES) {
            return null;
        }
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $bytes = file_get_contents($file['tmp_name'], false, null, 0, self::MAX_BYTES + 1);
        if (!is_string($bytes) || ($brand && !self::isBrandRaster($bytes, $extension))) {
            return null;
        }
        $image = self::normalize($bytes, $extension, $allowIco);
        return $image === null ? null : $image + ['extension' => $extension];
    }

    private static function isBrandRaster(string $bytes, string $extension): bool {
        if (!in_array($extension, self::BRAND_EXTENSIONS, true) || strlen($bytes) < 16 || strlen($bytes) > self::MAX_BYTES
            || preg_match('~<\?php\b|<\?=[^\x00]{1,1024}\?>|<!doctype\s+html\b|<\s*(?:html|head|body|script|svg|iframe)\b~i', $bytes)) {
            return false;
        }
        return match ($extension) {
            'png' => self::completePng($bytes),
            'jpg', 'jpeg' => self::completeJpeg($bytes),
            'webp' => unpack('V', substr($bytes, 4, 4))[1] === strlen($bytes) - 8,
        };
    }

    private static function completePng(string $bytes): bool {
        $length = strlen($bytes);
        for ($offset = 8; $offset + 12 <= $length;) {
            $size = unpack('N', substr($bytes, $offset, 4))[1];
            if (substr($bytes, $offset + 4, 4) === 'IEND') {
                return $offset + 12 === $length && $size === 0;
            }
            $offset += 12 + $size;
        }
        return false;
    }

    private static function completeJpeg(string $bytes): bool {
        $length = strlen($bytes);
        $scan = false;
        $offset = 2;
        while ($offset < $length) {
            $marker = $scan ? strpos($bytes, "\xff", $offset) : $offset;
            if ($marker === false || $bytes[$marker] !== "\xff") {
                return false;
            }
            $offset = $marker + strspn($bytes, "\xff", $marker);
            if ($offset === $length) {
                return false;
            }
            $type = ord($bytes[$offset++]);
            if ($scan && ($type === 0 || ($type >= 0xd0 && $type <= 0xd7))) {
                continue;
            }
            if ($type === 0xd9) {
                return $offset === $length;
            }
            if ($offset + 2 > $length) {
                return false;
            }
            $size = unpack('n', substr($bytes, $offset, 2))[1];
            if ($size < 2 || $offset + $size > $length) {
                return false;
            }
            $offset += $size;
            $scan = $type === 0xda;
        }
        return false;
    }

    public static function isRasterFile(string $path): bool {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (!isset(self::FORMATS[$extension]) || !is_readable($path)) {
            return false;
        }
        [$mime, $type] = self::FORMATS[$extension];
        $actual = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        return ($actual === $mime || ($extension === 'ico' && $actual === 'image/vnd.microsoft.icon'))
            && (@getimagesize($path)[2] ?? null) === $type;
    }

    public static function normalize(string $bytes, string $extension, bool $allowIco = false): ?array {
        if (!isset(self::FORMATS[$extension]) || ($extension === 'ico' && !$allowIco)
            || strlen($bytes) < 16 || strlen($bytes) > self::MAX_BYTES) {
            return null;
        }
        [$mime, $type] = self::FORMATS[$extension];
        $actual = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if ($actual !== $mime && !($extension === 'ico' && $actual === 'image/vnd.microsoft.icon')) {
            return null;
        }
        $size = @getimagesizefromstring($bytes);
        if (!$size || $size[2] !== $type || $size[0] < 1 || $size[1] < 1 || $size[0] > 4096 || $size[1] > 4096
            || $size[0] * $size[1] > 8000000) {
            return null;
        }
        if ($extension === 'ico') {
            $clean = self::boundedIcon($bytes);
        } else {
            $image = function_exists('imagecreatefromstring') ? @imagecreatefromstring($bytes) : false;
            if (!$image) {
                return null;
            }
            if ($extension === 'gif') {
                $clean = self::boundedGif($bytes);
            } else {
                imagealphablending($image, false);
                imagesavealpha($image, true);
                ob_start();
                $written = match ($extension) {
                    'jpg', 'jpeg' => imagejpeg($image, null, 90),
                    'png' => imagepng($image, null, 6),
                    'webp' => imagewebp($image, null, 88),
                };
                $buffer = ob_get_clean();
                $clean = $written ? $buffer : null;
            }
        }
        return is_string($clean) && strlen($clean) <= self::MAX_BYTES ? ['mime' => $mime, 'bytes' => $clean] : null;
    }

    private static function boundedIcon(string $bytes): ?string {
        $count = unpack('v', substr($bytes, 4, 2))[1];
        $end = 6 + 16 * $count;
        if (substr($bytes, 0, 4) !== "\x00\x00\x01\x00" || $count < 1 || $count > 16 || $end > strlen($bytes)) {
            return null;
        }
        $max = $end;
        for ($index = 0; $index < $count; $index++) {
            $entry = unpack('Cwidth/Cheight/x6/Vlength/Voffset', substr($bytes, 6 + $index * 16, 16));
            $width = $entry['width'] ?: 256;
            $height = $entry['height'] ?: 256;
            if ($entry['offset'] < $end || $entry['length'] < 16 || $entry['offset'] + $entry['length'] > strlen($bytes)) {
                return null;
            }
            $frame = substr($bytes, $entry['offset'], $entry['length']);
            if (str_starts_with($frame, "\x89PNG\r\n\x1a\n")) {
                $size = @getimagesizefromstring($frame);
                if (!$size || $size[0] !== $width || $size[1] !== $height || !function_exists('imagecreatefromstring')
                    || !@imagecreatefromstring($frame)) {
                    return null;
                }
            } elseif (!self::validIconBitmap($frame, $width, $height)) {
                return null;
            }
            $max = max($max, $entry['offset'] + $entry['length']);
        }
        return substr($bytes, 0, $max);
    }

    private static function validIconBitmap(string $frame, int $width, int $height): bool {
        if (strlen($frame) < 40) {
            return false;
        }
        $format = unpack('Vheader/Vwidth/Vheight/vplanes/vdepth/Vcompression', substr($frame, 0, 20));
        if (!in_array($format['header'], [40, 52, 56, 108, 124], true) || $format['width'] !== $width
            || $format['height'] !== 2 * $height || $format['planes'] !== 1
            || !in_array($format['depth'], [1, 4, 8, 16, 24, 32], true)
            || ($format['compression'] !== 0 && !($format['compression'] === 3 && in_array($format['depth'], [16, 32], true)))) {
            return false;
        }
        $rowBytes = intdiv($width * $format['depth'] + 31, 32) * 4;
        return strlen($frame) >= $format['header'] + $rowBytes * $height;
    }

    private static function boundedGif(string $bytes): ?string {
        $length = strlen($bytes);
        $flags = ord($bytes[10]);
        $offset = 13 + (($flags & 128) ? 3 * (2 << ($flags & 7)) : 0);
        $frames = 0;
        $pixels = 0;
        while ($offset < $length) {
            $tag = ord($bytes[$offset++]);
            if ($tag === 59) {
                return $frames > 0 ? substr($bytes, 0, $offset) : null;
            }
            if ($tag === 44 && $offset + 9 < $length) {
                if (++$frames > 200) {
                    return null;
                }
                $frame = unpack('vx/vy/vwidth/vheight/Cflags', substr($bytes, $offset, 9));
                $pixels += $frame['width'] * $frame['height'];
                if ($frame['width'] < 1 || $frame['height'] < 1 || $frame['width'] > 4096 || $frame['height'] > 4096
                    || $frame['width'] * $frame['height'] > 8000000 || $pixels > 64000000) {
                    return null;
                }
                $offset += 10 + (($frame['flags'] & 128) ? 3 * (2 << ($frame['flags'] & 7)) : 0);
            } elseif ($tag === 33 && $offset < $length) {
                $offset++;
            } else {
                return null;
            }
            while ($offset < $length && ($block = ord($bytes[$offset++])) !== 0) {
                $offset += $block;
            }
        }
        return null;
    }
}
