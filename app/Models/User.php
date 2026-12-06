<?php
class User {
    private const ENABLED_ADMINS = "role = 'admin' AND is_banned = 0";
    private PDO $db;
    private static bool $securitySchemaReady = false;

    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
        self::ensureSecuritySchema($this->db);
    }

    public static function ensureSecuritySchema(PDO $db): void {
        if (self::$securitySchemaReady) {
            return;
        }

        Schema::columns($db, 'elogin', Schema::userSecurityColumns());
        if (!$db->query("SHOW INDEX FROM elogin WHERE Key_name = 'uniq_elogin_google_subject'")->fetchColumn()) {
            Schema::add($db, 'ALTER TABLE elogin ADD UNIQUE KEY uniq_elogin_google_subject (google_subject)', 1061);
        }
        self::$securitySchemaReady = true;
    }
    public function findByEmail(string $email) {
        $stmt = $this->db->prepare("SELECT * FROM elogin WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        return $stmt->fetch();
    }

    public function searchByNameOrEmail(string $keyword): array {
        $words = array_filter(explode(' ', trim($keyword)));
        
        if (empty($words)) {
            return $this->getAll();
        }
        
        $conditions = [];
        $params = [];
        
        foreach ($words as $word) {
            $conditions[] = "(name LIKE ? OR email LIKE ?)";
            $params[] = '%' . $word . '%';
            $params[] = '%' . $word . '%';
        }
        
        $sql = "SELECT * FROM elogin WHERE " . implode(' AND ', $conditions) . " ORDER BY id DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function create(array $data): int|false {
        $name = htmlspecialchars($data['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $role = $data['role'] ?? 'user';
        if (!in_array($role, ['admin', 'user'], true)) {
            return false;
        }

        $permissions = $data['admin_permissions'] ?? null;
        if ($permissions !== null) {
            if ($role !== 'admin' || !Plan::hasFeature('staff_permissions')) {
                throw new DomainException('staff_feature_locked');
            }
            if (AdminAccess::isOwnerEmail($data['email'])) {
                throw new DomainException('staff_owner_protected');
            }
            $permissions = json_encode(AdminAccess::sanitizePermissions($permissions), JSON_THROW_ON_ERROR);
        }

        $insert = function () use ($data, $name, $role, $permissions): int|false {
            $branch = $permissions === null ? null : (new Branch($this->db))->assignment($data['branch_id'] ?? null, true);
            $stmt = $this->db->prepare("INSERT INTO elogin (name, full_name, email, password, role, google_subject, admin_permissions, branch_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            return $stmt->execute([
                $name,
                $name,
                $data['email'],
                password_hash($data['password'], PASSWORD_DEFAULT),
                $role,
                $data['google_subject'] ?? null,
                $permissions,
                $branch
            ]) ? (int)$this->db->lastInsertId() : false;
        };
        if ($role !== 'admin') {
            return $insert();
        }

        return $this->withAdminTransaction(true, static function (array $enabled) use ($insert): int|false {
            Plan::requireCapacity('admins', count($enabled));
            return $insert();
        });
    }

    public function findByGoogleSubject(string $subject): array|false {
        $stmt = $this->db->prepare("SELECT * FROM elogin WHERE google_subject = ? LIMIT 1");
        $stmt->execute([$subject]);
        return $stmt->fetch();
    }

    public function linkGoogle(int $id, string $subject, int $sessionVersion): bool {
        $stmt = $this->db->prepare("UPDATE elogin SET google_subject = ? WHERE id = ? AND session_version = ? AND is_banned = 0 AND google_subject IS NULL");
        $stmt->execute([$subject, $id, $sessionVersion]);
        return $stmt->rowCount() === 1;
    }

    public function verifyEmail(int $id, string $email, int $sessionVersion): bool {
        $stmt = $this->db->prepare("UPDATE elogin SET email_verified_at = UTC_TIMESTAMP()
            WHERE id = ? AND email = ? AND session_version = ? AND is_banned = 0 AND role = 'user' AND email_verified_at IS NULL");
        $stmt->execute([$id, $email, $sessionVersion]);
        return $stmt->rowCount() === 1;
    }

    public function countAll(): int {
        return (int)$this->db->query("SELECT COUNT(*) FROM elogin")->fetchColumn();
    }

    public function countEnabledAdmins(): int {
        return (int)$this->db->query('SELECT COUNT(*) FROM elogin WHERE ' . self::ENABLED_ADMINS)->fetchColumn();
    }

    public function getAll(): array {
        $stmt = $this->db->query("SELECT * FROM elogin ORDER BY id DESC");
        return $stmt->fetchAll();
    }

    public function toggleBan(int $id, int $status): bool {
        return $this->changeAvailability($id, $status !== 0,
            'UPDATE elogin SET is_banned = ?, session_version = session_version + 1 WHERE id = ? AND is_banned <> ?',
            [$status, $id, $status], 'unban');
    }

    public function delete(int $id): bool {
        return $this->changeAvailability($id, true, 'DELETE FROM elogin WHERE id = ?', [$id]);
    }

    public function findById(int $id) {
        $stmt = $this->db->prepare("SELECT * FROM elogin WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    public function updateProfile(int $id, array $data): bool {
        $stmt = $this->db->prepare("UPDATE elogin SET name = ? WHERE id = ?");
        return $stmt->execute([$data['name'], $id]);
    }

    public function updatePassword(int $id, string $hashedPassword, int $sessionVersion): bool {
        $stmt = $this->db->prepare("UPDATE elogin SET password = ?, session_version = session_version + 1 WHERE id = ? AND session_version = ? AND is_banned = 0");
        $stmt->execute([$hashedPassword, $id, $sessionVersion]);
        return $stmt->rowCount() === 1;
    }

    public function updateRole(int $id, string $role): bool {
        if (!in_array($role, ['admin', 'user'], true)) {
            return false;
        }
        return $this->changeAvailability($id, $role !== 'admin',
            'UPDATE elogin SET role = ?, admin_permissions = NULL, branch_id = NULL, session_version = session_version + 1 WHERE id = ? AND role <> ?',
            [$role, $id, $role], 'promote');
    }

    public function updatePermissions(int $id, ?array $permissions, ?int $branch = null, bool $preserveBranch = false): bool {
        if (!Plan::hasFeature('staff_permissions')) {
            throw new DomainException('staff_feature_locked');
        }
        $stored = $permissions === null ? null : json_encode(AdminAccess::sanitizePermissions($permissions), JSON_THROW_ON_ERROR);
        $preserveBranch = $stored !== null && ($preserveBranch || !Plan::hasFeature('multi_branch'));
        return $this->changeAvailability($id, $permissions !== null,
            "UPDATE elogin SET admin_permissions = ?, branch_id = CASE WHEN ? = 1 THEN branch_id ELSE ? END WHERE id = ? AND role = 'admin'",
            [$stored, (int)$preserveBranch, $stored === null ? null : $branch, $id], 'permissions');
    }

    private function changeAvailability(int $id, bool $removesAdmin, string $sql, array $values, string $operation = ''): bool {
        $canAddAdmin = !$removesAdmin && in_array($operation, ['promote', 'unban'], true);
        return $this->withAdminTransaction($canAddAdmin, function (array $enabled) use ($id, $removesAdmin, $sql, $values, $operation, $canAddAdmin): bool {
            $user = $enabled[$id] ?? null;
            if ($user === null) {
                $target = $this->db->prepare('SELECT id, email, role, is_banned, admin_permissions FROM elogin WHERE id = ? FOR UPDATE');
                $target->execute([$id]);
                $user = $target->fetch();
            }
            if (!$user || ($operation === 'permissions' && $user['role'] !== 'admin')) {
                return false;
            }
            if ($operation === 'permissions') {
                (new Branch($this->db))->assignment($values[2], true);
            }
            if ($removesAdmin && AdminAccess::isOwnerEmail($user['email'])) {
                throw new DomainException('staff_owner_protected');
            }
            if ($removesAdmin && AdminAccess::isFullAdmin($user)
                && count(array_filter($enabled, AdminAccess::isFullAdmin(...))) === 1) {
                throw new DomainException('admin_last_enabled_required');
            }
            if ($canAddAdmin && match ($operation) {
                'promote' => $user['role'] !== 'admin' && (int)$user['is_banned'] === 0,
                'unban' => $user['role'] === 'admin' && (int)$user['is_banned'] !== 0,
            }) {
                Plan::requireCapacity('admins', count($enabled));
            }
            $stmt = $this->db->prepare($sql);
            $stmt->execute($values);
            return $stmt->rowCount() === 1 || $operation === 'permissions';
        });
    }

    private function withAdminTransaction(bool $canAddAdmin, callable $change): int|bool {
        $apply = function () use ($change): int|bool {
            $this->db->beginTransaction();
            try {
                (new Branch($this->db))->active(true);
                $admins = $this->db->query('SELECT id, email, role, is_banned, admin_permissions, session_version FROM elogin WHERE '
                    . self::ENABLED_ADMINS . ' ORDER BY id FOR UPDATE')
                    ->fetchAll();
                $enabled = array_column($admins, null, 'id');
                $actor = (int)Session::get('user_id');
                if ($actor > 0 && (!AdminAccess::isFullAdmin($enabled[$actor] ?? [])
                    || (int)$enabled[$actor]['session_version'] !== Session::get('user_session_version'))) {
                    throw new DomainException('staff_forbidden_message');
                }
                $saved = $change($enabled);
                $this->db->commit();
                return $saved;
            } catch (Throwable $error) {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                throw $error;
            }
        };

        return $canAddAdmin ? Plan::withQuotaLock($this->db, 'admins', $apply) : $apply();
    }
}
