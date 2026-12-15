<?php

declare(strict_types=1);

use App\Domain\Cpf;

/**
 * Cpf é objeto de valor: guarda dígitos e sabe se o número fecha.
 * Nenhum caso aqui toca banco, HTTP ou validação de formulário.
 */
function testeCpf(): int
{
    $casos = 0;

    $cpf = new Cpf('111.444.777-35');
    afirmarIgual('11144477735', $cpf->digitos(), 'guarda só dígitos, sem máscara');
    $casos++;
    afirmarIgual(true, $cpf->valido(), 'aceita CPF com verificadores corretos');
    $casos++;

    foreach (['11144477735', '52998224725', '12345678909'] as $valido) {
        afirmarIgual(true, (new Cpf($valido))->valido(), "aceita $valido");
        $casos++;
    }

    afirmarIgual(false, (new Cpf('11144477736'))->valido(), 'recusa verificador trocado');
    $casos++;
    afirmarIgual(false, (new Cpf('11111111111'))->valido(), 'recusa onze dígitos iguais');
    $casos++;
    afirmarIgual(false, (new Cpf('123'))->valido(), 'recusa número com menos de onze dígitos');
    $casos++;
    afirmarIgual(false, (new Cpf(''))->valido(), 'recusa vazio');
    $casos++;
    afirmarIgual(false, (new Cpf('abc'))->valido(), 'recusa letras');
    $casos++;
    afirmarIgual(
        '11144477735',
        (new Cpf(' 111.444.777-35 '))->digitos(),
        'ignora espaço e pontuação em volta',
    );
    $casos++;

    return $casos;
}
