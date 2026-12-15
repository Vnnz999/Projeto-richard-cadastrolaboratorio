<?php

declare(strict_types=1);

use App\Config\Config;
use App\Database\Connection;

require dirname(__DIR__) . '/src/autoload.php';

$dbPath = Config::dbPath();
$dbDir = dirname($dbPath);

if (!is_dir($dbDir) && !mkdir($dbDir, 0775, true) && !is_dir($dbDir)) {
    fwrite(STDERR, sprintf("[init-db] Não foi possível criar o diretório: %s%s", $dbDir, PHP_EOL));
    exit(1);
}

$schema = file_get_contents(dirname(__DIR__) . '/database/schema.sql');

if ($schema === false) {
    fwrite(STDERR, "[init-db] Arquivo database/schema.sql não encontrado." . PHP_EOL);
    exit(1);
}

Connection::create($dbPath)->exec($schema);

$pdo = Connection::create($dbPath);
$colunas = array_column($pdo->query('PRAGMA table_info(pessoas)')->fetchAll(), 'name');
$migracoes = [
    'email' => 'ALTER TABLE pessoas ADD COLUMN email TEXT',
    'senha_hash' => 'ALTER TABLE pessoas ADD COLUMN senha_hash TEXT',
    'perfil' => "ALTER TABLE pessoas ADD COLUMN perfil TEXT NOT NULL DEFAULT 'professor'",
    'ativo' => 'ALTER TABLE pessoas ADD COLUMN ativo INTEGER NOT NULL DEFAULT 1',
];

foreach ($migracoes as $coluna => $sql) {
    if (!in_array($coluna, $colunas, true)) {
        $pdo->exec($sql);
    }
}

$colunasConfiguracao = array_column($pdo->query('PRAGMA table_info(configuracao_inicial)')->fetchAll(), 'name');
if (!in_array('dados_demo_inseridos', $colunasConfiguracao, true)) {
    $pdo->exec(
        'ALTER TABLE configuracao_inicial
         ADD COLUMN dados_demo_inseridos INTEGER NOT NULL DEFAULT 0 CHECK (dados_demo_inseridos IN (0, 1))',
    );
}

$pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS idx_pessoas_email ON pessoas (email) WHERE email IS NOT NULL');

$inserirHorarioPadrao = $pdo->prepare(
    'INSERT INTO horarios_disponiveis (dia_semana, inicio, fim, ativo)
     SELECT :dia_semana, :inicio, :fim, 1
     WHERE NOT EXISTS (
         SELECT 1 FROM horarios_disponiveis WHERE dia_semana = :dia_existente
     )',
);
foreach ([1, 2, 3, 4, 5] as $dia) {
    $inserirHorarioPadrao->execute([
        'dia_semana' => $dia,
        'inicio' => '07:00',
        'fim' => '22:00',
        'dia_existente' => $dia,
    ]);
}
$inserirHorarioPadrao->execute([
    'dia_semana' => 6,
    'inicio' => '09:00',
    'fim' => '12:00',
    'dia_existente' => 6,
]);

$demoInserido = (int) $pdo->query('SELECT dados_demo_inseridos FROM configuracao_inicial WHERE id = 1')->fetchColumn();
if ($demoInserido === 0) {
    $pdo->beginTransaction();
    try {
        $inserirSoftwarePadrao = $pdo->prepare(
            'INSERT OR IGNORE INTO softwares (nome, descricao) VALUES (:nome, :descricao)',
        );
        foreach ([
            ['Visual Studio Code', 'Editor de código para desenvolvimento de software.'],
            ['MySQL Workbench', 'Ferramenta visual para bancos de dados MySQL.'],
            ['Docker Desktop', 'Ambiente de desenvolvimento com containers.'],
            ['Python', 'Linguagem e ambiente para programação e análise de dados.'],
            ['AutoCAD', 'Desenho técnico e modelagem para projetos de engenharia.'],
            ['Revit', 'Modelagem da informação da construção (BIM).'],
            ['SketchUp', 'Modelagem tridimensional para arquitetura e projetos.'],
        ] as [$nome, $descricao]) {
            $inserirSoftwarePadrao->execute(['nome' => $nome, 'descricao' => $descricao]);
        }

        $inserirProfessor = $pdo->prepare(
            "INSERT OR IGNORE INTO pessoas (nome, cpf, rg, nome_genitora, email, perfil, ativo)
             VALUES ('Richard', '12345678909', 'DEMO-0001', 'Cadastro de demonstração',
                     'richard.demo@example.test', 'professor', 1)",
        );
        $inserirProfessor->execute();

        $softwares = $pdo->query('SELECT nome, id FROM softwares')->fetchAll(PDO::FETCH_KEY_PAIR);
        $idsSoftware = static function (array $nomes) use ($softwares): array {
            return array_values(array_filter(
                array_map(static fn (string $nome): ?int => isset($softwares[$nome]) ? (int) $softwares[$nome] : null, $nomes),
                static fn (?int $id): bool => $id !== null,
            ));
        };
        $laboratoriosDemo = [
            ['300B', 'Bloco B - 300', 30, 'Laboratório de programação e desenvolvimento.', 'disponivel', ['Visual Studio Code', 'Docker Desktop', 'Python', 'MySQL Workbench'], 'padrao'],
            ['301B', 'Bloco B - 300', 30, 'Laboratório de programação e banco de dados.', 'disponivel', ['Visual Studio Code', 'MySQL Workbench', 'Python'], 'padrao'],
            ['302B', 'Bloco B - 300', 28, 'Laboratório para desenvolvimento com containers.', 'disponivel', ['Visual Studio Code', 'Docker Desktop', 'Python'], 'padrao'],
            ['303B', 'Bloco B - 300', 30, 'Laboratório de uso geral para aulas de tecnologia.', 'disponivel', ['Visual Studio Code', 'MySQL Workbench'], 'padrao'],
            ['304B', 'Bloco B - 300', 25, 'Laboratório de desenvolvimento e análise de dados.', 'disponivel', ['Python', 'Visual Studio Code', 'MySQL Workbench'], 'padrao'],
            ['305B', 'Bloco B - 300', 30, 'Laboratório de programação e projetos práticos.', 'disponivel', ['Visual Studio Code', 'Docker Desktop', 'Python'], 'padrao'],
            ['306B', 'Bloco B - 300', 30, 'Laboratório temporariamente em manutenção para demonstração.', 'manutencao', ['Visual Studio Code'], 'padrao'],
            ['1B', 'Bloco B', 30, 'Laboratório de informática para aulas gerais.', 'disponivel', ['Visual Studio Code', 'Python'], 'padrao'],
            ['2B', 'Bloco B', 25, 'Laboratório de programação e banco de dados.', 'disponivel', ['Visual Studio Code', 'MySQL Workbench', 'Docker Desktop'], 'padrao'],
            ['3B', 'Bloco B', 30, 'Laboratório para introdução à programação.', 'disponivel', ['Visual Studio Code', 'Python'], 'basico'],
            ['4B', 'Bloco B', 28, 'Laboratório para desenvolvimento de aplicações.', 'disponivel', ['Visual Studio Code', 'Docker Desktop'], 'padrao'],
            ['5B', 'Bloco B', 30, 'Laboratório de tecnologia e análise de dados.', 'disponivel', ['Python', 'MySQL Workbench'], 'padrao'],
            ['6B', 'Bloco B', 25, 'Laboratório para aulas práticas de computação.', 'disponivel', ['Visual Studio Code', 'Python', 'Docker Desktop'], 'padrao'],
            ['1C', 'Bloco C', 30, 'Laboratório de desenho técnico e projetos de engenharia civil.', 'disponivel', ['AutoCAD', 'Revit', 'SketchUp'], 'avancado'],
            ['2C', 'Bloco C', 25, 'Laboratório BIM para projetos de construção civil.', 'disponivel', ['Revit', 'AutoCAD'], 'avancado'],
            ['3C', 'Bloco C', 28, 'Laboratório de modelagem e representação de projetos.', 'disponivel', ['SketchUp', 'AutoCAD'], 'avancado'],
            ['1D', 'Bloco D', 30, 'Laboratório multidisciplinar de informática.', 'disponivel', ['Visual Studio Code', 'Python', 'AutoCAD'], 'padrao'],
            ['2D', 'Bloco D', 25, 'Laboratório de projetos e modelagem tridimensional.', 'disponivel', ['AutoCAD', 'Revit', 'SketchUp'], 'avancado'],
            ['3D', 'Bloco D', 30, 'Laboratório de tecnologia para disciplinas diversas.', 'disponivel', ['Visual Studio Code', 'Docker Desktop', 'Python'], 'padrao'],
        ];
        $configuracoes = [
            'basico' => ['Intel Core i3 10ª geração', '8 GB', 'SSD 256 GB', 'Intel UHD Graphics', 'Windows 11'],
            'padrao' => ['Intel Core i5 12ª geração', '16 GB', 'SSD 512 GB', 'Intel Iris Xe Graphics', 'Windows 11 Pro'],
            'avancado' => ['Intel Core i7 13ª geração', '32 GB', 'SSD 1 TB', 'NVIDIA GeForce RTX 4060', 'Windows 11 Pro'],
        ];
        $inserirLaboratorio = $pdo->prepare(
            'INSERT OR IGNORE INTO laboratorios (nome, bloco, capacidade, descricao, situacao)
             VALUES (:nome, :bloco, :capacidade, :descricao, :situacao)',
        );
        $buscarLaboratorio = $pdo->prepare('SELECT id FROM laboratorios WHERE nome = :nome');
        $vincularSoftwareLaboratorio = $pdo->prepare(
            'INSERT OR IGNORE INTO laboratorio_softwares (laboratorio_id, software_id)
             VALUES (:laboratorio_id, :software_id)',
        );
        $inserirComputador = $pdo->prepare(
            'INSERT OR IGNORE INTO computadores
             (laboratorio_id, identificacao, processador, memoria_ram, armazenamento, placa_video, sistema_operacional, estado)
             VALUES (:laboratorio_id, :identificacao, :processador, :memoria_ram, :armazenamento,
                     :placa_video, :sistema_operacional, \'funcionando\')',
        );
        $vincularSoftwareComputador = $pdo->prepare(
            'INSERT OR IGNORE INTO computador_softwares (computador_id, software_id)
             VALUES (:computador_id, :software_id)',
        );
        $buscarComputador = $pdo->prepare(
            'SELECT id FROM computadores WHERE laboratorio_id = :laboratorio_id AND identificacao = :identificacao',
        );

        foreach ($laboratoriosDemo as [$nome, $bloco, $capacidade, $descricao, $situacao, $nomesSoftware, $perfil]) {
            $inserirLaboratorio->execute([
                'nome' => $nome,
                'bloco' => $bloco,
                'capacidade' => $capacidade,
                'descricao' => $descricao,
                'situacao' => $situacao,
            ]);
            if ($inserirLaboratorio->rowCount() === 0) {
                continue;
            }

            $buscarLaboratorio->execute(['nome' => $nome]);
            $laboratorioId = (int) $buscarLaboratorio->fetchColumn();
            $softwareIds = $idsSoftware($nomesSoftware);
            foreach ($softwareIds as $softwareId) {
                $vincularSoftwareLaboratorio->execute([
                    'laboratorio_id' => $laboratorioId,
                    'software_id' => $softwareId,
                ]);
            }

            [$processador, $memoria, $armazenamento, $placaVideo, $sistema] = $configuracoes[$perfil];
            $identificacao = 'PC-01';
            $inserirComputador->execute([
                'laboratorio_id' => $laboratorioId,
                'identificacao' => $identificacao,
                'processador' => $processador,
                'memoria_ram' => $memoria,
                'armazenamento' => $armazenamento,
                'placa_video' => $placaVideo,
                'sistema_operacional' => $sistema,
            ]);
            $buscarComputador->execute([
                'laboratorio_id' => $laboratorioId,
                'identificacao' => $identificacao,
            ]);
            $computadorId = (int) $buscarComputador->fetchColumn();
            foreach ($softwareIds as $softwareId) {
                $vincularSoftwareComputador->execute([
                    'computador_id' => $computadorId,
                    'software_id' => $softwareId,
                ]);
            }
        }

        $pdo->exec('UPDATE configuracao_inicial SET dados_demo_inseridos = 1 WHERE id = 1');
        $pdo->commit();
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $erro;
    }
}

fwrite(STDOUT, sprintf("[init-db] Banco pronto em %s%s", $dbPath, PHP_EOL));
