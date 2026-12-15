<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/pessoas.php';

/**
 * A mesma coleção, sem SQL. Vive junto dos testes porque é um dublê: serve
 * para provar que o contrato de Pessoas não depende do banco.
 */
final class PessoasEmMemoria implements Pessoas
{
    /** @var array<int, Pessoa> */
    private array $pessoas = [];

    private int $proximoId = 1;

    public function todas(): array
    {
        $pessoas = array_values($this->pessoas);

        usort(
            $pessoas,
            static fn (Pessoa $a, Pessoa $b): int => strcmp($a->nome, $b->nome)
        );

        return $pessoas;
    }

    public function porId(int $id): ?Pessoa
    {
        return $this->pessoas[$id] ?? null;
    }

    public function inserir(Pessoa $pessoa): Pessoa
    {
        $id = $this->proximoId++;
        $gravada = new Pessoa(
            $id,
            $pessoa->nome,
            $pessoa->cpf,
            $pessoa->rg,
            $pessoa->nomeGenitora,
        );

        $this->pessoas[$id] = $gravada;

        return $gravada;
    }

    public function atualizar(Pessoa $pessoa): void
    {
        if (!isset($this->pessoas[$pessoa->id])) {
            return;
        }

        $this->pessoas[$pessoa->id] = $pessoa;
    }

    public function excluir(int $id): void
    {
        unset($this->pessoas[$id]);
    }

    public function cpfEmUso(string $cpf, int $id): bool
    {
        foreach ($this->pessoas as $pessoa) {
            if ($pessoa->id !== $id && $pessoa->cpf === $cpf) {
                return true;
            }
        }

        return false;
    }
}
