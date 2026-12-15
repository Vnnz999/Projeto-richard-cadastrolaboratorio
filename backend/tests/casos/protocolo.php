<?php

declare(strict_types=1);

function testeHealth(): int
{
    $resposta = api('GET', '/health');
    afirmarIgual(200, $resposta['status'], 'health responde 200');
    afirmarIgual(['status' => 'ok'], corpo($resposta), 'e informa que está de pé');

    return 2;
}

function testeApiSemLogin(): int
{
    $painel = api('GET', '/dashboard');
    $laboratorios = api('GET', '/laboratorios');
    afirmarIgual(200, $painel['status'], 'dashboard abre sem sessão');
    afirmarIgual(200, $laboratorios['status'], 'catálogo abre sem sessão');

    return 2;
}

function testeLoginDesativado(): int
{
    $resposta = api('POST', '/auth/login', ['email' => 'teste@local', 'senha' => 'senha']);
    afirmarIgual(404, $resposta['status'], 'rota de login não está disponível');
    afirmarIgual('route_not_found', corpo($resposta)['error']['code'] ?? '', 'a aplicação não exige nem oferece sessão');

    return 2;
}

function testeRotaInexistente(): int
{
    $resposta = api('GET', '/nao-existe');
    afirmarIgual(404, $resposta['status'], 'rota inexistente responde 404');
    afirmarIgual('route_not_found', corpo($resposta)['error']['code'] ?? '', 'com code route_not_found');

    return 2;
}

function testeMetodoNaoPermitido(): int
{
    $resposta = api('PUT', '/pessoas', pessoa());
    afirmarIgual(405, $resposta['status'], 'verbo não suportado na rota responde 405');
    afirmarContem('GET', $resposta['cabecalhos']['allow'] ?? '', 'com os verbos aceitos no Allow');

    return 2;
}

function testeJsonInvalido(): int
{
    $resposta = requisitar(URL . '/laboratorios', 'POST', '{"nome":', ['Content-Type' => 'application/json']);
    afirmarIgual(400, $resposta['status'], 'JSON quebrado responde 400');
    afirmarIgual('invalid_json', corpo($resposta)['error']['code'] ?? '', 'com code invalid_json');

    return 2;
}

function testeTipoDeConteudo(): int
{
    $resposta = requisitar(URL . '/laboratorios', 'POST', '{"nome":"x"}', ['Content-Type' => 'text/plain']);
    afirmarIgual(415, $resposta['status'], 'corpo sem Content-Type JSON responde 415');
    afirmarIgual('unsupported_media_type', corpo($resposta)['error']['code'] ?? '', 'com code unsupported_media_type');
    afirmarContem('application/json', corpo($resposta)['error']['message'] ?? '', 'e a mensagem ensina o cabeçalho certo');
    $semCorpo = requisitar(URL . '/laboratorios', 'POST', null);
    afirmarIgual(415, $semCorpo['status'], 'POST sem corpo e sem Content-Type também é 415');

    return 4;
}

function testeTipoDeConteudoSemCaixa(): int
{
    $resposta = requisitar(URL . '/laboratorios', 'POST', '{"nome":', [
        'Content-Type' => 'Application/JSON; charset=UTF-8',
    ]);
    afirmarIgual(400, $resposta['status'], 'Content-Type sem caixa é aceito e o JSON inválido responde 400');
    afirmarIgual('invalid_json', corpo($resposta)['error']['code'] ?? '', 'com code invalid_json');
    afirmar('em vez de 415', $resposta['status'] !== 415);

    return 3;
}

function testeIdNaoNumerico(): int
{
    foreach (['/pessoas/abc', '/pessoas/1abc', '/pessoas/12.5'] as $caminho) {
        $resposta = api('GET', $caminho);
        afirmarIgual(404, $resposta['status'], "$caminho responde 404");
        afirmarIgual('route_not_found', corpo($resposta)['error']['code'] ?? '', "$caminho não chega ao controller");
    }

    return 6;
}

function testeCors(): int
{
    $preflight = requisitar(URL . '/laboratorios', 'OPTIONS', null, [
        'Origin' => ORIGEM,
        'Access-Control-Request-Method' => 'POST',
        'Access-Control-Request-Headers' => 'content-type',
    ]);
    $permitida = api('GET', '/dashboard', null, ['Origin' => ORIGEM]);
    $estranha = api('GET', '/dashboard', null, ['Origin' => 'http://invasor.example']);
    afirmarIgual(204, $preflight['status'], 'preflight responde 204');
    afirmarIgual(ORIGEM, $preflight['cabecalhos']['access-control-allow-origin'] ?? '', 'autoriza a origem do frontend');
    afirmarContem('POST', $preflight['cabecalhos']['access-control-allow-methods'] ?? '', 'inclui o verbo solicitado');
    afirmarContem('Content-Type', $preflight['cabecalhos']['access-control-allow-headers'] ?? '', 'permite JSON sem token bearer');
    afirmarIgual(ORIGEM, $permitida['cabecalhos']['access-control-allow-origin'] ?? '', 'inclui CORS na API pública');
    afirmar('origem não autorizada não recebe o cabeçalho', !isset($estranha['cabecalhos']['access-control-allow-origin']));

    return 6;
}

function testeConteudoJson(): int
{
    $resposta = api('GET', '/health');
    afirmarContem('application/json', $resposta['cabecalhos']['content-type'] ?? '', 'responde como JSON');
    afirmarIgual('nosniff', $resposta['cabecalhos']['x-content-type-options'] ?? '', 'e manda nosniff');

    return 2;
}
