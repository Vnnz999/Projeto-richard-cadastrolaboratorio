# 6. A primeira tesoura

O capítulo 4 terminou com uma dívida: HTML, regra e SQL no mesmo arquivo, e toda mudança de tela
custando o risco de quebrar validação. Este capítulo começa a pagar. Sai o HTML, ficam o banco, a
validação e as ações. Nada mais.

O arquivo tinha 269 linhas, das quais 84 eram a página: `<!DOCTYPE`, `style`, formulário e tabela. O
corte deixa o `index.php` com 195 linhas e cria quatro arquivos novos, com 104 no total: a costura de
vinte linhas e três templates.

As dez funções do capítulo 5 rodam antes e depois sem uma linha alterada. Rodam também contra o
monólito original, e passam. É a melhor notícia do capítulo: a suíte mede comportamento, não estrutura,
e por isso a estrutura pode mudar.

## A ordem do corte

O capítulo 4 listou cinco sintomas do monólito. O primeiro a atacar é o último da tabela, o HTML, e
não por ser o mais grave: é o mais fácil. Três critérios decidem a ordem de qualquer refatoração com
teste na mão.

**É o maior pedaço.** Um terço do arquivo. Tirar o terço maior melhora a leitura do resto mais do que
qualquer outro corte disponível.

**É o que menos sabe.** O bloco de HTML conhece dois arrays e um booleano. Não sabe o que é CPF
válido, não abre conexão, não decide nada. O que sabe pouco pode sair sem levar regra junto, e regra
levada sem querer é o defeito que o teste não pega na hora.

**É o que o teste enxerga melhor.** Toda asserção do capítulo 5 cai em HTML: conta linhas da tabela,
procura `<table`, confere `value=""`, lê "Pessoa cadastrada.". A parte mais bem coberta é justamente a
que vai se mover. Se o corte quebrar algo, a suíte grita na primeira execução.

Junte os três e a ordem deixa de ser gosto: corta-se primeiro o que é grande, é burro e é observável.
Nas próximas tesouradas os três critérios vão conflitar, e aí a conversa fica mais interessante.

::: principio
**S · Single Responsibility.** Robert C. Martin formulou o princípio em 2000 e o detalhou em *Clean
Architecture* (2017): um módulo deve ter **um motivo para mudar**, e motivo quer dizer pessoa, quem pede
a mudança. O `index.php` do capítulo 4 tinha dois: quem pede ajuste de tela e quem pede ajuste de regra.
Não eram duas tarefas no mesmo arquivo; eram dois donos, e o pedido de um podia quebrar o outro.

O que a extração satisfaz é isso, não "deixar o arquivo menor". O tamanho é consequência: 269 linhas
viram 195 mais 104 em quatro arquivos, e a partir daqui um pedido de layout toca `views/`, enquanto um
pedido de regra toca o `index.php`.

O que o princípio **não** exige: uma classe por função, um arquivo por assunto ou uma camada para cada
verbo. `validar()` continua função solta dentro do `index.php` até o capítulo 7, e isso não viola nada:
ela muda pelo mesmo dono que o resto do fluxo.

A letra volta no capítulo 10, quando os donos viram dois de verdade: quem consome HTML e quem consome
JSON.
:::

## Aplicando o S, passo a passo

A caixa acima diz o que o princípio exige. Esta seção mostra o método: seis passos que vão do mapa de
donos até o critério que decide se o corte funcionou.

**1. Liste os donos, não os assuntos.** A pergunta não é "que assuntos existem neste arquivo". É "quem
pode pedir uma mudança aqui, sozinho". Para o monólito do capítulo 4, a resposta tem três nomes:

- quem cuida da tela: "o CPF com máscara", "o cabeçalho RG vira Documento";
- quem cuida da regra: "não aceitar CPF de menor", "o nome da genitora passa a ser opcional";
- quem cuida do fluxo: "uma ação nova", "a exclusão muda de endereço".

Três donos, não dois. O capítulo 4 falou em dois donos porque os dois primeiros são os que se misturam
dentro das funções. O terceiro mora no `if/elseif` e espera o capítulo 10. O S se aplica em etapas, e
cada etapa tira o dono mais barato de separar.

**2. Marque onde cada dono encosta.** Sem o mapa, a conversa vira opinião. Com o `index.php` do capítulo
4 aberto, o mapa é este:

| Trecho | Linhas | Dono | O que ele sabe |
| --- | --- | --- | --- |
| `<!DOCTYPE>` até `</html>` | 186 a 269 | tela | dois arrays e um booleano |
| `normalizarEspacos()`, `cpfValido()` e o miolo de `validar()` | 27 a 181 | regra | dígito verificador, limites |
| `texto()` | 22 a 25 | fronteira | onde a entrada chega |
| `global $pdo`, consultas, `if` de ação, `header()` | 11 a 185 | fluxo e banco | SQL, método HTTP, redirect |

: O mapa de donos do `index.php` no capítulo 4. {.inteira}

A coluna de linhas não é decoração. Ela mostra que os três donos ocupam faixas diferentes do mesmo
arquivo, e que a faixa da tela é a maior: 84 das 269 linhas.

**3. Escolha o primeiro corte pelo custo do erro.** O dono que sai primeiro é aquele cuja saída não
obriga ninguém a mudar junto. A seção anterior deu os três critérios: o pedaço é grande, sabe pouco e a
suíte enxerga. Junte o critério do princípio: depois da saída, o bloco que fica continua completo. Se
cortar a tela exigisse reescrever `validar()`, a fronteira estaria no lugar errado.

**4. Mova, não reescreva.** A regra vale para toda refatoração com teste na mão. Durante o movimento,
mude só o necessário para o programa rodar. Aqui, necessário foi duas coisas: o `require` de `visao.php`
no topo e a troca de `<?= $nome ?>` por `<?= e($nome) ?>`, porque `e()` foi junto com a apresentação. O
resto do HTML é cópia. O `diff` do fim do capítulo prova isso, e prova também que o corte não aproveitou
a viagem para melhorar nada.

Ideia de melhoria que aparece no meio do caminho se anota num papel. Se você reescreve enquanto move, a
suíte vermelha deixa de informar: não se sabe se quebrou por causa do movimento ou da melhoria.

**5. Faça a fronteira ser burra.** `visao.php` é o único arquivo que os dois donos tocam. Se a fronteira
começa a decidir, ela ganha um terceiro dono e o S se desfaz. Cache, herança de layout, escolha de
template por convenção e linguagem de template são todas decisões, e decisão precisa de dono. A pergunta
de controle é uma só: este arquivo sabe o que é uma pessoa? `visao.php` não sabe. Ele conhece `$dados`,
`ob_start` e um `require`.

**6. Verifique pelo próximo pedido, não pelo tamanho.** O critério do S não é "o arquivo ficou menor". É
"cada tipo de pedido abre um conjunto conhecido de arquivos". A tabela compara o mesmo pedido antes e
depois:

| Pedido | Antes | Depois |
| --- | --- | --- |
| trocar o texto de um cabeçalho | `index.php`, 269 linhas | `views/tabela.php`, 1 linha |
| mudar a ordem dos campos | `index.php` | `views/formulario.php` |
| nova mensagem de CPF inválido | `index.php` | `index.php`, dentro de `validar()` |
| campo novo no cadastro | `index.php` | `index.php`, `views/formulario.php`, `views/tabela.php` |

: O mesmo pedido, antes e depois do corte. {.inteira}

A última linha é a parte honesta. O S não promete que um campo novo vai tocar um arquivo só. Um campo
novo é pedido dos dois donos ao mesmo tempo: a regra precisa validar, a tela precisa mostrar. O que o S
compra é saber quais arquivos serão abertos antes de abrir o editor, e garantir que um pedido de layout
nunca chegue perto de `cpfValido()`.

**Como saber que você foi longe demais.** Três sinais: uma classe por função, um `Validador` que só
repassa chamadas, um arquivo de template para cada parágrafo. Nos três casos a fronteira virou um dono
novo, com a obrigação de mudar sozinha. Se o desenho exige um teste só para a costura, a costura já é
grande demais.

## A costura

Extrair HTML não é copiar e colar em outro arquivo. Alguém precisa chamar o template, entregar os
dados e devolver o resultado para a página. Essa costura é um arquivo de vinte linhas.

::: legenda
**`app/visao.php`** (20 linhas)
:::

```php
<?php

declare(strict_types=1);

/**
 * Devolve o HTML de um template de views/.
 * O template enxerga apenas $dados, nunca o banco nem as ações.
 */
function visao(string $nome, array $dados = []): string
{
    ob_start();
    require __DIR__ . '/views/' . $nome . '.php';

    return (string) ob_get_clean();
}

function e(mixed $valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}
```

Cinco decisões cabem nessas vinte linhas, e cada uma custa uma explicação.

**`ob_start()` e `ob_get_clean()`.** O template não devolve string; ele imprime, como HTML sempre faz.
O buffer de saída transforma impressão em retorno: o que o template escreve fica guardado, e a função
devolve o texto. Sem isso, o layout não teria como receber o formulário e a tabela já prontos dentro
dele.

**`require`, não `include`.** Template que não existe é erro de programação, não condição de execução.
`include` avisaria e seguiria, entregando uma página sem pedaço nenhum. `require` para o programa na
hora, com o nome do arquivo na mensagem.

**`__DIR__`.** O diretório de trabalho do Apache não é o diretório da aplicação. Caminho relativo ao
`__DIR__` funciona igual rodando pelo Apache, pelo `php -S` ou pela linha de comando.

**`$dados`, não `extract()`.** A alternativa clássica é `extract($dados)`, que cria uma variável para
cada chave do array: o template escreveria `$pessoas` em vez de `$dados['pessoas']`. É mais bonito e é
pior. `extract()` despeja nomes no escopo do template, e um deles pode colidir com `$nome`, `$dados`
ou qualquer variável da costura. Pior: quem lê o template não sabe de onde veio `$pessoas`. Com
`$dados`, toda variável da página é visivelmente dado, e o único caminho de entrada é o parâmetro.

**`e()` mudou de casa.** Ela escapava texto para HTML e morava no meio da validação, entre
`normalizarEspacos()` e `cpfValido()`. Nenhuma linha de regra a chama. Ela pertence à apresentação, e
foi junto com o HTML, para o único arquivo que a usa.

O que a função **não** faz é tão importante quanto o que faz: não tem cache, não tem herança de
layout, não tem linguagem de template, não escolhe arquivo por convenção. O capítulo 2 avisou sobre a
camada que só repassa. `visao()` não é camada; é uma costura de seis linhas com um trabalho que nem o
`index.php` nem o template conseguem fazer sozinhos, que é trocar escopo por string.

## Os três templates

A página é montada em três pedaços: a moldura, o formulário e a tabela. O `index.php` chama os dois
últimos primeiro e entrega o resultado ao primeiro.

::: legenda
**`app/views/layout.php`** (32 linhas)
:::

```php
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
```

O layout recebe `conteudo` já pronto e o imprime sem `e()`. Isso não é descuido: aquele texto é HTML
produzido pelos outros dois templates, não dado vindo de fora. `e()` continua onde importa, em tudo
que o usuário digitou: `aviso`, `erro` e o título.

O título virou dado porque aparece duas vezes, no `<title>` e no `<h1>`. Duas cópias de uma string são
uma cópia que vai divergir.

::: legenda
**`app/views/formulario.php`** (21 linhas)
:::

```php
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
```

O formulário tem `if` e `foreach`, e isso não é contradição. A regra que separa apresentação de negócio
não é "template sem lógica"; é "template decide como mostrar, nunca o que é permitido". Escolher a
ação do `form` por causa do modo de edição é mostrar. Conferir se o CPF é válido seria decidir, e isso
não está aqui.

::: legenda
**`app/views/tabela.php`** (31 linhas)
:::

```php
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
```

Repare no `&amp;` do link de edição. Não é `e()` trabalhando: é texto literal do template. Em HTML, o
`&` de um endereço dentro de atributo deve ser escrito `&amp;`, e o navegador lê como `&`. O PHP não
escapa o que está escrito no arquivo, só o que vem de variável. É também por isso que a asserção do
capítulo 5 conta `?acao=editar&amp;id=` e não `?acao=editar&id=`: o teste lê o HTML como ele sai do
servidor, não como o navegador interpreta.

Os três templates têm uma coisa em comum que vale nomear: nenhum chama `$pdo`, nenhum lê `$_POST`,
nenhum valida. São funções de `$dados` para texto. Quem garante isso não é disciplina, é o único
caminho de entrada que a costura oferece.

## O `index.php` depois do corte

O jeito rápido de conferir que a extração não levou regra junto é o `diff` contra o arquivo do
capítulo 4. Três hunks, e todos caem onde deviam.

::: legenda
**`diff -u exemplos/cap04/app/index.php exemplos/cap06/app/index.php`** (resumido; as 84 linhas de HTML
saem inteiras)
:::

```diff
@@ -2,6 +2,8 @@
 declare(strict_types=1);
 
+require __DIR__ . '/visao.php';
+
 // ------------------------------------------------------------------ 1. banco
@@ -29,11 +31,6 @@
-function e(mixed $valor): string
-{
-    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
-}
-
 function cpfValido(string $cpf): bool
@@ -182,88 +179,17 @@
 $pessoas = $pdo->query('SELECT * FROM pessoas ORDER BY nome')->fetchAll();
 $editando = (int) $valores['id'] > 0;
-?>
-<!DOCTYPE html>
-... (84 linhas de HTML)
-</html>
+
+// ------------------------------------------------------------ 4. apresentação
+$formulario = visao('formulario', [
+    'valores' => $valores,
+    'erros' => $erros,
+    'editando' => $editando,
+]);
+
+echo visao('layout', [
+    'titulo' => 'Cadastro de pessoas',
+    'aviso' => $mensagem,
+    'erro' => $erros['geral'] ?? '',
+    'conteudo' => $formulario . visao('tabela', ['pessoas' => $pessoas]),
+]);
```

Fora a função `e()`, que mudou de arquivo, entre a linha 6 e a 179 não há uma única mudança de sinal.
Banco, `texto()`, `normalizarEspacos()`, `cpfValido()`, `validar()` e o bloco de ações estão idênticos
ao capítulo 4, byte por byte. Se um dia esse `diff` mostrar alteração no meio da validação, a extração
foi longe demais.

O que entrou: o `require` no topo e o bloco de apresentação no fim, quinze linhas que escolhem
template, montam os três arrays de dados e imprimem. O que saiu: a função `e()`, que mudou de arquivo,
e a página inteira. O `?>` que fechava o PHP não existe mais, porque não há mais HTML para ele abrir.

O `index.php` continua sendo um arquivo só, com quatro blocos numerados: banco, validação, ações,
apresentação. A diferença é que agora os comentários de bloco dizem a verdade. Antes, o bloco 3
terminava no meio do HTML e ninguém sabia onde o 4 começava.


## A suíte não mudou, mas ganhou um teste

O `docker-compose.yml` deste capítulo é o do capítulo 5 com uma diferença de uma linha: o volume aponta
para `./app` em vez de `../cap04/app`. O app agora tem pasta própria, e a suíte veio junto, copiada.

```bash
$ cd exemplos/cap06
$ docker compose up -d
$ docker compose run --rm testes
 Container cap06-app-1  Waiting
 Container cap06-app-1  Healthy
ok    lista vazia
ok    cadastro
ok    cpf repetido
ok    cpf inválido
ok    normalização de espaços
ok    edição
ok    edição não afeta outra pessoa
ok    exclusão
ok    id inexistente
ok    persistência
ok    escapamento de HTML

11 testes, 0 falha(s)
```

As dez primeiras linhas são as mesmas dez funções do capítulo 5, com o mesmo texto e as mesmas
asserções. O `diff` entre `cap05/tests` e `cap06/tests` mostra três arquivos idênticos e um quarto que
ganhou uma função e uma linha de registro.

Por que ganhou. O capítulo 5 foi honesto sobre o buraco: "`e()` com aspas: nada disso aparece na tela,
então nada disso é testado aqui". A extração não criou esse buraco, mas multiplicou as chances de cair
nele: agora são quatro `e()` na tabela, um por célula, e cada nova tela nasce com a mesma dúvida. Um
teste fecha a questão para sempre.

::: legenda
**`tests/rodar.php`** (o teste novo; o resto do arquivo é o do capítulo 5)
:::

```php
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
```

Duas asserções para o mesmo fato, de propósito: uma confere o texto escapado, a outra confere que a
marcação não existe. A primeira pega quem remove o `e()`; a segunda pega quem remove o `e()` e escreve
`&lt;` na mão em outro lugar.

O nome passa pela validação porque é válido: três letras ou mais, sem campo vazio. O `<b>` não é
aceito nem recusado pela regra de negócio; é texto como qualquer outro. Quem decide que ele não vira
negrito é a apresentação, e é isso que o teste vigia.

::: nota
**Teste que nasce verde.** O capítulo anterior chamou de armadilha o teste que nunca falhou. Este
nasceu verde e passa no monólito também. A diferença é o que ele registra: não é uma funcionalidade
nova, é comportamento que já existia e que ninguém tinha posto no papel. Teste de caracterização nasce
verde por definição; o que não pode é ficar sem nunca ter sido visto vermelho. Veremos isso na próxima
seção, e de novo nos exercícios.
:::


## O teste novo, falhando

Antes de confiar nele, é preciso vê-lo reprovar. Tire o `e()` da célula do nome, no `tabela.php`, e
rode a suíte:

```bash
$ sed -i "s/e(\$pessoa\['nome'\])/\$pessoa['nome']/" app/views/tabela.php
$ docker compose run --rm testes
ok    persistência
FALHA escapamento de HTML
      o nome aparece escapado
          não achei: Ana &lt;b&gt;Lima&lt;/b&gt; &amp; Cia

11 testes, 1 falha(s)
```

Uma falha, e é a que devia ser. Devolva o `e()` à célula antes de seguir. O nome da Maria, do João e
das outras passa intacto: nenhum deles tem `<` no nome, e é justamente por isso que dez testes não
viram nada. O único que monta o caso é o que foi escrito para isso.

::: nota
**Se a suíte vier verde depois da edição, rode de novo.** O `php:8.3-apache` vem com OPcache ligado, e
ele relê arquivos alterados a cada dois segundos (`opcache.revalidate_freq=2`). Editar e rodar no mesmo
segundo pode servir o código antigo. Espere dois segundos, rode outra vez, e a falha aparece.
:::

Vale notar o que o teste **não** diz: ele não aponta o arquivo nem a linha. "Não achei Ana
&lt;b&gt;..." é sintoma. A causa está no template que você acabou de editar, e o teste não sabe disso.
Isso é o preço de testar pela interface, e volta na conta do capítulo 5.

## A prova que interessa

A pergunta que fecha o capítulo não é se a tela funciona. É se a suíte aceitaria o código antigo, para
provar que o corte mudou estrutura e não comportamento. Abra o `docker-compose.yml`, troque a primeira
linha de volume por `../cap04/app:/var/www/html:ro`, suba e rode:

```bash
$ docker compose down -v
$ docker compose up -d
$ docker compose run --rm testes
ok    lista vazia
ok    cadastro
ok    cpf repetido
ok    cpf inválido
ok    normalização de espaços
ok    edição
ok    edição não afeta outra pessoa
ok    exclusão
ok    id inexistente
ok    persistência
ok    escapamento de HTML

11 testes, 0 falha(s)
```

Onze verdes no monólito de 269 linhas, onze verdes no `index.php` de 195 com quatro arquivos novos. A
suíte não tem como distinguir os dois, e é exatamente esse o ponto: o contrato é o comportamento, não a
organização dos arquivos. Enquanto as onze linhas ficarem verdes, os capítulos 7 a 10 podem mover o que
quiserem.

Devolva a linha do compose para `./app` antes de seguir.

::: conceito
**Refatoração.** Martin Fowler define como mudança na estrutura interna do código sem alterar o
comportamento observável. A definição só tem valor prático quando existe algo que observe o
comportamento de fora, no caso onze testes HTTP. Sem eles, "refatoração" é o nome que se dá a uma
aposta que deu certo.
:::

## O que a extração não resolveu

O corte tirou o maior pedaço, não o mais caro. Cinco problemas continuam de pé, e é bom que estejam
nomeados antes de o capítulo 7 mexer em outra coisa.

**O `index.php` ainda tem 195 linhas e faz quatro trabalhos.** Abre conexão, valida, decide ação e
monta a resposta. A diferença é que agora dá para ler cada bloco até o fim. O roteamento por
`if ($acao === ...)` sai no capítulo 10; o SQL que mora nas ações, no capítulo 9; e a validação que
abre conexão, entre os capítulos 7 e 9.

**As views são alcançáveis por URL.** O Apache serve tudo que está na pasta do site, inclusive
`views/tabela.php`. Sem quem a inclua, ela não tem `$dados`:

```
$ curl http://localhost:8080/views/tabela.php
<b>Warning</b>:  Undefined variable $dados in <b>/var/www/html/views/tabela.php</b> on line <b>1</b>
```

Responde 200 e entrega uma tabela quebrada com caminho de arquivo no meio. O conserto é a pasta
`public/` como raiz do site, com um único arquivo de entrada, assunto do capítulo 10. Até lá, o
defeito é consequência aceita de um docroot que é a pasta inteira.

**Os templates conhecem o formato dos dados.** `$pessoa['nome_genitora']` é o nome da coluna. Enquanto
o array vier do `SELECT *`, tudo bem. Quando o capítulo 9 devolver objetos no lugar de arrays, os três
templates vão precisar mudar, e vão, com a suíte avisando se a mudança quebrar algo.

**`validar()` continua com `global $pdo` e `texto()` continua lendo `$_POST`.** O HTML saiu; a entrada
suja ficou. Uma função que lê variável global não roda fora de uma requisição, então o próximo passo
não é cortar mais: é conseguir testar uma função sem subir o Apache.

**O CSS mora dentro do layout.** Trinta linhas de estilo no meio do HTML, e nenhum teste olha para
elas, o que é justo, porque estilo não é comportamento do servidor.

## O que fica deste capítulo

- Corta-se primeiro o que é grande, é burro e é observável. Os três critérios juntos evitam discussão
  de gosto.
- A costura entre controle e template é de seis linhas. `$dados` em vez de `extract()` custa
  verbosidade e compra legibilidade: no template, tudo que não é `$dados` não é dado.
- Template decide **como** mostrar. `if` e `foreach` de apresentação são permitidos; validação, não.
- `e()` pertence à apresentação e viaja com o único arquivo que a usa.
- O `diff` é a prova do corte: fora a mudança de casa de `e()`, nada entre a linha 6 e a 179 mudou.
- A suíte é o contrato. Onze verdes no monólito e onze no refatorado significam que a estrutura mudou
  e o comportamento não.

O capítulo 7 não corta nada. Ele abre o arquivo para examinar o que a suíte HTTP não alcança: os ramos
internos de `cpfValido()`, os espaços que `normalizarEspacos()` colapsa, a máscara que `validar()`
remove. Testar isso por HTTP custa uma requisição por caso; testar como função custa microssegundos.
Antes de mover mais código, o livro precisa de uma segunda rede, mais fina que a primeira.

::: maos
**Primeira tarefa.** No `views/tabela.php`, troque o cabeçalho `<th>RG</th>` por `<th>Documento</th>`
e rode a suíte: onze verdes. Nenhum teste confere esse texto. A tela do usuário mudou, o contrato não.
A pergunta que fica: esse cabeçalho deveria estar no contrato? Depende de quem usa a página: se alguém
raspa o HTML, o texto é contrato; se só o olho humano lê, não é.

**Segunda tarefa.** Tire o `<style>` do `layout.php`, ponha em `views/estilo.php` e inclua com
`<?php require __DIR__ . '/estilo.php'; ?>` logo antes de `</head>`. Rode a suíte: onze verdes. CSS não
é comportamento; teste HTTP não enxerga cor nem margem. Guarde a conclusão para o capítulo 10: quanto
mais longe da regra de negócio, menos a suíte protege, e mais barato é errar.

**Terceira tarefa.** Escreva um teste para o `e()` do formulário, que a suíte ainda não cobre. Cadastre
uma Maria com CPF válido, depois envie o formulário com o nome `Ana <b>Lima</b>` e o mesmo CPF: a
resposta é `422`, com a mensagem de CPF repetido e o campo preservado como
`value="Ana &lt;b&gt;Lima&lt;/b&gt;"`. Deve passar de primeira. Se falhar, o escapamento do formulário
está quebrado, e aí você achou um defeito que ninguém tinha visto.
:::

