import { cpfValido, somenteDigitos } from './cpf.js';

const NOME_MINIMO = 3;
const NOME_MAXIMO = 120;
const RG_MINIMO = 4;
const RG_MAXIMO = 20;
const PADRAO_NOME = /^[\p{L}][\p{L} '.-]*$/u;
const PADRAO_RG = /^[A-Za-z0-9./\- ]+$/;

function normalizar(valor) {
  return String(valor ?? '').trim().replace(/\s+/g, ' ');
}

function validarNome(valor, rotulo) {
  if (valor === '') {
    return `O ${rotulo} é obrigatório.`;
  }

  if (valor.length < NOME_MINIMO) {
    return `O ${rotulo} deve ter no mínimo ${NOME_MINIMO} caracteres.`;
  }

  if (valor.length > NOME_MAXIMO) {
    return `O ${rotulo} deve ter no máximo ${NOME_MAXIMO} caracteres.`;
  }

  if (!PADRAO_NOME.test(valor)) {
    return `O ${rotulo} contém caracteres inválidos.`;
  }

  return null;
}

function validarCpf(valor) {
  const digitos = somenteDigitos(valor);

  if (digitos === '') {
    return 'O CPF é obrigatório.';
  }

  if (digitos.length !== 11) {
    return 'O CPF deve conter 11 dígitos.';
  }

  if (!cpfValido(digitos)) {
    return 'O CPF informado é inválido.';
  }

  return null;
}

function validarRg(valor) {
  if (valor === '') {
    return 'O RG é obrigatório.';
  }

  if (valor.length < RG_MINIMO || valor.length > RG_MAXIMO) {
    return `O RG deve ter entre ${RG_MINIMO} e ${RG_MAXIMO} caracteres.`;
  }

  if (!PADRAO_RG.test(valor)) {
    return 'O RG contém caracteres inválidos.';
  }

  return null;
}

/**
 * Valida o formulário no navegador.
 * Devolve um objeto { campo: mensagem } — o mesmo formato usado pela API.
 */
export function validarPessoa(dados) {
  const erros = {};
  const validacoes = {
    nome: validarNome(normalizar(dados.nome), 'nome'),
    cpf: validarCpf(dados.cpf),
    rg: validarRg(String(dados.rg ?? '').trim()),
    nome_genitora: validarNome(normalizar(dados.nome_genitora), 'nome da genitora'),
  };

  Object.entries(validacoes).forEach(([campo, mensagem]) => {
    if (mensagem !== null) {
      erros[campo] = mensagem;
    }
  });

  return erros;
}
