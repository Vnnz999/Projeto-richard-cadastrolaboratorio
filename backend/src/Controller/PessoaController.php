<?php

declare(strict_types=1);

namespace App\Controller;

use App\Domain\Pessoa;
use App\Http\PessoaPresenter;
use App\Http\Request;
use App\Http\Response;
use App\Service\PessoaService;

/**
 * Camada HTTP: traduz requisição em chamadas de serviço
 * e serviço em resposta JSON.
 */
final class PessoaController
{
    public function __construct(private readonly PessoaService $service)
    {
    }

    public function index(): Response
    {
        $pessoas = array_map(
            static fn (Pessoa $pessoa): array => PessoaPresenter::toArray($pessoa),
            $this->service->listar(),
        );

        return Response::json([
            'data' => $pessoas,
            'meta' => ['total' => count($pessoas)],
        ]);
    }

    public function show(int $id): Response
    {
        return Response::json(['data' => PessoaPresenter::toArray($this->service->buscar($id))]);
    }

    public function store(Request $request): Response
    {
        $pessoa = $this->service->criar($request->json());

        return Response::json(
            ['data' => PessoaPresenter::toArray($pessoa)],
            201,
            ['Location' => '/pessoas/' . $pessoa->id()],
        );
    }

    public function update(Request $request, int $id): Response
    {
        return Response::json(['data' => PessoaPresenter::toArray($this->service->atualizar($id, $request->json()))]);
    }

    public function destroy(int $id): Response
    {
        $this->service->remover($id);

        return Response::noContent();
    }
}
