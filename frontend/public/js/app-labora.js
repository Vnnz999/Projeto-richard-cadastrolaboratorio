import { api, ApiError } from './api.js?v=4';

const $ = (selector, root = document) => root.querySelector(selector);
const state = {
  laboratorios: [],
  softwares: [],
  horarios: [],
  reservas: [],
  professores: [],
  mesCalendario: new Date(new Date().getFullYear(), new Date().getMonth(), 1),
  dataSelecionada: new Date().toLocaleDateString('sv-SE'),
};
const PERFIS_COMPUTADOR = {
  basico: {
    processador: 'Intel Core i3 10ª geração',
    memoria_ram: '8 GB',
    armazenamento: 'SSD 256 GB',
    placa_video: 'Intel UHD Graphics',
    sistema_operacional: 'Windows 11',
  },
  padrao: {
    processador: 'Intel Core i5 12ª geração',
    memoria_ram: '16 GB',
    armazenamento: 'SSD 512 GB',
    placa_video: 'Intel Iris Xe Graphics',
    sistema_operacional: 'Windows 11 Pro',
  },
  avancado: {
    processador: 'Intel Core i7 13ª geração',
    memoria_ram: '32 GB',
    armazenamento: 'SSD 1 TB',
    placa_video: 'NVIDIA GeForce RTX 4060',
    sistema_operacional: 'Windows 11 Pro',
  },
};
let timerMensagem;

function mostrarMensagem(texto, tipo = '') {
  const elemento = $('#mensagem');
  elemento.textContent = texto;
  elemento.className = `mensagem ${tipo}`.trim();
  elemento.hidden = false;
  clearTimeout(timerMensagem);
  timerMensagem = setTimeout(() => { elemento.hidden = true; }, 5000);
}

function tratarErro(erro, padrao) {
  console.error(erro);
  if (erro instanceof ApiError) {
    const campos = Object.values(erro.fields ?? {}).filter(Boolean);
    mostrarMensagem(campos.length ? `${erro.message} ${campos.join(' ')}` : erro.message, 'erro');
    return;
  }
  mostrarMensagem(padrao, 'erro');
}

function dadosFormulario(form) {
  return Object.fromEntries(new FormData(form).entries());
}

function botao(texto, acao, classe = 'botao-texto') {
  const elemento = document.createElement('button');
  elemento.type = 'button';
  elemento.className = classe;
  elemento.textContent = texto;
  elemento.addEventListener('click', acao);
  return elemento;
}

function adicionarCelula(linha, valor, destaque = false) {
  const celula = document.createElement('td');
  if (destaque) {
    const texto = document.createElement('strong');
    texto.textContent = valor ?? '';
    celula.append(texto);
  } else {
    celula.textContent = valor ?? '';
  }
  linha.append(celula);
  return celula;
}

function formatarData(valor) {
  if (!valor) return '—';
  const [ano, mes, dia] = valor.slice(0, 10).split('-');
  return `${dia}/${mes}/${ano}`;
}

function statusLaboratorio(situacao) {
  return ({ disponivel: 'Disponível', indisponivel: 'Indisponível', manutencao: 'Em manutenção' })[situacao] ?? situacao;
}

function statusReserva(status) {
  return ({ pendente: 'Pendente', aprovada: 'Aprovada', cancelada: 'Cancelada' })[status] ?? status;
}

function criarSelo(texto, classe = '') {
  const selo = document.createElement('span');
  selo.className = `${classe} ${texto.toLowerCase().replaceAll(' ', '-')}`.trim();
  selo.textContent = texto;
  return selo;
}

function softwaresSelecionados(container) {
  return [...container.querySelectorAll('input:checked')].map((input) => Number(input.value));
}

function desenharOpcoesSoftware(container, name, selecionados = []) {
  container.replaceChildren();
  if (!state.softwares.length) {
    const vazio = document.createElement('span');
    vazio.className = 'vazio';
    vazio.textContent = 'Nenhum software cadastrado.';
    container.append(vazio);
    return;
  }
  state.softwares.forEach((software) => {
    const label = document.createElement('label');
    label.className = 'opcao';
    const input = document.createElement('input');
    input.type = 'checkbox';
    input.name = name;
    input.value = software.id;
    input.checked = selecionados.map(Number).includes(Number(software.id));
    const texto = document.createElement('span');
    texto.textContent = software.nome;
    label.append(input, texto);
    container.append(label);
  });
}

function atualizarOpcoesSoftware() {
  desenharOpcoesSoftware($('#softwares-laboratorio'), 'software_ids');
  desenharOpcoesSoftware($('#softwares-reserva'), 'software_ids');
  desenharOpcoesSoftware($('#softwares-computador'), 'software_ids');
}

function aplicarPerfilComputador(perfil) {
  const form = $('#form-computador');
  const personalizado = perfil === 'personalizado';
  $('#configuracao-personalizada').open = personalizado;
  if (personalizado) return;
  Object.entries(PERFIS_COMPUTADOR[perfil] ?? PERFIS_COMPUTADOR.padrao)
    .forEach(([campo, valor]) => { form.elements[campo].value = valor; });
}

function perfilDoComputador(computador) {
  for (const [perfil, configuracao] of Object.entries(PERFIS_COMPUTADOR)) {
    if (Object.entries(configuracao).every(([campo, valor]) => computador[campo] === valor)) return perfil;
  }
  return 'personalizado';
}

async function carregarTudo() {
  try {
    const [laboratorios, softwares, horarios, reservas, professores] = await Promise.all([
      api.laboratorios.listar(),
      api.softwares.listar(),
      api.horarios.listar(),
      api.reservas.listar(),
      api.professores.listar(),
    ]);
    state.laboratorios = laboratorios;
    state.softwares = softwares;
    state.horarios = horarios;
    state.reservas = reservas;
    state.professores = professores;
    atualizarOpcoesSoftware();
    atualizarSelectsProfessor();
    desenharLaboratorios();
    desenharSoftwares();
    desenharProfessores();
    desenharHorarios();
    desenharReservas();
    desenharCalendario();
  } catch (erro) {
    tratarErro(erro, 'Não foi possível carregar os dados. Confira se a API está em execução.');
  }
}

function atualizarSelectsProfessor() {
  const ativos = state.professores.filter((professor) => Number(professor.ativo) === 1);
  const reserva = $('#professor-reserva');
  const selecionado = reserva.value;
  reserva.replaceChildren(new Option('Selecione o professor', ''));
  ativos.forEach((professor) => reserva.add(new Option(professor.nome, professor.id)));
  if (ativos.some((professor) => String(professor.id) === selecionado)) reserva.value = selecionado;

  const edicao = $('#form-editar-reserva').elements.professor_id;
  edicao.replaceChildren();
  ativos.forEach((professor) => edicao.add(new Option(professor.nome, professor.id)));
}

function desenharLaboratorios() {
  const corpo = $('#lista-laboratorios');
  corpo.replaceChildren();
  const termo = $('#buscar-laboratorio').value.trim().toLocaleLowerCase('pt-BR');
  const lista = state.laboratorios.filter((laboratorio) =>
    `${laboratorio.nome} ${laboratorio.bloco}`.toLocaleLowerCase('pt-BR').includes(termo));
  lista.forEach((laboratorio) => {
    const linha = document.createElement('tr');
    adicionarCelula(linha, laboratorio.nome, true);
    adicionarCelula(linha, laboratorio.bloco);
    adicionarCelula(linha, `${laboratorio.capacidade} alunos`);
    adicionarCelula(linha, laboratorio.quantidade_computadores ?? 0);
    const situacao = document.createElement('td');
    situacao.append(criarSelo(statusLaboratorio(laboratorio.situacao), 'situacao'));
    linha.append(situacao);
    adicionarCelula(linha, (laboratorio.softwares ?? []).map((software) => software.nome).join(', ') || '—');
    const acoes = document.createElement('td');
    const grupo = document.createElement('div');
    grupo.className = 'acoes-inline';
    grupo.append(
      botao('Editar', () => editarLaboratorio(laboratorio)),
      botao('Computadores', () => abrirComputadores(laboratorio)),
      botao('Excluir', () => excluirLaboratorio(laboratorio), 'botao-texto perigo'),
    );
    acoes.append(grupo);
    linha.append(acoes);
    corpo.append(linha);
  });
  $('#vazio-laboratorios').hidden = lista.length > 0;
  atualizarSelectLaboratorios();
}

function atualizarSelectLaboratorios() {
  const seletor = $('#form-editar-reserva').elements.laboratorio_id;
  const valorAnterior = seletor.value;
  seletor.replaceChildren();
  state.laboratorios.forEach((laboratorio) => seletor.add(new Option(laboratorio.nome, laboratorio.id)));
  if (state.laboratorios.some((laboratorio) => String(laboratorio.id) === valorAnterior)) seletor.value = valorAnterior;
}

function editarLaboratorio(laboratorio) {
  const form = $('#form-laboratorio');
  form.reset();
  for (const [chave, valor] of Object.entries(laboratorio)) {
    if (form.elements[chave]) form.elements[chave].value = valor ?? '';
  }
  form.elements.id.value = laboratorio.id;
  desenharOpcoesSoftware($('#softwares-laboratorio'), 'software_ids', (laboratorio.softwares ?? []).map((item) => item.id));
  $('#titulo-form-laboratorio').textContent = 'Editar laboratório';
  form.querySelector('[type="submit"]').textContent = 'Salvar alterações';
  $('#cancelar-laboratorio').hidden = false;
  form.scrollIntoView({ behavior: 'smooth', block: 'center' });
}

async function excluirLaboratorio(laboratorio) {
  if (!confirm(`Excluir o laboratório ${laboratorio.nome}?`)) return;
  try {
    await api.laboratorios.remover(laboratorio.id);
    mostrarMensagem('Laboratório excluído.', 'sucesso');
    await carregarTudo();
  } catch (erro) {
    tratarErro(erro, 'Não foi possível excluir o laboratório. Verifique se há reservas associadas.');
  }
}

function limparFormularioLaboratorio() {
  const form = $('#form-laboratorio');
  form.reset();
  form.elements.id.value = '';
  $('#titulo-form-laboratorio').textContent = 'Novo laboratório';
  form.querySelector('[type="submit"]').textContent = 'Cadastrar laboratório';
  $('#cancelar-laboratorio').hidden = true;
  desenharOpcoesSoftware($('#softwares-laboratorio'), 'software_ids');
}

$('#form-laboratorio').addEventListener('submit', async (evento) => {
  evento.preventDefault();
  const form = evento.currentTarget;
  const dados = dadosFormulario(form);
  const id = dados.id;
  dados.capacidade = Number(dados.capacidade);
  dados.software_ids = softwaresSelecionados($('#softwares-laboratorio'));
  delete dados.id;
  try {
    if (id) await api.laboratorios.atualizar(id, dados);
    else await api.laboratorios.criar(dados);
    limparFormularioLaboratorio();
    mostrarMensagem(id ? 'Laboratório atualizado.' : 'Laboratório cadastrado.', 'sucesso');
    await carregarTudo();
  } catch (erro) {
    tratarErro(erro, 'Não foi possível salvar o laboratório.');
  }
});

$('#cancelar-laboratorio').addEventListener('click', limparFormularioLaboratorio);
$('#buscar-laboratorio').addEventListener('input', desenharLaboratorios);

function desenharSoftwares() {
  const lista = $('#lista-softwares');
  lista.replaceChildren();
  state.softwares.forEach((software) => {
    const item = document.createElement('div');
    item.className = 'item-software';
    const nome = document.createElement('strong');
    nome.textContent = software.nome;
    item.append(nome);
    if (software.descricao) {
      const descricao = document.createElement('small');
      descricao.textContent = software.descricao;
      item.append(descricao);
    }
    item.append(
      botao('Editar', () => editarSoftware(software)),
      botao('Excluir', () => excluirSoftware(software), 'botao-texto perigo'),
    );
    lista.append(item);
  });
}

function editarSoftware(software) {
  const form = $('#form-software');
  form.elements.id.value = software.id;
  form.elements.nome.value = software.nome;
  form.elements.descricao.value = software.descricao ?? '';
  form.querySelector('[type="submit"]').textContent = 'Salvar alterações';
  $('#cancelar-software').hidden = false;
  form.scrollIntoView({ behavior: 'smooth', block: 'center' });
}

function limparFormularioSoftware() {
  const form = $('#form-software');
  form.reset();
  form.elements.id.value = '';
  form.querySelector('[type="submit"]').textContent = 'Adicionar software';
  $('#cancelar-software').hidden = true;
}

$('#form-software').addEventListener('submit', async (evento) => {
  evento.preventDefault();
  const form = evento.currentTarget;
  const dados = dadosFormulario(form);
  const id = dados.id;
  delete dados.id;
  try {
    if (id) await api.softwares.atualizar(id, dados);
    else await api.softwares.criar(dados);
    limparFormularioSoftware();
    mostrarMensagem(id ? 'Software atualizado.' : 'Software cadastrado.', 'sucesso');
    await carregarTudo();
  } catch (erro) {
    tratarErro(erro, 'Não foi possível salvar o software.');
  }
});

$('#cancelar-software').addEventListener('click', limparFormularioSoftware);

async function abrirComputadores(laboratorio) {
  $('#titulo-computadores').textContent = `Computadores · ${laboratorio.nome}`;
  $('#form-computador').elements.laboratorio_id.value = laboratorio.id;
  limparFormularioComputador();
  $('#dialog-computadores').showModal();
  await carregarComputadores(laboratorio.id);
}

async function carregarComputadores(laboratorioId) {
  try {
    const computadores = await api.laboratorios.computadores(laboratorioId).listar();
    desenharComputadores(computadores);
  } catch (erro) {
    tratarErro(erro, 'Não foi possível carregar os computadores.');
  }
}

function desenharComputadores(computadores) {
  const corpo = $('#lista-computadores');
  corpo.replaceChildren();
  computadores.forEach((computador) => {
    const linha = document.createElement('tr');
    adicionarCelula(linha, computador.identificacao, true);
    adicionarCelula(linha, `${computador.processador} · ${computador.memoria_ram} RAM · ${computador.armazenamento} · ${computador.sistema_operacional}`);
    adicionarCelula(linha, ({ funcionando: 'Funcionando', problema: 'Com problema', manutencao: 'Em manutenção' })[computador.estado] ?? computador.estado);
    adicionarCelula(linha, (computador.softwares ?? []).map((software) => software.nome).join(', ') || '—');
    const acoes = document.createElement('td');
    const grupo = document.createElement('div');
    grupo.className = 'acoes-inline';
    grupo.append(
      botao('Editar', () => editarComputador(computador)),
      botao('Excluir', () => excluirComputador(computador), 'botao-texto perigo'),
    );
    acoes.append(grupo);
    linha.append(acoes);
    corpo.append(linha);
  });
  $('#vazio-computadores').hidden = computadores.length > 0;
}

function limparFormularioComputador() {
  const form = $('#form-computador');
  const laboratorioId = form.elements.laboratorio_id.value;
  form.reset();
  form.elements.laboratorio_id.value = laboratorioId;
  form.elements.id.value = '';
  form.querySelector('[type="submit"]').textContent = 'Salvar computador';
  $('#cancelar-computador').hidden = true;
  $('#perfil-configuracao').value = 'padrao';
  aplicarPerfilComputador('padrao');
  desenharOpcoesSoftware($('#softwares-computador'), 'software_ids');
}

function editarComputador(computador) {
  const form = $('#form-computador');
  for (const [chave, valor] of Object.entries(computador)) {
    if (form.elements[chave]) form.elements[chave].value = valor ?? '';
  }
  form.elements.id.value = computador.id;
  const perfil = perfilDoComputador(computador);
  $('#perfil-configuracao').value = perfil;
  aplicarPerfilComputador(perfil);
  desenharOpcoesSoftware($('#softwares-computador'), 'software_ids', (computador.softwares ?? []).map((item) => item.id));
  form.querySelector('[type="submit"]').textContent = 'Salvar alterações';
  $('#cancelar-computador').hidden = false;
}

$('#perfil-configuracao').addEventListener('change', (evento) => {
  aplicarPerfilComputador(evento.currentTarget.value);
});

$('#form-computador').addEventListener('submit', async (evento) => {
  evento.preventDefault();
  const form = evento.currentTarget;
  const dados = dadosFormulario(form);
  const laboratorioId = Number(dados.laboratorio_id);
  const id = dados.id;
  delete dados.perfil_configuracao;
  dados.software_ids = softwaresSelecionados($('#softwares-computador'));
  delete dados.id;
  delete dados.laboratorio_id;
  try {
    const recurso = api.laboratorios.computadores(laboratorioId);
    if (id) await recurso.atualizar(id, dados);
    else await recurso.criar(dados);
    limparFormularioComputador();
    mostrarMensagem(id ? 'Computador atualizado.' : 'Computador cadastrado.', 'sucesso');
    await Promise.all([carregarComputadores(laboratorioId), carregarTudo()]);
  } catch (erro) {
    tratarErro(erro, 'Não foi possível salvar o computador.');
  }
});

async function excluirComputador(computador) {
  if (!confirm(`Excluir o computador ${computador.identificacao}?`)) return;
  const laboratorioId = Number($('#form-computador').elements.laboratorio_id.value);
  try {
    await api.laboratorios.computadores(laboratorioId).remover(computador.id);
    mostrarMensagem('Computador excluído.', 'sucesso');
    await Promise.all([carregarComputadores(laboratorioId), carregarTudo()]);
  } catch (erro) {
    tratarErro(erro, 'Não foi possível excluir o computador.');
  }
}

$('#cancelar-computador').addEventListener('click', limparFormularioComputador);
$('#fechar-computadores').addEventListener('click', () => $('#dialog-computadores').close());

function desenharProfessores() {
  const corpo = $('#lista-professores');
  corpo.replaceChildren();
  state.professores.forEach((professor) => {
    const linha = document.createElement('tr');
    adicionarCelula(linha, professor.nome, true);
    adicionarCelula(linha, professor.cpf);
    adicionarCelula(linha, professor.rg || '—');
    adicionarCelula(linha, professor.email || '—');
    const situacao = document.createElement('td');
    situacao.append(criarSelo(Number(professor.ativo) ? 'Ativo' : 'Inativo', 'status'));
    linha.append(situacao);
    const acoes = document.createElement('td');
    const grupo = document.createElement('div');
    grupo.className = 'acoes-inline';
    grupo.append(
      botao('Editar', () => editarProfessor(professor)),
      botao('Excluir', () => excluirProfessor(professor), 'botao-texto perigo'),
    );
    acoes.append(grupo);
    linha.append(acoes);
    corpo.append(linha);
  });
  $('#vazio-professores').hidden = state.professores.length > 0;
  atualizarSelectsProfessor();
}

function editarProfessor(professor) {
  const form = $('#form-professor');
  for (const [chave, valor] of Object.entries(professor)) {
    if (form.elements[chave]) form.elements[chave].value = valor ?? '';
  }
  form.elements.id.value = professor.id;
  form.querySelector('[type="submit"]').textContent = 'Salvar alterações';
  $('#cancelar-professor').hidden = false;
  form.scrollIntoView({ behavior: 'smooth', block: 'center' });
}

function limparFormularioProfessor() {
  const form = $('#form-professor');
  form.reset();
  form.elements.id.value = '';
  form.querySelector('[type="submit"]').textContent = 'Cadastrar professor';
  $('#cancelar-professor').hidden = true;
}

$('#form-professor').addEventListener('submit', async (evento) => {
  evento.preventDefault();
  const form = evento.currentTarget;
  const dados = dadosFormulario(form);
  const id = dados.id;
  dados.cpf = dados.cpf.replace(/\D/g, '');
  if (dados.email === '') dados.email = null;
  dados.ativo = id ? 1 : 1;
  delete dados.id;
  try {
    if (id) await api.professores.atualizar(id, dados);
    else await api.professores.criar(dados);
    limparFormularioProfessor();
    mostrarMensagem(id ? 'Professor atualizado.' : 'Professor cadastrado.', 'sucesso');
    await carregarTudo();
  } catch (erro) {
    tratarErro(erro, 'Não foi possível salvar o professor.');
  }
});

$('#cancelar-professor').addEventListener('click', limparFormularioProfessor);

function diaSemana(numero) {
  return ['Domingo', 'Segunda-feira', 'Terça-feira', 'Quarta-feira', 'Quinta-feira', 'Sexta-feira', 'Sábado'][Number(numero) % 7];
}

function desenharHorarios() {
  const corpo = $('#lista-horarios');
  corpo.replaceChildren();
  state.horarios.forEach((horario) => {
    const linha = document.createElement('tr');
    adicionarCelula(linha, diaSemana(horario.dia_semana), true);
    adicionarCelula(linha, horario.inicio);
    adicionarCelula(linha, horario.fim);
    const situacao = document.createElement('td');
    situacao.append(criarSelo(Number(horario.ativo) ? 'Ativo' : 'Inativo', 'status'));
    linha.append(situacao);
    const acoes = document.createElement('td');
    const grupo = document.createElement('div');
    grupo.className = 'acoes-inline';
    grupo.append(
      botao('Editar', () => editarHorario(horario)),
      botao('Excluir', () => excluirHorario(horario), 'botao-texto perigo'),
    );
    acoes.append(grupo);
    linha.append(acoes);
    corpo.append(linha);
  });
  $('#vazio-horarios').hidden = state.horarios.length > 0;
}

function editarHorario(horario) {
  const form = $('#form-horario');
  form.elements.id.value = horario.id;
  form.elements.dia_semana.value = horario.dia_semana;
  form.elements.inicio.value = horario.inicio;
  form.elements.fim.value = horario.fim;
  form.querySelector('[type="submit"]').textContent = 'Salvar alterações';
  $('#cancelar-horario').hidden = false;
  form.scrollIntoView({ behavior: 'smooth', block: 'center' });
}

function limparFormularioHorario() {
  const form = $('#form-horario');
  form.reset();
  form.elements.id.value = '';
  form.querySelector('[type="submit"]').textContent = 'Adicionar horário';
  $('#cancelar-horario').hidden = true;
}

$('#form-horario').addEventListener('submit', async (evento) => {
  evento.preventDefault();
  const form = evento.currentTarget;
  const dados = dadosFormulario(form);
  const id = dados.id;
  dados.dia_semana = Number(dados.dia_semana);
  dados.ativo = 1;
  delete dados.id;
  try {
    if (id) await api.horarios.atualizar(id, dados);
    else await api.horarios.criar(dados);
    limparFormularioHorario();
    mostrarMensagem(id ? 'Horário atualizado.' : 'Horário cadastrado.', 'sucesso');
    await carregarTudo();
  } catch (erro) {
    tratarErro(erro, 'Não foi possível salvar o horário.');
  }
});

$('#cancelar-horario').addEventListener('click', limparFormularioHorario);

function desenharReservas() {
  const corpo = $('#lista-reservas');
  corpo.replaceChildren();
  const dataFiltro = $('#filtro-data-reserva').value;
  const lista = state.reservas.filter((reserva) => !dataFiltro || reserva.data === dataFiltro);
  lista.forEach((reserva) => {
    const linha = document.createElement('tr');
    adicionarCelula(linha, formatarData(reserva.data), true);
    adicionarCelula(linha, `${reserva.inicio}–${reserva.fim}`);
    adicionarCelula(linha, reserva.laboratorio);
    adicionarCelula(linha, reserva.professor);
    adicionarCelula(linha, reserva.disciplina);
    adicionarCelula(linha, reserva.quantidade_alunos);
    const estado = document.createElement('td');
    estado.append(criarSelo(statusReserva(reserva.status), 'status'));
    linha.append(estado);
    const acoes = document.createElement('td');
    const grupo = document.createElement('div');
    grupo.className = 'acoes-inline';
    grupo.append(botao('Editar', () => editarReserva(reserva)));
    if (reserva.status === 'pendente') grupo.append(botao('Aprovar', () => atualizarStatus(reserva, 'aprovada')));
    if (reserva.status !== 'cancelada') grupo.append(botao('Cancelar', () => atualizarStatus(reserva, 'cancelada'), 'botao-texto perigo'));
    acoes.append(grupo);
    linha.append(acoes);
    corpo.append(linha);
  });
  $('#vazio-reservas').hidden = lista.length > 0;
  desenharCalendario();
}

async function atualizarStatus(reserva, status) {
  try {
    await api.reservas.atualizar(reserva.id, { status });
    mostrarMensagem(status === 'aprovada' ? 'Reserva aprovada.' : 'Reserva cancelada.', 'sucesso');
    await carregarTudo();
  } catch (erro) {
    tratarErro(erro, 'Não foi possível alterar a reserva.');
  }
}

function editarReserva(reserva) {
  const form = $('#form-editar-reserva');
  atualizarSelectsProfessor();
  atualizarSelectLaboratorios();
  for (const [chave, valor] of Object.entries(reserva)) {
    if (form.elements[chave]) form.elements[chave].value = valor ?? '';
  }
  form.elements.id.value = reserva.id;
  $('#dialog-reserva').showModal();
}

$('#form-editar-reserva').addEventListener('submit', async (evento) => {
  evento.preventDefault();
  const form = evento.currentTarget;
  const dados = dadosFormulario(form);
  const id = dados.id;
  dados.professor_id = Number(dados.professor_id);
  dados.laboratorio_id = Number(dados.laboratorio_id);
  dados.quantidade_alunos = Number(dados.quantidade_alunos);
  delete dados.id;
  try {
    await api.reservas.atualizar(id, dados);
    $('#dialog-reserva').close();
    mostrarMensagem('Reserva atualizada.', 'sucesso');
    await carregarTudo();
  } catch (erro) {
    tratarErro(erro, 'Não foi possível atualizar a reserva.');
  }
});

$('#fechar-reserva').addEventListener('click', () => $('#dialog-reserva').close());
$('#filtro-data-reserva').addEventListener('change', (evento) => {
  const data = evento.currentTarget.value;
  if (data) {
    const [ano, mes] = data.split('-').map(Number);
    state.dataSelecionada = data;
    state.mesCalendario = new Date(ano, mes - 1, 1);
    $('#form-reserva').elements.data.value = data;
  }
  desenharReservas();
});
$('#form-reserva').elements.data.addEventListener('change', (evento) => {
  const [ano, mes] = evento.currentTarget.value.split('-').map(Number);
  if (!ano || !mes) return;
  state.dataSelecionada = evento.currentTarget.value;
  state.mesCalendario = new Date(ano, mes - 1, 1);
  $('#filtro-data-reserva').value = state.dataSelecionada;
  desenharReservas();
});

$('#form-reserva').addEventListener('submit', async (evento) => {
  evento.preventDefault();
  const form = evento.currentTarget;
  const dados = dadosFormulario(form);
  const softwareIds = softwaresSelecionados($('#softwares-reserva'));
  try {
    const resultados = await api.disponibilidade({
      data: dados.data,
      capacidade: Number(dados.quantidade_alunos),
      software_ids: softwareIds,
    });
    desenharResultados(resultados, dados);
  } catch (erro) {
    tratarErro(erro, 'Não foi possível consultar os laboratórios.');
  }
});

function desenharResultados(laboratorios, dadosReserva) {
  const container = $('#resultado-disponibilidade');
  container.replaceChildren();
  if (!laboratorios.length) {
    container.textContent = 'Nenhum laboratório cadastrado.';
    return;
  }
  laboratorios.forEach((laboratorio) => {
    const item = document.createElement('article');
    item.className = `resultado ${laboratorio.atende_requisitos ? 'atende' : ''}`;
    const detalhes = document.createElement('div');
    const nome = document.createElement('strong');
    nome.textContent = `${laboratorio.nome} · ${statusLaboratorio(laboratorio.situacao)}`;
    const capacidade = document.createElement('small');
    capacidade.textContent = `${laboratorio.bloco} · ${laboratorio.capacidade} alunos · ${laboratorio.quantidade_computadores} computadores`;
    const periodo = document.createElement('small');
    periodo.className = 'periodo-resultado';
    periodo.textContent = `Funcionamento: ${laboratorio.periodo_inicio}–${laboratorio.periodo_fim}`;
    const observacao = document.createElement('p');
    const motivos = [];
    if (!laboratorio.horario_disponivel) motivos.push('fora do horário semanal');
    if (!laboratorio.disponivel_no_periodo) motivos.push('já reservado nesse período');
    if (!laboratorio.capacidade_atende) motivos.push('capacidade insuficiente');
    if (laboratorio.softwares_faltantes.length) motivos.push(`sem ${laboratorio.softwares_faltantes.join(', ')}`);
    if (!laboratorio.especificacoes_atendem) motivos.push('computadores incompatíveis');
    observacao.textContent = motivos.length ? motivos.join(' · ') : 'Atende aos requisitos da aula.';
    detalhes.append(nome, capacidade, periodo, observacao);
    item.append(detalhes);
    if (laboratorio.atende_requisitos) {
      item.append(botao('Reservar', () => criarReserva(laboratorio, dadosReserva), 'botao primario'));
    } else {
      item.append(criarSelo('Não atende', 'status'));
    }
    container.append(item);
  });
}

async function criarReserva(laboratorio, dados) {
  try {
    await api.reservas.criar({
      professor_id: Number(dados.professor_id),
      laboratorio_id: Number(laboratorio.id),
      data: dados.data,
      disciplina: dados.disciplina,
      quantidade_alunos: Number(dados.quantidade_alunos),
      finalidade: dados.finalidade,
    });
    mostrarMensagem(`Reserva solicitada para ${laboratorio.nome}.`, 'sucesso');
    $('#resultado-disponibilidade').replaceChildren();
    await carregarTudo();
  } catch (erro) {
    tratarErro(erro, 'Não foi possível criar a reserva.');
  }
}

function desenharCalendario() {
  const container = $('#calendario');
  if (!container) return;
  container.replaceChildren();
  const mes = state.mesCalendario;
  $('#mes-calendario').textContent = new Intl.DateTimeFormat('pt-BR', { month: 'long', year: 'numeric' }).format(mes);
  const dias = ['Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom'];
  dias.forEach((dia) => {
    const titulo = document.createElement('span');
    titulo.className = 'dia-titulo';
    titulo.textContent = dia;
    container.append(titulo);
  });
  const primeiroDia = new Date(mes.getFullYear(), mes.getMonth(), 1);
  const deslocamento = (primeiroDia.getDay() + 6) % 7;
  const inicio = new Date(mes.getFullYear(), mes.getMonth(), 1 - deslocamento);
  const hoje = new Date();
  const hojeChave = `${hoje.getFullYear()}-${String(hoje.getMonth() + 1).padStart(2, '0')}-${String(hoje.getDate()).padStart(2, '0')}`;
  for (let indice = 0; indice < 42; indice++) {
    const data = new Date(inicio.getFullYear(), inicio.getMonth(), inicio.getDate() + indice);
    const chave = `${data.getFullYear()}-${String(data.getMonth() + 1).padStart(2, '0')}-${String(data.getDate()).padStart(2, '0')}`;
    const reservasDoDia = state.reservas
      .filter((reserva) => reserva.data === chave && reserva.status !== 'cancelada')
      .sort((a, b) => a.inicio.localeCompare(b.inicio));
    const dia = document.createElement('button');
    dia.type = 'button';
    dia.className = [
      'dia-calendario',
      data.getMonth() === mes.getMonth() ? '' : 'fora-mes',
      chave === hojeChave ? 'hoje' : '',
      chave === state.dataSelecionada ? 'selecionado' : '',
      reservasDoDia.length ? 'com-reserva' : '',
    ].filter(Boolean).join(' ');
    dia.setAttribute('aria-label', `${formatarData(chave)}: ${reservasDoDia.length} reserva(s)`);
    const numero = document.createElement('span');
    numero.className = 'dia-numero';
    numero.textContent = String(data.getDate());
    dia.append(numero);
    reservasDoDia.slice(0, 2).forEach((reserva) => {
      const evento = document.createElement('span');
      evento.className = `evento-calendario ${reserva.status}`;
      evento.textContent = `${reserva.inicio} · ${reserva.laboratorio}`;
      dia.append(evento);
    });
    if (reservasDoDia.length > 2) {
      const mais = document.createElement('span');
      mais.className = 'mais-eventos';
      mais.textContent = `+${reservasDoDia.length - 2} reservas`;
      dia.append(mais);
    }
    dia.addEventListener('click', () => {
      state.dataSelecionada = chave;
      $('#form-reserva').elements.data.value = chave;
      $('#filtro-data-reserva').value = chave;
      desenharReservas();
    });
    container.append(dia);
  }
  desenharAgendaDia();
}

function desenharAgendaDia() {
  const container = $('#agenda-dia');
  if (!container) return;
  container.replaceChildren();
  const titulo = document.createElement('h3');
  titulo.textContent = `Agenda de ${formatarData(state.dataSelecionada)}`;
  container.append(titulo);
  const reservas = state.reservas
    .filter((reserva) => reserva.data === state.dataSelecionada && reserva.status !== 'cancelada')
    .sort((a, b) => a.inicio.localeCompare(b.inicio));
  if (!reservas.length) {
    const vazio = document.createElement('p');
    vazio.className = 'agenda-vazia';
    vazio.textContent = 'Nenhuma reserva para este dia. Selecione esta data no formulário para consultar os laboratórios.';
    container.append(vazio);
    return;
  }
  reservas.forEach((reserva) => {
    const item = document.createElement('article');
    item.className = 'agenda-evento';
    const periodo = document.createElement('time');
    periodo.textContent = `${reserva.inicio}–${reserva.fim}`;
    const detalhes = document.createElement('div');
    const disciplina = document.createElement('strong');
    disciplina.textContent = reserva.disciplina;
    const resumo = document.createElement('small');
    resumo.textContent = `${reserva.laboratorio} · ${reserva.professor}`;
    detalhes.append(disciplina, resumo);
    item.append(periodo, detalhes, criarSelo(statusReserva(reserva.status), 'status'));
    container.append(item);
  });
}

document.querySelectorAll('[data-mes]').forEach((controle) => {
  controle.addEventListener('click', () => {
    state.mesCalendario.setMonth(state.mesCalendario.getMonth() + Number(controle.dataset.mes));
    desenharCalendario();
  });
});

document.querySelectorAll('.aba').forEach((aba) => {
  aba.addEventListener('click', () => {
    document.querySelectorAll('.aba').forEach((item) => item.classList.toggle('ativa', item === aba));
    document.querySelectorAll('.view').forEach((view) => view.classList.toggle('ativa', view.id === `view-${aba.dataset.view}`));
  });
});

const hoje = new Date();
const hojeFormatado = `${hoje.getFullYear()}-${String(hoje.getMonth() + 1).padStart(2, '0')}-${String(hoje.getDate()).padStart(2, '0')}`;
$('#form-reserva').elements.data.min = hojeFormatado;
$('#form-editar-reserva').elements.data.min = hojeFormatado;
$('#form-reserva').elements.data.value = state.dataSelecionada;
atualizarOpcoesSoftware();
aplicarPerfilComputador('padrao');
carregarTudo();
