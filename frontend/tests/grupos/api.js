import { ApiError, criarPessoasApi } from '../../public/js/api.js';
import { afirmar, afirmarContem, afirmarIgual, capturar } from '../assertivas.js';

const BASE = 'http://api.teste';

/** Resposta mínima no formato do fetch; `json` ausente simula corpo não-JSON. */
function resposta(payload, status = 200) {
  return {
    ok: status >= 200 && status < 300,
    status,
    json: async () => {
      if (payload === undefined) {
        throw new SyntaxError('Unexpected token < in JSON at position 0');
      }

      return payload;
    },
  };
}

function apiCom(fetchImpl) {
  return criarPessoasApi({ baseUrl: BASE, fetchImpl });
}

/**
 * O cliente HTTP: contrato de sucesso, de erro da API e de resposta quebrada.
 * fetch entra por parâmetro, então nada aqui abre socket.
 */
export async function testeApi() {
  let casos = 0;

  const lista = apiCom(async () => resposta({ data: [{ id: 1, nome: 'Maria' }] }));
  afirmarIgual([{ id: 1, nome: 'Maria' }], await lista.listar(), 'listar devolve o array de data');
  casos += 1;

  let pedido;
  const acessoPublico = apiCom(async (url, opcoes) => {
    pedido = { url, opcoes };

    return resposta({ data: {} });
  });
  await acessoPublico.dashboard();
  afirmar('chamadas da aplicação não exigem cabeçalho de autenticação', !('Authorization' in pedido.opcoes.headers));
  casos += 1;

  const detalhe = apiCom(async () => resposta({ data: { id: 7, nome: 'Ana' } }));
  afirmarIgual({ id: 7, nome: 'Ana' }, await detalhe.buscar(7), 'buscar devolve o objeto de data');
  casos += 1;

  const criacao = apiCom(async (url, opcoes) => {
    pedido = { url, opcoes };

    return resposta({ data: { id: 7 } }, 201);
  });

  afirmarIgual({ id: 7 }, await criacao.criar({ nome: 'Maria' }), 'criar devolve a pessoa gravada');
  casos += 1;
  afirmarIgual(`${BASE}/pessoas`, pedido.url, 'criar chama POST /pessoas');
  casos += 1;
  afirmarIgual('POST', pedido.opcoes.method, 'com o verbo POST');
  casos += 1;
  afirmarIgual('application/json', pedido.opcoes.headers['Content-Type'], 'e Content-Type JSON');
  casos += 1;
  afirmarIgual({ nome: 'Maria' }, JSON.parse(pedido.opcoes.body), 'enviando os dados serializados');
  casos += 1;

  const criacaoLote = apiCom(async (url, opcoes) => {
    pedido = { url, opcoes };

    return resposta({ data: [{ id: 8 }, { id: 9 }] }, 201);
  });
  const itensCriados = await criacaoLote.pedidos.criarLote({
    pessoa_id: 3,
    itens: [
      { produto_id: 4, quantidade: 2 },
      { produto_id: 5, quantidade: 2 },
    ],
  });
  afirmarIgual([{ id: 8 }, { id: 9 }], itensCriados, 'criarLote devolve os pedidos criados');
  casos += 1;
  afirmarIgual(`${BASE}/pedidos/lote`, pedido.url, 'criarLote chama POST /pedidos/lote');
  casos += 1;
  afirmarIgual(
    { pessoa_id: 3, itens: [{ produto_id: 4, quantidade: 2 }, { produto_id: 5, quantidade: 2 }] },
    JSON.parse(pedido.opcoes.body),
    'enviando usuário e produtos do carrinho juntos',
  );
  casos += 1;

  const remocao = apiCom(async () => resposta(undefined, 204));
  afirmarIgual(null, await remocao.remover(7), '204 devolve null em vez de tentar ler JSON');
  casos += 1;

  const validacao = apiCom(async () => resposta({
    error: {
      code: 'validation_error',
      message: 'Existem campos inválidos na requisição.',
      fields: { cpf: 'Já existe uma pessoa cadastrada com este CPF.' },
    },
  }, 422));

  const invalido = await capturar(() => validacao.criar({}));

  afirmar('erro da API vira ApiError', invalido instanceof ApiError, `recebi ${invalido?.constructor?.name}`);
  casos += 1;
  afirmarIgual(422, invalido.status, 'com o status HTTP');
  casos += 1;
  afirmarIgual(
    { cpf: 'Já existe uma pessoa cadastrada com este CPF.' },
    invalido.fields,
    'e os erros por campo, prontos para o formulário',
  );
  casos += 1;

  const html = apiCom(async () => resposta(undefined, 200));
  const quebrada = await capturar(() => html.listar());

  afirmar('2xx sem JSON vira ApiError', quebrada instanceof ApiError, `recebi ${quebrada?.constructor?.name}`);
  casos += 1;
  afirmarIgual(200, quebrada.status, 'com o status recebido');
  casos += 1;
  afirmarContem('não é JSON', quebrada.message, 'e uma mensagem que explica o problema');
  casos += 1;

  const semCorpo = apiCom(async () => resposta(undefined, 500));
  const generico = await capturar(() => semCorpo.listar());

  afirmarIgual(500, generico.status, 'erro sem corpo JSON preserva o status');
  casos += 1;
  afirmarIgual('Erro inesperado (HTTP 500).', generico.message, 'e usa a mensagem genérica');
  casos += 1;

  const semRede = apiCom(async () => {
    throw new TypeError('fetch failed');
  });
  const offline = await capturar(() => semRede.listar());

  afirmarIgual(0, offline.status, 'falha de rede vira ApiError com status 0');
  casos += 1;
  afirmarContem('Não foi possível conectar', offline.message, 'com uma mensagem acionável');
  casos += 1;

  return casos;
}
