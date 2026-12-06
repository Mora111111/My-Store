<?php
class Comment {
    private PDO $db;
    private static bool $schemaReady = false;
    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
        self::ensureSchema($this->db);
    }

    public static function ensureSchema(PDO $db): void {
        if (self::$schemaReady) {
            return;
        }
        Schema::columns($db, 'product_comments', ['user_id' => 'INT DEFAULT NULL']);
        if (!$db->query("SHOW INDEX FROM product_comments WHERE Key_name = 'idx_product_comments_user'")->fetchColumn()) {
            Schema::add($db, 'ALTER TABLE product_comments ADD INDEX idx_product_comments_user (user_id)', 1061);
        }
        self::$schemaReady = true;
    }
   public function countAll(): int {
        return (int)$this->db->query("SELECT COUNT(c.id) FROM product_comments c JOIN products p ON c.product_id = p.id")->fetchColumn();
    }

    public function getAll(): array {
        $stmt = $this->db->query("
            SELECT c.*, p.title as product_title, p.image_url
            FROM product_comments c
            JOIN products p ON c.product_id = p.id
            ORDER BY c.created_at DESC
        ");
        return $stmt->fetchAll();
    }

    public function getAllWithUserEmail(): array {
        $stmt = $this->db->query("
            SELECT c.*, p.title as product_title, p.image_url,
                   e.email as customer_email
            FROM product_comments c
            JOIN products p ON c.product_id = p.id
            LEFT JOIN elogin e ON c.user_id = e.id
            ORDER BY c.created_at DESC
        ");
        return $stmt->fetchAll();
    }
    public function reply(int $id, string $reply): bool {
        $stmt = $this->db->prepare("UPDATE product_comments SET admin_reply = ? WHERE id = ?");
        return $stmt->execute([$reply, $id]);
    }
    public function delete(int $id): bool {
        $stmt = $this->db->prepare("DELETE FROM product_comments WHERE id = ?");
        return $stmt->execute([$id]);
    }
    public function getByProductId(int $productId): array {
        $stmt = $this->db->prepare("SELECT * FROM product_comments WHERE product_id = ? ORDER BY id DESC");
        $stmt->execute([$productId]);
        return $stmt->fetchAll();
    }
    public function createComment(int $productId, string $customerName, string $commentText, string $adminReply = '', int $userRating = 5, ?int $userId = null): bool {
        $stmt = $this->db->prepare("INSERT INTO product_comments (product_id, user_id, customer_name, comment_text, admin_reply, user_rating) VALUES (?, ?, ?, ?, ?, ?)");
        return $stmt->execute([$productId, $userId, $customerName, $commentText, $adminReply, $userRating]);
    }

    public function updateProductAverageRating(int $productId): void {
        $stmt = $this->db->prepare("SELECT AVG(user_rating) FROM product_comments WHERE product_id = ?");
        $stmt->execute([$productId]);
        $avg = round((float)$stmt->fetchColumn(), 1);
        if ($avg > 0) {
            $updateStmt = $this->db->prepare("UPDATE products SET rating = ? WHERE id = ?");
            $updateStmt->execute([$avg, $productId]);
        }
    }
}
