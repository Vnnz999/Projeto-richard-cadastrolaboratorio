# 2. Técnicas: como o software ganhou método

O capítulo anterior terminou no ponto em que o software deixou de caber na cabeça de uma pessoa. Dali
em diante, a indústria começou a inventar método.

Este capítulo conta essa invenção em seis respostas, na ordem em que apareceram: monólito, camadas,
teste automatizado, domínio, sistema distribuído e, por último, código assistido por inteligência
artificial. Cada uma resolveu uma dor concreta e cobrou um preço.

A regra do Fortran vale para todas. **Abstração só vence quando o custo escondido fica abaixo do
ganho.** Quando alguém lhe vender uma técnica, faça três perguntas: qual dor ela resolve, qual preço
ela cobra e quem decidiu adotá-la. A terceira costuma ter a resposta mais constrangedora.

::: conceito
**Técnica não é ferramenta.** Ferramenta é o que você instala. Técnica é o que você faz com ela e o
que você se recusa a fazer. Duas equipes com o mesmo framework produzem sistemas opostos, porque a
diferença está no método, não no gerenciador de dependências.
:::

## O monólito é o começo honesto

Todo sistema começa como um programa só. Um servidor, um processo, um banco, um deploy. Você abre o
código, entende o que ele faz e muda. Enquanto o sistema é pequeno, essa é a forma mais barata de
existir, e não existe alternativa melhor.

Foi assim com o Unix, com o primeiro sistema de folha de pagamento e com quase todo site que você
usa. O Stack Overflow rodou por anos com um punhado de servidores e uma aplicação ASP.NET única. O
Shopify mantém até hoje o núcleo do produto em um monólito Ruby, com milhões de linhas de código, e
considera isso uma decisão de engenharia, não uma dívida.

A palavra virou insulto depois de 2014, quando *microservices* ficou famosa. Antes disso, ninguém
precisava de nome para o jeito normal de fazer software. Martin Fowler publicou dois textos curtos
em 2015 que valem a leitura: *MonolithFirst* e *MicroservicePremium*. O primeiro diz para começar
monolítico, porque a fronteira entre serviços só fica clara depois que o domínio é conhecido. O
segundo avisa que microserviço tem preço de entrada alto. Você paga antes de usar.

::: conceito
**Monólito** é uma unidade de implantação. Uma aplicação, um artefato, um processo de deploy. O termo
não diz nada sobre a organização interna do código. Um monólito pode ser um arquivo de três mil
linhas ou duzentos módulos bem separados dentro da mesma aplicação. O segundo caso tem nome próprio:
**monólito modular**, e é o que a maioria dos sistemas deveria ser.
:::

A confusão aparece porque existem três monólitos diferentes, e as pessoas tratam os três como se
fossem um.

| Monólito | O que está acoplado | Custo de quebrar |
| --- | --- | --- |
| de implantação | o processo de deploy | médio: exige infraestrutura |
| de código | as classes e funções | baixo: é refatoração |
| de dados | as tabelas e o banco | alto: exige migração e cuidado |

: Os três monólitos, que costumam ser confundidos. {.inteira}

Um sistema de cadastro de pessoas com dez mil registros não precisa de serviço distribuído. Precisa
de arquivo bem dividido. O capítulo 4 vai escrever esse sistema em um arquivo só, e vai funcionar.
O trabalho dos capítulos 5 a 10 é desmontar o monólito de código sem tocar no de implantação, porque
o de implantação nunca foi o problema.

O monólito que aparece no capítulo 4 é extremo de propósito. HTML, validação, SQL e resposta HTTP no
mesmo arquivo, na mesma função. Ele é o retrato de um sistema que cresceu por acúmulo, exatamente
como as camadas da web fizeram na década de 1990.

## Camadas: separar para poder trocar

A primeira técnica de organização foi a mais óbvia: separar o código pelo tipo de trabalho que ele
faz. Quem monta a tela não deveria saber SQL. Quem calcula a regra não deveria saber HTML.

O padrão mais antigo dessa ideia é o **MVC**. Trygve Reenskaug o descreveu em 1979, durante uma
temporada no Xerox PARC, para o ambiente Smalltalk. Model era o dado, View era a tela, Controller
ligava os dois. A ideia viajou vinte anos até a web e chegou torta.

Nas primeiras aplicações web, a página fazia tudo: lia o formulário, validava, consultava o banco e
montava o HTML. Em Java isso ficou conhecido como *Model 1*. Em 1999 apareceu o *Model 2*, com um
servlet controlando o fluxo e o JSP cuidando da apresentação. O Struts popularizou o desenho em 2000,
e o Rails o trouxe para o grande público em 2004, com o slogan *convention over configuration*.

Em paralelo, a indústria falava em **três camadas**: apresentação, negócio e dados. Martin Fowler deu
à ideia uma forma mais precisa em *Patterns of Enterprise Application Architecture* (2002), com a
camada de apresentação, a de domínio e a de acesso a dados. Cada camada conversa com a de baixo por
uma interface, e não sabe como ela funciona por dentro.

```{.diagrama}
     requisição HTTP
           │
           ▼
   apresentação     lê a entrada, valida formato, monta a saída
           │
           ▼
   domínio          decide o que é permitido, aplica a regra
           │
           ▼
   dados            SQL, arquivo, API de terceiro
```

O ganho é direto: trocar o banco não deveria mexer na regra, e trocar a tela não deveria mexer no
banco. O preço aparece quando a camada não tem trabalho próprio.

::: armadilha
**Camada que só repassa.** É o serviço que recebe a chamada, entrega para o repositório e não
decide nada. Aí você abre três arquivos para descobrir que a resposta é uma linha de SQL. Na
literatura isso tem nome: *architecture sinkhole*, o buraco por onde a requisição cai sem ser
processada. Camada só se justifica quando ela tem uma decisão para tomar.
:::

Não é à toa que arquiteturas em camadas evoluíram para desenhos com nome de forma geométrica: a
**hexagonal** de Alistair Cockburn (2005), também chamada de *ports and adapters*, e a **Clean
Architecture** de Robert Martin, artigo de 2012 e livro de 2017. As duas dizem a mesma coisa com
desenhos diferentes: o domínio fica no centro, e tudo que é detalhe (banco, HTTP, tela, fila) fica na
borda, ligado por uma interface.

```{.diagrama}
        HTTP            banco            fila
          │               │               │
     ┌────┴───────────────┴───────────────┴────┐
     │              adaptadores                │
     │   ┌─────────────────────────────────┐   │
     │   │     domínio (regras, tipos)     │   │
     │   └─────────────────────────────────┘   │
     └─────────────────────────────────────────┘
```

Este livro vai construir essa forma aos poucos, e não de uma vez. O capítulo 6 cria a primeira
fronteira, entre a página e o código que decide a regra; o capítulo 7 separa a regra do banco; e o
capítulo 10 fecha o desenho, com o domínio no centro e a montagem das dependências em um único lugar.

## Teste automatizado e TDD

Camada organiza o código. Não prova nada. A técnica que prova é o teste automatizado, e ela mudou a
profissão mais do que qualquer framework.

Antes dela, verificar software era trabalho manual. Uma pessoa abria a tela, preenchia o formulário,
conferia o resultado, anotava no papel e repetia tudo na semana seguinte. Esse roteiro de aceitação é
o que o capítulo 4 vai usar no fim, de propósito, para você sentir o problema. Com dez
funcionalidades são dez passos. Com cem, ninguém repete. A regressão deixa de ser feita e o sistema
apodrece em silêncio.

A automação começou em 1997, quando Kent Beck e Erich Gamma escreveram o **JUnit** num voo entre
Atlanta e Zurique, para testar código Java. O desenho era tão simples que virou família: xUnit em
quase toda linguagem. Sebastian Bergmann portou a ideia para PHP em 2001, com o **PHPUnit**.

O passo seguinte foi maior que a ferramenta. Em *Extreme Programming Explained* (1999) e depois em
*Test-Driven Development: By Example* (2002), Beck propôs inverter a ordem: escrever o teste **antes**
do código. O ciclo tem três estados e um nome:

| Estado | O que você faz | O que precisa acontecer |
| --- | --- | --- |
| **vermelho** | escreve um teste que falha | a falha é pelo motivo certo |
| **verde** | escreve o mínimo para passar | o teste passa, nada além disso |
| **refatora** | melhora o código | os testes continuam passando |

: O ciclo vermelho, verde, refatora. {.inteira}

A regra do "mínimo para passar" incomoda quem começa, porque parece perda de tempo. Ela tem uma
função prática: garante que o teste está testando alguma coisa. Se você escreve o código primeiro e o
teste depois, o teste nasce verde e você nunca viu o vermelho. Um teste que nunca falhou não prova
nada.

::: conceito
**TDD é técnica de projeto, não de teste.** Beck insiste nisso. Escrever o teste primeiro obriga você
a usar a API que ainda não existe, e é aí que o desenho errado aparece. Se testar uma função exige
montar sete objetos e um banco, o problema não é o teste: é o acoplamento da função. Teste difícil de
escrever é sintoma de projeto ruim, e o sintoma chega antes do prejuízo.
:::

Teste tem tipos, e a confusão entre eles causa bastante estrago. Mike Cohn organizou a ideia na
**pirâmide de testes** em *Succeeding with Agile* (2009): muitos testes de unidade na base, menos
testes de integração no meio e pouquíssimos testes de ponta a ponta no topo. A pirâmide invertida,
apelidada de *ice cream cone*, é o desenho que aparece quando a equipe automatiza só pela interface:
lento, frágil e caro de manter.

| Tipo | O que exercita | Custo | Velocidade |
| --- | --- | --- | --- |
| unidade | uma função ou classe, sem banco e sem rede | baixo | milissegundos |
| integração | duas ou mais peças reais, como código e banco | médio | segundos |
| ponta a ponta | o sistema inteiro pela interface | alto | minutos e falhas instáveis |

: Os três níveis de teste e o que cada um cobra. {.inteira}

Aqui entra o conceito que sustenta todos os capítulos de refatoração deste livro. Michael Feathers
publicou em 2004 *Working Effectively with Legacy Code* e definiu código legado de um jeito que
ninguém esquece: **código sem teste**. A definição não fala de idade nem de linguagem. Fala de
ausência de rede de proteção.

Feathers também deu o nome à ferramenta que este livro usa no capítulo 5: **teste de
caracterização**. Você não escreve o teste para provar que o código está certo. Escreve para
registrar o que ele faz hoje, inclusive os defeitos, antes de mexer nele. Se o comportamento mudar
sem intenção, o teste acusa.

Um exemplo pequeno, com a regra de CPF que vai aparecer no capítulo 4. A primeira versão confere só o
tamanho, e o teste mostra por que isso não basta.

**`cpf-teste.php`**

```php
<?php
// Teste do validador de CPF. Rode com: php cpf-teste.php

function cpfValido(string $cpf): bool
{
    return strlen(preg_replace('/\D+/', '', $cpf) ?? '') === 11;
}

$casos = [
    ['111.444.777-35', true,  'CPF válido'],
    ['111.444.777-36', false, 'dígito verificador errado'],
    ['111.111.111-11', false, 'sequência repetida'],
    ['123.456.789',    false, 'tamanho errado'],
];

$falhas = 0;

foreach ($casos as [$entrada, $esperado, $descricao]) {
    $obtido = cpfValido($entrada);
    $situacao = $obtido === $esperado ? 'OK   ' : 'FALHA';
    printf("[%s] %s\n", $situacao, $descricao);
    $falhas += $obtido === $esperado ? 0 : 1;
}

exit($falhas === 0 ? 0 : 1);
```

```bash
$ php cpf-teste.php
[OK   ] CPF válido
[FALHA] dígito verificador errado
[FALHA] sequência repetida
[OK   ] tamanho errado
$ echo $?
1
```

Dois testes vermelhos. A versão ingênua aceita `111.444.777-36`, que tem o dígito verificador errado,
e aceita `111.111.111-11`, que é a sequência mais digitada por quem quer enganar um formulário. Agora
o código cresce até o mínimo que faz os quatro passarem.

**`cpf-teste.php`** (versão final da função)

```php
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
```

Com a troca, os quatro casos passam e o programa termina com código 0. Esse zero importa: é ele que
faz um servidor de integração contínua reprovar o commit quando alguém quebra a regra. Teste que
termina bem mas não devolve código de erro não serve para automação.

::: armadilha
**Cobertura como meta.** Dizer "queremos 90% de cobertura" produz teste que executa linha, não teste
que verifica comportamento. A cobertura mais perigosa é a que passa sem olhar o resultado. Cobertura
é indicador de onde você **não** testou, nunca de qualidade do que testou.
:::

Teste automatizado cobra um preço conhecido. Ele precisa ser escrito, precisa ser mantido e pode
mentir. Teste que depende de data, de fuso ou de ordem de execução falha sem que o código tenha
problema, e a equipe aprende a ignorar a cor vermelha. Suíte instável é pior que suíte nenhuma,
porque destrói a confiança no único aviso que você tem.

## DDD: o vocabulário do problema

Camada e teste atacam a forma do código. Nenhum dos dois ataca o desentendimento. Boa parte dos
sistemas errados está tecnicamente correta e resolve o problema errado, porque quem programou
entendeu "cliente" de um jeito e quem pediu entendia de outro.

Eric Evans publicou *Domain-Driven Design* em 2003 propondo atacar isso pela linguagem. A ideia
central se chama **linguagem ubíqua**: o mesmo vocabulário tem que aparecer na conversa com o
especialista, no nome das variáveis, no nome da tabela e no texto do erro na tela. Se o cadastro
guarda "nome da genitora", o campo se chama `nomeGenitora` em todo lugar. Não vira `motherName`,
`nome_mae` e `responsavel` em três camadas diferentes.

O segundo conceito é **contexto delimitado** (*bounded context*): a fronteira dentro da qual um termo
tem um significado único. "Pessoa" no cadastro civil, "pessoa" no financeiro e "pessoa" no jurídico
são três coisas com atributos diferentes. Tentar criar uma classe `Pessoa` que sirva às três é o
caminho mais rápido para uma tabela de duzentas colunas.

Do lado do código, Evans catalogou um conjunto de tipos. Não são todos obrigatórios, e o livro aplica
só os que pagam o próprio custo:

| Conceito | Definição curta | Onde aparece neste livro |
| --- | --- | --- |
| **entidade** | objeto com identidade que continua a mesma ao mudar | `Pessoa`, identificada pelo `id` |
| **objeto de valor** | objeto definido pelos valores, sem identidade própria | `Cpf`, que guarda os dígitos e sabe se são válidos |
| **agregado** | grupo de objetos que muda junto, com uma raiz | a pessoa e seus dados, gravados como um todo |
| **repositório** | coleção de agregados, com cara de lista | `Pessoas`, com duas implementações, no capítulo 9 |
| **serviço** | regra que não pertence a um objeto só | validação dos campos obrigatórios |

: Os tipos táticos do DDD e onde eles entram no cadastro. {.inteira}

`Cpf` é o exemplo mais claro do livro. Ele não é uma string com um `if` solto em volta. É um tipo que
existe só se for válido, guarda os dígitos normalizados e esconde o cálculo dos verificadores. Quem
recebe um `Cpf` não precisa perguntar se está certo: se o objeto existe, a regra foi cumprida.

::: armadilha
**DDD de boutique.** Aprender o vocabulário e aplicar a parafernália: agregado em tudo, evento de
domínio para qualquer mudança, CQRS num CRUD de quatro campos, *event sourcing* num sistema que
poderia ser uma tabela. DDD é sobre entender o problema com quem vive dele. Sem conversa com o
especialista, o resto é decoração caríssima. E atenção: contexto delimitado **não** é sinônimo de
microserviço. Um contexto pode ser um pacote de arquivos dentro do mesmo processo, e quase sempre
deve ser.
:::

O preço do DDD é tempo de conversa. Exige alguém do negócio disponível para responder pergunta chata,
e exige que o programador admita que não entendeu. Em domínio raso, como "guardar três campos em uma
tabela", o retorno é pequeno. Em domínio com regra de verdade, como cálculo de imposto, apólice ou
cadastro com documento oficial, é a diferença entre um sistema que aceita mudança e um sistema que
precisa ser reescrito a cada mudança de lei.

## Distribuído: o preço da escala

Até aqui, tudo acontece dentro de um processo. A partir dos anos 1990, a indústria passou a quebrar
sistemas em pedaços que conversam pela rede. A primeira onda se chamou **SOA**, arquitetura orientada
a serviços, com SOAP, WSDL e o barramento de serviços (*ESB*) que prometia integrar tudo. A segunda
onda, a partir de 2014, se chamou **microserviços**. O artigo de James Lewis e Martin Fowler, de
março daquele ano, virou a referência. Docker tinha aparecido em 2013, o Kubernetes em 2014, e a
infraestrutura finalmente acompanhou a ideia.

O ganho é real e não é pequeno. Cada serviço pode ser implantado sozinho, escalado sozinho e mantido
por um time pequeno, dono do próprio pedaço. O que era um deploy por semana vira vinte por dia.

O preço também é real. Em 1994, Peter Deutsch, na Sun, listou os erros que todo programador comete ao
desenhar sistema em rede. James Gosling acrescentou o oitavo depois. São as **falácias da computação
distribuída**:

1. a rede é confiável;
2. a latência é zero;
3. a largura de banda é infinita;
4. a rede é segura;
5. a topologia não muda;
6. existe um único administrador;
7. o custo de transporte é zero;
8. a rede é homogênea.

Todas as oito são falsas, e o seu código é que paga. Uma chamada que falha precisa de nova tentativa,
e nova tentativa precisa de operação idempotente, para não cadastrar a mesma pessoa duas vezes. Uma
operação que grava em dois serviços precisa de saga ou de compensação, porque transação de banco não
atravessa a rede. Um erro que antes aparecia em um *stack trace* agora aparece em três logs com
relógios diferentes.

::: conceito
**CAP.** Em 2000, Eric Brewer afirmou numa conferência que um sistema distribuído não consegue
garantir ao mesmo tempo consistência, disponibilidade e tolerância a partição; dois, no máximo. Seth
Gilbert e Nancy Lynch provaram a conjectura em 2002. O teorema não é uma escolha de menu: a partição
de rede é fato, então na prática você escolhe o que fazer **quando** ela acontece. Brewer voltou ao
assunto em 2012 para corrigir o uso preguiçoso do teorema.
:::

O resultado mais comum de uma distribuição prematura tem nome: **monólito distribuído**. O sistema
tem dez serviços que só funcionam juntos, com um deploy que precisa ser coordenado nos dez, e agora
com latência de rede no meio. Você pagou o preço da distribuição e ficou com o acoplamento do
monólito. Sam Newman dedicou um livro ao problema, *Monolith to Microservices* (2019), e a primeira
recomendação é sempre a mesma: divida quando a dor for concreta.

| Você ganha | Você paga |
| --- | --- |
| deploy independente por serviço | operação de dez sistemas em vez de um |
| escala por parte, não o todo | latência e falha de rede em cada chamada |
| time dono do seu pedaço | consistência de dados entre serviços |
| isolamento de falha | observabilidade: log, métrica e rastreamento |

: O que a distribuição entrega e o que ela cobra. {.inteira}

Este livro faz uma escolha deliberada: **dois processos, não dez**, e só quando o segundo paga o que
custa. O cadastro do livro é um processo só, que responde HTML em `/` e JSON em `/api`, porque um
segundo processo traria CORS, *deploy* separado e latência para resolver um problema que ele não tem. O
projeto que deu origem ao livro tem os dois, e o capítulo 11 conta o que muda quando o segundo entra em
cena.

## Código assistido por IA

A técnica mais recente não veio da engenharia de software. Veio da estatística.

O autocompletar de IDE existe desde os anos 1990 e sempre foi uma lista de nomes: você digita `arr`,
a IDE sugere `array_map`. Em 2021, o GitHub apresentou o Copilot, construído sobre o modelo Codex da
OpenAI. Em vez de completar um nome, ele completava uma função inteira. Em novembro de 2022, o
ChatGPT colocou um modelo desse tipo em uma caixa de diálogo. Em 2023 e 2024, os assistentes
ganharam ferramentas: passaram a ler os arquivos do projeto, executar comandos e ver o resultado.
Esse último passo mudou o jogo, para o bem e para o mal.

Vale entender o mecanismo, porque ele explica o comportamento. O modelo prevê o próximo pedaço de
texto a partir do que está no contexto. Ele não executa o código, não consulta o seu banco e não
guarda memória do seu sistema além do que foi colado ou lido naquela sessão. O resultado é texto
plausível, e plausível não é o mesmo que correto. O modelo vai inventar um método que não existe no
PDO, uma opção de configuração que mudou de nome e uma biblioteca que ninguém publicou.

Esse último caso ganhou nome em 2025: **slopsquatting**. Um estudo apresentado na USENIX Security
naquele ano, com dezesseis modelos e mais de quinhentas mil amostras de código, encontrou quase um
quinto de pacotes recomendados que não existem. Pior: boa parte dessas invenções se repetia de
execução para execução. Um atacante lê o padrão, registra o pacote inventado no repositório público e
espera alguém instalar. O `composer require` que parecia inofensivo passa a baixar código de terceiro.

| O modelo ajuda de verdade | O modelo atrapalha |
| --- | --- |
| código repetitivo: CRUD, formulário, validação de formato | regra de negócio que ele não conhece |
| traduzir um trecho entre linguagens | decidir arquitetura e assumir o custo dela |
| explicar código antigo que ninguém quer ler | segurança: permissão, injeção, dado sensível |
| escrever o primeiro rascunho de um teste | qualquer coisa que exija execução e conferência |
| renomear, formatar e documentar | manter coerência entre vinte arquivos |

: Onde o código gerado por modelo costuma acertar e onde costuma errar. {.inteira}

A mudança de fundo é de natureza do trabalho. Antes, o esforço estava em escrever. Agora, boa parte
do esforço está em **revisar**. Isso funciona quando quem revisa sabe julgar. Quando não sabe, o
ganho é ilusório: o código chega mais rápido e o defeito chega junto, com a agravante de parecer
confiável. Chamar de *vibe coding* a prática de aceitar sem ler é honesto pelo menos no nome. É
improviso com aparência de método.

Este livro adotou seis regras para trabalhar com modelo de linguagem. Nenhuma é invenção nossa. São o
mínimo que a experiência tem mostrado em times que usam a ferramenta sem se machucar.

1. **A listagem roda antes de entrar no texto.** Toda saída mostrada no livro foi produzida por
   execução, com a versão indicada. Saída "esperada" é saída inventada.
2. **Passo pequeno, diff revisado.** Uma mudança por vez. Se o diff passa de cem linhas, ele é
   dividido em dois, porque ninguém revisa o que não consegue ler.
3. **Teste antes de refatorar.** O capítulo 4 termina com um roteiro manual de aceitação. O capítulo
   5 converte esse roteiro em teste automatizado antes de mover a primeira linha de código.
4. **Dependência nova é decisão, não sugestão.** Modelo adora instalar pacote. Cada `require` novo
   precisa de justificativa, versão conferida e origem verificada.
5. **Dado real não entra no prompt.** Nome, CPF e RG de pessoa de verdade são dado pessoal, e a
   LGPD não abre exceção para conveniência de desenvolvimento. Use dado fictício sempre.
6. **Quem assina responde.** O autor do commit responde pelo código, mesmo quando a máquina
   digitou. "Foi a IA que escreveu" não é defesa técnica nem desculpa profissional.

::: nota
**O que a IA fez neste livro, em detalhe.** O agente Cline, rodando modelos da DeepSeek, escreveu os
rascunhos de todos os capítulos e das listagens. O autor definiu o percurso, cortou o que não servia,
reorganizou seções, executou cada exemplo e corrigiu o que estava errado. Duas correções do capítulo
1 nasceram dessa conferência: o programa do Manchester Baby procurava o maior divisor de `2^18`, e
não "os maiores"; e a conta dos anos entre o primeiro compilador e o `curl` estava exagerada no
rascunho. Nenhuma das duas apareceria sem alguém lendo com atenção.

O leitor deve exigir o mesmo de qualquer texto gerado: fonte, execução e revisão. Se um livro, um
curso ou uma resposta de chat não diz de onde veio a informação, trate como rascunho.
:::

::: armadilha
**"Compilou, então funciona."** Compilar prova sintaxe. Teste verde prova o que o teste verifica.
Nenhum dos dois prova que o sistema faz o que o usuário precisa. Código gerado por modelo costuma
passar nos dois primeiros e falhar no terceiro, porque o modelo não conhece o problema, só o formato
da resposta. A pergunta certa não é "rodou?", é "que comportamento isto deveria produzir, e onde
está a prova?".
:::

## O que fica deste capítulo

- Toda técnica nasceu de uma dor concreta, e toda técnica cobra preço. Pergunte qual é o preço antes
  de adotar.
- Monólito não é insulto. É o começo normal, e monólito modular resolve a maioria dos casos.
- Camada só se justifica quando tem decisão própria. Camada que repassa vira burocracia.
- Teste é a única técnica que devolve confiança para mudar. Código sem teste é código legado, tenha
  ele um mês ou dez anos.
- DDD começa na conversa, não no diagrama. Vocabulário compartilhado vale mais que agregado.
- Distribuir multiplica custo. Divida quando a dor for concreta, não quando a moda mandar.
- Modelo de linguagem desloca o esforço de escrever para revisar. Sem revisão, o ganho não existe.

Com o vocabulário fechado, falta o chão. O capítulo 3 apresenta o mínimo de web que o livro usa:
HTTP, REST, JSON, CORS, DOM, módulos e containers. É o suficiente para ler o arquivo único do capítulo
4 sem tropeçar em sigla.

::: maos
**Primeira tarefa.** Escolha um sistema que você mantém e preencha três colunas: a dor, a técnica que
alguém usou para resolvê-la e o preço que você paga hoje por ela. A maioria das linhas vai ter preço
sem dor correspondente. É o retrato do acúmulo.

**Segunda tarefa.** Peça a um assistente de código uma função que você já saiba escrever, de
preferência com regra de negócio, como calcular um dígito verificador ou aplicar um desconto
progressivo. Depois apague tudo o que você não consegue explicar linha por linha. O que sobrar é o
que você pode usar. Repita até o resultado ficar correto, e observe quantas vezes a primeira versão
parecia certa.
:::
