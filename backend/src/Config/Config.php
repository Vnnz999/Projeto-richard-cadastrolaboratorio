<?php

declare(strict_types=1);

namespace App\Config;

final class Config
{
    public static function dbPath(): string
    {
        $path = getenv('DB_PATH');

        if (is_string($path) && $path !== '') {
            return $path;
        }

        return dirname(__DIR__, 2) . '/var/pessoas.sqlite';
    }

    /**
     * Origens autorizadas a chamar a API pelo navegador (CORS).
     *
     * @return string[]
     */
    public static function corsAllowedOrigins(): array
    {
        $value = getenv('CORS_ALLOWED_ORIGINS');

        if (!is_string($value) || trim($value) === '') {
            return ['http://localhost:8080', 'http://127.0.0.1:8080'];
        }

        return array_values(array_filter(array_map('trim', explode(',', $value))));
    }
}
