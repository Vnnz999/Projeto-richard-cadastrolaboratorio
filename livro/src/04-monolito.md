# 4. O cadastro em um arquivo só

Este é o capítulo que o resto do livro desmonta. No fim dele você tem o cadastro de pessoas
funcionando: cadastrar, listar, editar e excluir, com validação de CPF e os dados em SQLite. Tudo em
um arquivo PHP de 269 linhas, mais um `docker-compose.yml` de 14.

O arquivo resolve o problema. É justamente por isso que ele serve de ponto de partida. Refatorar
código que não funciona ensina pouco, porque qualquer mexida parece melhoria. O problema
interessante é outro: o código funciona, ninguém escreveu teste, e a próxima mudança precisa
acontecer sem quebrar o que está de pé.

## O que a aplicação faz

O cadastro guarda quatro campos por pessoa; o banco acrescenta o `id`. A tabela abaixo é a
especificação inteira. Não existe requisito escondido no código.

| O que você faz | O que a tela mostra |
| --- | --- |
| abre `http://localhost:8080` | formulário vazio e a lista (vazia na primeira vez) |
| cadastra dados válidos | "Pessoa cadastrada." e a linha nova na lista |
| repete um CPF que já existe | mensagem no campo CPF, com o que você digitou preservado |
| digita CPF inválido | mensagem no campo CPF, e nada é gravado |
| clica em Editar | formulário preenchido, botão "Salvar alterações" |
| clica em Excluir | confirmação do navegador e a linha some |
| recarrega a página | os dados continuam lá |

: O comportamento do cadastro. Esta tabela vira teste no capítulo 5. {.inteira}

Os campos são `nome`, `cpf`, `rg` e `nome_genitora`. O CPF é gravado só com dígitos, sem ponto e sem
traço, porque é essa forma que o banco compara na hora de recusar duplicata. Use dados fictícios:
CPF e RG de pessoa real são dados pessoais, e a LGPD vale também em projeto de estudo.

## Como rodar

Um serviço, uma porta, um volume. O `docker-compose.yml` do exemplo:

::: legenda
**`docker-compose.yml`**
:::

```yaml
services:
  app:
    image: php:8.3-apache
    ports:
      - "${PORTA:-8080}:80"
    environment:
      DB_PATH: /var/lib/cadastro/pessoas.sqlite
    volumes:
      - ./app:/var/www/html
      - dados:/var/lib/cadastro
    command: sh -c "chown -R www-data:www-data /var/lib/cadastro && apache2-foreground"

volumes:
  dados:
```

`docker compose up -d`, e a página está em `http://localhost:8080`. Se a porta estiver ocupada,
`PORTA=8081 docker compose up -d` resolve sem editar arquivo. O exemplo completo está em
`livro/exemplos/cap04/`, no repositório do livro.

Três detalhes desse YAML importam. O `app/` é montado no lugar do `DocumentRoot` do Apache, então
editar `app/index.php` já muda o que o navegador recebe, sem rebuild. O volume `dados` mantém o
SQLite fora do código: `docker compose down` preserva, `down -v` apaga. E o `command` faz um `chown`
antes de subir o Apache, porque o volume nasce com dono `root` e o processo roda como `www-data`.
Sem esse `chown`, a primeira requisição termina em "unable to open database file".

::: nota
**Sem framework, sem build.** A imagem `php:8.3-apache` traz Apache e `pdo_sqlite` prontos. Não há
`composer.json`, não há etapa de compilação. Se você já tem PHP 8.3 na máquina, o mesmo arquivo roda
com `php -S localhost:8080 -t app`; o resto do capítulo não muda. E, como não há `build`, atualizar
a imagem é `docker compose pull` seguido de `up -d`: o `--pull` do capítulo 3 vale para imagem
construída, não para imagem baixada.
:::

## O arquivo

A listagem abaixo é o arquivo inteiro, na ordem em que está no disco. Quatro comentários dividem o
território: banco, validação, ações e página.

::: legenda
**`app/index.php`** (269 linhas)
:::

```{.php .longo}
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
```

A ordem conta a história. A conexão acontece antes de qualquer coisa. A validação usa a conexão para
conferir CPF repetido. As ações usam as duas. A página, no fim, usa tudo. Um bloco depende do
anterior, e é isso que faz dele um monólito: não há costura entre as partes, há ordem de execução.

## A leitura guiada

### Bloco 1: o banco nasce com a requisição

As primeiras linhas abrem o SQLite e criam a tabela. `PDO::ATTR_ERRMODE` valendo exceção é a decisão
mais importante do bloco: erro de SQL deixa de ser silêncio e vira interrupção. O caminho vem de
`DB_PATH`, com fallback para a pasta do próprio arquivo. É por isso que o volume funciona: dentro do
container, o caminho aponta para `/var/lib/cadastro`.

O `CREATE TABLE IF NOT EXISTS` roda em toda requisição, inclusive na listagem. Custa pouco e resolve
o problema de não ter script de migração: o banco se cria sozinho na primeira visita. O sintoma está
no verbo. Uma leitura de página está executando DDL. Com uma tabela e um volume, ninguém sente. Com
quatro tabelas e duas pessoas programando, o esquema passa a ter dono e hora para mudar.

### Bloco 2: a validação que conhece o banco

`texto()` lê `$_POST` e devolve string aparada. `e()` escapa para HTML. `cpfValido()` é a função do
capítulo 2, com a mesma lógica de dígito verificador. `normalizarEspacos()` colapsa brancos
repetidos. As duas são puras: não sabem o que é HTTP nem o que é banco, e são as únicas partes do
arquivo que um teste consegue chamar sem montar um site. Essa é a pista do que está errado no resto.

`validar()` recebe os dados e o `id`, normaliza nome, CPF e genitora, confere campo por campo e
devolve dois arrays: valores e erros. O CPF repetido é conferido com `global $pdo`, dentro da função.
Essa linha é o nó do capítulo. Uma regra de negócio, "CPF não se repete", só roda dentro de uma
requisição com conexão aberta. Não existe como chamar `validar()` num teste sem montar `$_POST` e um
banco antes. A regra está soldada ao ambiente.

Repare também no contrato das mensagens: a chave do erro é o `name` do input (`nome`, `cpf`, `rg`,
`nome_genitora`). É isso que permite ao template colocar cada mensagem embaixo do campo certo, sem
procurar texto. O capítulo 10 transforma esses arrays no JSON de erro do capítulo 3.

### Bloco 3: as ações num if/elseif

`$acao` vem da query string. As ações são `salvar`, `atualizar`, `excluir` e `editar`; sem ação, a
página lista. Não há roteador: há comparação de string, em sequência, no meio do arquivo.

A ordem das comparações importa. `excluir` responde primeiro, porque não precisa de formulário nem
de validação. `salvar` e `atualizar` compartilham o caminho até a validação e se separam no SQL.
Quando a validação falha, o código troca o status para `422` e cai no template com os erros: a mesma
página, com mensagens.

Quando dá certo, `header('Location: ...')` e `exit`. Esse é o padrão Post/Redirect/Get, e ele
resolve o clique duplo. O navegador recebe um redirecionamento, faz um `GET`, e atualizar a página
não reenvia o formulário. A refatoração não pode perder esse par de linhas.

### Bloco 4: a página inteira no fim do arquivo

O `?>` fecha o PHP e o resto é HTML com `<?= ?>` no meio. O mesmo template serve para lista e para
edição: `$editando` decide o texto do botão, a ação do formulário e se o link Cancelar aparece. As
mensagens de sucesso vêm da query string (`?msg=criado`), não de sessão. Parece gambiarra e resolve
bem: sobrevive a `F5`, porque o `GET` é idempotente.

`e()` aparece em todo valor que vem de fora. Sem ele, um nome com `<script>` viraria código na
página de quem abrisse a lista. O CPF aparece sem máscara, do mesmo jeito que está no banco.

O formulário de exclusão é um `<form method="post">` dentro da célula da tabela, com `onsubmit`
pedindo confirmação. `POST` porque exclusão altera estado; confirmação porque o navegador não tem
desfazer. Note que nenhum input tem `required`: quem valida é o servidor, e o navegador não é
confiável. O capítulo 10 tira essa validação do meio do HTML e a coloca numa camada que responde em
JSON.

## O que precisa continuar igual

Antes da lista de problemas, a lista do que não se toca. Refatoração é mudança de estrutura com
comportamento preservado, e estes cinco pontos são comportamento:

- **Prepared statements em toda consulta.** Nenhum valor entra na string de SQL; os `?` recebem um
  array em `execute()`. É o que separa dado de comando e fecha a porta da injeção de SQL.
- **`e()` em toda saída que vem de fora.** Nome, CPF, RG e genitora passam por `htmlspecialchars`
  antes de virar HTML. O que protege a lista é isso, não a boa intenção de quem digita.
- **Validação no servidor.** O formulário não tem `required` nem `pattern`. Quem decide se os dados
  prestam é o PHP, e é por isso que um `curl` também recebe `422`.
- **Post/Redirect/Get.** Criar, editar e excluir terminam em redirecionamento. Sem isso, `F5` repete
  um `POST` e cria linha dobrada.
- **CPF só com dígitos no banco.** A máscara é assunto de tela. Guardar `111.444.777-35` obrigaria a
  normalizar em toda comparação e deixaria a porta aberta para duas representações do mesmo CPF.

## O que está errado aqui

Errado não é o resultado; é o custo de mudar. A tabela liga cada sintoma ao capítulo que resolve.

| Sintoma no arquivo | Por que dói | Onde o livro resolve |
| --- | --- | --- |
| `validar()` usa `global $pdo` | a regra não roda fora de uma requisição, e testar exige subir o site | 7 e 9 |
| `texto()` lê `$_POST` direto | a entrada não é parâmetro, é variável global; não há como alimentar a função num teste | 7 |
| Ações num `if/elseif`, com `header()` no meio | cada ação nova engorda o bloco central, e resposta HTTP se mistura com regra | 6 e 10 |
| SQL em string dentro das ações | o banco está no controle de fluxo; trocar SQLite vira caça a string | 9 |
| HTML, PHP e regra no mesmo arquivo | um ajuste de layout pode quebrar validação, e ninguém percebe até o cliente reclamar | 6 |

: Os sintomas do monólito e o capítulo que trata cada um. {.inteira}

Com as letras do SOLID em mãos, três desses sintomas já têm nome. `global $pdo` e `$_POST` lidos dentro
da função são o **D**: o código busca a dependência em vez de recebê-la. O `if/elseif` que engorda a cada
ação é o **O**: para estender, é preciso editar o que já funciona. E o arquivo que muda por dois donos,
quem pede tela e quem pede regra, é o **S**. O **I** e o **L** só fazem sentido quando existir mais de
uma implementação da mesma pergunta, no capítulo 9. Os capítulos 6 a 10 abrem uma caixa **PRINCÍPIO** e
uma seção de aplicação para cada uma dessas letras.

Nenhum desses problemas é de segurança. Todos são de manutenção, e é por isso que o código passa no
roteiro manual e mesmo assim é caro de evoluir.

::: nota
**O contrato do capítulo 3 não aparece neste arquivo.** A API JSON é o destino, não o ponto de
partida. Aqui a resposta é HTML; o capítulo 10 separa as duas coisas e devolve `201`, `204` e `422`
no lugar de redirecionamentos. Até lá, o capítulo 3 serve para ler o que o navegador faz quando você
clica em Cadastrar.
:::

## Defeitos que ficam

O arquivo tem defeitos que este livro não corrige na primeira passada, e vale nomeá-los para que
ninguém confunda refatoração com conserto de tudo:

- não há proteção contra CSRF: outro site pode disparar um `POST` para `?acao=excluir`;
- a lista não tem paginação: com dez mil pessoas, a página carrega dez mil;
- duas requisições simultâneas com o mesmo CPF podem passar juntas pela conferência; o `UNIQUE` da
  tabela impede a duplicata, mas a segunda resposta vira erro em vez de mensagem no campo;
- a imagem oficial do PHP vem com `display_errors` ligado, então um erro aparece na tela com caminho
  de arquivo, o que em produção é presente para atacante.

Cada um desses itens vale um teste antes do conserto. O capítulo 5 estabelece a rede; os capítulos
seguintes mexem na estrutura sem tocar nessa lista.

## Por que não consertar agora

O capítulo 2 citou Michael Feathers: código legado é código sem teste. O arquivo deste capítulo é
exatamente isso. Ele funciona, ninguém sabe até onde, e não existe nada que avise quando algo parar
de funcionar.

Consertar sem rede de proteção tem custo previsível. Você move a validação para uma função pura e
descobre, três dias depois, que o formulário de edição passou a gravar CPF com máscara. Ou troca o
`SELECT *` por uma lista de colunas e esquece uma que o template usava. Nenhum desses erros aparece
no `git diff`; eles aparecem no cliente.

Por isso o capítulo 5 não move uma linha do `index.php`. Ele pega a tabela do começo e o roteiro do
fim, e transforma em teste. Só depois a tesoura entra.

::: conceito
**Teste de caracterização.** Você não escreve o teste para provar que o código está certo. Escreve
para registrar o que ele faz hoje, inclusive o que você considera errado. Se o comportamento mudar
sem intenção, o teste avisa. É a diferença entre refatorar com mapa e refatorar de olho fechado.
:::

## O roteiro de aceitação

Sete passos, três minutos, banco vazio. Comece com `docker compose down -v && docker compose up -d`.
Anote o resultado de cada passo: no capítulo 5, cada um vira uma asserção.

1. **Lista vazia.** Abra a página. Esperado: "Nenhuma pessoa cadastrada." e nenhuma tabela.
2. **Cadastro.** Nome `Maria da Silva`, CPF `111.444.777-35`, RG `12.345.678-9`, genitora
   `Ana da Silva`. Esperado: a lista volta com "Pessoa cadastrada." e a linha da Maria, e o
   formulário está limpo.
3. **CPF repetido.** Cadastre de novo, com o mesmo CPF e outro nome. Esperado: status `422` (na aba
   Network), a mensagem "Já existe uma pessoa cadastrada com este CPF." embaixo do campo, e o nome
   digitado preservado.
4. **CPF inválido.** Troque o CPF por `111.444.777-36`, com o dígito verificador errado. Esperado:
   `422` e "O CPF informado é inválido."; a lista não ganha linha.
5. **Edição.** Clique em Editar na linha da Maria. Esperado: formulário preenchido, botão "Salvar
   alterações" e link Cancelar. Mude para `Maria da Silva Santos` e salve. Esperado: "Dados
   atualizados.", uma linha só, com o nome novo e o mesmo CPF.
6. **Exclusão.** Clique em Excluir. Esperado: a confirmação do navegador; ao aceitar, "Pessoa
   removida." e a lista vazia.
7. **Persistência.** Cadastre alguém, rode `docker compose restart` e recarregue. Esperado: a pessoa
   continua lá.

Se um passo falhar, pare. Roteiro que não passa hoje não serve de rede de proteção amanhã.

::: armadilha
**O passo 3 esconde uma normalização.** O CPF é limpo antes da comparação: `111.444.777-35` e
`11144477735` são o mesmo valor para o banco. Se você testar só com máscara, não sabe se a limpeza
funciona. Teste as duas formas.
:::

## O que fica deste capítulo

- Um arquivo, quatro blocos: banco, validação, ações e página.
- O código funciona, e é isso que torna a refatoração mensurável: comportamento tem de continuar.
- A regra de CPF único mora numa função que depende de `$_POST` e de `$pdo`. Não há como testá-la
  isolada.
- Prepared statement, escape na saída, validação no servidor e Post/Redirect/Get são o que a
  refatoração precisa manter.
- Sem teste, melhoria é aposta. O roteiro de sete passos é a apólice.

O capítulo 5 transforma o roteiro em código, sem tocar no `index.php`. Você vai ver o primeiro teste
falhar por um motivo bobo, corrigir o teste, e entender por que essa ordem importa.

::: maos
**Primeira tarefa.** Conte quantos pontos do `index.php` precisariam mudar para acrescentar o campo
"data de nascimento". Não implemente; só conte e anote. São seis: tabela, validação, INSERT, UPDATE,
formulário e tabela do HTML. Guarde a lista: ela é o argumento do capítulo 6.

**Segunda tarefa.** Rode o roteiro duas vezes seguidas, sem limpar o banco. O passo 1 falha na
segunda. O roteiro supõe banco vazio, e o teste do capítulo 5 vai precisar garantir isso a cada
execução.

**Terceira tarefa.** Numa cópia do arquivo, troque o `?` do `WHERE` do `UPDATE` por `1` e passe só os
quatro campos no `execute`. Cadastre duas pessoas e edite a segunda: a página volta com erro, porque a
gravação tentou pôr o CPF do João na linha da Maria e o `UNIQUE` recusou. O banco fez o papel de rede.
O capítulo 5 mostra o teste que pega o mesmo defeito e o que acontece quando o banco não tem como
ajudar.
:::
