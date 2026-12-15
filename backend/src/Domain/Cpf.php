<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Objeto de valor que representa um CPF.
 * Armazena somente os dígitos e concentra a regra de validação.
 */
final class Cpf
{
    private string $digitos;

    public function __construct(string $valor)
    {
        $this->digitos = preg_replace('/\D+/', '', $valor) ?? '';
    }

    public function digitos(): string
    {
        return $this->digitos;
    }

    public function valido(): bool
    {
        if (strlen($this->digitos) !== 11) {
            return false;
        }

        // Sequências como 111.111.111-11 passam no cálculo, mas não são válidas.
        if (preg_match('/^(\d)\1{10}$/', $this->digitos) === 1) {
            return false;
        }

        return $this->digitoVerificador(9) === (int) $this->digitos[9]
            && $this->digitoVerificador(10) === (int) $this->digitos[10];
    }

    /**
     * Calcula o dígito verificador para os N primeiros dígitos.
     * Ex.: digitoVerificador(9) gera o 10º dígito; digitoVerificador(10) gera o 11º.
     */
    private function digitoVerificador(int $comprimento): int
    {
        $soma = 0;

        for ($indice = 0; $indice < $comprimento; $indice++) {
            $soma += (int) $this->digitos[$indice] * ($comprimento + 1 - $indice);
        }

        $resto = $soma % 11;

        return $resto < 2 ? 0 : 11 - $resto;
    }
}
