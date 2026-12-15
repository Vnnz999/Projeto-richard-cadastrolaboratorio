<?php

declare(strict_types=1);

final class FalhaDeTeste extends RuntimeException
{
}

function afirmar(string $descricao, bool $condicao, string $detalhe = ''): void
{
    if ($condicao) {
        return;
    }

    throw new FalhaDeTeste($detalhe === '' ? $descricao : "$descricao\n    $detalhe");
}

function afirmarIgual(mixed $esperado, mixed $recebido, string $descricao): void
{
    $detalhe = 'esperado ' . var_export($esperado, true)
        . ', recebido ' . var_export($recebido, true);

    afirmar($descricao, $esperado === $recebido, $detalhe);
}

function afirmarContem(string $trecho, string $texto, string $descricao): void
{
    afirmar($descricao, str_contains($texto, $trecho), 'não achei: ' . $trecho);
}

function afirmarNaoContem(string $trecho, string $texto, string $descricao): void
{
    afirmar($descricao, !str_contains($texto, $trecho), 'achei o que não devia: ' . $trecho);
}
