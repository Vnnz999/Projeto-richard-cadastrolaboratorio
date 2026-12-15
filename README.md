# Labora — gerenciamento e reserva de laboratórios

Sistema web institucional para cadastrar e consultar laboratórios de informática, computadores e softwares, verificar qual sala atende aos requisitos de uma aula e registrar reservas sem conflito de horário.

Projeto da disciplina de Programação Web (UNIALFA — Engenharia de Software), desenvolvido a partir de uma base de cadastro de pessoas em PHP. O sistema reaproveita o cadastro de pessoas para os professores e acrescenta os recursos de laboratórios, equipamentos, softwares, horários e reservas.

## Tecnologias

| Camada | Tecnologia | Imagem Docker | Porta padrão |
|---|---|---|---|
| Frontend | HTML5, CSS3 e JavaScript nativo, com módulos ES | `httpd:2.4-alpine` | `8080` |
| API | PHP 8.3, Apache e PDO, sem framework | `php:8.3-apache` | `8081` |
| Banco de dados | SQLite 3 | Incluído no PHP | — |
| Testes do frontend | Node.js 22, sem dependências externas | `node:22-alpine` | — |
| Orquestração | Docker Compose v2 | — | — |

A API usa roteamento e tratamento centralizado de erros. As rotas do sistema são registradas em `backend/src/Routes.php`; o `Bootstrap` monta a conexão SQLite e o `LaboratorioController` implementa as operações e regras do domínio.

## Instalação e execução

### Pré-requisitos

- Git, caso vá clonar o repositório.
- Docker Desktop aberto (Windows/macOS) ou Docker Engine (Linux), com Docker Compose v2.
- Portas `8080` e `8081` livres, ou configure portas externas diferentes conforme a seção **Configuração**.

Não é necessário instalar PHP, Apache, SQLite ou Node.js para executar o sistema.

### Iniciar

Na pasta que contém `docker-compose.yml`, execute:

```sh
docker compose up --build
```

Quando os serviços estiverem prontos, acesse:

- **Sistema:** <http://localhost:8080>
- **Verificação da API:** <http://localhost:8081/health>

O frontend abre diretamente, sem login. A interface tem três abas: **Laboratórios**, **Reservas e agenda** e **Cadastros**. Professores são cadastrados separadamente e podem ser selecionados ao fazer uma reserva.

### Comandos úteis

| Ação | Comando |
|---|---|
| Iniciar em segundo plano | `docker compose up -d --build` |
| Consultar estado dos serviços | `docker compose ps` |
| Acompanhar os logs | `docker compose logs -f` |
| Parar sem apagar os dados | `docker compose down` |
| Parar e apagar o banco persistido | `docker compose down -v` |

O comando `docker compose down -v` remove o volume do banco. Use-o somente se quiser começar com dados vazios.

## Funcionalidades

### Laboratórios, computadores e softwares

- Cadastrar, editar, consultar e excluir laboratórios com nome, bloco, capacidade, situação e descrição.
- Manter um catálogo de softwares e associar programas a laboratórios e computadores.
- Cadastrar computadores com identificação, processador, memória RAM, armazenamento, placa de vídeo, sistema operacional e estado de funcionamento.
- Usar perfis de computador predefinidos (básico, padrão e avançado) ou informar uma configuração personalizada.
- Consultar o resumo das configurações e os computadores de cada laboratório.

### Professores e reservas

- Cadastrar, editar e excluir professores na aba **Cadastros**.
- Consultar disponibilidade por data, capacidade, softwares e especificações mínimas de processador, memória e sistema operacional.
- Visualizar os resultados que atendem aos requisitos da aula e os motivos pelos quais outros laboratórios não atendem.
- Criar, editar, aprovar e cancelar reservas.
- Consultar as reservas em tabela e calendário mensal, com eventos e detalhes do dia selecionado.
- Gerenciar os períodos semanais de funcionamento.

### Horários e regras de reserva

Na inicialização, são cadastrados horários de exemplo: segunda a sexta-feira, das `07:00` às `22:00`, e sábado, das `09:00` às `12:00`. Esses horários podem ser alterados na aba **Reservas e agenda**.

Na primeira inicialização, o sistema também cadastra exemplos para facilitar a avaliação: os laboratórios `300B` a `306B`, `1B` a `6B` e alguns dos blocos C e D (`1C` a `3C` e `1D` a `3D`), além de um computador por sala e do professor de demonstração Richard. Há salas de programação e de engenharia civil, com especificações e softwares associados para testar os filtros. O professor usa dados fictícios, inclusive o e-mail `richard.demo@example.test` e um CPF reservado para testes; não use esses dados como cadastro real.

O catálogo também recebe exemplos iniciais de Visual Studio Code, MySQL Workbench, Docker Desktop, Python, AutoCAD, Revit e SketchUp. Os dados de demonstração são inseridos uma única vez e não reaparecem se forem removidos posteriormente. A inclusão no catálogo ou nas salas serve apenas para demonstração e não confirma que os programas estejam instalados na instituição.

O formulário solicita a data, mas não o horário. A reserva usa automaticamente o primeiro horário disponível e o último horário de funcionamento cadastrados para aquele dia. Se houver intervalos entre os horários semanais, o período completo não será considerado disponível. Para a data atual, o início é ajustado para o próximo minuto.

A API valida que:

- A data é válida e não está no passado, e existe um horário semanal ativo para ela.
- O período da reserva cabe em um período semanal ativo e contínuo.
- Laboratórios indisponíveis ou em manutenção não recebem reservas.
- A quantidade de alunos não excede a capacidade.
- Reservas ativas não se sobrepõem no mesmo laboratório. Reservas adjacentes são permitidas.
- O banco SQLite também aplica triggers para impedir conflitos de horários e reservas.

Como o formulário ocupa o período completo de funcionamento do dia, uma reserva ativa normalmente impede outra reserva para o mesmo laboratório e data.

## Acesso e autenticação

O sistema **não possui login**. Não há perfis de administrador e professor aplicados como controle de acesso: qualquer pessoa com acesso à aplicação pode consultar e alterar os cadastros, horários e reservas.

Essa escolha mantém a interface direta, conforme o escopo atual do projeto. Não use a aplicação aberta à internet nem cadastre informações sensíveis sem implementar autenticação e autorização.

## Configuração

As portas padrão são `8080` para o frontend e `8081` para a API. Essas portas externas podem ser substituídas pelas variáveis de ambiente antes de iniciar o Compose:

| Variável | Padrão | Descrição |
|---|---|---|
| `FRONTEND_PORT` | `8080` | Porta exposta pelo frontend no computador |
| `API_PORT` | `8081` | Porta exposta pela API no computador |
| `DB_PATH` | `/var/lib/crud-pessoas/pessoas.sqlite` | Caminho do SQLite dentro do container; para alterá-lo, ajuste `environment` e o volume do backend no `docker-compose.yml` |
| `CORS_ALLOWED_ORIGINS` | `http://localhost:8080,http://127.0.0.1:8080` | Origens autorizadas; ajuste o valor em `environment` no `docker-compose.yml` se mudar a porta/origem do frontend |

Exemplo no PowerShell para usar portas diferentes:

```powershell
$env:FRONTEND_PORT = "8090"
$env:API_PORT = "8091"
docker compose up --build
```

Se alterar a porta do frontend, inclua a nova origem em `CORS_ALLOWED_ORIGINS` no `docker-compose.yml` para permitir as chamadas do navegador à API. Ao alterar `DB_PATH`, ajuste também o caminho montado no volume `backend-data`.

## API

Base padrão: `http://localhost:8081`. Todas as rotas abaixo são públicas e não exigem autenticação.

| Método | Rota | Descrição |
|---|---|---|
| `GET` | `/health` | Verifica se a API está respondendo |
| `GET` | `/dashboard` | Retorna indicadores e próximas reservas |
| `GET`, `POST` | `/laboratorios` | Lista e cadastra laboratórios |
| `GET`, `PUT`, `DELETE` | `/laboratorios/{id}` | Consulta, atualiza e exclui um laboratório |
| `GET`, `POST` | `/laboratorios/{id}/computadores` | Lista e cadastra computadores |
| `PUT`, `DELETE` | `/laboratorios/{id}/computadores/{computadorId}` | Atualiza e exclui um computador |
| `GET`, `POST` | `/softwares` | Lista e cadastra softwares |
| `PUT`, `DELETE` | `/softwares/{id}` | Atualiza e exclui um software |
| `GET`, `POST` | `/horarios` | Lista e cadastra horários semanais |
| `PUT`, `DELETE` | `/horarios/{id}` | Atualiza e exclui um horário semanal |
| `POST` | `/disponibilidade` | Consulta laboratórios por data e requisitos |
| `GET`, `POST` | `/reservas` | Lista reservas e cria uma reserva |
| `PUT` | `/reservas/{id}` | Altera os dados ou a situação da reserva |
| `DELETE` | `/reservas/{id}` | Cancela uma reserva |
| `GET`, `POST` | `/professores` | Lista e cadastra professores |
| `GET`, `PUT`, `DELETE` | `/professores/{id}` | Consulta, atualiza e exclui um professor |
| `GET`, `POST` | `/pessoas` | Rotas legadas compatíveis com o cadastro de professores |
| `GET`, `PUT`, `DELETE` | `/pessoas/{id}` | Rotas legadas compatíveis com o cadastro de professores |

Para criar uma reserva, envie `professor_id`, `laboratorio_id`, `data`, `disciplina` e `quantidade_alunos`. `finalidade` é opcional. O intervalo é calculado automaticamente a partir dos horários semanais; a API mantém suporte a períodos explícitos para compatibilidade, desde que sejam enviados início e término juntos.

As respostas de sucesso usam o formato `{"data": ...}`. Erros de validação retornam `422`, recursos inexistentes retornam `404` e conflitos ou violações de integridade retornam `409`.

## Banco de dados

O esquema SQLite está em `backend/database/schema.sql`. Entre as entidades e relações estão:

- `pessoas`, reaproveitada para os professores.
- `laboratorios` e `computadores`.
- `softwares`, `laboratorio_softwares` e `computador_softwares`.
- `disciplinas` e `reservas`.
- `horarios_disponiveis`, com dia da semana, início, término e situação.

O script `backend/bin/init-db.php` cria o esquema de forma idempotente, aplica ajustes de compatibilidade necessários e preenche horários de exemplo quando ainda não há horário cadastrado para os dias.

As tabelas `produtos` e `pedidos` são mantidas no esquema por compatibilidade com a base original, mas não fazem parte da interface nem das funcionalidades atuais. O script de inicialização não apaga os dados preexistentes. O banco é persistido no volume Docker `backend-data`; os dados são mantidos ao parar os containers com `docker compose down`.

## Testes

### Frontend

Com Node.js instalado localmente, na pasta `frontend`:

```sh
node tests/rodar.js
```

Ou usando o container de testes:

```sh
docker compose --profile testes run --rm frontend-testes
```

### PHP

```sh
docker compose --profile testes run --rm unidade
```

Esse comando executa os testes unitários, de validação, rotas, regras de laboratórios e contratos da API com SQLite em memória.

### Integração HTTP

Com a API em execução (`docker compose up -d --build`):

```sh
docker compose --profile testes run --rm testes
```

Os testes de unidade usam SQLite em memória; os testes HTTP usam a API disponibilizada pelo serviço `backend`.

## Estrutura do projeto

```text
.
├── docker-compose.yml
├── README.md
├── backend/
│   ├── Dockerfile
│   ├── bin/
│   │   └── init-db.php
│   ├── database/
│   │   └── schema.sql
│   ├── docker/
│   ├── public/
│   │   └── index.php
│   ├── src/
│   │   ├── Config/
│   │   ├── Controller/
│   │   ├── Database/
│   │   ├── Domain/
│   │   ├── Exception/
│   │   ├── Http/
│   │   ├── Repository/
│   │   ├── Service/
│   │   ├── Bootstrap.php
│   │   └── Routes.php
│   └── tests/
└── frontend/
    ├── Dockerfile
    ├── public/
    │   ├── css/
    │   ├── images/
    │   ├── js/
    │   └── index.html
    └── tests/
```
