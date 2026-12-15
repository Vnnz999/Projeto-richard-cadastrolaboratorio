<?php

declare(strict_types=1);

/**
 * A mesma coleção, respondendo JSON.
 *
 * Este é o segundo consumidor de Pessoas que o capítulo 9 prometeu. A classe
 * não sabe HTML, não chama header() e não lê $_POST: recebe Requisicao, monta
 * Resposta, e deixa o resto do HTTP para quem emite.
 */
final class ControladorApi
{
    public function __construct(private readonly Pessoas $pessoas)
    {
    }

    /** GET /api/pessoas */
    public function listar(): Resposta
    {
        $dados = array_map(
            static fn (Pessoa $pessoa): array => $pessoa->paraArray(),
            $this->pessoas->todas(),
        );

        return Resposta::json([
            'data' => $dados,
            'meta' => ['total' => count($dados)],
        ]);
    }

    /** GET /api/pessoas/{id} */
    public function ver(int $id): Resposta
    {
        return Resposta::json(['data' => $this->encontrar($id)->paraArray()]);
    }

    /** POST /api/pessoas : 201 com o recurso novo e o endereço dele. */
    public function criar(Requisicao $requisicao): Resposta
    {
        $pessoa = $this->pessoas->inserir($this->validada($requisicao->dadosJson(), 0));

        return Resposta::json(
            ['data' => $pessoa->paraArray()],
            201,
            ['Location' => '/api/pessoas/' . $pessoa->id],
        );
    }

    /** PUT /api/pessoas/{id} */
    public function atualizar(Requisicao $requisicao, int $id): Resposta
    {
        $this->encontrar($id);
        $pessoa = $this->validada($requisicao->dadosJson(), $id);
        $this->pessoas->atualizar($pessoa);

        return Resposta::json(['data' => $pessoa->paraArray()]);
    }

    /** DELETE /api/pessoas/{id} : 204, sem corpo. */
    public function remover(int $id): Resposta
    {
        $this->encontrar($id);
        $this->pessoas->excluir($id);

        return Resposta::vazio();
    }

    private function encontrar(int $id): Pessoa
    {
        $pessoa = $this->pessoas->porId($id);

        if ($pessoa === null) {
            throw new ErroHttp(404, 'not_found', 'Pessoa não encontrada.');
        }

        return $pessoa;
    }

    /**
     * Valida o corpo e devolve a pessoa pronta. Erro vira 422 com os campos.
     *
     * @param array<string, mixed> $dados
     */
    private function validada(array $dados, int $id): Pessoa
    {
        $campos = [
            'id' => $id,
            'nome' => $this->texto($dados['nome'] ?? ''),
            'cpf' => $this->texto($dados['cpf'] ?? ''),
            'rg' => $this->texto($dados['rg'] ?? ''),
            'nome_genitora' => $this->texto($dados['nome_genitora'] ?? ''),
        ];

        [$limpos, $erros] = validar($campos, $id, $this->pessoas->cpfEmUso(...));

        if ($erros !== []) {
            throw new ErroHttp(422, 'validation_error', 'Existem campos inválidos na requisição.', $erros);
        }

        return Pessoa::deArray($limpos);
    }

    /** JSON aceita número, texto e null. Array e objeto não são texto. */
    private function texto(mixed $valor): string
    {
        return is_scalar($valor) ? trim((string) $valor) : '';
    }
}
