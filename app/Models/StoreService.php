<?php

final class StoreService {
    public const LIMIT = 12;
    public const TITLE_LENGTH = 160;
    public const DESCRIPTION_LENGTH = 500;
    public const DEFAULT_ICON = 'fa-star';
    public const ICONS = [
        'fa-star' => 'service_icon_star',
        'fa-wrench' => 'service_icon_repair',
        'fa-envelope' => 'service_icon_message',
        'fa-headset' => 'service_icon_support',
        'fa-memory' => 'service_icon_upgrade',
        'fa-shop' => 'service_icon_store',
        'fa-truck' => 'service_icon_delivery',
        'fa-box' => 'service_icon_package',
        'fa-calendar-check' => 'service_icon_booking',
        'fa-gift' => 'service_icon_gift',
        'fa-handshake' => 'service_icon_consultation',
        'fa-shield-halved' => 'service_icon_warranty',
    ];

    private PDO $db;

    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
    }

    public function all(): array {
        return $this->db->query('SELECT id, icon, title_ar, title_en, description_ar, description_en FROM store_services ORDER BY sort_order, id')->fetchAll(PDO::FETCH_ASSOC);
    }

    public function count(): int {
        return (int)$this->db->query('SELECT COUNT(*) FROM store_services')->fetchColumn();
    }

    public function create(array $input): void {
        $icon = $input['icon'] ?? self::DEFAULT_ICON;
        if (!is_string($icon) || !Category::isValidIcon($icon)) {
            throw new InvalidArgumentException('service_items_invalid_icon');
        }
        $icon = str_starts_with($icon, 'fa-solid ') ? substr($icon, strlen('fa-solid ')) : $icon;
        if (!isset(self::ICONS[$icon])) {
            throw new InvalidArgumentException('service_items_invalid_icon');
        }

        $data = ['icon' => $icon];
        foreach (array_keys(Setting::HERO_LOCALES) as $locale) {
            $title = 'title_' . $locale;
            $description = 'description_' . $locale;
            $data[$title] = Setting::optionalText($input[$title] ?? null, self::TITLE_LENGTH, 'service_items_invalid_text');
            if ($data[$title] === null) {
                throw new InvalidArgumentException('service_items_invalid_text');
            }
            $data[$description] = Setting::optionalText($input[$description] ?? '', self::DESCRIPTION_LENGTH, 'service_items_invalid_text', true) ?? '';
        }

        $this->db->beginTransaction();
        try {
            if ($this->db->query('SELECT id FROM settings WHERE id = 1 FOR UPDATE')->fetchColumn() === false) {
                throw new RuntimeException('Store settings are missing.');
            }
            if ($this->count() >= self::LIMIT) {
                throw new InvalidArgumentException('service_items_limit');
            }
            $this->db->prepare('INSERT INTO store_services (icon, title_ar, title_en, description_ar, description_en)
                VALUES (:icon, :title_ar, :title_en, :description_ar, :description_en)')->execute($data);
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }

    public function delete(int $id): void {
        $statement = $this->db->prepare('DELETE FROM store_services WHERE id = ?');
        $statement->execute([$id]);
        if ($statement->rowCount() === 0) {
            throw new InvalidArgumentException('service_items_not_found');
        }
    }
}
