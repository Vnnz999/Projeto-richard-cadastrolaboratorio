<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($dados['titulo']) ?></title>
<style>
    body { font-family: system-ui, sans-serif; max-width: 40rem;
           margin: 2rem auto; padding: 0 1rem; }
</style>
</head>
<body>
<h1><?= e($dados['titulo']) ?></h1>
<p><?= e($dados['mensagem']) ?></p>
<?= $dados['lista'] ?>
<p><a href="/">Voltar para o cadastro</a></p>
</body>
</html>
