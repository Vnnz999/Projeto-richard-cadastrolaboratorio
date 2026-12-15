import { API_BASE_URL } from './config.js';

export class ApiError extends Error {
  constructor(message, status, fields = {}) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.fields = fields;
  }
}

async function lerJson(response) {
  try {
    return await response.json();
  } catch {
    return null;
  }
}

export function criarPessoasApi({
  baseUrl = API_BASE_URL,
  fetchImpl = (entrada, opcoes) => globalThis.fetch(entrada, opcoes),
} = {}) {
  async function request(path, { method = 'GET', body } = {}) {
    const options = { method, headers: { Accept: 'application/json' } };
    if (body !== undefined) {
      options.headers['Content-Type'] = 'application/json';
      options.body = JSON.stringify(body);
    }

    let response;
    try {
      response = await fetchImpl(`${baseUrl}${path}`, options);
    } catch {
      throw new ApiError('Não foi possível conectar ao servidor. Verifique se o backend está em execução.', 0);
    }

    if (response.status === 204) return null;
    const payload = await lerJson(response);
    if (!response.ok) {
      const erro = payload?.error;
      throw new ApiError(erro?.message ?? `Erro inesperado (HTTP ${response.status}).`, response.status, erro?.fields ?? {});
    }
    if (payload === null) {
      throw new ApiError(`Resposta inesperada do servidor (HTTP ${response.status}): o corpo não é JSON.`, response.status);
    }
    return payload;
  }

  const data = async (path, options) => (await request(path, options)).data;
  const resource = (path) => ({
    listar: async () => data(path),
    buscar: async (id) => data(`${path}/${id}`),
    criar: async (dados) => data(path, { method: 'POST', body: dados }),
    atualizar: async (id, dados) => data(`${path}/${id}`, { method: 'PUT', body: dados }),
    remover: async (id) => request(`${path}/${id}`, { method: 'DELETE' }),
  });

  const laboratorios = resource('/laboratorios');
  laboratorios.computadores = (laboratorioId) => ({
    listar: async () => data(`/laboratorios/${laboratorioId}/computadores`),
    criar: async (dados) => data(`/laboratorios/${laboratorioId}/computadores`, { method: 'POST', body: dados }),
    atualizar: async (id, dados) => data(`/laboratorios/${laboratorioId}/computadores/${id}`, { method: 'PUT', body: dados }),
    remover: async (id) => request(`/laboratorios/${laboratorioId}/computadores/${id}`, { method: 'DELETE' }),
  });

  const professores = resource('/professores');
  const api = {
    dashboard: async () => data('/dashboard'),
    laboratorios,
    softwares: resource('/softwares'),
    horarios: resource('/horarios'),
    professores,
    reservas: {
      listar: async () => data('/reservas'),
      criar: async (dados) => data('/reservas', { method: 'POST', body: dados }),
      atualizar: async (id, dados) => data(`/reservas/${id}`, { method: 'PUT', body: dados }),
      cancelar: async (id) => request(`/reservas/${id}`, { method: 'DELETE' }),
    },
    disponibilidade: async (dados) => data('/disponibilidade', { method: 'POST', body: dados }),
    request,
  };

  // Mantém as funções legadas disponíveis para consumidores existentes; a interface
  // principal usa apenas os recursos acadêmicos acima.
  api.pessoas = resource('/pessoas');
  Object.assign(api, api.pessoas);
  api.produtos = resource('/produtos');
  api.pedidos = {
    listar: async () => data('/pedidos'),
    criar: async (dados) => data('/pedidos', { method: 'POST', body: dados }),
    criarLote: async (dados) => data('/pedidos/lote', { method: 'POST', body: dados }),
    atualizarStatus: async (id, status) => data(`/pedidos/${id}`, { method: 'PUT', body: { status } }),
    remover: async (id) => request(`/pedidos/${id}`, { method: 'DELETE' }),
  };

  return api;
}

export const api = criarPessoasApi();
export const pessoasApi = api;
