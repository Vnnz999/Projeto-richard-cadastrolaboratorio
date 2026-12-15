<?php

declare(strict_types=1);

namespace App\Controller;

use App\Exception\HttpException;
use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Http\Request;
use App\Http\Response;
use PDO;
use PDOException;

final class LaboratorioController
{
    public function __construct(
        private readonly PDO $pdo,
    ) {
    }

    public function dashboard(Request $request): Response
    {
        $estatisticas = [
            'laboratorios' => (int) $this->pdo->query('SELECT COUNT(*) FROM laboratorios')->fetchColumn(),
            'disponiveis' => (int) $this->pdo->query("SELECT COUNT(*) FROM laboratorios WHERE situacao = 'disponivel'")->fetchColumn(),
            'manutencao' => (int) $this->pdo->query("SELECT COUNT(*) FROM laboratorios WHERE situacao = 'manutencao'")->fetchColumn(),
            'professores' => (int) $this->pdo->query("SELECT COUNT(*) FROM pessoas WHERE perfil = 'professor' AND ativo = 1")->fetchColumn(),
            'reservas' => (int) $this->pdo->query("SELECT COUNT(*) FROM reservas WHERE status != 'cancelada'")->fetchColumn(),
        ];
        $ocupacao = $this->pdo->prepare(
            "SELECT COUNT(DISTINCT r.laboratorio_id)
             FROM reservas r JOIN laboratorios l ON l.id = r.laboratorio_id
             WHERE r.status != 'cancelada' AND r.data = :data
               AND r.inicio <= :inicio AND r.fim > :fim
               AND l.situacao = 'disponivel'",
        );
        $ocupacao->execute(['data' => date('Y-m-d'), 'inicio' => date('H:i'), 'fim' => date('H:i')]);
        $proximas = $this->pdo->prepare(
            "SELECT r.*, l.nome AS laboratorio, p.nome AS professor, d.nome AS disciplina
             FROM reservas r JOIN laboratorios l ON l.id = r.laboratorio_id
             JOIN pessoas p ON p.id = r.professor_id
             JOIN disciplinas d ON d.id = r.disciplina_id
             WHERE r.status != 'cancelada' AND (r.data > :hoje_futuro
              OR (r.data = :hoje_atual AND r.fim > :agora))
             ORDER BY r.data, r.inicio LIMIT 8",
        );
        $proximas->execute([
            'hoje_futuro' => date('Y-m-d'),
            'hoje_atual' => date('Y-m-d'),
            'agora' => date('H:i'),
        ]);
        $situacaoLaboratorios = $this->pdo->prepare(
            "SELECT l.id, l.nome, l.capacidade, l.situacao AS situacao_operacional,
             CASE
               WHEN l.situacao = 'manutencao' THEN 'manutencao'
               WHEN l.situacao = 'indisponivel' THEN 'indisponivel'
               WHEN r.id IS NOT NULL THEN 'ocupado'
               ELSE 'disponivel'
             END AS situacao
             FROM laboratorios l
             LEFT JOIN reservas r ON r.laboratorio_id = l.id AND r.data = :data
               AND r.status != 'cancelada' AND r.inicio <= :inicio AND r.fim > :fim
             ORDER BY l.nome",
        );
        $situacaoLaboratorios->execute([
            'data' => date('Y-m-d'),
            'inicio' => date('H:i'),
            'fim' => date('H:i'),
        ]);
        $estatisticas['ocupados_agora'] = (int) $ocupacao;
        $estatisticas['livres_agora'] = max(0, $estatisticas['disponiveis'] - $estatisticas['ocupados_agora']);
        $estatisticas['reservas_proximas'] = $proximas->fetchAll();
        $estatisticas['situacao_laboratorios'] = $situacaoLaboratorios->fetchAll();

        return Response::json(['data' => $estatisticas]);
    }

    public function laboratorios(Request $request): Response
    {
        $laboratorios = $this->pdo->query(
            'SELECT l.*, COUNT(DISTINCT c.id) AS quantidade_computadores
             FROM laboratorios l LEFT JOIN computadores c ON c.laboratorio_id = l.id
             GROUP BY l.id ORDER BY l.nome',
        )->fetchAll();
        foreach ($laboratorios as &$laboratorio) {
            $laboratorio['softwares'] = $this->softwaresDoLaboratorio((int) $laboratorio['id']);
            $laboratorio['especificacoes'] = $this->resumoComputadores((int) $laboratorio['id']);
        }
        unset($laboratorio);

        return Response::json(['data' => $laboratorios]);
    }

    public function laboratorio(Request $request, int $id): Response
    {
        $laboratorio = $this->buscarLaboratorio($id);
        $laboratorio['softwares'] = $this->softwaresDoLaboratorio($id);
        $laboratorio['computadores'] = $this->listarComputadores($id);
        $laboratorio['quantidade_computadores'] = count($laboratorio['computadores']);
        $laboratorio['especificacoes'] = $this->resumoComputadores($id);

        return Response::json(['data' => $laboratorio]);
    }

    public function criarLaboratorio(Request $request): Response
    {
        $dados = $this->validarLaboratorio($request->json());
        $consulta = $this->pdo->prepare(
            'INSERT INTO laboratorios (nome, bloco, capacidade, descricao, situacao)
             VALUES (:nome, :bloco, :capacidade, :descricao, :situacao)',
        );
        $consulta->execute(array_diff_key($dados, ['software_ids' => true]));
        $id = (int) $this->pdo->lastInsertId();
        $this->salvarVinculos('laboratorio_softwares', 'laboratorio_id', $id, $dados['software_ids']);

        return Response::json(['data' => $this->buscarLaboratorio($id)], 201);
    }

    public function atualizarLaboratorio(Request $request, int $id): Response
    {
        $this->buscarLaboratorio($id);
        $dados = $this->validarLaboratorio($request->json());
        $consulta = $this->pdo->prepare(
            "UPDATE laboratorios SET nome = :nome, bloco = :bloco, capacidade = :capacidade,
             descricao = :descricao, situacao = :situacao,
             atualizado_em = strftime('%Y-%m-%dT%H:%M:%SZ', 'now') WHERE id = :id",
        );
        $consulta->execute(array_diff_key($dados, ['software_ids' => true]) + ['id' => $id]);
        $this->salvarVinculos('laboratorio_softwares', 'laboratorio_id', $id, $dados['software_ids']);

        return Response::json(['data' => $this->buscarLaboratorio($id)]);
    }

    public function excluirLaboratorio(Request $request, int $id): Response
    {
        $this->buscarLaboratorio($id);
        $consulta = $this->pdo->prepare('DELETE FROM laboratorios WHERE id = :id');
        $consulta->execute(['id' => $id]);

        return Response::noContent();
    }

    public function listarSoftwares(Request $request): Response
    {
        return Response::json(['data' => $this->pdo->query('SELECT * FROM softwares ORDER BY nome')->fetchAll()]);
    }

    public function criarSoftware(Request $request): Response
    {
        $dados = $this->validarSoftware($request->json());
        $consulta = $this->pdo->prepare('INSERT INTO softwares (nome, descricao) VALUES (:nome, :descricao)');
        $consulta->execute($dados);

        return Response::json(['data' => ['id' => (int) $this->pdo->lastInsertId()] + $dados], 201);
    }

    public function atualizarSoftware(Request $request, int $id): Response
    {
        $this->exigirSoftware($id);
        $dados = $this->validarSoftware($request->json());
        $consulta = $this->pdo->prepare('UPDATE softwares SET nome = :nome, descricao = :descricao WHERE id = :id');
        $consulta->execute($dados + ['id' => $id]);

        return Response::json(['data' => ['id' => $id] + $dados]);
    }

    public function excluirSoftware(Request $request, int $id): Response
    {
        $this->exigirSoftware($id);
        $consulta = $this->pdo->prepare('DELETE FROM softwares WHERE id = :id');
        $consulta->execute(['id' => $id]);

        return Response::noContent();
    }

    public function horarios(Request $request): Response
    {
        return Response::json([
            'data' => $this->pdo->query(
                'SELECT id, dia_semana, inicio, fim, ativo FROM horarios_disponiveis
                 ORDER BY dia_semana, inicio',
            )->fetchAll(),
        ]);
    }

    public function criarHorario(Request $request): Response
    {
        $dados = $this->validarHorario($request->json());
        $this->verificarHorarioSobreposto($dados);
        $inserir = $this->pdo->prepare(
            'INSERT INTO horarios_disponiveis (dia_semana, inicio, fim, ativo)
             VALUES (:dia_semana, :inicio, :fim, :ativo)',
        );
        try {
            $inserir->execute($dados);
        } catch (PDOException $erro) {
            if (str_contains($erro->getMessage(), 'conflito_horario')) {
                throw new HttpException(409, 'schedule_conflict', 'Este intervalo se sobrepõe a outro horário disponível.');
            }
            throw $erro;
        }

        return Response::json(['data' => ['id' => (int) $this->pdo->lastInsertId()] + $dados], 201);
    }

    public function atualizarHorario(Request $request, int $id): Response
    {
        $this->exigirHorario($id);
        $dados = $this->validarHorario($request->json());
        $this->verificarHorarioSobreposto($dados, $id);
        try {
            $this->pdo->prepare(
                'UPDATE horarios_disponiveis SET dia_semana = :dia_semana, inicio = :inicio,
                 fim = :fim, ativo = :ativo WHERE id = :id',
            )->execute($dados + ['id' => $id]);
        } catch (PDOException $erro) {
            if (str_contains($erro->getMessage(), 'conflito_horario')) {
                throw new HttpException(409, 'schedule_conflict', 'Este intervalo se sobrepõe a outro horário disponível.');
            }
            throw $erro;
        }

        return Response::json(['data' => ['id' => $id] + $dados]);
    }

    public function excluirHorario(Request $request, int $id): Response
    {
        $this->exigirHorario($id);
        $this->pdo->prepare('DELETE FROM horarios_disponiveis WHERE id = :id')->execute(['id' => $id]);

        return Response::noContent();
    }

    public function computadores(Request $request, int $laboratorioId): Response
    {
        $this->buscarLaboratorio($laboratorioId);

        return Response::json(['data' => $this->listarComputadores($laboratorioId)]);
    }

    public function criarComputador(Request $request, int $laboratorioId): Response
    {
        $this->buscarLaboratorio($laboratorioId);
        $dados = $this->validarComputador($request->json());
        $inserir = $this->pdo->prepare(
            'INSERT INTO computadores (laboratorio_id, identificacao, processador, memoria_ram, armazenamento,
             placa_video, sistema_operacional, estado)
             VALUES (:laboratorio_id, :identificacao, :processador, :memoria_ram, :armazenamento,
             :placa_video, :sistema_operacional, :estado)',
        );
        $inserir->execute(array_diff_key($dados, ['software_ids' => true]) + ['laboratorio_id' => $laboratorioId]);
        $id = (int) $this->pdo->lastInsertId();
        $this->salvarVinculos('computador_softwares', 'computador_id', $id, $dados['software_ids']);

        return Response::json(['data' => $this->computadorPorId($id)], 201);
    }

    public function atualizarComputador(Request $request, int $laboratorioId, int $id): Response
    {
        $this->buscarComputador($laboratorioId, $id);
        $dados = $this->validarComputador($request->json());
        $atualizar = $this->pdo->prepare(
            'UPDATE computadores SET identificacao = :identificacao, processador = :processador,
             memoria_ram = :memoria_ram, armazenamento = :armazenamento, placa_video = :placa_video,
             sistema_operacional = :sistema_operacional, estado = :estado WHERE id = :id',
        );
        $atualizar->execute(array_diff_key($dados, ['software_ids' => true]) + ['id' => $id]);
        $this->salvarVinculos('computador_softwares', 'computador_id', $id, $dados['software_ids']);

        return Response::json(['data' => $this->computadorPorId($id)]);
    }

    public function excluirComputador(Request $request, int $laboratorioId, int $id): Response
    {
        $this->buscarComputador($laboratorioId, $id);
        $consulta = $this->pdo->prepare('DELETE FROM computadores WHERE id = :id');
        $consulta->execute(['id' => $id]);

        return Response::noContent();
    }

    public function professores(Request $request): Response
    {
        $professores = $this->pdo->query(
            "SELECT id, nome, cpf, rg, nome_genitora, email, ativo, criado_em
             FROM pessoas WHERE perfil = 'professor' ORDER BY nome",
        )->fetchAll();

        return Response::json(['data' => $professores]);
    }

    public function professor(Request $request, int $id): Response
    {
        return Response::json(['data' => $this->professorPorId($id)]);
    }

    public function criarProfessor(Request $request): Response
    {
        $dados = $this->validarProfessor($request->json());
        $inserir = $this->pdo->prepare(
            "INSERT INTO pessoas (nome, cpf, rg, nome_genitora, email, senha_hash, perfil)
             VALUES (:nome, :cpf, :rg, :nome_genitora, :email, :senha_hash, 'professor')",
        );
        unset($dados['ativo']);
        $inserir->execute($dados);

        return Response::json(['data' => ['id' => (int) $this->pdo->lastInsertId()] + $this->dadosPublicosProfessor($dados)], 201);
    }

    public function atualizarProfessor(Request $request, int $id): Response
    {
        $this->exigirProfessor($id);
        $dados = $this->validarProfessor($request->json());
        $senhaSql = $dados['senha_hash'] === null ? '' : ', senha_hash = :senha_hash';
        $sql = "UPDATE pessoas SET nome = :nome, cpf = :cpf, rg = :rg, nome_genitora = :nome_genitora,
                email = :email, ativo = :ativo, atualizado_em = strftime('%Y-%m-%dT%H:%M:%SZ', 'now'){$senhaSql}
                WHERE id = :id AND perfil = 'professor'";
        $atualizar = $this->pdo->prepare($sql);
        unset($dados['senha_hash']);
        if ($senhaSql !== '') {
            $dados['senha_hash'] = password_hash((string) $request->json()['senha'], PASSWORD_DEFAULT);
        }
        $atualizar->execute($dados + ['id' => $id]);

        return Response::json(['data' => $this->professorPorId($id)]);
    }

    public function excluirProfessor(Request $request, int $id): Response
    {
        $this->exigirProfessor($id);
        $consulta = $this->pdo->prepare('DELETE FROM pessoas WHERE id = :id');
        $consulta->execute(['id' => $id]);

        return Response::noContent();
    }

    public function reservas(Request $request): Response
    {
        $consulta = $this->pdo->prepare(
            "SELECT r.*, l.nome AS laboratorio, p.nome AS professor,
             p.email AS professor_email, d.nome AS disciplina
             FROM reservas r JOIN laboratorios l ON l.id = r.laboratorio_id
             JOIN pessoas p ON p.id = r.professor_id
             JOIN disciplinas d ON d.id = r.disciplina_id
             ORDER BY r.data DESC, r.inicio DESC",
        );
        $consulta->execute();

        return Response::json(['data' => $consulta->fetchAll()]);
    }

    public function criarReserva(Request $request): Response
    {
        $dados = $this->validarReserva($this->completarPeriodoReserva($request->json()));
        $professorId = filter_var($dados['professor_id'] ?? null, FILTER_VALIDATE_INT);
        if ($professorId === false || $professorId < 1) {
            throw new ValidationException(['professor_id' => 'Selecione o professor responsável pela reserva.']);
        }
        $this->exigirProfessor($professorId);
        $laboratorio = $this->buscarLaboratorio($dados['laboratorio_id']);
        if ($laboratorio['situacao'] !== 'disponivel') {
            throw new ValidationException(['laboratorio_id' => 'Este laboratório não está disponível para reservas.']);
        }
        $this->exigirHorarioDisponivel($dados['data'], $dados['inicio'], $dados['fim']);
        if ($dados['quantidade_alunos'] > (int) $laboratorio['capacidade']) {
            throw new ValidationException(['quantidade_alunos' => 'A quantidade de alunos excede a capacidade do laboratório.']);
        }
        $this->verificarConflito($dados);
        $disciplinaId = $this->idDisciplina($dados['disciplina']);
        $consulta = $this->pdo->prepare(
            "INSERT INTO reservas (professor_id, laboratorio_id, disciplina_id, data, inicio, fim, quantidade_alunos, finalidade)
             VALUES (:professor_id, :laboratorio_id, :disciplina_id, :data, :inicio, :fim, :quantidade_alunos, :finalidade)",
        );
        try {
            $consulta->execute(array_diff_key($dados, ['professor_id' => true, 'disciplina' => true]) + [
                'professor_id' => $professorId,
                'disciplina_id' => $disciplinaId,
            ]);
        } catch (PDOException $erro) {
            if (str_contains($erro->getMessage(), 'conflito_reserva')) {
                throw new HttpException(409, 'reservation_conflict', 'O laboratório já possui uma reserva neste horário.');
            }
            throw $erro;
        }

        return Response::json(['data' => $this->reservaPorId((int) $this->pdo->lastInsertId())], 201);
    }

    public function atualizarReserva(Request $request, int $id): Response
    {
        $reserva = $this->reservaPorId($id);
        $dados = $request->json();

        $status = (string) ($dados['status'] ?? $reserva['status']);
        if (!in_array($status, ['pendente', 'aprovada', 'cancelada'], true)) {
            throw new ValidationException(['status' => 'Selecione um status válido.']);
        }
        $camposReserva = ['laboratorio_id', 'data', 'inicio', 'fim', 'disciplina', 'quantidade_alunos'];
        if (array_intersect($camposReserva, array_keys($dados)) !== []) {
            $atualizada = $this->validarReserva($this->completarPeriodoReserva($dados));
            $professorId = isset($dados['professor_id']) ? (int) $dados['professor_id'] : (int) $reserva['professor_id'];
            $this->exigirProfessor($professorId);
            $laboratorio = $this->buscarLaboratorio((int) $atualizada['laboratorio_id']);
            if ($status !== 'cancelada' && $laboratorio['situacao'] !== 'disponivel') {
                throw new ValidationException(['laboratorio_id' => 'Este laboratório não está disponível para reservas.']);
            }
            if ($status !== 'cancelada') {
                $this->exigirHorarioDisponivel($atualizada['data'], $atualizada['inicio'], $atualizada['fim']);
            }
            if ($atualizada['quantidade_alunos'] > (int) $laboratorio['capacidade']) {
                throw new ValidationException(['quantidade_alunos' => 'A quantidade de alunos excede a capacidade do laboratório.']);
            }
            $this->verificarConflito($atualizada, $id);
            try {
                $this->pdo->prepare(
                    "UPDATE reservas SET professor_id = :professor_id, laboratorio_id = :laboratorio_id,
                     disciplina_id = :disciplina_id, data = :data, inicio = :inicio, fim = :fim,
                     quantidade_alunos = :quantidade_alunos, finalidade = :finalidade, status = :status,
                     atualizado_em = strftime('%Y-%m-%dT%H:%M:%SZ', 'now') WHERE id = :id",
                )->execute(array_diff_key($atualizada, ['professor_id' => true, 'disciplina' => true]) + [
                    'professor_id' => $professorId,
                    'disciplina_id' => $this->idDisciplina($atualizada['disciplina']),
                    'status' => $status,
                    'id' => $id,
                ]);
            } catch (PDOException $erro) {
                if (str_contains($erro->getMessage(), 'conflito_reserva')) {
                    throw new HttpException(409, 'reservation_conflict', 'O laboratório já possui uma reserva neste horário.');
                }
                throw $erro;
            }

            return Response::json(['data' => $this->reservaPorId($id)]);
        }
        $this->pdo->prepare(
            "UPDATE reservas SET status = :status, atualizado_em = strftime('%Y-%m-%dT%H:%M:%SZ', 'now') WHERE id = :id",
        )->execute(['status' => $status, 'id' => $id]);

        return Response::json(['data' => $this->reservaPorId($id)]);
    }

    public function excluirReserva(Request $request, int $id): Response
    {
        $this->reservaPorId($id);
        $this->alterarStatusReserva($id, 'cancelada');

        return Response::noContent();
    }

    public function disponibilidade(Request $request): Response
    {
        $dados = $request->json();
        $data = (string) ($dados['data'] ?? '');
        $periodo = $this->completarPeriodoReserva($dados);
        $inicio = (string) $periodo['inicio'];
        $fim = (string) $periodo['fim'];
        $this->validarPeriodo($data, $inicio, $fim);
        $horarioDisponivel = $this->horarioDisponivel($data, $inicio, $fim);
        $capacidade = max(0, (int) ($dados['capacidade'] ?? 0));
        $softwareIds = $this->normalizarIds($dados['software_ids'] ?? []);
        $requisitosComputador = [
            'processador' => trim((string) ($dados['processador'] ?? '')),
            'memoria_ram' => trim((string) ($dados['memoria_ram'] ?? '')),
            'sistema_operacional' => trim((string) ($dados['sistema_operacional'] ?? '')),
        ];
        $laboratorios = $this->pdo->query(
            "SELECT l.*, COUNT(DISTINCT c.id) AS quantidade_computadores
             FROM laboratorios l LEFT JOIN computadores c ON c.laboratorio_id = l.id
             GROUP BY l.id ORDER BY l.nome",
        )->fetchAll();
        foreach ($laboratorios as &$laboratorio) {
            $laboratorioId = (int) $laboratorio['id'];
            $laboratorio['softwares'] = $this->softwaresDoLaboratorio($laboratorioId);
            $laboratorio['especificacoes'] = $this->resumoComputadores($laboratorioId);
            $consulta = $this->pdo->prepare(
                "SELECT COUNT(*) FROM reservas
                 WHERE laboratorio_id = :id AND data = :data AND status != 'cancelada'
                   AND :inicio < fim AND :fim > inicio",
            );
            $consulta->execute(['id' => $laboratorioId, 'data' => $data, 'inicio' => $inicio, 'fim' => $fim]);
            $laboratorio['disponivel_no_periodo'] = (int) $consulta->fetchColumn() === 0;
            $laboratorio['horario_disponivel'] = $horarioDisponivel;
            $laboratorio['periodo_inicio'] = $inicio;
            $laboratorio['periodo_fim'] = $fim;
            $laboratorio['capacidade_atende'] = (int) $laboratorio['capacidade'] >= $capacidade;
            $laboratorio['especificacoes_atendem'] = $this->especificacoesAtendem(
                $laboratorio['especificacoes'],
                $requisitosComputador,
            );
            $presentes = array_column($laboratorio['softwares'], 'id');
            $faltantes = array_values(array_diff($softwareIds, array_map('intval', $presentes)));
            $laboratorio['softwares_faltantes'] = $this->nomesSoftwares($faltantes);
            $laboratorio['atende_requisitos'] = $laboratorio['situacao'] === 'disponivel'
                && $laboratorio['disponivel_no_periodo']
                && $horarioDisponivel
                && $laboratorio['capacidade_atende']
                && $laboratorio['especificacoes_atendem']
                && $faltantes === [];
        }
        unset($laboratorio);

        return Response::json(['data' => $laboratorios]);
    }

    /** @param array<string, mixed> $dados
     *  @return array<string, mixed>
     */
    private function validarLaboratorio(array $dados): array
    {
        $nome = trim((string) ($dados['nome'] ?? ''));
        $bloco = trim((string) ($dados['bloco'] ?? ''));
        $capacidade = filter_var($dados['capacidade'] ?? null, FILTER_VALIDATE_INT);
        $situacao = (string) ($dados['situacao'] ?? 'disponivel');
        $erros = [];
        if ($nome === '' || strlen($nome) > 100) $erros['nome'] = 'Informe a identificação do laboratório.';
        if ($bloco === '' || strlen($bloco) > 100) $erros['bloco'] = 'Informe o bloco ou localização.';
        if ($capacidade === false || $capacidade < 1) $erros['capacidade'] = 'A capacidade deve ser maior que zero.';
        if (!in_array($situacao, ['disponivel', 'indisponivel', 'manutencao'], true)) $erros['situacao'] = 'Selecione uma situação válida.';
        $softwareIds = $this->normalizarIds($dados['software_ids'] ?? []);
        $this->validarSoftwareIds($softwareIds);
        if ($erros !== []) throw new ValidationException($erros);

        return [
            'nome' => $nome,
            'bloco' => $bloco,
            'capacidade' => $capacidade,
            'descricao' => trim((string) ($dados['descricao'] ?? '')),
            'situacao' => $situacao,
            'software_ids' => $softwareIds,
        ];
    }

    /** @param array<string, mixed> $dados
     *  @return array{nome: string, descricao: string}
     */
    private function validarSoftware(array $dados): array
    {
        $nome = trim((string) ($dados['nome'] ?? ''));
        if ($nome === '' || strlen($nome) > 100) {
            throw new ValidationException(['nome' => 'Informe o nome do software (até 100 caracteres).']);
        }

        return ['nome' => $nome, 'descricao' => trim((string) ($dados['descricao'] ?? ''))];
    }

    /** @param array<string, mixed> $dados
     *  @return array{dia_semana: int, inicio: string, fim: string, ativo: int}
     */
    private function validarHorario(array $dados): array
    {
        $dia = filter_var($dados['dia_semana'] ?? null, FILTER_VALIDATE_INT);
        $inicio = (string) ($dados['inicio'] ?? '');
        $fim = (string) ($dados['fim'] ?? '');
        $ativo = filter_var($dados['ativo'] ?? 1, FILTER_VALIDATE_INT);
        $erros = [];
        if ($dia === false || $dia < 1 || $dia > 7) $erros['dia_semana'] = 'Selecione um dia da semana válido.';
        if (!$this->horaValida($inicio) || !$this->horaValida($fim) || $inicio >= $fim) {
            $erros['horario'] = 'Informe um intervalo válido, com término após o início.';
        }
        if (!in_array($ativo, [0, 1], true)) $erros['ativo'] = 'A situação do horário é inválida.';
        if ($erros !== []) throw new ValidationException($erros);

        return ['dia_semana' => $dia, 'inicio' => $inicio, 'fim' => $fim, 'ativo' => $ativo];
    }

    /** @param array{dia_semana: int, inicio: string, fim: string, ativo: int} $dados */
    private function verificarHorarioSobreposto(array $dados, ?int $ignorarId = null): void
    {
        if ($dados['ativo'] !== 1) return;
        $consulta = $this->pdo->prepare(
            'SELECT 1 FROM horarios_disponiveis
             WHERE dia_semana = :dia_semana AND ativo = 1
               AND (:ignorar_nulo IS NULL OR id != :ignorar_id)
               AND :inicio < fim AND :fim > inicio LIMIT 1',
        );
        $consulta->execute([
            'dia_semana' => $dados['dia_semana'],
            'inicio' => $dados['inicio'],
            'fim' => $dados['fim'],
            'ignorar_nulo' => $ignorarId,
            'ignorar_id' => $ignorarId,
        ]);
        if ($consulta->fetchColumn()) {
            throw new HttpException(409, 'schedule_conflict', 'Este intervalo se sobrepõe a outro horário disponível.');
        }
    }

    private function exigirHorario(int $id): void
    {
        $consulta = $this->pdo->prepare('SELECT 1 FROM horarios_disponiveis WHERE id = :id');
        $consulta->execute(['id' => $id]);
        if (!$consulta->fetchColumn()) throw new NotFoundException('Horário disponível não encontrado.');
    }

    private function exigirHorarioDisponivel(string $data, string $inicio, string $fim): void
    {
        if (!$this->horarioDisponivel($data, $inicio, $fim)) {
            throw new ValidationException(['horario' => 'O período está fora dos horários disponíveis definidos pela administração.']);
        }
    }

    private function horarioDisponivel(string $data, string $inicio, string $fim): bool
    {
        $dia = (int) date('N', strtotime($data));
        $consulta = $this->pdo->prepare(
            'SELECT inicio, fim FROM horarios_disponiveis
             WHERE dia_semana = :dia_semana AND ativo = 1 ORDER BY inicio',
        );
        $consulta->execute(['dia_semana' => $dia]);
        $cobertoAte = $inicio;
        foreach ($consulta->fetchAll() as $periodo) {
            if ($periodo['inicio'] > $cobertoAte) return false;
            if ($periodo['fim'] > $cobertoAte) $cobertoAte = $periodo['fim'];
            if ($cobertoAte >= $fim) return true;
        }

        return false;
    }

    /**
     * Reservas sem horário usam automaticamente o período de funcionamento do dia.
     *
     * @param array<string, mixed> $dados
     * @return array<string, mixed>
     */
    private function completarPeriodoReserva(array $dados): array
    {
        $temInicio = isset($dados['inicio']) && $dados['inicio'] !== '';
        $temFim = isset($dados['fim']) && $dados['fim'] !== '';
        if ($temInicio && $temFim) return $dados;
        if ($temInicio || $temFim) {
            throw new ValidationException(['horario' => 'O horário é definido automaticamente pelo funcionamento do dia.']);
        }

        return $dados + $this->periodoDoDia((string) ($dados['data'] ?? ''));
    }

    /** @return array{inicio: string, fim: string} */
    private function periodoDoDia(string $data): array
    {
        if (!$this->dataValida($data) || $data < date('Y-m-d')) {
            throw new ValidationException(['data' => 'Selecione uma data válida, a partir de hoje.']);
        }
        $dia = (int) date('N', strtotime($data));
        $consulta = $this->pdo->prepare(
            'SELECT MIN(inicio) AS inicio, MAX(fim) AS fim FROM horarios_disponiveis
             WHERE dia_semana = :dia_semana AND ativo = 1',
        );
        $consulta->execute(['dia_semana' => $dia]);
        $periodo = $consulta->fetch();
        if (!$periodo || $periodo['inicio'] === null) {
            throw new ValidationException(['data' => 'Não há horário semanal disponível para o dia selecionado.']);
        }
        $inicio = (string) $periodo['inicio'];
        $fim = (string) $periodo['fim'];
        if ($data === date('Y-m-d') && $inicio <= date('H:i')) {
            $inicio = date('H:i', strtotime('+1 minute'));
        }
        if ($inicio >= $fim) {
            throw new ValidationException(['data' => 'O horário disponível para hoje já terminou.']);
        }

        return ['inicio' => $inicio, 'fim' => $fim];
    }

    private function idDisciplina(string $nome): int
    {
        $this->pdo->prepare('INSERT OR IGNORE INTO disciplinas (nome) VALUES (:nome)')->execute(['nome' => $nome]);
        $consulta = $this->pdo->prepare('SELECT id FROM disciplinas WHERE nome = :nome');
        $consulta->execute(['nome' => $nome]);

        return (int) $consulta->fetchColumn();
    }

    /** @param array<string, mixed> $dados
     *  @return array<string, mixed>
     */
    private function validarComputador(array $dados): array
    {
        $campos = ['identificacao', 'processador', 'memoria_ram', 'armazenamento', 'sistema_operacional'];
        $valores = [];
        $erros = [];
        foreach ($campos as $campo) {
            $valores[$campo] = trim((string) ($dados[$campo] ?? ''));
            if ($valores[$campo] === '' || strlen($valores[$campo]) > 120) {
                $erros[$campo] = 'Este campo é obrigatório (até 120 caracteres).';
            }
        }
        $estado = (string) ($dados['estado'] ?? 'funcionando');
        if (!in_array($estado, ['funcionando', 'problema', 'manutencao'], true)) $erros['estado'] = 'Selecione um estado válido.';
        if ($erros !== []) throw new ValidationException($erros);
        $softwareIds = $this->normalizarIds($dados['software_ids'] ?? []);
        $this->validarSoftwareIds($softwareIds);

        return $valores + [
            'placa_video' => trim((string) ($dados['placa_video'] ?? '')),
            'estado' => $estado,
            'software_ids' => $softwareIds,
        ];
    }

    /** @param array<string, mixed> $dados
     *  @return array<string, mixed>
     */
    private function validarProfessor(array $dados): array
    {
        $nome = trim((string) ($dados['nome'] ?? ''));
        $cpf = preg_replace('/\D+/', '', (string) ($dados['cpf'] ?? '')) ?? '';
        $rg = trim((string) ($dados['rg'] ?? ''));
        $genitora = trim((string) ($dados['nome_genitora'] ?? ''));
        $email = strtolower(trim((string) ($dados['email'] ?? '')));
        $ativo = (int) ($dados['ativo'] ?? 1);
        $erros = [];
        if (strlen($nome) < 3 || strlen($nome) > 120) $erros['nome'] = 'Informe um nome válido.';
        if (!(new \App\Domain\Cpf($cpf))->valido()) $erros['cpf'] = 'Informe um CPF válido.';
        if ($rg !== '' && (strlen($rg) < 4 || strlen($rg) > 20)) $erros['rg'] = 'Informe um RG válido.';
        if (strlen($genitora) < 3 || strlen($genitora) > 120) $erros['nome_genitora'] = 'Informe o nome da genitora.';
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) $erros['email'] = 'Informe um e-mail válido.';
        if (!in_array($ativo, [0, 1], true)) $erros['ativo'] = 'Situação inválida.';
        if ($erros !== []) throw new ValidationException($erros);
        $email = $email === '' ? null : $email;
        $stmt = $this->pdo->prepare('SELECT id FROM pessoas WHERE (cpf = :cpf OR email = :email) AND id != :id');
        $stmt->execute(['cpf' => $cpf, 'email' => $email, 'id' => (int) ($dados['id'] ?? 0)]);
        if ($stmt->fetch()) throw new ValidationException(['email' => 'CPF ou e-mail já cadastrado.']);

        return [
            'nome' => $nome, 'cpf' => $cpf, 'rg' => $rg, 'nome_genitora' => $genitora, 'email' => $email,
            'senha_hash' => null, 'ativo' => $ativo,
        ];
    }

    /** @param array<string, mixed> $dados
     *  @return array<string, mixed>
     */
    private function validarReserva(array $dados): array
    {
        $laboratorioId = filter_var($dados['laboratorio_id'] ?? null, FILTER_VALIDATE_INT);
        $quantidade = filter_var($dados['quantidade_alunos'] ?? null, FILTER_VALIDATE_INT);
        $data = (string) ($dados['data'] ?? '');
        $inicio = (string) ($dados['inicio'] ?? '');
        $fim = (string) ($dados['fim'] ?? '');
        $disciplina = trim((string) ($dados['disciplina'] ?? ''));
        $erros = [];
        if ($laboratorioId === false || $laboratorioId < 1) $erros['laboratorio_id'] = 'Selecione um laboratório.';
        if ($quantidade === false || $quantidade < 1) $erros['quantidade_alunos'] = 'Informe a quantidade de alunos.';
        if ($disciplina === '' || strlen($disciplina) > 120) $erros['disciplina'] = 'Informe a disciplina.';
        if (!$this->dataValida($data) || $data < date('Y-m-d')) $erros['data'] = 'Selecione uma data válida, a partir de hoje.';
        if (!$this->horaValida($inicio) || !$this->horaValida($fim) || $inicio >= $fim) $erros['horario'] = 'Informe um horário válido, com término após o início.';
        if ($erros !== []) throw new ValidationException($erros);
        if ($data === date('Y-m-d') && $inicio <= date('H:i')) throw new ValidationException(['inicio' => 'O horário de início já passou.']);

        return [
            'laboratorio_id' => $laboratorioId, 'data' => $data, 'inicio' => $inicio, 'fim' => $fim,
            'disciplina' => $disciplina, 'quantidade_alunos' => $quantidade,
            'finalidade' => trim((string) ($dados['finalidade'] ?? '')),
            'professor_id' => isset($dados['professor_id']) ? (int) $dados['professor_id'] : null,
        ];
    }

    /** @param array<string, mixed> $dados */
    private function verificarConflito(array $dados, ?int $ignorarReservaId = null): void
    {
        $consulta = $this->pdo->prepare(
            "SELECT 1 FROM reservas WHERE laboratorio_id = :id AND data = :data AND status != 'cancelada'
             AND (:ignorar_id_nulo IS NULL OR id != :ignorar_id)
             AND :inicio < fim AND :fim > inicio LIMIT 1",
        );
        $consulta->execute([
            'id' => $dados['laboratorio_id'], 'data' => $dados['data'], 'inicio' => $dados['inicio'],
            'fim' => $dados['fim'], 'ignorar_id_nulo' => $ignorarReservaId, 'ignorar_id' => $ignorarReservaId,
        ]);
        if ($consulta->fetchColumn()) {
            throw new HttpException(409, 'reservation_conflict', 'O laboratório já possui uma reserva neste horário.');
        }
    }

    private function validarPeriodo(string $data, string $inicio, string $fim): void
    {
        if (!$this->dataValida($data) || !$this->horaValida($inicio) || !$this->horaValida($fim) || $inicio >= $fim) {
            throw new ValidationException(['periodo' => 'Informe uma data e um intervalo de horários válidos.']);
        }
    }

    private function dataValida(string $data): bool
    {
        $dataObj = \DateTimeImmutable::createFromFormat('!Y-m-d', $data);
        return $dataObj !== false && $dataObj->format('Y-m-d') === $data;
    }

    private function horaValida(string $hora): bool
    {
        return preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $hora) === 1;
    }

    /** @return array<string, mixed> */
    private function buscarLaboratorio(int $id): array
    {
        $consulta = $this->pdo->prepare('SELECT * FROM laboratorios WHERE id = :id');
        $consulta->execute(['id' => $id]);
        $laboratorio = $consulta->fetch();
        if (!is_array($laboratorio)) throw new NotFoundException('Laboratório não encontrado.');

        return $laboratorio;
    }

    /** @return list<array<string, mixed>> */
    private function listarComputadores(int $laboratorioId): array
    {
        $consulta = $this->pdo->prepare('SELECT * FROM computadores WHERE laboratorio_id = :id ORDER BY identificacao');
        $consulta->execute(['id' => $laboratorioId]);
        $computadores = $consulta->fetchAll();
        foreach ($computadores as &$computador) {
            $software = $this->pdo->prepare(
                'SELECT s.id, s.nome FROM softwares s JOIN computador_softwares cs ON cs.software_id = s.id
                 WHERE cs.computador_id = :id ORDER BY s.nome',
            );
            $software->execute(['id' => $computador['id']]);
            $computador['softwares'] = $software->fetchAll();
        }
        unset($computador);

        return $computadores;
    }

    /** @return array<string, mixed> */
    private function computadorPorId(int $id): array
    {
        $consulta = $this->pdo->prepare('SELECT laboratorio_id FROM computadores WHERE id = :id');
        $consulta->execute(['id' => $id]);
        $laboratorioId = $consulta->fetchColumn();
        if ($laboratorioId === false) throw new NotFoundException('Computador não encontrado.');
        foreach ($this->listarComputadores((int) $laboratorioId) as $computador) {
            if ((int) $computador['id'] === $id) return $computador;
        }

        throw new NotFoundException('Computador não encontrado.');
    }

    /** @return array<string, mixed> */
    private function buscarComputador(int $laboratorioId, int $id): array
    {
        $consulta = $this->pdo->prepare('SELECT * FROM computadores WHERE id = :id AND laboratorio_id = :laboratorio_id');
        $consulta->execute(['id' => $id, 'laboratorio_id' => $laboratorioId]);
        $resultado = $consulta->fetch();
        if (!is_array($resultado)) throw new NotFoundException('Computador não encontrado neste laboratório.');

        return $resultado;
    }

    /** @return list<array<string, mixed>> */
    private function softwaresDoLaboratorio(int $id): array
    {
        $consulta = $this->pdo->prepare(
            'SELECT DISTINCT s.id, s.nome, s.descricao FROM softwares s
             WHERE EXISTS (
                SELECT 1 FROM laboratorio_softwares ls
                WHERE ls.software_id = s.id AND ls.laboratorio_id = :laboratorio_id
             ) OR EXISTS (
                SELECT 1 FROM computador_softwares cs
                JOIN computadores c ON c.id = cs.computador_id
                WHERE cs.software_id = s.id AND c.laboratorio_id = :laboratorio_id_pc
             ) ORDER BY s.nome',
        );
        $consulta->execute(['laboratorio_id' => $id, 'laboratorio_id_pc' => $id]);

        return $consulta->fetchAll();
    }

    /** @return array<string, int|string> */
    private function resumoComputadores(int $id): array
    {
        $consulta = $this->pdo->prepare(
            'SELECT processador, memoria_ram, armazenamento, placa_video, sistema_operacional, COUNT(*) AS quantidade
             FROM computadores WHERE laboratorio_id = :id GROUP BY processador, memoria_ram, armazenamento,
             placa_video, sistema_operacional ORDER BY quantidade DESC LIMIT 5',
        );
        $consulta->execute(['id' => $id]);

        return $consulta->fetchAll();
    }

    /**
     * @param list<array<string, mixed>> $especificacoes
     * @param array{processador: string, memoria_ram: string, sistema_operacional: string} $requisitos
     */
    private function especificacoesAtendem(array $especificacoes, array $requisitos): bool
    {
        $requisitos = array_filter($requisitos, static fn (string $valor): bool => $valor !== '');
        if ($requisitos === []) return true;

        foreach ($especificacoes as $spec) {
            $corresponde = true;
            foreach ($requisitos as $campo => $valor) {
                if (stripos((string) ($spec[$campo] ?? ''), $valor) === false) {
                    $corresponde = false;
                    break;
                }
            }
            if ($corresponde) return true;
        }

        return false;
    }

    /** @param list<int> $ids */
    private function salvarVinculos(string $tabela, string $chave, int $id, array $ids): void
    {
        if (!in_array($tabela, ['laboratorio_softwares', 'computador_softwares'], true)) {
            throw new \LogicException('Tabela de vínculo inválida.');
        }
        $remover = $this->pdo->prepare("DELETE FROM {$tabela} WHERE {$chave} = :id");
        $remover->execute(['id' => $id]);
        $inserir = $this->pdo->prepare("INSERT INTO {$tabela} ({$chave}, software_id) VALUES (:id, :software_id)");
        foreach ($ids as $softwareId) $inserir->execute(['id' => $id, 'software_id' => $softwareId]);
    }

    /** @param mixed $ids
     *  @return list<int>
     */
    private function normalizarIds(mixed $ids): array
    {
        if (!is_array($ids)) return [];
        $valores = [];
        foreach ($ids as $id) {
            $valor = filter_var($id, FILTER_VALIDATE_INT);
            if ($valor === false || $valor < 1) throw new ValidationException(['software_ids' => 'A lista de softwares contém um identificador inválido.']);
            $valores[] = $valor;
        }

        return array_values(array_unique($valores));
    }

    /** @param list<int> $ids */
    private function validarSoftwareIds(array $ids): void
    {
        if ($ids === []) return;
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $consulta = $this->pdo->prepare("SELECT COUNT(*) FROM softwares WHERE id IN ({$placeholders})");
        $consulta->execute($ids);
        if ((int) $consulta->fetchColumn() !== count($ids)) throw new ValidationException(['software_ids' => 'Um ou mais softwares não existem.']);
    }

    /** @param list<int> $ids
     *  @return list<string>
     */
    private function nomesSoftwares(array $ids): array
    {
        if ($ids === []) return [];
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $consulta = $this->pdo->prepare("SELECT nome FROM softwares WHERE id IN ({$placeholders}) ORDER BY nome");
        $consulta->execute($ids);

        return array_column($consulta->fetchAll(), 'nome');
    }

    private function exigirSoftware(int $id): void
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM softwares WHERE id = :id');
        $stmt->execute(['id' => $id]);
        if (!$stmt->fetchColumn()) throw new NotFoundException('Software não encontrado.');
    }

    private function exigirProfessor(int $id): void
    {
        $stmt = $this->pdo->prepare("SELECT 1 FROM pessoas WHERE id = :id AND perfil = 'professor' AND ativo = 1");
        $stmt->execute(['id' => $id]);
        if (!$stmt->fetchColumn()) throw new NotFoundException('Professor não encontrado ou inativo.');
    }

    /** @return array<string, mixed> */
    private function professorPorId(int $id): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, nome, cpf, rg, nome_genitora, email, ativo, criado_em FROM pessoas
             WHERE id = :id AND perfil = 'professor'",
        );
        $stmt->execute(['id' => $id]);
        $professor = $stmt->fetch();
        if (!is_array($professor)) throw new NotFoundException('Professor não encontrado.');

        return $professor;
    }

    /** @param array<string, mixed> $dados
     *  @return array<string, mixed>
     */
    private function dadosPublicosProfessor(array $dados): array
    {
        unset($dados['senha_hash']);
        $dados['ativo'] = 1;
        return $dados;
    }

    /** @return array<string, mixed> */
    private function reservaPorId(int $id): array
    {
        $consulta = $this->pdo->prepare(
            'SELECT r.*, l.nome AS laboratorio, p.nome AS professor, d.nome AS disciplina FROM reservas r
             JOIN laboratorios l ON l.id = r.laboratorio_id JOIN pessoas p ON p.id = r.professor_id
             JOIN disciplinas d ON d.id = r.disciplina_id
             WHERE r.id = :id',
        );
        $consulta->execute(['id' => $id]);
        $reserva = $consulta->fetch();
        if (!is_array($reserva)) throw new NotFoundException('Reserva não encontrada.');

        return $reserva;
    }

    private function alterarStatusReserva(int $id, string $status): void
    {
        $consulta = $this->pdo->prepare(
            "UPDATE reservas SET status = :status, atualizado_em = strftime('%Y-%m-%dT%H:%M:%SZ', 'now') WHERE id = :id",
        );
        $consulta->execute(['status' => $status, 'id' => $id]);
    }

    /** @param array<string, mixed> $reserva */
    private function reservaIniciada(array $reserva): bool
    {
        return $reserva['data'] < date('Y-m-d')
            || ($reserva['data'] === date('Y-m-d') && $reserva['inicio'] <= date('H:i'));
    }
}
