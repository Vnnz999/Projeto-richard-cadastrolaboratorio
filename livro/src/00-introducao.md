# Introdução

Este livro é sobre escrever software para a web. E sobre o que acontece com esse software depois do
terceiro mês, quando ele já tem dono, usuários e defeitos.

A promessa é simples. No fim do livro você terá construído um sistema completo, visto esse sistema
apodrecer e refeito o mesmo sistema, passo a passo, até que ele fique fácil de mudar. No caminho
aparecem os padrões de projeto da Gangue dos Quatro e os cinco princípios que Robert C. Martin
reuniu na sigla SOLID. Nada de decoreba. Cada conceito entra no capítulo em que você já sentiu o
problema que ele resolve.

## Por que programação web

Toda tecnologia de distribuição de software já teve seu momento. Disquete, CD-ROM, instalador de
700 MB, atualização que obrigava o cliente a reiniciar o computador. A web ganhou essa disputa por
um motivo bobo de tão forte: **o canal de distribuição já está instalado em todo lugar**.

Um endereço. Um navegador. Zero instalação. Se você publica uma correção às 15h, metade dos seus
usuários já está com a correção às 15h01. Nenhuma outra plataforma entrega isso com o mesmo custo
de entrada. É por isso que banco, escola, hospital, loja e órgão público continuam migrando
sistemas para a web, mesmo quando a interface fica pior que a do aplicativo nativo que ela
substituiu.

Mas a web é generosa com quem começa e cruel com quem cresce. O mesmo HTML que qualquer pessoa
aprende em uma tarde é servido por sistemas que lidam com concorrência, latência, sessão,
consistência, autenticação, autorização, cache, ataque e compatibilidade entre navegadores. Entre
"funciona na minha máquina" e "funciona para dez mil pessoas ao mesmo tempo" existe um vão. É nesse
vão que a maioria dos projetos morre, e é ele que este livro percorre.

::: nota
Arquitetura aparece rápido na web. Um erro de acoplamento em um aplicativo desktop pode levar anos
para cobrar a conta. Na web ele cobra no primeiro deploy, quando ninguém consegue mexer em nada sem
quebrar outra coisa.
:::

Tem também um motivo pessoal. Programação web é por onde o programador brasileiro costuma entrar no
mercado. É onde há mais vaga, mais projeto e mais código legado esperando alguém que entenda o que
está escrito ali. Aprender a organizar esse código não é luxo. É a diferença entre passar seis meses
mantendo um sistema e passar seis meses reescrevendo o mesmo sistema pela terceira vez.

## O problema central: complexidade

Em 1975, Frederick Brooks publicou *The Mythical Man-Month* e escreveu a frase que resume a
indústria de software: **complexidade é o inimigo**. Onze anos depois, no artigo *No Silver Bullet*,
ele dividiu essa complexidade em duas:

- **essencial**: a dificuldade que vem do problema. Validar um CPF. Garantir que dois cadastros não
  tenham o mesmo documento. Decidir o que fazer quando o RG é obrigatório para uma pessoa e
  opcional para outra;
- **acidental**: a dificuldade que vem de *como* resolvemos o problema. Nome ruim, arquivo de 800
  linhas, dependência escondida, um pedaço de SQL no meio do HTML.

Nenhuma ferramenta elimina a complexidade essencial. Ela é o trabalho. Padrões de projeto e
princípios de design atacam a complexidade acidental, e essa é a única parte que está sob o nosso
controle.

::: conceito
**Software rot** (ou *design decay*): sistema não quebra de uma vez, ele apodrece. Cada correção
rápida, cada `if` a mais, cada função que "só desta vez" faz duas coisas empurra o sistema um passo
na direção do intocável. O sintoma clássico é o medo. Ninguém mexe no arquivo porque ninguém sabe o
que ele faz.
:::

Existe uma medida prática para isso, e ela é desconfortavelmente simples: **quanto tempo leva para
entender o que este código faz**. Programador passa a maior parte do tempo lendo, não escrevendo.
Um sistema em que ler é barato aceita mudança. Um sistema em que ler é caro só aceita reescrita. E
reescrita, na prática, quase nunca acontece.

## Padrões de projeto e a Gangue dos Quatro

Em 1977, o arquiteto Christopher Alexander publicou *A Pattern Language*, um catálogo de soluções
recorrentes para problemas recorrentes de construção civil. O padrão da varanda. O padrão do caminho
que atravessa o jardim. A ideia central não era originalidade. Era reaproveitar solução que já tinha
sido testada muitas vezes em contexto parecido.

Dezessete anos depois, quatro programadores publicaram *Design Patterns: Elements of Reusable
Object-Oriented Software*: Erich Gamma, Richard Helm, Ralph Johnson e John Vlissides, apelidados de
*Gang of Four* (GoF). O livro catalogou **23 padrões**, divididos em três famílias:

| Família | Preocupação | Exemplos do catálogo |
| --- | --- | --- |
| **Criação** | como os objetos são construídos | Factory Method, Abstract Factory, Builder, Singleton |
| **Estrutura** | como objetos se compõem | Adapter, Facade, Decorator, Composite, Proxy |
| **Comportamento** | como objetos colaboram | Strategy, Observer, Template Method, Command, State |

Cada padrão do catálogo tem a mesma anatomia: **nome**, **problema**, **solução** e
**consequências**. A última é a que quase todo mundo esquece, e é a que separa um padrão de uma
receita de bolo. Ela diz o que você ganha e o que você paga.

::: conceito
Padrão de projeto não é um trecho de código para colar. É **vocabulário** para uma decisão de
design, com preço conhecido. Dizer "vamos usar um Adapter aqui" comunica em três palavras que
existe uma incompatibilidade de interfaces e que nós vamos isolá-la em um ponto só.
:::

Este livro usa vários padrões do catálogo, e você vai reconhecê-los pelo nome quando chegarmos lá.
O `PdoPessoaRepository` é um **Adapter** entre o PDO e o domínio. O `ui.js` é uma **Facade** sobre
os módulos de formulário, tabela e mensagem. O roteador usa **Strategy**, com uma função por rota.
O `Connection::create()` é uma **Factory**. A lista de rotas é um **Front Controller**. E
`PessoaRepository` segue o padrão **Repository**, que Martin Fowler catalogou em *Patterns of
Enterprise Application Architecture* (2002), fora do livro do GoF.

Um detalhe histórico. O catálogo do GoF é de 1994, escrito para C++ e Smalltalk, antes da web
comercial. Vários daqueles padrões existem para compensar limitação de linguagem estática e de
sistema sem rede. Em JavaScript e PHP modernos, alguns continuam essenciais e outros viraram peso
morto. Este livro usa os que pagam o próprio custo e diz em voz alta quando decide não usar.

::: armadilha
O maior risco de estudar padrão é a **patternite**: a vontade de usar todos. Um projeto com
Factory, Abstract Factory, Singleton, Strategy e Observer em 300 linhas não é um projeto orientado
a padrões. É um projeto com cinco camadas de indireção para fazer o que dez linhas fariam. Padrão
existe para **reduzir** acoplamento. Se aplicar o padrão aumenta o número de arquivos que você
precisa abrir para entender uma requisição, o remédio virou doença.
:::


## Uncle Bob e o SOLID

Robert Cecil Martin, o **Uncle Bob**, é engenheiro de software, professor e autor. Assinou o
Manifesto Ágil em 2001, manteve por anos a coluna *Engineering Notebook* na *C++ Report* e escreveu
três livros que quase todo time de desenvolvimento tem na estante: *Clean Code* (2008), *The Clean
Coder* (2011) e *Clean Architecture* (2017).

A parte que interessa aqui começou antes dos livros. Em 2000, Martin publicou o artigo *Design
Principles and Design Patterns* com cinco princípios que ele vinha defendendo contra um problema
específico: sistema orientado a objetos que fica rígido, frágil e imóvel. A sigla **SOLID** veio
depois, criada por Michael Feathers com as iniciais dos cinco:

| Letra | Princípio | Em uma frase |
| --- | --- | --- |
| **S** | Single Responsibility | um módulo deve ter um, e apenas um, motivo para mudar |
| **O** | Open/Closed | deve ser possível estender comportamento sem editar o que já funciona |
| **L** | Liskov Substitution | um subtipo precisa poder substituir o tipo base sem surpresas |
| **I** | Interface Segregation | ninguém deve depender de métodos que não usa |
| **D** | Dependency Inversion | dependa de abstrações, não de implementações concretas |

Dois desses princípios não nasceram com Martin. **L** vem da formalização de Barbara Liskov (1987) e
**O** foi formulado por Bertrand Meyer em *Object-Oriented Software Construction* (1988). Martin
juntou os cinco em uma narrativa única sobre **dependências**. Todos tratam da mesma pergunta: quem
depende de quem, e o que acontece quando alguém precisa mudar.

::: conceito
A formulação original de SRP quase sempre é citada errado, como "uma classe deve fazer uma coisa
só". Martin escreveu "um motivo para mudar". Em *Clean Architecture*, motivo quer dizer **pessoa**:
o financeiro, o jurídico, o time de cadastro. Uma classe que atende dois atores muda por demanda de
dois donos diferentes, e é aí que nasce o conflito.
:::

::: armadilha
SOLID não é lei, e Martin nunca disse que era. Os cinco princípios são **heurísticas para achar
ponto de mudança**, e toda abstração tem preço: mais arquivo, mais indireção, mais coisa para
aprender. Aplicar SOLID em um script de 40 linhas que roda uma vez por mês é over-engineering tão
ruim quanto o monólito que ele tenta evitar. O capítulo 11 é dedicado aos casos em que decidimos
**não** aplicar.
:::

Também é honesto dizer o que o SOLID não resolve. Ele não substitui teste, não define arquitetura de
implantação, não decide se o sistema deve ser monolítico ou distribuído e não impede uma equipe de
escrever código ruim com nome bonito. Ele responde uma pergunta bem mais modesta e bem mais útil:
**quando este arquivo mudar amanhã, quantos outros vão ter que mudar junto?**

## Como este livro funciona

Existe **um único sistema** do começo ao fim: um cadastro de pessoas com nome, CPF, RG e nome da
genitora. Ele é pequeno o bastante para caber na sua cabeça e grande o bastante para mostrar todos
os problemas que interessam: validação, unicidade, persistência, API, interface e erro.

O percurso é este:

1. os capítulos 1 a 3 dão o contexto: história, técnicas e fundamentos da web;
2. o capítulo 4 escreve o sistema inteiro em **um arquivo**, e ele funciona;
3. o capítulo 5 não corta nada: constrói a rede que permite cortar;
4. os capítulos 6 a 10 refatoram o arquivo atrás de um **princípio nomeado**, sem quebrar nada;
5. o capítulo 11 fecha com o que decidimos **não** fazer, e com a conta do que foi feito.

Os princípios não caem um por capítulo, e é melhor que seja assim: um deles volta em dois capítulos, e
outro só aparece quando existe mais de uma implementação da mesma pergunta. O mapa é este:

| Letra | A dor no arquivo | Onde o livro trata | A peça que resolve |
| --- | --- | --- | --- |
| **S** | HTML, regra e banco no mesmo arquivo, mudando por dois donos | 6, e de novo no 10 | `views/`, depois `Requisicao`, `Resposta` e `erros.php` |
| **O** | cada ação nova engorda o `if/elseif`; responder JSON exigiria copiar o bloco | 10 | a tabela de rotas e o `FallbackResource` |
| **L** | um substituto que não cumpre as mesmas promessas do original | 9 | o contrato de doze casos nas duas implementações |
| **I** | interface de repositório genérica, com métodos sem chamador | 9 | `Pessoas`: seis métodos, seis chamadores |
| **D** | `global $pdo` e `$_POST` dentro da regra | 7 e 8 | `callable`, raiz de composição, e a interface no 9 |

: Os cinco princípios e onde cada um entra no cadastro. {.inteira}

Cada um deles aparece no capítulo em uma caixa **PRINCÍPIO**, com a definição, a fonte original, o que a
peça satisfaz e o que o princípio **não** exige. A caixa é seguida por uma seção **Aplicando**, com o
método em passos: como achar a dor, como decidir o corte e como provar que ele funcionou. A parte do "não
exige" é a que evita a patternite: quase todo excesso de projeto nasce de ler a letra como obrigação, em
vez de resposta a uma dor.

Cada capítulo de refatoração tem as mesmas partes, para você sempre saber onde está:

| Parte | O que ela faz |
| --- | --- |
| **Abertura** | o número que muda: linhas, arquivos, casos de teste |
| **A dor** | o trecho que dói, citado com endereço, e o custo de mudá-lo |
| **O princípio** | a letra, a definição com a fonte, o que ela não exige |
| **Aplicando** | o método em passos, com a verificação de cada passo |
| **O corte** | a mudança em si, com o código inteiro no papel |
| **Antes e depois** | o mesmo ponto nos dois estados |
| **A prova** | a suíte rodando, com a saída real |
| **Armadilhas** | onde esse princípio é mal aplicado |
| **Três tarefas** | o que fazer com as próprias mãos no fim |

: As partes de um capítulo de refatoração. {.inteira}

## O caminho, capítulo por capítulo

| Capítulo | O que você leva dele |
| --- | --- |
| **1** | como a programação saiu de relés e válvulas para as linguagens de alto nível, e por que cada abstração nasceu |
| **2** | a evolução das técnicas: monólito, camadas, TDD, DDD, distribuído, assistido por IA |
| **3** | o mínimo de web que o livro usa: HTTP, REST, JSON, CORS, DOM, ES Modules, containers |
| **4** | o sistema completo em um arquivo, funcionando, e a análise do que está errado nele |
| **5** | a suíte de testes que mede comportamento e torna o corte seguro |
| **6** | a primeira tesoura: o HTML sai, e a tela deixa de morar no arquivo da regra |
| **7** | a regra recebe a pergunta em vez de buscar o banco, e roda sem servidor |
| **8** | a conexão ganha um dono, e o esquema do banco ganha teste sem Apache |
| **9** | o SQL sai do fluxo e vira coleção, com duas implementações do mesmo contrato |
| **10** | site e API no mesmo sistema: rotas como dado, erro em um lugar só |
| **11** | quando **não** aplicar nada disso |

::: maos
Todo o código do livro aparece no papel, completo. Você **não precisa** de repositório, de internet
nem de conta em serviço nenhum para acompanhar. Os capítulos 4 a 10 têm as listagens inteiras, e
cada passo termina com o comando que prova que o sistema continua funcionando.

Digitar o código vale mais que copiar. Erro de digitação é o melhor professor de sintaxe que existe.
:::

Pré-requisito honesto: saber programar em pelo menos uma linguagem, entender o que é uma função e um
laço e não ter medo de terminal. Docker ajuda, mas os capítulos 1 a 3 não dependem dele. Se você
nunca escreveu HTML, o capítulo 3 cobre o suficiente para o resto do livro.

::: nota
**Como este livro foi escrito.** O texto, o código e os testes foram produzidos com auxílio de
inteligência artificial. O agente Cline, rodando modelos da DeepSeek, escreveu os rascunhos e as
listagens. Eu defini o percurso, revisei cada trecho, executei cada comando e conferi cada resultado
no papel e na tela.

O crédito é parte da honestidade: dizer quem fez o quê e provar o que se afirma. Toda listagem deste
livro foi executada antes de ir para a impressão, e o que não passou por teste está dito no texto. Os
riscos dessa forma de trabalhar são assunto da última seção do capítulo 2. A regra vale para o livro
e para o seu trabalho: **não confie em código que você não consegue explicar**, venha ele de quem
vier.
:::

