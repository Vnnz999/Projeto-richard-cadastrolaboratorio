<?php

declare(strict_types=1);

namespace App\Http;

use App\Domain\Pessoa;

/**
 * Converte a entidade no contrato JSON da API.
 * Fica na camada HTTP para que o domínio não conheça o formato de resposta.
 */
final class PessoaPresenter
{
    /**
     * @return array{id: int|null, nome: string, cpf: string, rg: string, nome_genitora: string}
     */
    public static function toArray(Pessoa $pessoa): array
    {
        return [
            'id' => $pessoa->id(),
            'nome' => $pessoa->nome(),
            'cpf' => $pessoa->cpf()->digitos(),
            'rg' => $pessoa->rg(),
            'nome_genitora' => $pessoa->nomeGenitora(),
        ];
    }
}
