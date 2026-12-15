<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($dados['titulo']) ?></title>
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
<h1><?= e($dados['titulo']) ?></h1>

<?php if ($dados['aviso'] !== ''): ?>
    <p class="aviso"><?= e($dados['aviso']) ?></p>
<?php endif; ?>

<?php if ($dados['erro'] !== ''): ?>
    <p class="erro"><?= e($dados['erro']) ?></p>
<?php endif; ?>

<?= $dados['conteudo'] ?>
</body>
</html>
