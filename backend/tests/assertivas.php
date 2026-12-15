<?php

declare(strict_types=1);

/**
 * Micro-runner de testes: sem PHPUnit, sem Composer.
 *
 * Mesmo contrato do livro (cap. 10): afirmar() lança FalhaDeTeste, cada grupo
 * devolve quantos casos rodou e o runner sai com código != 0 na primeira falha
 * do grupo. A mensagem carrega o esperado e o recebido, porque um "falhou" sem
 * os dois valores não diz nada.
 */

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

/**
 * Executa a ação e devolve a exceção lançada, para que o teste possa afirmar
 * tipo, mensagem e campos. Se nada for lançado, a falha é do teste.
 */
function capturar(callable $acao): Throwable
{
    try {
        $acao();
    } catch (Throwable $erro) {
        return $erro;
    }

    throw new FalhaDeTeste('esperava uma exceção e nada foi lançado');
}
