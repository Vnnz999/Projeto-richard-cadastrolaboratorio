<?php

declare(strict_types=1);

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

// -------------------------------------------------------------- 2. validação
function texto(string $campo): string
{
    return trim((string) ($_POST[$campo] ?? ''));
}

function normalizarEspacos(mixed $valor): string
{
    return preg_replace('/\s+/u', ' ', trim((string) $valor)) ?? '';
}

function e(mixed $valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function cpfValido(string $cpf): bool
{
    $digitos = preg_replace('/\D+/', '', $cpf) ?? '';

    if (strlen($digitos) !== 11 || preg_match('/^(\d)\1{10}$/', $digitos) === 1) {
        return false;
    }

    foreach ([9, 10] as $tamanho) {
        $soma = 0;

        for ($indice = 0; $indice < $tamanho; $indice++) {
            $soma += (int) $digitos[$indice] * ($tamanho + 1 - $indice);
        }

        $resto = $soma % 11;
        $esperado = $resto < 2 ? 0 : 11 - $resto;

        if ($esperado !== (int) $digitos[$tamanho]) {
            return false;
        }
    }

    return true;
}

/**
 * Normaliza os quatro campos e devolve os erros por campo.
 * O CPF repetido é conferido aqui, com a conexão do escopo global.
 *
 * @return array{0: array<string, mixed>, 1: array<string, string>}
 */
function validar(array $dados, int $id): array
{
    global $pdo;

    $dados['nome'] = normalizarEspacos($dados['nome']);
    $dados['cpf'] = preg_replace('/\D+/', '', (string) $dados['cpf']) ?? '';
    $dados['rg'] = trim((string) $dados['rg']);
    $dados['nome_genitora'] = normalizarEspacos($dados['nome_genitora']);

    $erros = [];

    if ($dados['nome'] === '') {
        $erros['nome'] = 'O nome é obrigatório.';
    } elseif (mb_strlen($dados['nome']) < 3) {
        $erros['nome'] = 'O nome deve ter no mínimo 3 caracteres.';
    }

    if ($dados['cpf'] === '') {
        $erros['cpf'] = 'O CPF é obrigatório.';
    } elseif (strlen($dados['cpf']) !== 11) {
        $erros['cpf'] = 'O CPF deve conter 11 dígitos.';
    } elseif (!cpfValido($dados['cpf'])) {
        $erros['cpf'] = 'O CPF informado é inválido.';
    } else {
        $consulta = $pdo->prepare('SELECT id FROM pessoas WHERE cpf = ? AND id <> ?');
        $consulta->execute([$dados['cpf'], $id]);

        if ($consulta->fetch() !== false) {
            $erros['cpf'] = 'Já existe uma pessoa cadastrada com este CPF.';
        }
    }

    if ($dados['rg'] === '') {
        $erros['rg'] = 'O RG é obrigatório.';
    } elseif (mb_strlen($dados['rg']) < 4 || mb_strlen($dados['rg']) > 20) {
        $erros['rg'] = 'O RG deve ter entre 4 e 20 caracteres.';
    }

    if ($dados['nome_genitora'] === '') {
        $erros['nome_genitora'] = 'O nome da genitora é obrigatório.';
    } elseif (mb_strlen($dados['nome_genitora']) < 3) {
        $erros['nome_genitora'] = 'O nome da genitora deve ter no mínimo 3 caracteres.';
    }

    return [$dados, $erros];
}

// ------------------------------------------------------------------ 3. ações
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
        'nome' => texto('nome'),
        'cpf' => texto('cpf'),
        'rg' => texto('rg'),
        'nome_genitora' => texto('nome_genitora'),
    ];

    [$dados, $erros] = validar($valores, $valores['id']);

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
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Cadastro de pessoas</title>
<style>
    body { font-family: system-ui, sans-serif; max-width: 56rem;
           margin: 2rem auto; padding: 0 1rem; }
    label { display: block; margin-top: .6rem; font-size: .9rem; }
    input { width: 100%; padding: .4rem; font-size: 1rem; }
    .erro { color: #a11; font-size: .85rem; }
    .aviso { background: #e6f4ea; padding: .6rem; }
    table { width: 100%; border-collapse: collapse; margin-top: 2rem; font-size: .9rem; }
    th, td { border-bottom: 1px solid #ccd; padding: .4rem; text-align: left; }
    td form { display: inline; }
</style>
</head>
<body>
<h1>Cadastro de pessoas</h1>

<?php if ($mensagem !== ''): ?>
    <p class="aviso"><?= e($mensagem) ?></p>
<?php endif; ?>

<?php if (isset($erros['geral'])): ?>
    <p class="erro"><?= e($erros['geral']) ?></p>
<?php endif; ?>

<form method="post" action="index.php?acao=<?= $editando ? 'atualizar' : 'salvar' ?>">
    <input type="hidden" name="id" value="<?= (int) $valores['id'] ?>">

    <?php foreach (['nome' => 'Nome', 'cpf' => 'CPF', 'rg' => 'RG',
                    'nome_genitora' => 'Nome da genitora'] as $campo => $rotulo): ?>
        <label for="<?= $campo ?>"><?= $rotulo ?></label>
        <input id="<?= $campo ?>" name="<?= $campo ?>" value="<?= e($valores[$campo]) ?>">
        <?php if (isset($erros[$campo])): ?>
            <span class="erro"><?= e($erros[$campo]) ?></span>
        <?php endif; ?>
    <?php endforeach; ?>

    <p>
        <button type="submit">
            <?= $editando ? 'Salvar alterações' : 'Cadastrar' ?>
        </button>
        <?php if ($editando): ?>
            <a href="index.php">Cancelar</a>
        <?php endif; ?>
    </p>
</form>

<?php if ($pessoas === []): ?>
    <p>Nenhuma pessoa cadastrada.</p>
<?php else: ?>
    <table>
        <thead>
            <tr>
                <th>Nome</th><th>CPF</th><th>RG</th><th>Nome da genitora</th><th></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($pessoas as $pessoa): ?>
            <tr>
                <td><?= e($pessoa['nome']) ?></td>
                <td><?= e($pessoa['cpf']) ?></td>
                <td><?= e($pessoa['rg']) ?></td>
                <td><?= e($pessoa['nome_genitora']) ?></td>
                <td>
                    <a href="index.php?acao=editar&amp;id=<?= (int) $pessoa['id'] ?>">
                        Editar
                    </a>
                    <form method="post" action="index.php?acao=excluir"
                          onsubmit="return confirm('Remover esta pessoa?')">
                        <input type="hidden" name="id" value="<?= (int) $pessoa['id'] ?>">
                        <button type="submit">Excluir</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
</body>
</html>
