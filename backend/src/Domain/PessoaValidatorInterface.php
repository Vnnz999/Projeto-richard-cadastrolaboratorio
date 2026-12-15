<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Contrato de validação usado pela camada de serviço.
 * Serviço depende desta abstração, não da implementação concreta (DIP),
 * o que permite substituir as regras em testes.
 */
interface PessoaValidatorInterface
{
    /**
     * @param array<string, mixed> $dados
     */
    public function validar(array $dados): ValidationResult;
}
