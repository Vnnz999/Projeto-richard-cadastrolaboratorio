<?php

declare(strict_types=1);

/**
 * Apoio da suíte HTTP: um pedido à API, o corpo decodificado e pessoas
 * descartáveis com CPF válido. Sem estado global — cada chamada devolve o que
 * o teste precisa.
 */

/**
 * @param array<string, mixed>|null $dados
 * @param array<string, string> $cabecalhos
 * @return array{status: int, corpo: string, cabecalhos: array<string, string>}
 */
function api(string $metodo, string $caminho, ?array $dados = null, array $cabecalhos = []): array
{
    $corpo = $dados === null ? null : json_encode($dados, JSON_UNESCAPED_UNICODE);

    return requisitar(URL . $caminho, $metodo, $corpo, $cabecalhos + [
        'Content-Type' => 'application/json',
    ]);
}

/**
 * @param array{status: int, corpo: string, cabecalhos: array<string, string>} $resposta
 * @return array<string, mixed>
 */
function corpo(array $resposta): array
{
    $dados = json_decode($resposta['corpo'], true);

    return is_array($dados) ? $dados : [];
}

/** Calcula um dígito verificador de CPF para uma base de 9 ou 10 dígitos. */
function digitoVerificador(string $base): int
{
    $soma = 0;
    $peso = strlen($base) + 1;

    for ($indice = 0; $indice < strlen($base); $indice++) {
        $soma += (int) $base[$indice] * ($peso - $indice);
    }

    $resto = $soma % 11;

    return $resto < 2 ? 0 : 11 - $resto;
}

/**
 * CPF válido e inédito: nove dígitos aleatórios + os dois verificadores.
 * Aleatório de propósito — duas pessoas rodando a suíte ao mesmo tempo não
 * disputam o mesmo CPF no UNIQUE nem apagam a pessoa uma da outra.
 */
function cpfNovo(): string
{
    do {
        $base = '';

        for ($indice = 0; $indice < 9; $indice++) {
            $base .= (string) random_int(0, 9);
        }
    } while (preg_match('/^(\d)\1{8}$/', $base) === 1);

    $primeiro = digitoVerificador($base);

    return $base . $primeiro . digitoVerificador($base . $primeiro);
}

/**
 * @param array<string, mixed> $troca
 * @return array<string, mixed>
 */
function pessoa(array $troca = []): array
{
    return $troca + [
        'nome' => 'Maria da Silva',
        'cpf' => cpfNovo(),
        'rg' => 'MG-1234',
        'nome_genitora' => 'Ana Lima',
    ];
}

function cadastrar(array $dados): int
{
    return (int) (corpo(api('POST', '/pessoas', $dados))['data']['id'] ?? 0);
}

function apagar(int $id): void
{
    if ($id > 0) {
        api('DELETE', '/pessoas/' . $id);
    }
}
