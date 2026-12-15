<?php

declare(strict_types=1);

namespace App\Http;

/**
 * Resposta HTTP imutável: status + corpo + cabeçalhos.
 * Não escreve nada na saída — quem emite é o ResponseEmitter.
 */
final class Response
{
    /**
     * @param array<string, mixed>  $body
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly int $status,
        public readonly array $body = [],
        public readonly array $headers = [],
    ) {
    }

    /**
     * @param array<string, mixed>  $body
     * @param array<string, string> $headers
     */
    public static function json(array $body, int $status = 200, array $headers = []): self
    {
        $padrao = ['Content-Type' => 'application/json; charset=utf-8'];

        return new self($status, $body, $padrao + $headers);
    }

    public static function noContent(): self
    {
        return new self(204);
    }

    /**
     * Devolve uma cópia com cabeçalhos adicionais; os existentes têm precedência.
     *
     * @param array<string, string> $headers
     */
    public function withHeaders(array $headers): self
    {
        return new self($this->status, $this->body, $this->headers + $headers);
    }
}
