<?php

declare(strict_types=1);

use App\Domain\Cpf;
use App\Domain\Pessoa;
use App\Exception\HttpException;
use App\Exception\MethodNotAllowedException;
use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Http\ErrorHandler;
use App\Repository\PdoPessoaRepository;

/**
 * O tradutor de exceções: status, código, campos e cabeçalho Allow.
 * Estes casos fixam o contrato JSON de erro que o frontend consome.
 */
function testeErros(): int
{
    $casos = 0;
    $handler = new ErrorHandler();

    $validacao = $handler->toResponse(new ValidationException(['cpf' => 'O CPF é obrigatório.']));
    afirmarIgual(422, $validacao->status, 'validação responde 422');
    $casos++;
    afirmarIgual('validation_error', $validacao->body['error']['code'] ?? '', 'com code validation_error');
    $casos++;
    afirmarIgual(
        ['cpf' => 'O CPF é obrigatório.'],
        $validacao->body['error']['fields'] ?? [],
        'e o mapa campo => mensagem',
    );
    $casos++;
    afirmarContem(
        'application/json',
        $validacao->headers['Content-Type'] ?? '',
        'sempre como JSON',
    );
    $casos++;

    $metodo = $handler->toResponse(new MethodNotAllowedException(['GET', 'POST']));
    afirmarIgual([405, 'method_not_allowed'], [$metodo->status, $metodo->body['error']['code'] ?? ''], 'método errado responde 405');
    $casos++;
    afirmarIgual('GET, POST', $metodo->headers['Allow'] ?? '', 'com a lista de verbos no cabeçalho Allow');
    $casos++;

    $ausente = $handler->toResponse(new NotFoundException('Pessoa não encontrada.'));
    afirmarIgual(
        [404, 'not_found', 'Pessoa não encontrada.'],
        [$ausente->status, $ausente->body['error']['code'] ?? '', $ausente->body['error']['message'] ?? ''],
        'recurso ausente responde 404 com a mensagem da exceção',
    );
    $casos++;

    $json = $handler->toResponse(
        new HttpException(400, 'invalid_json', 'O corpo da requisição não é um JSON válido.'),
    );
    afirmarIgual([400, 'invalid_json'], [$json->status, $json->body['error']['code'] ?? ''], 'JSON inválido responde 400');
    $casos++;

    $conflito = null;

    try {
        (new PdoPessoaRepository($pdo = bancoEmMemoria()))
            ->criar(new Pessoa(null, 'Maria da Silva', new Cpf('11144477735'), 'MG-1234', 'Ana Lima'));
        (new PdoPessoaRepository($pdo))
            ->criar(new Pessoa(null, 'Outra Pessoa', new Cpf('11144477735'), 'MG-1', 'Ana'));
        afirmar('o UNIQUE do schema deveria recusar o CPF repetido', false);
    } catch (PDOException $recusado) {
        $conflito = $handler->toResponse($recusado);
    }

    afirmarIgual(
        [409, 'cpf_conflict'],
        [$conflito?->status, $conflito?->body['error']['code'] ?? ''],
        'CPF que o banco recusou responde 409',
    );
    $casos++;
    afirmarIgual(
        ['cpf' => 'Já existe uma pessoa cadastrada com este CPF.'],
        $conflito?->body['error']['fields'] ?? [],
        'e aponta o campo cpf, como o 422 faria',
    );
    $casos++;
    afirmarIgual(
        'Já existe uma pessoa cadastrada com este CPF.',
        $conflito?->body['error']['message'] ?? '',
        'com a mesma frase da pré-checagem',
    );
    $casos++;

    // SQLSTATE 23000 é qualquer violação de integridade; só a UNIQUE de cpf
    // pode ser traduzida como cpf_conflict.
    $arquivoIntegridade = sys_get_temp_dir() . '/crud-pessoas-integridade.log';
    @unlink($arquivoIntegridade);
    $logAnteriorIntegridade = ini_set('error_log', $arquivoIntegridade);
    $outraIntegridade = $handler->toResponse(
        new PDOException('NOT NULL constraint failed: pessoas.nome', 23000),
    );
    ini_set('error_log', $logAnteriorIntegridade === false ? '' : $logAnteriorIntegridade);

    afirmarIgual(
        [409, 'integrity_conflict'],
        [$outraIntegridade->status, $outraIntegridade->body['error']['code'] ?? ''],
        '23000 que não é CPF responde 409 genérico',
    );
    $casos++;
    afirmar(
        'e não aponta o campo cpf',
        !isset($outraIntegridade->body['error']['fields']['cpf']),
    );
    $casos++;
    @unlink($arquivoIntegridade);

    $arquivoDeLog = sys_get_temp_dir() . '/crud-pessoas-erro.log';
    @unlink($arquivoDeLog);
    $logAnterior = ini_set('error_log', $arquivoDeLog);
    $interno = $handler->toResponse(new RuntimeException('senha=segredo vazou no log'));
    ini_set('error_log', $logAnterior === false ? '' : $logAnterior);

    afirmarIgual(
        [500, 'internal_error', 'Erro interno do servidor.'],
        [
            $interno->status,
            $interno->body['error']['code'] ?? '',
            $interno->body['error']['message'] ?? '',
        ],
        'erro não previsto responde 500 sem vazar a mensagem interna',
    );
    $casos++;
    afirmarContem(
        'RuntimeException',
        (string) @file_get_contents($arquivoDeLog),
        'e manda o detalhe para o log, não para o cliente',
    );
    $casos++;
    @unlink($arquivoDeLog);

    return $casos;
}
