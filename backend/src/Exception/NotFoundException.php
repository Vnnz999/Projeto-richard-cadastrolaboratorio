<?php

declare(strict_types=1);

namespace App\Exception;

use RuntimeException;

/**
 * A pessoa procurada não existe. Não carrega status HTTP:
 * a tradução para 404 fica em App\Http\ErrorHandler.
 */
final class NotFoundException extends RuntimeException
{
    public function __construct(string $message = 'Recurso não encontrado.')
    {
        parent::__construct($message);
    }
}
