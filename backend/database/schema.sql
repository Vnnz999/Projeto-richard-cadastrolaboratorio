-- Esquema do banco de dados (SQLite).
-- Executado por bin/init-db.php na subida do container; é idempotente.

CREATE TABLE IF NOT EXISTS pessoas (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    nome           TEXT NOT NULL,
    cpf            TEXT NOT NULL UNIQUE,
    rg             TEXT NOT NULL,
    nome_genitora  TEXT NOT NULL,
    email          TEXT UNIQUE,
    senha_hash     TEXT,
    perfil         TEXT NOT NULL DEFAULT 'professor' CHECK (perfil IN ('administrador', 'professor')),
    ativo          INTEGER NOT NULL DEFAULT 1 CHECK (ativo IN (0, 1)),
    criado_em      TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),
    atualizado_em  TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ', 'now'))
);

CREATE INDEX IF NOT EXISTS idx_pessoas_nome ON pessoas (nome);

CREATE TABLE IF NOT EXISTS sessoes (
    token_hash TEXT PRIMARY KEY,
    pessoa_id INTEGER NOT NULL REFERENCES pessoas(id) ON DELETE CASCADE,
    expira_em TEXT NOT NULL,
    criado_em TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ', 'now'))
);

CREATE TABLE IF NOT EXISTS configuracao_inicial (
    id INTEGER PRIMARY KEY CHECK (id = 1),
    administrador_cadastrado INTEGER NOT NULL DEFAULT 0 CHECK (administrador_cadastrado IN (0, 1)),
    dados_demo_inseridos INTEGER NOT NULL DEFAULT 0 CHECK (dados_demo_inseridos IN (0, 1))
);

INSERT OR IGNORE INTO configuracao_inicial (id, administrador_cadastrado) VALUES (1, 0);

CREATE TABLE IF NOT EXISTS laboratorios (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nome TEXT NOT NULL UNIQUE,
    bloco TEXT NOT NULL,
    capacidade INTEGER NOT NULL CHECK (capacidade > 0),
    descricao TEXT NOT NULL DEFAULT '',
    situacao TEXT NOT NULL DEFAULT 'disponivel' CHECK (situacao IN ('disponivel', 'indisponivel', 'manutencao')),
    criado_em TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),
    atualizado_em TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ', 'now'))
);

CREATE TABLE IF NOT EXISTS softwares (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nome TEXT NOT NULL UNIQUE,
    descricao TEXT NOT NULL DEFAULT ''
);

CREATE TABLE IF NOT EXISTS laboratorio_softwares (
    laboratorio_id INTEGER NOT NULL REFERENCES laboratorios(id) ON DELETE CASCADE,
    software_id INTEGER NOT NULL REFERENCES softwares(id) ON DELETE CASCADE,
    PRIMARY KEY (laboratorio_id, software_id)
);

CREATE TABLE IF NOT EXISTS computadores (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    laboratorio_id INTEGER NOT NULL REFERENCES laboratorios(id) ON DELETE CASCADE,
    identificacao TEXT NOT NULL,
    processador TEXT NOT NULL,
    memoria_ram TEXT NOT NULL,
    armazenamento TEXT NOT NULL,
    placa_video TEXT NOT NULL DEFAULT '',
    sistema_operacional TEXT NOT NULL,
    estado TEXT NOT NULL DEFAULT 'funcionando' CHECK (estado IN ('funcionando', 'problema', 'manutencao')),
    UNIQUE (laboratorio_id, identificacao)
);

CREATE TABLE IF NOT EXISTS computador_softwares (
    computador_id INTEGER NOT NULL REFERENCES computadores(id) ON DELETE CASCADE,
    software_id INTEGER NOT NULL REFERENCES softwares(id) ON DELETE CASCADE,
    PRIMARY KEY (computador_id, software_id)
);

CREATE TABLE IF NOT EXISTS disciplinas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nome TEXT NOT NULL UNIQUE
);

CREATE TABLE IF NOT EXISTS horarios_disponiveis (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    dia_semana INTEGER NOT NULL CHECK (dia_semana BETWEEN 1 AND 7),
    inicio TEXT NOT NULL,
    fim TEXT NOT NULL,
    ativo INTEGER NOT NULL DEFAULT 1 CHECK (ativo IN (0, 1)),
    CHECK (inicio < fim)
);

CREATE INDEX IF NOT EXISTS idx_horarios_dia ON horarios_disponiveis (dia_semana, ativo, inicio, fim);

CREATE TRIGGER IF NOT EXISTS horarios_sem_sobreposicao_insert
BEFORE INSERT ON horarios_disponiveis
WHEN NEW.ativo = 1 AND EXISTS (
    SELECT 1 FROM horarios_disponiveis h
    WHERE h.dia_semana = NEW.dia_semana AND h.ativo = 1
      AND NEW.inicio < h.fim AND NEW.fim > h.inicio
)
BEGIN
    SELECT RAISE(ABORT, 'conflito_horario');
END;

CREATE TRIGGER IF NOT EXISTS horarios_sem_sobreposicao_update
BEFORE UPDATE OF dia_semana, inicio, fim, ativo ON horarios_disponiveis
WHEN NEW.ativo = 1 AND EXISTS (
    SELECT 1 FROM horarios_disponiveis h
    WHERE h.id != NEW.id AND h.dia_semana = NEW.dia_semana AND h.ativo = 1
      AND NEW.inicio < h.fim AND NEW.fim > h.inicio
)
BEGIN
    SELECT RAISE(ABORT, 'conflito_horario');
END;

CREATE TABLE IF NOT EXISTS reservas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    professor_id INTEGER NOT NULL REFERENCES pessoas(id) ON DELETE RESTRICT,
    laboratorio_id INTEGER NOT NULL REFERENCES laboratorios(id) ON DELETE RESTRICT,
    disciplina_id INTEGER NOT NULL REFERENCES disciplinas(id) ON DELETE RESTRICT,
    data TEXT NOT NULL,
    inicio TEXT NOT NULL,
    fim TEXT NOT NULL,
    quantidade_alunos INTEGER NOT NULL CHECK (quantidade_alunos > 0),
    finalidade TEXT NOT NULL DEFAULT '',
    status TEXT NOT NULL DEFAULT 'pendente' CHECK (status IN ('pendente', 'aprovada', 'cancelada')),
    criado_em TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),
    atualizado_em TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),
    CHECK (inicio < fim)
);

CREATE INDEX IF NOT EXISTS idx_reservas_laboratorio_data ON reservas (laboratorio_id, data, inicio, fim);
CREATE INDEX IF NOT EXISTS idx_reservas_professor ON reservas (professor_id, data);

CREATE TRIGGER IF NOT EXISTS reservas_sem_conflito_insert
BEFORE INSERT ON reservas
WHEN NEW.status != 'cancelada' AND EXISTS (
    SELECT 1 FROM reservas r
    WHERE r.laboratorio_id = NEW.laboratorio_id
      AND r.data = NEW.data
      AND r.status != 'cancelada'
      AND NEW.inicio < r.fim
      AND NEW.fim > r.inicio
)
BEGIN
    SELECT RAISE(ABORT, 'conflito_reserva');
END;

CREATE TRIGGER IF NOT EXISTS reservas_sem_conflito_update
BEFORE UPDATE OF laboratorio_id, data, inicio, fim, status ON reservas
WHEN NEW.status != 'cancelada' AND EXISTS (
    SELECT 1 FROM reservas r
    WHERE r.id != NEW.id
      AND r.laboratorio_id = NEW.laboratorio_id
      AND r.data = NEW.data
      AND r.status != 'cancelada'
      AND NEW.inicio < r.fim
      AND NEW.fim > r.inicio
)
BEGIN
    SELECT RAISE(ABORT, 'conflito_reserva');
END;

CREATE TABLE IF NOT EXISTS produtos (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    nome       TEXT NOT NULL,
    categoria  TEXT NOT NULL,
    descricao  TEXT NOT NULL DEFAULT '',
    preco      REAL NOT NULL,
    estoque    INTEGER NOT NULL DEFAULT 0,
    criado_em  TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ', 'now'))
);

CREATE TABLE IF NOT EXISTS pedidos (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    pessoa_id  INTEGER NOT NULL,
    produto_id INTEGER NOT NULL,
    quantidade INTEGER NOT NULL,
    status     TEXT NOT NULL DEFAULT 'Pendente',
    criado_em  TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),
    FOREIGN KEY (pessoa_id) REFERENCES pessoas(id),
    FOREIGN KEY (produto_id) REFERENCES produtos(id)
);

CREATE INDEX IF NOT EXISTS idx_produtos_nome ON produtos (nome);
CREATE INDEX IF NOT EXISTS idx_pedidos_pessoa ON pedidos (pessoa_id);
CREATE INDEX IF NOT EXISTS idx_pedidos_produto ON pedidos (produto_id);
