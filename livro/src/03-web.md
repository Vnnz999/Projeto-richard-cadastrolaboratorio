# 3. O mínimo de web que o livro usa

Este capítulo é o único que você pode pular e voltar depois. Ele não ensina a programar. Ele fecha o
vocabulário.

No fim dele você sabe o que acontece entre o clique em **Enviar** e a linha nova na tabela, consegue
ler uma requisição HTTP crua sem susto e entende por que o navegador bloqueia uma chamada que o
`curl` faz sem reclamar. É o suficiente para ler o arquivo único do capítulo 4.

## Uma requisição, do clique ao pixel

Quando você digita um endereço, o navegador quebra o texto em partes. Cada parte tem nome, e os nomes
aparecem no código que você vai escrever.

| Parte | Exemplo | Para que serve |
| --- | --- | --- |
| esquema | `http` | diz o protocolo e a porta padrão |
| host | `localhost` | nome que o DNS resolve para um endereço IP |
| porta | `8081` | qual processo do servidor atende |
| caminho | `/pessoas/42` | qual recurso você quer |
| consulta | `?pagina=2` | filtro e paginação |
| fragmento | `#formulario` | posição na página, nunca enviada ao servidor |

: As partes de uma URL, e o que cada uma faz. {.inteira}

Antes de qualquer byte sair do servidor, acontecem três coisas. O DNS traduz o nome em endereço IP. O
TCP abre uma conexão, com o aperto de mão de três passos. Se o esquema for `https`, o TLS negocia as
chaves e tudo que vem depois viaja cifrado. Só então o navegador escreve a requisição.

E a requisição é texto. Não é binário, não é objeto, não é mágica. É texto com uma linha de pedido,
algumas linhas de cabeçalho, uma linha em branco e, às vezes, um corpo.

```bash
$ curl -i http://localhost:8081/pessoas/42
HTTP/1.1 200 OK
Date: Tue, 10 Mar 2026 14:02:11 GMT
Server: Apache/2.4.62 (Debian)
Content-Type: application/json; charset=utf-8
Content-Length: 104
```

```json
{
  "id": 42,
  "nome": "Maria da Silva",
  "cpf": "11144477735",
  "rg": "12.345.678-9",
  "nome_genitora": "Ana da Silva"
}
```

O corpo acima aparece indentado para caber na página. Na rede ele viaja em uma linha só, e é essa
linha que ocupa os 104 bytes anunciados no `Content-Length`.

A resposta tem a mesma anatomia. Uma linha de status, cabeçalhos e corpo. O `200` diz que deu certo.
O `Content-Type` diz como ler o corpo. O `Content-Length` diz quantos bytes vêm. O corpo é o recurso.

::: conceito
**HTTP é sem estado.** Cada requisição chega sozinha. O servidor não lembra que você esteve ali na
requisição anterior, a não ser que alguém mande essa informação de volta: um cookie, um token, um
identificador na URL. Isso parece limitação e é a razão de a web escalar: qualquer servidor pode
atender qualquer requisição, porque nenhum deles precisa guardar a conversa.
:::

## Métodos, status e o contrato

O método diz o que você quer fazer com o recurso. Não é enfeite: ele carrega duas promessas que o
servidor e os intermediários levam a sério.

| Método | Serve para | Seguro | Idempotente |
| --- | --- | --- | --- |
| `GET` | ler um recurso | sim | sim |
| `POST` | criar um recurso novo | não | não |
| `PUT` | substituir o recurso inteiro | não | sim |
| `PATCH` | alterar parte do recurso | não | não |
| `DELETE` | remover o recurso | não | sim |

: Os métodos que o livro usa, com as duas garantias de cada um. {.inteira}

**Seguro** quer dizer que o método não altera nada. **Idempotente** quer dizer que repetir a mesma
requisição produz o mesmo estado final. `GET` é seguro; `DELETE` não é seguro, mas é idempotente:
apagar duas vezes deixa o sistema no mesmo estado da primeira, mesmo que a segunda resposta seja
`404`. `POST` não é idempotente, e é por isso que um clique duplo no botão de cadastro cria duas
pessoas. Guarde essa frase: ela explica metade dos bugs de formulário da web.

O status conta o que aconteceu, em cinco famílias. Estes são os códigos que aparecem no livro.

| Faixa | Significado | Códigos que aparecem aqui |
| --- | --- | --- |
| 2xx | deu certo | `200` leitura, `201` criado, `204` sem corpo |
| 3xx | redireciona | nenhum |
| 4xx | o pedido tem problema | `400`, `404`, `405`, `409`, `415`, `422` |
| 5xx | o servidor tem problema | `500` |

: As famílias de status e os códigos usados no livro. {.inteira}

`422` merece uma nota. Ele vem do WebDAV, de 1999, e significa "entendi o pedido, mas o conteúdo não
faz sentido". É diferente de `400`, que é JSON quebrado ou campo faltando no formato. O livro usa
`422` para validação de CPF e para CPF repetido, porque é o formulário pedindo correção. `409` tem
outro dono: fica para quando a checagem passou e o banco recusou, na corrida entre a consulta de CPF e
o `INSERT` — a restrição `UNIQUE` dispara e o conflito é do estado do recurso, não do corpo. `415` é o
corpo que chegou sem `Content-Type: application/json`, e o servidor nem tenta interpretar. Três
números, três causas; o capítulo 10 mostra quem responde por cada um. A decisão está registrada aqui
porque escolha sem registro vira bug daqui a seis meses.

## REST: recurso, não ação

Roy Fielding descreveu o REST na tese de doutorado dele, em 2000, como um estilo arquitetural entre
vários, e não como uma receita. A sigla é *Representational State Transfer*: você transfere a
representação de um recurso, e cada requisição carrega o estado necessário para ser entendida.

O estilo tem seis restrições: cliente e servidor separados, comunicação sem estado, resposta
cacheável, interface uniforme, camadas intermediárias e, opcionalmente, código sob demanda. Três
delas você já viu neste capítulo. A parte prática cabe em uma frase: **a URL nomeia a coisa, o método
diz o que fazer com ela**.

Os endpoints do cadastro saem daí, sem verbo no caminho.

| Método e caminho | Efeito | Sucesso | Erro previsível |
| --- | --- | --- | --- |
| `GET /health` | confere se a API está de pé | `200` | `500` |
| `GET /pessoas` | lista as pessoas | `200` | `500` |
| `GET /pessoas/{id}` | lê uma pessoa | `200` | `404` |
| `POST /pessoas` | cria uma pessoa | `201` | `400`, `409`, `415`, `422` |
| `PUT /pessoas/{id}` | substitui os dados | `200` | `400`, `404`, `415`, `422` |
| `DELETE /pessoas/{id}` | remove a pessoa | `204` | `404` |

: O contrato da API do livro. {.inteira}

São os caminhos do app de exemplo. No capítulo 10, onde o mesmo processo também desenha HTML, eles
ganham o prefixo `/api` (`/api/pessoas`); o corpo, os códigos e os status não mudam.

Repare no que não existe: `POST /pessoas/criar`, `GET /pessoas/listar`, `POST /pessoas/deletar`. Verbo
na URL é o sintoma de quem usou HTTP como transporte de chamada de função. Funciona, e qualquer
pessoa que já consumiu APIs vai reconhecer o cheiro.

::: armadilha
**REST não é sinônimo de JSON.** REST é o estilo; JSON é um formato de representação. A mesma API
poderia devolver XML, CSV ou HTML, e continuaria REST. Também não é sinônimo de CRUD: CRUD é o que
acontece com a tabela, REST é como o recurso é exposto. Chamar de REST um endpoint que devolve
`{"ok": true}` depois de executar uma ação é abuso do nome.
:::

A idempotência do `PUT` e do `DELETE` conversa com o capítulo 2. Se a rede cair no meio de um `PUT`,
repetir o pedido não estraga nada: o resultado é o mesmo. Se cair no meio de um `POST`, repetir cria
um segundo registro. É por isso que sistema sério tem chave de idempotência em operação de pagamento
e por que o seu formulário precisa desabilitar o botão depois do primeiro clique.

HATEOAS, a parte chique do REST que manda links de próximas ações dentro da resposta, fica de fora
deste livro. Nenhum sistema que você vai manter por agora precisa dela, e implementar mal é pior que
não implementar.

## JSON e o contrato entre dois processos

Douglas Crockford publicou o formato em 2001, no site json.org, como uma alternativa leve ao XML. A
ideia era simples: um subconjunto da notação de objeto do JavaScript que qualquer linguagem
consegue ler. Virou padrão ECMA-404 em 2013 e RFC 8259 em 2017.

JSON tem seis tipos: objeto, lista, texto, número, booleano e nulo. Não tem comentário, não tem
vírgula sobrando no fim, não tem aspas simples, não tem data. Data é texto, e o formato é problema
seu. O texto é sempre UTF-8.

Um pedido de criação e a resposta correspondente.

**Pedido** (`POST /pessoas`)

```json
{
  "nome": "Maria da Silva",
  "cpf": "111.444.777-35",
  "rg": "12.345.678-9",
  "nome_genitora": "Ana da Silva"
}
```

**Resposta** (`201 Created`, com `Location: /pessoas/42`)

```json
{
  "data": {
    "id": 42,
    "nome": "Maria da Silva",
    "cpf": "11144477735",
    "rg": "12.345.678-9",
    "nome_genitora": "Ana da Silva"
  }
}
```

E o mesmo pedido com CPF inválido:

**Resposta** (`422 Unprocessable Content`)

```json
{
  "error": {
    "code": "validation_error",
    "message": "Existem campos inválidos na requisição.",
    "fields": {"cpf": "O CPF informado é inválido."}
  }
}
```

Três decisões aparecem nesse contrato. O CPF sai **só com dígitos**, porque formatação é assunto da
tela e o banco precisa de um valor comparável. Os nomes dos campos usam `snake_case`, do mesmo jeito
que a tabela e o formulário. E o erro tem forma fixa, com `code`, `message` e `fields`, para que a
tela consiga marcar o campo certo sem adivinhar texto de mensagem.

O recurso viaja dentro de `data`: a criação devolve `{"data": {...}}` e a listagem devolve
`{"data": [...], "meta": {"total": 1}}`. O embrulho é o que permite acrescentar `meta` (e, um dia,
paginação) sem quebrar quem já lê `data`.

::: conceito
**JSON não é JavaScript.** A sintaxe nasceu do JavaScript, e o nome pegou, mas hoje são coisas
diferentes. Do lado do servidor, PHP transforma JSON em array com `json_decode`. Do lado do
navegador, `JSON.parse` transforma texto em objeto. Nenhum dos dois executa o que está lá dentro, e é
essa separação que impede que um dado vire código.
:::

::: armadilha
**Ausente, nulo e vazio não são a mesma coisa.** `{"rg": null}`, `{"rg": ""}` e um corpo sem a chave
`rg` chegam diferentes no servidor. A regra de "RG opcional" precisa dizer qual dos três vale, ou o
frontend e o backend vão discordar em produção. Neste livro, campo opcional é campo **ausente** ou
com texto vazio, e o validador trata os dois igual. Nulo é recusado, porque não foi decidido o que
ele significa.
:::

## CORS: por que o navegador bloqueia

Este livro tem um endereço só, e isso é uma escolha: o capítulo 10 serve HTML e JSON na mesma origem,
então não há CORS no código do cadastro. A regra, porém, é a primeira coisa que quebra quando frontend e
API ganham endereços diferentes, como no projeto que deu origem ao livro: `http://localhost:8080` para
um, `http://localhost:8081` para o outro. Para o navegador, são **origens diferentes**, e a diferença não
é detalhe: é o mecanismo de segurança mais importante da web.

Uma origem é o conjunto de esquema, host e porta. `http://localhost:8080` e `http://localhost:8081`
têm origens diferentes. `https://exemplo.com` e `http://exemplo.com` também, por causa do esquema.
`https://exemplo.com` e `https://exemplo.com:443` são a mesma origem, porque a porta é a padrão.

A regra nasceu com o JavaScript, na Netscape, em 1995, e se chama **política de mesma origem**. Sem
ela, qualquer site aberto em outra aba poderia chamar a API do seu banco com os cookies da sua sessão
e ler a resposta. O navegador então faz o seguinte: uma página só pode ler resposta de origem
diferente se o **servidor** disser, por escrito, que autoriza.

O `curl` não obedece a essa regra, porque o `curl` não é um navegador. É por isso que a API responde
no terminal e falha na tela, e é por isso que "funciona no Postman" não é teste.

A autorização vem em duas etapas. Requisição **simples**, como um `GET` sem cabeçalho exótico, sai
direto; o navegador confere a resposta e, se faltar o cabeçalho, bloqueia a leitura. Requisição que
mexe com método ou cabeçalho fora da lista simples dispara um **preflight**: antes do pedido real, o
navegador manda um `OPTIONS` perguntando se pode. Numa API com CORS configurado, a resposta é assim (o
exemplo é do projeto que originou o livro, com a API na porta 8081):

```bash
$ curl -i -X OPTIONS http://localhost:8081/pessoas \
    -H 'Origin: http://localhost:8080' \
    -H 'Access-Control-Request-Method: POST' \
    -H 'Access-Control-Request-Headers: Content-Type'

HTTP/1.1 204 No Content
Access-Control-Allow-Origin: http://localhost:8080
Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS
Access-Control-Allow-Headers: Content-Type
```

Só depois dessa resposta o navegador envia o `POST` de verdade. E o `POST` também precisa vir com
`Access-Control-Allow-Origin`, senão a resposta é bloqueada mesmo tendo sido executada.

::: armadilha
**CORS não protege a sua API.** Ele protege o usuário de um site malicioso ler a resposta com os
dados dele. Quem chama direto, sem navegador, ignora o cabeçalho e faz o que quiser. Autenticação e
autorização são assunto do servidor, com verificação de sessão ou token em cada rota. Configurar CORS
e achar que a API está segura é trancar a porta da frente e deixar a janela aberta.
:::

Na prática, o erro de CORS aparece no console como *blocked by CORS policy* e a causa quase sempre é
uma destas: o cabeçalho não existe na rota, existe só na rota de sucesso e falta na de erro, ou o
`Allow-Origin` devolve `*` enquanto a requisição manda credencial. Anote a terceira: `*` e cookie não
combinam.

## O DOM e os módulos

Do lado do navegador, o HTML que chega vira uma árvore de objetos. Essa árvore é o **DOM**, e o
padrão é de 1998, quando o W3C publicou o DOM Level 1 para acabar com a briga entre navegadores.

A distinção importa: o HTML é o texto inicial. O DOM é o que existe depois que o navegador leu o
texto, e ele muda o tempo todo. Quando o seu JavaScript adiciona uma linha na tabela, o HTML do
arquivo não muda. Só a árvore muda.

Para mexer na árvore, você precisa de três coisas: selecionar um elemento, escutar um evento e
alterar conteúdo. `document.querySelector` seleciona com sintaxe de CSS. `addEventListener` registra
uma função para quando algo acontecer. `textContent` troca o texto de um elemento sem interpretar
HTML, o que é a escolha segura.

Um exemplo do frontend que acompanha o projeto, com `fetch` no lugar do formulário que recarrega a
página:

**`js/app.js`**

```js
const lista = document.querySelector('#lista');

async function carregar() {
    const resposta = await fetch('http://localhost:8081/pessoas');

    if (!resposta.ok) {
        throw new Error(`HTTP ${resposta.status}`);
    }

    const { data: pessoas } = await resposta.json();
    lista.replaceChildren(...pessoas.map(linha));
}

function linha(pessoa) {
    const item = document.createElement('li');
    item.textContent = `${pessoa.nome} (${pessoa.cpf})`;
    return item;
}

carregar().catch((erro) => console.error('Falha ao carregar:', erro));
```

Três detalhes desse trecho valem generalização. `fetch` só rejeita quando a rede falha; resposta
`404` ou `500` chega como sucesso, e por isso a conferência de `resposta.ok` é obrigatória. A função
que monta a linha usa `textContent`, não `innerHTML`, porque o nome da pessoa é dado digitado por
alguém. E o `await` aparece duas vezes porque ler o corpo da resposta também é assíncrono.

::: armadilha
**`innerHTML` com dado de usuário é uma porta aberta.** Se a string tiver `<img src=x onerror=...>`,
o navegador cria a imagem, o `onerror` dispara e o código roda. Isso tem nome, XSS, e é a falha mais
comum da web desde os anos 1990. A regra deste livro: `textContent` para conteúdo, `createElement`
para estrutura. `innerHTML` só com texto que você mesmo escreveu, nunca com o que veio do banco.
:::

O código acima mora em um módulo. **ES Modules** entraram na linguagem em 2015, com `import` e
`export`, e o navegador os carrega quando o `script` tem `type="module"`. Módulo tem escopo próprio,
roda em modo estrito e é executado depois do HTML, sem precisar de `defer`.

Módulo também tem uma exigência prática: o navegador se recusa a carregá-lo de `file://`, por causa
da mesma política de origem deste capítulo. Você precisa de um servidor, mesmo que seja o do capítulo
4. É a primeira vez que a arquitetura cobra pedágio antes de você escrever a primeira linha.

A divisão em arquivos não é enfeite de organização. `js/api.js` só fala HTTP, `js/validador.js` só
valida CPF, `js/ui/*` só mexe na tela. Cada um muda por um motivo diferente. Guarde essa frase: é o
princípio **S** do SOLID, que o capítulo 6 nomeia com a fonte e aplica no PHP, e você vai vê-lo nascer de
uma necessidade concreta.

## Containers: a máquina junto com o código

Falta a última peça: fazer tudo isso rodar na sua máquina sem instalar Apache, PHP e banco à mão, e
rodar igual na máquina do colega.

A ideia de isolar processo é antiga. O `chroot` apareceu no Unix em 1982 e trocava o diretório raiz
de um processo, para que ele não visse o resto do sistema. As *jails* do FreeBSD, em 2000, foram além
e isolaram rede e processos. Em 2008, o kernel do Linux ganhou os **cgroups**, que limitam CPU,
memória e disco por grupo de processos. O Docker, apresentado em 2013 na PyCon, juntou essas peças
com uma imagem empacotada e um comando curto.

Um container não é uma máquina virtual. Não tem kernel próprio, não emula hardware e não leva segundos
para ligar. É um processo normal do Linux, isolado por *namespaces* e limitado por *cgroups*,
rodando sobre o mesmo kernel do hospedeiro. A **imagem** é o sistema de arquivos pronto; o
**container** é a imagem em execução. A diferença é a mesma entre a receita e o bolo.

Para o livro, o container resolve três problemas de uma vez. A versão do PHP fica fixa. O Apache já
está configurado. E o banco SQLite mora em um volume, que sobrevive ao container.

| Comando | O que faz |
| --- | --- |
| `docker compose up --build` | constrói as imagens e sobe os serviços |
| `docker compose build --pull` | reconstrói baixando a imagem base de novo |
| `docker compose up -d` | sobe os serviços em segundo plano |
| `docker compose logs -f backend` | acompanha o log de um serviço |
| `docker compose down` | para os containers e mantém o volume |
| `docker compose down -v` | para tudo e **apaga os dados** |

: Os comandos que você vai usar, o que cada um faz com os dados e como pegar imagem nova. {.inteira}

O mapeamento de porta é o detalhe que mais confunde no começo. `-p 8080:80` quer dizer: a porta 8080
da sua máquina encaminha para a porta 80 do container. O `localhost:8080` do navegador conversa com o
Apache lá dentro, e nem o PHP nem o banco sabem que existe um 8080. Do lado de dentro da rede do
Compose, um serviço chama o outro pelo **nome do serviço**, não por `localhost`: `http://backend:80`.
Isso é DNS funcionando na escala de uma rede pequena.

Imagem não é eterna. Quando sai correção de segurança do PHP, ou de uma biblioteca do sistema que viaja
junto com ele, a correção aparece como imagem nova no registro. A sua cópia local continua na versão
antiga até alguém pedir a nova, porque `up --build` reconstrói usando o que já está em cache. O `--pull`
é o que manda buscar a base de novo antes de reconstruir.

```bash
docker compose build --pull
docker compose up -d
```

A correção pode estar em três lugares. O **kernel** é do hospedeiro, e nenhuma imagem corrige kernel: o
container roda sobre o kernel que o host tem. As **bibliotecas do sistema** (openssl, libxml2) e o
**próprio PHP** vêm dentro da imagem base, então a correção chega baixando a base. O **seu código** e o
Composer vêm do `build`. `build --pull` resolve as duas últimas; a primeira é atualização do host.

Depois de subir, confira: `docker compose exec backend php -v`. Se o número não mudou, a base não mudou.

::: armadilha
**Tag com a versão exata congela a correção junto.** `FROM php:8.3.14-apache` fixa o patch, e a próxima
correção de segurança não chega até você trocar o número à mão. `FROM php:8.3-apache` aponta para o
patch mais novo da série 8.3, e `build --pull` traz a correção sem editar o Dockerfile. Quem prefere a
versão exata precisa de um processo que atualize o número com disciplina. Para estudo, `8.3-apache` é a
escolha certa.
:::

::: nota
**Docker é infraestrutura, não assunto.** O livro usa containers para você não perder uma tarde
instalando PHP, mas nenhum capítulo depende de entender imagem ou camada. Se você já tem PHP 8.3 e
Apache na máquina, rode tudo direto e siga a leitura do mesmo jeito. O código é o mesmo.
:::

## O que fica deste capítulo

- HTTP é texto: linha de pedido, cabeçalhos, corpo, e a resposta tem a mesma forma.
- Método carrega promessa. `GET` é seguro, `POST` não é idempotente, `PUT` e `DELETE` são.
- REST é estilo, não formato. URL nomeia recurso, método diz a ação, JSON é só uma representação.
- Status é contrato. `201` criou, `204` apagou, `404` não achei, `409` o banco recusou, `415` o tipo
  errado, `422` entendi e recusei.
- CORS é regra do navegador, não defesa do servidor. Preflight é o `OPTIONS` que pede licença.
- DOM é a página viva. `textContent` protege, `innerHTML` com dado de usuário abre porta para XSS.
- Módulo ES tem escopo próprio e exige servidor. Não abre de `file://`.
- Container entrega ambiente igual em qualquer máquina, e volume é onde os dados moram de verdade.
- Imagem não é eterna: correção de segurança chega baixando a base de novo, e kernel se corrige no host.

Agora você tem as peças e o vocabulário. O capítulo 4 usa todas elas do jeito errado. Vai ser um
arquivo só, com HTML, validação, SQL e resposta no mesmo lugar. Ele vai funcionar, e é justamente por
funcionar que você vai conseguir sentir o problema dos capítulos seguintes.

::: maos
**Primeira tarefa.** Abra as ferramentas de desenvolvimento do navegador, vá em **Network**, recarregue
uma página qualquer e clique na primeira requisição. Leia o método, o status, os cabeçalhos de
requisição e de resposta. Repita com um site que use API, e procure o `OPTIONS` que aparece antes do
`POST`. Ele está lá.

**Segunda tarefa.** Pegue a URL da API do capítulo 4 quando ela estiver de pé e chame com `curl -i`.
Depois chame a mesma URL de uma página aberta em outra origem e veja o console reclamar. A diferença
entre os dois resultados é o capítulo inteiro em uma tela.

**Terceira tarefa.** Anote o que `docker compose exec backend php -v` responde. Rode
`docker compose build --pull`, suba de novo com `up -d` e repita. Se o número não mudou, a base já
estava atualizada. Se mudou, você corrigiu uma falha de segurança sem tocar em código.
:::
