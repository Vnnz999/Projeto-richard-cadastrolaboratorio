/**
 * Feedback ao usuário (mensagens e estado de carregamento dos campos).
 * Consulta o DOM sob demanda: importar este módulo não acessa a página.
 */

let temporizadorMensagem = null;

function areaMensagem() {
  return document.querySelector('#mensagem');
}

export function exibirMensagem(texto, tipo = 'info') {
  const area = areaMensagem();

  window.clearTimeout(temporizadorMensagem);
  area.textContent = texto;
  area.className = `mensagem mensagem--${tipo}`;
  area.hidden = false;

  if (tipo === 'sucesso') {
    temporizadorMensagem = window.setTimeout(() => {
      area.hidden = true;
    }, 5000);
  }
}
