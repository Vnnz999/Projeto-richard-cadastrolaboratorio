<?php if ($dados['pessoas'] === []): ?>
    <p>Nenhuma pessoa cadastrada.</p>
<?php else: ?>
    <table>
        <thead>
            <tr>
                <th>Nome</th><th>CPF</th><th>RG</th><th>Nome da genitora</th><th></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($dados['pessoas'] as $pessoa): ?>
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
