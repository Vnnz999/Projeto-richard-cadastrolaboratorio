<?php

declare(strict_types=1);

/**
 * O único arquivo que o Apache executa.
 *
 * A raiz do site é esta pasta. Todo o resto mora um nível acima, fora do
 * alcance de uma URL: código, views, testes e o próprio banco.
 */

require __DIR__ . '/../app/servidor.php';

responder(Requisicao::deGlobais())->emitir();
