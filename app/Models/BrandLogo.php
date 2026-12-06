<?php

final class BrandLogo {
    public const LIMIT = 12;
    public const NAME_LENGTH = 120;
    private PDO $db;

    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
    }

    public function all(): array {
        $logos = $this->db->query('SELECT id, name, image_url FROM brand_logos ORDER BY sort_order, id')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($logos as $logo) {
            Product::getLocalImagePath($logo['image_url'], true);
        }
        return $logos;
    }

    public function count(): int {
        return (int)$this->db->query('SELECT COUNT(*) FROM brand_logos')->fetchColumn();
    }

    public function create(string $name, array $image): void {
        $path = null;
        Product::ensureUploadTableExists();
        $this->db->beginTransaction();
        try {
            if ($this->db->query('SELECT id FROM settings WHERE id = 1 FOR UPDATE')->fetchColumn() === false) {
                throw new RuntimeException('Store settings are missing.');
            }
            if ($this->count() >= self::LIMIT) {
                throw new InvalidArgumentException('brand_logos_limit');
            }
            $path = ManagedImage::store($image, true);
            if ($path === null) {
                throw new RuntimeException('Could not store the brand logo.');
            }
            ManagedImage::backUp($this->db, $path, $image['mime'], $image['bytes']);
            $this->db->prepare('INSERT INTO brand_logos (name, image_url) VALUES (?, ?)')->execute([$name, $path]);
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
                self::removeFile($path);
            }
            throw $error;
        }
    }

    public function delete(int $id): void {
        Product::ensureUploadTableExists();
        $this->db->beginTransaction();
        try {
            $lookup = $this->db->prepare('SELECT image_url FROM brand_logos WHERE id = ? FOR UPDATE');
            $lookup->execute([$id]);
            $path = $lookup->fetchColumn();
            if ($path === false) {
                throw new InvalidArgumentException('brand_logos_not_found');
            }
            $this->db->prepare('DELETE FROM brand_logos WHERE id = ?')->execute([$id]);
            if (str_starts_with($path, 'uploads/brands/')) {
                ManagedImage::deleteBackup($this->db, $path);
            }
            $file = ManagedImage::path($path, true);
            if ($file !== null && is_file($file) && !@unlink($file)) {
                throw new RuntimeException('Could not remove a brand logo file.');
            }
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }

    private static function removeFile(?string $relative): void {
        $path = ManagedImage::path($relative, true);
        if ($path !== null && is_file($path) && !@unlink($path)) {
            error_log('Could not remove a brand logo file.');
        }
    }
}
