<?php

declare(strict_types=1);

require __DIR__ . '/visao.php';
require __DIR__ . '/validacao.php';

// ------------------------------------------------------------------ 1. banco
$caminho = getenv('DB_PATH') ?: __DIR__ . '/pessoas.sqlite';

$pdo = new PDO('sqlite:' . $caminho, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$pdo->exec('CREATE TABLE IF NOT EXISTS pessoas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nome TEXT NOT NULL,
    cpf TEXT NOT NULL UNIQUE,
    rg TEXT NOT NULL,
    nome_genitora TEXT NOT NULL
)');

/**
 * A regra pergunta se o CPF já existe; quem sabe responder é este arquivo.
 * A conexão fica presa aqui, e validar() enxerga apenas uma função.
 */
$cpfEmUso = static function (string $cpf, int $id) use ($pdo): bool {
    $consulta = $pdo->prepare('SELECT id FROM pessoas WHERE cpf = ? AND id <> ?');
    $consulta->execute([$cpf, $id]);

    return $consulta->fetch() !== false;
};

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
    $sql = 'DELETE FROM pessoas WHERE id = ?';
    $pdo->prepare($sql)->execute([(int) ($_POST['id'] ?? 0)]);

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

    [$dados, $erros] = validar($valores, $valores['id'], $cpfEmUso);

    if ($erros === []) {
        $campos = [$dados['nome'], $dados['cpf'], $dados['rg'], $dados['nome_genitora']];

        if ($acao === 'salvar') {
            $sql = 'INSERT INTO pessoas (nome, cpf, rg, nome_genitora)'
                . ' VALUES (?, ?, ?, ?)';
            $pdo->prepare($sql)->execute($campos);
            $destino = 'criado';
        } else {
            $sql = 'UPDATE pessoas SET nome = ?, cpf = ?, rg = ?, nome_genitora = ?'
                . ' WHERE id = ?';
            $pdo->prepare($sql)->execute([...$campos, $valores['id']]);
            $destino = 'editado';
        }

        header('Location: index.php?msg=' . $destino);
        exit;
    }

    $valores = $dados;
    http_response_code(422);
}

if ($acao === 'editar' && $erros === []) {
    $consulta = $pdo->prepare('SELECT * FROM pessoas WHERE id = ?');
    $consulta->execute([(int) ($_GET['id'] ?? 0)]);
    $pessoa = $consulta->fetch();

    if ($pessoa === false) {
        http_response_code(404);
        $erros['geral'] = 'Pessoa não encontrada.';
    } else {
        $valores = $pessoa;
    }
}

$pessoas = $pdo->query('SELECT * FROM pessoas ORDER BY nome')->fetchAll();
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
    'conteudo' => $formulario . visao('tabela', ['pessoas' => $pessoas]),
]);
