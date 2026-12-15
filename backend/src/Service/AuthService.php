<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\Cpf;
use App\Exception\HttpException;
use App\Exception\ValidationException;
use PDO;

final class AuthService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array<string, mixed> $dados
     * @return array{token: string, usuario: array<string, mixed>}
     */
    public function registrar(array $dados): array
    {
        $nome = trim((string) ($dados['nome'] ?? ''));
        $cpf = (new Cpf((string) ($dados['cpf'] ?? '')))->digitos();
        $email = strtolower(trim((string) ($dados['email'] ?? '')));
        $senha = (string) ($dados['senha'] ?? '');
        $rg = trim((string) ($dados['rg'] ?? ''));
        $genitora = trim((string) ($dados['nome_genitora'] ?? ''));
        $erros = [];

        if ($this->comprimento($nome) < 3 || $this->comprimento($nome) > 120) {
            $erros['nome'] = 'Informe um nome com até 120 caracteres.';
        }
        if (!(new Cpf($cpf))->valido()) {
            $erros['cpf'] = 'Informe um CPF válido.';
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 254) {
            $erros['email'] = 'Informe um e-mail válido.';
        }
        if (strlen($senha) < 10) {
            $erros['senha'] = 'A senha deve ter pelo menos 10 caracteres.';
        }
        if ($this->comprimento($rg) < 4 || $this->comprimento($rg) > 20) {
            $erros['rg'] = 'Informe um RG válido.';
        }
        if ($this->comprimento($genitora) < 3 || $this->comprimento($genitora) > 120) {
            $erros['nome_genitora'] = 'Informe o nome da genitora.';
        }
        if ($erros !== []) {
            throw new ValidationException($erros);
        }

        $conflito = $this->pdo->prepare('SELECT cpf, email FROM pessoas WHERE cpf = :cpf OR email = :email');
        $conflito->execute(['cpf' => $cpf, 'email' => $email]);
        foreach ($conflito->fetchAll() as $pessoa) {
            if ($pessoa['cpf'] === $cpf) {
                $erros['cpf'] = 'Já existe uma pessoa cadastrada com este CPF.';
            }
            if ($pessoa['email'] === $email) {
                $erros['email'] = 'Este e-mail já está cadastrado.';
            }
        }
        if ($erros !== []) {
            throw new ValidationException($erros);
        }

        $token = bin2hex(random_bytes(32));
        $this->pdo->exec('BEGIN IMMEDIATE');

        try {
            $configurarAdmin = $this->pdo->prepare(
                'UPDATE configuracao_inicial SET administrador_cadastrado = 1
                 WHERE id = 1 AND administrador_cadastrado = 0',
            );
            $configurarAdmin->execute();
            $perfil = $configurarAdmin->rowCount() === 1 ? 'administrador' : 'professor';
            $inserir = $this->pdo->prepare(
                'INSERT INTO pessoas (nome, cpf, rg, nome_genitora, email, senha_hash, perfil)
                 VALUES (:nome, :cpf, :rg, :genitora, :email, :senha_hash, :perfil)',
            );
            $inserir->execute([
                'nome' => $nome,
                'cpf' => $cpf,
                'rg' => $rg,
                'genitora' => $genitora,
                'email' => $email,
                'senha_hash' => password_hash($senha, PASSWORD_DEFAULT),
                'perfil' => $perfil,
            ]);
            $pessoaId = (int) $this->pdo->lastInsertId();
            $this->criarSessao($token, $pessoaId);
            $this->pdo->exec('COMMIT');
        } catch (\Throwable $erro) {
            $this->pdo->exec('ROLLBACK');
            throw $erro;
        }

        return ['token' => $token, 'usuario' => $this->usuario($pessoaId)];
    }

    /**
     * @param array<string, mixed> $dados
     * @return array{token: string, usuario: array<string, mixed>}
     */
    public function entrar(array $dados): array
    {
        $email = strtolower(trim((string) ($dados['email'] ?? '')));
        $senha = (string) ($dados['senha'] ?? '');
        $consulta = $this->pdo->prepare(
            'SELECT id, senha_hash, ativo FROM pessoas WHERE email = :email',
        );
        $consulta->execute(['email' => $email]);
        $pessoa = $consulta->fetch();

        if (!is_array($pessoa) || (int) $pessoa['ativo'] !== 1 || !is_string($pessoa['senha_hash'])
            || !password_verify($senha, $pessoa['senha_hash'])) {
            throw new HttpException(401, 'invalid_credentials', 'E-mail ou senha inválidos.');
        }

        $token = bin2hex(random_bytes(32));
        $this->criarSessao($token, (int) $pessoa['id']);

        return ['token' => $token, 'usuario' => $this->usuario((int) $pessoa['id'])];
    }

    /**
     * @return array{id: int, nome: string, email: string, perfil: string}
     */
    public function exigirUsuario(?string $autorizacao): array
    {
        if ($autorizacao === null || preg_match('/^Bearer ([a-f0-9]{64})$/i', $autorizacao, $match) !== 1) {
            throw new HttpException(401, 'authentication_required', 'Faça login para continuar.');
        }

        $consulta = $this->pdo->prepare(
            "SELECT p.id, p.nome, p.email, p.perfil
             FROM sessoes s JOIN pessoas p ON p.id = s.pessoa_id
             WHERE s.token_hash = :token_hash AND s.expira_em > strftime('%Y-%m-%dT%H:%M:%SZ', 'now')
               AND p.ativo = 1",
        );
        $consulta->execute(['token_hash' => hash('sha256', $match[1])]);
        $usuario = $consulta->fetch();
        if (!is_array($usuario)) {
            throw new HttpException(401, 'session_expired', 'Sua sessão expirou. Entre novamente.');
        }
        $usuario['id'] = (int) $usuario['id'];

        return $usuario;
    }

    public function sair(?string $autorizacao): void
    {
        if ($autorizacao === null || preg_match('/^Bearer ([a-f0-9]{64})$/i', $autorizacao, $match) !== 1) {
            return;
        }
        $consulta = $this->pdo->prepare('DELETE FROM sessoes WHERE token_hash = :token_hash');
        $consulta->execute(['token_hash' => hash('sha256', $match[1])]);
    }

    /**
     * @return array{id: int, nome: string, email: string, perfil: string}
     */
    private function usuario(int $id): array
    {
        $consulta = $this->pdo->prepare('SELECT id, nome, email, perfil FROM pessoas WHERE id = :id');
        $consulta->execute(['id' => $id]);

        return $consulta->fetch();
    }

    private function criarSessao(string $token, int $pessoaId): void
    {
        $consulta = $this->pdo->prepare(
            "INSERT INTO sessoes (token_hash, pessoa_id, expira_em)
             VALUES (:token_hash, :pessoa_id, strftime('%Y-%m-%dT%H:%M:%SZ', 'now', '+12 hours'))",
        );
        $consulta->execute([
            'token_hash' => hash('sha256', $token),
            'pessoa_id' => $pessoaId,
        ]);
    }

    private function comprimento(string $valor): int
    {
        $resultado = preg_match_all('/./us', $valor);

        return $resultado === false ? 0 : $resultado;
    }
}
