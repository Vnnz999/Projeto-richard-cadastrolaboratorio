<?php

declare(strict_types=1);

require __DIR__ . '/assertivas.php';
require __DIR__ . '/http.php';

define('URL', rtrim(getenv('APP_URL') ?: 'http://localhost:8080', '/'));
define('BANCO', getenv('DB_PATH') ?: '/var/lib/cadastro/pessoas.sqlite');

// ------------------------------------------------------------------ apoio
function pagina(string $caminho = 'index.php', ?array $formulario = null): array
{
    return requisitar(URL . '/' . $caminho, $formulario);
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
    return pagina('index.php?acao=salvar', [
        'id' => '0',
        'nome' => $nome,
        'cpf' => $cpf,
        'rg' => $rg,
        'nome_genitora' => $genitora,
    ]);
}

function atualizar(int $id, string $nome, string $cpf): array
{
    return pagina('index.php?acao=atualizar', [
        'id' => (string) $id,
        'nome' => $nome,
        'cpf' => $cpf,
        'rg' => '12.345.678-9',
        'nome_genitora' => 'Ana da Silva',
    ]);
}

function linhasDaLista(string $html): int
{
    return substr_count($html, '?acao=editar&amp;id=');
}

// ------------------------------------------------------------------ testes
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
        'index.php?msg=criado',
        $resposta['cabecalhos']['location'] ?? '',
        'redireciona com a mensagem'
    );

    $lista = pagina('index.php?msg=criado')['corpo'];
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

    $formulario = pagina('index.php?acao=editar&id=1')['corpo'];
    afirmarContem('value="Maria da Silva"', $formulario, 'abre o formulário preenchido');
    afirmarContem('Salvar alterações', $formulario, 'troca o rótulo do botão');

    $resposta = atualizar(1, 'Maria da Silva Santos', '111.444.777-35');
    afirmarIgual(302, $resposta['status'], 'atualização redireciona');

    $lista = pagina('index.php?msg=editado')['corpo'];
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

    $resposta = pagina('index.php?acao=excluir', ['id' => '1']);
    afirmarIgual(302, $resposta['status'], 'exclusão redireciona');

    $lista = pagina('index.php?msg=excluido')['corpo'];
    afirmarContem('Pessoa removida.', $lista, 'mostra o aviso');
    afirmarContem('Nenhuma pessoa cadastrada.', $lista, 'a lista volta a ficar vazia');
}

function testeIdInexistente(): void
{
    preparar();

    $resposta = pagina('index.php?acao=editar&id=999');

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
