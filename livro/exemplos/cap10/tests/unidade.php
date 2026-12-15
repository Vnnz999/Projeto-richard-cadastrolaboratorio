<?php

declare(strict_types=1);

require __DIR__ . '/assertivas.php';
require dirname(__DIR__) . '/app/validacao.php';
require dirname(__DIR__) . '/app/banco.php';
require dirname(__DIR__) . '/app/pessoas.php';
require dirname(__DIR__) . '/app/visao.php';
require dirname(__DIR__) . '/app/http.php';
require dirname(__DIR__) . '/app/erros.php';
require dirname(__DIR__) . '/app/rotas.php';
require dirname(__DIR__) . '/app/site.php';
require dirname(__DIR__) . '/app/api.php';
require __DIR__ . '/emMemoria.php';

// ------------------------------------------------------------------ apoio
/**
 * Um cadastro que passa em todas as regras. Cada caso troca um campo.
 *
 * @param array<string, mixed> $troca
 * @return array<string, mixed>
 */
function dadosValidos(array $troca = []): array
{
    return $troca + [
        'id' => 0,
        'nome' => 'Maria da Silva',
        'cpf' => '111.444.777-35',
        'rg' => 'MG-1234',
        'nome_genitora' => 'Ana Lima',
    ];
}

/** Responde "não existe ninguém com este CPF", que é o caso do cadastro novo. */
function semCpfRepetido(): callable
{
    return static fn (string $cpf, int $id): bool => false;
}

// ------------------------------------------------------------------ testes
function testeCpf(): int
{
    $casos = [
        ['111.444.777-35', true, 'aceita CPF válido com máscara'],
        ['11144477735', true, 'aceita CPF válido sem máscara'],
        ['111 444 777 35', true, 'aceita espaço como separador'],
        [' 111.444.777-35 ', true, 'aceita espaço nas pontas'],
        ['111.444.777-35x', true, 'ignora caractere colado: só contam os dígitos'],
        ['123.456.789-09', true, 'aceita primeiro dígito verificador igual a zero'],
        ['100.000.002-80', true, 'aceita segundo dígito verificador igual a zero'],
        ['111.444.777-36', false, 'recusa dígito verificador errado'],
        ['111.111.111-11', false, 'recusa onze dígitos iguais'],
        ['1114447773', false, 'recusa CPF com dez dígitos'],
        ['111444777350', false, 'recusa CPF com doze dígitos'],
        ['', false, 'recusa campo vazio'],
        ['abc', false, 'recusa texto sem dígito'],
    ];

    foreach ($casos as [$cpf, $esperado, $motivo]) {
        afirmarIgual($esperado, cpfValido($cpf), "$motivo: $cpf");
    }

    return count($casos);
}

function testeTexto(): int
{
    $casos = [
        [['nome' => '  Ana  '], 'nome', 'Ana', 'tira o espaço das pontas'],
        [['nome' => 'Ana '], 'nome', 'Ana', 'um espaço à direita também sai'],
        [[], 'nome', '', 'campo ausente vira string vazia'],
        [['rg' => null], 'rg', '', 'nulo vira string vazia'],
        [['id' => 0], 'id', '0', 'zero vira texto, não vira vazio'],
    ];

    foreach ($casos as [$origem, $campo, $esperado, $motivo]) {
        afirmarIgual($esperado, texto($origem, $campo), $motivo);
    }

    return count($casos);
}

function testeNormalizacaoDeEspacos(): int
{
    $casos = [
        ['  Maria   da  Silva  ', 'Maria da Silva', 'colapsa espaço repetido'],
        ["Ana\tBeatriz", 'Ana Beatriz', 'troca tabulação por espaço'],
        ["João\r\nSouza", 'João Souza', 'troca quebra de linha por espaço'],
        ['já   pronto', 'já pronto', 'não estraga acento'],
        ['   ', '', 'só espaço vira vazio'],
        ['', '', 'vazio continua vazio'],
        [null, '', 'nulo vira vazio'],
    ];

    foreach ($casos as [$entrada, $esperado, $motivo]) {
        afirmarIgual($esperado, normalizarEspacos($entrada), $motivo);
    }

    return count($casos);
}

function testeValidacaoAceita(): int
{
    $casos = [
        [
            0,
            [
                'nome' => '  Maria   da  Silva ',
                'cpf' => '111.444.777-35',
                'rg' => '  MG-1234  ',
                'nome_genitora' => ' Ana  Lima ',
            ],
            [
                'nome' => 'Maria da Silva',
                'cpf' => '11144477735',
                'rg' => 'MG-1234',
                'nome_genitora' => 'Ana Lima',
            ],
            'cadastro válido passa e sai normalizado',
        ],
        [
            7,
            [
                'nome' => 'João Souza',
                'cpf' => '123.456.789-09',
                'rg' => 'SP 98765432',
                'nome_genitora' => 'Rita Souza',
            ],
            [
                'nome' => 'João Souza',
                'cpf' => '12345678909',
                'rg' => 'SP 98765432',
                'nome_genitora' => 'Rita Souza',
            ],
            'edição válida passa e sai normalizada',
        ],
    ];

    foreach ($casos as [$id, $entrada, $esperado, $motivo]) {
        [$dados, $erros] = validar($entrada + ['id' => $id], $id, semCpfRepetido());

        afirmarIgual([], $erros, "$motivo: sem erro");

        foreach ($esperado as $campo => $valor) {
            afirmarIgual($valor, $dados[$campo], "$motivo: $campo");
        }
    }

    return count($casos);
}

function testeValidacaoRecusa(): int
{
    $casos = [
        ['nome', '', 'O nome é obrigatório.'],
        ['nome', '   ', 'O nome é obrigatório.'],
        ['nome', 'Al', 'O nome deve ter no mínimo 3 caracteres.'],
        ['cpf', '', 'O CPF é obrigatório.'],
        ['cpf', '1114447773', 'O CPF deve conter 11 dígitos.'],
        ['cpf', '111.444.777-36', 'O CPF informado é inválido.'],
        ['rg', '', 'O RG é obrigatório.'],
        ['rg', '123', 'O RG deve ter entre 4 e 20 caracteres.'],
        ['rg', str_repeat('9', 21), 'O RG deve ter entre 4 e 20 caracteres.'],
        ['nome_genitora', '', 'O nome da genitora é obrigatório.'],
        ['nome_genitora', 'Ab', 'O nome da genitora deve ter no mínimo 3 caracteres.'],
    ];

    foreach ($casos as [$campo, $valor, $mensagem]) {
        [, $erros] = validar(dadosValidos([$campo => $valor]), 0, semCpfRepetido());

        afirmarIgual($mensagem, $erros[$campo] ?? '', 'mensagem do campo ' . $campo);
        afirmarIgual(1, count($erros), "o erro fica só no campo $campo");
    }

    return count($casos);
}

function testeCpfRepetido(): int
{
    $consultas = [];

    $registrar = static function (string $cpf, int $id) use (&$consultas): bool {
        $consultas[] = [$cpf, $id];

        return true;
    };

    [, $erros] = validar(dadosValidos(['cpf' => '111.444.777-35']), 0, $registrar);

    afirmarIgual(
        'Já existe uma pessoa cadastrada com este CPF.',
        $erros['cpf'] ?? '',
        'recusa CPF que a consulta encontrou'
    );
    afirmarIgual([['11144477735', 0]], $consultas, 'a consulta recebe o CPF sem máscara');

    $consultas = [];
    validar(dadosValidos(['cpf' => '111.444.777-35']), 9, $registrar);

    afirmarIgual([['11144477735', 9]], $consultas, 'a consulta recebe o id em edição');

    $proibido = static function (string $cpf, int $id): bool {
        throw new LogicException('o banco não devia ser consultado');
    };

    [, $erros] = validar(dadosValidos(['cpf' => '111.444.777-36']), 0, $proibido);

    afirmarIgual(
        'O CPF informado é inválido.',
        $erros['cpf'] ?? '',
        'CPF com dígito errado nem chega ao banco'
    );

    return 3;
}

function testeBanco(): int
{
    $pdo = abrirBanco(':memory:');

    afirmar('abrirBanco devolve uma conexão', $pdo instanceof PDO);
    afirmarIgual(
        PDO::ERRMODE_EXCEPTION,
        $pdo->getAttribute(PDO::ATTR_ERRMODE),
        'erro de SQL vira exceção'
    );
    afirmarIgual(
        PDO::FETCH_ASSOC,
        $pdo->getAttribute(PDO::ATTR_DEFAULT_FETCH_MODE),
        'a linha vem como array associativo'
    );

    criarEsquema($pdo);
    criarEsquema($pdo);

    $tabelas = (int) $pdo->query(
        "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'pessoas'"
    )->fetchColumn();

    afirmarIgual(1, $tabelas, 'criarEsquema cria a tabela uma vez só');

    $colunas = $pdo->query('PRAGMA table_info(pessoas)')->fetchAll();

    afirmarIgual(
        ['id', 'nome', 'cpf', 'rg', 'nome_genitora'],
        array_column($colunas, 'name'),
        'as cinco colunas, na ordem'
    );

    $pdo->exec(
        "INSERT INTO pessoas (nome, cpf, rg, nome_genitora)
         VALUES ('Maria da Silva', '11144477735', 'MG-1234', 'Ana Lima')"
    );

    afirmarIgual(
        ['nome' => 'Maria da Silva', 'cpf' => '11144477735'],
        $pdo->query('SELECT nome, cpf FROM pessoas')->fetch(),
        'a linha volta com o nome da coluna, sem índice numérico'
    );

    try {
        $pdo->exec(
            "INSERT INTO pessoas (nome, cpf, rg, nome_genitora)
             VALUES ('Outra Pessoa', '11144477735', 'MG-9999', 'Ana Lima')"
        );
        afirmar('o UNIQUE recusa CPF repetido', false);
    } catch (PDOException $erro) {
        afirmar(
            'o UNIQUE recusa CPF repetido',
            str_contains($erro->getMessage(), 'UNIQUE'),
            $erro->getMessage()
        );
    }

    try {
        $pdo->exec(
            "INSERT INTO pessoas (nome, cpf, rg, nome_genitora)
             VALUES ('Sem RG', '52998224725', NULL, 'Ana Lima')"
        );
        afirmar('o NOT NULL recusa RG vazio', false);
    } catch (PDOException $erro) {
        afirmar(
            'o NOT NULL recusa RG vazio',
            str_contains($erro->getMessage(), 'NOT NULL'),
            $erro->getMessage()
        );
    }

    return 8;
}

function testeCaminhoDoBanco(): int
{
    $arquivo = sys_get_temp_dir() . '/cadastro-' . getmypid() . '.sqlite';
    $anterior = getenv('DB_PATH');

    putenv('DB_PATH=' . $arquivo);

    $pdo = abrirBanco();
    criarEsquema($pdo);
    unset($pdo);

    afirmar('sem argumento, abrirBanco usa o caminho de DB_PATH', file_exists($arquivo));

    $reaberto = new PDO('sqlite:' . $arquivo, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);

    afirmarIgual(
        1,
        (int) $reaberto->query(
            "SELECT COUNT(*) FROM sqlite_master WHERE name = 'pessoas'"
        )->fetchColumn(),
        'a tabela fica no arquivo, não só na conexão'
    );

    unset($reaberto);
    unlink($arquivo);

    if ($anterior === false) {
        putenv('DB_PATH');
    } else {
        putenv('DB_PATH=' . $anterior);
    }

    return 2;
}

function testePessoa(): int
{
    $pessoa = Pessoa::deArray([
        'id' => '7',
        'nome' => 'Ana',
        'cpf' => '11144477735',
        'rg' => 'MG-1',
        'nome_genitora' => 'Bia',
    ]);

    afirmarIgual(7, $pessoa->id, 'deArray converte o id para inteiro');
    afirmarIgual('Ana', $pessoa->nome, 'deArray copia o nome');
    afirmarIgual(
        [
            'id' => 7,
            'nome' => 'Ana',
            'cpf' => '11144477735',
            'rg' => 'MG-1',
            'nome_genitora' => 'Bia',
        ],
        $pessoa->paraArray(),
        'paraArray devolve as cinco chaves que o formulário usa'
    );

    $vazia = Pessoa::deArray([]);

    afirmarIgual(
        [0, '', '', '', ''],
        [$vazia->id, $vazia->nome, $vazia->cpf, $vazia->rg, $vazia->nomeGenitora],
        'deArray sem dados vira pessoa vazia'
    );

    return 4;
}

/**
 * O mesmo contrato, rodado contra as duas implementações. O prefixo diz qual
 * delas falhou, porque um dublê que mente sozinho não prova nada.
 */
function contrato(Pessoas $pessoas, string $onde): int
{
    afirmarIgual([], $pessoas->todas(), "[$onde] a coleção começa vazia");

    $maria = $pessoas->inserir(
        new Pessoa(0, 'Maria da Silva', '11144477735', 'MG-1234', 'Ana Lima')
    );

    afirmar("[$onde] inserir devolve a Pessoa gravada", $maria instanceof Pessoa);
    afirmarIgual(1, $maria->id, "[$onde] inserir devolve o id que o banco criou");
    afirmarIgual(1, $pessoas->porId(1)?->id, "[$onde] e a pessoa está na coleção");

    afirmar("[$onde] porId devolve uma Pessoa", $maria instanceof Pessoa);
    afirmarIgual(
        ['Maria da Silva', '11144477735', 'MG-1234', 'Ana Lima'],
        [$maria->nome, $maria->cpf, $maria->rg, $maria->nomeGenitora],
        "[$onde] os quatro campos voltam inteiros"
    );
    afirmarIgual(null, $pessoas->porId(99), "[$onde] id inexistente devolve null");

    $pessoas->inserir(new Pessoa(0, 'Zeca Prado', '52998224725', 'SP-1', 'Rita Prado'));
    $pessoas->inserir(new Pessoa(0, 'Ana Clara', '12345678909', 'RJ-2', 'Bia Clara'));

    afirmarIgual(
        ['Ana Clara', 'Maria da Silva', 'Zeca Prado'],
        array_map(static fn (Pessoa $pessoa): string => $pessoa->nome, $pessoas->todas()),
        "[$onde] todas ordena por nome"
    );

    $pessoas->atualizar(
        new Pessoa(1, 'Maria da Silva Santos', '11144477735', 'MG-1234', 'Ana Lima')
    );

    afirmarIgual(
        ['Maria da Silva Santos', 3],
        [$pessoas->porId(1)?->nome, count($pessoas->todas())],
        "[$onde] atualizar troca os campos e não cria linha"
    );

    $pessoas->atualizar(new Pessoa(99, 'Fantasma', '11144477735', 'XX-9', 'Ninguém'));

    afirmarIgual(
        3,
        count($pessoas->todas()),
        "[$onde] atualizar id inexistente não cria ninguém"
    );

    afirmar("[$onde] cpfEmUso acha outra pessoa", $pessoas->cpfEmUso('11144477735', 2));
    afirmar(
        "[$onde] cpfEmUso ignora o id da própria pessoa",
        !$pessoas->cpfEmUso('11144477735', 1)
    );
    afirmar(
        "[$onde] cpfEmUso responde false para CPF livre",
        !$pessoas->cpfEmUso('39053344705', 1)
    );

    $pessoas->excluir(1);
    $pessoas->excluir(1);

    afirmarIgual(
        [null, 2],
        [$pessoas->porId(1), count($pessoas->todas())],
        "[$onde] excluir remove e é idempotente"
    );
    afirmarIgual('Zeca Prado', $pessoas->porId(2)?->nome, "[$onde] excluir não leva os outros");

    return 15;
}

function testeRepositorio(): int
{
    $pdo = abrirBanco(':memory:');
    criarEsquema($pdo);

    $implementacoes = [
        'banco' => new PessoasNoBanco($pdo),
        'memória' => new PessoasEmMemoria(),
    ];

    $casos = 0;

    foreach ($implementacoes as $onde => $pessoas) {
        $casos += contrato($pessoas, $onde);
    }

    return $casos;
}

// ------------------------------------------------------------------ borda HTTP

/** Executa a ação e devolve o ErroHttp que ela lançou. */
function erroDe(callable $acao): ErroHttp
{
    try {
        $acao();
    } catch (ErroHttp $erro) {
        return $erro;
    }

    throw new FalhaDeTeste('esperava um ErroHttp, e não veio nenhum');
}

/** @return array<string, mixed> */
function corpoDe(Resposta $resposta): array
{
    $dados = json_decode($resposta->corpo, true);

    return is_array($dados) ? $dados : [];
}

/** Uma requisição de API montada à mão: sem Apache, sem socket, sem espera. */
function requisicaoJson(string $metodo, string $caminho, array $dados): Requisicao
{
    return new Requisicao(
        $metodo,
        $caminho,
        [],
        [],
        ['content-type' => 'application/json'],
        (string) json_encode($dados),
    );
}

function testeResposta(): int
{
    $casos = 0;

    $json = Resposta::json(['a' => 1], 201, ['Location' => '/x']);
    afirmarIgual([201, '{"a":1}'], [$json->status, $json->corpo], 'json guarda status e corpo');
    $casos++;

    afirmarContem('application/json', $json->cabecalhos['Content-Type'], 'json anuncia o tipo');
    $casos++;

    afirmarIgual('/x', $json->cabecalhos['Location'] ?? '', 'json aceita cabeçalho extra');
    $casos++;

    $vazia = Resposta::vazio();
    afirmarIgual(
        [204, '', []],
        [$vazia->status, $vazia->corpo, $vazia->cabecalhos],
        '204 não tem corpo nem tipo'
    );
    $casos++;

    $ida = Resposta::redirecionar('/?msg=criado');
    afirmarIgual(
        [302, '/?msg=criado'],
        [$ida->status, $ida->cabecalhos['Location'] ?? ''],
        'redirecionar monta o Location'
    );
    $casos++;

    $com = $json->com(['X-Teste' => '1']);
    afirmarIgual(201, $com->status, 'com() preserva o status');
    $casos++;
    afirmarIgual('{"a":1}', $com->corpo, 'com() preserva o corpo');
    $casos++;
    afirmarIgual(
        ['Content-Type', 'Location', 'X-Teste'],
        array_keys($com->cabecalhos),
        'com() acrescenta sem perder'
    );
    $casos++;

    $html = Resposta::html('<p>x</p>', 422);
    afirmarIgual(
        [422, 'text/html; charset=utf-8'],
        [$html->status, $html->cabecalhos['Content-Type'] ?? ''],
        'html anuncia o tipo'
    );
    $casos++;

    return $casos;
}

function testeRoteador(): int
{
    $casos = 0;
    $roteador = new Roteador();

    $roteador->get(
        '/pessoas/{id}',
        static fn (Requisicao $requisicao, array $parametros): Resposta
            => Resposta::json(['id' => $parametros['id']]),
    );
    $roteador->post('/pessoas', static fn (): Resposta => Resposta::vazio(201));

    $resposta = $roteador->despachar(new Requisicao('GET', '/pessoas/7'));
    afirmarIgual([200, '{"id":"7"}'], [$resposta->status, $resposta->corpo], 'o {id} chega como parâmetro');
    $casos++;

    $comBarra = $roteador->despachar(new Requisicao('GET', '/pessoas/7/'));
    afirmarIgual('{"id":"7"}', $comBarra->corpo, 'barra no fim não muda a rota');
    $casos++;

    $longo = erroDe(fn (): Resposta => $roteador->despachar(new Requisicao('GET', '/pessoas/7/x')));
    afirmarIgual(404, $longo->status, 'caminho mais longo responde 404');
    $casos++;

    $raiz = erroDe(fn (): Resposta => $roteador->despachar(new Requisicao('GET', '/')));
    afirmarIgual('route_not_found', $raiz->codigo, 'e diz o código do erro');
    $casos++;

    $metodo = erroDe(fn (): Resposta => $roteador->despachar(new Requisicao('DELETE', '/pessoas/7')));
    afirmarIgual(405, $metodo->status, 'método errado responde 405');
    $casos++;
    afirmarIgual(
        ['GET'],
        $metodo instanceof MetodoNaoPermitido ? $metodo->permitidos : [],
        '405 carrega os métodos aceitos'
    );
    $casos++;

    $post = $roteador->despachar(new Requisicao('POST', '/pessoas', [], [], [], '{}'));
    afirmarIgual(201, $post->status, 'o método certo chega na ação');
    $casos++;

    return $casos;
}

function testeErros(): int
{
    $casos = 0;

    $json = traduzir(
        new ErroHttp(422, 'validation_error', 'Existem campos inválidos na requisição.', ['cpf' => 'inválido']),
        true
    );

    afirmarIgual(422, $json->status, 'o status do erro vai para a resposta');
    $casos++;
    afirmarIgual('validation_error', corpoDe($json)['error']['code'] ?? '', 'o código vai no corpo');
    $casos++;
    afirmarIgual('inválido', corpoDe($json)['error']['fields']['cpf'] ?? '', 'os campos vão no corpo');
    $casos++;

    $semCampos = traduzir(new ErroHttp(404, 'not_found', 'Pessoa não encontrada.'), true);
    afirmarNaoContem('"fields"', $semCampos->corpo, 'erro sem campos não inventa campos');
    $casos++;

    $html = traduzir(new ErroHttp(404, 'not_found', 'Pessoa não encontrada.'), false);
    afirmarIgual(404, $html->status, 'o erro do site também leva status');
    $casos++;
    afirmarContem('Pessoa não encontrada.', $html->corpo, 'e a mensagem em HTML');
    $casos++;
    afirmarContem('text/html', $html->cabecalhos['Content-Type'] ?? '', 'com o tipo do site');
    $casos++;

    $metodo = traduzir(new MetodoNaoPermitido(['GET', 'POST']), true);
    afirmarIgual(405, $metodo->status, '405 vem do erro de método');
    $casos++;
    afirmarIgual('GET, POST', $metodo->cabecalhos['Allow'] ?? '', 'e o Allow chega à resposta');
    $casos++;

    $unico = traduzir(new PDOException('UNIQUE constraint failed: pessoas.cpf', 23000), true);
    afirmarIgual(
        [409, 'cpf_conflict'],
        [$unico->status, corpoDe($unico)['error']['code'] ?? ''],
        'a restrição UNIQUE do banco vira 409'
    );
    $casos++;

    return $casos;
}

function testeApi(): int
{
    $casos = 0;
    $pessoas = new PessoasEmMemoria();
    $api = new ControladorApi($pessoas);

    $lista = $api->listar();
    afirmarIgual(
        [200, ['data' => [], 'meta' => ['total' => 0]]],
        [$lista->status, corpoDe($lista)],
        'lista vazia vira dados [] e total 0'
    );
    $casos++;

    $criada = $api->criar(requisicaoJson('POST', '/api/pessoas', dadosValidos()));
    afirmarIgual(201, $criada->status, 'criar responde 201');
    $casos++;
    afirmarIgual('/api/pessoas/1', $criada->cabecalhos['Location'] ?? '', 'Location com o id novo');
    $casos++;
    afirmarIgual('Maria da Silva', corpoDe($criada)['data']['nome'] ?? '', 'o corpo traz a pessoa');
    $casos++;
    afirmarIgual(1, $pessoas->porId(1)?->id, 'e ela está na coleção, com id do repositório');
    $casos++;

    $invalida = erroDe(
        fn (): Resposta => $api->criar(
            requisicaoJson('POST', '/api/pessoas', dadosValidos(['cpf' => '111.444.777-36']))
        )
    );
    afirmarIgual([422, 'validation_error'], [$invalida->status, $invalida->codigo], 'CPF inválido responde 422');
    $casos++;
    afirmarContem('inválido', $invalida->campos['cpf'] ?? '', 'com o motivo no campo');
    $casos++;

    $repetida = erroDe(
        fn (): Resposta => $api->criar(
            requisicaoJson('POST', '/api/pessoas', dadosValidos(['nome' => 'Outra Pessoa']))
        )
    );
    afirmarContem('Já existe', $repetida->campos['cpf'] ?? '', 'CPF repetido responde 422 no campo');
    $casos++;

    $semTipo = erroDe(
        fn (): Resposta => $api->criar(new Requisicao('POST', '/api/pessoas', [], [], [], '{}'))
    );
    afirmarIgual([415, 'unsupported_media_type'], [$semTipo->status, $semTipo->codigo], 'sem Content-Type JSON responde 415');
    $casos++;

    $quebrada = erroDe(
        fn (): Resposta => $api->criar(
            new Requisicao('POST', '/api/pessoas', [], [], ['content-type' => 'application/json'], '{"nome":')
        )
    );
    afirmarIgual([400, 'invalid_json'], [$quebrada->status, $quebrada->codigo], 'JSON quebrado responde 400');
    $casos++;

    $vista = $api->ver(1);
    afirmarIgual('Maria da Silva', corpoDe($vista)['data']['nome'] ?? '', 'ver devolve o recurso');
    $casos++;
    afirmarIgual(404, erroDe(fn (): Resposta => $api->ver(99))->status, 'ver id ausente responde 404');
    $casos++;

    $editada = $api->atualizar(
        requisicaoJson('PUT', '/api/pessoas/1', dadosValidos(['nome' => 'Maria Santos'])),
        1
    );
    afirmarIgual(
        [200, 'Maria Santos'],
        [$editada->status, corpoDe($editada)['data']['nome'] ?? ''],
        'atualizar responde 200 com o estado novo'
    );
    $casos++;
    afirmarIgual(
        404,
        erroDe(
            fn (): Resposta => $api->atualizar(
                requisicaoJson('PUT', '/api/pessoas/99', dadosValidos()),
                99
            )
        )->status,
        'atualizar id ausente responde 404'
    );
    $casos++;

    $removida = $api->remover(1);
    afirmarIgual([204, ''], [$removida->status, $removida->corpo], 'remover responde 204 sem corpo');
    $casos++;
    afirmarIgual(404, erroDe(fn (): Resposta => $api->remover(1))->status, 'remover de novo responde 404');
    $casos++;

    return $casos;
}

function testeSite(): int
{
    $casos = 0;
    $pessoas = new PessoasEmMemoria();
    $site = new ControladorSite($pessoas);

    $lista = $site->lista(new Requisicao('GET', '/', ['msg' => 'criado']));
    afirmarIgual(200, $lista->status, 'a lista responde 200');
    $casos++;
    afirmarContem('Pessoa cadastrada.', $lista->corpo, 'e mostra o aviso que veio na query');
    $casos++;
    afirmarContem('Nenhuma pessoa cadastrada.', $lista->corpo, 'com a lista vazia');
    $casos++;

    $criada = $site->salvar(new Requisicao('POST', '/salvar', [], dadosValidos()));
    afirmarIgual(
        [302, '/?msg=criado'],
        [$criada->status, $criada->cabecalhos['Location'] ?? ''],
        'salvar responde 302 para a lista'
    );
    $casos++;
    afirmarIgual(1, count($pessoas->todas()), 'e a pessoa foi para a coleção');
    $casos++;

    $invalida = $site->salvar(
        new Requisicao('POST', '/salvar', [], dadosValidos(['cpf' => '111.444.777-36']))
    );
    afirmarIgual(422, $invalida->status, 'salvar inválido responde 422');
    $casos++;
    afirmarContem('O CPF informado é inválido.', $invalida->corpo, 'com o erro no formulário');
    $casos++;
    afirmarContem('value="Maria da Silva"', $invalida->corpo, 'e o que foi digitado é preservado');
    $casos++;

    $formulario = $site->formulario(1);
    afirmarContem('value="Maria da Silva"', $formulario->corpo, 'o formulário de edição vem preenchido');
    $casos++;
    afirmarIgual(404, erroDe(fn (): Resposta => $site->formulario(99))->status, 'editar id ausente responde 404');
    $casos++;

    $excluida = $site->excluir(new Requisicao('POST', '/excluir', [], ['id' => '1']));
    afirmarIgual('/?msg=excluido', $excluida->cabecalhos['Location'] ?? '', 'excluir volta com o aviso');
    $casos++;
    afirmarIgual(0, count($pessoas->todas()), 'e a coleção fica vazia');
    $casos++;

    return $casos;
}

// ------------------------------------------------------------------ runner
$testes = [
    'cpf' => 'testeCpf',
    'texto' => 'testeTexto',
    'normalização de espaços' => 'testeNormalizacaoDeEspacos',
    'validação aceita' => 'testeValidacaoAceita',
    'validação recusa' => 'testeValidacaoRecusa',
    'cpf repetido' => 'testeCpfRepetido',
    'banco' => 'testeBanco',
    'caminho do banco' => 'testeCaminhoDoBanco',
    'pessoa' => 'testePessoa',
    'repositório' => 'testeRepositorio',
    'resposta' => 'testeResposta',
    'roteador' => 'testeRoteador',
    'erros' => 'testeErros',
    'api' => 'testeApi',
    'site' => 'testeSite',
];

$inicio = hrtime(true);
$falhas = 0;
$casos = 0;

foreach ($testes as $nome => $funcao) {
    try {
        $quantos = $funcao();
        $casos += $quantos;
        echo "ok    $nome ($quantos casos)\n";
    } catch (Throwable $erro) {
        $falhas++;
        echo "FALHA $nome\n      "
            . str_replace("\n", "\n      ", $erro->getMessage()) . "\n";
    }
}

$duracao = (hrtime(true) - $inicio) / 1e6;

echo "\n" . count($testes) . " grupos, $casos casos, $falhas falha(s) em "
    . number_format($duracao, 1, ',', '.') . " ms\n";

exit($falhas === 0 ? 0 : 1);
