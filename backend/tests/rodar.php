<?php

declare(strict_types=1);

require __DIR__ . '/assertivas.php';
require __DIR__ . '/http.php';
require __DIR__ . '/apoioHttp.php';
require __DIR__ . '/casos/protocolo.php';

define('URL', rtrim(getenv('APP_URL') ?: 'http://localhost:8081', '/'));
define('ORIGEM', getenv('ORIGEM_PERMITIDA') ?: 'http://localhost:8080');

$testes = [
    'health' => 'testeHealth',
    'API sem login' => 'testeApiSemLogin',
    'login desativado' => 'testeLoginDesativado',
    'rota inexistente' => 'testeRotaInexistente',
    'método não permitido' => 'testeMetodoNaoPermitido',
    'json inválido' => 'testeJsonInvalido',
    'tipo de conteúdo' => 'testeTipoDeConteudo',
    'tipo de conteúdo sem caixa' => 'testeTipoDeConteudoSemCaixa',
    'id não numérico' => 'testeIdNaoNumerico',
    'cors' => 'testeCors',
    'conteúdo json' => 'testeConteudoJson',
];

$inicio = hrtime(true);
$falhas = 0;
$casos = 0;

foreach ($testes as $nome => $funcao) {
    try {
        $quantos = $funcao();
        $casos += $quantos;
        echo "ok    $nome ($quantos casos)\n";
    } catch (Throwable $erro) {
        $falhas++;
        echo "FALHA $nome\n      "
            . str_replace("\n", "\n      ", $erro->getMessage()) . "\n";
    }
}

$duracao = (hrtime(true) - $inicio) / 1e6;

echo "\n" . count($testes) . " testes, $casos casos, $falhas falha(s) em "
    . number_format($duracao, 1, ',', '.') . " ms\n";

exit($falhas === 0 ? 0 : 1);
