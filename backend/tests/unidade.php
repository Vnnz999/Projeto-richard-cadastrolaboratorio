<?php

declare(strict_types=1);

/**
 * Suíte de unidade: nada de rede, nada de Apache, nada de banco em arquivo.
 *
 *   php backend/tests/unidade.php
 *   docker compose --profile testes run --rm unidade
 *
 * Cada grupo devolve quantos casos rodou; o contrato roda duas vezes, uma
 * contra o SQLite em memória e outra contra o dublê.
 */

require __DIR__ . '/assertivas.php';
require_once dirname(__DIR__) . '/src/autoload.php';
require_once __DIR__ . '/repositorioEmMemoria.php';
require_once __DIR__ . '/contrato.php';
require_once __DIR__ . '/laboratorios.php';

foreach (glob(__DIR__ . '/grupos/*.php') ?: [] as $arquivo) {
    require_once $arquivo;
}

/** SQLite em memória com o mesmo esquema do container: contrato sem arquivo. */
function bancoEmMemoria(): PDO
{
    $pdo = new PDO('sqlite::memory:', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $esquema = file_get_contents(dirname(__DIR__) . '/database/schema.sql');
    afirmar('database/schema.sql precisa existir', $esquema !== false);
    $pdo->exec($esquema);

    return $pdo;
}

$testes = [
    'cpf' => 'testeCpf',
    'validação' => 'testeValidacao',
    'resultado' => 'testeResultado',
    'rotas' => 'testeRotas',
    'sistema de laboratórios' => 'testeSistemaLaboratorios',
    'serviço' => 'testeServico',
    'erros' => 'testeErros',
    'contrato: SQLite' => static fn (): int
        => contrato(new App\Repository\PdoPessoaRepository(bancoEmMemoria()), 'sqlite'),
    'contrato: memória' => static fn (): int => contrato(new PessoaRepositoryEmMemoria(), 'memória'),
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

echo "\n" . count($testes) . " grupos, $casos casos, $falhas falha(s) em "
    . number_format($duracao, 1, ',', '.') . " ms\n";

exit($falhas === 0 ? 0 : 1);
