<?php

declare(strict_types=1);

namespace App;

use App\Controller\LaboratorioController;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;

final class Routes
{
    /** @param callable(): LaboratorioController $controller */
    public static function register(Router $router, callable $controller): void
    {
        $router->get('/health', static fn (): Response => Response::json(['status' => 'ok']));

        $router->get('/dashboard', static fn (Request $request): Response => $controller()->dashboard($request));

        $router->get('/laboratorios', static fn (Request $request): Response => $controller()->laboratorios($request));
        $router->post('/laboratorios', static fn (Request $request): Response => $controller()->criarLaboratorio($request));
        $router->get('/laboratorios/{id:int}', static fn (Request $request, array $params): Response => $controller()->laboratorio($request, (int) $params['id']));
        $router->put('/laboratorios/{id:int}', static fn (Request $request, array $params): Response => $controller()->atualizarLaboratorio($request, (int) $params['id']));
        $router->delete('/laboratorios/{id:int}', static fn (Request $request, array $params): Response => $controller()->excluirLaboratorio($request, (int) $params['id']));
        $router->get('/laboratorios/{id:int}/computadores', static fn (Request $request, array $params): Response => $controller()->computadores($request, (int) $params['id']));
        $router->post('/laboratorios/{id:int}/computadores', static fn (Request $request, array $params): Response => $controller()->criarComputador($request, (int) $params['id']));
        $router->put('/laboratorios/{id:int}/computadores/{computadorId:int}', static fn (Request $request, array $params): Response => $controller()->atualizarComputador($request, (int) $params['id'], (int) $params['computadorId']));
        $router->delete('/laboratorios/{id:int}/computadores/{computadorId:int}', static fn (Request $request, array $params): Response => $controller()->excluirComputador($request, (int) $params['id'], (int) $params['computadorId']));

        $router->get('/softwares', static fn (Request $request): Response => $controller()->listarSoftwares($request));
        $router->post('/softwares', static fn (Request $request): Response => $controller()->criarSoftware($request));
        $router->put('/softwares/{id:int}', static fn (Request $request, array $params): Response => $controller()->atualizarSoftware($request, (int) $params['id']));
        $router->delete('/softwares/{id:int}', static fn (Request $request, array $params): Response => $controller()->excluirSoftware($request, (int) $params['id']));

        $router->get('/horarios', static fn (Request $request): Response => $controller()->horarios($request));
        $router->post('/horarios', static fn (Request $request): Response => $controller()->criarHorario($request));
        $router->put('/horarios/{id:int}', static fn (Request $request, array $params): Response => $controller()->atualizarHorario($request, (int) $params['id']));
        $router->delete('/horarios/{id:int}', static fn (Request $request, array $params): Response => $controller()->excluirHorario($request, (int) $params['id']));

        $router->post('/disponibilidade', static fn (Request $request): Response => $controller()->disponibilidade($request));
        $router->get('/reservas', static fn (Request $request): Response => $controller()->reservas($request));
        $router->post('/reservas', static fn (Request $request): Response => $controller()->criarReserva($request));
        $router->put('/reservas/{id:int}', static fn (Request $request, array $params): Response => $controller()->atualizarReserva($request, (int) $params['id']));
        $router->delete('/reservas/{id:int}', static fn (Request $request, array $params): Response => $controller()->excluirReserva($request, (int) $params['id']));

        $router->get('/professores', static fn (Request $request): Response => $controller()->professores($request));
        $router->post('/professores', static fn (Request $request): Response => $controller()->criarProfessor($request));
        $router->get('/professores/{id:int}', static fn (Request $request, array $params): Response => $controller()->professor($request, (int) $params['id']));
        $router->put('/professores/{id:int}', static fn (Request $request, array $params): Response => $controller()->atualizarProfessor($request, (int) $params['id']));
        $router->delete('/professores/{id:int}', static fn (Request $request, array $params): Response => $controller()->excluirProfessor($request, (int) $params['id']));

        $router->get('/pessoas', static fn (Request $request): Response => $controller()->professores($request));
        $router->post('/pessoas', static fn (Request $request): Response => $controller()->criarProfessor($request));
        $router->get('/pessoas/{id:int}', static fn (Request $request, array $params): Response => $controller()->professor($request, (int) $params['id']));
        $router->put('/pessoas/{id:int}', static fn (Request $request, array $params): Response => $controller()->atualizarProfessor($request, (int) $params['id']));
        $router->delete('/pessoas/{id:int}', static fn (Request $request, array $params): Response => $controller()->excluirProfessor($request, (int) $params['id']));
    }
}
