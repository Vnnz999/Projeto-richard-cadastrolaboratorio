<?php

declare(strict_types=1);

namespace App\Http;

/**
 * CORS: como frontend e backend rodam em portas diferentes, o navegador
 * exige que a API autorize explicitamente a origem do frontend.
 *
 * A classe apenas decide quais cabeçalhos enviar; quem os escreve é o
 * ResponseEmitter, via Response::withHeaders().
 */
final class Cors
{
    /**
     * @param string[] $allowedOrigins
     */
    public function __construct(private readonly array $allowedOrigins)
    {
    }

    /**
     * @return array<string, string>
     */
    public function headersFor(Request $request): array
    {
        // Vary sempre: a resposta muda conforme a origem, mesmo quando negada.
        $headers = ['Vary' => 'Origin'];
        $origin = $request->header('origin');

        if ($origin === null || $origin === '' || !in_array($origin, $this->allowedOrigins, true)) {
            return $headers;
        }

        return $headers + [
            'Access-Control-Allow-Origin' => $origin,
            'Access-Control-Allow-Methods' => 'GET, POST, PUT, DELETE, OPTIONS',
            'Access-Control-Allow-Headers' => 'Content-Type',
            'Access-Control-Max-Age' => '600',
        ];
    }
}
