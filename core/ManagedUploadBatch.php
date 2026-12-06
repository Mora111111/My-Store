<?php

final class ManagedUploadBatch {
    private array $staged = [];

    public function upload(string $field, bool $allowIco = false, bool $localOnly = false): ?string {
        $path = Product::handleSecureImageUpload($field, ROOT_DIR . '/uploads/', $allowIco, $localOnly);
        if ($path !== null && ManagedImage::path($path) !== null) {
            $this->staged[] = $path;
        }
        return $path;
    }

    public function save(callable $mutation): bool {
        $saved = false;
        try {
            return $saved = $mutation($this);
        } finally {
            if (!$saved) {
                foreach ($this->staged as $path) {
                    Product::deleteManagedImage($path);
                }
            }
            $this->staged = [];
        }
    }
}
