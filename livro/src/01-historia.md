# 1. Dos relés às linguagens

Este capítulo não ensina a programar. Ele mostra de onde veio cada ferramenta que você usa sem
pensar: a variável, a função, o `if`, a classe, o `SELECT`. Cada uma nasceu para resolver uma dor
concreta de alguém que tentava fazer a máquina trabalhar.

Conhecer a dor serve para duas coisas. Primeiro, você entende por que a ferramenta tem essa forma e
não outra. Segundo, você aprende a perguntar o preço. Toda abstração esconde alguma coisa e cobra
alguma coisa, e o livro inteiro trata desse troco.

São oitenta anos entre o primeiro relé que somava e o framework que se atualiza pela internet
enquanto você almoça. A história cabe em uma tarde de leitura.

## Um interruptor que faz lógica

Em 1854, George Boole publicou *An Investigation of the Laws of Thought* e transformou lógica em
álgebra: proposições verdadeiras e falsas, as operações `E`, `OU`, `NÃO`, e regras para combiná-las.
Era matemática pura, sem aplicação prática à vista. Ficou oitenta anos na gaveta.

Em 1937, Claude Shannon defendeu a dissertação de mestrado dele no MIT, *A Symbolic Analysis of Relay
and Switching Circuits*. O título é seco. O conteúdo é uma das ideias mais úteis já publicadas: um
relé é um interruptor, e um interruptor é uma proposição. Contato fechado é verdadeiro. Contato aberto
é falso. Dois relés em série fazem `E`. Dois em paralelo fazem `OU`. Com isso, a álgebra de Boole
passou a descrever circuitos, e circuitos passaram a calcular qualquer coisa que a lógica descrevesse.

No mesmo ano, George Stibitz, engenheiro dos Bell Labs, montou na mesa da cozinha um somador de dois
bits com relés comprados na loja da esquina. Chamou de *Model K*, de *kitchen table*.

A brincadeira virou programa de pesquisa. Em novembro de 1939 os Bell Labs terminaram o Complex
Number Calculator, que fazia contas com números complexos. Em setembro de 1940, durante um congresso
no Dartmouth College, Stibitz digitou comandos em um teletipo em New Hampshire e a máquina respondeu
de Nova York, a centenas de quilômetros, por linha telefônica.

Guarde a data. Mais de cinquenta anos antes do seu primeiro `curl`, alguém já usava um computador
remoto por uma conexão de rede. A interface era um teletipo, o meio era o telefone e o resultado saía
impresso em papel. O conceito era o mesmo.

Na Alemanha, Konrad Zuse trabalhava sozinho no apartamento dos pais. O Z3, terminado em Berlim em
1941, tinha 2.600 relés, palavras de 22 bits e rodava a 5 ou 10 Hz. O programa vinha em fita de
celuloide perfurada. Zuse pediu dinheiro ao governo para trocar os relés por válvulas e ouviu que a
guerra não precisava daquilo.

Em 1998, Raúl Rojas mostrou que o Z3, com as limitações de memória da época, era equivalente a uma
máquina de Turing. Em outras palavras: aquele conjunto de relés podia calcular tudo o que qualquer
computador moderno calcula.

Zuse também desenhou, em 1945, a primeira linguagem de alto nível de que se tem notícia: o
Plankalkül. Nunca foi implementada na época. O mundo ficou sabendo em 1972, quando ele publicou o
trabalho.

O relé tinha um teto. A peça é mecânica: uma armadura que se move e encosta em um contato. Isso leva
milissegundos, gasta o contato e junta sujeira. Fazer um relé operar mil vezes por segundo é possível
no papel e impraticável na bancada.

::: conceito
**Abstração** é uma camada que esconde detalhe e entrega uma operação pronta. `somar(2, 3)` esconde
portas lógicas, tensão e memória. O preço aparece em três lugares: velocidade, memória e
entendimento. Abstração que esconde o que você precisa ver vira obstáculo. É por isso que o resto do
livro insiste na pergunta: **o que esta camada esconde, e eu preciso ver isso?**
:::

## A válvula e o primeiro eletrônico

A válvula termiônica troca a peça móvel por elétrons dentro de um tubo de vidro. Sem contato, sem
desgaste mecânico e milhares de vezes mais rápida. Ela derrubou o teto do relé e criou três problemas
novos: calor, tamanho e queima.

O ENIAC, terminado em 1945 na Universidade da Pensilvânia, é o retrato desse acordo. John Eckert e
John Mauchly o construíram para o Exército calcular tabelas de tiro de artilharia. Os números dão a
escala do problema:

| Item | ENIAC (1945) | Celular comum (2020) |
| --- | --- | --- |
| Componentes | 17.468 válvulas | bilhões de transistores |
| Peso | cerca de 30 toneladas | cerca de 200 gramas |
| Consumo | cerca de 150 kW | cerca de 5 W |
| Velocidade | 5.000 somas por segundo | bilhões de operações por segundo |

A soma levava 200 microssegundos. O Z3 precisava de segundos para uma conta parecida. A eletrônica
ganhava por milhares de vezes, e ganhava com um problema de manutenção embutido: válvula queima, e
com 17.468 delas o ENIAC vivia em manutenção.

E o programa continuava no cabo. Para mudar o cálculo, era preciso replugar painéis e girar chaves,
uma operação que levava dias. As seis mulheres que programavam o ENIAC passavam a maior parte do
tempo com o diagrama do problema na mão, decidindo onde cada acumulador entrava.

Betty Snyder Holberton, Kathleen Antonelli, Marlyn Meltzer, Frances Bilas Spence, Jean Bartik e Ruth
Teitelbaum fizeram o primeiro trabalho de programação de verdade da história e passaram décadas sem
crédito. A imprensa da época as fotografava como modelos ao lado da máquina, e Jean Bartik contou em
entrevista a expressão que usavam para elas: *refrigerator ladies*.

A lição técnica vem depois da humana. Programar mexendo no hardware não escala. Cada programa novo
era uma obra de dias, e cada erro de lógica custava outra sessão de cabos.

::: armadilha
Progresso não é linear. O ENIAC era eletrônico e milhares de vezes mais rápido que o Harvard Mark I,
de 1944, que era eletromecânico. O Mark I, porém, era confiável; o ENIAC queimava válvula toda hora.
Quem escolhe tecnologia escolhe um conjunto de defeitos. A pergunta útil nunca é "qual é a melhor",
é "qual defeito eu consigo administrar".
:::

## O programa muda de casa

Em junho de 1945, John von Neumann circulou um rascunho de 101 páginas: *First Draft of a Report on
the EDVAC*. A ideia central cabe em uma frase: **instruções e dados moram na mesma memória**.

Parece pouco. Muda tudo. Se o programa está na memória, ele é dado. Se é dado, pode ser copiado,
gravado em fita, carregado, alterado e apagado. Programar deixa de ser replugar cabos e passa a ser
escrever uma sequência de números em um meio qualquer.

Honestidade histórica: a ideia não era só dele. Eckert e Mauchly já discutiam algo parecido, Turing
descrevera uma máquina com fita em 1936 e Zuse tinha planos de programa armazenado. O rascunho saiu
com o nome de von Neumann e mais ninguém, o que incomodou os colegas por décadas. O nome "arquitetura
de von Neumann" ficou, mesmo sendo uma simplificação.

A primeira execução de um programa guardado na memória aconteceu em 21 de junho de 1948, na
Universidade de Manchester. A máquina era pequena, o pessoal a chamava de *Baby*, e o programa
procurava o maior divisor de `2^18`. Levou 52 minutos até o resultado.

Em 6 de maio de 1949, em Cambridge, o EDSAC de Maurice Wilkes entrou em serviço regular. Memória de
512 palavras de 17 bits em tubos de atraso de mercúrio, 11 kW de consumo e uma fila de pesquisadores
esperando a vez para rodar cálculo.

A partir daí aparece o objeto deste livro. Em 1951, Wilkes, David Wheeler e Stanley Gill publicaram
*The Preparation of Programs for an Electronic Digital Computer*, o primeiro livro sobre programação
da história. Ele trazia algo revelador para a época: uma **biblioteca de sub-rotinas**. Os autores
perceberam que todo mundo reescrevia as mesmas rotinas e decidiram distribuir as prontas.

Foi a primeira reutilização documentada de software, e é a mesma ideia que sustenta biblioteca,
framework e pacote hoje. Padrão de projeto, que aparece mais adiante no livro, é essa mesma
reutilização aplicada a decisões de projeto em vez de a trechos de código.

O software nasceu ali. No dia em que o programa passou a morar na memória, ele virou um artefato
separado da máquina, com cópias, versões e defeitos. Vinte anos depois a indústria daria nome ao
problema: crise do software. Este livro trata desse problema, e ele começou junto com a memória.

::: nota
Em 9 de setembro de 1947, operadores do Harvard Mark II encontraram uma mariposa presa em um relé. A
equipe colou o inseto no caderno de ocorrências com a anotação "first actual case of bug being
found". A palavra *bug*, com o sentido de defeito misterioso, já existia na engenharia elétrica havia
décadas. A mariposa virou lenda, não etimologia.
:::


## Instruções com nome

Escrever programa em binário tem um problema óbvio: ninguém lê. `10110000 00000011` pode significar
"carregue o valor 3 no registrador" ou qualquer outra coisa, dependendo da máquina.

A primeira melhoria foi trocar o número por um nome. Soma virou `ADD`, salto virou `JMP`, e endereço
de memória ganhou rótulo (`LOOP:`), resolvido por um programa chamado montador. O montador é tradutor
e contador: converte o mnemônico em código e calcula o endereço real de cada rótulo.

Linguagem de montagem resolveu a leitura e não resolveu o problema maior: **uma linha de assembly é
uma instrução de uma máquina específica**. Programa escrito para o IBM 704 não roda no UNIVAC. Trocar
de computador significava reescrever tudo, e nos anos 1950 computador novo era caro, programador era
caro e a conta de reescrever era feita em anos de trabalho.

Grace Hopper atacou essa conta por outro lado. Na Remington Rand, ela escreveu em 1952 o A-0, um
programa que traduzia notação simbólica para código de máquina, e chamou aquilo de *compilador*. A
ideia de que um programa podia escrever outro programa parecia suspeita para muita gente, e ela
passou a década seguinte defendendo que era só ferramenta.

O A-0 subiu um degrau, mas ainda com cara de máquina. Faltava o passo que daria nome à era: escrever
a conta do jeito que a conta é escrita.

## Fortran e a conta escrita como conta

Em 1954, John Backus, da IBM, escreveu um memorando pedindo dinheiro para um projeto improvável: uma
linguagem em que o programador escrevesse `Y = A*X + B` e a máquina traduzisse isso em código tão bom
quanto o que um especialista escrevia à mão.

A linguagem nasceu em 1957 com o nome FORTRAN, de *FORmula TRANslation*, para o IBM 704. O contexto
explica a pressa. O computador custava caro por hora, o programador custava caro por mês e a fila de
trabalho era grande. Se a linguagem fizesse o programa ficar pronto em uma semana em vez de um mês, o
ganho pagava qualquer ineficiência do código gerado.

Houve resistência interna. A objeção era razoável: compilador não sabe otimizar, o código vai ficar
lento, o cliente não vai aceitar. Backus respondeu medindo. O compilador do Fortran gerava, em laço
numérico, código que empatava com o escrito à mão. Em poucos anos, boa parte do que rodava no IBM 704
já era Fortran. A linguagem sobreviveu quase setenta anos e ainda roda modelo de clima.

O padrão se repete em toda a história: **abstração só vence quando o custo escondido fica abaixo do
ganho**. Se o código gerado fosse três vezes mais lento, o Fortran teria morrido em 1959. Ele não
morreu porque o compilador ficou bom.

| Dor de quem programava | Abstração que nasceu | Ano |
| --- | --- | --- |
| contato mecânico não passa de 10 Hz | válvula | 1945 |
| programar exige replugar cabos | programa armazenado na memória | 1945 a 1949 |
| ninguém lê binário | montador, rótulo, mnemônico | anos 1950 |
| programa só roda em uma máquina | linguagem de alto nível compilada | 1957 |
| a conta é escrita como fórmula | expressão e laço `DO` | 1957 |
| o fluxo de controle vira espaguete | bloco e estrutura de controle | 1960 a 1968 |
| a ordem física dos dados vaza no código | modelo relacional e SQL | 1970 a 1974 |
| estado e comportamento espalhados | classe e objeto | 1967 a 1980 |


## As outras linhas

A história não é uma linha única, é um leque. Cada ramo nasceu de um tipo diferente de problema.

**Lisp (1958).** John McCarthy, no MIT, queria manipular símbolo, não número: lista, expressão,
prova. Criou lista ligada, recursão, função como valor e, de quebra, a **coleta de lixo**. Coleta
automática de memória é a abstração que esconde o gerenciamento de memória inteiro, e ela só virou
padrão de mercado trinta anos depois, com Java. A formulação completa está em *Recursive Functions of
Symbolic Expressions and Their Computation by Machine* (1960).

**Algol (1960).** Um comitê internacional se reuniu em Zurique em 1958 e publicou o relatório do
ALGOL 60 em 1960, com Peter Naur como editor. Trouxe bloco, `begin`/`end`, recursão e `if`/`else` com
a sintaxe que você conhece. Trouxe também a **BNF**, a notação de Backus e Naur que descreve gramática
de linguagem de forma precisa. Quase não teve implementação comercial e virou ancestral de quase tudo
o que veio depois: C, Pascal, Java e JavaScript devem a ele a forma.

**Cobol (1960).** Na direção oposta, o setor de negócio queria programa que gerente conseguisse ler.
O COBOL nasceu do comitê CODASYL, formado em 1959, e da especificação publicada em 1960, com influência
direta do FLOW-MATIC de Grace Hopper. Verboso, cheio de `MOVE` e `PERFORM`, e ainda hoje processa
volume enorme de dinheiro em banco e governo. O **bug do milênio** foi a conta de uma decisão de 1960:
guardar o ano com dois dígitos para economizar espaço em cartão perfurado.

**Simula 67 e Smalltalk.** Ole-Johan Dahl e Kristen Nygaard, no centro de computação da Noruega,
faziam simulação de navio e precisavam representar entidade com estado próprio. O Simula I, de 1964,
trouxe a ideia. O Simula 67 trouxe classe, subclasse e herança, e com isso o vocabulário da orientação
a objetos. Alan Kay, no Xerox PARC, levou a ideia para o Smalltalk a partir de 1972, com uma escolha
radical: tudo é objeto e tudo se comunica por mensagem. O Smalltalk-80 espalhou o ambiente gráfico e o
modelo que C++, Java, C#, Python e PHP adotariam depois.

**C (1972).** Dennis Ritchie, nos Bell Labs, precisava de linguagem para escrever sistema operacional,
não aplicação. Assembly era o único jeito de programar um sistema, e era um jeito caro: cada máquina
nova exigia reescrever o Unix. O C foi a resposta mínima, alto nível suficiente para expressar
estrutura e baixo nível suficiente para falar com hardware. Em 1973 o Unix foi reescrito em C, e a
partir dali um sistema operacional pôde ser portado em vez de reescrito. O kernel do Linux, o
interpretador do PHP e o motor do seu navegador são feitos em C ou em algo que depende dele.

**SQL (1974).** Edgar Codd publicou em 1970 o modelo relacional, propondo que os dados fossem vistos
como tabelas e não como arquivos com ponteiro. Em 1974, Donald Chamberlin e Raymond Boyce apresentaram
o SEQUEL na IBM, para o projeto System R. A mudança de fundo era filosófica: o programa diz **o que**
quer, e o otimizador decide **como** buscar. Você não escreve o laço. Isso resolveu a dependência da
ordem física dos registros e criou um problema novo: quando o otimizador escolhe mal, o programa fica
lento por um motivo que não aparece no código.

::: conceito
Há duas direções para esconder a máquina. Uma sobe: esconde o hardware atrás de expressão, tipo e
estrutura (ALGOL, Lisp, Smalltalk). Outra desce: mantém o controle perto do hardware e paga com
verbosidade e risco (C, assembly). Linguagem boa combina as duas, e código bom sabe em qual delas
está trabalhando. Quando alguém diz "vamos abstrair mais", a pergunta honesta é: em qual direção?
:::

## A web repete a história mais rápido

A web é jovem e fez o mesmo percurso em vinte anos. Duas camadas dessa pilha nasceram sem projeto.
Rasmus Lerdorf escreveu o PHP em 1994 como um contador de visitas em Perl, reescrito em C para ser
mais rápido. Brendan Eich escreveu o JavaScript em dez dias, em maio de 1995, na Netscape, e a
linguagem foi padronizada como ECMAScript em 1997. Nenhuma das duas foi desenhada para o que faz hoje.

| Camada | Ano | Dor que resolveu |
| --- | --- | --- |
| HTTP e HTML | 1991 | documento entre máquinas diferentes |
| JavaScript | 1995 | comportamento sem recarregar a página |
| PHP | 1995 | HTML gerado no servidor |
| CSS | 1996 | aparência separada do conteúdo |
| DOM | 1998 | a página como estrutura, não texto |
| REST | 2000 | API descrita sobre o HTTP existente |
| JSON | 2001 | dado sem o peso do XML |

: As camadas da web, e a dor que cada uma resolveu. {.inteira}

Nenhuma dessas camadas foi projetada junto com as outras, e todas continuam em uso. É o assunto do
capítulo 4. **Software que cresce por acúmulo funciona e apodrece do mesmo jeito.** Você vai escrever
um cadastro de pessoas em um arquivo só, vai ver o arquivo funcionar, e vai passar os capítulos
seguintes desmontando o acúmulo.

## O que fica deste capítulo

- Toda abstração nasceu de uma dor concreta de quem programava, não de elegância.
- Abstração esconde detalhe e cobra preço em velocidade, memória ou entendimento. O Fortran venceu
  porque o preço ficou baixo, e o mesmo teste vale para o framework que você escolhe hoje.
- O programa passou a morar na memória entre 1945 e 1949. Ali o software virou algo que se copia, se
  altera e se mantém, e ali nasceu o problema deste livro.
- Linguagem de alto nível não eliminou o hardware. Mudou quem precisa pensar nele.
- As linguagens da web nasceram pequenas e cresceram por acúmulo. O acúmulo é o que apodrece.

O próximo capítulo pega a história no ponto em que o software deixou de caber na cabeça de uma pessoa
e a indústria começou a inventar método: camada, teste, domínio, serviço.

::: maos
Faça a arqueologia de três camadas em um projeto seu, de qualquer tamanho. Para cada uma, escreva qual
dor ela resolveu, qual preço ela cobra e quem decidiu usá-la. A terceira resposta costuma ser a mais
desconfortável: muitas vezes ninguém decidiu nada.

Se preferir começar pelo livro, espere o capítulo 4. Ele tem o sistema inteiro em um arquivo. Leia,
tente explicar em voz alta o que cada parte faz, e só então compare com a análise que vem depois.
:::

