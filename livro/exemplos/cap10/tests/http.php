<?php

declare(strict_types=1);

/**
 * Cliente HTTP mínimo: sem curl, sem biblioteca. O PHP já sabe abrir URL.
 *
 * Agora o pedido é método, corpo e cabeçalhos, porque a API usa PUT, DELETE
 * e corpo JSON. Devolve o que os testes leem: status, corpo e cabeçalhos.
 *
 * @param array<string, string> $cabecalhos
 * @return array{status: int, corpo: string, cabecalhos: array<string, string>}
 */
function requisitar(
    string $url,
    string $metodo = 'GET',
    ?string $corpo = null,
    array $cabecalhos = [],
): array {
    $resposta = @file_get_contents($url, false, stream_context_create([
        'http' => opcoesDoPedido($metodo, $corpo, $cabecalhos),
    ]));

    if ($resposta === false) {
        throw new RuntimeException("sem resposta de $url. O serviço app está de pé?");
    }

    [$status, $recebidos] = analisar($http_response_header ?? []);

    return ['status' => $status, 'corpo' => $resposta, 'cabecalhos' => $recebidos];
}

/**
 * Redirecionamento não é seguido: o teste precisa ver o 302, não a página final.
 *
 * @param array<string, string> $cabecalhos
 * @return array<string, mixed>
 */
function opcoesDoPedido(string $metodo, ?string $corpo, array $cabecalhos): array
{
    $http = [
        'method' => strtoupper($metodo),
        'follow_location' => 0,
        'ignore_errors' => true,
        'timeout' => 5,
    ];

    $linhas = '';

    foreach ($cabecalhos as $nome => $valor) {
        $linhas .= $nome . ': ' . $valor . "\r\n";
    }

    if ($linhas !== '') {
        $http['header'] = $linhas;
    }

    if ($corpo !== null) {
        $http['content'] = $corpo;
    }

    return $http;
}

/**
 * @param list<string> $linhas
 * @return array{0: int, 1: array<string, string>}
 */
function analisar(array $linhas): array
{
    $status = 0;
    $cabecalhos = [];

    foreach ($linhas as $linha) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $linha, $achado) === 1) {
            $status = (int) $achado[1];
            $cabecalhos = [];
        } elseif (str_contains($linha, ':')) {
            [$nome, $valor] = explode(':', $linha, 2);
            $cabecalhos[strtolower(trim($nome))] = trim($valor);
        }
    }

    return [$status, $cabecalhos];
}
