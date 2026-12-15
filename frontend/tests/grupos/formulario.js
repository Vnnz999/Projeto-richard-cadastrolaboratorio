import { aplicarMascaraDeCpf } from '../../public/js/ui/formulario.js';
import { afirmarIgual } from '../assertivas.js';

/** Entrada de texto falsa: só o que a máscara lê e escreve. */
function entrada(valor, cursor) {
  return {
    value: valor,
    selectionStart: cursor,
    selectionEnd: cursor,
    setSelectionRange(inicio, fim) {
      this.selectionStart = inicio;
      this.selectionEnd = fim;
    },
  };
}

/**
 * Máscara de CPF: o valor formata, e o cursor não pula para o fim.
 * Sem preservar o cursor, corrigir um dígito no meio do CPF é impossível.
 */
export function testeFormulario() {
  let casos = 0;

  const digitando = entrada('1114', 4);
  aplicarMascaraDeCpf(digitando);
  afirmarIgual('111.4', digitando.value, 'aplica a máscara enquanto digita');
  casos += 1;
  afirmarIgual(5, digitando.selectionStart, 'e deixa o cursor depois do dígito digitado');
  casos += 1;

  const noMeio = entrada('11144477735', 5);
  aplicarMascaraDeCpf(noMeio);
  afirmarIgual('111.444.777-35', noMeio.value, 'formata o CPF completo');
  casos += 1;
  afirmarIgual(6, noMeio.selectionStart, 'sem jogar o cursor para o fim ao editar no meio');
  casos += 1;

  const inserindo = entrada('111944477735', 4);
  aplicarMascaraDeCpf(inserindo);
  afirmarIgual('111.944.477-73', inserindo.value, 'descarta o 12º dígito em vez de crescer');
  casos += 1;
  afirmarIgual(5, inserindo.selectionStart, 'mantendo a posição relativa aos dígitos');
  casos += 1;

  const vazio = entrada('', 0);
  aplicarMascaraDeCpf(vazio);
  afirmarIgual('', vazio.value, 'campo vazio continua vazio');
  casos += 1;
  afirmarIgual(0, vazio.selectionStart, 'com o cursor no início');
  casos += 1;

  const estavel = entrada('111.444.777-35', 14);
  aplicarMascaraDeCpf(estavel);
  afirmarIgual(14, estavel.selectionStart, 'quando o valor já está formatado, o cursor não se mexe');
  casos += 1;

  return casos;
}
