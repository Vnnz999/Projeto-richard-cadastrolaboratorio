<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use App\Domain\Pessoa;
use App\Repository\PessoaRepository;

/**
 * A segunda implementação de PessoaRepository: a mesma coleção, sem SQL.
 *
 * Vive junto dos testes porque é um dublê, e existe para provar que as seis
 * promessas da interface não dependem do banco (cap. 9, LSP). As duas coisas
 * que copiamos do SQLite são as que a interface já promete: todos() ordena por
 * nome sem diferenciar maiúsculas (id como desempate) e cpf é único. Sem isso
 * o dublê seria mais permissivo que o original, e um dublê permissivo esconde
 * falha em vez de revelar.
 */
final class PessoaRepositoryEmMemoria implements PessoaRepository
{
    /** @var array<int, Pessoa> */
    private array $pessoas = [];

    private int $proximoId = 1;

    public function todos(): array
    {
        $pessoas = array_values($this->pessoas);

        usort($pessoas, static function (Pessoa $a, Pessoa $b): int {
            $porNome = strcasecmp($a->nome(), $b->nome());

            return $porNome !== 0 ? $porNome : (int) $a->id() <=> (int) $b->id();
        });

        return $pessoas;
    }

    public function buscar(int $id): ?Pessoa
    {
        return $this->pessoas[$id] ?? null;
    }

    public function buscarPorCpf(string $cpf): ?Pessoa
    {
        foreach ($this->pessoas as $pessoa) {
            if ($pessoa->cpf()->digitos() === $cpf) {
                return $pessoa;
            }
        }

        return null;
    }

    public function criar(Pessoa $pessoa): Pessoa
    {
        $this->recusarCpfRepetido($pessoa->cpf()->digitos());

        $gravada = $pessoa->comId($this->proximoId++);
        $this->pessoas[(int) $gravada->id()] = $gravada;

        return $gravada;
    }

    public function atualizar(Pessoa $pessoa): bool
    {
        $id = (int) $pessoa->id();

        if (!isset($this->pessoas[$id])) {
            return false;
        }

        $this->recusarCpfRepetido($pessoa->cpf()->digitos(), $id);
        $this->pessoas[$id] = $pessoa;

        return true;
    }

    public function remover(int $id): bool
    {
        if (!isset($this->pessoas[$id])) {
            return false;
        }

        unset($this->pessoas[$id]);

        return true;
    }

    /**
     * A única promessa que não vem da interface, e sim do esquema: cpf UNIQUE.
     * Lança o mesmo tipo de erro do PDO para que o contrato valha nos dois.
     */
    private function recusarCpfRepetido(string $cpf, int $ignorarId = 0): void
    {
        $existente = $this->buscarPorCpf($cpf);

        if ($existente !== null && (int) $existente->id() !== $ignorarId) {
            throw new PDOException('UNIQUE constraint failed: pessoas.cpf', 23000);
        }
    }
}
