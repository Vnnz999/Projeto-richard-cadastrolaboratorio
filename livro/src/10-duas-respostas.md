# 10. Duas respostas para o mesmo cadastro

O capítulo 9 tirou o SQL do fluxo da página. O `index.php` ficou com 90 linhas, todas legíveis, e
passou a perguntar em português: `$pessoas->todas()`, `$pessoas->porId()`. O que sobrou ali não é
banco, é HTTP: um `if` sobre `$acao`, um `header()` no meio do caminho, um `exit` logo depois, e três
`echo` que montam a página.

Três dívidas vencidas neste capítulo estavam anotadas. O capítulo 4 listou "ações num `if/elseif`, com
`header()` no meio", e a coluna do capítulo dizia 10. O capítulo 6 anotou que o `if ($acao === ...)`
sairia aqui e que a pasta do site servida inteira viraria `public/`, com um único arquivo de entrada.
O capítulo 9 fechou a lista com duas promessas: a interface `Pessoas` ganharia "um segundo consumidor
de verdade, o JSON", e o controlador novo poderia ser testado com `PessoasEmMemoria`, "sem Apache e
sem SQLite".

Este é o capítulo. No fim, o `public/index.php` tem 14 linhas. O site tem um controlador de 128, a API
tem outro de 109, e as rotas são uma tabela de dez linhas. O `index.php` de 90 linhas não existe mais.

A suíte de unidade passa de 79 para 139 casos, em 15 grupos. A suíte HTTP passa de 11 para 27 testes:
os onze do site, dois novos sobre o que uma URL alcança, e 14 sobre a API. Onze testes antigos mudaram
de endereço, nenhum mudou de promessa. A conta está na seção "O que os testes mudaram".

## A página que respondia por tudo

No fim do capítulo 9, o `index.php` tinha três blocos, e cada um sabia de um assunto diferente:

| Bloco | O que ele faz | O que ele sabe |
| --- | --- | --- |
| 1. banco | abre o PDO, cria o esquema, monta `PessoasNoBanco` | caminho do arquivo, SQLite |
| 2. ações | lê `$_GET['acao']` e decide entre excluir, salvar, atualizar e editar | método HTTP, formulário, validação, redirecionamento |
| 3. apresentação | chama `visao()` duas vezes e imprime | HTML, ordem dos pedaços da página |

: Os três blocos do `index.php` no capítulo 9. {.inteira}

O bloco 2 é o problema deste capítulo. Ele decide pelo nome da ação, em sequência, e as ações terminam
de dois jeitos: `header('Location: ...')` com `exit`, ou `http_response_code(422)` e o template com os
erros. Quem quiser responder JSON precisa copiar o bloco inteiro e trocar o fim. Duas cópias da regra
são o começo de duas verdades.

Havia também um defeito de endereço, que o capítulo 6 mostrou pela ponta dos templates. O Apache servia
a pasta inteira do app. Medido agora, no `cap09`:

```bash
$ curl -s -o /dev/null -w '%{http_code}\n' http://localhost:8090/pessoas.php
200

$ curl -s http://localhost:8090/views/tabela.php | head -2
<br />
<b>Warning</b>:  Undefined variable $dados in <b>/var/www/html/views/tabela.php</b> on line <b>1</b><br />
```

`pessoas.php` responde 200 e não imprime nada, porque o arquivo só declara classes. Nenhum dado vaza,
mas o mapa do código está publicado. `views/tabela.php` entrega o caminho do arquivo no HTML, como o
capítulo 6 previu. Consertar isso com `.htaccess` seria remendo. O conserto é a raiz do site deixar de
ser a pasta do código.

## O pedido e a resposta viram objetos

A primeira providência é tirar o HTTP de dentro do fluxo. Duas classes fazem isso, uma para cada ponta.
Nenhuma delas conhece pessoas, banco ou HTML.

`Requisicao` guarda o que chegou e é o único arquivo do app que toca em superglobal:

::: legenda
**`app/http.php`** (linhas 14 a 45: a entrada)
:::

```php
final class Requisicao
{
    /**
     * @param array<string, string> $consulta
     * @param array<string, mixed>  $formulario
     * @param array<string, string> $cabecalhos
     */
    public function __construct(
        private readonly string $metodo,
        private readonly string $caminho,
        private readonly array $consulta = [],
        private readonly array $formulario = [],
        private readonly array $cabecalhos = [],
        private readonly string $corpo = '',
    ) {
    }

    /** Lê a requisição do Apache. É o único ponto do app que toca em superglobal. */
    public static function deGlobais(): self
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $caminho = (string) (parse_url($uri, PHP_URL_PATH) ?: '/');

        return new self(
            (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            $caminho,
            $_GET,
            $_POST,
            self::cabecalhosDe($_SERVER),
            (string) file_get_contents('php://input'),
        );
    }

    // ... consulta(), campo(), formulario(), cabecalho(), json() e dadosJson()
}
```

O trecho esconde os acessores e os dois métodos de corpo, que aparecem logo abaixo. O construtor é
público por um motivo prático: um teste monta a requisição que quiser, com o método, o corpo e os
cabeçalhos que quiser, sem Apache e sem socket. `deGlobais()` é só a fábrica que lê o mundo real. Quem
testa não precisa dela.

A classe também traduz o corpo. Duas funções, duas recusas diferentes:

::: legenda
**`app/http.php`** (linhas 82 a 121: o corpo em JSON)
:::

```{.php .longo}
    /**
     * O corpo como array, para quem já sabe que veio JSON.
     *
     * @return array<string, mixed>
     */
    public function json(): array
    {
        if (trim($this->corpo) === '') {
            return [];
        }

        try {
            $dados = json_decode($this->corpo, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new ErroHttp(400, 'invalid_json', 'O corpo da requisição não é um JSON válido.');
        }

        return is_array($dados) ? $dados : [];
    }

    /**
     * O corpo como array, recusando quem não anunciou JSON.
     *
     * @return array<string, mixed>
     */
    public function dadosJson(): array
    {
        $tipo = (string) $this->cabecalho('content-type');

        if (!str_contains($tipo, 'application/json')) {
            throw new ErroHttp(
                415,
                'unsupported_media_type',
                'Envie o corpo com Content-Type: application/json.',
            );
        }

        return $this->json();
    }
```

`json()` responde 400 quando o texto não é JSON. `dadosJson()` responde 415 antes disso, quando o
cliente nem disse que estava mandando JSON. As duas recusas são erros de pedido, não de dados, e por
isso não são 422.

`Resposta` guarda o que vai sair. Ela não escreve nada: quem escreve é `emitir()`, e só ela chama
`http_response_code()` e `header()` em todo o projeto.

::: legenda
**`app/http.php`** (linhas 146 a 200: a saída)
:::

```{.php .longo}
final class Resposta
{
    /** @param array<string, string> $cabecalhos */
    private function __construct(
        public readonly int $status,
        public readonly string $corpo = '',
        public readonly array $cabecalhos = [],
    ) {
    }

    public static function html(string $corpo, int $status = 200): self
    {
        return new self($status, $corpo, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    /** @param array<string, mixed> $dados */
    public static function json(array $dados, int $status = 200, array $cabecalhos = []): self
    {
        $corpo = json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return new self(
            $status,
            $corpo === false ? '' : $corpo,
            ['Content-Type' => 'application/json; charset=utf-8'] + $cabecalhos,
        );
    }

    /** 204 não tem corpo, e é por isso que ele existe. */
    public static function vazio(int $status = 204): self
    {
        return new self($status);
    }

    public static function redirecionar(string $para, int $status = 302): self
    {
        return new self($status, '', ['Location' => $para]);
    }

    /** @param array<string, string> $cabecalhos */
    public function com(array $cabecalhos): self
    {
        return new self($this->status, $this->corpo, $this->cabecalhos + $cabecalhos);
    }

    public function emitir(): void
    {
        http_response_code($this->status);

        foreach ($this->cabecalhos as $nome => $valor) {
            header($nome . ': ' . $valor);
        }

        echo $this->corpo;
    }
}
```


Quatro detalhes.

**O construtor é privado.** Só as quatro fábricas criam resposta, e cada uma diz o que a resposta é:
`html()`, `json()`, `vazio()`, `redirecionar()`. Não existe `new Resposta(200, '', [])` espalhado pelo
código com a combinação errada de cabeçalhos.

**`vazio()` não tem corpo nem `Content-Type`.** Um 204 com corpo é contradição, e um 204 anunciando
JSON faz o cliente esperar JSON. A fábrica decide isso uma vez:

```bash
$ curl -s -i -X DELETE http://localhost:8080/api/pessoas/1
HTTP/1.1 204 No Content
Date: Sat, 21 Nov 2026 22:24:55 GMT
Server: Apache/2.4.68 (Debian)
X-Powered-By: PHP/8.3.35
```

Nenhuma linha `Content-Type`, e nenhum corpo depois da linha em branco.

**`com()` devolve cópia, não muda a resposta.** É o mesmo raciocínio das propriedades `readonly` da
`Pessoa`: uma resposta que já saiu de um método não muda de ideia no meio da emissão. O `+` preserva os
cabeçalhos existentes quando há colisão de nome, e é assim que o `Allow` do 405 chega sem apagar o
`Content-Type`.

**`emitir()` é o único lugar com `header()`.** Vale conferir:

```bash
$ grep -rn 'header(' app/ public/ | grep -v '^app/http.php'
```

O comando não imprime nada. Nem `site.php`, nem `api.php`, nem `servidor.php` escrevem na saída. Eles
devolvem; a borda emite.

## Rota é dado, não código

O bloco 2 do `index.php` era uma cadeia de `if`. Aqui ele vira uma tabela: método, padrão e ação. A
tabela não é código de decisão; é configuração que o roteador percorre.

::: conceito
**Front controller.** Em vez de um arquivo por página, o site tem um único arquivo que recebe todos os
pedidos e decide qual código responde. O Apache entrega tudo a ele, e a decisão mora na aplicação, não
na árvore de diretórios. O ganho imediato é ter um lugar para a composição e um lugar para o erro. O
ganho de longo prazo é poder mudar o formato da URL sem mover arquivo.
:::

O roteador é pequeno e não conhece HTTP além do que a `Requisicao` já traduziu:

::: legenda
**`app/rotas.php`** (linhas 40 a 108: o despacho)
:::

```{.php .longo}
final class Roteador
{
    // get(), post(), put(), delete() e adicionar() ficam acima.
    /** @return list<string> os métodos aceitos no caminho, para o cabeçalho Allow */
    public function despachar(Requisicao $requisicao): Resposta
    {
        $permitidos = [];

        foreach ($this->rotas as $rota) {
            $parametros = $this->casar($rota['padrao'], $requisicao->caminho());

            if ($parametros === null) {
                continue;
            }

            if ($rota['metodo'] !== $requisicao->metodo()) {
                $permitidos[] = $rota['metodo'];
                continue;
            }

            return ($rota['acao'])($requisicao, $parametros);
        }

        if ($permitidos !== []) {
            throw new MetodoNaoPermitido(array_values(array_unique($permitidos)));
        }

        throw new ErroHttp(404, 'route_not_found', 'Rota não encontrada.');
    }

    /**
     * Compara um padrão com o caminho e devolve os parâmetros, ou null.
     *
     * @return array<string, string>|null
     */
    private function casar(string $padrao, string $caminho): ?array
    {
        $esperados = explode('/', trim($padrao, '/'));
        $recebidos = explode('/', trim($caminho, '/'));

        if (count($esperados) !== count($recebidos)) {
            return null;
        }

        $parametros = [];

        foreach ($esperados as $indice => $esperado) {
            $recebido = $recebidos[$indice];

            if (preg_match('/^\{([a-z_][a-z0-9_]*)\}$/', $esperado, $achado) === 1) {
                if ($recebido === '') {
                    return null;
                }

                $parametros[$achado[1]] = $recebido;
                continue;
            }

            if ($esperado !== $recebido) {
                return null;
            }
        }

        return $parametros;
    }
}
```

Três decisões que valem leitura.

**O caminho é comparado em segmentos, não com `str_starts_with`.** `/pessoas/7/x` tem três segmentos e
o padrão `/pessoas/{id}` tem dois, então a rota não casa. Um prefixo casaria, e o `x` sumiria sem aviso.
Segmento a segmento, o que sobra é recusado.

**O 405 carrega os métodos aceitos.** Se o caminho existe mas o método não, o roteador junta os métodos
das rotas que casaram e lança `MetodoNaoPermitido`. A exceção leva a lista, e `traduzir()` transforma a
lista no cabeçalho `Allow`. É a diferença entre "não existe" e "existe, mas não assim".

**O 404 diz o código, não o caminho.** A mensagem é fixa. Devolver o caminho recebido no corpo é
refletir entrada do cliente na saída, e reflexão é matéria-prima de injeção. O cliente já sabe o que
pediu; ele precisa saber o que aconteceu.


Com as rotas registradas, a tabela fica assim:

::: legenda
**`app/servidor.php`** (linhas 24 a 57: a tabela de rotas)
:::

```{.php .longo}
/** Uma linha por endereço. Nenhum `if` sobre ação, nenhum método em string. */
function registrarRotas(Roteador $roteador, ControladorSite $site, ControladorApi $api): void
{
    $roteador->get('/', static fn (Requisicao $requisicao): Resposta => $site->lista($requisicao));
    $roteador->get(
        '/editar/{id}',
        static fn (Requisicao $requisicao, array $parametros): Resposta
            => $site->formulario((int) $parametros['id']),
    );
    $roteador->post('/salvar', static fn (Requisicao $requisicao): Resposta => $site->salvar($requisicao));
    $roteador->post(
        '/atualizar',
        static fn (Requisicao $requisicao): Resposta => $site->atualizar($requisicao),
    );
    $roteador->post('/excluir', static fn (Requisicao $requisicao): Resposta => $site->excluir($requisicao));

    $roteador->get('/api/pessoas', static fn (): Resposta => $api->listar());
    $roteador->post('/api/pessoas', static fn (Requisicao $requisicao): Resposta => $api->criar($requisicao));
    $roteador->get(
        '/api/pessoas/{id}',
        static fn (Requisicao $requisicao, array $parametros): Resposta
            => $api->ver((int) $parametros['id']),
    );
    $roteador->put(
        '/api/pessoas/{id}',
        static fn (Requisicao $requisicao, array $parametros): Resposta
            => $api->atualizar($requisicao, (int) $parametros['id']),
    );
    $roteador->delete(
        '/api/pessoas/{id}',
        static fn (Requisicao $requisicao, array $parametros): Resposta
            => $api->remover((int) $parametros['id']),
    );
}
```

A conversão para inteiro acontece na closure da rota, não no controlador. `$parametros['id']` é string
porque veio da URL; o `(int)` é a fronteira, e ela fica uma vez, no lugar onde a URL vira chamada. O
controlador recebe `int` e não precisa desconfiar do tipo.

As cinco rotas do site e as cinco da API compartilham o roteador e os controladores, mas não o prefixo.
`/` é HTML; `/api/pessoas` é JSON. O prefixo não é decoração: `servidor.php` o usa para saber em que
formato devolver erro antes mesmo de a rota ser encontrada.

E o `if` sobre ação? Saiu. A prova é um `grep`:

```bash
$ grep -rn 'if ($acao' app/ public/
```

Nenhuma linha. A decisão que antes era uma cadeia de `if` virou dez entradas de tabela.

::: principio
**O · Open/Closed.** Bertrand Meyer formulou o princípio em 1988: uma entidade deve estar aberta para
extensão e fechada para modificação. Robert C. Martin deu a ele a forma que interessa aqui (1996): para
acrescentar comportamento, não se edita o código que já funciona.

A dor estava no `if/elseif` do capítulo 9. Cada ação nova era uma comparação nova no mesmo bloco, e
responder JSON exigiria copiar o bloco inteiro e trocar o fim. A tabela de rotas fecha o bloco: uma rota
nova é uma entrada nova, e as dez anteriores não mudam de linha. O `FallbackResource` faz o mesmo pelo
lado do Apache, porque um caminho novo deixa de exigir um arquivo novo.

O que o princípio **não** exige: plugin, registro dinâmico, `eval` ou configuração em arquivo externo.
Uma tabela de dez entradas e um laço resolvem. E extensão que ninguém pediu não se constrói: o capítulo
11 lista as que ficaram de fora.
:::

## Aplicando o O, passo a passo

A letra é a mais citada e a mais mal aplicada. O método tem seis passos, e o último é o que separa
extensão de patternite.

**1. Ache a decisão que se repete.** O comando procura a cadeia no arquivo do capítulo 9:

```bash
$ cd exemplos/cap09 && grep -n 'if (\$acao' app/index.php
27:if ($acao === 'excluir') {
34:if ($acao === 'salvar' || $acao === 'atualizar') {
48:        if ($acao === 'salvar') {
64:if ($acao === 'editar' && $erros === []) {
```

Quatro comparações no mesmo bloco, uma delas aninhada dentro de outra. O sintoma não é o número de `if`.
É que cada ação nova pede uma linha nova no mesmo lugar, e quem escreve a linha nova precisa ler as
antigas para saber onde encaixar.

**2. Separe "qual endereço" de "o que fazer".** A cadeia mistura duas decisões: descobrir o que o
pedido quer, e executar o que ele quer. A primeira é uma decisão de mapa, e mapa é dado. A segunda é o
corpo da ação, e corpo de ação é código do controlador. Enquanto as duas moram na mesma sequência de
`if`, estender o mapa obriga a editar o corpo.

**3. Transforme a cadeia em dado.** A comparação vira uma chamada de registro:

```php
// antes, no index.php do capítulo 9
if ($acao === 'excluir') {
    $pessoas->excluir((int) ($_POST['id'] ?? 0));

    header('Location: index.php?msg=excluido');
    exit;
}

// depois, na tabela de rotas
$roteador->post('/excluir', static fn (Requisicao $requisicao): Resposta => $site->excluir($requisicao));
```

A linha nova não decide nada. Ela declara três coisas: o método, o padrão do caminho e a ação. Quem
decide é `despachar()`, que já estava escrito e não muda quando a tabela cresce.

**4. Defina o que é "fechado" com um número.** "Fechado para modificação" soa abstrato até virar
contagem. A tabela do capítulo tem dez entradas:

```bash
$ cd exemplos/cap10 && grep -c '\$roteador->\(get\|post\|put\|delete\)' app/servidor.php
10
```

Acrescente uma rota de endereços e rode de novo: onze. As dez linhas anteriores continuam idênticas, e
`despachar()` também. Esse é o critério operacional do O: a extensão número onze não editou a um. Se
acrescentar uma rota exigir mexer no laço de despacho, a abstração vazou.

**5. Feche também o lado do servidor.** De um lado havia a decisão na aplicação; do outro, o Apache
entregando arquivos por caminho. `FallbackResource` fecha o segundo: qualquer caminho que não seja
arquivo vai para o mesmo `index.php`. Um endereço novo deixa de exigir um arquivo novo. As duas pontas
precisam fechar, senão o formato da URL continua preso à árvore de diretórios.

**6. Nomeie a demanda antes de abrir a extensão.** Antes de criar um ponto de extensão, responda: qual
pedido de hoje vai usá-lo? Se a resposta é "um que talvez apareça", o ponto de extensão é dívida
disfarçada de projeto. Plugin, registro dinâmico, `eval` e arquivo de configuração de rotas existem nas
listas de padrões, e nenhum deles se paga com dez rotas. O capítulo 11 nomeia as extensões que ficaram
de fora e o gatilho de cada uma.

O resumo do capítulo é esta tabela:

| Pedido | Capítulo 9 | Capítulo 10 |
| --- | --- | --- |
| nova ação no site | ramo novo no bloco 2, com `header()` e `exit` | uma linha em `registrarRotas()` |
| nova rota na API | copiar o bloco inteiro e trocar o fim | uma linha em `registrarRotas()` |
| novo formato de erro | `http_response_code()` em cada ação, mensagem em cada template | `traduzir()` e `classificar()` |
| caminho novo no site | criar arquivo, depender do docroot | `FallbackResource`, nenhum arquivo novo |

: O mesmo pedido, antes e depois do capítulo 10. {.inteira}

O que o O **não** promete: que acrescentar rota não dá trabalho. Dá: alguém escreve a closure e o método
do controlador. A promessa é mais estreita e mais útil: as linhas que já funcionavam não são tocadas.

## A pasta que o Apache serve

Mudar o roteamento não resolve o docroot. O site continua sendo a pasta inteira se o Apache continuar
apontando para ela. A estrutura muda, e o `app/` sai de baixo do `public/`:

```{.diagrama}
cap09/                          cap10/
├── app/                        ├── app/          (código, sem URL)
│   ├── index.php               │   ├── servidor.php
│   ├── pessoas.php             │   ├── site.php
│   ├── views/                  │   ├── api.php
│   └── visao.php               │   ├── rotas.php
├── tests/                      │   ├── http.php
└── docker-compose.yml          │   ├── erros.php
                                │   └── views/
                                ├── public/       (a raiz)
                                │   └── index.php
                                ├── conf/vhost.conf
                                └── tests/
```

A raiz é decisão do Apache, e por isso ela se escreve no vhost. O arquivo substitui o
`000-default.conf` que a imagem traz:

::: legenda
**`conf/vhost.conf`** (19 linhas)
:::

```apache
<VirtualHost *:80>
    ServerName localhost
    DocumentRoot /var/www/html/public

    <Directory /var/www/html/public>
        Options -Indexes -MultiViews
        AllowOverride None
        Require all granted
        DirectoryIndex index.php
        FallbackResource /index.php
    </Directory>

    ErrorLog ${APACHE_LOG_DIR}/error.log
    CustomLog ${APACHE_LOG_DIR}/access.log combined
</VirtualHost>
```

`FallbackResource` é uma diretiva do `mod_dir`, que já vem ligado. Ela responde com `/index.php` a todo
caminho que não corresponde a um arquivo real, e é isso que faz `/editar/7` chegar ao roteador sem
`.htaccess` e sem `RewriteRule`. Um arquivo que existe é servido direto pelo Apache, e é por isso que o
`FallbackResource` não engole CSS nem imagem.

::: armadilha
**Duas tentativas antes do vhost.** A primeira foi definir `APACHE_DOCUMENT_ROOT` e esperar que o
entrypoint da imagem trocasse o `DocumentRoot`. A configuração continuou em `/var/www/html`, e
`/pessoas.php` seguiu respondendo 200 enquanto `/api/pessoas` dava 404. A segunda foi montar só `app/`
no container: o `public/` é irmão dele, não filho, e o Apache reclamou no log com
`DocumentRoot [/var/www/html/public] does not exist`, devolvendo 404 em tudo. Duas lições: o atalho da
variável depende da versão da imagem, e o volume precisa espelhar o projeto inteiro. O vhost explícito
não tem mistério e não muda entre versões.
:::

Com a raiz em `public/`, os três endereços que respondiam 200 no capítulo 6 e 9 passam a responder 404:

```bash
$ curl -s -o /dev/null -w '%{http_code}\n' http://localhost:8080/pessoas.php
404

$ curl -s -o /dev/null -w '%{http_code}\n' http://localhost:8080/views/tabela.php
404

$ curl -s -o /dev/null -w '%{http_code}\n' http://localhost:8080/banco.php
404
```

O conserto não é esconder arquivo por arquivo. É não ter arquivo nenhum fora da raiz que precise ser
escondido. O banco continua onde o capítulo 8 o colocou: `DB_PATH` aponta para `/var/lib/cadastro`, um
volume, e não para o lado do código.


## O controlador do site

O site tem cinco páginas e cinco métodos. Cada método recebe o que precisa, pergunta à coleção e
devolve uma `Resposta`:

| Método | Rota | Devolve |
| --- | --- | --- |
| `lista()` | `GET /` | 200 com o formulário e a tabela |
| `formulario()` | `GET /editar/{id}` | 200 com o formulário preenchido, ou 404 |
| `salvar()` | `POST /salvar` | 302 para `/?msg=criado`, ou 422 com os erros |
| `atualizar()` | `POST /atualizar` | 302 para `/?msg=editado`, ou 422 |
| `excluir()` | `POST /excluir` | 302 para `/?msg=excluido` |

: As cinco ações do site, agora como rotas. {.inteira}

Nenhum deles imprime, chama `header()` ou dá `exit`. O `exit` que encerrava o cadastro no capítulo 9
desapareceu: quem encerra é o fim do script, depois de `emitir()`.

Salvar e atualizar compartilham o caminho, como compartilhavam no `index.php`. A diferença é que agora
o compartilhamento tem nome:

::: legenda
**`app/site.php`** (linhas 68 a 112: gravar e desenhar a página)
:::

```{.php .longo}
final class ControladorSite
{
    // lista(), formulario(), salvar(), atualizar() e excluir() ficam acima.
    private function gravar(Requisicao $requisicao, int $id, string $aviso): Resposta
    {
        $valores = [
            'id' => $id,
            'nome' => $requisicao->campo('nome'),
            'cpf' => $requisicao->campo('cpf'),
            'rg' => $requisicao->campo('rg'),
            'nome_genitora' => $requisicao->campo('nome_genitora'),
        ];

        [$dados, $erros] = validar($valores, $id, $this->pessoas->cpfEmUso(...));

        if ($erros !== []) {
            return $this->pagina($dados, $erros, '', 422);
        }

        $pessoa = Pessoa::deArray($dados);

        if ($id === 0) {
            $this->pessoas->inserir($pessoa);
        } else {
            $this->pessoas->atualizar($pessoa);
        }

        return Resposta::redirecionar('/?msg=' . $aviso);
    }

    /**
     * A página inteira: formulário, lista e os recados do topo.
     *
     * @param array<string, mixed>  $valores
     * @param array<string, string> $erros
     */
    private function pagina(
        array $valores,
        array $erros,
        string $aviso = '',
        int $status = 200,
    ): Resposta {
        $formulario = visao('formulario', [
            'valores' => $valores,
            'erros' => $erros,
            'editando' => (int) $valores['id'] > 0,
        ]);

        $corpo = visao('layout', [
            'titulo' => 'Cadastro de pessoas',
            'aviso' => $aviso,
            'erro' => $erros['geral'] ?? '',
            'conteudo' => $formulario . visao('tabela', ['pessoas' => $this->pessoas->todas()]),
        ]);

        return Resposta::html($corpo, $status);
    }
}
```

O controlador do site não sabe o que é `PDO`, não lê `$_POST` e não sabe o endereço de nada. Ele recebe
uma `Requisicao` com os campos já extraídos e uma `Pessoas` que responde perguntas. É a mesma disciplina
do capítulo 7, aplicada uma camada acima.

Os templates mudaram em três linhas, todas de endereço:

```diff
-<form method="post" action="index.php?acao=<?= $dados['editando'] ? 'atualizar' : 'salvar' ?>">
+<form method="post" action="<?= $dados['editando'] ? '/atualizar' : '/salvar' ?>">

-                    <a href="index.php?acao=editar&amp;id=<?= $pessoa->id ?>">
+                    <a href="/editar/<?= $pessoa->id ?>">

-                    <form method="post" action="index.php?acao=excluir"
+                    <form method="post" action="/excluir"
```

Nenhuma linha de HTML estrutural, nenhum campo novo, nenhum texto diferente. O formulário e a tabela
continuam os mesmos objetos e os mesmos arrays que o capítulo 9 deixou.


## O mesmo cadastro em JSON

A segunda resposta é a API. Ela usa a mesma coleção, a mesma validação e as mesmas regras; muda o
formato da saída e o vocabulário do HTTP.

Antes de escrever o controlador, uma promessa do capítulo 9 precisou ser paga. Lá, `inserir()` devolvia
`void`, e a nota dizia: "se o capítulo 10 precisar do id para montar um cabeçalho `Location`, a interface
muda". Precisou:

```diff
-    public function inserir(Pessoa $pessoa): void;
+    public function inserir(Pessoa $pessoa): Pessoa;
```

A implementação de banco pergunta o id ao PDO e devolve a pessoa completa:

```diff
         $consulta->execute([
             $pessoa->nome,
             $pessoa->cpf,
             $pessoa->rg,
             $pessoa->nomeGenitora,
         ]);
+
+        return new Pessoa(
+            (int) $this->pdo->lastInsertId(),
+            $pessoa->nome,
+            $pessoa->cpf,
+            $pessoa->rg,
+            $pessoa->nomeGenitora,
+        );
     }
```

O dublê faz o mesmo com o contador que já tinha:

```diff
-    public function inserir(Pessoa $pessoa): void
+    public function inserir(Pessoa $pessoa): Pessoa
     {
         $id = $this->proximoId++;
-        $this->pessoas[$id] = new Pessoa(
+        $gravada = new Pessoa(
             $id,
             $pessoa->nome,
             $pessoa->cpf,
             $pessoa->rg,
             $pessoa->nomeGenitora,
         );
+
+        $this->pessoas[$id] = $gravada;
+
+        return $gravada;
     }
```

O contrato do capítulo 9 ganhou três asserções e passou de 12 para 15 casos por implementação, 30 no
relatório. Elas fixam a promessa nova: `inserir` devolve `Pessoa`, com o id que o banco criou, e a
pessoa está na coleção. Sem isso, o `Location` do 201 seria um palpite.

O controlador da API tem cinco métodos, um por rota. Nenhum deles monta HTML, lê superglobal ou escreve
cabeçalho:

::: legenda
**`app/api.php`** (linhas 39 a 108: criar, atualizar, remover e validar)
:::

```{.php .longo}
final class ControladorApi
{
    // listar() e ver() ficam acima; os dois só leem.
    /** POST /api/pessoas : 201 com o recurso novo e o endereço dele. */
    public function criar(Requisicao $requisicao): Resposta
    {
        $pessoa = $this->pessoas->inserir($this->validada($requisicao->dadosJson(), 0));

        return Resposta::json(
            [['data' => $pessoa->paraArray()],
            201,
            ['Location' => '/api/pessoas/' . $pessoa->id],
        );
    }

    /** PUT /api/pessoas/{id} */
    public function atualizar(Requisicao $requisicao, int $id): Resposta
    {
        $this->encontrar($id);
        $pessoa = $this->validada($requisicao->dadosJson(), $id);
        $this->pessoas->atualizar($pessoa);

        return Resposta::json([['data' => $pessoa->paraArray()]);
    }

    /** DELETE /api/pessoas/{id} : 204, sem corpo. */
    public function remover(int $id): Resposta
    {
        $this->encontrar($id);
        $this->pessoas->excluir($id);

        return Resposta::vazio();
    }

    private function encontrar(int $id): Pessoa
    {
        $pessoa = $this->pessoas->porId($id);

        if ($pessoa === null) {
            throw new ErroHttp(404, 'not_found', 'Pessoa não encontrada.');
        }

        return $pessoa;
    }

    /**
     * Valida o corpo e devolve a pessoa pronta. Erro vira 422 com os campos.
     *
     * @param array<string, mixed> $dados
     */
    private function validada(array $dados, int $id): Pessoa
    {
        $campos = [
            'id' => $id,
            'nome' => $this->texto($dados['nome'] ?? ''),
            'cpf' => $this->texto($dados['cpf'] ?? ''),
            'rg' => $this->texto($dados['rg'] ?? ''),
            'nome_genitora' => $this->texto($dados['nome_genitora'] ?? ''),
        ];

        [$limpos, $erros] = validar($campos, $id, $this->pessoas->cpfEmUso(...));

        if ($erros !== []) {
            throw new ErroHttp(422, 'validation_error', 'Existem campos inválidos na requisição.', $erros);
        }

        return Pessoa::deArray($limpos);
    }

    /** JSON aceita número, texto e null. Array e objeto não são texto. */
    private function texto(mixed $valor): string
    {
        return is_scalar($valor) ? trim((string) $valor) : '';
    }
}
```

Quatro detalhes.

**A validação é a mesma função do site.** `validar()` recebe o array, o id e a callable de CPF em uso, e
devolve dados limpos e erros por campo. A regra não foi copiada; foi chamada. Se amanhã o RG passar a
exigir dígito verificador, muda em um lugar e as duas respostas acompanham.

**`texto()` protege o `validar()` de JSON criativo.** Um cliente pode mandar `{"nome": ["Maria"]}`.
`(string)` em array vira `"Array"` com aviso; `is_scalar()` devolve string vazia, e a resposta é 422 com
"O nome é obrigatório", não um erro 500 com warning no log.

**O 422 leva os campos.** `ErroHttp` carrega o array de erros que `validar()` já produzia, e `traduzir()`
o coloca em `error.fields`. O cliente recebe o mesmo mapa que o formulário HTML recebe, campo por campo:

```bash
$ curl -s -X POST http://localhost:8080/api/pessoas \
    -H 'Content-Type: application/json' \
    -d '{"nome":"Maria da Silva","cpf":"111.444.777-36","rg":"MG-1234","nome_genitora":"Ana Lima"}'
{"error":{"code":"validation_error","message":"Existem campos inválidos na requisição.","fields":{"cpf":"O CPF informado é inválido."}}}
```

**`encontrar()` existe porque `atualizar()` e `excluir()` não avisam.** A interface devolve `void` nos
dois; um `UPDATE` que não atinge linha nenhuma termina em silêncio. Para responder 404 em vez de 200, o
controlador pergunta antes com `porId()`. É uma leitura a mais por pedido, e uma corrida possível: se a
pessoa sumir entre a pergunta e o `UPDATE`, a resposta mente por milissegundos. O capítulo 11 guarda
esse caso.

Com a rota registrada, o cadastro pela API devolve o recurso e o endereço dele:

```bash
$ curl -s -i -X POST http://localhost:8080/api/pessoas \
    -H 'Content-Type: application/json' \
    -d '{"nome":"Maria da Silva","cpf":"111.444.777-35","rg":"MG-1234","nome_genitora":"Ana Lima"}'
HTTP/1.1 201 Created
Date: Sat, 21 Nov 2026 22:24:44 GMT
Server: Apache/2.4.68 (Debian)
X-Powered-By: PHP/8.3.35
Location: /api/pessoas/1
Content-Length: 104
Content-Type: application/json; charset=utf-8

{"data":{"id":1,"nome":"Maria da Silva","cpf":"11144477735","rg":"MG-1234","nome_genitora":"Ana Lima"}}
```

O `Location` é o que o 201 promete: o endereço do que acabou de nascer. O corpo repete o recurso para
quem não quiser fazer a segunda viagem, e o CPF sai sem máscara porque é assim que ele é gravado. O
`GET /api/pessoas/1` devolve o mesmo objeto, dentro de `data`.


O resto do vocabulário HTTP do capítulo cabe numa tabela:

| Status | Quando a API usa | Corpo | Cabeçalho extra |
| --- | --- | --- | --- |
| 200 | `GET` e `PUT` que deram certo | recurso em `data` | `Content-Type` |
| 201 | `POST` que criou | recurso em `data` | `Location` |
| 204 | `DELETE` que deu certo | nenhum | nenhum |
| 400 | corpo que não é JSON | `error` | |
| 404 | id ausente ou rota desconhecida | `error` | |
| 405 | caminho existe, método não | `error` | `Allow` |
| 409 | CPF que o banco recusou | `error` + `fields` | |
| 415 | `Content-Type` que não é JSON | `error` | |
| 422 | campos inválidos | `error` + `fields` | |
| 500 | exceção que ninguém previu | `error` genérico | |

: Os status que a API devolve, e o que cada um carrega. {.inteira}

O site continua com 200, 302, 404 e 422, porque formulário não cria recurso nem apaga com `DELETE`. A
API usa a tabela inteira porque fala com programas, e programa não lê a página para descobrir o que
aconteceu. Ele lê o status.

Três recusas, medidas:

```bash
$ curl -s -X PATCH http://localhost:8080/api/pessoas -i | grep -E 'HTTP/|Allow'
HTTP/1.1 405 Method Not Allowed
Allow: GET, POST

$ curl -s -X POST http://localhost:8080/api/pessoas -H 'Content-Type: text/plain' -d '{}'
{"error":{"code":"unsupported_media_type","message":"Envie o corpo com Content-Type: application/json."}}

$ curl -s http://localhost:8080/api/pessoas/99
{"error":{"code":"not_found","message":"Pessoa não encontrada."}}
```

::: conceito
**Status é parte do contrato, não enfeite.** Um cliente de API decide o que fazer pelo número: 201
significa "guardei e você pode buscar no `Location`"; 422 significa "não tentei guardar, leia os
campos"; 409 significa "tentei guardar e o banco recusou". Devolver 200 para tudo empurra essa decisão
para o corpo, e cada cliente inventa uma regra diferente. O número é a única parte da resposta que
todo mundo lê igual.
:::

## O S volta, agora com dois donos de verdade

O capítulo 6 separou a tela da regra. Aqui aparece o segundo par de donos: quem consome HTML e quem
consome JSON. Os dois querem o mesmo cadastro, e terminam a resposta de formas diferentes.

**1. Conte os donos, outra vez.** O pedido de quem usa o site é "a página". O de quem usa a API é "o
recurso". Não são o mesmo cliente, não mudam na mesma reunião e não compartilham teste de aceitação. Dois
donos, com o mesmo critério do capítulo 6: cada um pode pedir mudança sozinho.

**2. Dê um arquivo a cada um.** `ControladorSite` tem 128 linhas e sabe HTML, formulário e
redirecionamento. `ControladorApi` tem 109 e sabe JSON, `Location` e status. Nenhum dos dois imprime,
chama `header()`, lê superglobal ou dá `exit`: os dois devolvem uma `Resposta`, e quem escreve na saída é
`emitir()`.

**3. Deixe num dono só o que os dois usam.** A regra, o repositório e o HTTP têm um arquivo cada:
`validacao.php`, `pessoas.php`, `http.php`. A validação não foi copiada para a API; foi chamada. O
`validar()` do capítulo 7 chega aqui com o `diff` vazio, e um RG que passe a exigir dígito verificador
muda uma vez para as duas respostas.

**4. Verifique pela pergunta de cada arquivo.** Um arquivo com dois donos responde duas perguntas. Nesta
tabela, cada um responde uma:

| Arquivo | A pergunta que ele responde | O que ele não sabe |
| --- | --- | --- |
| `http.php` | o que chegou, e como sair | pessoas, regra, HTML |
| `site.php` | como o site responde | SQL, JSON, superglobal |
| `api.php` | como a API responde | SQL, HTML, superglobal |
| `erros.php` | como um erro vira resposta | qual ação falhou |
| `rotas.php` | qual ação responde a este caminho | o que a ação faz |

: As perguntas de cada arquivo do capítulo 10. {.inteira}

**5. Confira os vazamentos com um comando.** Dois `grep` respondem se a separação é real:

```bash
$ cd exemplos/cap10
$ grep -rn '_GET\|_POST\|_SERVER' app/
app/http.php:34:        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
app/http.php:38:            (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
app/http.php:40:            $_GET,
app/http.php:41:            $_POST,
app/http.php:42:            self::cabecalhosDe($_SERVER),
app/api.php:9: * não sabe HTML, não chama header() e não lê $_POST: recebe Requisicao, monta
```

Cinco linhas em `http.php` e um comentário em `api.php` dizendo que ele não lê nada disso. O segundo
`grep` procura `header(`: aparece uma vez, dentro de `Resposta::emitir()`, e as outras duas ocorrências
são comentários avisando que ninguém mais chama.

**6. Prove que os dois rodam sem Apache.** A suíte de unidade vai a 139 casos em 15 grupos, e os dois
controladores são testados com `PessoasEmMemoria`. A separação não é desenho no papel: é o que permite
perguntar "qual status a API devolve para CPF repetido" sem subir servidor, sem banco e sem socket.

Sobra uma decisão que os dois donos compartilham: o formato do erro. Ela ganha um arquivo na seção
seguinte.

## O erro em um lugar só

O site tinha um erro em três lugares: `http_response_code(422)` no meio das ações, a mensagem no
template, e a página 404 do Apache para o resto. A API teria mais. Aqui existe uma função que decide o
formato, e controladores que só dizem o que aconteceu:

::: legenda
**`app/erros.php`** (linhas 47 a 90: traduzir e classificar)
:::

```{.php .longo}
function traduzir(Throwable $erro, bool $paraApi): Resposta
{
    [$status, $codigo, $mensagem, $campos] = classificar($erro);

    if ($paraApi) {
        $corpo = ['error' => ['code' => $codigo, 'message' => $mensagem]];

        if ($campos !== []) {
            $corpo['error']['fields'] = $campos;
        }

        $resposta = Resposta::json($corpo, $status);
    } else {
        $resposta = Resposta::html(paginaDeErro($status, $mensagem, $campos), $status);
    }

    if ($erro instanceof MetodoNaoPermitido) {
        $resposta = $resposta->com(['Allow' => implode(', ', $erro->permitidos)]);
    }

    return $resposta;
}

/**
 * @return array{0: int, 1: string, 2: string, 3: array<string, string>}
 */
function classificar(Throwable $erro): array
{
    if ($erro instanceof ErroHttp) {
        return [$erro->status, $erro->codigo, $erro->getMessage(), $erro->campos];
    }

    if ($erro instanceof PDOException && (string) $erro->getCode() === '23000') {
        return [409, 'cpf_conflict', 'Já existe uma pessoa cadastrada com este CPF.', [
            'cpf' => 'Já existe uma pessoa cadastrada com este CPF.',
        ]];
    }

    error_log('[cadastro] ' . $erro::class . ': ' . $erro->getMessage());

    return [500, 'internal_error', 'Erro interno do servidor.', []];
}
```

Quatro decisões.

**O controlador não monta erro.** Ele lança `new ErroHttp(404, 'not_found', '...')`. A
mensagem é para humano; o código é para programa; o status é para o cliente. Quem transforma isso em
JSON ou HTML é `traduzir()`, uma vez.

**O formato segue o prefixo, não o `Accept`.** `/api/*` responde JSON; o resto responde HTML. Negociação
de conteúdo de verdade leria `Accept`, teria `Vary` e mais casos de teste. O prefixo resolve o caso do
livro e é previsível: o cliente que quer JSON pede em `/api`.

**`PDOException` com código 23000 vira 409.** É a restrição `UNIQUE` do banco falando. O capítulo 9 já
tinha antecipado: a checagem de CPF em uso é cortesia, e entre a checagem e o `INSERT` cabe outra
requisição. Quando a corrida acontece, o banco recusa, e o app traduz a recusa em 409 com o mesmo campo
que a validação usaria. O teste unitário cobre a tradução com uma `PDOException` montada à mão; o teste
HTTP não consegue provocar a corrida, e isso está na lista do que continua sem rede.

**O 500 não conta a história.** `error_log()` guarda a classe e a mensagem; o cliente recebe "Erro
interno do servidor". Detalhe de exceção na resposta é presente para quem procura falha, e o capítulo 3
já tinha avisado que mensagem de erro também é saída.

O HTML do erro é uma view pequena, `views/erro.php`, com título, mensagem e a lista de campos. Ela
existe para que o 404 do site não seja a página cinza do Apache:

```bash
$ curl -s http://localhost:8080/editar/999 | grep -E '<h1>|<p>'
<h1>Erro 404</h1>
<p>Pessoa não encontrada.</p>
<p><a href="/">Voltar para o cadastro</a></p>
```


## A composição, em um arquivo

Falta o lugar onde as peças se encontram. No capítulo 8 ele era o `index.php`; no 9, o mesmo arquivo
menos o SQL. Agora é uma função, e o arquivo que o Apache executa é uma linha de cada coisa:

::: legenda
**`public/index.php`** (14 linhas)
:::

```php
<?php

declare(strict_types=1);

/**
 * O único arquivo que o Apache executa.
 *
 * A raiz do site é esta pasta. Todo o resto mora um nível acima, fora do
 * alcance de uma URL: código, views, testes e o próprio banco.
 */

require __DIR__ . '/../app/servidor.php';

responder(Requisicao::deGlobais())->emitir();
```

Três linhas de código: incluir, responder, emitir. Nada mais. A ordem é a mesma do livro inteiro:
entrada, decisão, saída.

Do outro lado, `responder()` faz a composição e trata o erro:

::: legenda
**`app/servidor.php`** (linhas 59 a 76: do pedido à resposta)
:::

```php
/** Do pedido à resposta. O único lugar que conhece banco, controladores e erro. */
function responder(Requisicao $requisicao): Resposta
{
    $caminho = $requisicao->caminho();
    $paraApi = $caminho === '/api' || str_starts_with($caminho, '/api/');

    try {
        $pdo = abrirBanco();
        criarEsquema($pdo);
        $pessoas = new PessoasNoBanco($pdo);

        $roteador = new Roteador();
        registrarRotas($roteador, new ControladorSite($pessoas), new ControladorApi($pessoas));

        return $roteador->despachar($requisicao);
    } catch (Throwable $erro) {
        return traduzir($erro, $paraApi);
    }
}
```

A linha que interessa é uma só:

```php
registrarRotas($roteador, new ControladorSite($pessoas), new ControladorApi($pessoas));
```

`$pessoas` é o mesmo objeto nos dois controladores. O site pede `todas()`, a API pede `todas()` e
`inserir()`, e as duas respostas saem do mesmo lugar. A interface ganhou o segundo consumidor que o
capítulo 9 prometeu, e não precisou de método novo para isso: o único método que mudou, `inserir()`,
mudou porque o `Location` precisava do id, não porque o JSON precisava de algo diferente.

O `try` cobre o arquivo inteiro, inclusive a abertura do banco. Um `PDOException` na conexão vira 500
com log, não página branca. E o formato do erro é decidido antes do `try`, pelo caminho: um 404 em
`/api/qualquer` sai em JSON mesmo que a rota não exista e o roteador nunca tenha sido consultado.


## O que os testes mudaram

A suíte HTTP tinha 11 testes e um cliente de 70 linhas que só sabia `GET` e formulário. A API precisa de
`PUT`, `DELETE`, corpo JSON e cabeçalhos. O cliente cresceu para 85 linhas:

::: legenda
**`tests/http.php`** (linhas 8 a 44: o pedido)
:::

```{.php .longo}
/**
 * Cliente HTTP mínimo: sem curl, sem biblioteca. O PHP já sabe abrir URL.
 *
 * Agora o pedido é método, corpo e cabeçalhos, porque a API usa PUT, DELETE
 * e corpo JSON. Devolve o que os testes leem: status, corpo e cabeçalhos.
 *
 * @param array<string, string> $cabecalhos
 * @return array{status: int, corpo: string, cabecalhos: array<string, string>}
 */
function requisitar(
    string $url,
    string $metodo = 'GET',
    ?string $corpo = null,
    array $cabecalhos = [],
): array {
    $resposta = @file_get_contents($url, false, stream_context_create([
        'http' => opcoesDoPedido($metodo, $corpo, $cabecalhos),
    ]));

    if ($resposta === false) {
        throw new RuntimeException("sem resposta de $url. O serviço app está de pé?");
    }

    [$status, $recebidos] = analisar($http_response_header ?? []);

    return ['status' => $status, 'corpo' => $resposta, 'cabecalhos' => $recebidos];
}
```

O resto do arquivo é `opcoesDoPedido()`, que monta o contexto do `file_get_contents`, e `analisar()`, que
lê as linhas de resposta. As duas funções já existiam; mudaram para aceitar método, corpo e cabeçalhos.
Nenhuma biblioteca nova entrou.

No `rodar.php`, dois ajudantes traduzem a intenção do teste:

```php
/** Uma página do site: GET sem corpo, ou POST de formulário. */
function pagina(string $caminho = '/', ?array $formulario = null): array

/** Um pedido à API, com corpo JSON por padrão, como um cliente de verdade. */
function api(string $metodo, string $caminho, ?array $dados = null, array $cabecalhos = []): array
```

`pagina()` continua sabendo de formulário; `api()` só sabe de JSON. Um teste que manda formulário para
a API é explícito, e é assim que o 415 é verificado.

Onze testes do site mudaram de endereço. A tabela é a mudança de contrato que o capítulo assume:

| Antes | Depois | O que muda |
| --- | --- | --- |
| `index.php` | `/` | nada |
| `index.php?msg=criado` | `/?msg=criado` | nada |
| `index.php?acao=salvar` | `POST /salvar` | ação vira rota |
| `index.php?acao=atualizar` | `POST /atualizar` | ação vira rota |
| `index.php?acao=excluir` | `POST /excluir` | ação vira rota |
| `index.php?acao=editar&id=7` | `GET /editar/7` | id vira segmento |

: Os endereços do site, antes e depois. {.inteira}

As asserções continuam as mesmas: status, mensagem, linha na tabela, campo preservado. O que mudou foi
o endereço, e o teste que verifica o `Location` mudou junto. É a diferença entre refatoração e mudança
de API: refatoração não muda o que o cliente vê; esta muda, de propósito, e o teste acompanha.

A suíte HTTP passou de 11 para 27 testes. Os 11 antigos, 2 novos sobre a raiz e 14 sobre a API:

```bash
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
ok    rota inexistente do site
ok    código fora da raiz
ok    api: lista vazia
ok    api: cadastro
ok    api: cpf inválido
ok    api: cpf repetido
ok    api: json quebrado
ok    api: tipo não suportado
ok    api: ver
ok    api: ver inexistente
ok    api: atualizar
ok    api: atualizar inexistente
ok    api: remover
ok    api: remover inexistente
ok    api: método não permitido
ok    api: rota inexistente

27 testes, 0 falha(s)
```

Os dois testes de endereço são novos porque o defeito era de endereço. `rota inexistente do site` fixa
que caminho desconhecido responde 404 em HTML. `código fora da raiz` percorre `/banco.php`,
`/pessoas.php` e `/views/layout.php` e exige 404 nos três, depois confirma que a API continua de pé.
Sem esse teste, alguém "conserta" o vhost um dia e o código volta a ter URL sem ninguém notar.


### A suíte de unidade

A unidade passou de 79 para 139 casos, em 15 grupos. Cinco grupos são novos, e o `repositório` cresceu
de 24 para 30 por causa das três asserções novas do contrato:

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
ok    pessoa (4 casos)
ok    repositório (30 casos)
ok    resposta (9 casos)
ok    roteador (7 casos)
ok    erros (10 casos)
ok    api (16 casos)
ok    site (12 casos)

15 grupos, 139 casos, 0 falha(s) em 36,2 ms
```

Três execuções seguidas deram 34,6, 36,2 e 57,8 ms. O capítulo 9 media 25 a 42 ms para 79 casos. A
diferença é a borda HTTP, que agora tem teste sem rede:

| Grupo | Casos | O que ele fixa |
| --- | --- | --- |
| `resposta` | 9 | as quatro fábricas, o 204 sem corpo nem tipo, `com()` sem perder cabeçalho |
| `roteador` | 7 | `{id}` como parâmetro, barra no fim, 404 em caminho longo, 405 com a lista |
| `erros` | 10 | erro em JSON e em HTML, campos opcionais, `Allow`, `UNIQUE` virando 409 |
| `api` | 16 | 201 com `Location`, 422 com campos, 415, 400, 404 em ver e remover, 204 |
| `site` | 12 | 302 nos três formulários, 422 com o formulário preenchido, 404 na edição |

: Os cinco grupos novos da suíte de unidade. {.inteira}

O grupo `api` é a promessa do capítulo 9 cumprida. O controlador depende de `Pessoas`, então o teste
usa o dublê:

```php
$pessoas = new PessoasEmMemoria();
$api = new ControladorApi($pessoas);
```

Dezesseis asserções depois, está provado que o controlador responde 201 com `Location`, 422 com o campo
`cpf` e 404 sem recurso, tudo sem Apache, sem SQLite e sem socket. O `PessoasEmMemoria` nasceu no
capítulo 9 para provar o contrato do repositório; agora trabalha nos dois lados.

O grupo `site` faz o mesmo com o controlador do site. Ele não substitui os testes HTTP, porque não vê
status na rede nem cabeçalho de verdade, mas roda em microssegundos e aponta a linha. A divisão é a
mesma do capítulo 7: unidade pergunta "a decisão está certa?"; HTTP pergunta "o pedido inteiro
funciona?".


## A prova

Três mutações, cada uma atacando uma promessa de um jeito diferente.

A primeira tira o `Location` do 201, trocando o nome do cabeçalho:

```bash
$ sed -i "s/'Location' =>/'X-Lugar' =>/" app/api.php
$ docker compose run --rm unidade
...
FALHA api
      Location com o id novo
          esperado '/api/pessoas/1', recebido ''

15 grupos, 123 casos, 1 falha(s) em 31,8 ms
```

A suíte HTTP também vê, e pelo mesmo motivo:

```bash
$ docker compose run --rm testes
...
FALHA api: cadastro
      Location aponta para o recurso novo
          esperado '/api/pessoas/1', recebido ''
...
27 testes, 1 falha(s)
```

A segunda troca o 422 por 400. É o erro de status mais comum de quem trata validação como "erro
genérico":

```bash
$ sed -i "s/new ErroHttp(422, 'validation_error'/new ErroHttp(400, 'validation_error'/" app/api.php
$ docker compose run --rm unidade
FALHA api
      CPF inválido responde 422
          esperado array (
        0 => 422,
        1 => 'validation_error',
      ), recebido array (
        0 => 400,
        1 => 'validation_error',
      )
```

Na rede, duas falhas, porque dois testes dependem do número:

```bash
$ docker compose run --rm testes
...
FALHA api: cpf inválido
      CPF inválido responde 422
          esperado 422, recebido 400
FALHA api: cpf repetido
      CPF repetido responde 422
          esperado 422, recebido 400
...
27 testes, 2 falha(s)
```

A terceira ataca o 405. Sem o ramo que junta os métodos permitidos, um `PATCH` em `/api/pessoas` vira
"rota não encontrada":

```bash
$ sed -i 's/if ($permitidos !== \[\]) {/if (false) {/' app/rotas.php
$ docker compose run --rm unidade
...
FALHA roteador
      método errado responde 405
          esperado 405, recebido 404
...
15 grupos, 132 casos, 1 falha(s) em 51,4 ms

$ docker compose run --rm testes
...
FALHA api: método não permitido
      método não registrado responde 405
          esperado 405, recebido 404
...
27 testes, 1 falha(s)
```

As três mutações param em grupos diferentes: `api`, `api`, `roteador`. O relatório diz onde, e o caso
diz o quê. É a mesma propriedade que o capítulo 9 construiu com o rótulo `[memória]`: o teste aponta a
peça, não só o sintoma.

Repare também no total de casos quando um grupo falha: 123 em vez de 139, 132 em vez de 139. O runner
só soma os casos de um grupo que terminou. Um número menor no relatório é sinal de que alguma coisa
parou no meio, não de que o teste encolheu.

Devolva os arquivos e confirme:

```bash
$ docker compose run --rm unidade | tail -1
15 grupos, 139 casos, 0 falha(s) em 34,6 ms

$ docker compose run --rm testes | tail -1
27 testes, 0 falha(s)
```


## O que continua sem rede

Sete buracos, nomeados. O capítulo entregou uma borda HTTP testável, não uma API completa.

**Não há CORS.** O cliente mora no mesmo Apache, então o navegador não pergunta nada. No dia em que a
tela for servida de outro domínio ou de outra porta, o preflight `OPTIONS` vai bater no roteador, que
não tem essa rota, e o navegador vai bloquear a resposta. O capítulo 3 explicou o mecanismo; a
configuração ficou fora, porque o livro não tem segundo domínio.

**Não há autenticação nem autorização.** Quem alcança a porta cria, edita e apaga. `POST /api/pessoas`
não pergunta quem está chamando, e o site não tem login. Para um cadastro de exercício, tudo bem; para
qualquer coisa exposta, é o primeiro item da lista.

**`GET /api/pessoas` devolve tudo.** Não há `page`, `limit` nem ordenação por parâmetro. O `meta.total`
conta o que veio, não o que existe. Com dez pessoas, irrelevante; com dez mil, o cliente recebe um
arquivo.

**A corrida do CPF tem tradução, mas não teste HTTP.** O 409 existe e a unidade cobre a tradução de uma
`PDOException` montada à mão. Provocar a corrida de verdade exigiria duas requisições simultâneas
disputando o `INSERT`, e isso é teste de concorrência, não de unidade.

**`encontrar()` antes de `atualizar()` pode mentir.** Se a pessoa for removida entre o `porId()` e o
`UPDATE`, a API responde 200 para uma atualização que não aconteceu. Fechar a janela exigiria `UPDATE`
que devolve linhas afetadas, e a interface não tem isso. O capítulo 11 trata desse tipo de decisão.

**O site e a API divergem no silêncio.** A API responde 404 ao editar id ausente; o site responde 302 e
volta para a lista, porque `atualizar()` do repositório não avisa nada. O comportamento do site é o
mesmo do capítulo 9, preservado de propósito. A diferença está anotada, não escondida.

**Nada de cache, `ETag` ou `PATCH`.** Não há `OPTIONS` respondendo, não há `Last-Modified`, e `PUT` exige
o corpo inteiro. Um cliente que quer trocar só o RG usa `PUT` com os quatro campos, ou não troca.

::: nota
**`X-Powered-By`.** As respostas acima contam a versão do PHP em um cabeçalho. Desligar é
`expose_php = Off` no `php.ini`, não código. Ficou fora da lista porque não é estrutura; é configuração,
e é a primeira linha de qualquer checklist de implantação.
:::

## O que fica deste capítulo

O capítulo 9 tirou o banco do fluxo. Este tirou o HTTP.

O `index.php` de 90 linhas virou um `public/index.php` de 14, que inclui, responde e emite. O `if` sobre
ação virou uma tabela de dez rotas. O `header()` e o `exit` saíram do caminho das regras e moraram em um
método de `emitir()`. As mensagens de erro viraram dados com código, e o status virou parte do contrato.

A mesma coleção responde às duas pontas. O site desenha HTML com `visao()` e devolve 302; a API devolve
201 com `Location`, 204 sem corpo e 422 com os campos. A validação é uma função só, chamada pelos dois.
A composição é um `try` em uma função, e o arquivo que o Apache executa não sabe o que é pessoa.

Os números:

| | Capítulo 9 | Capítulo 10 |
| --- | --- | --- |
| arquivo de entrada | `app/index.php`, 90 linhas | `public/index.php`, 14 linhas |
| arquivos de código | 5 | 10, mais três views e um vhost |
| rotas | nenhuma, `if` sobre `$acao` | 10, em tabela |
| suíte de unidade | 10 grupos, 79 casos | 15 grupos, 139 casos |
| suíte HTTP | 11 testes | 27 testes |
| `header()` no projeto | 2 ocorrências, no meio das ações | 1 ocorrência, em `emitir()` |

: O antes e o depois do capítulo. {.inteira}

Sobrou uma pergunta que o livro vinha adiando: o que este sistema decidiu **não** fazer, e por quê. As
sete ausências acima não são esquecimento; são escolhas com custo. O capítulo 11 fecha o livro com elas,
uma por uma, e com o critério que sobrou: o que se paga, o que se ganha, e quando vale a pena mudar de
ideia.

