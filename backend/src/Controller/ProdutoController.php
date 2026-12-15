<?php

declare(strict_types=1);

namespace App\Controller;

use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Http\Request;
use App\Http\Response;
use PDO;

final class ProdutoController
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function index(): Response
    {
        $rows = $this->pdo->query('SELECT id, nome, categoria, descricao, preco, estoque FROM produtos ORDER BY nome COLLATE NOCASE')->fetchAll();
        $rows = array_map(fn (array $row): array => $this->formatar($row), $rows);

        return Response::json(['data' => $rows, 'meta' => ['total' => count($rows)]]);
    }

    public function store(Request $request): Response
    {
        $dados = $this->validar($request->json());
        $statement = $this->pdo->prepare('INSERT INTO produtos (nome, categoria, descricao, preco, estoque) VALUES (:nome, :categoria, :descricao, :preco, :estoque)');
        $statement->execute($dados);
        $id = (int) $this->pdo->lastInsertId();

        return Response::json(['data' => $this->buscarLinha($id)], 201, ['Location' => '/produtos/' . $id]);
    }

    public function update(Request $request, int $id): Response
    {
        $this->buscarLinha($id);
        $dados = $this->validar($request->json());
        $dados['id'] = $id;
        $statement = $this->pdo->prepare('UPDATE produtos SET nome = :nome, categoria = :categoria, descricao = :descricao, preco = :preco, estoque = :estoque WHERE id = :id');
        $statement->execute($dados);

        return Response::json(['data' => $this->buscarLinha($id)]);
    }

    public function destroy(int $id): Response
    {
        $this->buscarLinha($id);
        $statement = $this->pdo->prepare('DELETE FROM produtos WHERE id = :id');
        $statement->execute(['id' => $id]);

        return Response::noContent();
    }

    private function buscarLinha(int $id): array
    {
        $statement = $this->pdo->prepare('SELECT id, nome, categoria, descricao, preco, estoque FROM produtos WHERE id = :id');
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();

        if ($row === false) {
            throw new NotFoundException('Produto não encontrado.');
        }

        return $this->formatar($row);
    }

    /** @param array<string, mixed> $dados @return array<string, mixed> */
    private function validar(array $dados): array
    {
        $nome = trim((string) ($dados['nome'] ?? ''));
        $categoria = trim((string) ($dados['categoria'] ?? ''));
        $descricao = trim((string) ($dados['descricao'] ?? ''));
        $preco = filter_var($dados['preco'] ?? null, FILTER_VALIDATE_FLOAT);
        $estoque = filter_var($dados['estoque'] ?? null, FILTER_VALIDATE_INT);
        $erros = [];

        if (mb_strlen($nome) < 2) $erros['nome'] = 'Informe o nome do produto.';
        if (mb_strlen($nome) > 120) $erros['nome'] = 'O nome deve ter no máximo 120 caracteres.';
        if (mb_strlen($categoria) < 2) $erros['categoria'] = 'Informe a categoria.';
        if ($descricao !== '' && mb_strlen($descricao) > 300) $erros['descricao'] = 'A descrição deve ter no máximo 300 caracteres.';
        if ($preco === false || $preco <= 0) $erros['preco'] = 'Informe um preço válido maior que zero.';
        if ($estoque === false || $estoque < 0) $erros['estoque'] = 'Informe um estoque válido.';

        if ($erros !== []) throw new ValidationException($erros);

        return [
            'nome' => $nome,
            'categoria' => $categoria,
            'descricao' => $descricao,
            'preco' => round((float) $preco, 2),
            'estoque' => (int) $estoque,
        ];
    }

    /** @param array<string, mixed> $row */
    private function formatar(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'nome' => (string) $row['nome'],
            'categoria' => (string) $row['categoria'],
            'descricao' => (string) $row['descricao'],
            'preco' => (float) $row['preco'],
            'estoque' => (int) $row['estoque'],
        ];
    }
}
