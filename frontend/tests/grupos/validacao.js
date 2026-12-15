import { validarPessoa } from '../../public/js/validador.js';
import { afirmarIgual } from '../assertivas.js';

function dadosValidos(troca = {}) {
  return {
    nome: 'Maria da Silva',
    cpf: '111.444.777-35',
    rg: 'MG-1234',
    nome_genitora: 'Ana Lima',
    ...troca,
  };
}

/**
 * Validação do formulário: mesmas regras e mesmas mensagens do backend.
 * Se as duas camadas divergirem, o usuário vê o erro só depois do POST.
 */
export function testeValidacao() {
  let casos = 0;

  afirmarIgual({}, validarPessoa(dadosValidos()), 'aceita os quatro campos válidos');
  casos += 1;
  afirmarIgual({}, validarPessoa(dadosValidos({
    nome: '  Maria   da   Silva  ',
    nome_genitora: ' Ana\tLima ',
  })), 'colapsa espaços repetidos nos nomes');
  casos += 1;

  const recusas = [
    ['nome vazio', { nome: '' }, 'nome', 'O nome é obrigatório.'],
    ['nome curto', { nome: 'Jo' }, 'nome', 'O nome deve ter no mínimo 3 caracteres.'],
    ['nome com número', { nome: 'Maria 2' }, 'nome', 'O nome contém caracteres inválidos.'],
    ['nome longo demais', { nome: 'a'.repeat(121) }, 'nome', 'O nome deve ter no máximo 120 caracteres.'],
    ['cpf vazio', { cpf: '' }, 'cpf', 'O CPF é obrigatório.'],
    ['cpf curto', { cpf: '123' }, 'cpf', 'O CPF deve conter 11 dígitos.'],
    ['cpf com verificador errado', { cpf: '111.444.777-36' }, 'cpf', 'O CPF informado é inválido.'],
    ['rg vazio', { rg: '' }, 'rg', 'O RG é obrigatório.'],
    ['rg curto', { rg: '123' }, 'rg', 'O RG deve ter entre 4 e 20 caracteres.'],
    ['rg com símbolo', { rg: 'MG@1234' }, 'rg', 'O RG contém caracteres inválidos.'],
    ['genitora vazia', { nome_genitora: '' }, 'nome_genitora', 'O nome da genitora é obrigatório.'],
    ['genitora curta', { nome_genitora: 'Al' }, 'nome_genitora', 'O nome da genitora deve ter no mínimo 3 caracteres.'],
  ];

  recusas.forEach(([descricao, troca, campo, mensagem]) => {
    afirmarIgual({ [campo]: mensagem }, validarPessoa(dadosValidos(troca)), `recusa ${descricao}`);
    casos += 1;
  });

  const tudoErrado = validarPessoa({ nome: '', cpf: '', rg: '', nome_genitora: '' });

  afirmarIgual(
    ['nome', 'cpf', 'rg', 'nome_genitora'],
    Object.keys(tudoErrado),
    'devolve um erro por campo, todos os quatro',
  );
  casos += 1;

  return casos;
}
