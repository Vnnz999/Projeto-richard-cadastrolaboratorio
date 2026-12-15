<?php

declare(strict_types=1);

namespace App\Exception;

use RuntimeException;

/**
 * Erro de protocolo HTTP com status e código de erro (rota, verbo, corpo).
 * Não conhece o formato da resposta: quem serializa é App\Http\ErrorHandler.
 * Erros de negócio usam exceções próprias, sem status (ver ErrorHandler).
 */
class HttpException extends RuntimeException
{
    public function __construct(
        private readonly int $status,
        private readonly string $errorCode,
        string $message,
    ) {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }
}
