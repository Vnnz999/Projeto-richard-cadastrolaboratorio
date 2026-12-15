<?php

declare(strict_types=1);

require __DIR__ . '/visao.php';
require __DIR__ . '/validacao.php';
require __DIR__ . '/banco.php';
require __DIR__ . '/pessoas.php';

// ------------------------------------------------------------------ 1. banco
$pdo = abrirBanco();
criarEsquema($pdo);
$pessoas = new PessoasNoBanco($pdo);

// ------------------------------------------------------------------ 2. ações
$avisos = [
    'criado' => 'Pessoa cadastrada.',
    'editado' => 'Dados atualizados.',
    'excluido' => 'Pessoa removida.',
];

$acao = (string) ($_GET['acao'] ?? 'lista');
$mensagem = $avisos[(string) ($_GET['msg'] ?? '')] ?? '';
$erros = [];
$valores = ['id' => 0, 'nome' => '', 'cpf' => '', 'rg' => '', 'nome_genitora' => ''];

if ($acao === 'excluir') {
    $pessoas->excluir((int) ($_POST['id'] ?? 0));

    header('Location: index.php?msg=excluido');
    exit;
}

if ($acao === 'salvar' || $acao === 'atualizar') {
    $valores = [
        'id' => (int) ($_POST['id'] ?? 0),
        'nome' => texto($_POST, 'nome'),
        'cpf' => texto($_POST, 'cpf'),
        'rg' => texto($_POST, 'rg'),
        'nome_genitora' => texto($_POST, 'nome_genitora'),
    ];

    [$dados, $erros] = validar($valores, $valores['id'], $pessoas->cpfEmUso(...));

    if ($erros === []) {
        $pessoa = Pessoa::deArray($dados);

        if ($acao === 'salvar') {
            $pessoas->inserir($pessoa);
            $destino = 'criado';
        } else {
            $pessoas->atualizar($pessoa);
            $destino = 'editado';
        }

        header('Location: index.php?msg=' . $destino);
        exit;
    }

    $valores = $dados;
    http_response_code(422);
}

if ($acao === 'editar' && $erros === []) {
    $pessoa = $pessoas->porId((int) ($_GET['id'] ?? 0));

    if ($pessoa === null) {
        http_response_code(404);
        $erros['geral'] = 'Pessoa não encontrada.';
    } else {
        $valores = $pessoa->paraArray();
    }
}

$lista = $pessoas->todas();
$editando = (int) $valores['id'] > 0;

// ------------------------------------------------------------ 3. apresentação
$formulario = visao('formulario', [
    'valores' => $valores,
    'erros' => $erros,
    'editando' => $editando,
]);

echo visao('layout', [
    'titulo' => 'Cadastro de pessoas',
    'aviso' => $mensagem,
    'erro' => $erros['geral'] ?? '',
    'conteudo' => $formulario . visao('tabela', ['pessoas' => $lista]),
]);
