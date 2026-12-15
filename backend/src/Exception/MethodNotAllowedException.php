<?php

declare(strict_types=1);

namespace App\Exception;

final class MethodNotAllowedException extends HttpException
{
    /**
     * @param string[] $allowedMethods
     */
    public function __construct(private readonly array $allowedMethods)
    {
        parent::__construct(405, 'method_not_allowed', 'Método HTTP não permitido para esta rota.');
    }

    /**
     * Verbos aceitos pela rota — usados pelo ErrorHandler no cabeçalho Allow.
     *
     * @return string[]
     */
    public function allowedMethods(): array
    {
        return $this->allowedMethods;
    }
}
