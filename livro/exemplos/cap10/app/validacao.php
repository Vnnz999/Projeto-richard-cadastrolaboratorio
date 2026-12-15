<?php

declare(strict_types=1);

/**
 * Regras do cadastro. Nada aqui abre conexão, lê superglobal ou imprime HTML:
 * tudo entra por parâmetro e sai por retorno, então qualquer um pode chamar,
 * inclusive um teste rodando na linha de comando.
 */

/** Lê um campo da origem informada, sem espaços nas pontas. */
function texto(array $origem, string $campo): string
{
    return trim((string) ($origem[$campo] ?? ''));
}

function normalizarEspacos(mixed $valor): string
{
    return preg_replace('/\s+/u', ' ', trim((string) $valor)) ?? '';
}

function cpfValido(string $cpf): bool
{
    $digitos = preg_replace('/\D+/', '', $cpf) ?? '';

    if (strlen($digitos) !== 11 || preg_match('/^(\d)\1{10}$/', $digitos) === 1) {
        return false;
    }

    foreach ([9, 10] as $tamanho) {
        $soma = 0;

        for ($indice = 0; $indice < $tamanho; $indice++) {
            $soma += (int) $digitos[$indice] * ($tamanho + 1 - $indice);
        }

        $resto = $soma % 11;
        $esperado = $resto < 2 ? 0 : 11 - $resto;

        if ($esperado !== (int) $digitos[$tamanho]) {
            return false;
        }
    }

    return true;
}

/**
 * Normaliza os quatro campos e devolve os erros por campo.
 *
 * CPF repetido é a única pergunta que depende de banco, e ela chega de fora:
 * $cpfEmUso recebe o CPF já sem máscara e o id da pessoa em edição (0 no
 * cadastro), e devolve true quando outra pessoa já tem o número.
 *
 * @param callable(string, int): bool $cpfEmUso
 * @return array{0: array<string, mixed>, 1: array<string, string>}
 */
function validar(array $dados, int $id, callable $cpfEmUso): array
{
    $dados['nome'] = normalizarEspacos($dados['nome']);
    $dados['cpf'] = preg_replace('/\D+/', '', (string) $dados['cpf']) ?? '';
    $dados['rg'] = trim((string) $dados['rg']);
    $dados['nome_genitora'] = normalizarEspacos($dados['nome_genitora']);

    $erros = [];

    if ($dados['nome'] === '') {
        $erros['nome'] = 'O nome é obrigatório.';
    } elseif (mb_strlen($dados['nome']) < 3) {
        $erros['nome'] = 'O nome deve ter no mínimo 3 caracteres.';
    }

    if ($dados['cpf'] === '') {
        $erros['cpf'] = 'O CPF é obrigatório.';
    } elseif (strlen($dados['cpf']) !== 11) {
        $erros['cpf'] = 'O CPF deve conter 11 dígitos.';
    } elseif (!cpfValido($dados['cpf'])) {
        $erros['cpf'] = 'O CPF informado é inválido.';
    } elseif ($cpfEmUso($dados['cpf'], $id)) {
        $erros['cpf'] = 'Já existe uma pessoa cadastrada com este CPF.';
    }

    if ($dados['rg'] === '') {
        $erros['rg'] = 'O RG é obrigatório.';
    } elseif (mb_strlen($dados['rg']) < 4 || mb_strlen($dados['rg']) > 20) {
        $erros['rg'] = 'O RG deve ter entre 4 e 20 caracteres.';
    }

    if ($dados['nome_genitora'] === '') {
        $erros['nome_genitora'] = 'O nome da genitora é obrigatório.';
    } elseif (mb_strlen($dados['nome_genitora']) < 3) {
        $erros['nome_genitora'] = 'O nome da genitora deve ter no mínimo 3 caracteres.';
    }

    return [$dados, $erros];
}
