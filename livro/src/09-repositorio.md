# 9. O SQL sai de casa

O capítulo 8 deu um dono à conexão. O `index.php` deixou de montar um `PDO` e passou a pedir um pronto,
com as opções já decididas. O SQL, porém, continuou onde estava: seis comandos em seis pontos do mesmo
script, cada um sabendo o nome da tabela, o nome das colunas e a forma da linha.

O capítulo 4 tinha listado esse sintoma com endereço e tudo: "SQL em string dentro das ações: o banco
está no controle de fluxo; trocar SQLite vira caça a string", e a coluna do capítulo dizia 9. Este é o
capítulo. A promessa não é esconder o banco; é dar ao banco um lugar só, para que o fluxo da página
possa ser lido sem tropeçar em `INSERT`.

No fim, o `index.php` tem 90 linhas, contra 106. O projeto ganha `app/pessoas.php`, com 134, e um
dublê de 71 linhas nos testes. O número que interessa é outro: a suíte de unidade passa de 51 para 79
casos, a HTTP continua com os mesmos 11, e nenhum teste HTTP foi editado. O comportamento não mudou;
a fronteira, sim.

## As seis conversas com o banco

Estes são os seis pontos do `index.php` do capítulo 8 que falam SQL, na ordem em que aparecem:

| Pergunta | Comando no arquivo | Linha |
| --- | --- | --- |
| este CPF é de outra pessoa? | `SELECT id FROM pessoas WHERE cpf = ? AND id <> ?` | 18 |
| remova esta pessoa | `DELETE FROM pessoas WHERE id = ?` | 37 |
| grave esta pessoa | `INSERT INTO pessoas (...) VALUES (?, ?, ?, ?)` | 59 |
| troque os dados desta pessoa | `UPDATE pessoas SET ... WHERE id = ?` | 64 |
| quem é a pessoa deste id? | `SELECT * FROM pessoas WHERE id = ?` | 79 |
| quais pessoas existem? | `SELECT * FROM pessoas ORDER BY nome` | 91 |

: Os seis comandos SQL do `index.php` no capítulo 8. {.inteira}

A primeira pergunta é a closure que o capítulo 7 criou para a validação. A última é a consulta que
alimenta a tabela, espremida entre o fim das ações e o começo da apresentação. As outras quatro são
ações: excluir, salvar, atualizar e abrir o formulário de edição.

Três consequências vêm juntas. A primeira é de leitura: para saber quais colunas a tabela tem, é
preciso visitar seis lugares, e um deles está no meio do `if` que decide o que a página faz. A segunda
é de mudança: renomear a coluna `nome_genitora` obriga a mexer no `CREATE TABLE`, nos comandos de
`INSERT` e `UPDATE`, no mapeamento do objeto e nos dois templates. A terceira é de teste: a suíte de
unidade conhece a pergunta do CPF, mas com um dublê; as outras cinco só são observadas pelo Apache.

Há ainda uma quarta, mais conceitual. A ação "salvar" não pergunta "grave esta pessoa"; ela monta uma
string com `INSERT INTO` e uma lista de valores. Quem lê o bloco 2 precisa saber SQL para entender o
que a página faz. O fluxo e o armazenamento estão soldados, e a solda é o que o capítulo 4 chamou de
complexidade acidental.

## A pergunta antes da classe

Antes de escrever a implementação, o livro escreve a interface. Não por cerimônia: porque a interface
é a lista das perguntas que o app faz, e uma lista se lê em voz alta.

```php
interface Pessoas
{
    /** @return list<Pessoa> */
    public function todas(): array;

    public function porId(int $id): ?Pessoa;

    public function inserir(Pessoa $pessoa): void;

    public function atualizar(Pessoa $pessoa): void;

    public function excluir(int $id): void;

    public function cpfEmUso(string $cpf, int $id): bool;
}
```

Seis métodos, seis perguntas, e todas têm chamador no `index.php`. O nome da interface é a coleção,
não o padrão: `$pessoas->todas()` se lê como "as pessoas, todas". O sufixo `Repository` aparece na
literatura e no nome do padrão, mas não é obrigatório no código; o que precisa ser explícito é a
pergunta, e `Pessoas` é mais explícito que `PessoaRepository`.

| Pergunta do app | Método | Onde o `index.php` chama |
| --- | --- | --- |
| quais pessoas existem? | `todas()` | linha 75 |
| quem é a pessoa deste id? | `porId()` | linha 65 |
| grave esta pessoa nova | `inserir()` | linha 49 |
| troque os dados desta pessoa | `atualizar()` | linha 52 |
| remova esta pessoa | `excluir()` | linha 28 |
| este CPF é de outra pessoa? | `cpfEmUso()` | linha 43 |

: As seis perguntas e os seis chamadores. {.inteira}

Duas decisões de assinatura merecem nome.

**Não existe `salvar()`.** A ação já sabe se está criando ou atualizando: são duas entradas diferentes
do formulário, `?acao=salvar` e `?acao=atualizar`. Um `salvar()` único teria que decidir por dentro,
provavelmente olhando se o id é zero, e esconderia a diferença que o fluxo já conhece. A interface tem
o tamanho do uso, não o tamanho do banco.

**`porId()` devolve `?Pessoa`, não `false`.** O `false` é a resposta do `PDO` quando não encontra
linha; é um detalhe do driver. A pergunta do app é "quem é a pessoa", e a resposta honesta para "não
existe" é `null`. Converter na fronteira evita que cada chamador repita a comparação com `false`.

O mesmo vale para os métodos de escrita: todos devolvem `void`. Nenhum chamador usa o número de linhas
afetadas nem o último id inserido. Se o capítulo 10 precisar do id para montar um cabeçalho `Location`,
a assinatura muda naquele capítulo, com um chamador concreto pedindo. Acrescentar retorno antes disso
seria adivinhar o futuro e obrigar as duas implementações a produzir um valor que ninguém lê.

::: conceito
**Repositório.** Martin Fowler descreve o padrão como uma camada que media o domínio e o mapeamento de
dados, com a cara de uma coleção em memória. A interface `Pessoas` é essa coleção; `PessoasNoBanco` é
o mapeamento para SQLite. O app pede à coleção, não à tabela. Trocar o banco, ou trocar a coleção por
um dublê, deixa de ser uma cirurgia no fluxo.
:::

## O objeto que carrega a linha

O segundo tipo do arquivo é a linha do banco com nome e tipo. Ele existe porque `array` não é um
contrato: qualquer chave cabe, qualquer ausência passa, e a assinatura `inserir(array $pessoa)` aceita
tanto uma pessoa quanto um formulário de login.

```php
final class Pessoa
{
    public function __construct(
        public readonly int $id,
        public readonly string $nome,
        public readonly string $cpf,
        public readonly string $rg,
        public readonly string $nomeGenitora,
    ) {
    }

    /** @param array<string, mixed> $dados */
    public static function deArray(array $dados): self
    {
        return new self(
            (int) ($dados['id'] ?? 0),
            (string) ($dados['nome'] ?? ''),
            (string) ($dados['cpf'] ?? ''),
            (string) ($dados['rg'] ?? ''),
            (string) ($dados['nome_genitora'] ?? ''),
        );
    }

    /** @return array<string, int|string> */
    public function paraArray(): array
    {
        return [
            'id' => $this->id,
            'nome' => $this->nome,
            'cpf' => $this->cpf,
            'rg' => $this->rg,
            'nome_genitora' => $this->nomeGenitora,
        ];
    }
}
```

Quatro detalhes.

**As propriedades são `readonly` e públicas.** Não há getters, setters nem construtor vazio. Uma pessoa
que existe no banco não muda de identidade no meio da requisição; para trocar um dado, o app monta
outra `Pessoa` e pede `atualizar()`. O tipo carrega a regra sem precisar de método.

**O id 0 significa "ainda não gravada".** É o mesmo valor que o formulário usa para dizer "este é um
cadastro novo". A convenção aparece em um lugar só, no construtor, e o `inserir()` a ignora: quem
atribui id é o banco, não o objeto.

**`deArray()` é a fronteira de entrada.** Ela recebe o array que veio do `SELECT` ou do formulário,
converte o id para inteiro, garante string nos outros campos e traduz `nome_genitora` para
`nomeGenitora`. É também o único lugar que sabe os dois nomes. Se a coluna mudar amanhã, muda aqui e
no SQL; o template continua lendo `$pessoa->nomeGenitora`.

**`paraArray()` é a fronteira de saída para o formulário.** O formulário precisa das cinco chaves para
preencher os `value`, e precisa aceitar valores inválidos, que não cabem em `Pessoa`. Por isso ele
continua recebendo array: o objeto representa o que está gravado; o array representa o que a pessoa
digitou.

O capítulo 6 previu que, quando o repositório devolvesse objetos, os três templates precisariam mudar.
Mudou um. O formulário continua com array pelo motivo acima, e o layout nunca olhou para pessoas. A
previsão errou o número e acertou o motivo: o formato do dado mudou na fronteira, e só quem lia a
linha do banco precisou acompanhar.


## O arquivo que fala SQL

A implementação mora no mesmo arquivo, depois da interface. Ela tem uma dependência no construtor e
nenhuma no resto:

::: legenda
**`app/pessoas.php`** (linhas 70 a 134: a resposta que fala SQLite)
:::

```{.php .longo}
final class PessoasNoBanco implements Pessoas
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function todas(): array
    {
        $linhas = $this->pdo->query('SELECT * FROM pessoas ORDER BY nome')->fetchAll();

        return array_map(Pessoa::deArray(...), $linhas);
    }

    public function porId(int $id): ?Pessoa
    {
        $consulta = $this->pdo->prepare('SELECT * FROM pessoas WHERE id = ?');
        $consulta->execute([$id]);
        $linha = $consulta->fetch();

        return $linha === false ? null : Pessoa::deArray($linha);
    }

    public function inserir(Pessoa $pessoa): void
    {
        $consulta = $this->pdo->prepare(
            'INSERT INTO pessoas (nome, cpf, rg, nome_genitora) VALUES (?, ?, ?, ?)'
        );

        $consulta->execute([
            $pessoa->nome,
            $pessoa->cpf,
            $pessoa->rg,
            $pessoa->nomeGenitora,
        ]);
    }

    public function atualizar(Pessoa $pessoa): void
    {
        $consulta = $this->pdo->prepare(
            'UPDATE pessoas SET nome = ?, cpf = ?, rg = ?, nome_genitora = ? WHERE id = ?'
        );

        $consulta->execute([
            $pessoa->nome,
            $pessoa->cpf,
            $pessoa->rg,
            $pessoa->nomeGenitora,
            $pessoa->id,
        ]);
    }

    public function excluir(int $id): void
    {
        $this->pdo->prepare('DELETE FROM pessoas WHERE id = ?')->execute([$id]);
    }

    public function cpfEmUso(string $cpf, int $id): bool
    {
        $consulta = $this->pdo->prepare('SELECT id FROM pessoas WHERE cpf = ? AND id <> ?');
        $consulta->execute([$cpf, $id]);

        return $consulta->fetch() !== false;
    }
}
```


Cinco detalhes.

**A conexão entra pronta pelo construtor.** `private readonly PDO $pdo` é a assinatura inteira da
dependência. A classe não chama `abrirBanco()`, não lê `DB_PATH`, não sabe se o banco é arquivo ou
memória. Quem monta decide; quem usa não pergunta. É a resposta do capítulo 8 aplicada ao novo objeto.

**`todas()` mapeia linhas em objetos.** `fetchAll()` devolve arrays, e `array_map(Pessoa::deArray(...),
$linhas)` transforma cada um em `Pessoa`. O `...` dentro dos parênteses é a sintaxe de callable de
primeira classe do PHP 8.1: `Pessoa::deArray(...)` produz uma closure a partir do método estático. O
`ORDER BY nome` continua sendo uma promessa da consulta, e agora tem teste com nome.

**`porId()` traduz ausência.** `fetch()` devolve `false` quando não há linha. A comparação com `false`
acontece uma vez, na fronteira, e o resto do app recebe `null` ou uma `Pessoa`. Nenhum chamador precisa
saber qual dos dois o PDO usa.

**`inserir()` e `atualizar()` leem a entidade.** As colunas aparecem uma vez em cada comando, e os
valores vêm de propriedades tipadas, não de posições de um array. O `id` só entra no `WHERE` do
`UPDATE`; no `INSERT`, quem escreve é o banco.

**`cpfEmUso()` é a closure do capítulo 8, sem a closure.** O SQL é o mesmo, `AND id <> ?` inclusive.
A diferença é que agora ele tem nome, endereço e um lugar na interface. `validar()` continua sem saber
de onde vem a resposta.

O arquivo não tem `new PDO`, `abrirBanco`, `$_POST`, `header` nem HTML. Isso se confere com dois
`grep`:

```bash
$ grep -rn 'new PDO' app/
app/banco.php:15:    return new PDO('sqlite:' . $caminho, null, null, [

$ grep -nE 'SELECT|INSERT|UPDATE|DELETE' app/index.php
```

O comando não imprime nada. O SQL de dados mora em `app/pessoas.php`; o DDL continua em
`app/banco.php`, dono do esquema desde o capítulo 8. A separação não é "todo SQL em um arquivo", é
"cada SQL no arquivo que responde pela sua pergunta". Criar tabela é uma pergunta sobre o banco;
listar pessoas é uma pergunta sobre pessoas.

Incluir `pessoas.php` também não executa nada, o que mantém a regra do capítulo 8:

```bash
$ docker compose run --rm --entrypoint php unidade \
    -r 'require "/app/pessoas.php"; echo "nada aconteceu\n";'
nada aconteceu
```


## O `index.php` depois do corte

O arquivo perde 16 linhas e ganha um `require`. O bloco 1 continua sendo o bloco de quem tem conexão:
abre o banco, garante a tabela e monta a coleção. A partir dali, nenhuma linha do script fala SQL.

::: legenda
**`diff -u exemplos/cap08/app/index.php exemplos/cap09/app/index.php`** (resumido)
:::

```{.diff .longo}
@@ -5,21 +5,12 @@
 require __DIR__ . '/visao.php';
 require __DIR__ . '/validacao.php';
 require __DIR__ . '/banco.php';
+require __DIR__ . '/pessoas.php';

 // ------------------------------------------------------------------ 1. banco
 $pdo = abrirBanco();
 criarEsquema($pdo);
-
-/**
- * A regra pergunta se o CPF já existe; quem sabe responder é este arquivo.
- * A conexão fica presa aqui, e validar() enxerga apenas uma função.
- */
-$cpfEmUso = static function (string $cpf, int $id) use ($pdo): bool {
-    $consulta = $pdo->prepare('SELECT id FROM pessoas WHERE cpf = ? AND id <> ?');
-    $consulta->execute([$cpf, $id]);
-
-    return $consulta->fetch() !== false;
-};
+$pessoas = new PessoasNoBanco($pdo);
@@ -34,8 +25,7 @@
 if ($acao === 'excluir') {
-    $sql = 'DELETE FROM pessoas WHERE id = ?';
-    $pdo->prepare($sql)->execute([(int) ($_POST['id'] ?? 0)]);
+    $pessoas->excluir((int) ($_POST['id'] ?? 0));
@@ -50,20 +40,16 @@
-    [$dados, $erros] = validar($valores, $valores['id'], $cpfEmUso);
+    [$dados, $erros] = validar($valores, $valores['id'], $pessoas->cpfEmUso(...));

     if ($erros === []) {
-        $campos = [$dados['nome'], $dados['cpf'], $dados['rg'], $dados['nome_genitora']];
+        $pessoa = Pessoa::deArray($dados);

         if ($acao === 'salvar') {
-            $sql = 'INSERT INTO pessoas (nome, cpf, rg, nome_genitora)'
-                . ' VALUES (?, ?, ?, ?)';
-            $pdo->prepare($sql)->execute($campos);
+            $pessoas->inserir($pessoa);
             $destino = 'criado';
         } else {
-            $sql = 'UPDATE pessoas SET nome = ?, cpf = ?, rg = ?, nome_genitora = ?'
-                . ' WHERE id = ?';
-            $pdo->prepare($sql)->execute([...$campos, $valores['id']]);
+            $pessoas->atualizar($pessoa);
             $destino = 'editado';
         }
@@ -76,19 +62,17 @@
 if ($acao === 'editar' && $erros === []) {
-    $consulta = $pdo->prepare('SELECT * FROM pessoas WHERE id = ?');
-    $consulta->execute([(int) ($_GET['id'] ?? 0)]);
-    $pessoa = $consulta->fetch();
+    $pessoa = $pessoas->porId((int) ($_GET['id'] ?? 0));

-    if ($pessoa === false) {
+    if ($pessoa === null) {
         http_response_code(404);
         $erros['geral'] = 'Pessoa não encontrada.';
     } else {
-        $valores = $pessoa;
+        $valores = $pessoa->paraArray();
     }
 }

-$pessoas = $pdo->query('SELECT * FROM pessoas ORDER BY nome')->fetchAll();
+$lista = $pessoas->todas();
@@ -102,5 +86,5 @@
-    'conteudo' => $formulario . visao('tabela', ['pessoas' => $pessoas]),
+    'conteudo' => $formulario . visao('tabela', ['pessoas' => $lista]),
```

Fora isso, nada. Os blocos 2 e 3 continuam com a mesma ordem: decidir, validar, redirecionar, montar
a resposta. A diferença é que as decisões de armazenamento viraram chamadas de método com nome de
pergunta.

Três linhas merecem leitura separada.

**`$pessoas = new PessoasNoBanco($pdo);`** é a raiz de composição do capítulo 8 descendo um nível. O
`index.php` é o único que chama `abrirBanco()`, e agora é também o único que escolhe a implementação.
Quem recebe a coleção não sabe que ela fala SQLite. No dia em que houver uma segunda entrada, um
comando de linha de comando ou uma API, cada uma monta a sua, com a mesma função de abertura.

**`$pessoas->cpfEmUso(...)`** é a mesma callable de primeira classe do outro lado. Em vez de passar
`[$pessoas, 'cpfEmUso']` ou uma closure nova, o `...` transforma o método em `Closure` com a assinatura
`callable(string, int): bool` que `validar()` declara. A validação continua sem conhecer repositório:
recebe uma função e a chama.

**`$lista = $pessoas->todas();`** mudou de nome de propósito. `$pessoas` agora é a coleção, o objeto
que responde perguntas; `$lista` é o resultado de uma pergunta específica. Antes, as duas coisas eram
a mesma variável, e o template recebia um array chamado `pessoas`. Manter o nome antigo para o array
faria o leitor achar que a coleção é um array.

O arquivo termina com 90 linhas, e nenhuma delas sabe o que é `INSERT`. O tamanho total do
projeto cresceu, como cresceu no capítulo 8. A conta que importa é a de leitura: para entender o fluxo,
basta ler o `index.php`; para entender o banco, basta ler `pessoas.php` e `banco.php`.


## A segunda implementação

O capítulo 7 prometeu que a interface apareceria quando houvesse duas implementações da mesma
pergunta. Chegou a hora, e a segunda implementação não é um segundo banco: é um dublê.

::: legenda
**`tests/emMemoria.php`** (71 linhas)
:::

```{.php .longo}
final class PessoasEmMemoria implements Pessoas
{
    /** @var array<int, Pessoa> */
    private array $pessoas = [];

    private int $proximoId = 1;

    public function todas(): array
    {
        $pessoas = array_values($this->pessoas);

        usort(
            $pessoas,
            static fn (Pessoa $a, Pessoa $b): int => strcmp($a->nome, $b->nome)
        );

        return $pessoas;
    }

    public function porId(int $id): ?Pessoa
    {
        return $this->pessoas[$id] ?? null;
    }

    public function inserir(Pessoa $pessoa): void
    {
        $id = $this->proximoId++;
        $this->pessoas[$id] = new Pessoa(
            $id,
            $pessoa->nome,
            $pessoa->cpf,
            $pessoa->rg,
            $pessoa->nomeGenitora,
        );
    }

    public function atualizar(Pessoa $pessoa): void
    {
        if (!isset($this->pessoas[$pessoa->id])) {
            return;
        }

        $this->pessoas[$pessoa->id] = $pessoa;
    }

    public function excluir(int $id): void
    {
        unset($this->pessoas[$id]);
    }

    public function cpfEmUso(string $cpf, int $id): bool
    {
        foreach ($this->pessoas as $pessoa) {
            if ($pessoa->id !== $id && $pessoa->cpf === $cpf) {
                return true;
            }
        }

        return false;
    }
}
```


O dublê fica em `tests/`, não em `app/`. Ele não é uma alternativa de produção: é um objeto que só
existe para provar que o contrato de `Pessoas` não depende de SQLite. Se morasse em `app/`, seria
código sem chamador em produção, e o livro já reclamou disso no capítulo 8 quando falou de abstração
sem uso.

Repare que o dublê não é um `mock`. Um mock registra chamadas e devolve o que o teste mandar; este
objeto tem comportamento de verdade: atribui id, ordena por nome, ignora atualização de id inexistente,
exclui duas vezes sem estourar. É um *fake*, uma implementação simplificada com as mesmas promessas.
A diferença importa porque o mesmo teste roda nos dois.

As promessas que o dublê precisou copiar são a parte cara, e são justamente o contrato:

- id começa em 1 e cresce na ordem das inserções, como o `AUTOINCREMENT` do SQLite;
- `todas()` ordena por nome, como o `ORDER BY nome`;
- `atualizar()` de id inexistente não cria ninguém, como o `WHERE id = ?` que não encontra linha;
- `excluir()` de id inexistente não estoura, como o `DELETE` que afeta zero linhas;
- `cpfEmUso()` ignora o id da própria pessoa, como o `AND id <> ?`;
- `porId()` devolve `null`, não `false`.

Se uma dessas promessas estiver só no banco, o teste do dublê acusa. Se estiver só no dublê, o teste
do banco acusa. É essa simetria que faz a interface valer a pena agora, e não antes.

## A interface tem o tamanho do uso

A interface foi escrita antes da classe, e a ordem não foi acaso: a lista de métodos é a lista das
perguntas do app, e uma lista se lê em voz alta.

::: principio
**I · Interface Segregation.** Robert C. Martin (1996) chamou de *fat interfaces* as interfaces que
obrigam quem implementa a escrever métodos que ninguém chama. A interface `Pessoas` tem seis métodos, e
o `index.php` chama os seis. Uma interface genérica de repositório, com `find()`, `findBy()`,
`findAll()`, `save()`, `deleteAll()` e mais cinco, obrigaria `PessoasNoBanco` e `PessoasEmMemoria` a
escrever dez métodos, e a suíte a cobrir cada um deles.

O que o princípio **não** exige: uma interface por método, nem uma interface para cada classe. Exige que
a lista de métodos seja a lista dos chamadores. Interface grande não é flexibilidade; é imposto para
quem implementa.
:::

### Aplicando o I, passo a passo

O método tem seis passos, e o resultado de cada um é uma linha que fica ou uma que sai.

**1. Escreva as perguntas antes dos métodos.** Em português, na ordem em que o app pergunta: quais
pessoas existem, quem é a pessoa deste id, grave esta pessoa, troque os dados desta, remova esta, este
CPF é de outra pessoa. Seis perguntas. Nenhuma delas é "execute este SQL", e é por isso que a interface
não se chama `Sqlite`.

**2. Cole o chamador ao lado de cada método.** A tabela acima já fez isso, e ela é o instrumento do
princípio: cada linha tem um método e uma linha do `index.php` que o chama. Método sem chamador na
coluna da direita não tem pergunta, e sem pergunta não tem motivo para existir.

**3. Comente o método e veja o que quebra.** O teste é mecânico. Comente o método na interface, comente
nas duas implementações e rode as duas suítes. Três resultados possíveis:

- o app quebra: havia chamador, o método fica;
- só o contrato quebra: há um caso que o exercita, então ele é promessa, e fica;
- nada quebra: o método era enfeite, e sai.

O terceiro resultado é o que ninguém procura, porque apagar código dá a sensação de perder trabalho. A
interface não é um contrato com o futuro. É um contrato com os chamadores de hoje.

**4. Resista ao `salvar()` guarda-chuva.** A tentação seguinte é a interface genérica, que promete
`save()`, `findBy()` e `deleteAll()`. Ela copia a capacidade do banco, não a pergunta do app. `save()`
teria de decidir por dentro se insere ou atualiza, provavelmente olhando se o id é zero, e esconderia
uma diferença que o formulário já conhece: `?acao=salvar` e `?acao=atualizar` são entradas diferentes.
`findBy()` aceita qualquer coluna e devolve qualquer coisa; a interface de seis métodos só aceita as
perguntas que existem.

**5. Meça pelo custo da segunda implementação.** O tamanho da interface é a conta que se paga duas
vezes. Cada método precisa de código no banco, código no dublê, e um caso no contrato. Seis métodos
deram um `PessoasEmMemoria` de setenta e uma linhas e um contrato de doze casos. Uma interface de
quinze métodos daria quinze métodos no dublê e quinze casos, e o dublê cresceria na mesma proporção.
Quem acha caro implementar o dublê descobriu o tamanho real da interface.

**6. Deixe crescer com chamador nomeado.** No capítulo 10, `inserir()` passa a devolver a `Pessoa` com
id, porque o controlador da API precisa do id para montar o cabeçalho `Location`. Um chamador concreto
pediu, e a interface mudou. Antes disso, acrescentar retorno seria adivinhar o futuro e obrigar as duas
implementações a produzir um valor que ninguém lê.

Há um efeito colateral bom. Quando o capítulo 10 separar HTML de JSON, o controlador vai poder ser
testado com `PessoasEmMemoria`, sem Apache e sem SQLite, porque ele vai depender de `Pessoas` e não de
`PessoasNoBanco`. O dublê nasceu para o contrato; vai trabalhar de novo lá.

## O substituto responde igual

::: principio
**L · Liskov Substitution.** Barbara Liskov descreveu em 1987 a regra que leva seu nome: se um programa
funciona com um tipo, tem de funcionar com qualquer subtipo dele, sem saber que trocou. Em PHP sem
hierarquia de classes a letra aparece igual: duas implementações da mesma interface precisam ser
substituíveis uma pela outra.

É o que este capítulo testa. `PessoasEmMemoria` não finge o banco; ele assume as mesmas promessas, as
seis listadas acima, e o contrato de doze casos é a definição executável da letra. Se o dublê mentir, o
teste aponta o dublê; se o banco mentir, aponta o banco. Um substituto que devolve `false` onde o
original devolve `null` quebra o chamador, mesmo que a assinatura seja idêntica.

O que o princípio **não** exige: herança, classe abstrata ou `extends`. Exige que a promessa se sustente
em quem se apresenta como substituto.
:::

### Aplicando o L, passo a passo

A letra parece teórica e é a mais concreta das cinco: ela vira um arquivo de teste. Seis passos.

**1. Escreva as promessas em português.** As seis acima são a especificação: id começa em 1 e cresce,
`todas()` ordena por nome, atualizar id inexistente não cria ninguém, excluir id inexistente não estoura,
`cpfEmUso()` ignora o id da própria pessoa, `porId()` devolve `null`. Se uma promessa não cabe numa
frase, ela ainda não é promessa: é comportamento acidental que ninguém combinou.

**2. Transforme cada promessa em caso, uma vez.** Uma função, dois parâmetros: a implementação e o
rótulo. `contrato(Pessoas $pessoas, string $onde): int` afirma doze coisas e devolve 12. O mesmo código
roda no banco e na memória. Testar duas vezes o mesmo texto é o que impede o dublê de virar ficção.

**3. Rode com rótulo, sempre.** O parâmetro `$onde` entra no começo de cada mensagem: `[banco]`,
`[memória]`. Sem ele, a falha diz "repositório falhou" e você não sabe qual dos dois mentiu. Com ele, o
relatório aponta o culpado.

**4. Não fixe no contrato o que não é promessa.** O contrato não confere nome de coluna, texto de SQL
nem a classe da exceção de `UNIQUE`. Essas coisas são detalhe de uma implementação, e fixá-las faria a
outra falhar por um motivo que não é a promessa. O `UNIQUE` tem grupo próprio na suíte do banco, porque
o dublê de memória não tem restrição de banco para reimplementar.

**5. Ataque o contrato de propósito.** A seção "A prova" faz três mutações, uma por promessa, e cada uma
aponta uma implementação diferente. Contrato que nunca falhou não é contrato; é decoração. Se você não
consegue quebrar uma promessa de propósito e ver o teste pegar, o caso não está testando o que você
pensa.

**6. Aplique a regra do `if` no chamador.** Se algum chamador precisa perguntar qual implementação
recebeu, a substituição falhou. `if ($pessoas instanceof PessoasNoBanco)` ou `if ($resultado === false)`
são o sintoma. `porId()` devolvendo `null` em vez de `false` existe para isso: o `false` do driver parou
na fronteira, e nenhum chamador repete a conferência.

O capítulo 10 colhe o resultado: o controlador da API é testado com `PessoasEmMemoria` porque a troca é
segura, e nenhuma linha do controlador sabe qual das duas está lá dentro.

## O contrato, caso por caso

O teste do repositório não testa SQLite nem array. Ele testa a promessa que os dois assumiram. Por
isso tem uma função só, que recebe `Pessoas` e um rótulo, e é chamada duas vezes.

::: legenda
**`tests/unidade.php`** (o contrato)
:::

```{.php .longo}
function contrato(Pessoas $pessoas, string $onde): int
{
    afirmarIgual([], $pessoas->todas(), "[$onde] a coleção começa vazia");

    $pessoas->inserir(
        new Pessoa(0, 'Maria da Silva', '11144477735', 'MG-1234', 'Ana Lima')
    );

    $maria = $pessoas->porId(1);

    afirmar("[$onde] porId devolve uma Pessoa", $maria instanceof Pessoa);
    afirmarIgual(
        ['Maria da Silva', '11144477735', 'MG-1234', 'Ana Lima'],
        [$maria->nome, $maria->cpf, $maria->rg, $maria->nomeGenitora],
        "[$onde] os quatro campos voltam inteiros"
    );
    afirmarIgual(null, $pessoas->porId(99), "[$onde] id inexistente devolve null");

    $pessoas->inserir(new Pessoa(0, 'Zeca Prado', '52998224725', 'SP-1', 'Rita Prado'));
    $pessoas->inserir(new Pessoa(0, 'Ana Clara', '12345678909', 'RJ-2', 'Bia Clara'));

    afirmarIgual(
        ['Ana Clara', 'Maria da Silva', 'Zeca Prado'],
        array_map(static fn (Pessoa $pessoa): string => $pessoa->nome, $pessoas->todas()),
        "[$onde] todas ordena por nome"
    );

    $pessoas->atualizar(
        new Pessoa(1, 'Maria da Silva Santos', '11144477735', 'MG-1234', 'Ana Lima')
    );

    afirmarIgual(
        ['Maria da Silva Santos', 3],
        [$pessoas->porId(1)?->nome, count($pessoas->todas())],
        "[$onde] atualizar troca os campos e não cria linha"
    );

    $pessoas->atualizar(new Pessoa(99, 'Fantasma', '11144477735', 'XX-9', 'Ninguém'));

    afirmarIgual(
        3,
        count($pessoas->todas()),
        "[$onde] atualizar id inexistente não cria ninguém"
    );

    afirmar("[$onde] cpfEmUso acha outra pessoa", $pessoas->cpfEmUso('11144477735', 2));
    afirmar(
        "[$onde] cpfEmUso ignora o id da própria pessoa",
        !$pessoas->cpfEmUso('11144477735', 1)
    );
    afirmar(
        "[$onde] cpfEmUso responde false para CPF livre",
        !$pessoas->cpfEmUso('39053344705', 1)
    );

    $pessoas->excluir(1);
    $pessoas->excluir(1);

    afirmarIgual(
        [null, 2],
        [$pessoas->porId(1), count($pessoas->todas())],
        "[$onde] excluir remove e é idempotente"
    );
    afirmarIgual('Zeca Prado', $pessoas->porId(2)?->nome, "[$onde] excluir não leva os outros");

    return 12;
}
```

O runner chama o contrato duas vezes:

```{.php .longo}
function testeRepositorio(): int
{
    $pdo = abrirBanco(':memory:');
    criarEsquema($pdo);

    $implementacoes = [
        'banco' => new PessoasNoBanco($pdo),
        'memória' => new PessoasEmMemoria(),
    ];

    $casos = 0;

    foreach ($implementacoes as $onde => $pessoas) {
        $casos += contrato($pessoas, $onde);
    }

    return $casos;
}
```

Doze asserções por implementação, vinte e quatro casos no relatório. O rótulo entra em cada descrição,
então uma falha diz `[memória] todas ordena por nome`, e não apenas "ordenação falhou". Quando o
runner para no primeiro erro de um grupo, como no capítulo 8, o total cai para 55; o nome do caso
continua no relatório.

| Caso | O que ele fixa |
| --- | --- |
| a coleção começa vazia | `todas()` é lista vazia, não `null` |
| porId devolve uma Pessoa | o retorno é objeto, não array nem `false` |
| os quatro campos voltam inteiros | nome, CPF, RG e genitora atravessam a fronteira sem corte |
| id inexistente devolve null | ausência tem um valor só |
| todas ordena por nome | `ORDER BY nome` e o `usort` cumprem a mesma promessa |
| atualizar troca os campos e não cria linha | o `UPDATE` atinge a linha certa e não vira `INSERT` |
| atualizar id inexistente não cria ninguém | o `WHERE` limita de verdade |
| cpfEmUso acha outra pessoa | a pergunta do capítulo 7 continua respondida |
| cpfEmUso ignora o id da própria pessoa | editar sem trocar o CPF não acusa duplicata |
| cpfEmUso responde false para CPF livre | CPF livre é resposta negativa, não erro |
| excluir remove e é idempotente | `DELETE` duplo não estraga a coleção |
| excluir não leva os outros | o `WHERE id = ?` atinge uma linha só |

: Os doze casos do contrato, rodados nas duas implementações. {.inteira}

```{.bash .longo}
$ docker compose run --rm unidade
ok    cpf (13 casos)
ok    texto (5 casos)
ok    normalização de espaços (7 casos)
ok    validação aceita (2 casos)
ok    validação recusa (11 casos)
ok    cpf repetido (3 casos)
ok    banco (8 casos)
ok    caminho do banco (2 casos)
ok    pessoa (4 casos)
ok    repositório (24 casos)

10 grupos, 79 casos, 0 falha(s) em 28,1 ms
```

O relatório acima saiu de uma execução de 28,1 ms. Três execuções seguidas deram 25, 41 e 42 ms. O
capítulo 8 media 16 a 46 ms para 51 casos; a diferença
é o novo grupo, que abre outra conexão em memória e cria o esquema outra vez. O grupo `pessoa` soma
quatro casos e custa microssegundos, porque não toca em banco.

A suíte HTTP não mudou:

```{.bash .longo}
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

Onze verdes com o `index.php` sem SQL, os templates lendo objetos e o repositório no meio. Se algum
desses onze dependesse da forma interna do array, teria quebrado. Nenhum dependia: o contrato deles é
o HTML, e o HTML não mudou.


## O que os objetos mudaram nos templates

O único template que lia a linha do banco era `tabela.php`. Ele troca cinco acessos de array por
propriedades:

```diff
-                <td><?= e($pessoa['nome']) ?></td>
-                <td><?= e($pessoa['cpf']) ?></td>
-                <td><?= e($pessoa['rg']) ?></td>
-                <td><?= e($pessoa['nome_genitora']) ?></td>
+                <td><?= e($pessoa->nome) ?></td>
+                <td><?= e($pessoa->cpf) ?></td>
+                <td><?= e($pessoa->rg) ?></td>
+                <td><?= e($pessoa->nomeGenitora) ?></td>
-                    <a href="index.php?acao=editar&amp;id=<?= (int) $pessoa['id'] ?>">
+                    <a href="index.php?acao=editar&amp;id=<?= $pessoa->id ?>">
-                        <input type="hidden" name="id" value="<?= (int) $pessoa['id'] ?>">
+                        <input type="hidden" name="id" value="<?= $pessoa->id ?>">
```

O `(int)` sumiu porque `$pessoa->id` já é `int`, garantido pelo construtor e por `deArray()`. O
template não precisa mais defender o tipo que o repositório promete.

`formulario.php` não mudou. Ele recebe `$dados['valores']`, que pode conter nome vazio, CPF com máscara
e erro de digitação, e nada disso cabe em `Pessoa`. O formulário representa a entrada; a tabela
representa o armazenamento. Misturar os dois tipos seria dar ao template um objeto que mente sobre o
que está gravado.

`layout.php` também não mudou: ele nunca soube o que é pessoa. Recebe título, aviso, erro e conteúdo.

A suíte HTTP verde sem edição é a definição de refatoração do capítulo 6 em ação: mudança de estrutura
interna, comportamento observável igual. Desta vez a mudança foi maior, atravessou o formato do dado,
e a rede continuou segurando.

## A prova

Três mutações, cada uma atacando uma promessa diferente. A primeira tira a ordem:

```bash
$ sed -i 's/ORDER BY nome/ORDER BY id/' app/pessoas.php
$ docker compose run --rm unidade
ok    cpf (13 casos)
...
FALHA repositório
      [banco] todas ordena por nome
          esperado array (
        0 => 'Ana Clara',
        1 => 'Maria da Silva',
        2 => 'Zeca Prado',
      ), recebido array (
        0 => 'Maria da Silva',
        1 => 'Zeca Prado',
        2 => 'Ana Clara',
      )

10 grupos, 55 casos, 1 falha(s) em 25,6 ms
```

A suíte HTTP não vê:

```bash
$ docker compose run --rm testes
...
11 testes, 0 falha(s)
```

Ela cadastra duas pessoas em um caso, mas só confere que as duas aparecem, não em que ordem. O
`ORDER BY` é uma promessa da coleção, e a rede que a observa é o contrato.

A segunda mutação ataca a pergunta do CPF. Troque `AND id <> ?` por uma comparação que ignora o id:

```bash
$ sed -i 's/AND id <> ?/AND ? > 0/' app/pessoas.php
$ docker compose run --rm unidade
...
FALHA repositório
      [banco] cpfEmUso ignora o id da própria pessoa

10 grupos, 55 casos, 1 falha(s) em 20,0 ms

$ docker compose run --rm testes
ok    lista vazia
ok    cadastro
ok    cpf repetido
ok    cpf inválido
ok    normalização de espaços
FALHA edição
      atualização redireciona
          esperado 302, recebido 422
FALHA edição não afeta outra pessoa
      a segunda é que muda
          não achei: João Souza Lima
ok    exclusão
ok    id inexistente
ok    persistência
ok    escapamento de HTML

11 testes, 2 falha(s)
```

Aqui as duas redes pegam, e por caminhos diferentes. A unidade pergunta direto "o id da própria pessoa
conta?"; o HTTP descobre pelo fluxo de edição, porque a Maria é salva com o mesmo CPF e recebe 422.
Uma falha aponta a pergunta; a outra aponta o sintoma.

A terceira mutação é no dublê, não no banco. Inverta a ordenação da memória:

```bash
$ sed -i 's/strcmp($a->nome, $b->nome)/strcmp($b->nome, $a->nome)/' tests/emMemoria.php
$ docker compose run --rm unidade
...
FALHA repositório
      [memória] todas ordena por nome
          esperado array (
        0 => 'Ana Clara',
        1 => 'Maria da Silva',
        2 => 'Zeca Prado',
      ), recebido array (
        0 => 'Zeca Prado',
        1 => 'Maria da Silva',
        2 => 'Ana Clara',
      )

10 grupos, 55 casos, 1 falha(s) em 19,4 ms
```

A suíte HTTP continua verde, o que era de esperar: ela não usa o dublê. O relatório, porém, não diz
"repositório falhou"; diz `[memória]`. O contrato aponta a implementação culpada, e é isso que impede
o dublê de virar ficção.

Devolva os dois arquivos ao estado anterior e confirme:

```bash
$ docker compose run --rm unidade | tail -1
10 grupos, 79 casos, 0 falha(s) em 28,1 ms

$ docker compose run --rm testes | tail -1
11 testes, 0 falha(s)
```


## O que continua sem rede

Sete buracos, nomeados. O capítulo comprou uma fronteira, não a cobertura completa do banco.

**A transação.** Cada método abre, executa e termina. Não há operação que envolva duas tabelas, então
não há `beginTransaction()`. No dia em que excluir uma pessoa também apagar seus endereços, as duas
operações precisam de uma transação, e ela pertence ao repositório, que é quem conhece as duas
tabelas. O teste do contrato precisa ganhar um caso de falha no meio, senão a atomicidade fica no
papel.

**A paginação.** `todas()` continua com `SELECT *` e sem `LIMIT`. Com dez mil pessoas, a lista carrega
dez mil objetos e o HTML cresce junto. O lugar de acrescentar `LIMIT` é o repositório, mas a assinatura
muda, porque a pergunta passa a ter parâmetros. Sem requisito, não vale inventar; com requisito, o
teste do contrato ganha um caso de página vazia, primeira e última.

**O DDL em toda visita.** `criarEsquema($pdo)` continua no caminho da requisição, como no capítulo 8.
O capítulo 9 não mexeu nisso de propósito: mover o `CREATE TABLE` para uma migração é outra decisão,
com outro teste. O repositório não é o dono do esquema; ele é o dono das consultas.

**A exceção do `UNIQUE`.** Se duas requisições passarem pela cortesia do `cpfEmUso()` ao mesmo tempo,
a segunda leva uma `PDOException` no `INSERT`, e a página vira erro 500. O repositório deixa a exceção
subir, porque traduzir para "CPF repetido" é uma decisão de resposta, não de armazenamento. O capítulo
10 tem o lugar certo para essa tradução, quando o erro precisar virar `409` ou `422` no JSON.

**O dublê só é tão bom quanto o contrato.** Um método novo na interface quebra as duas classes na
carga, o que é uma boa notícia: o PHP não deixa implementação incompleta. Mas o comportamento do
método novo só fica coberto se alguém escrever o caso. Interface garante a forma; contrato garante a
promessa.

**A injeção de SQL não tem caso próprio.** Os seis comandos usam `?` e `execute()`, e nenhum valor entra
na string. A defesa está no código, mas nenhum teste tenta um nome com aspas, ponto e vírgula e
`DROP TABLE`. O capítulo 4 explicou por que a preparação funciona; falta o caso que prova que ela está
lá. A terceira tarefa deste capítulo fecha esse buraco.

**As views.** Continuam cobertas apenas pelo HTML do Apache. A troca de array por objeto foi
observada pela suíte HTTP porque a tabela deixou de renderizar; um erro de nome de propriedade dentro
de um `if` que nunca executa continuaria invisível. Template não é regra, e teste de unidade não é
lugar de HTML.

## O que fica deste capítulo

- Repositório é uma coleção com nome de pergunta. A interface diz o que o app pergunta; a classe diz
  como o banco responde.
- A interface tem o tamanho do uso: seis métodos, seis chamadores. Método sem chamador é imposto para
  quem implementa.
- O objeto substitui o array na fronteira. `Pessoa` carrega tipo e nome; `deArray()` e `paraArray()`
  são os dois únicos pontos que conhecem o nome da coluna e o nome da propriedade.
- O repositório recebe a conexão pronta. `new PDO` continua em um arquivo só, e `abrirBanco()` continua
  com um chamador só.
- Duas implementações só valem a pena com o mesmo contrato. O dublê de memória não substitui o banco;
  ele prova que a interface não é o banco disfarçado.
- Teste de contrato roda nos dois e diz qual falhou. Sem o rótulo, uma falha no dublê parece falha do
  app.
- A suíte HTTP não mudou e continuou verde. Refatoração é isso: estrutura nova, comportamento
  observável igual.

O capítulo 10 vai atrás do que sobrou no `index.php`: o `if ($acao === ...)`, a pasta do site servida
inteira e a resposta que só sabe HTML. O controlador vai receber a coleção, como o `index.php` recebe
hoje, e a interface `Pessoas` vai ganhar um segundo consumidor de verdade, o JSON. A implementação
continua a mesma; o que muda é quem monta e quem responde.

::: maos
**Primeira tarefa.** Feche o ponto cego da ordem. Acrescente ao `tests/rodar.php` um caso que cadastra
`Zeca Prado` e depois `Ana Clara` e confere que a Ana aparece antes na página:

```php
function testeOrdemDaLista(): void
{
    preparar();
    cadastrar('Zeca Prado', '529.982.247-25');
    cadastrar('Ana Clara', '123.456.789-09');

    $lista = pagina()['corpo'];

    afirmar(
        'a lista sai em ordem de nome',
        strpos($lista, 'Ana Clara') < strpos($lista, 'Zeca Prado')
    );
}
```

Registre o caso no runner e rode. A suíte vai a 12 testes verdes. Agora troque `ORDER BY nome` por
`ORDER BY id` no repositório: a unidade e o HTTP ficam vermelhos, e o HTTP aponta o caso novo. Devolva
a consulta.

**Segunda tarefa.** Acrescente `public function quantas(): int;` à interface `Pessoas` e implemente nas
duas classes, uma com `SELECT COUNT(*)` e a outra com `count($this->pessoas)`. Não chame o método em
lugar nenhum e rode a suíte. Tudo verde, e duas classes foram editadas por um método que ninguém usa.
Esse é o custo de uma interface maior que o uso. Apague o método das três declarações.

**Terceira tarefa.** Feche o buraco da injeção. Cadastre uma pessoa chamada
`Robert'); DROP TABLE pessoas;--` e confira duas coisas: o nome aparece escapado no HTML e a lista
continua funcionando depois. Se a tabela tivesse sido derrubada, a segunda requisição responderia erro.
O caso cabe em `testeEscapamento()` e o contador HTTP sobe em um. A suíte deve continuar verde.
:::

