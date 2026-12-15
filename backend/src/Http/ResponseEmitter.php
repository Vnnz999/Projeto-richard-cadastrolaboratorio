<?php

declare(strict_types=1);

namespace App\Http;

use JsonException;

final class ResponseEmitter
{
    public static function emit(Response $response): void
    {
        http_response_code($response->status);
        header('X-Content-Type-Options: nosniff');

        foreach ($response->headers as $name => $value) {
            header($name . ': ' . $value);
        }

        if ($response->status === 204) {
            return;
        }

        try {
            echo json_encode(
                $response->body,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
            );
        } catch (JsonException $exception) {
            error_log('[api] Falha ao serializar resposta: ' . $exception->getMessage());
        }
    }
}
