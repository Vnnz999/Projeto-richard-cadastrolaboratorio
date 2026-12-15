# 7. A segunda rede

O capítulo 6 prometeu que este não cortaria nada. A promessa vale para o comportamento: a tela
continua a mesma e os onze testes HTTP continuam verdes. A estrutura muda outra vez, e agora por
exigência do teste. A validação sai do `index.php` e vira `validacao.php`, sem banco, sem `$_POST` e
sem HTML, porque só assim uma função pode ser chamada fora de uma requisição.

O ganho é mensurável. Quarenta e um casos rodam em 1,3 ms, contra 0,65 segundo para as trinta e
duas requisições da suíte HTTP. Mais importante: há um defeito real que a suíte HTTP aceita de olhos
fechados e que a segunda rede pega na hora. Ele aparece no fim do capítulo, com as duas execuções
impressas.

## O que uma requisição custa

Cada caso de teste tem um preço, e o preço decide quantos casos você escreve.

| | suíte HTTP (capítulo 5) | suíte de unidade (este capítulo) |
| --- | --- | --- |
| o que roda | 11 testes, 32 requisições | 6 grupos, 41 casos |
| tempo | 0,65 s | 1,3 ms |
| banco | apagado e recriado a cada teste | nenhum |
| app no ar | obrigatório | dispensável |
| o que enxerga | status, cabeçalho e HTML | valor de retorno |
| custo por caso | 20 ms | 32 µs |

: As duas suítes do cadastro, medidas na mesma máquina; a de unidade varia entre 0,5 e 1,3 ms. {.inteira}

Vinte milissegundos por requisição e trinta e dois microssegundos por caso. A diferença é de umas
seiscentas vezes, e ela cresce quando o caso é sobre uma função pequena: `cpfValido()` foi chamada cem
mil vezes em 161 ms, o que dá 1,6 microssegundo por chamada, sem banco e sem rede no caminho.

Custo, porém, é o argumento fraco. Teste é barato de rodar e caro de escrever, e escrever quarenta
casos custa mais que escrever dez. O argumento forte é o alcance. Pelo HTTP você pergunta "a página
aceitou?". É uma pergunta só, e a resposta vem em HTML. Pelo HTTP não dá para perguntar "o que
`cpfValido()` faz com um CPF que tem zero como dígito verificador?", nem "essa função foi chamada?",
nem "esse erro ficou no campo certo?", sem montar uma requisição, um banco limpo e uma busca no corpo
da resposta para cada pergunta.

O capítulo 2 chamou de saudável a pirâmide com base larga de testes de unidade. O capítulo 5 explicou
por que o cadastro começou de cabeça para baixo: não havia função que rodasse fora de uma requisição.
Esta é a hora de virar a pirâmide, e ela vira na medida em que o código permite.

## A função que não roda sozinha

A primeira tentativa é a que qualquer um faz: chamar a função.

```bash
$ cd exemplos/cap07/app
$ php -r 'require "index.php";' | head -6
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Cadastro de pessoas</title>
```

O `require` funcionou e o que saiu foi uma página. Não há como pedir `cpfValido("123.456.789-09")`
depois disso sem receber o HTML na saída padrão, e o processo já abriu banco, leu superglobal e montou
resposta antes de qualquer pergunta. Se a pasta for somente leitura, como a que o compose monta, ele
nem chega ao fim:

```bash
$ php -r 'require "index.php";'
Fatal error: Uncaught PDOException: SQLSTATE[HY000] [14] unable to open database file
  in /app/index.php:11
```

Linha 11 é a construção do `PDO`. Para chegar a uma função de validação, o PHP precisa abrir um arquivo
SQLite na linha 11, e é aí que a ideia de testar a função morre. O arquivo não é uma biblioteca de
funções; é um programa que se executa quando incluído.

Duas linhas amarram as funções ao request. Uma está dentro de `texto()`:

```php
function texto(string $campo): string
{
    return trim((string) ($_POST[$campo] ?? ''));
}
```

A entrada não chega por parâmetro, chega por variável global. Para chamar `texto('nome')` num teste,
seria preciso montar um `$_POST` antes. Funciona, mas é o mesmo truque que o capítulo 5 recusou: fingir
uma requisição para testar uma regra que não tem nada de HTTP.

A outra linha é o `global $pdo` de `validar()`, e essa é pior. `$_POST` é um array e dá para escrever
um; a conexão é um objeto vivo, com estado, e `validar()` a usa no meio do caminho, entre conferir o
dígito verificador e devolver a lista de erros. Uma função que abre conexão não é uma função; é um
pedaço de programa com assinatura de função.

::: conceito
**Teste de unidade.** Testa uma unidade de comportamento sem banco, sem rede e sem servidor. A
definição não fala de classe nem de framework: fala do que está ausente. O teste do capítulo 5 é de
ponta a ponta porque atravessa Apache, PHP, SQLite e HTML. Este é de unidade porque chama uma função
com dois argumentos e lê o retorno.
:::

## O corte que o teste pediu

O corte é o mesmo de sempre: tirar do `index.php` o que não precisa estar lá. A diferença é o critério.
No capítulo 6 o escolhido foi o pedaço grande, burro e observável. Agora o escolhido é o pedaço que o
teste precisa alcançar, e o teste não alcança nada que abra conexão ao ser incluído.

Nasce `app/validacao.php`, com as quatro funções de regra e nenhuma linha de banco, de superglobal ou
de impressão.

::: legenda
**`app/validacao.php`** (96 linhas)
:::

```{.php .longo}
<?php

declare(strict_types=1);

/**
 * Regras do cadastro. Nada aqui abre conexão, lê superglobal ou imprime HTML:
 * tudo entra por parâmetro e sai por retorno, então qualquer um pode chamar,
 * inclusive um teste rodando na linha de comando.
 */

/** Lê um campo da origem informada, sem espaços nas pontas. */
function texto(array $origem, string $campo): string
{
    return trim((string) ($origem[$campo] ?? ''));
}

function normalizarEspacos(mixed $valor): string
{
    return preg_replace('/\s+/u', ' ', trim((string) $valor)) ?? '';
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
 *
 * CPF repetido é a única pergunta que depende de banco, e ela chega de fora:
 * $cpfEmUso recebe o CPF já sem máscara e o id da pessoa em edição (0 no
 * cadastro), e devolve true quando outra pessoa já tem o número.
 *
 * @param callable(string, int): bool $cpfEmUso
 * @return array{0: array<string, mixed>, 1: array<string, string>}
 */
function validar(array $dados, int $id, callable $cpfEmUso): array
{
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
    } elseif ($cpfEmUso($dados['cpf'], $id)) {
        $erros['cpf'] = 'Já existe uma pessoa cadastrada com este CPF.';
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
```

Três coisas mudaram, e nenhuma delas é estilo.

**`texto()` ganhou a origem.** `texto(array $origem, string $campo)`. Quem chama escolhe de onde ler, e
o `index.php` passa `$_POST`. A função continua fazendo o mesmo `trim`, agora com a entrada visível na
assinatura. Um teste passa `['nome' => '  Ana  ']` e lê o resultado.

**`validar()` ganhou a pergunta que não sabe responder.** A conferência de CPF repetido é a única parte
da regra que precisa do banco. Em vez de buscar o `$pdo` no escopo global, a função recebe uma função:
`callable $cpfEmUso`, que leva o CPF já normalizado e o id em edição e devolve `true` quando outra
pessoa já tem o número. Quem sabe responder fica no `index.php`, junto da conexão.

**A ordem dos `elseif` virou a regra.** CPF vazio não é consultado, CPF com onze dígitos e dígito errado
não é consultado, e só o CPF plausível chega à consulta. Isso já era verdade no capítulo 4, com o
`else` envolvendo a query. A diferença é que agora dá para provar, com uma função que estoura se for
chamada, sem banco nenhum no caminho.

::: principio
**D · Dependency Inversion.** Na formulação de Robert C. Martin (2000), módulos de política não devem
depender de detalhes, e sim de uma abstração. Aqui a política é a validação e o detalhe é uma consulta
SQL. Antes, `validar()` buscava o `$pdo` no escopo global e dependia do SQLite; agora recebe
`callable $cpfEmUso` e depende de uma promessa: "existe uma função que responde se este CPF é de outra
pessoa".

A inversão não é a interface. O tipo `callable` e um comentário dizendo o que ele recebe já invertem a
dependência, porque quem chama escolhe o que entra. Interface, classe e container entram quando existir
mais de uma implementação da mesma pergunta: o capítulo 9 faz isso, e o capítulo 8 mostra a outra metade
da letra, que é decidir quem constrói o objeto e onde.

O que o princípio **não** exige: injeção por construtor, container de injeção ou uma interface para cada
classe. Exige que o ponto de decisão não conheça o detalhe. Um parâmetro faz isso com uma linha.
:::

## Aplicando o D, passo a passo

A caixa acima nomeia a letra. Esta seção mostra o método: como achar as dependências escondidas, como
decidir o que sai e como provar que a inversão aconteceu.

**1. Inventarie o que entra sem ser parâmetro.** Um comando responde, e ele serve para qualquer arquivo:

```bash
$ cd exemplos/cap06
$ grep -n 'global\|\$_POST\|\$_GET' app/index.php
26:    return trim((string) ($_POST[$campo] ?? ''));
68:    global $pdo;
120:$acao = (string) ($_GET['acao'] ?? 'lista');
121:$mensagem = $avisos[(string) ($_GET['msg'] ?? '')] ?? '';
127:    $pdo->prepare($sql)->execute([(int) ($_POST['id'] ?? 0)]);
135:        'id' => (int) ($_POST['id'] ?? 0),
169:    $consulta->execute([(int) ($_GET['id'] ?? 0)]);
```

Sete linhas, e não são todas iguais. Duas estão dentro de funções de regra (26 e 68). Cinco estão no corpo
do script (120 a 169), e essas ficam: o script é o lugar onde a requisição vira dado, o único ponto que
pode ler `$_GET` e `$_POST`. A inversão vale para o módulo que decide, não para a borda que traduz. O
capítulo 10 leva essa borda para dentro de uma classe, e a regra continua sem saber que existe HTTP.

**2. Classifique cada linha: política ou detalhe.** Política é o que decide; detalhe é como. A tabela faz
a classificação do arquivo:

| Linha | O que é | Sai agora? |
| --- | --- | --- |
| `$_POST[$campo]` em `texto()` | detalhe: de onde o dado veio | sim, a regra precisa do valor |
| `global $pdo` em `validar()` | detalhe: onde a unicidade mora | sim, a regra precisa do sim ou não |
| `$_GET['acao']` no corpo do script | política: qual ação responde | não; vira rota no capítulo 10 |
| `$pdo` nas consultas das ações | detalhe de armazenamento | sim, no capítulo 9 |

: As dependências escondidas do `index.php` no capítulo 6. {.inteira}

A classificação é o passo que a maioria pula. Quem inverte tudo de uma vez acaba passando `PDO` como
parâmetro de `validar()`, o que troca `global $pdo` por `$pdo` no mesmo lugar: o nome muda, a dependência
fica.

**3. O dado que entra vira parâmetro.** `texto()` era `texto(string $campo): string` e buscava `$_POST`
por dentro. Passa a ser:

```php
function texto(array $origem, string $campo): string
```

Quem chama escolhe a origem. O `index.php` passa `$_POST`; o teste passa `['nome' => '  Ana  ']`. A
função faz o mesmo `trim`, agora com a entrada visível na assinatura. Regra que nasce daí: uma função só
lê superglobal se o nome dela for a tradução da requisição. `texto()` não é; `Requisicao::deGlobais()` do
capítulo 10 é, e é a única.

**4. A pergunta que o detalhe responde também vira parâmetro.** A unicidade de CPF é a única parte da
regra que precisa do banco. Ela entra como função:

```php
/**
 * @param callable(string, int): bool $cpfEmUso
 */
function validar(array $dados, int $id, callable $cpfEmUso): array
```

Três consequências vêm juntas. A regra declara o que precisa, em vez de buscar. Quem tem a conexão
implementa a resposta, e implementa num lugar só. E o teste passa uma função que estoura se for chamada,
o que prova que CPF inválido nunca chega à consulta.

**5. Não mexa na saída.** A inversão é sobre o que entra. `validar()` continua devolvendo
`[$dados, $erros]`, não imprime, não chama `header()`, não lança erro HTTP. Quando o capítulo 10 precisar
responder `422`, quem traduz é o controlador. A prova de que a inversão está completa é essa: o mesmo
`validacao.php` serve HTML e JSON, e o `diff` entre o arquivo do capítulo 7 e o do capítulo 10 é vazio.

**6. Prove com o comando que antes falhava.** Antes, incluir o `index.php` num processo sem Apache
morria na linha 11, na construção do `PDO`. Depois, incluir o arquivo de regra não executa nada:

```bash
$ cd exemplos/cap07
$ docker compose run --rm --entrypoint php unidade \
    -r 'require "/app/validacao.php"; var_dump(cpfValido("123.456.789-09"));'
bool(true)
```

A verificação não é "a suíte está verde". Ela já estava verde antes, porque media HTTP. A verificação é
"este arquivo pode ser incluído num processo sem banco, sem servidor e sem entrada".

**7. Confira pelo texto, não pelo corpo.** Leia as quatro assinaturas e responda: o que esta função
precisa para rodar? Se a resposta cita banco, requisição ou tela, a inversão ficou pela metade. O comando
abaixo fecha a conferência:

```bash
$ cd exemplos/cap07 && grep -c 'global\|\$_POST\|\$_GET\|\$pdo' app/validacao.php
1
```

Um resultado, e ele é o comentário do topo do arquivo dizendo que nada disso existe. Fora comentário, a
contagem é zero.

O que a inversão **não** compra: `callable` não descreve a pergunta além do comentário, não diz o que
acontece quando a resposta falha, e não serve quando a mesma pergunta tem duas implementações. Nesse dia
o `callable` vira interface, que é o capítulo 9.

## O `index.php` depois do corte

O arquivo perde 90 linhas e ganha 12: o `require` e a closure que responde a pergunta do
CPF. São 117 linhas, contra 195 no capítulo 6.

::: legenda
**`diff -u exemplos/cap06/app/index.php exemplos/cap07/app/index.php`** (resumido)
:::

```diff
@@ -3,6 +3,7 @@
 declare(strict_types=1);

 require __DIR__ . '/visao.php';
+require __DIR__ . '/validacao.php';

 // ------------------------------------------------------------------ 1. banco
@@ -20,97 +21,18 @@
     nome_genitora TEXT NOT NULL
 )');

-// -------------------------------------------------------------- 2. validação
-function texto(string $campo): string
-{
-    return trim((string) ($_POST[$campo] ?? ''));
-}
-... (as quatro funções saem inteiras)
-// ------------------------------------------------------------------ 3. ações
+/**
+ * A regra pergunta se o CPF já existe; quem sabe responder é este arquivo.
+ * A conexão fica presa aqui, e validar() enxerga apenas uma função.
+ */
+$cpfEmUso = static function (string $cpf, int $id) use ($pdo): bool {
+    $consulta = $pdo->prepare('SELECT id FROM pessoas WHERE cpf = ? AND id <> ?');
+    $consulta->execute([$cpf, $id]);
+
+    return $consulta->fetch() !== false;
+};
+
+// ------------------------------------------------------------------ 2. ações
@@ -133,13 +55,13 @@
-        'nome' => texto('nome'),
+        'nome' => texto($_POST, 'nome'),
...
-    [$dados, $erros] = validar($valores, $valores['id']);
+    [$dados, $erros] = validar($valores, $valores['id'], $cpfEmUso);
```

Fora isso, nada. O bloco de banco, o bloco de ações e o bloco de apresentação estão iguais ao capítulo
6, com uma diferença de numeração: eram quatro blocos, agora são três, porque o segundo mudou de
arquivo. A closure mora no bloco 1, que é o bloco de quem tem conexão, e não no bloco 2, que é onde ela
é usada. Isso é de propósito: quem lê o bloco 1 encontra todo o contato com o banco numa página.

A suíte HTTP não muda uma linha. Rode e conte:

```bash
$ cd exemplos/cap07
$ PORTA=8090 docker compose up -d
$ docker compose run --rm testes
ok    lista vazia
...
ok    escapamento de HTML

11 testes, 0 falha(s)
```

Onze verdes com a validação em outro arquivo e com um argumento a mais na assinatura. É a prova do
capítulo 6 repetida em outra mudança: comportamento é contrato, estrutura é decisão.

## A segunda suíte

O `docker-compose.yml` ganha um serviço. Ele não depende do app, não monta o volume do banco e não
espera `healthcheck`, porque não conversa com ninguém.

::: legenda
**`docker-compose.yml`** (o serviço novo; o resto é o do capítulo 6)
:::

```yaml
  # Teste de unidade: mesma imagem, nenhum Apache, nenhum banco, nenhuma espera.
  # Monta o app em /app porque o unidade.php faz require dirname(__DIR__).'/app'.
  unidade:
    image: php:8.3-apache
    profiles: ["testes"]
    volumes:
      - ./app:/app:ro
      - ./tests:/testes:ro
    command: php /testes/unidade.php
```

A prova de que não depende do app é rodar com o app parado:

```bash
$ docker compose stop app
$ docker compose run --rm unidade
ok    cpf (13 casos)
ok    texto (5 casos)
ok    normalização de espaços (7 casos)
ok    validação aceita (2 casos)
ok    validação recusa (11 casos)
ok    cpf repetido (3 casos)

6 grupos, 41 casos, 0 falha(s) em 0,6 ms
```

Nenhum Apache de pé, nenhum banco criado, e o resultado sai em menos de um milissegundo. A imagem é a
mesma do app de propósito: o que roda é `php`, não `apache2-foreground`, e uma imagem só evita
download extra. Se você tem PHP na máquina, o comando é
`php tests/unidade.php`, sem Docker nenhum, porque o arquivo de teste só precisa do PHP.

O `require` do topo do teste explica o caminho:

```php
require __DIR__ . '/assertivas.php';
require dirname(__DIR__) . '/app/validacao.php';
```

Uma linha para a biblioteca de asserções do capítulo 5, outra para o código sob teste. `dirname(__DIR__)`
funciona nos dois lugares onde o arquivo roda: na sua máquina, `tests/` e `app/` são irmãos; no
container, `tests` está em `/testes` e `app` em `/app`. Nenhum caminho absoluto, nenhuma variável de
ambiente.

E o `assertivas.php` é o mesmo arquivo desde o capítulo 5. `afirmar()`, `afirmarIgual()`,
`afirmarContem()` e `afirmarNaoContem()`. As três primeiras servem às duas suítes, porque o que muda é
quem chama, não o que significa comparar dois valores. A quarta só faz sentido com HTML, e o teste de
unidade não a usa.

## Os casos, um por um

O arquivo `tests/unidade.php` tem 240 linhas, e a maior parte é tabela. O primeiro grupo é o CPF, que é
o motivo de o capítulo existir.

::: legenda
**`tests/unidade.php`** (o apoio e o grupo do CPF; os outros grupos seguem o mesmo formato)
:::

```php
<?php

declare(strict_types=1);

require __DIR__ . '/assertivas.php';
require dirname(__DIR__) . '/app/validacao.php';

// ------------------------------------------------------------------ apoio
/**
 * Um cadastro que passa em todas as regras. Cada caso troca um campo.
 *
 * @param array<string, mixed> $troca
 * @return array<string, mixed>
 */
function dadosValidos(array $troca = []): array
{
    return $troca + [
        'id' => 0,
        'nome' => 'Maria da Silva',
        'cpf' => '111.444.777-35',
        'rg' => 'MG-1234',
        'nome_genitora' => 'Ana Lima',
    ];
}

/** Responde "não existe ninguém com este CPF", que é o caso do cadastro novo. */
function semCpfRepetido(): callable
{
    return static fn (string $cpf, int $id): bool => false;
}

// ------------------------------------------------------------------ testes
function testeCpf(): int
{
    $casos = [
        ['111.444.777-35', true, 'aceita CPF válido com máscara'],
        ['11144477735', true, 'aceita CPF válido sem máscara'],
        ['111 444 777 35', true, 'aceita espaço como separador'],
        [' 111.444.777-35 ', true, 'aceita espaço nas pontas'],
        ['111.444.777-35x', true, 'ignora caractere colado: só contam os dígitos'],
        ['123.456.789-09', true, 'aceita primeiro dígito verificador igual a zero'],
        ['100.000.002-80', true, 'aceita segundo dígito verificador igual a zero'],
        ['111.444.777-36', false, 'recusa dígito verificador errado'],
        ['111.111.111-11', false, 'recusa onze dígitos iguais'],
        ['1114447773', false, 'recusa CPF com dez dígitos'],
        ['111444777350', false, 'recusa CPF com doze dígitos'],
        ['', false, 'recusa campo vazio'],
        ['abc', false, 'recusa texto sem dígito'],
    ];

    foreach ($casos as [$cpf, $esperado, $motivo]) {
        afirmarIgual($esperado, cpfValido($cpf), "$motivo: $cpf");
    }

    return count($casos);
}
```

Treze casos em poucas linhas úteis. Cada linha é um CPF, o resultado esperado e uma frase que aparece
na hora da falha. A frase não é enfeite: quando o caso quebra, o relatório diz "recusa onze dígitos
iguais: 111.111.111-11" e não "esperado true, recebido false" sem assunto.

A tabela tem CPFs válidos que a suíte HTTP nunca usou, e é aí que ela começa a pagar:

| CPF | O que ele cobre |
| --- | --- |
| `111.444.777-35` | o caso comum, o mesmo da suíte HTTP |
| `123.456.789-09` | CPF válido cujo primeiro dígito verificador é zero |
| `100.000.002-80` | CPF válido cujo segundo dígito verificador é zero |
| `111.444.777-35x` | comportamento frouxo: letra colada é ignorada |
| `111.111.111-11` | onze dígitos iguais, que não valem |

: Os CPFs da tabela e o que cada um cobre. {.inteira}

O dígito zero é o detalhe que interessa. O cálculo devolve `$resto` e transforma em dígito com
`$resto < 2 ? 0 : 11 - $resto`. Quando o resto é 0, o dígito é 0, e quando é 1, o dígito também é 0.
São dois casos em que a conta "onze menos o resto" daria 11 ou 10, que não são dígitos. Uma linha
inteira de regra existe para esses dois casos, e nenhum CPF da suíte HTTP cai neles. Guarde isso, é o
assunto da seção sobre as mutações.

O caso do `x` colado é diferente. Ele está na tabela para registrar o que o código faz hoje, e o que
ele faz é aceitar: `/\D+/` remove tudo que não é dígito, inclusive letra. Se isso é defeito, a decisão
não é do teste, é sua, e o teste garante que ela seja tomada uma vez só. Um dia alguém cola um CPF com
sujeira de planilha no campo; nesse dia você quer o comportamento escrito.

## A pergunta que só o teste sabe fazer

O grupo `cpf repetido` é o que a suíte HTTP não consegue imitar. Ele usa a função no lugar do banco e
observa o que a regra faz com ela.

::: legenda
**`tests/unidade.php`** (o grupo do CPF repetido)
:::

```{.php .longo}
function testeCpfRepetido(): int
{
    $consultas = [];

    $registrar = static function (string $cpf, int $id) use (&$consultas): bool {
        $consultas[] = [$cpf, $id];

        return true;
    };

    [, $erros] = validar(dadosValidos(['cpf' => '111.444.777-35']), 0, $registrar);

    afirmarIgual(
        'Já existe uma pessoa cadastrada com este CPF.',
        $erros['cpf'] ?? '',
        'recusa CPF que a consulta encontrou'
    );
    afirmarIgual([['11144477735', 0]], $consultas, 'a consulta recebe o CPF sem máscara');

    $consultas = [];
    validar(dadosValidos(['cpf' => '111.444.777-35']), 9, $registrar);

    afirmarIgual([['11144477735', 9]], $consultas, 'a consulta recebe o id em edição');

    $proibido = static function (string $cpf, int $id): bool {
        throw new LogicException('o banco não devia ser consultado');
    };

    [, $erros] = validar(dadosValidos(['cpf' => '111.444.777-36']), 0, $proibido);

    afirmarIgual(
        'O CPF informado é inválido.',
        $erros['cpf'] ?? '',
        'CPF com dígito errado nem chega ao banco'
    );

    return 3;
}
```

Três asserções que dependem de observar chamadas, e não de olhar resultados:

**A mensagem aparece.** A função que sempre diz "existe" faz `validar()` recusar um CPF que passa no
dígito verificador. Sem banco, sem `INSERT`, sem `SELECT`.

**Os argumentos certos chegam.** O array `$consultas` guarda o que foi passado: `[['11144477735', 0]]`
confere que a consulta aconteceu uma vez, com o CPF sem máscara e id 0. Com id 9, confere que a edição
passa o próprio id adiante.

**A consulta proibida não acontece.** A closure `$proibido` estoura se for chamada, e `validar()` devolve
a mensagem de CPF inválido sem estourar nada. Pelo HTTP não existe essa pergunta: o banco está lá, e a
evidência de uma consulta seria o tempo ou o log.

Isso é depuração sem `echo`: "quem chamou o quê" vira asserção em microssegundos, sem subir nada.

::: armadilha
**Dublê que sempre diz a mesma coisa.** Os dublês deste capítulo respondem sempre `false`, ou sempre
`true`, ou estouram. Eles não provam que a query do `WHERE id <> ?` funciona; provam que `validar()` reage
certo à resposta. Se você trocar o dublê por um mock que imita o SQL, o teste passa a testar o mock.
O SQL continua coberto por um teste só, o `edição` da suíte HTTP, e é bom saber disso antes de mexer
no `AND id <> ?`.
:::

## O que a suíte HTTP não veria

Aqui está a conta que fecha o capítulo. Alguém acha `$resto < 2 ? 0 : 11 - $resto` rebuscado e simplifica
para `11 - $resto`. A regra dos onze continua ali, os CPFs que dão certo continuam dando certo, e o
defeito fica invisível.

```bash
$ sed -i 's/$esperado = $resto < 2 ? 0 : 11 - $resto;/$esperado = 11 - $resto;/' \
      app/validacao.php
$ docker compose run --rm unidade
FALHA cpf
      aceita primeiro dígito verificador igual a zero: 123.456.789-09
          esperado true, recebido false
ok    texto (5 casos)
ok    normalização de espaços (7 casos)
FALHA validação aceita
      edição válida passa e sai normalizada: sem erro
          esperado array (
      ), recebido array (
        'cpf' => 'O CPF informado é inválido.',
      )
ok    validação recusa (11 casos)
ok    cpf repetido (3 casos)

6 grupos, 26 casos, 2 falha(s) em 0,7 ms
```

O resumo diz 26 casos, e não 41, porque cada grupo devolve a contagem no fim: grupo que para no meio
não devolve nada. É o mesmo comportamento de qualquer runner, e vale saber ler.

Agora a mesma mutação vista pela primeira rede:

```bash
$ docker compose run --rm testes
ok    lista vazia
...
ok    persistência
ok    escapamento de HTML

11 testes, 0 falha(s)
```

Onze verdes. O código está errado, a tela está errada, e a suíte que o livro inteiro usa como contrato
não tem como saber. Ela testa dois CPFs válidos, `111.444.777-35` e `529.982.247-25`, e os dois têm
dígito verificador diferente de zero. O defeito mora numa faixa de CPFs que ninguém cadastrou.

A segunda mutação é do outro lado, e fecha a conta pelo avesso. Troque `/\s+/u` por `/ +/u` em
`normalizarEspacos()`: o espaço repetido continua colapsando, tabulação e quebra de linha, não.

```bash
$ docker compose run --rm unidade
ok    cpf (13 casos)
ok    texto (5 casos)
FALHA normalização de espaços
      troca tabulação por espaço
          esperado 'Ana Beatriz', recebido 'Ana\tBeatriz'
...
6 grupos, 34 casos, 1 falha(s) em 0,7 ms

$ docker compose run --rm testes
...
11 testes, 0 falha(s)
```

O teste HTTP manda `'  Maria   da  Silva  '` e recebe `Maria da Silva`. Só espaço. A tabulação existe
no código, na regex, e não existia em nenhum teste até agora. Sem a segunda rede, a regex poderia
apodrecer devagar e a suíte continuaria verde.

Junte as duas mutações e a lição é sobre malha, não sobre tamanho. A rede HTTP é larga e grossa: pega
integração quebrada, redirecionamento errado, HTML sem escape. A rede de unidade é fina: pega um ramo
de `if` que ninguém visita. Nenhuma das duas substitui a outra, e o livro não vai jogar a primeira fora
quando a segunda crescer. O capítulo 5 existe porque o HTTP é a única interface que o usuário vê; este
existe porque é a única que o programador vê.

## O que continua sem rede

Cinco buracos, nomeados, porque nomear é o que impede a surpresa.

**O SQL dentro da closure.** `WHERE cpf = ? AND id <> ?` roda em um lugar e é testado por um caminho,
o teste `edição` do capítulo 5. Se o `id <> ?` virar `id > ?`, os testes de unidade continuam verdes,
porque o dublê não executa SQL. Só a integração pega.

**As views.** `visao()` e os três templates continuam cobertos apenas pelo HTML que sai do Apache. Um
template que esquece uma célula é invisível para a suíte de unidade, e é justo: template não é regra.

**O espaço duro.** `\s` em PCRE casa com espaço, tabulação e quebra de linha, e não casa com o espaço
inseparável (`U+00A0`) que vem colado de página web e de PDF. `normalizarEspacos("Maria\u{00A0}da")`, com o
espaço duro entre as palavras, devolve a string com o espaço duro no meio. Não há caso para isso na
tabela, porque o livro ainda não decidiu se deve haver: a correção é `[\s\p{Z}]+`, e mudar a regex sem
um caso real é otimizar o imaginário. Quando aparecer, o teste vem antes do conserto.

**A validação de RG e de nome.** Está testada por valor de retorno, e continua com um detalhe que só
aparece na tela: `mb_strlen` conta caracteres, o banco conta bytes, e um nome de vinte caracteres com
acento tem mais de vinte bytes. Não é defeito hoje, porque o limite do RG não é o do banco. É o tipo de
coisa que a segunda rede permite descobrir na hora em que incomodar, e não na produção.

**O `index.php`.** Cento e dezessete linhas, conexão na linha 11, um `if` por ação. Nada disso
mudou. O capítulo 8 mexe na conexão, o 9 tira o SQL das ações, o 10 tira o roteamento. Este capítulo
mudou uma coisa só: a validação agora pode ser chamada.

## O que fica deste capítulo

- Teste de unidade não é um tipo de ferramenta, é uma condição: sem banco, sem rede, sem servidor. O
  que sobra é função pura, e função pura se chama.
- Custo decide quantidade; alcance decide o que vale a pena. Vinte milissegundos por requisição
  desencorajam dez casos de borda de CPF; trinta e dois microssegundos não desencorajam nada.
- Entrada por parâmetro e dependência por `callable` são duas linhas de assinatura e uma mudança de
  natureza: a regra deixa de ser pedaço de programa e vira função.
- `callable` é a menor forma de inversão de dependência. Interface entra quando houver duas
  implementações, não antes.
- A suíte HTTP continua sendo o contrato, e continua verde com a validação em outro arquivo. Ela não
  vê o defeito do dígito zero, e é por isso que existe uma segunda rede.
- Tabela de casos com o motivo escrito na terceira coluna: o relatório de falha passa a ser uma frase.

O capítulo 8 vai atrás do nó que sobrou. O `index.php` abre conexão na primeira linha útil, cria a
tabela, e essa conexão precisa existir para a closure do CPF funcionar. Antes de mover o SQL para um
repositório, o livro precisa saber onde a conexão nasce, quem a recebe e como ela sai do escopo global
sem virar `global` de novo.

::: maos
**Primeira tarefa.** Feche o app (`docker compose stop app`) e rode as duas suítes. A de unidade passa,
a HTTP falha na primeira requisição com `sem resposta de http://app`. O relatório é feio e é honesto:
teste de ponta a ponta depende da ponta.

**Segunda tarefa.** Apague a linha `require __DIR__ . '/validacao.php';` do `index.php` e rode as duas.
A de unidade continua com 41 verdes, porque ela requer o arquivo por conta própria; a HTTP morre com
`Call to undefined function texto()`. Devolva a linha. Duas suítes, duas dependências, e agora você
sabe qual delas quebra primeiro quando alguém mexe no `require`.

**Terceira tarefa.** Decida o caso do `x` colado. Se aceitar letra é defeito, escreva o caso
`['111.444.777-35x', false, 'recusa caractere que não é separador']`, veja a falha e conserte
`cpfValido()` exigindo que, fora os separadores `.-`, só existam dígitos. As duas suítes devem ficar
verdes no fim, com 42 casos.
:::

