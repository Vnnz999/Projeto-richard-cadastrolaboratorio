<?php

declare(strict_types=1);

/**
 * O site: as cinco páginas do cadastro, agora devolvendo Resposta.
 *
 * Nenhum método imprime, chama header() ou dá exit. Recebe a requisição,
 * pergunta à coleção e devolve o que deve sair. Quem decide o status é o
 * método, no valor que ele constrói.
 */
final class ControladorSite
{
    public function __construct(private readonly Pessoas $pessoas)
    {
    }

    /** GET / : formulário vazio e a lista completa. */
    public function lista(Requisicao $requisicao): Resposta
    {
        $aviso = $this->avisos()[$requisicao->consulta('msg')] ?? '';

        return $this->pagina($this->emBranco(), [], $aviso);
    }

    /** GET /editar/{id} : formulário preenchido, ou 404. */
    public function formulario(int $id): Resposta
    {
        $pessoa = $this->pessoas->porId($id);

        if ($pessoa === null) {
            throw new ErroHttp(404, 'not_found', 'Pessoa não encontrada.');
        }

        return $this->pagina($pessoa->paraArray(), []);
    }

    /** POST /salvar : cadastro novo. */
    public function salvar(Requisicao $requisicao): Resposta
    {
        return $this->gravar($requisicao, 0, 'criado');
    }

    /** POST /atualizar : edição de quem já tem id. */
    public function atualizar(Requisicao $requisicao): Resposta
    {
        return $this->gravar($requisicao, (int) $requisicao->campo('id'), 'editado');
    }

    /** POST /excluir : remove e volta para a lista. */
    public function excluir(Requisicao $requisicao): Resposta
    {
        $this->pessoas->excluir((int) $requisicao->campo('id'));

        return Resposta::redirecionar('/?msg=excluido');
    }

    private function gravar(Requisicao $requisicao, int $id, string $aviso): Resposta
    {
        $valores = [
            'id' => $id,
            'nome' => $requisicao->campo('nome'),
            'cpf' => $requisicao->campo('cpf'),
            'rg' => $requisicao->campo('rg'),
            'nome_genitora' => $requisicao->campo('nome_genitora'),
        ];

        [$dados, $erros] = validar($valores, $id, $this->pessoas->cpfEmUso(...));

        if ($erros !== []) {
            return $this->pagina($dados, $erros, '', 422);
        }

        $pessoa = Pessoa::deArray($dados);

        if ($id === 0) {
            $this->pessoas->inserir($pessoa);
        } else {
            $this->pessoas->atualizar($pessoa);
        }

        return Resposta::redirecionar('/?msg=' . $aviso);
    }

    /**
     * A página inteira: formulário, lista e os recados do topo.
     *
     * @param array<string, mixed>  $valores
     * @param array<string, string> $erros
     */
    private function pagina(
        array $valores,
        array $erros,
        string $aviso = '',
        int $status = 200,
    ): Resposta {
        $formulario = visao('formulario', [
            'valores' => $valores,
            'erros' => $erros,
            'editando' => (int) $valores['id'] > 0,
        ]);

        $corpo = visao('layout', [
            'titulo' => 'Cadastro de pessoas',
            'aviso' => $aviso,
            'erro' => $erros['geral'] ?? '',
            'conteudo' => $formulario . visao('tabela', ['pessoas' => $this->pessoas->todas()]),
        ]);

        return Resposta::html($corpo, $status);
    }

    /** @return array<string, string> */
    private function avisos(): array
    {
        return [
            'criado' => 'Pessoa cadastrada.',
            'editado' => 'Dados atualizados.',
            'excluido' => 'Pessoa removida.',
        ];
    }

    /** @return array<string, mixed> */
    private function emBranco(): array
    {
        return ['id' => 0, 'nome' => '', 'cpf' => '', 'rg' => '', 'nome_genitora' => ''];
    }
}
