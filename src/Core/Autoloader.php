<?php

declare(strict_types=1);

namespace CoreBusinessApp\Core;

if (!defined('ABSPATH')) {
    exit;
}

final class Autoloader
{
    public function __construct(
        private readonly string $prefix,
        private readonly string $baseDir
    ) {
    }

    public function register(): void
    {
        spl_autoload_register([$this, 'loadClass']);
    }

    public function loadClass(string $class): void
    {
        $len = strlen($this->prefix);
        if (strncmp($this->prefix, $class, $len) !== 0) {
            return;
        }

        $relativeClass = substr($class, $len);
        $file = rtrim($this->baseDir, '/\\') . '/' . str_replace('\\', '/', $relativeClass) . '.php';

        if (is_file($file)) {
            require_once $file;
        }
    }
}
