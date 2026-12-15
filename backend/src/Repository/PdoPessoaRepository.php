<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Cpf;
use App\Domain\Pessoa;
use PDO;

final class PdoPessoaRepository implements PessoaRepository
{
    private const COLUMNS = 'id, nome, cpf, rg, nome_genitora';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function todos(): array
    {
        $statement = $this->pdo->query(
            'SELECT ' . self::COLUMNS . ' FROM pessoas ORDER BY nome COLLATE NOCASE, id',
        );

        return array_map([$this, 'hydrate'], $statement->fetchAll());
    }

    public function buscar(int $id): ?Pessoa
    {
        $statement = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM pessoas WHERE id = :id');
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    public function buscarPorCpf(string $cpf): ?Pessoa
    {
        $statement = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM pessoas WHERE cpf = :cpf');
        $statement->execute(['cpf' => $cpf]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    public function criar(Pessoa $pessoa): Pessoa
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO pessoas (nome, cpf, rg, nome_genitora) VALUES (:nome, :cpf, :rg, :nome_genitora)',
        );

        $statement->execute($this->toParameters($pessoa));

        return $pessoa->comId((int) $this->pdo->lastInsertId());
    }

    public function atualizar(Pessoa $pessoa): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE pessoas
                SET nome = :nome,
                    cpf = :cpf,
                    rg = :rg,
                    nome_genitora = :nome_genitora,
                    atualizado_em = strftime(\'%Y-%m-%dT%H:%M:%SZ\', \'now\')
              WHERE id = :id',
        );

        $statement->execute($this->toParameters($pessoa) + ['id' => $pessoa->id()]);

        return $statement->rowCount() > 0;
    }

    public function remover(int $id): bool
    {
        $statement = $this->pdo->prepare('DELETE FROM pessoas WHERE id = :id');
        $statement->execute(['id' => $id]);

        return $statement->rowCount() > 0;
    }

    /**
     * @return array<string, string>
     */
    private function toParameters(Pessoa $pessoa): array
    {
        return [
            'nome' => $pessoa->nome(),
            'cpf' => $pessoa->cpf()->digitos(),
            'rg' => $pessoa->rg(),
            'nome_genitora' => $pessoa->nomeGenitora(),
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): Pessoa
    {
        return new Pessoa(
            (int) $row['id'],
            (string) $row['nome'],
            new Cpf((string) $row['cpf']),
            (string) $row['rg'],
            (string) $row['nome_genitora'],
        );
    }
}
