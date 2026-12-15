# Livro — *Programação Web, Padrões e SOLID*

Fonte do livro em Markdown; o PDF é gerado por `build.sh`. Do diretório de saída, **só o PDF é
versionado**: `livro/build/*` está no `.gitignore`, com uma exceção para `livro/build/livro.pdf`.

## Autoria e transparência

Autor: **Richard Marques dos Santos**.

O livro foi escrito com auxílio de inteligência artificial. O agente Cline, rodando modelos da
DeepSeek, produziu os rascunhos e as listagens; a definição do percurso, a revisão, a execução e a
validação de cada etapa são do autor. A mesma nota fecha a introdução, e a seção final do capítulo 2
discute os riscos dessa forma de trabalhar.

## Estrutura

```
livro/
├── metadata.yaml        # título, subtítulo, autor, idioma
├── build.sh             # Markdown -> HTML -> PDF
├── estilos/livro.css    # tipografia de impressão (paged media)
├── docker/Dockerfile    # imagem com WeasyPrint 62.3 + fontes
├── exemplos/cap04/      # monólito executável do capítulo 4 (app/index.php + compose)
├── exemplos/cap05/      # suíte de testes do capítulo 5 (tests/ + compose)
├── exemplos/cap06/      # app com views do capítulo 6 (app/ + tests/ + compose)
├── exemplos/cap07/      # validação separada e suíte de unidade (app/ + tests/ + compose)
├── exemplos/cap08/      # conexão com dono e esquema testado (app/ + tests/ + compose)
├── exemplos/cap09/      # repositório, objeto e contrato nos dois (app/ + tests/ + compose)
├── exemplos/cap10/      # front controller, API JSON (app/ + public/ + conf/ + tests/)
├── src/                 # um arquivo por capítulo, concatenados em ordem
└── build/               # saída (livro.html, livro.pdf, qa/); só o PDF é versionado
```

## Exemplos executáveis

`exemplos/cap04/` contém o cadastro em um arquivo só: `app/index.php`, um `docker-compose.yml` e
nada mais. As listagens do capítulo 4 são copiadas desses arquivos, então o que está impresso é o
que roda. Para conferir:

```bash
cd livro/exemplos/cap04
docker compose up -d          # http://localhost:8080
docker compose down -v        # apaga o banco do volume
```

`exemplos/cap05/` tem a suíte de testes do capítulo 5. Não existe cópia do `index.php` ali: o compose
monta `../cap04/app` como somente leitura, e é assim que o capítulo cumpre a promessa de não tocar no
código. Os testes conversam com o app por HTTP e **apagam o banco do volume** antes de cada caso; rode
essa pasta apontando para um banco de estudo, nunca para dados que você queira manter.

```bash
cd livro/exemplos/cap05
docker compose up -d
docker compose run --rm testes   # 10 testes; sai com 1 se algum falhar
echo $?
docker compose down -v
```
`exemplos/cap06/` é o app do capítulo 6: `app/index.php` sem HTML, `app/visao.php` (a costura que
renderiza template) e `app/views/` com `layout.php`, `formulario.php` e `tabela.php`. Os testes são os
do capítulo 5, copiados, mais um caso novo (`escapamento de HTML`). O compose aponta para `./app` em vez
de `../cap04/app`; fora isso é o mesmo arquivo. O aviso sobre apagar o banco vale igual.

```bash
cd livro/exemplos/cap06
docker compose up -d
docker compose run --rm testes   # 11 testes; sai com 1 se algum falhar
docker compose down -v
```

Para repetir a prova do capítulo 6, troque `./app:/var/www/html:ro` por `../cap04/app:/var/www/html:ro`
no compose e rode a suíte: os mesmos 11 testes passam contra o monólito do capítulo 4.

`exemplos/cap07/` separa a validação do `index.php`: `app/validacao.php` tem as quatro funções de regra,
sem banco, sem superglobal e sem HTML, e `app/index.php` fica com 117 linhas. O compose ganha um segundo
serviço de teste, `unidade`, que roda 41 casos sem Apache, sem banco e sem esperar o app.

```bash
cd livro/exemplos/cap07
docker compose up -d
docker compose run --rm testes    # 11 testes HTTP, os mesmos do capítulo 6
docker compose run --rm unidade   # 41 casos de unidade, ~1 ms
docker compose down -v
```

O `unidade` não depende do app: `docker compose stop app` antes e ele roda igual. Quem tem PHP na
máquina roda `php tests/unidade.php`, sem Docker nenhum.

`exemplos/cap08/` tira a conexão do `index.php`. `app/banco.php` é o único arquivo do app com
`new PDO` e guarda `abrirBanco()` e `criarEsquema()`; o `index.php` fica com 106 linhas. A suíte de
unidade cresce para 51 casos em oito grupos e passa a abrir SQLite em memória, ainda sem Apache, sem
volume e sem esperar o app. Os dois grupos novos testam as opções da conexão, a idempotência do
esquema, as restrições `UNIQUE` e `NOT NULL` e o caminho de `DB_PATH`.

```bash
cd livro/exemplos/cap08
docker compose up -d
docker compose run --rm testes    # 11 testes HTTP
docker compose run --rm unidade   # 51 casos, 16 a 46 ms
docker compose down -v
```

Como o banco do `unidade` vive na memória, `down -v` só serve para apagar o volume do app. A suíte
HTTP continua apagando o arquivo do banco antes de cada caso.

`exemplos/cap09/` tira o SQL do fluxo. `app/pessoas.php` tem `Pessoa` (o objeto readonly que substitui
a linha), a interface `Pessoas` (as seis perguntas do app) e `PessoasNoBanco` (a única implementação com
`SELECT`, `INSERT`, `UPDATE` e `DELETE`); o `index.php` fica com 90 linhas e chama métodos. O dublê
`tests/emMemoria.php` implementa a mesma interface, e o grupo `repositório` roda o mesmo contrato de 12
casos nas duas implementações. A suíte de unidade vai a 79 casos em dez grupos; os 11 testes HTTP
continuam iguais, sem uma edição.

```bash
cd livro/exemplos/cap09
PORTA=8092 docker compose up -d
docker compose run --rm testes    # 11 testes HTTP, os mesmos do capítulo 8
docker compose run --rm unidade   # 79 casos, 23 a 42 ms
docker compose down -v
```

`exemplos/cap10/` é o sistema final. O código sai da raiz do site: `app/` guarda as classes, `public/` é
o único diretório servido, e `conf/vhost.conf` troca o `DocumentRoot` da imagem do Apache por
`/var/www/html/public`, com `FallbackResource /index.php` para os caminhos sem arquivo. `app/http.php`
tem `Requisicao` e `Resposta`, `app/rotas.php` tem a tabela de rotas, `app/site.php` e `app/api.php` são
os dois controladores sobre a mesma interface `Pessoas`, e `app/servidor.php` é a composição.
`inserir()` passou a devolver a `Pessoa` gravada, porque o `201` precisa do id no `Location`.

```bash
cd livro/exemplos/cap10
docker compose up -d              # http://localhost:8080
docker compose run --rm unidade   # 15 grupos, 139 casos, 34 a 58 ms
docker compose run --rm testes    # 27 testes HTTP, 14 deles da API
docker compose down -v
```

A API responde em `/api/pessoas` (200, 201, 409, 415 e 422), `/api/pessoas/{id}` (200, 404 e 405 com
`Allow`) e aceita `PUT` e `DELETE` (204). O prefixo `/api` é a diferença declarada em relação ao app
deste repositório, que é só API e responde na raiz; o corpo, os códigos e as mensagens são os mesmos.
Os testes de unidade rodam sem Apache: o controlador é montado com `PessoasEmMemoria`.

## Gerar o PDF

```bash
./livro/build.sh             # gera livro/build/livro.pdf
./livro/build.sh --limpar    # apaga build/ antes
./livro/build.sh --atualizar # reconstrói a imagem, baixando a base de novo
```

Na primeira execução, o script baixa `pandoc/core` e constrói a imagem
`livro-pdf:local` (WeasyPrint + Pango + fontes DejaVu/Liberation). Depois disso
tudo roda offline.

**Atualizar quando sai correção.** O PDF depende de três coisas que têm prazo: o
Python da base, as bibliotecas do sistema (Pango, HarfBuzz, fontes) e o
WeasyPrint. Correção de segurança nelas chega como imagem nova, e a cópia local
não muda sozinha, porque `docker build` reaproveita o cache:

```bash
./livro/build.sh --atualizar   # docker build --pull -t livro-pdf:local docker/
docker pull pandoc/core        # o pandoc não é reconstruído, é baixado
```

O `--pull` troca a base e reinstala as dependências do `Dockerfile`; as versões
fixas do WeasyPrint (`62.3`) e do `pydyf` (`0.10.0`) continuam as mesmas de
propósito, porque o layout do PDF não pode mudar entre builds. Subir essas duas
é uma decisão separada, tomada com o PDF aberto na tela.

Kernel é do hospedeiro: nenhuma imagem corrige kernel. Isso é atualização da
máquina, fora do Docker, e vale para qualquer container.

## Voz e estilo

O texto segue a mesma filosofia do código: KISS. Simples, direto, sem ornamento.

- **Frases curtas.** Uma ideia por frase. Se a frase tem duas orações independentes,
  provavelmente são duas frases.
- **Quase nenhum travessão.** Para abrir aposto ou explicação, use ponto, dois-pontos
  ou parênteses. O `build.sh` conta os travessões e avisa. Meta: zero por capítulo.
- **Voz ativa e presente**, com "você" direto ao leitor. Prefira "o teste falha" a
  "o teste será reprovado".
- **Adjetivo só quando informa.** Nada de "poderoso", "incrível", "revolucionário".
- **Seriedade sem formalidade.** O conteúdo é técnico e as fontes são citadas; a
  escrita é de conversa, não de artigo acadêmico.
- **Cada seção abre com o resultado.** O que o leitor vai conseguir fazer no fim dela.

## Convenções de escrita

- Um arquivo por capítulo em `src/`, nomes ordenáveis (`00-introducao.md`,
  `01-historia.md`, ...). O script concatena na ordem alfabética.
- Título do capítulo como `#`, com o número na frente (`# 2. Título`). O pandoc não numera seções
  aqui: o número faz parte do texto, para aparecer igual no sumário e no cabeçalho corrente. A
  introdução fica sem número.
- Seções como `##` (aparecem no sumário) e `###` (não aparecem).
- Caixas didáticas com *fenced divs* do pandoc:

  ```markdown
  ::: conceito
  Texto da caixa.
  :::
  ```

  Classes disponíveis: `conceito`, `principio`, `armadilha`, `maos`, `nota`, `exercicio`.
  A caixa `principio` é o rótulo de uma letra do SOLID; ela vem sempre seguida da seção
  **Aplicando**, com o método em passos.
- Tabelas em markdown, com legenda opcional abaixo delas:
  `: Legenda da tabela. {.inteira}`. A classe `inteira` impede que a tabela quebre entre
  páginas; use só em tabela curta. Tabela longa fica sem a classe e quebra com o cabeçalho
  repetido.
- Blocos de código com a linguagem na cerca (` ```php `, ` ```js `, ` ```bash `)
  e o caminho do arquivo em **negrito** na linha anterior.
- A legenda da listagem vai dentro de uma div `legenda`, para não se separar do bloco quando a página
  quebra:

  ```markdown
  ::: legenda
  **`tests/rodar.php`** (241 linhas)
  :::
  ```
- Listagens que passam de uma página: cerca com classe `.longo`
  (```` ```{.php .longo} ````) para permitir quebra entre páginas.
- Diagramas em ASCII: ```` ```{.diagrama} ````.
- Sem imagens externas e sem CDN: o PDF precisa ser reprodutível offline.

## Revisar o layout

```bash
# páginas em PNG para inspeção visual (não versionado)
docker run --rm -v "$PWD/livro:/data" --entrypoint sh livro-pdf:local \
  -c 'pdftoppm -png -r 80 /data/build/livro.pdf /data/build/qa/pagina'
```

`pdfinfo` também está na imagem, para conferir número de páginas e metadados.
