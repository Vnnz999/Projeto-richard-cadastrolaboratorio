<?php

declare(strict_types=1);

/**
 * Cliente HTTP mínimo: sem curl, sem biblioteca. O PHP já sabe abrir URL.
 * Devolve o que os testes leem: status, corpo e cabeçalhos.
 *
 * @return array{status: int, corpo: string, cabecalhos: array<string, string>}
 */
function requisitar(string $url, ?array $formulario = null): array
{
    $corpo = @file_get_contents($url, false, stream_context_create([
        'http' => opcoesDoPedido($formulario),
    ]));

    if ($corpo === false) {
        throw new RuntimeException("sem resposta de $url. O serviço app está de pé?");
    }

    [$status, $cabecalhos] = analisar($http_response_header ?? []);

    return ['status' => $status, 'corpo' => $corpo, 'cabecalhos' => $cabecalhos];
}

/**
 * Redirecionamento não é seguido: o teste precisa ver o 302, não a página final.
 *
 * @return array<string, mixed>
 */
function opcoesDoPedido(?array $formulario): array
{
    $http = [
        'method' => $formulario === null ? 'GET' : 'POST',
        'follow_location' => 0,
        'ignore_errors' => true,
        'timeout' => 5,
    ];

    if ($formulario === null) {
        return $http;
    }

    $http['header'] = "Content-Type: application/x-www-form-urlencoded\r\n";
    $http['content'] = http_build_query($formulario);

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
