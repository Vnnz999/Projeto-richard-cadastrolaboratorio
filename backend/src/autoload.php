<?php

declare(strict_types=1);

/**
 * Autoload PSR-4 simplificado: App\Domain\Pessoa -> src/Domain/Pessoa.php.
 * Substitui o Composer justamente para manter o projeto sem dependências.
 */
spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relativePath = substr($class, strlen($prefix));
    $file = __DIR__ . '/' . str_replace('\\', '/', $relativePath) . '.php';

    if (is_file($file)) {
        require $file;
    }
});
