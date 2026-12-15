<?php

declare(strict_types=1);

namespace App;

use App\Config\Config;
use App\Controller\LaboratorioController;
use App\Database\Connection;
use App\Http\Cors;
use App\Http\ErrorHandler;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use Throwable;

/**
 * Composition root: monta as dependências e orquestra o ciclo
 * requisição → roteamento → resposta.
 * Mapeamento de erros e rotas ficam em ErrorHandler e Routes.
 */
final class Bootstrap
{
    public function __construct(private readonly ErrorHandler $errorHandler = new ErrorHandler())
    {
    }

    public function handle(): Response
    {
        date_default_timezone_set(getenv('APP_TIMEZONE') ?: 'America/Sao_Paulo');
        $request = Request::fromGlobals();
        $corsHeaders = (new Cors(Config::corsAllowedOrigins()))->headersFor($request);

        try {
            $response = $request->method() === 'OPTIONS'
                ? Response::noContent() // resposta ao preflight do navegador
                : $this->router()->dispatch($request);
        } catch (Throwable $exception) {
            $response = $this->errorHandler->toResponse($exception);
        }

        return $response->withHeaders($corsHeaders);
    }

    private function router(): Router
    {
        $router = new Router();

        Routes::register($router, fn (): LaboratorioController => $this->laboratorioController());

        return $router;
    }

    private function laboratorioController(): LaboratorioController
    {
        $pdo = Connection::create(Config::dbPath());

        return new LaboratorioController($pdo);
    }
}
