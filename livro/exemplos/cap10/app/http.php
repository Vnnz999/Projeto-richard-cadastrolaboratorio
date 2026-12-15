<?php

declare(strict_types=1);

/**
 * A entrada e a saída de uma requisição, como objetos.
 *
 * Nada aqui conhece pessoas, banco ou HTML. Requisicao lê o que chegou;
 * Resposta guarda o que vai sair. Quem escreve na saída é emitir(), e só ela
 * chama http_response_code() e header().
 */

/** O pedido que chegou: método, caminho, consulta, formulário, cabeçalhos e corpo. */
final class Requisicao
{
    /**
     * @param array<string, string> $consulta
     * @param array<string, mixed>  $formulario
     * @param array<string, string> $cabecalhos
     */
    public function __construct(
        private readonly string $metodo,
        private readonly string $caminho,
        private readonly array $consulta = [],
        private readonly array $formulario = [],
        private readonly array $cabecalhos = [],
        private readonly string $corpo = '',
    ) {
    }

    /** Lê a requisição do Apache. É o único ponto do app que toca em superglobal. */
    public static function deGlobais(): self
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $caminho = (string) (parse_url($uri, PHP_URL_PATH) ?: '/');

        return new self(
            (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            $caminho,
            $_GET,
            $_POST,
            self::cabecalhosDe($_SERVER),
            (string) file_get_contents('php://input'),
        );
    }

    public function metodo(): string
    {
        return strtoupper($this->metodo);
    }

    public function caminho(): string
    {
        $caminho = $this->caminho === '' ? '/' : $this->caminho;

        return $caminho === '/' ? $caminho : rtrim($caminho, '/');
    }

    /** Um campo da query string, sem espaços nas pontas. */
    public function consulta(string $nome): string
    {
        return trim((string) ($this->consulta[$nome] ?? ''));
    }

    /** Um campo do formulário HTML, sem espaços nas pontas. */
    public function campo(string $nome): string
    {
        return trim((string) ($this->formulario[$nome] ?? ''));
    }

    /** @return array<string, mixed> */
    public function formulario(): array
    {
        return $this->formulario;
    }

    public function cabecalho(string $nome): ?string
    {
        return $this->cabecalhos[strtolower($nome)] ?? null;
    }

    /**
     * O corpo como array, para quem já sabe que veio JSON.
     *
     * @return array<string, mixed>
     */
    public function json(): array
    {
        if (trim($this->corpo) === '') {
            return [];
        }

        try {
            $dados = json_decode($this->corpo, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new ErroHttp(400, 'invalid_json', 'O corpo da requisição não é um JSON válido.');
        }

        return is_array($dados) ? $dados : [];
    }

    /**
     * O corpo como array, recusando quem não anunciou JSON.
     *
     * @return array<string, mixed>
     */
    public function dadosJson(): array
    {
        $tipo = (string) $this->cabecalho('content-type');

        if (!str_contains($tipo, 'application/json')) {
            throw new ErroHttp(
                415,
                'unsupported_media_type',
                'Envie o corpo com Content-Type: application/json.',
            );
        }

        return $this->json();
    }

    /**
     * @param array<string, mixed> $servidor
     * @return array<string, string>
     */
    private static function cabecalhosDe(array $servidor): array
    {
        $cabecalhos = [];

        foreach ($servidor as $chave => $valor) {
            if (str_starts_with($chave, 'HTTP_')) {
                $nome = strtolower(str_replace('_', '-', substr($chave, 5)));
                $cabecalhos[$nome] = (string) $valor;
            }
        }

        if (isset($servidor['CONTENT_TYPE'])) {
            $cabecalhos['content-type'] = (string) $servidor['CONTENT_TYPE'];
        }

        return $cabecalhos;
    }
}

/** A resposta pronta: status, corpo e cabeçalhos. Não escreve nada sozinha. */
final class Resposta
{
    /** @param array<string, string> $cabecalhos */
    private function __construct(
        public readonly int $status,
        public readonly string $corpo = '',
        public readonly array $cabecalhos = [],
    ) {
    }

    public static function html(string $corpo, int $status = 200): self
    {
        return new self($status, $corpo, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    /** @param array<string, mixed> $dados */
    public static function json(array $dados, int $status = 200, array $cabecalhos = []): self
    {
        $corpo = json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return new self(
            $status,
            $corpo === false ? '' : $corpo,
            ['Content-Type' => 'application/json; charset=utf-8'] + $cabecalhos,
        );
    }

    /** 204 não tem corpo, e é por isso que ele existe. */
    public static function vazio(int $status = 204): self
    {
        return new self($status);
    }

    public static function redirecionar(string $para, int $status = 302): self
    {
        return new self($status, '', ['Location' => $para]);
    }

    /** @param array<string, string> $cabecalhos */
    public function com(array $cabecalhos): self
    {
        return new self($this->status, $this->corpo, $this->cabecalhos + $cabecalhos);
    }

    public function emitir(): void
    {
        http_response_code($this->status);

        foreach ($this->cabecalhos as $nome => $valor) {
            header($nome . ': ' . $valor);
        }

        echo $this->corpo;
    }
}
