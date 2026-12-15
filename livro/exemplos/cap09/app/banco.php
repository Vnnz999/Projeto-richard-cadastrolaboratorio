<?php

declare(strict_types=1);

/**
 * Onde a conexão nasce. Incluir este arquivo não abre nada: as duas funções
 * só agem quando chamadas, e é isso que permite testá-las sem subir o site.
 */

/** Abre o banco no caminho informado, ou no de DB_PATH, ou ao lado do código. */
function abrirBanco(?string $caminho = null): PDO
{
    $caminho ??= getenv('DB_PATH') ?: __DIR__ . '/pessoas.sqlite';

    return new PDO('sqlite:' . $caminho, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}

/** Cria a tabela na primeira execução. Idempotente: pode rodar em toda visita. */
function criarEsquema(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE IF NOT EXISTS pessoas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nome TEXT NOT NULL,
    cpf TEXT NOT NULL UNIQUE,
    rg TEXT NOT NULL,
    nome_genitora TEXT NOT NULL
)');
}
