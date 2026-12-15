<?php

declare(strict_types=1);

/**
 * Devolve o HTML de um template de views/.
 * O template enxerga apenas $dados, nunca o banco nem as ações.
 */
function visao(string $nome, array $dados = []): string
{
    ob_start();
    require __DIR__ . '/views/' . $nome . '.php';

    return (string) ob_get_clean();
}

function e(mixed $valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}
