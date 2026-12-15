<?php

declare(strict_types=1);

namespace App\Exception;

use RuntimeException;

/**
 * Erro de validação: carrega apenas o mapa campo => mensagem.
 * A tradução para 422 e a serialização em JSON ficam a cargo de
 * App\Http\ErrorHandler.
 */
final class ValidationException extends RuntimeException
{
    /**
     * @param array<string, string> $fields
     */
    public function __construct(private readonly array $fields)
    {
        parent::__construct('Existem campos inválidos na requisição.');
    }

    /**
     * @return array<string, string>
     */
    public function fields(): array
    {
        return $this->fields;
    }
}
