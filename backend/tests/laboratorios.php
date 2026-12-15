<?php

declare(strict_types=1);

use App\Controller\LaboratorioController;
use App\Exception\HttpException;
use App\Exception\ValidationException;
use App\Http\Request;

/** Gera CPF válido a partir de uma base fixa de nove dígitos. */
function cpfDeTeste(string $base): string
{
    $calcular = static function (string $digitos): int {
        $soma = 0;
        $peso = strlen($digitos) + 1;
        for ($indice = 0; $indice < strlen($digitos); $indice++) {
            $soma += (int) $digitos[$indice] * ($peso - $indice);
        }
        $resto = $soma % 11;

        return $resto < 2 ? 0 : 11 - $resto;
    };

    $primeiro = $calcular($base);

    return $base . $primeiro . $calcular($base . $primeiro);
}

/**
 * @param array<string, mixed> $dados
 */
function requisicaoLaboratorio(array $dados, string $token = '', string $caminho = '/'): Request
{
    $cabecalhos = ['content-type' => 'application/json'];
    if ($token !== '') $cabecalhos['authorization'] = 'Bearer ' . $token;

    return Request::fromValues('POST', $caminho, [
        ...$cabecalhos,
    ], json_encode($dados, JSON_THROW_ON_ERROR));
}

function testeSistemaLaboratorios(): int
{
    $pdo = bancoEmMemoria();
    $controller = new LaboratorioController($pdo);
    $criarProfessor = static function (string $nome, string $base, string $email) use ($controller): array {
        return $controller->criarProfessor(requisicaoLaboratorio([
            'nome' => $nome,
            'cpf' => cpfDeTeste($base),
            'rg' => 'MG-1234',
            'nome_genitora' => 'Ana de Teste',
            'email' => $email,
        ]))->body['data'];
    };
    $admin = ['token' => ''];
    $professor = ['token' => ''];
    $outroProfessor = ['token' => ''];
    $professor['id'] = $criarProfessor('Professor de Teste', '123456789', 'professor@teste.local')['id'];
    $outroProfessor['id'] = $criarProfessor('Outra Professora', '111222333', '')['id'];
    $casos = 0;

    $software = $controller->criarSoftware(
        requisicaoLaboratorio(['nome' => 'Python', 'descricao' => 'Ambiente de desenvolvimento'], $admin['token']),
    )->body['data'];
    $laboratorio = $controller->criarLaboratorio(requisicaoLaboratorio([
        'nome' => 'Laboratório de Teste',
        'bloco' => 'Bloco A',
        'capacidade' => 30,
        'descricao' => 'Sala de teste automatizado',
        'situacao' => 'disponivel',
        'software_ids' => [$software['id']],
    ], $admin['token']))->body['data'];
    afirmarIgual(201, $controller->criarComputador(requisicaoLaboratorio([
        'identificacao' => 'PC-01',
        'processador' => 'Intel Core i5',
        'memoria_ram' => '16 GB',
        'armazenamento' => 'SSD 512 GB',
        'placa_video' => 'Integrada',
        'sistema_operacional' => 'Linux',
        'estado' => 'funcionando',
        'software_ids' => [$software['id']],
    ], $admin['token']), (int) $laboratorio['id'])->status, 'administrador cadastra computador e seus softwares');
    $detalhe = $controller->laboratorio(
        Request::fromValues('GET', '/laboratorios/' . $laboratorio['id'], ['authorization' => 'Bearer ' . $admin['token']]),
        (int) $laboratorio['id'],
    )->body['data'];
    afirmarIgual(1, count($detalhe['computadores']), 'detalhe do laboratório inclui os computadores');
    afirmarIgual('Python', $detalhe['computadores'][0]['softwares'][0]['nome'], 'computador expõe seus softwares');
    $casos += 3;

    $data = date('Y-m-d', strtotime('+1 day'));
    $horario = $controller->criarHorario(requisicaoLaboratorio([
        'dia_semana' => (int) date('N', strtotime($data)),
        'inicio' => '07:00',
        'fim' => '18:00',
        'ativo' => 1,
    ], $admin['token']))->body['data'];
    afirmar('período semanal pode ser configurado sem login', $horario['id'] > 0);
    $casos++;

    $sobreposicaoHorario = capturar(fn () => $controller->criarHorario(requisicaoLaboratorio([
        'dia_semana' => (int) date('N', strtotime($data)),
        'inicio' => '17:00',
        'fim' => '20:00',
        'ativo' => 1,
    ], $admin['token'])));
    afirmar('períodos semanais sobrepostos são recusados', $sobreposicaoHorario instanceof HttpException && $sobreposicaoHorario->status() === 409);
    $casos++;

    $laboratoriosDisponiveis = $controller->disponibilidade(requisicaoLaboratorio([
        'data' => $data,
        'inicio' => '10:00',
        'fim' => '11:00',
        'capacidade' => 25,
        'software_ids' => [(int) $software['id']],
    ], $professor['token']))->body['data'];
    afirmar(
        'consulta inteligente identifica laboratório compatível na agenda',
        count($laboratoriosDisponiveis) === 1
            && $laboratoriosDisponiveis[0]['horario_disponivel']
            && $laboratoriosDisponiveis[0]['disponivel_no_periodo']
            && $laboratoriosDisponiveis[0]['periodo_inicio'] === '10:00'
            && $laboratoriosDisponiveis[0]['periodo_fim'] === '11:00'
            && $laboratoriosDisponiveis[0]['atende_requisitos'],
    );
    $casos++;

    $reservaDados = [
        'laboratorio_id' => (int) $laboratorio['id'],
        'data' => $data,
        'inicio' => '10:00',
        'fim' => '11:00',
        'disciplina' => 'Programação',
        'quantidade_alunos' => 25,
        'finalidade' => 'Aula prática',
        'professor_id' => $professor['id'],
    ];
    $foraDoHorario = capturar(fn () => $controller->criarReserva(requisicaoLaboratorio(
        array_merge($reservaDados, ['inicio' => '18:30', 'fim' => '19:00']),
        $professor['token'],
    )));
    afirmar('reserva fora da agenda semanal é recusada', $foraDoHorario instanceof ValidationException);
    $casos++;

    $reserva = $controller->criarReserva(requisicaoLaboratorio($reservaDados, $professor['token']))->body['data'];
    afirmarIgual('pendente', $reserva['status'], 'solicitação fica pendente de aprovação');
    $casos++;

    $conflito = capturar(
        fn () => $controller->criarReserva(requisicaoLaboratorio(array_merge($reservaDados, ['inicio' => '10:30', 'fim' => '11:30']), $professor['token'])),
    );
    afirmar('intervalo sobreposto é recusado com HTTP 409', $conflito instanceof HttpException && $conflito->status() === 409);
    $casos++;

    $reservasPublicas = $controller->reservas(Request::fromValues('GET', '/reservas'))->body['data'];
    afirmarIgual(1, count($reservasPublicas), 'reservas podem ser consultadas sem login');
    $casos++;

    $excesso = capturar(fn () => $controller->criarReserva(
        requisicaoLaboratorio(array_merge($reservaDados, ['quantidade_alunos' => 31, 'inicio' => '12:00', 'fim' => '13:00']), $professor['token']),
    ));
    afirmar('reserva acima da capacidade é recusada', $excesso instanceof ValidationException);
    $casos++;

    $aprovada = $controller->atualizarReserva(
        Request::fromValues('PUT', '/reservas/' . $reserva['id'], [
            'content-type' => 'application/json',
            'authorization' => 'Bearer ' . $admin['token'],
        ], '{"status":"aprovada"}'),
        (int) $reserva['id'],
    )->body['data'];
    afirmarIgual('aprovada', $aprovada['status'], 'administrador aprova reserva');
    $casos++;

    $cancelada = $controller->atualizarReserva(
        Request::fromValues('PUT', '/reservas/' . $reserva['id'], [
            'content-type' => 'application/json',
            'authorization' => 'Bearer ' . $professor['token'],
        ], '{"status":"cancelada"}'),
        (int) $reserva['id'],
    )->body['data'];
    afirmarIgual('cancelada', $cancelada['status'], 'professor cancela a própria reserva futura');
    $casos++;

    $reservaDia = $controller->criarReserva(requisicaoLaboratorio([
        'laboratorio_id' => (int) $laboratorio['id'],
        'data' => $data,
        'disciplina' => 'Aula durante o dia',
        'quantidade_alunos' => 20,
        'professor_id' => $professor['id'],
    ]))->body['data'];
    afirmar(
        'reserva sem horários usa automaticamente o período semanal completo',
        $reservaDia['inicio'] === '07:00' && $reservaDia['fim'] === '18:00',
    );
    $casos++;

    $conflitoNoMesmoDia = capturar(fn () => $controller->criarReserva(requisicaoLaboratorio([
        'laboratorio_id' => (int) $laboratorio['id'],
        'data' => $data,
        'inicio' => '09:00',
        'fim' => '10:00',
        'disciplina' => 'Outra aula',
        'quantidade_alunos' => 20,
        'professor_id' => $outroProfessor['id'],
    ])));
    afirmar(
        'reserva diária impede outra reserva no mesmo laboratório e data',
        $conflitoNoMesmoDia instanceof HttpException && $conflitoNoMesmoDia->status() === 409,
    );
    $casos++;

    $indisponivel = $controller->atualizarLaboratorio(requisicaoLaboratorio([
        'nome' => $laboratorio['nome'],
        'bloco' => $laboratorio['bloco'],
        'capacidade' => $laboratorio['capacidade'],
        'descricao' => $laboratorio['descricao'],
        'situacao' => 'manutencao',
        'software_ids' => [$software['id']],
    ], $admin['token']), (int) $laboratorio['id']);
    $manutencao = capturar(fn () => $controller->criarReserva(
        requisicaoLaboratorio(array_merge($reservaDados, ['inicio' => '14:00', 'fim' => '15:00']), $professor['token']),
    ));
    afirmarIgual('manutencao', $indisponivel->body['data']['situacao'], 'administrador atualiza situação do laboratório');
    afirmar('laboratório em manutenção recusa reserva', $manutencao instanceof ValidationException);
    $casos += 2;

    $softwarePublico = $controller->criarSoftware(
        requisicaoLaboratorio(['nome' => 'Não permitido'], $professor['token']),
    );
    afirmarIgual(201, $softwarePublico->status, 'gerenciamento fica acessível sem login');
    $casos++;

    return $casos;
}
