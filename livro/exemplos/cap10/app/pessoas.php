<?php

declare(strict_types=1);

/**
 * A coleção de pessoas e o tipo que ela devolve.
 *
 * Pessoas é a pergunta; PessoasNoBanco é uma resposta. O SQL deste app mora
 * aqui, e em nenhum outro lugar. Incluir o arquivo não abre conexão: a classe
 * usa apenas o PDO que recebe pronto no construtor.
 */

/** Uma pessoa do cadastro. O id 0 significa "ainda não gravada". */
final class Pessoa
{
    public function __construct(
        public readonly int $id,
        public readonly string $nome,
        public readonly string $cpf,
        public readonly string $rg,
        public readonly string $nomeGenitora,
    ) {
    }

    /** @param array<string, mixed> $dados */
    public static function deArray(array $dados): self
    {
        return new self(
            (int) ($dados['id'] ?? 0),
            (string) ($dados['nome'] ?? ''),
            (string) ($dados['cpf'] ?? ''),
            (string) ($dados['rg'] ?? ''),
            (string) ($dados['nome_genitora'] ?? ''),
        );
    }

    /** @return array<string, int|string> */
    public function paraArray(): array
    {
        return [
            'id' => $this->id,
            'nome' => $this->nome,
            'cpf' => $this->cpf,
            'rg' => $this->rg,
            'nome_genitora' => $this->nomeGenitora,
        ];
    }
}

/**
 * As seis perguntas que o cadastro faz sobre pessoas. Nada além disso: quem
 * precisar de outra pergunta acrescenta um método, com nome de pergunta.
 */
interface Pessoas
{
    /** @return list<Pessoa> */
    public function todas(): array;

    public function porId(int $id): ?Pessoa;

    public function inserir(Pessoa $pessoa): Pessoa;

    public function atualizar(Pessoa $pessoa): void;

    public function excluir(int $id): void;

    public function cpfEmUso(string $cpf, int $id): bool;
}

/** A resposta que fala SQLite. Recebe a conexão pronta e não abre nenhuma. */
final class PessoasNoBanco implements Pessoas
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function todas(): array
    {
        $linhas = $this->pdo->query('SELECT * FROM pessoas ORDER BY nome')->fetchAll();

        return array_map(Pessoa::deArray(...), $linhas);
    }

    public function porId(int $id): ?Pessoa
    {
        $consulta = $this->pdo->prepare('SELECT * FROM pessoas WHERE id = ?');
        $consulta->execute([$id]);
        $linha = $consulta->fetch();

        return $linha === false ? null : Pessoa::deArray($linha);
    }

    public function inserir(Pessoa $pessoa): Pessoa
    {
        $consulta = $this->pdo->prepare(
            'INSERT INTO pessoas (nome, cpf, rg, nome_genitora) VALUES (?, ?, ?, ?)'
        );

        $consulta->execute([
            $pessoa->nome,
            $pessoa->cpf,
            $pessoa->rg,
            $pessoa->nomeGenitora,
        ]);

        return new Pessoa(
            (int) $this->pdo->lastInsertId(),
            $pessoa->nome,
            $pessoa->cpf,
            $pessoa->rg,
            $pessoa->nomeGenitora,
        );
    }

    public function atualizar(Pessoa $pessoa): void
    {
        $consulta = $this->pdo->prepare(
            'UPDATE pessoas SET nome = ?, cpf = ?, rg = ?, nome_genitora = ? WHERE id = ?'
        );

        $consulta->execute([
            $pessoa->nome,
            $pessoa->cpf,
            $pessoa->rg,
            $pessoa->nomeGenitora,
            $pessoa->id,
        ]);
    }

    public function excluir(int $id): void
    {
        $this->pdo->prepare('DELETE FROM pessoas WHERE id = ?')->execute([$id]);
    }

    public function cpfEmUso(string $cpf, int $id): bool
    {
        $consulta = $this->pdo->prepare('SELECT id FROM pessoas WHERE cpf = ? AND id <> ?');
        $consulta->execute([$cpf, $id]);

        return $consulta->fetch() !== false;
    }
}
