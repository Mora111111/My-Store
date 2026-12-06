<?php

final class Asset {
    public static function url(string $path): string {
        if (!preg_match('~^/(?:style\.css|css/[a-zA-Z0-9_.-]+\.css|Js/[a-zA-Z0-9_.-]+\.js)$~D', $path)) {
            throw new InvalidArgumentException('Invalid local asset path');
        }

        $file = ROOT_DIR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        $modified = realpath($file) === $file && is_file($file) ? @filemtime($file) : false;

        return $path . '?v=' . (int)$modified;
    }
}
