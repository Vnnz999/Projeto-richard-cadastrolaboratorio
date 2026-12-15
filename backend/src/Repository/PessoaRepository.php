<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Pessoa;

/**
 * Contrato de persistência. O serviço depende desta abstração,
 * permitindo trocar SQLite por MySQL sem alterar as regras de negócio.
 */
interface PessoaRepository
{
    /**
     * @return Pessoa[]
     */
    public function todos(): array;

    public function buscar(int $id): ?Pessoa;

    public function buscarPorCpf(string $cpf): ?Pessoa;

    public function criar(Pessoa $pessoa): Pessoa;

    /**
     * @return bool true quando o registro existia e foi alterado
     */
    public function atualizar(Pessoa $pessoa): bool;

    /**
     * @return bool true quando o registro existia e foi removido
     */
    public function remover(int $id): bool;
}
