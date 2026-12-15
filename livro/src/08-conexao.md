# 8. Onde a conexão nasce

O capítulo 7 terminou com um nó nomeado. O `index.php` abre conexão na primeira linha útil, cria a
tabela e entrega a conexão para a closure do CPF. Enquanto a conexão for uma variável local do script,
tudo funciona. O problema aparece quando outra coisa precisa dela: o teste, o repositório do capítulo
9, um segundo arquivo qualquer.

Este capítulo dá um dono à conexão. No fim, `new PDO` aparece em um arquivo só, o `index.php` pede
uma conexão em duas linhas, e o esquema do banco ganha teste sem Apache, sem volume e sem apagar
arquivo entre os casos.

O ganho não é de tamanho. O `index.php` perde onze linhas e o projeto ganha um arquivo de trinta e
uma. O ganho é uma regra: **incluir um arquivo de funções não executa nada**. O capítulo 7 usou essa
regra para testar a validação. Este capítulo a transforma em desenho.

## O bloco que faz quatro coisas

Estas são as linhas que o `index.php` do capítulo 7 tem logo depois dos `require`:

```php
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
```

Quinze linhas, quatro decisões. O caminho do arquivo, que vem do ambiente ou cai ao lado do código.
A construção da conexão. As duas opções que definem como ela se comporta. E o esquema da tabela, que
roda em toda visita.

O capítulo 4 já tinha apontado o sintoma do verbo: uma leitura de página executando DDL. Agora o
problema tem um segundo lado. Quem inclui o `index.php` não pede só as funções; pede a conexão, o
arquivo SQLite e a tabela. Foi por isso que o teste do capítulo 7 morreu na linha 11, e é por isso que
a validação precisou sair para outro arquivo.

Há ainda uma terceira consequência, mais silenciosa. Para conferir se a pessoa foi para o banco, o
teste de persistência abre a própria conexão:

```php
$banco = new PDO('sqlite:' . BANCO, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
```

Essa cópia é legítima: o teste olha de fora, como um fiscal. O que não é legítimo é o **app** ter duas
formas de abrir o mesmo banco. No dia em que a produção ganhar um `PRAGMA busy_timeout`, um caminho
diferente ou uma opção nova, a cópia do teste continua com o comportamento antigo, e a diferença não
aparece em nenhum relatório. Duas receitas para o mesmo bolo divergem sem avisar.

## Quem cria, quem recebe, quanto tempo dura

Toda dependência tem três perguntas, e a resposta de cada uma decide o desenho. A conexão é a
primeira dependência de verdade do cadastro, então vale responder as três com cuidado.

**Quem cria.** Um lugar só. Neste app, o `index.php`, porque é o único arquivo que o Apache executa.
Quando existir um segundo ponto de entrada, um comando de linha de comando, por exemplo, ele também
vai chamar `abrirBanco()`, e não vai copiar as opções. Um lugar que constrói, vários que pedem.

**Quem recebe.** Quem precisa, por parâmetro. O capítulo 7 deu o primeiro passo quando trocou
`global $pdo` por `callable`: a regra deixou de buscar a conexão e passou a receber a pergunta pronta.
Agora a própria conexão vira parâmetro de `criarEsquema()`, e continua entrando na closure por `use`.

**Quanto tempo dura.** No PHP, uma requisição. O processo do Apache abre o SQLite, atende, e o PDO
morre no fim. Não há pool de conexões na aplicação, não há `close()` para esquecer e não há transação
que atravesse duas requisições. Isso não é uma escolha deste livro; é o modelo de execução do PHP.
Em Java ou Node, com processo longo, a mesma pergunta teria outra resposta: a conexão seria
compartilhada, e aí entram pool, reconexão e transação. Saber qual modelo você está usando evita
importar preocupação que não existe.

| Forma | Como fica no código | O que custa |
| --- | --- | --- |
| global | `global $pdo` | o nome não está na assinatura; o teste precisa montar o mundo inteiro |
| singleton | `Banco::pdo()` | a dependência some da chamada; trocar por memória exige mexer na classe |
| container | `$container->get(PDO::class)` | resolve grafo grande; para um objeto, é um framework para carregar um PDO |
| parâmetro | `function f(PDO $pdo)` | uma linha em cada assinatura; o teste enxerga o que entra |

: Quatro formas de uma função obter a conexão. {.inteira}

O livro escolhe parâmetro, e a escolha já estava feita no capítulo 7. Container faz sentido quando há
dezenas de objetos com dependências cruzadas e ciclos de vida diferentes. Aqui há um PDO e uma closure.
Criar um container seria resolver o problema que ele mesmo cria.

::: conceito
**Raiz de composição.** É o único lugar do programa onde os objetos concretos são construídos e
ligados. O resto do código recebe o que precisa pronto e não sabe como foi feito. Martin Fowler
descreve o padrão geral como inversão de controle: em vez de o código buscar o que precisa, ele
recebe. Injeção de dependência é a forma mais simples disso, passar o objeto por parâmetro. O
container é uma ferramenta para montar grafos grandes, não uma condição para haver injeção.
:::

A conexão é também o primeiro caso em que vale resistir à vontade de abstrair. `PDO` já é uma
interface de acesso a banco, com vários drivers atrás. Criar um `ConexaoInterface` em volta dele, com
um método `executar()`, é a versão cerimonial do mesmo `global`: muda o nome da dependência e não
resolve nada. Quando o capítulo 9 precisar de duas implementações da mesma pergunta, o banco e a
memória, a interface aparece no lugar certo, que é a pergunta, não a conexão.

::: principio
**D · a outra metade.** O capítulo 7 usou metade da letra: a regra deixou de buscar o detalhe. A outra
metade é decidir quem conhece o detalhe. Se ninguém conhece, o programa não roda. Se todo mundo conhece,
a inversão não aconteceu. O desenho que fecha as duas pontas tem um lugar que constrói e vários que
recebem, e esse lugar se chama raiz de composição.

O que o princípio **não** exige: container, arquivo de configuração ou fábrica para cada classe. Aqui
são duas funções e um arquivo de trinta e uma linhas.
:::

## Aplicando o D, a outra metade

Esta seção mostra o método do lado de quem constrói, com o comando que encontra cada construção e a
prova de que ela saiu do caminho de quem só quer usar.

**1. Conte os construtores.** Um comando, e o número que ele devolve é o diagnóstico:

```bash
$ cd exemplos/cap08 && grep -rn 'new PDO' app/
app/banco.php:15:    return new PDO('sqlite:' . $caminho, null, null, [
```

Uma linha. Duas receitas para o mesmo banco já apareceram no capítulo, e uma delas estava no teste. A
regra é: `new` de detalhe em `app/` aparece uma vez por detalhe. Se aparece duas, alguém vai mudar uma
e esquecer a outra.

**2. Separe construir de usar.** `abrirBanco()` devolve a conexão; `criarEsquema(PDO $pdo)` recebe. A
diferença parece cosmética e não é: a primeira função conhece o detalhe e as opções, a segunda conhece
só `PDO`. Quem chama `criarEsquema()` não precisa saber que o banco é SQLite.

**3. Tire o efeito colateral da inclusão.** Antes, `require 'index.php'` abria banco e rodava DDL. Agora,
incluir `banco.php` define duas funções e não executa nada:

```bash
$ docker compose run --rm --entrypoint php unidade \
    -r 'require "/app/banco.php"; echo "nada foi aberto\n";'
nada foi aberto
```

O mesmo comando apontado para o `index.php` falha, e o endereço do erro é a prova da mudança de dono:

```bash
$ docker compose run --rm --entrypoint php unidade -r 'require "/app/index.php";'
Fatal error: Uncaught PDOException: SQLSTATE[HY000] [14] unable to open database file
  in /app/banco.php:15
```

Antes era `index.php:11`. Agora é `banco.php:15`, dentro de `abrirBanco()`, chamada pelo script. O erro
mudou de arquivo porque a responsabilidade mudou de arquivo.

**4. Faça as contas de quem pede.** O construtor é um; os pedintes são vários, e todos passam pelo mesmo
caminho:

| Quem | Como pede | O que recebe |
| --- | --- | --- |
| `app/index.php` | `abrirBanco()` | o arquivo apontado por `DB_PATH` |
| `tests/unidade.php` | `abrirBanco(':memory:')` | um banco que morre com o processo |
| um comando de linha futuro | `abrirBanco()` | o mesmo arquivo, com as mesmas opções |

: Quem constrói e quem recebe a conexão. {.inteira}

**5. Deixe o teste entrar pelo mesmo caminho.** O teste do esquema chama `abrirBanco(':memory:')` e
`criarEsquema($pdo)`, as funções de produção, com um argumento diferente. Se ele montasse o próprio
`PDO` com as próprias opções, o capítulo teria criado a segunda receita que critica. A regra que fica:
o teste pode trocar o **endereço** do detalhe, nunca a forma de construí-lo.

**6. Verifique pelo que continua em aberto.** `criarEsquema()` ainda roda em toda requisição, na linha
11 do `index.php`. O capítulo não resolveu isso, e o capítulo 9 registra a dívida com nome: criar
esquema é migração, e migração tem outro teste. O que este capítulo comprou foi o endereço da decisão:
quem quiser mover o DDL para uma migração mexe em um arquivo, e o teste já existe.

## O corte

O arquivo novo tem duas funções e nenhuma linha executada na inclusão.

::: legenda
**`app/banco.php`** (31 linhas)
:::

```php
<?php

declare(strict_types=1);

/**
 * Onde a conexão nasce. Incluir este arquivo não abre nada: as duas funções
 * só agem quando chamadas, e é isso que permite testá-las sem subir o site.
 */

/** Abre o banco no caminho informado, ou no de DB_PATH, ou ao lado do código. */
function abrirBanco(?string $caminho = null): PDO
{
    $caminho ??= getenv('DB_PATH') ?: __DIR__ . '/pessoas.sqlite';

    return new PDO('sqlite:' . $caminho, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}

/** Cria a tabela na primeira execução. Idempotente: pode rodar em toda visita. */
function criarEsquema(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE IF NOT EXISTS pessoas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nome TEXT NOT NULL,
    cpf TEXT NOT NULL UNIQUE,
    rg TEXT NOT NULL,
    nome_genitora TEXT NOT NULL
)');
}
```

Três detalhes do arquivo merecem nome.

**O parâmetro opcional é a costura do teste.** `?string $caminho = null` existe para que o teste
possa pedir `abrirBanco(':memory:')` sem mexer em variável de ambiente. Em produção ninguém passa
nada, e a função cai na cadeia `??=` / `?:`: primeiro o argumento, depois `DB_PATH`, por último o
arquivo ao lado do código. `getenv()` devolve `false` quando a variável não existe, e `?:` trata
`false` como vazio, então a cadeia funciona sem `if`.

**As opções viajam com a criação.** `ERRMODE_EXCEPTION` e `FETCH_ASSOC` são decisões de quem abre, e
por isso moram na função que abre. Quem recebe o PDO não precisa saber que elas existem, nem repetir
a configuração. Configuração espalhada é configuração que diverge.

**Abrir e criar o esquema são funções separadas.** Uma responde "onde fica o banco"; a outra,
"como é a tabela". O teste do esquema pode chamar as duas na ordem que quiser, e o dia em que o
esquema sair da requisição para virar migração, só uma chamada muda. Juntar as duas economizaria
uma linha e esconderia a diferença entre abrir e preparar.

O `index.php` encolhe na medida:

::: legenda
**`diff -u exemplos/cap07/app/index.php exemplos/cap08/app/index.php`** (resumido)
:::

```diff
@@ -4,22 +4,11 @@

 require __DIR__ . '/visao.php';
 require __DIR__ . '/validacao.php';
+require __DIR__ . '/banco.php';

 // ------------------------------------------------------------------ 1. banco
-$caminho = getenv('DB_PATH') ?: __DIR__ . '/pessoas.sqlite';
-
-$pdo = new PDO('sqlite:' . $caminho, null, null, [
-    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
-    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
-]);
-
-$pdo->exec('CREATE TABLE IF NOT EXISTS pessoas (
-    id INTEGER PRIMARY KEY AUTOINCREMENT,
-    nome TEXT NOT NULL,
-    cpf TEXT NOT NULL UNIQUE,
-    rg TEXT NOT NULL,
-    nome_genitora TEXT NOT NULL
-)');
+$pdo = abrirBanco();
+criarEsquema($pdo);

 /**
  * A regra pergunta se o CPF já existe; quem sabe responder é este arquivo.
```

Fora esse bloco, nada muda. A closure continua com `use ($pdo)`, as ações continuam com o mesmo SQL,
a apresentação continua com as mesmas três views. O `index.php` fica com 106 linhas, e o bloco 1 vira
leitura de índice: abre o banco, garante a tabela, pronto.

O ganho aparece com um `grep`:

```bash
$ grep -rn 'new PDO' app/
app/banco.php:15:    return new PDO('sqlite:' . $caminho, null, null, [
```

Uma linha, um arquivo. Se amanhã alguém trocar SQLite por PostgreSQL, o endereço é esse. O resto do
app recebe um `PDO` e não tem opinião sobre o driver.

A regra da inclusão também se confere na linha de comando:

```bash
$ docker compose run --rm --entrypoint php unidade \
    -r 'require "/app/banco.php"; echo "nada aconteceu\n";'
nada aconteceu
```

Incluir `banco.php` não abre conexão, não lê ambiente, não cria tabela. Incluir `index.php`, porém,
continua executando o app todo, e agora falha apontando para o dono:

```bash
$ docker compose run --rm --entrypoint php unidade -r 'require "/app/index.php";'
Fatal error: Uncaught PDOException: SQLSTATE[HY000] [14] unable to open database file
  in /app/banco.php:15
```

O erro mudou de arquivo e de linha, e isso é o mapa novo. O `index.php` é um script, e script executa
quando incluído. O `banco.php` é biblioteca, e biblioteca define. A distinção não é de estilo; é o que
permite chamar `abrirBanco()` de um teste sem subir o Apache.

## A conexão que cabe na memória

O teste do esquema não precisa de volume, de arquivo e de limpeza. O SQLite aceita um banco que vive
na memória do processo e morre com ele, e `abrirBanco()` já aceita um caminho. A costura estava pronta
antes do teste existir.

`tests/unidade.php` ganha um `require` e dois grupos. O `require` é a primeira prova da regra: se
incluir `banco.php` abrisse conexão, o teste nem chegaria ao grupo do CPF. Como não abre, os 41 casos
do capítulo 7 continuam rodando como antes, e mais dez entram no fim.

::: legenda
**`tests/unidade.php`** (o grupo do banco, 74 linhas)
:::

```{.php .longo}
function testeBanco(): int
{
    $pdo = abrirBanco(':memory:');

    afirmar('abrirBanco devolve uma conexão', $pdo instanceof PDO);
    afirmarIgual(
        PDO::ERRMODE_EXCEPTION,
        $pdo->getAttribute(PDO::ATTR_ERRMODE),
        'erro de SQL vira exceção'
    );
    afirmarIgual(
        PDO::FETCH_ASSOC,
        $pdo->getAttribute(PDO::ATTR_DEFAULT_FETCH_MODE),
        'a linha vem como array associativo'
    );

    criarEsquema($pdo);
    criarEsquema($pdo);

    $tabelas = (int) $pdo->query(
        "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'pessoas'"
    )->fetchColumn();

    afirmarIgual(1, $tabelas, 'criarEsquema cria a tabela uma vez só');

    $colunas = $pdo->query('PRAGMA table_info(pessoas)')->fetchAll();

    afirmarIgual(
        ['id', 'nome', 'cpf', 'rg', 'nome_genitora'],
        array_column($colunas, 'name'),
        'as cinco colunas, na ordem'
    );

    $pdo->exec(
        "INSERT INTO pessoas (nome, cpf, rg, nome_genitora)
         VALUES ('Maria da Silva', '11144477735', 'MG-1234', 'Ana Lima')"
    );

    afirmarIgual(
        ['nome' => 'Maria da Silva', 'cpf' => '11144477735'],
        $pdo->query('SELECT nome, cpf FROM pessoas')->fetch(),
        'a linha volta com o nome da coluna, sem índice numérico'
    );

    try {
        $pdo->exec(
            "INSERT INTO pessoas (nome, cpf, rg, nome_genitora)
             VALUES ('Outra Pessoa', '11144477735', 'MG-9999', 'Ana Lima')"
        );
        afirmar('o UNIQUE recusa CPF repetido', false);
    } catch (PDOException $erro) {
        afirmar(
            'o UNIQUE recusa CPF repetido',
            str_contains($erro->getMessage(), 'UNIQUE'),
            $erro->getMessage()
        );
    }

    try {
        $pdo->exec(
            "INSERT INTO pessoas (nome, cpf, rg, nome_genitora)
             VALUES ('Sem RG', '52998224725', NULL, 'Ana Lima')"
        );
        afirmar('o NOT NULL recusa RG vazio', false);
    } catch (PDOException $erro) {
        afirmar(
            'o NOT NULL recusa RG vazio',
            str_contains($erro->getMessage(), 'NOT NULL'),
            $erro->getMessage()
        );
    }

    return 8;
}
```

O grupo tem três camadas. A primeira confere o que `abrirBanco()` promete: devolve um `PDO`, com as
duas opções ligadas. `getAttribute` devolve inteiros, e a asserção compara com as constantes
`PDO::ERRMODE_EXCEPTION` e `PDO::FETCH_ASSOC`, não com `2` e `4`. Constante é contrato; número é
detalhe de implementação do driver.

A segunda camada chama `criarEsquema()` duas vezes. Idempotência não é enfeite: a função roda em toda
visita, então rodar de novo precisa ser seguro. `sqlite_master` é o catálogo do SQLite, onde ficam as
tabelas e os índices; `PRAGMA table_info` lista as colunas com nome, tipo e nulidade. A asserção da
ordem pega coluna nova, coluna que sumiu e coluna renomeada, antes de qualquer template reclamar.

A terceira camada insere uma linha e tenta violar duas regras. A linha volta só com nomes, o que
confirma o `FETCH_ASSOC` na prática, e não apenas na opção. O `UNIQUE` recusa o CPF repetido. O
`NOT NULL` recusa RG nulo. Como o runner do capítulo 7 não tem `expectException`, o caso usa
`try`/`catch` com um detalhe: se o `INSERT` passar, chama `afirmar(..., false)` e falha com a
descrição do caso; se estourar, confere se a mensagem cita a restrição. O `catch` não engole a
exceção, ele a transforma em resultado de teste.

O segundo grupo cobre o caminho que o compose usa de verdade:

::: legenda
**`tests/unidade.php`** (o grupo do caminho, 36 linhas)
:::

```php
function testeCaminhoDoBanco(): int
{
    $arquivo = sys_get_temp_dir() . '/cadastro-' . getmypid() . '.sqlite';
    $anterior = getenv('DB_PATH');

    putenv('DB_PATH=' . $arquivo);

    $pdo = abrirBanco();
    criarEsquema($pdo);
    unset($pdo);

    afirmar('sem argumento, abrirBanco usa o caminho de DB_PATH', file_exists($arquivo));

    $reaberto = new PDO('sqlite:' . $arquivo, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);

    afirmarIgual(
        1,
        (int) $reaberto->query(
            "SELECT COUNT(*) FROM sqlite_master WHERE name = 'pessoas'"
        )->fetchColumn(),
        'a tabela fica no arquivo, não só na conexão'
    );

    unset($reaberto);
    unlink($arquivo);

    if ($anterior === false) {
        putenv('DB_PATH');
    } else {
        putenv('DB_PATH=' . $anterior);
    }

    return 2;
}
```

O caminho de `DB_PATH` é o que faz o volume do compose funcionar, e até agora ninguém o tinha testado.
O caso grava em `sys_get_temp_dir()`, cria o esquema, fecha a conexão e reabre com um `PDO` direto,
que é o fiscal de sempre. Depois apaga o arquivo e devolve a variável de ambiente ao valor anterior.
Teste que mexe em estado global tem a obrigação de desfazer, senão o próximo caso herda um caminho
que não existe mais.

O `new PDO` do fiscal não contradiz a regra do capítulo. A regra vale para o app. O teste precisa de
uma segunda conexão justamente para não confiar na primeira.

A tabela lista os dez casos e o que cada um fixa:

| Caso | O que ele fixa |
| --- | --- |
| abrirBanco devolve uma conexão | o retorno é um PDO, não um caminho nem um array |
| erro de SQL vira exceção | a opção que troca falha silenciosa por interrupção |
| a linha vem como array associativo | o formato da linha não depende do `SELECT` |
| criarEsquema cria a tabela uma vez só | a função pode rodar em toda visita |
| as cinco colunas, na ordem | mudança de esquema aparece no relatório |
| linha sem índice numérico | `FETCH_ASSOC` de verdade, não só a opção configurada |
| o UNIQUE recusa CPF repetido | a garantia do banco, e não a cortesia do app |
| o NOT NULL recusa RG vazio | obrigatoriedade também no banco |
| sem argumento, usa DB_PATH | o volume do compose aponta para o arquivo certo |
| a tabela fica no arquivo | o esquema persiste, não é só da conexão |

: Os dez casos novos e o que cada um protege. {.inteira}

```bash
$ docker compose run --rm unidade
ok    cpf (13 casos)
ok    texto (5 casos)
ok    normalização de espaços (7 casos)
ok    validação aceita (2 casos)
ok    validação recusa (11 casos)
ok    cpf repetido (3 casos)
ok    banco (8 casos)
ok    caminho do banco (2 casos)

8 grupos, 51 casos, 0 falha(s) em 26,1 ms
```

Vinte e seis milissegundos, em uma das execuções; a variação medida vai de 16 a 46 ms. O capítulo 7
media 1,3 ms para 41 casos de função pura, e a diferença tem um dono: SQLite. Abrir a conexão e criar
o esquema custa 0,41 ms; mil chamadas de `criarEsquema()` na mesma conexão custam 8 µs cada. O resto é
inicialização da biblioteca e arquivo temporário.

| Suíte | Casos | Tempo | O que precisa estar no ar |
| --- | --- | --- | --- |
| funções puras (capítulo 7) | 41 | 1,3 ms | nada |
| funções e SQLite em memória (este) | 51 | 16 a 46 ms | a biblioteca do SQLite |
| HTTP (capítulo 5) | 11 testes, 32 requisições | 650 ms | Apache, volume e app |

: As três suítes do cadastro, medidas na mesma máquina. {.inteira}

A suíte do meio é vinte vezes mais barata que o HTTP e umas vinte vezes mais cara que a de funções
puras. Esse é o preço de testar o que um dublê não prova. Também é o motivo de a suíte não migrar
inteira para cá: caso que não precisa de banco continua sendo caso de função pura, porque cada
dependência nova encarece o caso e aumenta o que pode dar errado antes da asserção.

::: conceito
**Banco em memória.** `sqlite::memory:` cria um banco que existe só enquanto a conexão existir. Cada
conexão tem o seu, e ele desaparece quando o processo termina. É o mesmo SQLite, com o mesmo esquema e
as mesmas restrições; muda o lugar onde os bytes ficam. Não há arquivo para limpar, volume para montar
nem ordem entre os casos. Em compensação, duas conexões não veem o mesmo banco, então ele não serve
para testar concorrência.
:::

## O que o banco garante, e o HTTP não vê

A restrição `UNIQUE` é a última linha de defesa do cadastro, e é invisível para a suíte HTTP. A prova
é a mesma do capítulo 7: estrague o código de propósito e veja qual rede pega.

Tire o `UNIQUE` do esquema:

```bash
$ sed -i 's/cpf TEXT NOT NULL UNIQUE/cpf TEXT NOT NULL/' app/banco.php
$ docker compose run --rm unidade
ok    cpf (13 casos)
...
FALHA banco
      o UNIQUE recusa CPF repetido
ok    caminho do banco (2 casos)

8 grupos, 43 casos, 1 falha(s) em 35,8 ms
```

O resumo diz 43 casos, e não 51, porque o grupo que para no meio não devolve a contagem, como no
capítulo 7. Agora a primeira rede:

```bash
$ docker compose run --rm testes
ok    lista vazia
...
ok    escapamento de HTML

11 testes, 0 falha(s)
```

Onze verdes. O banco aceita CPF repetido, e o app continua recusando, porque `cpfEmUso()` responde
antes do `INSERT`. Em requisições em sequência, a cortesia do app basta. A restrição existe para o
caso em que as duas requisições chegam juntas: as duas perguntam, as duas recebem "não existe", e só
o banco pode dizer quem grava. Sem o `UNIQUE`, as duas gravam. Com ele, a segunda leva uma exceção,
que hoje vira página de erro. Esse é um dos defeitos que o capítulo 4 deixou em aberto, e a escolha
de não tratá-lo continua valendo. O que não pode é a garantia sumir sem ninguém notar.

A segunda mutação é mais sutil. Apague a linha do `FETCH_ASSOC` e deixe o PDO no modo padrão:

```bash
$ sed -i '/PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,/d' app/banco.php
$ docker compose run --rm unidade
ok    cpf (13 casos)
...
FALHA banco
      a linha vem como array associativo
          esperado 2, recebido 4
ok    caminho do banco (2 casos)

8 grupos, 43 casos, 1 falha(s) em 18,1 ms
```

O padrão é `FETCH_BOTH`, que devolve cada campo duas vezes, com nome e com índice numérico. A suíte
HTTP não vê:

```bash
$ docker compose run --rm testes
...
11 testes, 0 falha(s)
```

Os templates leem `$pessoa['nome']`, e o nome continua lá. O que muda é o formato da linha. Hoje a
diferença é invisível; no capítulo 10, quando o mesmo array virar JSON, cada campo apareceria duas
vezes, uma com nome e outra com número. O atributo não é ajuste de desempenho, é contrato sobre a
forma do dado.

Devolva o arquivo ao estado anterior. As duas suítes confirmam:

```bash
$ docker compose run --rm unidade | tail -2
8 grupos, 51 casos, 0 falha(s) em 23,6 ms

$ docker compose run --rm testes | tail -2
11 testes, 0 falha(s)
```

::: armadilha
**Teste de esquema não é teste de migração.** `criarEsquema()` usa `CREATE TABLE IF NOT EXISTS`, então
ele nunca altera uma tabela que já existe. Se você acrescentar uma coluna no código, o banco antigo
continua com o esquema velho, e o teste em memória passa porque começa do zero. O dia em que houver
dados para preservar, a mudança precisa ser um `ALTER TABLE` com data marcada, não uma linha editada
no `CREATE`.
:::

## O que continua sem rede

Cinco buracos, nomeados. Nenhum é surpresa, e todos têm endereço.

**O DDL em toda visita.** A chamada `criarEsquema($pdo)` continua no caminho de toda requisição. Custa
8 µs, então o problema não é o custo; é o verbo, como o capítulo 4 disse. O corte já tem nome e lugar.
No dia em que existir uma segunda tabela, ou o primeiro dado que valha preservar, o `CREATE TABLE`
vira um passo de migração e sai da requisição.

**O SQL das ações e da closure.** `WHERE cpf = ? AND id <> ?` continua no `index.php`, junto com
`INSERT`, `UPDATE`, `DELETE` e o `SELECT *` da lista. O teste de esquema não vê nada disso; quem vê é a
integração. O capítulo 9 tira o SQL das ações e transforma a closure em método.

**O caminho padrão do banco.** `__DIR__ . '/pessoas.sqlite'` não tem teste. No container, a pasta do
app é somente leitura, então o arquivo nem poderia ser criado ali. O teste cobre `DB_PATH` e
`:memory:`, que são os caminhos usados; o terceiro é o que roda quando alguém executa `php -S` fora do
Docker, e continua sem rede.

**A dependência entre a suíte HTTP e o esquema.** `preparar()` apaga o arquivo do banco e conta com
`criarEsquema()` para recriar a tabela na primeira requisição. Cada caso começa do zero e já nasce com
o esquema novo, o que explica a suíte continuar verde quando uma coluna extra aparece. Se o DDL sair
da requisição, `preparar()` precisa mudar para `DELETE FROM pessoas`, e essa linha do teste vai
lembrar quem tentar.

**As views.** Continuam cobertas apenas pelo HTML que sai do Apache, como no capítulo 7. Template não
é regra, e o teste de banco não muda isso.

## O que fica deste capítulo

- Toda dependência tem três perguntas: quem cria, quem recebe, quanto tempo dura. Responder as três
  antes de escrever evita `global` por hábito.
- Raiz de composição: um lugar constrói, o resto pede. No cadastro, esse lugar é o `index.php`.
- Biblioteca define; script executa. `banco.php` pode ser incluído por um teste; `index.php`, não.
- Configuração viaja com a criação. Quem abre a conexão decide as opções, e ninguém mais precisa
  repeti-las.
- A restrição do banco é a última linha de defesa, e só um teste que fala com o banco a enxerga. O
  HTTP testa a cortesia do app; o `UNIQUE` testa a garantia.
- Testar o banco custa caro e vale a pena: 30 ms contra 1,3 ms, e ainda vinte vezes menos que o HTTP.
  O preço se paga quando o defeito mora no esquema, e não no fluxo.

O capítulo 9 vai atrás do SQL. As ações ainda montam `INSERT`, `UPDATE`, `DELETE` e consultas em
string, e a closure do CPF é a única pergunta de banco que já tem casa própria. O repositório vai
receber a conexão que este capítulo criou, por construtor, e o `index.php` vai continuar sendo o único
lugar que chama `abrirBanco()`. Nada de conexão nova.

::: maos
**Primeira tarefa.** Apague a linha `criarEsquema($pdo);` do `index.php`, rode
`docker compose down -v` e `PORTA=8091 docker compose up -d`. Abra a página: o status é 200, e o
corpo é a página de erro do PHP dizendo `no such table: pessoas in /var/www/html/index.php:91`. A
suíte HTTP falha; a de unidade continua com 51 verdes, porque ela mesma chama `criarEsquema()`.
Devolva a linha e recrie o app.

**Segunda tarefa.** Troque o `DB_PATH` do compose para `/var/lib`, um diretório que existe, e recrie
o app com `PORTA=8091 docker compose up -d --force-recreate`. A página vira
`unable to open database file in /var/www/html/banco.php:15`, ainda com status 200, e a suíte HTTP
falha na primeira asserção com `não achei: Nenhuma pessoa cadastrada`. O erro aponta para o arquivo
certo, e é isso que o capítulo comprou. Devolva o caminho e recrie.

**Terceira tarefa.** Acrescente `data_nascimento TEXT` ao `CREATE TABLE` e rode as duas suítes. A de
unidade falha em `as cinco colunas, na ordem`, com a lista nova no relatório; a HTTP fica verde, porque
a coluna extra não muda nada do que ela observa. Agora pense no banco que já tem dados: o
`IF NOT EXISTS` não vai acrescentar a coluna, e a produção fica com dois esquemas. O teste em memória
está certo; o que falta é a migração. Devolva a coluna.
:::
