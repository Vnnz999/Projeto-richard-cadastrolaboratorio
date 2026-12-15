<?php

declare(strict_types=1);

/**
 * A composição, em um arquivo só.
 *
 * Abrir o banco, escolher a implementação de Pessoas, montar os dois
 * controladores, registrar as rotas, despachar, traduzir erro. O site e a API
 * compartilham a mesma coleção; a diferença entre eles é a tabela de rotas.
 */

require_once __DIR__ . '/http.php';
require_once __DIR__ . '/erros.php';
require_once __DIR__ . '/rotas.php';
require_once __DIR__ . '/validacao.php';
require_once __DIR__ . '/banco.php';
require_once __DIR__ . '/pessoas.php';
require_once __DIR__ . '/visao.php';
require_once __DIR__ . '/site.php';
require_once __DIR__ . '/api.php';

/** Uma linha por endereço. Nenhum `if` sobre ação, nenhum método em string. */
function registrarRotas(Roteador $roteador, ControladorSite $site, ControladorApi $api): void
{
    $roteador->get('/', static fn (Requisicao $requisicao): Resposta => $site->lista($requisicao));
    $roteador->get(
        '/editar/{id}',
        static fn (Requisicao $requisicao, array $parametros): Resposta
            => $site->formulario((int) $parametros['id']),
    );
    $roteador->post('/salvar', static fn (Requisicao $requisicao): Resposta => $site->salvar($requisicao));
    $roteador->post(
        '/atualizar',
        static fn (Requisicao $requisicao): Resposta => $site->atualizar($requisicao),
    );
    $roteador->post('/excluir', static fn (Requisicao $requisicao): Resposta => $site->excluir($requisicao));

    $roteador->get('/api/pessoas', static fn (): Resposta => $api->listar());
    $roteador->post('/api/pessoas', static fn (Requisicao $requisicao): Resposta => $api->criar($requisicao));
    $roteador->get(
        '/api/pessoas/{id}',
        static fn (Requisicao $requisicao, array $parametros): Resposta
            => $api->ver((int) $parametros['id']),
    );
    $roteador->put(
        '/api/pessoas/{id}',
        static fn (Requisicao $requisicao, array $parametros): Resposta
            => $api->atualizar($requisicao, (int) $parametros['id']),
    );
    $roteador->delete(
        '/api/pessoas/{id}',
        static fn (Requisicao $requisicao, array $parametros): Resposta
            => $api->remover((int) $parametros['id']),
    );
}

/** Do pedido à resposta. O único lugar que conhece banco, controladores e erro. */
function responder(Requisicao $requisicao): Resposta
{
    $caminho = $requisicao->caminho();
    $paraApi = $caminho === '/api' || str_starts_with($caminho, '/api/');

    try {
        $pdo = abrirBanco();
        criarEsquema($pdo);
        $pessoas = new PessoasNoBanco($pdo);

        $roteador = new Roteador();
        registrarRotas($roteador, new ControladorSite($pessoas), new ControladorApi($pessoas));

        return $roteador->despachar($requisicao);
    } catch (Throwable $erro) {
        return traduzir($erro, $paraApi);
    }
}
