<?php

declare(strict_types=1);

namespace App\Http;

use App\Exception\HttpException;
use App\Exception\MethodNotAllowedException;
use InvalidArgumentException;

/**
 * Roteador minimalista: associa método + caminho a um manipulador.
 * Suporta parâmetros no formato /pessoas/{id} e restrições de tipo
 * como /pessoas/{id:int}; um valor fora do padrão não casa com a rota.
 */
final class Router
{
    /** Tipos aceitos em parâmetros de rota. */
    private const PADROES_DE_PARAMETRO = [
        'int' => '[0-9]+',
        'string' => '[^/]+',
    ];

    /**
     * @var list<array{method: string, pattern: string, handler: callable}>
     */
    private array $routes = [];

    public function get(string $path, callable $handler): void
    {
        $this->map('GET', $path, $handler);
    }

    public function post(string $path, callable $handler): void
    {
        $this->map('POST', $path, $handler);
    }

    public function put(string $path, callable $handler): void
    {
        $this->map('PUT', $path, $handler);
    }

    public function delete(string $path, callable $handler): void
    {
        $this->map('DELETE', $path, $handler);
    }

    /**
     * Registra uma rota para qualquer verbo HTTP.
     * Mantém o roteador aberto para extensão (ex.: PATCH) sem alteração (OCP).
     */
    public function map(string $method, string $path, callable $handler): void
    {
        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => '#^' . $this->toRegex($path) . '$#',
            'handler' => $handler,
        ];
    }

    public function dispatch(Request $request): Response
    {
        $allowedMethods = [];

        foreach ($this->routes as $route) {
            if (preg_match($route['pattern'], $request->path(), $matches) !== 1) {
                continue;
            }

            if ($route['method'] !== $request->method()) {
                $allowedMethods[] = $route['method'];
                continue;
            }

            return ($route['handler'])($request, $this->extractParams($matches));
        }

        if ($allowedMethods !== []) {
            throw new MethodNotAllowedException(array_values(array_unique($allowedMethods)));
        }

        throw new HttpException(404, 'route_not_found', 'Rota não encontrada.');
    }

    private function toRegex(string $path): string
    {
        $segments = array_map(
            static function (string $segment): string {
                if (preg_match('/^\{([a-zA-Z_][a-zA-Z0-9_]*)(?::([a-z]+))?\}$/', $segment, $match) !== 1) {
                    return preg_quote($segment, '#');
                }

                $tipo = $match[2] ?? 'string';

                if (!isset(self::PADROES_DE_PARAMETRO[$tipo])) {
                    throw new InvalidArgumentException(sprintf('Tipo de parâmetro desconhecido: %s.', $tipo));
                }

                return '(?P<' . $match[1] . '>' . self::PADROES_DE_PARAMETRO[$tipo] . ')';
            },
            explode('/', $path),
        );

        return implode('/', $segments);
    }

    /**
     * @param array<int|string, string> $matches
     * @return array<string, string>
     */
    private function extractParams(array $matches): array
    {
        return array_filter(
            $matches,
            static fn (int|string $key): bool => is_string($key),
            ARRAY_FILTER_USE_KEY,
        );
    }
}
