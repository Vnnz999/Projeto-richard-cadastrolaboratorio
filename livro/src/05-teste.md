# 5. O primeiro teste

No fim deste capítulo, o roteiro de sete passos do capítulo 4 é um comando. A suíte abre a página,
cadastra, repete CPF, erra o dígito verificador, edita, exclui e relê o banco. São dez testes, trinta e
duas requisições e menos de meio segundo, com código de saída que serve para o servidor de integração.

O `index.php` não muda. Essa é a parte da promessa que você confere sozinho: não existe cópia do
arquivo neste capítulo, e o `docker-compose.yml` aponta para o do capítulo 4.

Parece pouco. É a diferença entre refatorar e apostar.

## O que o capítulo 4 deixou na mão

O roteiro manual tinha dois defeitos. O primeiro é o óbvio: alguém precisa lembrar de rodar. O segundo
é pior: ele só vale com o banco vazio, e nada no roteiro garante isso. Rode duas vezes e o passo 1
falha; rode depois de brincar com o formulário e o passo 2 falha.

Nenhum dos dois é culpa do cadastro. São propriedades de quem testa, guardadas na memória de alguém.
Teste automatizado existe para tirar essas propriedades da cabeça e colocá-las no código.

## O único limite que o arquivo oferece

Um teste de unidade chamaria funções. Aqui não dá. `texto()` lê `$_POST` direto. `validar()` depende de
`global $pdo` para conferir CPF repetido. Não existe chamada possível a essas funções sem montar uma
requisição e uma conexão antes. O capítulo 4 apontou o `global` como o nó; este capítulo mostra a
consequência prática dele.

Sobra uma interface: o HTTP. Requisição entra, resposta sai. É uma interface ruim para teste, feita de
texto, status e HTML no meio, mas é a única que o arquivo respeita hoje e a que qualquer refatoração
precisa continuar respeitando. Quem troca a organização interna não pode trocar o que o navegador vê.

Por isso o primeiro limite deste livro não é uma classe. É a chamada HTTP. Os capítulos 6 a 9 criam
limites dentro do código; este cria o limite em volta dele e usa esse limite como régua.

::: conceito
**Ponta a ponta, de propósito.** O capítulo 2 apresentou a pirâmide de testes e chamou de saudável a
base larga de testes de unidade. Aqui a pirâmide está de cabeça para baixo, por um motivo: não há
costura para testar embaixo. Teste de ponta a ponta é caro e frágil, e esta suíte é as duas coisas. Ela
existe para que os capítulos seguintes desçam a pirâmide com segurança, transformando cada teste de
HTTP em teste de função à medida que as funções ganham uma forma de ser chamadas.
:::

## Um serviço a mais, nenhuma linha no app

O compose deste capítulo é o do capítulo 4 com o app apontando para `../cap04/app` e um serviço novo,
`testes`.

::: legenda
**`docker-compose.yml`** (32 linhas)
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
      - ../cap04/app:/var/www/html:ro
      - dados:/var/lib/cadastro
    command: sh -c "chown -R www-data:www-data /var/lib/cadastro && apache2-foreground"
    healthcheck:
      test: ["CMD", "php", "-r", "exit(@fsockopen('127.0.0.1', 80) ? 0 : 1);"]
      interval: 1s
      retries: 20

  testes:
    image: php:8.3-apache
    profiles: ["testes"]
    depends_on:
      app:
        condition: service_healthy
    environment:
      APP_URL: http://app
      DB_PATH: /var/lib/cadastro/pessoas.sqlite
    volumes:
      - ./tests:/testes:ro
      - dados:/var/lib/cadastro
    command: php /testes/rodar.php

volumes:
  dados:
```

Quatro detalhes do YAML importam. O `:ro` no volume do código diz que o app não escreve na pasta: o
SQLite já mora no volume `dados`, que os dois serviços compartilham. `profiles: ["testes"]` mantém o
serviço fora do `docker compose up -d`, que sobe só o app; o container de teste roda uma vez e sai, e
não faz sentido deixá-lo pendurado. O `healthcheck` com `fsockopen` responde se o Apache já atende, e
`depends_on` com `condition: service_healthy` espera essa resposta: `depends_on` sozinho espera o
container iniciar, o que não é a mesma coisa. E o `command` roda o runner direto, sem shell no meio.

O fluxo é o de sempre, com um comando novo:

```bash
cd livro/exemplos/cap05
docker compose up -d
docker compose run --rm testes
```

O aviso que vale para o resto do livro: a suíte apaga o banco. É o volume de estudo, não o de produção.
Se você apontar `DB_PATH` para outro arquivo, `preparar()` vai apagar justamente ele.

::: nota
**Por que não PHPUnit.** O capítulo 2 apresentou o PHPUnit como o xUnit do PHP, e ele é a escolha certa
num projeto que já tem Composer. Este exemplo não tem: o capítulo 4 fechou a porta do `composer.json`
de propósito, e o livro não abre uma dependência para testar um arquivo só. O runner daqui tem
duzentas e poucas linhas, roda com `php` puro e mostra o mecanismo que todo framework esconde: chamar,
comparar, falhar, contar e sair com código. Num projeto maior, relatório, filtro por teste e fixtures
passam a valer o download. A troca mexe no runner e nas assertivas, não no que os testes verificam.
:::

## O cliente HTTP

`file_get_contents` com contexto de stream é o cliente mais barato que o PHP oferece: sem curl, sem
extensão, sem download.

::: legenda
**`tests/http.php`** (70 linhas)
:::

```{.php .longo}
<?php

declare(strict_types=1);

/**
 * Cliente HTTP mínimo: sem curl, sem biblioteca. O PHP já sabe abrir URL.
 * Devolve o que os testes leem: status, corpo e cabeçalhos.
 *
 * @return array{status: int, corpo: string, cabecalhos: array<string, string>}
 */
function requisitar(string $url, ?array $formulario = null): array
{
    $corpo = @file_get_contents($url, false, stream_context_create([
        'http' => opcoesDoPedido($formulario),
    ]));

    if ($corpo === false) {
        throw new RuntimeException("sem resposta de $url. O serviço app está de pé?");
    }

    [$status, $cabecalhos] = analisar($http_response_header ?? []);

    return ['status' => $status, 'corpo' => $corpo, 'cabecalhos' => $cabecalhos];
}

/**
 * Redirecionamento não é seguido: o teste precisa ver o 302, não a página final.
 *
 * @return array<string, mixed>
 */
function opcoesDoPedido(?array $formulario): array
{
    $http = [
        'method' => $formulario === null ? 'GET' : 'POST',
        'follow_location' => 0,
        'ignore_errors' => true,
        'timeout' => 5,
    ];

    if ($formulario === null) {
        return $http;
    }

    $http['header'] = "Content-Type: application/x-www-form-urlencoded\r\n";
    $http['content'] = http_build_query($formulario);

    return $http;
}

/**
 * @param list<string> $linhas
 * @return array{0: int, 1: array<string, string>}
 */
function analisar(array $linhas): array
{
    $status = 0;
    $cabecalhos = [];

    foreach ($linhas as $linha) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $linha, $achado) === 1) {
            $status = (int) $achado[1];
            $cabecalhos = [];
        } elseif (str_contains($linha, ':')) {
            [$nome, $valor] = explode(':', $linha, 2);
            $cabecalhos[strtolower(trim($nome))] = trim($valor);
        }
    }

    return [$status, $cabecalhos];
}
```

Quatro opções fazem o trabalho. `follow_location => 0` impede o PHP de seguir o redirecionamento: o
teste precisa do `302` e do `Location`, não da página final, porque é esse par que forma o contrato do
Post/Redirect/Get. `ignore_errors => true` mantém o corpo em `422` e `404`, que é justamente onde estão
as mensagens conferidas. `method` e `content` montam o `POST` como o navegador monta, com
`application/x-www-form-urlencoded`. E `timeout => 5` evita o teste pendurado, que é pior que o teste
vermelho.

`analisar()` lê `$http_response_header`, variável que o PHP cria no escopo local depois de cada
`file_get_contents`, com uma linha por item recebido. O detalhe que parece bobo e não é: a cada linha
de status, o array de cabeçalhos é zerado, porque o último bloco é o que vale. Um proxy ou um `100
Continue` no caminho produziriam mais de um bloco; sem o reset, `location` poderia vir do bloco errado.

## As assertivas

Uma assertiva que devolve `false` obriga todo teste a conferir o retorno, e alguém vai esquecer. A que
lança exceção interrompe o teste na hora e leva a mensagem junto. O runner pega a exceção, marca a
falha e segue para o próximo: um erro não esconde os outros nove.

::: legenda
**`tests/assertivas.php`** (34 linhas)
:::

```php
<?php

declare(strict_types=1);

final class FalhaDeTeste extends RuntimeException
{
}

function afirmar(string $descricao, bool $condicao, string $detalhe = ''): void
{
    if ($condicao) {
        return;
    }

    throw new FalhaDeTeste($detalhe === '' ? $descricao : "$descricao\n    $detalhe");
}

function afirmarIgual(mixed $esperado, mixed $recebido, string $descricao): void
{
    $detalhe = 'esperado ' . var_export($esperado, true)
        . ', recebido ' . var_export($recebido, true);

    afirmar($descricao, $esperado === $recebido, $detalhe);
}

function afirmarContem(string $trecho, string $texto, string $descricao): void
{
    afirmar($descricao, str_contains($texto, $trecho), 'não achei: ' . $trecho);
}

function afirmarNaoContem(string $trecho, string $texto, string $descricao): void
{
    afirmar($descricao, !str_contains($texto, $trecho), 'achei o que não devia: ' . $trecho);
}
```

`afirmarIgual` compara com `===`. Não é preciosismo: `'302' === 302` é falso, e essa diferença já pegou
quem compara status como texto. `afirmarContem` e `afirmarNaoContem` cobrem o que sobra, que é quase
tudo num teste que lê HTML.

`FalhaDeTeste` é uma classe vazia de propósito. O runner pega `Throwable`, então qualquer erro serve;
nomear a falha deixa a porta aberta para separar falha de teste de defeito no runner, no dia em que
isso for útil. Hoje não é, e o código não finge que é.

## Os testes

O arquivo tem três partes: apoio, testes e runner. Os auxiliares primeiro, porque os testes são
pequenos justamente porque eles existem.

::: legenda
**`tests/rodar.php`** (parte 1: apoio)
:::

```{.php .longo}
<?php

declare(strict_types=1);

require __DIR__ . '/assertivas.php';
require __DIR__ . '/http.php';

define('URL', rtrim(getenv('APP_URL') ?: 'http://localhost:8080', '/'));
define('BANCO', getenv('DB_PATH') ?: '/var/lib/cadastro/pessoas.sqlite');

// ------------------------------------------------------------------ apoio
function pagina(string $caminho = 'index.php', ?array $formulario = null): array
{
    return requisitar(URL . '/' . $caminho, $formulario);
}

/**
 * O teste é dono da sua condição inicial: banco vazio, lista vazia.
 * Roda antes de cada teste, para que a ordem não importe.
 */
function preparar(): void
{
    foreach (glob(BANCO . '*') ?: [] as $arquivo) {
        unlink($arquivo);
    }

    $inicio = pagina();

    afirmarIgual(200, $inicio['status'], 'a página inicial responde');
    afirmarIgual(0, linhasDaLista($inicio['corpo']), 'o banco começa sem ninguém');
}

function cadastrar(
    string $nome,
    string $cpf,
    string $rg = '12.345.678-9',
    string $genitora = 'Ana da Silva',
): array {
    return pagina('index.php?acao=salvar', [
        'id' => '0',
        'nome' => $nome,
        'cpf' => $cpf,
        'rg' => $rg,
        'nome_genitora' => $genitora,
    ]);
}

function atualizar(int $id, string $nome, string $cpf): array
{
    return pagina('index.php?acao=atualizar', [
        'id' => (string) $id,
        'nome' => $nome,
        'cpf' => $cpf,
        'rg' => '12.345.678-9',
        'nome_genitora' => 'Ana da Silva',
    ]);
}

function linhasDaLista(string $html): int
{
    return substr_count($html, '?acao=editar&amp;id=');
}
```

`pagina()` é o único lugar que monta URL. `preparar()` apaga o banco e confere que a lista está vazia;
se o app não responde, o teste falha aqui, com mensagem clara, em vez de falhar no meio de uma
asserção de HTML. `cadastrar()` e `atualizar()` preenchem o formulário como o navegador preenche, com
os quatro campos. `linhasDaLista()` conta pessoas na tabela sem parser de HTML: cada linha tem um link
`?acao=editar&amp;id=`.

O `*` no `glob` do `preparar()` cobre o `pessoas.sqlite` e qualquer arquivo auxiliar que o SQLite deixe
na pasta. Apagar o arquivo, e não as linhas, garante que a tabela também nasce do zero: o `CREATE TABLE
IF NOT EXISTS` roda na primeira requisição seguinte, como no capítulo 4.

::: legenda
**`tests/rodar.php`** (parte 2: os dez testes)
:::

```{.php .longo}
// ------------------------------------------------------------------ testes
function testeListaVazia(): void
{
    preparar();

    $resposta = pagina();

    afirmarContem(
        'Nenhuma pessoa cadastrada.',
        $resposta['corpo'],
        'avisa que a lista está vazia'
    );
    afirmarNaoContem('<table', $resposta['corpo'], 'não desenha tabela sem gente');
}

function testeCadastro(): void
{
    preparar();

    $resposta = cadastrar('Maria da Silva', '111.444.777-35');

    afirmarIgual(302, $resposta['status'], 'cadastro redireciona');
    afirmarIgual(
        'index.php?msg=criado',
        $resposta['cabecalhos']['location'] ?? '',
        'redireciona com a mensagem'
    );

    $lista = pagina('index.php?msg=criado')['corpo'];
    afirmarContem('Pessoa cadastrada.', $lista, 'mostra o aviso');
    afirmarContem('Maria da Silva', $lista, 'mostra a linha da Maria');
    afirmarContem('value=""', $lista, 'devolve o formulário limpo');
    afirmarIgual(1, linhasDaLista($lista), 'a lista tem uma linha');
}

function testeCpfRepetido(): void
{
    preparar();
    cadastrar('Maria da Silva', '111.444.777-35');

    foreach (['111.444.777-35', '11144477735'] as $cpf) {
        $resposta = cadastrar('Outra Pessoa', $cpf);

        afirmarIgual(422, $resposta['status'], "recusa o CPF repetido ($cpf)");
        afirmarContem(
            'Já existe uma pessoa cadastrada com este CPF.',
            $resposta['corpo'],
            'explica o erro no campo'
        );
        afirmarContem('value="Outra Pessoa"', $resposta['corpo'], 'preserva o nome digitado');
    }
}

function testeCpfInvalido(): void
{
    preparar();

    $resposta = cadastrar('Maria da Silva', '111.444.777-36');

    afirmarIgual(422, $resposta['status'], 'recusa CPF com dígito errado');
    afirmarContem('O CPF informado é inválido.', $resposta['corpo'], 'explica o motivo');
    afirmarIgual(0, linhasDaLista($resposta['corpo']), 'não grava nada');
}

function testeNormalizacaoDeEspacos(): void
{
    preparar();

    cadastrar('  Maria   da  Silva  ', '111.444.777-35');

    $lista = pagina()['corpo'];
    afirmarContem('<td>Maria da Silva</td>', $lista, 'cola os espaços repetidos');
}

function testeEdicao(): void
{
    preparar();
    cadastrar('Maria da Silva', '111.444.777-35');

    $formulario = pagina('index.php?acao=editar&id=1')['corpo'];
    afirmarContem('value="Maria da Silva"', $formulario, 'abre o formulário preenchido');
    afirmarContem('Salvar alterações', $formulario, 'troca o rótulo do botão');

    $resposta = atualizar(1, 'Maria da Silva Santos', '111.444.777-35');
    afirmarIgual(302, $resposta['status'], 'atualização redireciona');

    $lista = pagina('index.php?msg=editado')['corpo'];
    afirmarContem('Dados atualizados.', $lista, 'mostra o aviso');
    afirmarContem('Maria da Silva Santos', $lista, 'mostra o nome novo');
    afirmarIgual(1, linhasDaLista($lista), 'continua com uma linha só');
}

function testeEdicaoNaoAfetaOutraPessoa(): void
{
    preparar();
    cadastrar('Maria da Silva', '111.444.777-35');
    cadastrar('João Souza', '529.982.247-25');

    atualizar(2, 'João Souza Lima', '529.982.247-25');

    $lista = pagina()['corpo'];
    afirmarContem('Maria da Silva', $lista, 'a primeira pessoa fica intacta');
    afirmarContem('João Souza Lima', $lista, 'a segunda é que muda');
}

function testeExclusao(): void
{
    preparar();
    cadastrar('Maria da Silva', '111.444.777-35');

    $resposta = pagina('index.php?acao=excluir', ['id' => '1']);
    afirmarIgual(302, $resposta['status'], 'exclusão redireciona');

    $lista = pagina('index.php?msg=excluido')['corpo'];
    afirmarContem('Pessoa removida.', $lista, 'mostra o aviso');
    afirmarContem('Nenhuma pessoa cadastrada.', $lista, 'a lista volta a ficar vazia');
}

function testeIdInexistente(): void
{
    preparar();

    $resposta = pagina('index.php?acao=editar&id=999');

    afirmarIgual(404, $resposta['status'], 'id que não existe responde 404');
    afirmarContem('Pessoa não encontrada.', $resposta['corpo'], 'explica o erro');
}

function testePersistencia(): void
{
    preparar();
    cadastrar('Maria da Silva', '111.444.777-35');

    $banco = new PDO('sqlite:' . BANCO, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);

    afirmarIgual(
        1,
        (int) $banco->query('SELECT COUNT(*) FROM pessoas')->fetchColumn(),
        'a pessoa foi para o arquivo'
    );
    afirmarIgual(
        '11144477735',
        (string) $banco->query('SELECT cpf FROM pessoas')->fetchColumn(),
        'o CPF é gravado sem máscara'
    );
}
```

`testeCadastro` confere três coisas de uma vez: o status, o destino do redirecionamento e o estado da
página seguinte. Se alguém trocar o `Location`, o teste acusa; se o formulário voltar preenchido,
também.

`testeCpfRepetido` roda o mesmo caso duas vezes, com máscara e sem. É a normalização do capítulo 4
virando teste. Uma implementação que compare strings cruas passa na primeira volta e falha na segunda.

`testeNormalizacaoDeEspacos` registra um comportamento que a tabela do capítulo 4 nem menciona:
`  Maria   da  Silva  ` é gravado como `Maria da Silva`. Não é requisito nem bug; é o que o código faz,
e agora está escrito. Teste de caracterização serve para isso: ele fotografa o presente, inclusive o
que ninguém especificou.

`testePersistencia` não reinicia o container. Ele abre o mesmo arquivo SQLite por fora e lê a linha.
Container não reinicia a si mesmo sem acesso ao socket do Docker, e dar esse acesso ao teste seria pior
que o problema. Ler o arquivo prova o que interessa: o dado saiu da memória do processo. O `docker
compose restart` do roteiro manual continua valendo como conferência ocasional.

::: legenda
**`tests/rodar.php`** (parte 3: o runner)
:::

```php
// ------------------------------------------------------------------ runner
$testes = [
    'lista vazia' => 'testeListaVazia',
    'cadastro' => 'testeCadastro',
    'cpf repetido' => 'testeCpfRepetido',
    'cpf inválido' => 'testeCpfInvalido',
    'normalização de espaços' => 'testeNormalizacaoDeEspacos',
    'edição' => 'testeEdicao',
    'edição não afeta outra pessoa' => 'testeEdicaoNaoAfetaOutraPessoa',
    'exclusão' => 'testeExclusao',
    'id inexistente' => 'testeIdInexistente',
    'persistência' => 'testePersistencia',
];

$falhas = 0;

foreach ($testes as $nome => $funcao) {
    try {
        $funcao();
        echo "ok    $nome\n";
    } catch (Throwable $erro) {
        $falhas++;
        echo "FALHA $nome\n      "
            . str_replace("\n", "\n      ", $erro->getMessage()) . "\n";
    }
}

echo "\n" . count($testes) . ' testes, ' . $falhas . " falha(s)\n";
exit($falhas === 0 ? 0 : 1);
```

O runner é um `foreach` com `try/catch`. Cada teste chama `preparar()` antes de montar o próprio estado,
então a ordem do array não muda o resultado. O `exit` no fim é o que faz o comando devolver 1 quando
algo falha, e é por isso que `echo $?` funciona e o servidor de integração reprova o commit.

A saída, num banco recém-criado:

```bash
$ docker compose run --rm testes
 Container cap05-app-1  Running
 Container cap05-app-1  Waiting
 Container cap05-app-1  Healthy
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

10 testes, 0 falha(s)
$ echo $?
0
```

Uma linha por teste, nome curto. A saída cabe na tela e o diff de dois logs fica legível. O `Waiting` e
o `Healthy` são o `depends_on` funcionando: o container de teste só começa depois que o Apache responde.

## A primeira execução falha

O arquivo impresso já tem `preparar()`. O primeiro desenho não tinha, e a estreia da suíte, num banco
que guardava a Maria do teste manual, foi esta:

```bash
$ docker compose run --rm testes
FALHA lista vazia
      avisa que a lista está vazia
          não achei: Nenhuma pessoa cadastrada.
FALHA cadastro
      cadastro redireciona
          esperado 302, recebido 422
ok    cpf repetido
FALHA cpf inválido
      não grava nada
          esperado 0, recebido 1
...
10 testes, 5 falha(s)
```

Repare no `ok cpf repetido`. Ele passou porque o banco já tinha uma Maria com aquele CPF, não porque o
código recusou a duplicata do jeito certo. Dos cinco verdes daquela execução, três passaram por
acidente. Teste verde em banco sujo é pior que teste vermelho: ele mente com convicção.

A correção é a primeira função do apoio, `preparar()`, chamada no começo de cada teste. A posição
importa. No começo do arquivo, o décimo teste dependeria do que o nono deixou; no começo de cada teste,
a ordem deixa de importar e você pode rodar um teste sozinho.

O comando `docker compose down -v` resolveria o mesmo problema. Ele exige que alguém lembre de
digitá-lo, e no dia em que esquecer, o teste mente. Condição inicial é responsabilidade do teste, não
do operador.

::: armadilha
**Teste que nunca falhou.** O capítulo 2 já disse que teste nascido verde não prova nada. A primeira
execução deste capítulo foi vermelha por acidente, e isso não basta. Quebre o código de propósito, rode
a suíte, veja o teste que deveria pegar o defeito falhar e conserte. Um teste que você nunca viu
falhar é uma linha de código com boa reputação.
:::

## O que cada teste compra

| Teste | O que afirma | Defeito que pega |
| --- | --- | --- |
| lista vazia | 200, aviso de lista vazia e nenhuma tabela | lista que quebra quando o banco está vazio |
| cadastro | 302, `Location` e formulário limpo na volta | redirecionamento trocado ou formulário sujo |
| normalização de espaços | `Maria   da  Silva` vira `Maria da Silva` | normalização silenciosamente removida |
| cpf repetido | 422 nas duas formas do CPF, com o nome preservado | comparação que só funciona com máscara |
| cpf inválido | 422, mensagem e nada gravado | dígito verificador afrouxado |
| edição | formulário preenchido, 302, nome novo, uma linha | edição que duplica ou que não salva |
| edição não afeta outra pessoa | a primeira pessoa fica intacta | `WHERE` apontando para a linha errada |
| exclusão | 302, aviso e lista vazia | exclusão que não exclui |
| id inexistente | 404 com mensagem | 404 virando erro de servidor |
| persistência | uma linha no arquivo, CPF sem máscara | dado só na memória, CPF gravado com máscara |

O teste de exclusão não confere a confirmação do navegador: `confirm()` é JavaScript, e este runner não
roda navegador. Ele confere o que o servidor garante, que é o `POST` apagando, redirecionando e a lista
voltando vazia. Saber o que ficou de fora é parte do trabalho.

## O teste que uma pessoa só não pega

A terceira tarefa do capítulo 4 pedia para quebrar o `WHERE` do `UPDATE`. Feito o estrago numa cópia, a
suíte responde assim:

```bash
$ docker compose run --rm testes
ok    lista vazia
ok    cadastro
ok    cpf repetido
ok    cpf inválido
ok    normalização de espaços
ok    edição
FALHA edição não afeta outra pessoa
      a segunda é que muda
          não achei: João Souza Lima
ok    exclusão
ok    id inexistente
ok    persistência

10 testes, 1 falha(s)
```

Nove verdes e uma falha. O teste `edição` editou a única pessoa do banco e não viu problema, porque com
uma pessoa só a linha errada e a linha certa são a mesma. Quem pegou foi o teste com duas pessoas, e
pegou pelo efeito, não pela causa: o nome novo não apareceu na lista.

A causa, naquele caso, foi o banco. Gravar o CPF do João na linha da Maria viola o `UNIQUE`, e a
requisição morre com erro no meio do HTML. O teste não sabe disso; ele só sabe que a tela não mostra o
que devia. Teste de ponta a ponta aponta o sintoma, e o diagnóstico continua sendo seu.

A lição maior é sobre a forma do teste. Dez testes que editam a mesma pessoa passariam com o `WHERE`
quebrado. Um teste com duas pessoas pegou. Contar testes não mede proteção; o que mede é a variedade de
situações que eles montam.

## O que o HTTP não alcança

A suíte tem quatro buracos conhecidos, e nenhum é descuido.

- **O HTML.** Qualquer mudança de markup quebra uma asserção. É o preço de testar pela interface, e é
  também o contrato que os capítulos 6 a 10 precisam manter: quando o template sair do `index.php`,
  estas dez linhas verdes são a prova de que o usuário não viu diferença.
- **Os ramos internos.** `cpfValido()` tem uma dezena de casos de borda. Testar todos por HTTP custa
  uma requisição e um banco limpo para cada; um teste de unidade custa microssegundos e nenhum banco.
  É o capítulo 7.
- **A infraestrutura.** O teste não sabe se o app está lento ou se o volume encheu. Ele vê resultado,
  não causa.
- **A cobertura fina.** `normalizarEspacos()` com tabulação, `e()` com aspas: nada disso aparece na
  tela, então nada disso é testado aqui.

## O que fica deste capítulo

- O primeiro limite é o HTTP. É a única interface que o monólito respeita hoje, e a que a refatoração
  precisa preservar.
- Cada teste monta o próprio estado. `preparar()` no começo do teste, não do arquivo.
- Teste verde em estado sujo mente. A condição inicial é da suíte, não de quem digita o comando.
- Contagem não é proteção. O teste com duas pessoas pegou o que o teste com uma não pegou.
- Asserção sobre texto visível é contrato. Os capítulos seguintes vão mexer no código e precisam
  manter estas dez linhas verdes.
- Teste de ponta a ponta custa: cada verificação é uma requisição, e a suíte inteira depende do app no
  ar.

O capítulo 6 começa o corte. O primeiro pedaço a sair do `index.php` é o HTML, que é o que menos sabe
sobre regra de negócio e o que mais atrapalha na leitura. Os testes não mudam de comportamento. Se
mudarem, a view foi longe demais.

::: maos
**Primeira tarefa.** Numa cópia de `exemplos/cap04/app/index.php`, troque o `?` do `WHERE` do `UPDATE`
por `1` e passe só os quatro campos no `execute`. Rode a suíte: dez testes, uma falha, e a falha é a do
teste com duas pessoas. Abra a tela e edite a segunda: você vê o erro do `UNIQUE` no meio do HTML. O
teste viu o sintoma; o navegador mostra a causa.

**Segunda tarefa.** Acrescente um teste para RG vazio: `422`, mensagem "O RG é obrigatório." e nenhuma
linha na lista. Ele deve passar de primeira, e você não precisou abrir o navegador.

**Terceira tarefa.** Troque a mensagem `Pessoa cadastrada.` por `Cadastro realizado.` no `index.php` e
rode a suíte. Um teste falha, e o nome dele diz onde olhar. Reverta. Esse é o custo de amarrar teste a
texto: toda mudança de texto passa por um teste. É também o benefício: ninguém muda o texto sem saber.
:::

