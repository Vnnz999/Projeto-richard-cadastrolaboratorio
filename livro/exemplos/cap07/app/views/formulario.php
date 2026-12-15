<form method="post" action="index.php?acao=<?= $dados['editando'] ? 'atualizar' : 'salvar' ?>">
    <input type="hidden" name="id" value="<?= (int) $dados['valores']['id'] ?>">

    <?php foreach (['nome' => 'Nome', 'cpf' => 'CPF', 'rg' => 'RG',
                    'nome_genitora' => 'Nome da genitora'] as $campo => $rotulo): ?>
        <label for="<?= $campo ?>"><?= $rotulo ?></label>
        <input id="<?= $campo ?>" name="<?= $campo ?>" value="<?= e($dados['valores'][$campo]) ?>">
        <?php if (isset($dados['erros'][$campo])): ?>
            <span class="erro"><?= e($dados['erros'][$campo]) ?></span>
        <?php endif; ?>
    <?php endforeach; ?>

    <p>
        <button type="submit">
            <?= $dados['editando'] ? 'Salvar alterações' : 'Cadastrar' ?>
        </button>
        <?php if ($dados['editando']): ?>
            <a href="index.php">Cancelar</a>
        <?php endif; ?>
    </p>
</form>
