<?php

declare(strict_types=1);

namespace App\Controller;

use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Http\Request;
use App\Http\Response;
use PDO;

final class PedidoController
{
    private const STATUS_FINAL = ['Cancelado', 'Entregue'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function index(): Response
    {
        $sql = 'SELECT pe.id, pe.pessoa_id, ps.nome AS pessoa, pe.produto_id,
                       pr.nome AS produto, pe.quantidade, pe.status, pe.criado_em,
                       pr.preco, (pr.preco * pe.quantidade) AS total
                  FROM pedidos pe
                  JOIN pessoas ps ON ps.id = pe.pessoa_id
                  JOIN produtos pr ON pr.id = pe.produto_id
                 ORDER BY pe.id DESC';
        $rows = $this->pdo->query($sql)->fetchAll();

        return Response::json(['data' => $rows, 'meta' => ['total' => count($rows)]]);
    }

    public function store(Request $request): Response
    {
        $dados = $this->validarDados($request->json());

        $pessoa = $this->existe('pessoas', (int) $dados['pessoa_id']);
        $produto = $this->existe('produtos', (int) $dados['produto_id']);
        if ($pessoa === false) throw new ValidationException(['pessoa_id' => 'Selecione uma pessoa válida.']);
        if ($produto === false) throw new ValidationException(['produto_id' => 'Selecione um produto válido.']);
        if ((int) $produto['estoque'] < (int) $dados['quantidade']) {
            throw new ValidationException(['quantidade' => 'Quantidade maior que o estoque disponível.']);
        }

        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare('INSERT INTO pedidos (pessoa_id, produto_id, quantidade, status) VALUES (:pessoa_id, :produto_id, :quantidade, :status)');
            $statement->execute($dados);
            $id = (int) $this->pdo->lastInsertId();

            $baixar = $this->pdo->prepare('UPDATE produtos SET estoque = estoque - :quantidade WHERE id = :id');
            $baixar->execute(['quantidade' => (int) $dados['quantidade'], 'id' => (int) $dados['produto_id']]);
            $this->pdo->commit();
        } catch (\Throwable $erro) {
            $this->pdo->rollBack();
            throw $erro;
        }

        return Response::json(['data' => $this->buscarLinha($id)], 201, ['Location' => '/pedidos/' . $id]);
    }

    public function storeBatch(Request $request): Response
    {
        $dados = $request->json();
        $pessoaId = filter_var($dados['pessoa_id'] ?? null, FILTER_VALIDATE_INT);
        $itensRecebidos = $dados['itens'] ?? null;
        $erros = [];

        if ($pessoaId === false || $pessoaId <= 0) {
            $erros['pessoa_id'] = 'Selecione uma pessoa.';
        }

        if (!is_array($itensRecebidos) || $itensRecebidos === []) {
            $erros['itens'] = 'Adicione pelo menos um produto ao carrinho.';
        }

        if ($erros !== []) {
            throw new ValidationException($erros);
        }

        $pessoa = $this->existe('pessoas', (int) $pessoaId);
        if ($pessoa === false) {
            throw new ValidationException(['pessoa_id' => 'Selecione uma pessoa válida.']);
        }

        $itens = [];
        foreach ($itensRecebidos as $indice => $item) {
            if (!is_array($item)) {
                throw new ValidationException(["itens.$indice" => 'Produto inválido.']);
            }

            $produtoId = filter_var($item['produto_id'] ?? null, FILTER_VALIDATE_INT);
            $quantidade = filter_var($item['quantidade'] ?? null, FILTER_VALIDATE_INT);

            if ($produtoId === false || $produtoId <= 0) {
                throw new ValidationException(["itens.$indice" => 'Selecione um produto válido.']);
            }

            if ($quantidade === false || $quantidade <= 0) {
                throw new ValidationException(["itens.$indice" => 'Informe uma quantidade válida.']);
            }

            $itens[$produtoId] = ($itens[$produtoId] ?? 0) + $quantidade;
        }

        $idsCriados = [];
        $this->pdo->beginTransaction();
        try {
            foreach ($itens as $produtoId => $quantidade) {
                $produto = $this->existe('produtos', (int) $produtoId);
                if ($produto === false) {
                    throw new ValidationException(['itens' => 'Um dos produtos não está mais disponível.']);
                }

                if ((int) $produto['estoque'] < $quantidade) {
                    throw new ValidationException([
                        'itens' => sprintf('Estoque insuficiente para %s.', (string) $produto['nome']),
                    ]);
                }

                $statement = $this->pdo->prepare(
                    'INSERT INTO pedidos (pessoa_id, produto_id, quantidade, status)
                     VALUES (:pessoa_id, :produto_id, :quantidade, \'Pendente\')',
                );
                $statement->execute([
                    'pessoa_id' => (int) $pessoaId,
                    'produto_id' => (int) $produtoId,
                    'quantidade' => $quantidade,
                ]);
                $idsCriados[] = (int) $this->pdo->lastInsertId();

                $baixar = $this->pdo->prepare(
                    'UPDATE produtos SET estoque = estoque - :quantidade WHERE id = :id',
                );
                $baixar->execute(['quantidade' => $quantidade, 'id' => (int) $produtoId]);
            }

            $this->pdo->commit();
        } catch (\Throwable $erro) {
            $this->pdo->rollBack();
            throw $erro;
        }

        $pedidos = array_map(fn (int $id): array => $this->buscarLinha($id), $idsCriados);

        return Response::json(['data' => $pedidos, 'meta' => ['total' => count($pedidos)]], 201);
    }

    public function updateStatus(Request $request, int $id): Response
    {
        $atual = $this->buscarLinha($id);
        $dados = $request->json();
        $status = trim((string) ($dados['status'] ?? ''));

        if ($atual['status'] !== 'Pendente') {
            throw new ValidationException(['status' => 'Só é possível alterar pedidos pendentes.']);
        }

        if (!in_array($status, self::STATUS_FINAL, true)) {
            throw new ValidationException(['status' => 'O pedido pode ser marcado como entregue ou cancelado.']);
        }

        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare('UPDATE pedidos SET status = :status WHERE id = :id');
            $statement->execute(['status' => $status, 'id' => $id]);

            if ($status === 'Cancelado') {
                $devolver = $this->pdo->prepare('UPDATE produtos SET estoque = estoque + :quantidade WHERE id = :id');
                $devolver->execute([
                    'quantidade' => (int) $atual['quantidade'],
                    'id' => (int) $atual['produto_id'],
                ]);
            }

            $this->pdo->commit();
        } catch (\Throwable $erro) {
            $this->pdo->rollBack();
            throw $erro;
        }

        return Response::json(['data' => $this->buscarLinha($id)]);
    }

    public function destroy(int $id): Response
    {
        $pedido = $this->buscarLinha($id);

        $this->pdo->beginTransaction();
        try {
            if ($pedido['status'] !== 'Cancelado') {
                $devolver = $this->pdo->prepare('UPDATE produtos SET estoque = estoque + :quantidade WHERE id = :id');
                $devolver->execute(['quantidade' => (int) $pedido['quantidade'], 'id' => (int) $pedido['produto_id']]);
            }

            $remover = $this->pdo->prepare('DELETE FROM pedidos WHERE id = :id');
            $remover->execute(['id' => $id]);
            $this->pdo->commit();
        } catch (\Throwable $erro) {
            $this->pdo->rollBack();
            throw $erro;
        }

        return Response::noContent();
    }

    /** @param array<string, mixed> $dados @return array<string, mixed> */
    private function validarDados(array $dados): array
    {
        $pessoaId = filter_var($dados['pessoa_id'] ?? null, FILTER_VALIDATE_INT);
        $produtoId = filter_var($dados['produto_id'] ?? null, FILTER_VALIDATE_INT);
        $quantidade = filter_var($dados['quantidade'] ?? null, FILTER_VALIDATE_INT);
        $erros = [];

        if ($pessoaId === false || $pessoaId <= 0) $erros['pessoa_id'] = 'Selecione uma pessoa.';
        if ($produtoId === false || $produtoId <= 0) $erros['produto_id'] = 'Selecione um produto.';
        if ($quantidade === false || $quantidade <= 0) $erros['quantidade'] = 'Informe uma quantidade válida.';
        if ($erros !== []) throw new ValidationException($erros);

        return [
            'pessoa_id' => (int) $pessoaId,
            'produto_id' => (int) $produtoId,
            'quantidade' => (int) $quantidade,
            'status' => 'Pendente',
        ];
    }

    private function existe(string $tabela, int $id): array|false
    {
        $permitida = ['pessoas', 'produtos'];
        if (!in_array($tabela, $permitida, true)) return false;
        $statement = $this->pdo->prepare('SELECT * FROM ' . $tabela . ' WHERE id = :id');
        $statement->execute(['id' => $id]);
        return $statement->fetch();
    }

    private function buscarLinha(int $id): array
    {
        $sql = 'SELECT pe.id, pe.pessoa_id, ps.nome AS pessoa, pe.produto_id,
                       pr.nome AS produto, pe.quantidade, pe.status, pe.criado_em,
                       pr.preco, (pr.preco * pe.quantidade) AS total
                  FROM pedidos pe
                  JOIN pessoas ps ON ps.id = pe.pessoa_id
                  JOIN produtos pr ON pr.id = pe.produto_id
                 WHERE pe.id = :id';
        $statement = $this->pdo->prepare($sql);
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();

        if ($row === false) throw new NotFoundException('Pedido não encontrado.');
        return $row;
    }
}
