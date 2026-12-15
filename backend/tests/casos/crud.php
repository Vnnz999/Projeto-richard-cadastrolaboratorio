<?php

declare(strict_types=1);

/**
 * Casos de CRUD pela API: cada teste cria a própria pessoa com CPF inédito e
 * apaga no fim, para que a ordem não importe e o banco possa ter dados.
 */

function testeHealth(): int
{
    $resposta = api('GET', '/health');

    afirmarIgual(200, $resposta['status'], 'health responde 200');
    afirmarIgual(['status' => 'ok'], corpo($resposta), 'e informa que está de pé');

    return 2;
}

function testeLista(): int
{
    $resposta = api('GET', '/pessoas');
    $dados = corpo($resposta);

    afirmarIgual(200, $resposta['status'], 'a lista responde 200');
    afirmar('data é uma lista', is_array($dados['data'] ?? null));
    afirmarIgual(count($dados['data']), $dados['meta']['total'] ?? -1, 'meta.total conta a lista');

    return 3;
}

function testeCriar(): int
{
    $dados = pessoa();
    $resposta = api('POST', '/pessoas', $dados);
    $criada = corpo($resposta)['data'] ?? [];

    afirmarIgual(201, $resposta['status'], 'criar responde 201');
    afirmarIgual(
        '/pessoas/' . ($criada['id'] ?? ''),
        $resposta['cabecalhos']['location'] ?? '',
        'com Location do recurso',
    );
    afirmar('devolve o id inteiro', is_int($criada['id'] ?? null));
    afirmarIgual(
        preg_replace('/\D+/', '', (string) $dados['cpf']),
        $criada['cpf'] ?? '',
        'e o CPF só com dígitos',
    );
    afirmarIgual($dados['nome'], $criada['nome'] ?? '', 'com o nome gravado');

    apagar((int) ($criada['id'] ?? 0));

    return 5;
}

function testeCriarInvalido(): int
{
    $resposta = api('POST', '/pessoas', ['nome' => '', 'cpf' => '123', 'rg' => '', 'nome_genitora' => '']);
    $erro = corpo($resposta)['error'] ?? [];

    afirmarIgual(422, $resposta['status'], 'dados inválidos respondem 422');
    afirmarIgual('validation_error', $erro['code'] ?? '', 'com code validation_error');
    afirmarIgual(
        ['nome', 'cpf', 'rg', 'nome_genitora'],
        array_keys($erro['fields'] ?? []),
        'e um erro por campo',
    );

    return 3;
}

function testeCpfRepetido(): int
{
    $dados = pessoa();
    $id = cadastrar($dados);

    $repetido = api('POST', '/pessoas', pessoa(['cpf' => $dados['cpf']]));
    $campos = corpo($repetido)['error']['fields'] ?? [];

    afirmarIgual(422, $repetido['status'], 'CPF repetido responde 422');
    afirmarIgual(
        'Já existe uma pessoa cadastrada com este CPF.',
        $campos['cpf'] ?? '',
        'com a mensagem no campo cpf',
    );

    $lista = corpo(api('GET', '/pessoas'))['data'] ?? [];
    $cpf = preg_replace('/\D+/', '', (string) $dados['cpf']);
    $mesmoCpf = array_filter($lista, static fn (array $item): bool => ($item['cpf'] ?? '') === $cpf);
    afirmarIgual(1, count($mesmoCpf), 'e só existe uma pessoa com esse CPF');

    apagar($id);

    return 3;
}

function testeBuscar(): int
{
    $dados = pessoa();
    $id = cadastrar($dados);

    $encontrada = api('GET', '/pessoas/' . $id);
    $ausente = api('GET', '/pessoas/999999');

    afirmarIgual(200, $encontrada['status'], 'buscar responde 200');
    afirmarIgual($dados['nome'], corpo($encontrada)['data']['nome'] ?? '', 'com a pessoa certa');
    afirmarIgual(404, $ausente['status'], 'id ausente responde 404');
    afirmarIgual('not_found', corpo($ausente)['error']['code'] ?? '', 'com code not_found');

    apagar($id);

    return 4;
}

function testeAtualizar(): int
{
    $dados = pessoa();
    $id = cadastrar($dados);

    $alterada = api('PUT', '/pessoas/' . $id, pessoa(['nome' => 'Maria Santos', 'cpf' => $dados['cpf']]));
    $repetida = api('PUT', '/pessoas/999999', pessoa());

    afirmarIgual(200, $alterada['status'], 'atualizar responde 200');
    afirmarIgual('Maria Santos', corpo($alterada)['data']['nome'] ?? '', 'devolve o estado novo');
    afirmarIgual(
        'Maria Santos',
        corpo(api('GET', '/pessoas/' . $id))['data']['nome'] ?? '',
        'e a alteração fica gravada',
    );
    afirmarIgual(404, $repetida['status'], 'atualizar id ausente responde 404');

    apagar($id);

    return 4;
}

function testeRemover(): int
{
    $id = cadastrar(pessoa());

    $removida = api('DELETE', '/pessoas/' . $id);
    $depois = api('GET', '/pessoas/' . $id);

    afirmarIgual(204, $removida['status'], 'remover responde 204');
    afirmarIgual('', $removida['corpo'], 'sem corpo');
    afirmarIgual(404, $depois['status'], 'e a pessoa some');

    return 3;
}
