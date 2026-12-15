# 11. O que decidimos não fazer

Este livro pegou um arquivo de 269 linhas e o transformou em um sistema com dez arquivos de código, uma
API JSON, 139 casos de unidade e 27 testes de rede. Cada passo custou alguma coisa: um arquivo novo, uma
indireção a mais, um conceito para aprender. O capítulo 4 mostrou o preço de mexer sem rede; os capítulos
5 a 10 mostraram o preço de mexer com rede. Falta o preço do que não foi feito.

As decisões que este capítulo nomeia foram tomadas por omissão, e são as primeiras perguntas depois de
uma aula: e framework? e ORM? e login? e SPA? Cada seção responde a mesma coisa: o que se paga, o que se
ganha, e qual requisito faria a decisão mudar.

Nenhuma dessas respostas é "porque é melhor". Melhor para quem, com que prazo e com que equipe é a
pergunta inteira.

## O critério

Três perguntas decidem, nesta ordem.

**Qual requisito obriga?** Sem requisito, não vale inventar. O capítulo 9 recusou `quantas()` porque
ninguém chamava. O capítulo 10 aceitou mudar `inserir()` porque o `Location` do 201 precisava do id. A
diferença entre as duas decisões não é gosto: é chamador.

**Quanto custa manter?** A medida do capítulo 2 serve: quantos arquivos você abre para entender uma
requisição? No capítulo 4, um. No capítulo 10, cinco (`public/index.php`, `servidor.php`, `rotas.php`,
`api.php`, `pessoas.php`). O número cresceu e a leitura ficou mais fácil, porque cada arquivo responde
uma pergunta. Quando o número cresce e a leitura piora, a camada nova não pagou.

**Quanto custa não ter?** É a pergunta que quase ninguém faz. Um login ausente não custa nada enquanto o
sistema roda na sua máquina; custa tudo no dia em que a porta abre para a internet.

| Decisão | O que se paga hoje | O que faria mudar |
| --- | --- | --- |
| sem framework | rotas, injeção e validação escritas à mão | prazo curto, equipe grande, necessidade de admin, fila e login prontos |
| sem ORM | SQL e mapeamento manuais, coluna repetida em três lugares | modelo com muitas relações, equipe que não lê SQL |
| um processo só | um deploy para tudo, um banco para tudo | times com cadência de entrega independente |
| sem login | qualquer um cria e apaga | primeira implantação exposta |
| HTML no servidor | recarregar a página para cada ação | interação rica, cliente móvel, uso offline |
| teste depois | defeito descoberto mais tarde | correção de defeito, regra nova com interface incerta |
| sem métrica de cobertura | buracos conhecidos e nomeados | auditoria, contrato com cliente, código de terceiros |
| sem abstração preventiva | repetição pequena e visível | segundo caso de uso com regra diferente |
| esquema na requisição | `CREATE TABLE` em toda visita | primeiro dado que valha preservar |

: As nove decisões do livro, com o preço e o gatilho de mudança. {.inteira}

O resto do capítulo percorre a tabela, linha por linha.

## Nada de framework

O sistema inteiro é PHP puro: 1.016 linhas de código, sem `composer.json`, sem `vendor/`, sem uma linha
de terceiro. Roteamento, injeção de dependência, validação e resposta foram escritas à mão, e cada uma
delas tem teste.

**O que se paga.** Tudo o que um framework entrega pronto, o livro escreveu: dez rotas em 34 linhas,
um roteador de 108, uma borda HTTP de 200, uma tradução de erro de 106. Além disso, todo framework
traz um jeito de fazer as coisas que você precisa aprender antes de ler o próprio código. `Route::post`,
`middleware`, `Request $request`, `Model::find`, `php artisan migrate`. São nomes alheios, e a
documentação deles envelhece mais rápido que a sua.

**O que se ganha.** Nada de mágica no caminho do defeito. Quando um pedido devolve 404, o livro tem
cinco arquivos para abrir e todos são legíveis. Em um framework, o mesmo 404 atravessa o roteador
dele, o contêiner de dependência dele, o middleware dele e o handler de exceção dele antes de chegar ao
seu código. A pilha de chamadas que você depura tem mais donos do que você.

Há também o preço escondido de qualquer dependência: atualização. Um framework que muda de versão maior
obriga a ler guia de migração, e a migração não é opcional, porque segurança do framework também é a sua.
Quem escreveu as 200 linhas da borda HTTP não tem esse compromisso.

**Quando mudar.** Quando o cadastro deixar de ser um cadastro. Um sistema com login, painel
administrativo, fila de e-mail, upload de anexo, relatório e permissão por perfil não é este livro: é
uma aplicação de gestão, e um framework entrega metade dela na instalação. O cálculo deixa de ser "quantas
linhas eu escrevo" e passa a ser "quantas linhas eu não preciso manter".

## Nada de ORM

O banco é acessado com `PDO` e SQL escrito à mão, em seis métodos, todos em `app/pessoas.php`.

**O que se paga.** Mapeamento manual. `Pessoa::deArray()` traduz `nome_genitora` para `nomeGenitora`, e
`paraArray()` faz o caminho de volta. O nome da coluna aparece no `CREATE TABLE`, no `INSERT`, no
`UPDATE`, no `SELECT` e nos dois métodos de conversão. Renomear a coluna é uma caçada de cinco pontos, e
o capítulo 9 mostrou a conta. Um ORM resolveria isso com uma anotação ou um atributo.

**O que se ganha.** O SQL está na tela, e o que a consulta faz é o que está escrito. Não há `N+1`
escondido atrás de uma propriedade que decide buscar no banco na primeira leitura, não há cache de
identidade devolvendo o mesmo objeto para duas consultas, e não há dúvida entre `save()` que insere e
`save()` que atualiza. O capítulo 9 precisou de um método para cada pergunta, e o resultado é uma
interface que se lê: `todas()`, `porId()`, `inserir()`, `atualizar()`, `excluir()`, `cpfEmUso()`.

Há ainda um ganho de teste. Com SQL explícito, o dublê de memória é honesto: ele implementa as mesmas
perguntas, e o contrato roda nos dois. Com ORM, o dublê costuma imitar o ORM, e aí o teste prova que o
dublê funciona.

**Quando mudar.** Quando o modelo tiver relações de verdade. Pessoa com três endereços, dois telefones e
quatro matrículas é um grafo, e escrever o `JOIN` e a montagem do grafo à mão, em cada consulta, deixa de
ser pedagógico e vira trabalho. Aí um ORM, ou um *query builder*, paga o próprio custo. Note que o
critério é o grafo, não a moda: uma tabela com cinco colunas não precisa de um ORM para ser lida.

## Nada de sistema distribuído

O sistema é um processo, um banco, um `docker compose`. Site e API compartilham o mesmo objeto `Pessoas`
dentro do mesmo `try`, na mesma requisição.

**O que se paga.** Escala e implantação juntas. Para mudar uma linha do formulário, o site inteiro é
reimplantado. Para atender mais leituras na API, o site também escala. E um defeito no cadastro pode
derrubar a API, porque os dois moram no mesmo processo.

**O que se ganha.** Nenhuma chamada de método pode falhar por rede. `$pessoas->todas()` é uma chamada
local: ou devolve a lista, ou lança exceção, e o `try` de `servidor.php` cobre as duas. Não há timeout,
não há retry, não há idempotência, não há transação distribuída, não há mensagem perdida entre dois
bancos. O capítulo 10 separou site e API em dois controladores; separar em dois serviços exigiria
transformar cada chamada de método em HTTP, com todos os modos de falha que o capítulo 3 descreveu.

**Quando mudar.** Quando a cadência de entrega divergir. Se o time da API publica três vezes por dia e o
do site uma vez por semana, o deploy compartilhado vira negociação. Se a carga da API for cem vezes a do
site, escalar junto é desperdício. Se duas equipes não conseguem mexer no mesmo repositório sem conflito,
a fronteira de time já existe e o processo único está atrasando. Nenhum desses é o caso de um cadastro com
uma tabela.

O mesmo raciocínio vale para fila e cache. Não há fila porque não há tarefa demorada: tudo o que a
requisição faz leva milissegundos. Não há cache porque a lista é pequena e o banco local responde antes de
qualquer cache ficar quente. Filas e caches resolvem latência e desacoplamento, e os dois custam
observabilidade: quando algo não aparece na tela, você precisa saber se o problema é o produtor, a fila, o
consumidor ou o cache.


## Nada de login

Não há usuário, senha, sessão, perfil nem permissão. Quem alcança a porta cria, edita e apaga.

**O que se paga.** Tudo. Um login de verdade não é uma tabela de usuários: é `password_hash()` e
`password_verify()`, cookie de sessão com `HttpOnly` e `Secure`, expiração e renovação, limite de
tentativas por origem, recuperação de senha por e-mail, autorização por recurso (quem pode editar o CPF
de quem) e registro de auditoria. Cada item desse é um defeito em potencial quando feito pela metade.

Há um item que o livro nomeou e não fechou. O capítulo 4 listou, entre os defeitos que ficam, que não há
proteção contra CSRF: outro site pode disparar um `POST /excluir` a partir do navegador da vítima, porque
o formulário não leva token. Navegadores modernos mandam `SameSite=Lax` por padrão, o que bloqueia o
`POST` vindo de outro domínio, mas "o navegador resolve" não é projeto. O token é uma linha escondida no
formulário e uma comparação no servidor; o que falta é um lugar para guardá-lo, e guardar segredo é o que
a sessão faz.

Falta também CORS, pelo mesmo motivo que falta login: o cliente mora no mesmo Apache. No dia em que a
tela sair para outro domínio, o preflight `OPTIONS` vai bater no roteador, que não tem essa rota, e o
navegador vai bloquear a resposta. A configuração é pequena, e o capítulo 3 já explicou o mecanismo; o
que faltou foi o segundo domínio.

**O que se ganha.** Um sistema que qualquer pessoa roda em cinco segundos, e um livro que não precisa
ensinar gestão de identidade no meio de um capítulo sobre repositório. Autenticação é um assunto com
literatura própria, e um exemplo malfeito ensina o hábito errado.

**Quando mudar.** Antes da primeira implantação exposta. Não depois. A ordem importa: login, depois
autorização, depois auditoria, e por último a permissão fina por campo. E há a lei: CPF é dado pessoal, e
o livro grava CPF em texto puro, sem prazo de retenção, sem base legal e sem registro de acesso. Para um
cadastro de exercício na sua máquina, irrelevante; para qualquer sistema real, é o primeiro item de uma
conversa com o jurídico, não com o framework.

## Nada de SPA

A tela é HTML gerado no servidor. Cada ação é um `POST` de formulário e um redirecionamento. O navegador
recarrega a página inteira, e o estado mora no banco e na URL, não em memória.

**O que se paga.** Cada ação custa uma página inteira. Um erro de validação volta com a página toda, e o
usuário espera a latência do HTML. Não há interação parcial: para marcar uma linha, a tabela inteira
viaja de novo.

**O que se ganha.** Um runtime, um lugar para depurar, um estado. Não há build, não há `npm`, não há
hidratação, não há divergência entre o que o servidor valida e o que o cliente valida, porque o cliente
não valida: ele sugere. O botão de enviar é um `<button type="submit">`, e a acessibilidade vem do HTML
que o navegador já conhece.

**Quando mudar.** Quando a tela precisar de interação que o recarregamento não paga: edição em linha,
arrastar para ordenar, atualização em tempo real, uso offline, aplicativo móvel. A boa notícia é que o
capítulo 10 já deixou a porta aberta. A API existe, responde JSON e tem status corretos; uma SPA pode ser
escrita contra `/api/pessoas` sem tocar em `Pessoas`, em `validar()` ou no banco. Era exatamente para
isso que o segundo consumidor valia a pena.

O caminho contrário também é verdadeiro. Quem começa com SPA e descobre que precisava de três telas pagou
build, roteador de cliente, gerenciamento de estado e uma segunda validação para chegar ao mesmo lugar.

## Nada de teste antes do código

O livro não seguiu TDD. Os testes vieram depois de cada corte, como rede de proteção, e antes do corte
seguinte. A ordem foi: escrever o teste de caracterização (capítulo 5), cortar (capítulos 6 a 10),
verificar, repetir.

**O que se paga.** Feedback de projeto mais tarde. A assinatura de `validar()` só ficou testável no
capítulo 7, quando a dependência de banco virou `callable`. Se o teste tivesse vindo antes, a assinatura
teria nascido assim, e o capítulo 7 seria menor. O mesmo vale para `Requisicao`: ela nasceu pronta no
capítulo 10 porque o teste do controlador precisava de uma entrada sem superglobal. Um TDD praticado
desde o capítulo 4 teria empurrado essas decisões para frente.

**O que se ganha.** Um livro que mostra o problema antes da solução. O capítulo 5 existe porque o leitor
precisa ver o custo de mexer sem rede; começar com teste antes de existir código não ensinaria a mesma
coisa. E há um ganho de honestidade: o teste escrito depois, contra o comportamento atual, é um registro
do que o sistema faz, inclusive do que está errado.

**Quando mudar.** Na correção de defeito, sempre. Um defeito relatado é um caso de teste que ainda não
existe; escrever o caso, vê-lo vermelho e só então consertar é a versão mínima de TDD, e ela paga em uma
tarde. Em regra nova com interface incerta, também: o teste revela o formato da função antes de ela
cristalizar.

## Nada de métrica de cobertura

O livro tem 139 casos de unidade e 27 de rede. Não tem percentual de cobertura, e não vai ter.

**O que se paga.** Não há número para colocar no relatório. Um gerente que pede "80% de cobertura" não
vai encontrar aqui.

**O que se ganha.** Nenhuma linha executada por acidente conta como testada. Cobertura mede o que o teste
atravessou, não o que ele afirmou: uma função chamada sem asserção conta igual a uma função verificada em
todos os ramos. O capítulo 9 mostrou a medida que interessa: três mutações, três falhas, cada uma em um
grupo diferente. Um teste que não falha quando o código muda não é rede, é decoração.

**Quando mudar.** Quando houver auditoria, contrato com cliente ou código de terceiro. Nesses casos, o
número é exigência externa, e o trabalho é escolher quais buracos fechar primeiro. Os buracos deste livro
estão nomeados nos capítulos 7 a 10: as views, o caminho do 500, a corrida do CPF, o fuso e o espaço duro.


## Nada de abstração preventiva

O sistema não tem camada de serviço, não tem DTO, não tem interface para tudo, não tem `findBy()`.

**O que se paga.** Repetição pequena e visível. O site e a API montam o array de campos cada um do seu
jeito: `campo()` no formulário, `texto()` no JSON. A conversão de `nome_genitora` para `nomeGenitora`
aparece em dois métodos. Se aparecer um terceiro consumidor, alguém vai copiar a terceira vez.

**O que se ganha.** Cada classe tem um chamador identificável. `ControladorApi` só existe porque
existe `/api`. `Resposta` não tem interface porque tem uma implementação. `validar()` não tem classe
porque é uma função. E não há camada de serviço porque não haveria nada dentro dela: o fluxo é
controlador, validação, repositório, e uma camada no meio só repassaria argumentos.

O capítulo 9 deu a medida exata desse custo. A segunda tarefa pedia acrescentar `quantas(): int` à
interface `Pessoas` sem chamar em lugar nenhum. O resultado: duas classes editadas, suíte verde, zero
uso. Interface maior que o uso é imposto para quem implementa, e o preço aparece no dia em que uma
implementação nova precisa existir.

**Quando mudar.** Quando o segundo caso de uso tiver regra diferente. Hoje site e API validam igual e
respondem formatos diferentes; por isso não há serviço. No dia em que a API permitir trocar o CPF e o
site não, a regra deixa de ser uma, e aí a camada que hoje seria passagem vira lugar de decisão. O
gatilho é a divergência de regra, não o número de controladores.

Duas diferenças entre site e API estão nomeadas no capítulo 10 e ficam para depois. `atualizar()` devolve
`void`, então o site responde 302 a um id que não existe, enquanto a API pergunta antes com `porId()`, e
sobra uma corrida de milissegundos entre a pergunta e o `UPDATE`. Mudar a interface para devolver `bool`
resolve as duas de uma vez. Não foi feito porque nenhum requisito pediu: com uma pessoa editando por vez,
o silêncio não aparece. No dia em que aparecer, o teste vem antes, como sempre.

## Nada de esquema automático

`criarEsquema($pdo)` roda em toda requisição, com `CREATE TABLE IF NOT EXISTS`, desde o capítulo 8. Não
há migração, não há versão de esquema, não há passo de instalação separado.

**O que se paga.** O esquema só sabe criar. `CREATE TABLE IF NOT EXISTS` não acrescenta coluna a uma
tabela que já existe. Isso significa que mudar o modelo em um banco com dados não acontece: o `CREATE`
passa em silêncio, e a primeira consulta que usa a coluna nova falha com `no such column`. A suíte não
pega, porque `preparar()` apaga o arquivo do banco antes de cada teste e o esquema nasce do zero. A
terceira tarefa do capítulo 8 mostrou o sintoma: acrescentar `data_nascimento` deixou a suíte HTTP verde,
porque o banco de teste era novo.

O DDL também está no caminho quente. Custa 8 µs, e o capítulo 8 foi honesto: o problema não é o custo, é
o verbo. Criar tabela é operação de instalação, e instalação não deveria acontecer a cada visita.

**O que se ganha.** Rodar o projeto é `docker compose up`. Não há passo de migração para esquecer, nem
ordem de arquivos para respeitar, nem estado intermediário. Para um exemplo que precisa funcionar na
máquina de quem lê em dois minutos, isso vale mais do que a disciplina.

**Quando mudar.** No primeiro dado que valha preservar. A forma é conhecida: uma pasta `migracoes/` com
arquivos numerados (`001-cria-pessoas.sql`, `002-adiciona-data-nascimento.sql`), uma tabela
`schema_version` com o último número aplicado, e um comando que roda as pendentes antes de o Apache
subir. O capítulo 8 já deixou o lugar: `criarEsquema()`, em `banco.php`, é o embrião desse comando. O que
falta é o dia em que existe produção.

## Como uma decisão envelhece

Nenhuma das decisões acima é permanente, e nenhuma delas é errada em si. O que envelhece é o contexto.
Quatro sinais avisam que a hora chegou.

**Você copia e cola a mesma regra pela terceira vez.** A segunda cópia é aceitável. A terceira é o
momento de dar nome à regra, e o capítulo 7 mostrou o formato: função pura, entrada por parâmetro,
dependência por `callable`.

**Você não consegue responder a uma pergunta sem abrir três arquivos.** Abrir três é normal; abrir três
e não saber qual deles decide é o sinal. Foi o que o capítulo 4 chamou de complexidade acidental: o
código sabe a resposta, mas escondeu o endereço.

**O mesmo defeito volta.** Um defeito corrigido duas vezes no mesmo lugar é uma fronteira faltando. O
capítulo 9 resolveu isso para o SQL: em vez de seis comandos espalhados, um arquivo que responde pelas
perguntas.

**A medida passou do limite.** 8 µs de DDL não doem. Vinte milissegundos de conexão por requisição doem,
e o capítulo 7 mediu. Número é argumento; "parece lento" não é.

O ciclo que o livro repetiu é sempre o mesmo: requisito, decisão, teste, medida. O requisito diz se a
peça deve existir. A decisão diz onde ela mora. O teste diz se ela funciona. A medida diz se ela pagou.
Quando o ciclo se fecha sem a primeira pergunta, aparece o que o capítulo 2 chamou de patternite: cinco
camadas de indireção para fazer o que dez linhas faziam. As caixas **PRINCÍPIO** dos capítulos 6 a 10 têm
duas partes fixas: o que o princípio **não** exige, e a seção **Aplicando**, com o método em passos. A
primeira existe exatamente por isso: a letra é resposta a uma dor, e sem a dor ela vira formulário para
preencher.

Vale uma confissão de escala. O projeto que deu origem a este livro tem mais peças do que o exemplo:
CORS configurado, um *presenter* separando o JSON do domínio, um tratamento de erro com códigos, um
front-end próprio em outra pasta. Não é vaidade de arquiteto. É o mesmo sistema com mais requisitos: duas
origens, dois clientes, um time maior. O exemplo do livro é o mesmo desenho com o que era indispensável
para ensinar. Se o seu sistema começar a parecer com aquele projeto e não com o `cap10/`, ótimo: significa
que os requisitos apareceram, e as seções acima dizem o que fazer quando eles aparecem.

## A conta do outro lado

O começo do capítulo disse que faltava o preço do que não foi feito. Faltava também o preço do que foi
feito, e ele não é zero em nenhuma linha. A tabela abaixo fecha a conta das cinco letras em sete
aplicações, as seis caixas **PRINCÍPIO** dos capítulos 6 a 10 mais a volta do S no capítulo 10: a dor
que cada uma atendeu, o que comprou e o que custou.

| Momento | A dor | O que comprou | O que custou |
| --- | --- | --- | --- |
| **S**, cap. 6 | dois donos no mesmo `index.php`: quem pede tela e quem pede regra | 269 linhas viram 195 mais 104, e um pedido de layout abre `views/` | quatro arquivos novos, um `require` a mais e `e()` em cada `echo` |
| **D**, cap. 7 | `validar()` buscava `$pdo` no escopo global e dependia do SQLite | a regra roda sem banco, sem Apache e sem entrada | um `callable` na assinatura e um comentário dizendo o que ele recebe |
| **D**, cap. 8 | o `require` do `index.php` abria banco e rodava DDL | `abrirBanco()` constrói, `criarEsquema()` recebe, e incluir não executa nada | um arquivo de 31 linhas e dois nomes novos para aprender |
| **I**, cap. 9 | a interface guarda-chuva, dez métodos para seis perguntas | seis métodos para seis chamadores, nenhum imposto a quem implementa | cada método custa três lugares: banco, dublê e caso de contrato |
| **L**, cap. 9 | um dublê podia mentir sem ninguém notar | um contrato de doze casos que roda no banco e na memória | doze asserções a cada mudança de interface, e nenhum detalhe no contrato |
| **O**, cap. 10 | a cadeia de `if` sobre `$acao`, um por ação | dez rotas em tabela, e a rota onze não toca nas dez anteriores | um roteador de 108 linhas e uma closure por rota nova |
| **S**, cap. 10 | dois donos de verdade: quem consome HTML e quem consome JSON | `site.php` e `api.php`, 128 e 109 linhas, nenhum dos dois imprime | cinco arquivos por requisição, e a resposta vira objeto antes da saída |

: O balanço das sete aplicações. {.inteira}

A coluna do custo é a que os livros de padrão omitem. Custo não é defeito: é o preço de um ganho, e a
conta fecha quando o gasto acontece uma vez e o benefício é cobrado a cada pedido. O `require` do
capítulo 6 aparece em um arquivo e economiza uma leitura em toda mudança de layout, enquanto o sistema
existir. O `callable` do capítulo 7 custou um parâmetro e um comentário; em troca, a regra mais delicada
do cadastro roda sem banco, e o mesmo `validacao.php` serve HTML e JSON três capítulos depois, com
`diff` vazio.

A leitura útil da tabela é a comparação entre as linhas. O que se comprou no capítulo 6 foi espaço; no
7 e no 8, foi direção, quem depende de quem; no 9, foi contrato; no 10, foi ponto de extensão. As letras
resolvem problemas diferentes e não se aplicam na mesma proporção: duas linhas de S, duas de D, uma de
I, uma de L, uma de O. Quem tenta aplicar as cinco por igual produz o formulário que a seção anterior
descreveu.

E se um desses custos doer mais que o ganho, o remédio não é desfazer o corte. É a pergunta do capítulo 2:
quantos arquivos você abre para entender uma requisição? Quando a resposta piora, a camada nova não pagou,
e o caminho de volta é o mesmo da ida, com teste na mão.

As provas estão nos passos numerados de cada capítulo. Três comandos, no estado final do projeto:

```bash
$ cd exemplos/cap07 && grep -n 'global\|\$_POST\|\$_GET\|\$pdo' app/validacao.php
6: * Regras do cadastro. Nada aqui abre conexão, lê superglobal ou imprime HTML:
$ cd ../cap08 && grep -rn 'new PDO' app/
app/banco.php:15:    return new PDO('sqlite:' . $caminho, null, null, [
$ cd ../cap10 && grep -c '\$roteador->\(get\|post\|put\|delete\)' app/servidor.php
10
```

A primeira saída é um comentário; fora dele, a contagem é zero. A segunda é uma ocorrência, no único
lugar que constrói. A terceira é dez, e o número não muda quando uma rota entra. Nenhuma delas mede
qualidade. Todas medem se a decisão continua de pé, meses depois, quando ninguém mais lembra por que ela
foi tomada.

Letra sem dor é formulário. Dor sem conta é desabafo. O que sobrevive às duas cabe em sete frases, e é
o que fecha o livro.

## O que fica deste livro

Sete ideias sobrevivem ao código, e nenhuma delas depende de PHP.

- **Requisito antes de padrão.** Padrão é vocabulário para uma decisão que já existe, não formulário para
  preencher. Sem chamador, sem requisito, sem problema, não há decisão a tomar.
- **Teste antes de tesoura.** Refatorar sem rede é apostar. O capítulo 5 não moveu uma linha; escreveu o
  mapa primeiro, e só então o capítulo 6 cortou.
- **Fronteira com nome.** Cada arquivo do capítulo 10 responde uma pergunta, e o nome diz qual: `rotas`,
  `erros`, `http`, `site`, `api`, `pessoas`, `servidor`. Quando o nome precisa de "e" para descrever o
  conteúdo, a fronteira está no lugar errado.
- **Composição em um lugar.** `new PDO` uma vez, `new PessoasNoBanco` uma vez, `new ControladorSite` uma
  vez. O resto pede. Quem monta é o único que sabe o que é concreto.
- **Interface do tamanho do uso.** Seis métodos, seis chamadores no capítulo 9. `inserir()` mudou no 10
  porque um chamador novo precisava do id. Método sem chamador é imposto para quem implementa.
- **Status é contrato.** 201 com `Location`, 204 sem corpo, 422 com campos, 405 com `Allow`. O cliente lê
  o número antes de ler o texto, e o número não muda de significado entre versões.
- **O que não fazer é decisão.** Este capítulo inteiro. Cada "não" tem preço, gatilho e data de validade,
  e o trabalho de engenharia é saber qual dos dois lados da conta está crescendo.

O sistema final está em `exemplos/cap10/`, e roda assim:

```bash
$ cd exemplos/cap10
$ docker compose up -d
$ docker compose run --rm unidade     # 15 grupos, 139 casos
$ docker compose run --rm testes      # 27 testes
```

Vale mexer. Troque o 422 por 400 e veja duas falhas. Tire o `Location` e veja uma. Apague o ramo do 405
e veja a suíte apontar o roteador. É assim que se aprende onde a rede está: puxando o fio e vendo o que
acende. O código não é vitrine; é um sistema que funciona, com as decisões à mostra, inclusive as que
ficaram de fora.

