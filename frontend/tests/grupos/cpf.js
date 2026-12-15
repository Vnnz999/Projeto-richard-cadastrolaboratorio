import { cpfValido, formatarCpf, somenteDigitos } from '../../public/js/cpf.js';
import { afirmarIgual } from '../assertivas.js';

/**
 * Cpf no navegador: máscara e dígito verificador.
 * A validação do cliente é conveniência; a fonte da verdade é a API.
 */
export function testeCpf() {
  let casos = 0;

  afirmarIgual('11144477735', somenteDigitos('111.444.777-35'), 'remove a máscara');
  casos += 1;
  afirmarIgual('', somenteDigitos(null), 'valor nulo vira string vazia');
  casos += 1;

  afirmarIgual('111.444.777-35', formatarCpf('11144477735'), 'formata os onze dígitos');
  casos += 1;
  afirmarIgual('111.4', formatarCpf('1114'), 'formata parcialmente enquanto digita');
  casos += 1;
  afirmarIgual('111.444.777-35', formatarCpf('111.444.777-3599'), 'descarta dígitos além do 11º');
  casos += 1;

  afirmarIgual(true, cpfValido('111.444.777-35'), 'aceita CPF com verificadores corretos');
  casos += 1;

  ['11144477735', '52998224725', '12345678909'].forEach((valido) => {
    afirmarIgual(true, cpfValido(valido), `aceita ${valido}`);
    casos += 1;
  });

  afirmarIgual(false, cpfValido('11144477736'), 'recusa verificador trocado');
  casos += 1;
  afirmarIgual(false, cpfValido('11111111111'), 'recusa onze dígitos iguais');
  casos += 1;
  afirmarIgual(false, cpfValido('123'), 'recusa número com menos de onze dígitos');
  casos += 1;
  afirmarIgual(false, cpfValido(''), 'recusa vazio');
  casos += 1;
  afirmarIgual(false, cpfValido('abc'), 'recusa letras');
  casos += 1;

  return casos;
}
