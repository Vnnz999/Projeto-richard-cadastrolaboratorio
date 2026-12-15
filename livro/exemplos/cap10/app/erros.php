<?php

declare(strict_types=1);

/**
 * Erro que já sabe qual status HTTP merece.
 *
 * O controlador lança; ninguém mais monta JSON de erro à mão. Assim como
 * Pessoas é a única classe que fala SQL, traduzir() é a única função que
 * decide a forma do erro na resposta.
 */
class ErroHttp extends RuntimeException
{
    /**
     * @param array<string, string> $campos erros por campo, como validar() devolve
     */
    public function __construct(
        public readonly int $status,
        public readonly string $codigo,
        string $mensagem,
        public readonly array $campos = [],
    ) {
        parent::__construct($mensagem);
    }
}

/** 405 carrega a lista de métodos que o caminho aceita, para o cabeçalho Allow. */
final class MetodoNaoPermitido extends ErroHttp
{
    /** @param list<string> $permitidos */
    public function __construct(public readonly array $permitidos)
    {
        parent::__construct(
            405,
            'method_not_allowed',
            'Método HTTP não permitido para esta rota.',
        );
    }
}

/**
 * Transforma qualquer exceção em resposta. Para a API, JSON; para o site, HTML.
 *
 * PDOException com código 23000 é a restrição UNIQUE falando: o CPF chegou
 * duas vezes ao banco. O capítulo 9 deixou essa tradução para cá.
 */
function traduzir(Throwable $erro, bool $paraApi): Resposta
{
    [$status, $codigo, $mensagem, $campos] = classificar($erro);

    if ($paraApi) {
        $corpo = ['error' => ['code' => $codigo, 'message' => $mensagem]];

        if ($campos !== []) {
            $corpo['error']['fields'] = $campos;
        }

        $resposta = Resposta::json($corpo, $status);
    } else {
        $resposta = Resposta::html(paginaDeErro($status, $mensagem, $campos), $status);
    }

    if ($erro instanceof MetodoNaoPermitido) {
        $resposta = $resposta->com(['Allow' => implode(', ', $erro->permitidos)]);
    }

    return $resposta;
}

/**
 * @return array{0: int, 1: string, 2: string, 3: array<string, string>}
 */
function classificar(Throwable $erro): array
{
    if ($erro instanceof ErroHttp) {
        return [$erro->status, $erro->codigo, $erro->getMessage(), $erro->campos];
    }

    if ($erro instanceof PDOException && (string) $erro->getCode() === '23000') {
        return [409, 'cpf_conflict', 'Já existe uma pessoa cadastrada com este CPF.', [
            'cpf' => 'Já existe uma pessoa cadastrada com este CPF.',
        ]];
    }

    error_log('[cadastro] ' . $erro::class . ': ' . $erro->getMessage());

    return [500, 'internal_error', 'Erro interno do servidor.', []];
}

/** @param array<string, string> $campos */
function paginaDeErro(int $status, string $mensagem, array $campos = []): string
{
    $itens = '';

    foreach ($campos as $campo => $texto) {
        $itens .= '<li>' . e($campo) . ': ' . e($texto) . '</li>';
    }

    $lista = $itens === '' ? '' : '<ul>' . $itens . '</ul>';

    return visao('erro', [
        'titulo' => 'Erro ' . $status,
        'mensagem' => $mensagem,
        'lista' => $lista,
    ]);
}
