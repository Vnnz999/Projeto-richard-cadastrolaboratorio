<?php

declare(strict_types=1);

require __DIR__ . '/assertivas.php';
require __DIR__ . '/http.php';

define('URL', rtrim(getenv('APP_URL') ?: 'http://localhost:8080', '/'));
define('BANCO', getenv('DB_PATH') ?: '/var/lib/cadastro/pessoas.sqlite');

// ------------------------------------------------------------------ apoio
/** Uma página do site: GET sem corpo, ou POST de formulário. */
function pagina(string $caminho = '/', ?array $formulario = null): array
{
    if ($formulario === null) {
        return requisitar(URL . $caminho);
    }

    return requisitar(
        URL . $caminho,
        'POST',
        http_build_query($formulario),
        ['Content-Type' => 'application/x-www-form-urlencoded'],
    );
}

/** Um pedido à API, com corpo JSON por padrão, como um cliente de verdade. */
function api(string $metodo, string $caminho, ?array $dados = null, array $cabecalhos = []): array
{
    $corpo = $dados === null ? null : json_encode($dados, JSON_UNESCAPED_UNICODE);

    return requisitar(URL . $caminho, $metodo, $corpo, $cabecalhos + [
        'Content-Type' => 'application/json',
    ]);
}

/** @return array<string, mixed> */
function jsonDaResposta(array $resposta): array
{
    $dados = json_decode($resposta['corpo'], true);

    return is_array($dados) ? $dados : [];
}

/**
 * O corpo de um cadastro válido. Cada teste troca o campo que quer testar.
 *
 * @param array<string, mixed> $troca
 * @return array<string, mixed>
 */
function pessoaValida(array $troca = []): array
{
    return $troca + [
        'nome' => 'Maria da Silva',
        'cpf' => '111.444.777-35',
        'rg' => 'MG-1234',
        'nome_genitora' => 'Ana Lima',
    ];
}

/**
 * O teste é dono da sua condição inicial: banco vazio, lista vazia.
 * Roda antes de cada teste, para que a ordem não importe.
 */
function preparar(): void
{
    foreach (glob(BANCO . '*') ?: [] as $arquivo) {
        unlink($arquivo);
    }

    $inicio = pagina();

    afirmarIgual(200, $inicio['status'], 'a página inicial responde');
    afirmarIgual(0, linhasDaLista($inicio['corpo']), 'o banco começa sem ninguém');
}

function cadastrar(
    string $nome,
    string $cpf,
    string $rg = '12.345.678-9',
    string $genitora = 'Ana da Silva',
): array {
    return pagina('/salvar', [
        'id' => '0',
        'nome' => $nome,
        'cpf' => $cpf,
        'rg' => $rg,
        'nome_genitora' => $genitora,
    ]);
}

function atualizar(int $id, string $nome, string $cpf): array
{
    return pagina('/atualizar', [
        'id' => (string) $id,
        'nome' => $nome,
        'cpf' => $cpf,
        'rg' => '12.345.678-9',
        'nome_genitora' => 'Ana da Silva',
    ]);
}

function linhasDaLista(string $html): int
{
    return substr_count($html, 'href="/editar/');
}

// ------------------------------------------------------------------ testes do site
function testeListaVazia(): void
{
    preparar();

    $resposta = pagina();

    afirmarContem(
        'Nenhuma pessoa cadastrada.',
        $resposta['corpo'],
        'avisa que a lista está vazia'
    );
    afirmarNaoContem('<table', $resposta['corpo'], 'não desenha tabela sem gente');
}

function testeCadastro(): void
{
    preparar();

    $resposta = cadastrar('Maria da Silva', '111.444.777-35');

    afirmarIgual(302, $resposta['status'], 'cadastro redireciona');
    afirmarIgual(
        '/?msg=criado',
        $resposta['cabecalhos']['location'] ?? '',
        'redireciona com a mensagem'
    );

    $lista = pagina('/?msg=criado')['corpo'];
    afirmarContem('Pessoa cadastrada.', $lista, 'mostra o aviso');
    afirmarContem('Maria da Silva', $lista, 'mostra a linha da Maria');
    afirmarContem('value=""', $lista, 'devolve o formulário limpo');
    afirmarIgual(1, linhasDaLista($lista), 'a lista tem uma linha');
}

function testeCpfRepetido(): void
{
    preparar();
    cadastrar('Maria da Silva', '111.444.777-35');

    foreach (['111.444.777-35', '11144477735'] as $cpf) {
        $resposta = cadastrar('Outra Pessoa', $cpf);

        afirmarIgual(422, $resposta['status'], "recusa o CPF repetido ($cpf)");
        afirmarContem(
            'Já existe uma pessoa cadastrada com este CPF.',
            $resposta['corpo'],
            'explica o erro no campo'
        );
        afirmarContem('value="Outra Pessoa"', $resposta['corpo'], 'preserva o nome digitado');
    }
}

function testeCpfInvalido(): void
{
    preparar();

    $resposta = cadastrar('Maria da Silva', '111.444.777-36');

    afirmarIgual(422, $resposta['status'], 'recusa CPF com dígito errado');
    afirmarContem('O CPF informado é inválido.', $resposta['corpo'], 'explica o motivo');
    afirmarIgual(0, linhasDaLista($resposta['corpo']), 'não grava nada');
}

function testeNormalizacaoDeEspacos(): void
{
    preparar();

    cadastrar('  Maria   da  Silva  ', '111.444.777-35');

    $lista = pagina()['corpo'];
    afirmarContem('<td>Maria da Silva</td>', $lista, 'cola os espaços repetidos');
}

function testeEdicao(): void
{
    preparar();
    cadastrar('Maria da Silva', '111.444.777-35');

    $formulario = pagina('/editar/1')['corpo'];
    afirmarContem('value="Maria da Silva"', $formulario, 'abre o formulário preenchido');
    afirmarContem('Salvar alterações', $formulario, 'troca o rótulo do botão');

    $resposta = atualizar(1, 'Maria da Silva Santos', '111.444.777-35');
    afirmarIgual(302, $resposta['status'], 'atualização redireciona');

    $lista = pagina('/?msg=editado')['corpo'];
    afirmarContem('Dados atualizados.', $lista, 'mostra o aviso');
    afirmarContem('Maria da Silva Santos', $lista, 'mostra o nome novo');
    afirmarIgual(1, linhasDaLista($lista), 'continua com uma linha só');
}

function testeEdicaoNaoAfetaOutraPessoa(): void
{
    preparar();
    cadastrar('Maria da Silva', '111.444.777-35');
    cadastrar('João Souza', '529.982.247-25');

    atualizar(2, 'João Souza Lima', '529.982.247-25');

    $lista = pagina()['corpo'];
    afirmarContem('Maria da Silva', $lista, 'a primeira pessoa fica intacta');
    afirmarContem('João Souza Lima', $lista, 'a segunda é que muda');
}

function testeExclusao(): void
{
    preparar();
    cadastrar('Maria da Silva', '111.444.777-35');

    $resposta = pagina('/excluir', ['id' => '1']);
    afirmarIgual(302, $resposta['status'], 'exclusão redireciona');

    $lista = pagina('/?msg=excluido')['corpo'];
    afirmarContem('Pessoa removida.', $lista, 'mostra o aviso');
    afirmarContem('Nenhuma pessoa cadastrada.', $lista, 'a lista volta a ficar vazia');
}

function testeIdInexistente(): void
{
    preparar();

    $resposta = pagina('/editar/999');

    afirmarIgual(404, $resposta['status'], 'id que não existe responde 404');
    afirmarContem('Pessoa não encontrada.', $resposta['corpo'], 'explica o erro');
}

function testePersistencia(): void
{
    preparar();
    cadastrar('Maria da Silva', '111.444.777-35');

    $banco = new PDO('sqlite:' . BANCO, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);

    afirmarIgual(
        1,
        (int) $banco->query('SELECT COUNT(*) FROM pessoas')->fetchColumn(),
        'a pessoa foi para o arquivo'
    );
    afirmarIgual(
        '11144477735',
        (string) $banco->query('SELECT cpf FROM pessoas')->fetchColumn(),
        'o CPF é gravado sem máscara'
    );
}

function testeEscapamento(): void
{
    preparar();
    cadastrar('Ana <b>Lima</b> & Cia', '111.444.777-35');

    $lista = pagina()['corpo'];

    afirmarContem(
        'Ana &lt;b&gt;Lima&lt;/b&gt; &amp; Cia',
        $lista,
        'o nome aparece escapado'
    );
    afirmarNaoContem('<b>Lima</b>', $lista, 'o nome não vira marcação');
}

function testeRotaInexistenteDoSite(): void
{
    preparar();

    $resposta = pagina('/nao-existe');

    afirmarIgual(404, $resposta['status'], 'caminho desconhecido responde 404');
    afirmarContem('Rota não encontrada.', $resposta['corpo'], 'explica em HTML');
    afirmarContem('text/html', $resposta['cabecalhos']['content-type'] ?? '', 'o site responde HTML');
}

function testeCodigoForaDaRaiz(): void
{
    preparar();

    foreach (['/banco.php', '/pessoas.php', '/views/layout.php'] as $arquivo) {
        afirmarIgual(
            404,
            pagina($arquivo)['status'],
            "o código não tem URL: $arquivo"
        );
    }

    afirmarIgual(
        200,
        api('GET', '/api/pessoas')['status'],
        'e a API continua respondendo'
    );
}



// ------------------------------------------------------------------ testes da API
function testeApiListaVazia(): void
{
    preparar();

    $resposta = api('GET', '/api/pessoas');

    afirmarIgual(200, $resposta['status'], 'coleção vazia responde 200');
    afirmarContem(
        'application/json',
        $resposta['cabecalhos']['content-type'] ?? '',
        'o tipo anunciado é JSON'
    );
    afirmarIgual(
        ['data' => [], 'meta' => ['total' => 0]],
        jsonDaResposta($resposta),
        'dados vazio e total zero'
    );
}

function testeApiCria(): void
{
    preparar();

    $resposta = api('POST', '/api/pessoas', pessoaValida());
    $corpo = jsonDaResposta($resposta);

    afirmarIgual(201, $resposta['status'], 'cadastro responde 201');
    afirmarIgual(
        '/api/pessoas/1',
        $resposta['cabecalhos']['location'] ?? '',
        'Location aponta para o recurso novo'
    );
    afirmarIgual(1, $corpo['data']['id'] ?? null, 'o corpo traz o id que o banco criou');
    afirmarIgual(
        ['id', 'nome', 'cpf', 'rg', 'nome_genitora'],
        array_keys($corpo['data'] ?? []),
        'as cinco chaves do recurso'
    );
    afirmarIgual(
        '11144477735',
        $corpo['data']['cpf'] ?? '',
        'o CPF sai sem máscara, como é gravado'
    );
}

function testeApiCpfInvalido(): void
{
    preparar();

    $resposta = api('POST', '/api/pessoas', pessoaValida(['cpf' => '111.444.777-36']));
    $corpo = jsonDaResposta($resposta);

    afirmarIgual(422, $resposta['status'], 'CPF inválido responde 422');
    afirmarIgual('validation_error', $corpo['error']['code'] ?? '', 'o erro tem código');
    afirmarContem(
        'inválido',
        $corpo['error']['fields']['cpf'] ?? '',
        'o campo cpf diz o motivo'
    );
    afirmarIgual(
        0,
        jsonDaResposta(api('GET', '/api/pessoas'))['meta']['total'] ?? -1,
        'nada foi gravado'
    );
}

function testeApiCpfRepetido(): void
{
    preparar();
    api('POST', '/api/pessoas', pessoaValida());

    $resposta = api('POST', '/api/pessoas', pessoaValida(['nome' => 'Outra Pessoa']));
    $corpo = jsonDaResposta($resposta);

    afirmarIgual(422, $resposta['status'], 'CPF repetido responde 422');
    afirmarContem(
        'Já existe',
        $corpo['error']['fields']['cpf'] ?? '',
        'o campo cpf explica a duplicata'
    );
}

function testeApiJsonQuebrado(): void
{
    preparar();

    $resposta = requisitar(URL . '/api/pessoas', 'POST', '{"nome":', [
        'Content-Type' => 'application/json',
    ]);

    afirmarIgual(400, $resposta['status'], 'JSON quebrado responde 400');
    afirmarIgual(
        'invalid_json',
        jsonDaResposta($resposta)['error']['code'] ?? '',
        'com código próprio'
    );
}

function testeApiTipoNaoSuportado(): void
{
    preparar();

    $resposta = api('POST', '/api/pessoas', pessoaValida(), [
        'Content-Type' => 'application/x-www-form-urlencoded',
    ]);

    afirmarIgual(415, $resposta['status'], 'corpo de formulário responde 415');
    afirmarIgual(
        'unsupported_media_type',
        jsonDaResposta($resposta)['error']['code'] ?? '',
        'e diz qual tipo aceita'
    );
}

function testeApiVer(): void
{
    preparar();
    api('POST', '/api/pessoas', pessoaValida());

    $resposta = api('GET', '/api/pessoas/1');
    $corpo = jsonDaResposta($resposta);

    afirmarIgual(200, $resposta['status'], 'recurso existente responde 200');
    afirmarIgual('Maria da Silva', $corpo['data']['nome'] ?? '', 'devolve os campos gravados');
    afirmarNaoContem('"meta"', $resposta['corpo'], 'um recurso só não leva meta de lista');
}

function testeApiVerInexistente(): void
{
    preparar();

    $resposta = api('GET', '/api/pessoas/99');

    afirmarIgual(404, $resposta['status'], 'id inexistente responde 404 em JSON');
    afirmarIgual(
        'not_found',
        jsonDaResposta($resposta)['error']['code'] ?? '',
        'com o código do erro'
    );
}

function testeApiAtualiza(): void
{
    preparar();
    api('POST', '/api/pessoas', pessoaValida());

    $resposta = api('PUT', '/api/pessoas/1', pessoaValida(['nome' => 'Maria da Silva Santos']));
    $corpo = jsonDaResposta($resposta);

    afirmarIgual(200, $resposta['status'], 'atualização responde 200');
    afirmarIgual(
        'Maria da Silva Santos',
        $corpo['data']['nome'] ?? '',
        'o corpo devolve o estado novo'
    );
    afirmarIgual(
        'Maria da Silva Santos',
        jsonDaResposta(api('GET', '/api/pessoas/1'))['data']['nome'] ?? '',
        'e o recurso ficou gravado assim'
    );
}

function testeApiAtualizaInexistente(): void
{
    preparar();

    $resposta = api('PUT', '/api/pessoas/99', pessoaValida());

    afirmarIgual(404, $resposta['status'], 'atualizar id inexistente responde 404');
}

function testeApiRemove(): void
{
    preparar();
    api('POST', '/api/pessoas', pessoaValida());

    $resposta = api('DELETE', '/api/pessoas/1');

    afirmarIgual(204, $resposta['status'], 'remoção responde 204');
    afirmarIgual('', $resposta['corpo'], 'e o corpo é vazio');
    afirmarNaoContem(
        'content-type',
        implode(',', array_keys($resposta['cabecalhos'])),
        '204 não anuncia tipo'
    );
    afirmarIgual(404, api('GET', '/api/pessoas/1')['status'], 'o recurso não existe mais');
}

function testeApiRemoveInexistente(): void
{
    preparar();

    afirmarIgual(
        404,
        api('DELETE', '/api/pessoas/99')['status'],
        'remover id inexistente responde 404'
    );
}

function testeApiMetodoNaoPermitido(): void
{
    preparar();

    $resposta = api('PATCH', '/api/pessoas', ['nome' => 'x']);

    afirmarIgual(405, $resposta['status'], 'método não registrado responde 405');
    afirmarIgual(
        'GET, POST',
        $resposta['cabecalhos']['allow'] ?? '',
        'o cabeçalho Allow diz o que o caminho aceita'
    );
}

function testeApiRotaInexistente(): void
{
    preparar();

    $resposta = api('GET', '/api/nao-existe');

    afirmarIgual(404, $resposta['status'], 'rota de API desconhecida responde 404');
    afirmarIgual(
        'route_not_found',
        jsonDaResposta($resposta)['error']['code'] ?? '',
        'em JSON, não em HTML'
    );
}

// ------------------------------------------------------------------ runner
$testes = [
    'lista vazia' => 'testeListaVazia',
    'cadastro' => 'testeCadastro',
    'cpf repetido' => 'testeCpfRepetido',
    'cpf inválido' => 'testeCpfInvalido',
    'normalização de espaços' => 'testeNormalizacaoDeEspacos',
    'edição' => 'testeEdicao',
    'edição não afeta outra pessoa' => 'testeEdicaoNaoAfetaOutraPessoa',
    'exclusão' => 'testeExclusao',
    'id inexistente' => 'testeIdInexistente',
    'persistência' => 'testePersistencia',
    'escapamento de HTML' => 'testeEscapamento',
    'rota inexistente do site' => 'testeRotaInexistenteDoSite',
    'código fora da raiz' => 'testeCodigoForaDaRaiz',
    'api: lista vazia' => 'testeApiListaVazia',
    'api: cadastro' => 'testeApiCria',
    'api: cpf inválido' => 'testeApiCpfInvalido',
    'api: cpf repetido' => 'testeApiCpfRepetido',
    'api: json quebrado' => 'testeApiJsonQuebrado',
    'api: tipo não suportado' => 'testeApiTipoNaoSuportado',
    'api: ver' => 'testeApiVer',
    'api: ver inexistente' => 'testeApiVerInexistente',
    'api: atualizar' => 'testeApiAtualiza',
    'api: atualizar inexistente' => 'testeApiAtualizaInexistente',
    'api: remover' => 'testeApiRemove',
    'api: remover inexistente' => 'testeApiRemoveInexistente',
    'api: método não permitido' => 'testeApiMetodoNaoPermitido',
    'api: rota inexistente' => 'testeApiRotaInexistente',
];

$falhas = 0;

foreach ($testes as $nome => $funcao) {
    try {
        $funcao();
        echo "ok    $nome\n";
    } catch (Throwable $erro) {
        $falhas++;
        echo "FALHA $nome\n      "
            . str_replace("\n", "\n      ", $erro->getMessage()) . "\n";
    }
}

echo "\n" . count($testes) . ' testes, ' . $falhas . " falha(s)\n";
exit($falhas === 0 ? 0 : 1);
