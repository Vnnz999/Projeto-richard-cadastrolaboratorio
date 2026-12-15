<?php

declare(strict_types=1);

/**
 * A tabela de rotas e o despacho.
 *
 * Rota é dado, não código: método, padrão e ação. O `{id}` do padrão vira
 * parâmetro para a ação. Caminho conhecido com método errado responde 405 e
 * diz quais métodos aceita; caminho desconhecido responde 404.
 */
final class Roteador
{
    /** @var list<array{metodo: string, padrao: string, acao: callable}> */
    private array $rotas = [];

    public function get(string $padrao, callable $acao): void
    {
        $this->adicionar('GET', $padrao, $acao);
    }

    public function post(string $padrao, callable $acao): void
    {
        $this->adicionar('POST', $padrao, $acao);
    }

    public function put(string $padrao, callable $acao): void
    {
        $this->adicionar('PUT', $padrao, $acao);
    }

    public function delete(string $padrao, callable $acao): void
    {
        $this->adicionar('DELETE', $padrao, $acao);
    }

    public function adicionar(string $metodo, string $padrao, callable $acao): void
    {
        $this->rotas[] = [
            'metodo' => strtoupper($metodo),
            'padrao' => $padrao,
            'acao' => $acao,
        ];
    }

    /** @return list<string> os métodos aceitos no caminho, para o cabeçalho Allow */
    public function despachar(Requisicao $requisicao): Resposta
    {
        $permitidos = [];

        foreach ($this->rotas as $rota) {
            $parametros = $this->casar($rota['padrao'], $requisicao->caminho());

            if ($parametros === null) {
                continue;
            }

            if ($rota['metodo'] !== $requisicao->metodo()) {
                $permitidos[] = $rota['metodo'];
                continue;
            }

            return ($rota['acao'])($requisicao, $parametros);
        }

        if ($permitidos !== []) {
            throw new MetodoNaoPermitido(array_values(array_unique($permitidos)));
        }

        throw new ErroHttp(404, 'route_not_found', 'Rota não encontrada.');
    }

    /**
     * Compara um padrão com o caminho e devolve os parâmetros, ou null.
     *
     * @return array<string, string>|null
     */
    private function casar(string $padrao, string $caminho): ?array
    {
        $esperados = explode('/', trim($padrao, '/'));
        $recebidos = explode('/', trim($caminho, '/'));

        if (count($esperados) !== count($recebidos)) {
            return null;
        }

        $parametros = [];

        foreach ($esperados as $indice => $esperado) {
            $recebido = $recebidos[$indice];

            if (preg_match('/^\{([a-z_][a-z0-9_]*)\}$/', $esperado, $achado) === 1) {
                if ($recebido === '') {
                    return null;
                }

                $parametros[$achado[1]] = $recebido;
                continue;
            }

            if ($esperado !== $recebido) {
                return null;
            }
        }

        return $parametros;
    }
}
