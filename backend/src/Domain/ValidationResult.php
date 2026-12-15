<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Resultado da validação: dados normalizados + erros por campo.
 * Objeto de valor imutável — corrigir um erro gera nova instância.
 */
final class ValidationResult
{
    /**
     * @param array<string, string> $dados
     * @param array<string, string> $erros
     */
    public function __construct(
        private readonly array $dados,
        private readonly array $erros = [],
    ) {
    }

    /**
     * @return array<string, string>
     */
    public function dados(): array
    {
        return $this->dados;
    }

    /**
     * @return array<string, string>
     */
    public function erros(): array
    {
        return $this->erros;
    }

    public function valido(): bool
    {
        return $this->erros === [];
    }

    public function comErro(string $campo, string $mensagem): self
    {
        return new self($this->dados, $this->erros + [$campo => $mensagem]);
    }
}
