import { api, ApiError } from './api.js';

const $ = (seletor, raiz = document) => raiz.querySelector(seletor);
const $$ = (seletor, raiz = document) => [...raiz.querySelectorAll(seletor)];
const estado = { usuario: null, laboratorios: [], softwares: [], horarios: [], reservas: [], professores: [], dashboard: null };
let temporizadorMensagem;

function mostrarMensagem(texto, tipo = 'info') {
  const mensagem = $('#mensagem');
  mensagem.textContent = texto;
  mensagem.className = `mensagem mensagem--${tipo}`;
  mensagem.hidden = false;
  clearTimeout(temporizadorMensagem);
  temporizadorMensagem = setTimeout(() => { mensagem.hidden = true; }, 5000);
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

function celula(valor, destaque = false) {
  const td = document.createElement('td');
  if (destaque) {
    const texto = document.createElement('strong');
    texto.textContent = valor ?? '';
    td.append(texto);
  } else td.textContent = valor ?? '';
  return td;
}

function botaoRotulo(texto, acao, classe = 'botao-texto') {
  const botao = document.createElement('button');
  botao.type = 'button';
  botao.className = classe;
  botao.textContent = texto;
  botao.addEventListener('click', acao);
  return botao;
}

function dataLocal(valor) {
  if (!valor) return '—';
  const partes = valor.slice(0, 10).split('-');
  return partes.length === 3 ? `${partes[2]}/${partes[1]}/${partes[0]}` : valor;
}

function statusTexto(status) {
  return ({ disponivel: 'Disponível', ocupado: 'Ocupado', indisponivel: 'Indisponível', manutencao: 'Em manutenção' })[status] ?? status;
}

function textoStatusReserva(status) {
  return ({ pendente: 'Pendente', aprovada: 'Aprovada', cancelada: 'Cancelada' })[status] ?? status;
}

function montarStatus(status) {
  const tag = document.createElement('span');
  tag.className = `situacao ${status}`;
  tag.textContent = statusTexto(status);
  return tag;
}

function montarChips(itens, classe = '') {
  const lista = document.createElement('div');
  lista.className = 'chips';
  if (!itens?.length) {
    const vazio = document.createElement('span');
    vazio.className = 'texto-suave';
    vazio.textContent = 'Nenhum software associado';
    lista.append(vazio);
    return lista;
  }
  itens.forEach((item) => {
    const chip = document.createElement('span');
    chip.className = `chip ${classe}`.trim();
    chip.textContent = typeof item === 'string' ? item : item.nome;
    lista.append(chip);
  });
  return lista;
}

function montarOpcoesSoftware(container, name, selecionados = []) {
  container.replaceChildren();
  if (!estado.softwares.length) {
    container.textContent = 'Cadastre softwares para selecioná-los.';
    container.className = 'opcoes-check texto-suave';
    return;
  }
  container.className = 'opcoes-check';
  estado.softwares.forEach((software) => {
    const label = document.createElement('label');
    label.className = 'opcao-check';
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

function idsMarcados(container) {
  return $$('input[type="checkbox"]:checked', container).map((item) => Number(item.value));
}

function configurarAplicacao(usuario) {
  estado.usuario = usuario;
  $$('.menu-admin, .admin-only').forEach((item) => { item.hidden = false; });
  navegar('dashboard');
  carregarAplicacao();
}

async function carregarAplicacao() {
  await Promise.allSettled([carregarLaboratorios(), carregarSoftwares(), carregarHorarios(), carregarReservas(), carregarDashboard()]);
  await carregarProfessores();
}

async function carregarDashboard() {
  try {
    estado.dashboard = await api.dashboard();
    renderizarDashboard();
  } catch (erro) { tratarErro(erro, 'Não foi possível carregar o painel.'); }
}

async function carregarLaboratorios() {
  try {
    estado.laboratorios = await api.laboratorios.listar();
    renderizarLaboratorios();
    renderizarResumoLaboratorios();
  } catch (erro) { tratarErro(erro, 'Não foi possível carregar os laboratórios.'); }
}

async function carregarSoftwares() {
  try {
    estado.softwares = await api.softwares.listar();
    atualizarSelectsSoftware();
    renderizarSoftwares();
  } catch (erro) { tratarErro(erro, 'Não foi possível carregar o catálogo de softwares.'); }
}

async function carregarReservas() {
  try {
    estado.reservas = await api.reservas.listar();
    renderizarReservas();
    renderizarDashboard();
  } catch (erro) { tratarErro(erro, 'Não foi possível carregar as reservas.'); }
}

async function carregarProfessores() {
  try {
    estado.professores = await api.professores.listar();
    const seletor = $('#professor-reserva');
    const selecionado = seletor.value;
    seletor.replaceChildren(new Option('Selecione o professor', ''));
    estado.professores
      .filter((professor) => Number(professor.ativo) === 1)
      .forEach((professor) => seletor.add(new Option(professor.nome, professor.id)));
    if (estado.professores.some((professor) => String(professor.id) === selecionado)) {
      seletor.value = selecionado;
    }
    renderizarProfessores();
  } catch (erro) { tratarErro(erro, 'Não foi possível carregar os professores.'); }
}

async function carregarHorarios() {
  try {
    estado.horarios = await api.horarios.listar();
    renderizarHorarios();
    const existemAtivos = estado.horarios.some((horario) => Number(horario.ativo) === 1);
    $('#aviso-horarios-reserva').hidden = existemAtivos;
    $('#form-reserva').querySelector('[type="submit"]').disabled = !existemAtivos;
  } catch (erro) { tratarErro(erro, 'Não foi possível carregar os horários disponíveis.'); }
}

function renderizarDashboard() {
  if (!estado.dashboard) return;
  const dados = estado.dashboard;
  const valores = [
    ['Laboratórios', dados.laboratorios, '▦', 'blue', 'Espaços cadastrados'],
    ['Disponíveis agora', dados.livres_agora, '✓', 'verde', 'Prontos para uso'],
    ['Ocupados agora', dados.ocupados_agora, '◷', 'amarelo', 'Em aula neste momento'],
    ['Em manutenção', dados.manutencao, '⚙', 'amarelo', 'Temporariamente indisponíveis'],
    ['Professores', dados.professores, '♙', 'roxo', 'Cadastros ativos'],
  ];
  const container = $('#indicadores');
  container.replaceChildren();
  valores.forEach(([rotulo, valor, icone, cor, rodape]) => {
    const card = document.createElement('article');
    card.className = `indicador ${cor}`;
    const label = document.createElement('span');
    label.className = 'indicador-label';
    label.textContent = rotulo;
    const icon = document.createElement('span');
    icon.className = 'indicador-icon';
    icon.textContent = icone;
    const numero = document.createElement('strong');
    numero.className = 'indicador-valor';
    numero.textContent = String(valor ?? 0);
    const descricao = document.createElement('small');
    descricao.className = 'indicador-rodape';
    descricao.textContent = rodape;
    card.append(label, icon, numero, descricao);
    container.append(card);
  });

  const lista = $('#proximas-reservas');
  lista.replaceChildren();
  const proximas = dados.reservas_proximas ?? [];
  if (!proximas.length) {
    lista.innerHTML = '<p class="estado-vazio">Não há reservas futuras.</p>';
  } else {
    proximas.slice(0, 5).forEach((reserva) => {
      const linha = document.createElement('div');
      linha.className = 'reserva-proxima';
      const hora = document.createElement('span');
      hora.className = 'hora-reserva';
      hora.textContent = reserva.inicio;
      const detalhes = document.createElement('div');
      const nome = document.createElement('strong');
      nome.textContent = reserva.laboratorio;
      const disciplina = document.createElement('small');
      disciplina.textContent = `${reserva.disciplina} · ${reserva.professor}`;
      detalhes.append(nome, disciplina);
      const data = document.createElement('time');
      data.textContent = dataLocal(reserva.data);
      linha.append(hora, detalhes, data);
      lista.append(linha);
    });
  }
  renderizarResumoLaboratorios();
}

function renderizarResumoLaboratorios() {
  const container = $('#resumo-laboratorios');
  if (!container) return;
  container.replaceChildren();
  const situacoes = estado.dashboard?.situacao_laboratorios ?? estado.laboratorios;
  situacoes.forEach((lab) => {
    const item = document.createElement('div');
    item.className = 'resumo-lab';
    const nome = document.createElement('div');
    const strong = document.createElement('strong');
    strong.textContent = lab.nome;
    const detalhe = document.createElement('small');
    const cadastrado = estado.laboratorios.find((itemLab) => Number(itemLab.id) === Number(lab.id));
    detalhe.textContent = `${cadastrado?.quantidade_computadores ?? 0} computadores · ${lab.capacidade} lugares`;
    nome.append(strong, detalhe);
    item.append(nome, montarStatus(lab.situacao));
    container.append(item);
  });
  if (!estado.laboratorios.length) container.innerHTML = '<p class="estado-vazio">Cadastre o primeiro laboratório.</p>';
}

function laboratorioCorrespondeFiltros(lab) {
  const busca = $('#filtro-busca').value.trim().toLocaleLowerCase('pt-BR');
  const capacidade = Number($('#filtro-capacidade').value || 0);
  const softwareId = Number($('#filtro-software').value || 0);
  const situacao = $('#filtro-situacao').value;
  const texto = `${lab.nome} ${lab.bloco}`.toLocaleLowerCase('pt-BR');
  return (!busca || texto.includes(busca))
    && (!capacidade || Number(lab.capacidade) >= capacidade)
    && (!softwareId || lab.softwares.some((software) => Number(software.id) === softwareId))
    && (!situacao || lab.situacao === situacao);
}

function renderizarLaboratorios() {
  const container = $('#lista-laboratorios');
  container.replaceChildren();
  const labs = estado.laboratorios.filter(laboratorioCorrespondeFiltros);
  labs.forEach((lab) => container.append(criarCardLaboratorio(lab)));
  $('#vazio-laboratorios').hidden = labs.length > 0;
  $('#filtro-software').disabled = estado.softwares.length === 0;
}

function criarCardLaboratorio(lab) {
  const card = document.createElement('article');
  card.className = 'laboratorio-card';
  const capa = document.createElement('div');
  capa.className = 'laboratorio-capa';
  const titulo = document.createElement('div');
  titulo.className = 'laboratorio-titulo';
  const icon = document.createElement('span');
  icon.className = 'laboratorio-icono';
  icon.textContent = '▦';
  const info = document.createElement('div');
  const h2 = document.createElement('h2');
  h2.textContent = lab.nome;
  const local = document.createElement('p');
  local.textContent = lab.bloco;
  info.append(h2, local);
  titulo.append(icon, info);
  capa.append(titulo, montarStatus(lab.situacao));

  const corpo = document.createElement('div');
  corpo.className = 'laboratorio-corpo';
  const dados = document.createElement('div');
  dados.className = 'dados-lab';
  const capacidade = document.createElement('span');
  capacidade.innerHTML = `<strong>${Number(lab.capacidade)}</strong> lugares`;
  const computadores = document.createElement('span');
  computadores.innerHTML = `<strong>${Number(lab.quantidade_computadores ?? 0)}</strong> computadores`;
  dados.append(capacidade, computadores);
  corpo.append(dados);
  if (lab.descricao) {
    const descricao = document.createElement('p');
    descricao.className = 'texto-suave';
    descricao.textContent = lab.descricao;
    corpo.append(descricao);
  }
  const rotuloSoftwares = document.createElement('span');
  rotuloSoftwares.className = 'rotulo-miudo';
  rotuloSoftwares.textContent = 'Softwares disponíveis';
  corpo.append(rotuloSoftwares, montarChips(lab.softwares, 'chip-ativo'));

  if (lab.especificacoes?.length) {
    const rotulo = document.createElement('span');
    rotulo.className = 'rotulo-miudo';
    rotulo.textContent = 'Especificações gerais';
    const lista = document.createElement('div');
    lista.className = 'spec-lista';
    lab.especificacoes.forEach((spec) => {
      const linha = document.createElement('span');
      linha.textContent = `${spec.quantidade}× ${spec.processador} · ${spec.memoria_ram} RAM · ${spec.armazenamento} · ${spec.sistema_operacional}`;
      lista.append(linha);
    });
    corpo.append(rotulo, lista);
  }

  const details = document.createElement('details');
  details.className = 'computadores-detalhe';
  const summary = document.createElement('summary');
  summary.textContent = `Ver computadores (${lab.quantidade_computadores ?? 0})`;
  details.append(summary);
  const carregarComputadores = async () => {
    if (details.dataset.carregado) return;
    try {
      const computadoresLista = await api.laboratorios.computadores(lab.id).listar();
      computadoresLista.forEach((pc) => {
        const linha = document.createElement('div');
        linha.className = 'computador-linha';
        const topo = document.createElement('div');
        topo.className = 'computador-linha-topo';
        const nome = document.createElement('strong');
        nome.textContent = `${pc.identificacao} · ${pc.estado === 'funcionando' ? 'Funcionando' : pc.estado === 'problema' ? 'Com problema' : 'Em manutenção'}`;
        topo.append(nome);
        if (estado.usuario?.perfil === 'administrador') {
          const acoes = document.createElement('div');
          acoes.className = 'acoes-inline';
          acoes.append(
            botaoRotulo('Editar', () => editarComputador(lab, pc)),
            botaoRotulo('Excluir', () => removerComputador(lab, pc), 'botao-texto perigo'),
          );
          topo.append(acoes);
        }
        const especificacoes = document.createElement('p');
        especificacoes.textContent = `${pc.processador} · ${pc.memoria_ram} RAM · ${pc.armazenamento} · ${pc.placa_video || 'Vídeo integrado'} · ${pc.sistema_operacional}`;
        linha.append(topo, especificacoes);
        if (pc.softwares?.length) linha.append(montarChips(pc.softwares));
        details.append(linha);
      });
      if (!computadoresLista.length) {
        const vazio = document.createElement('p');
        vazio.className = 'estado-vazio';
        vazio.textContent = 'Nenhum computador cadastrado.';
        details.append(vazio);
      }
      details.dataset.carregado = '1';
    } catch (erro) { tratarErro(erro, 'Não foi possível carregar os computadores.'); }
  };
  details.addEventListener('toggle', () => { if (details.open) carregarComputadores(); });
  corpo.append(details);

  if (estado.usuario?.perfil === 'administrador') {
    const acoes = document.createElement('div');
    acoes.className = 'acoes-lab';
    acoes.append(
      botaoRotulo('Editar laboratório', () => editarLaboratorio(lab), 'botao botao-secundario'),
      botaoRotulo('＋ Computador', () => abrirFormularioComputador(lab.id), 'botao botao-secundario'),
      botaoRotulo('Excluir', () => removerLaboratorio(lab), 'botao botao-secundario'),
    );
    corpo.append(acoes);
  }
  card.append(capa, corpo);
  return card;
}

function atualizarSelectsSoftware() {
  const filtro = $('#filtro-software');
  if (filtro) {
    const valorAnterior = filtro.value;
    filtro.replaceChildren(new Option('Todos os softwares', ''));
    estado.softwares.forEach((software) => filtro.add(new Option(software.nome, software.id)));
    filtro.value = valorAnterior;
  }
  montarOpcoesSoftware($('#opcoes-software-lab'), 'software_ids');
  montarOpcoesSoftware($('#opcoes-software-pc'), 'software_ids');
  montarOpcoesSoftware($('#opcoes-software-reserva'), 'software_ids');
  renderizarLaboratorios();
}

function formularioObjeto(formulario) {
  return Object.fromEntries(new FormData(formulario).entries());
}

function selecionarIds(container, name, ids) {
  $$(`input[name="${name}"]`, container).forEach((input) => { input.checked = ids.map(Number).includes(Number(input.value)); });
}

function abrirFormularioLaboratorio(lab = null) {
  const form = $('#form-laboratorio');
  form.hidden = false;
  form.reset();
  form.elements.id.value = lab?.id ?? '';
  form.elements.nome.value = lab?.nome ?? '';
  form.elements.bloco.value = lab?.bloco ?? '';
  form.elements.capacidade.value = lab?.capacidade ?? '';
  form.elements.situacao.value = lab?.situacao ?? 'disponivel';
  form.elements.descricao.value = lab?.descricao ?? '';
  montarOpcoesSoftware($('#opcoes-software-lab'), 'software_ids', (lab?.softwares ?? []).map((s) => Number(s.id)));
  $('#titulo-form-laboratorio').textContent = lab ? 'Editar laboratório' : 'Novo laboratório';
  form.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function editarLaboratorio(lab) { abrirFormularioLaboratorio(lab); }

async function removerLaboratorio(lab) {
  if (!confirm(`Excluir ${lab.nome}? Laboratórios com reservas não podem ser removidos.`)) return;
  try {
    await api.laboratorios.remover(lab.id);
    mostrarMensagem('Laboratório removido.', 'sucesso');
    await carregarLaboratorios();
  } catch (erro) { tratarErro(erro, 'Não foi possível remover o laboratório.'); }
}

function abrirFormularioComputador(laboratorioId, computador = null) {
  const painel = $('#form-computador-painel');
  const form = $('#form-computador');
  painel.hidden = false;
  form.reset();
  form.elements.laboratorio_id.value = laboratorioId;
  form.elements.id.value = computador?.id ?? '';
  ['identificacao', 'processador', 'memoria_ram', 'armazenamento', 'placa_video', 'sistema_operacional', 'estado'].forEach((campo) => {
    form.elements[campo].value = computador?.[campo] ?? (campo === 'estado' ? 'funcionando' : '');
  });
  montarOpcoesSoftware($('#opcoes-software-pc'), 'software_ids', (computador?.softwares ?? []).map((s) => Number(s.id)));
  $('#titulo-form-computador').textContent = computador ? 'Editar computador' : 'Adicionar computador';
  painel.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function editarComputador(lab, computador) { abrirFormularioComputador(lab.id, computador); }

async function removerComputador(lab, computador) {
  if (!confirm(`Excluir computador ${computador.identificacao}?`)) return;
  try {
    await api.laboratorios.computadores(lab.id).remover(computador.id);
    mostrarMensagem('Computador removido.', 'sucesso');
    await carregarLaboratorios();
  } catch (erro) { tratarErro(erro, 'Não foi possível remover o computador.'); }
}

function renderizarReservas() {
  const corpo = $('#lista-reservas');
  corpo.replaceChildren();
  const dataFiltro = $('#filtro-reserva-data').value;
  const reservas = estado.reservas.filter((reserva) => !dataFiltro || reserva.data === dataFiltro);
  reservas.forEach((reserva) => {
    const linha = document.createElement('tr');
    linha.append(
      celula(`${dataLocal(reserva.data)} · ${reserva.inicio}–${reserva.fim}`, true),
      celula(reserva.laboratorio),
      celula(reserva.disciplina),
      celula(reserva.professor),
      celula(reserva.quantidade_alunos),
    );
    const statusTd = document.createElement('td');
    const status = document.createElement('span');
    status.className = `status-reserva ${reserva.status}`;
    status.textContent = textoStatusReserva(reserva.status);
    statusTd.append(status);
    linha.append(statusTd);
    const acoesTd = document.createElement('td');
    const acoes = document.createElement('div');
    acoes.className = 'acoes-inline';
    if (estado.usuario.perfil === 'administrador') {
      acoes.append(botaoRotulo('Alterar', () => editarReserva(reserva)));
      if (reserva.status === 'pendente') {
        acoes.append(botaoRotulo('Aprovar', () => atualizarStatusReserva(reserva, 'aprovada')));
      }
    }
    const podeCancelar = reserva.status !== 'cancelada'
      && (estado.usuario.perfil === 'administrador' || Number(reserva.professor_id) === Number(estado.usuario.id));
    if (podeCancelar) acoes.append(botaoRotulo('Cancelar', () => cancelarReserva(reserva), 'botao-texto perigo'));
    if (acoes.childElementCount) acoesTd.append(acoes);
    else acoesTd.textContent = '—';
    linha.append(acoesTd);
    corpo.append(linha);
  });
  $('#vazio-reservas').hidden = reservas.length > 0;
}

async function atualizarStatusReserva(reserva, status) {
  try {
    await api.reservas.atualizar(reserva.id, { status });
    mostrarMensagem(status === 'aprovada' ? 'Reserva aprovada.' : 'Reserva atualizada.', 'sucesso');
    await Promise.all([carregarReservas(), carregarDashboard()]);
  } catch (erro) { tratarErro(erro, 'Não foi possível atualizar a reserva.'); }
}

function editarReserva(reserva) {
  const form = $('#form-alterar-reserva');
  const dialogo = $('#dialog-reserva');
  const professores = form.elements.professor_id;
  const laboratorios = form.elements.laboratorio_id;
  professores.replaceChildren();
  laboratorios.replaceChildren();
  estado.professores.filter((professor) => Number(professor.ativo) === 1).forEach((professor) => {
    professores.add(new Option(`${professor.nome} · ${professor.email}`, professor.id));
  });
  estado.laboratorios.forEach((laboratorio) => {
    laboratorios.add(new Option(laboratorio.nome, laboratorio.id));
  });
  form.elements.id.value = reserva.id;
  form.elements.professor_id.value = reserva.professor_id;
  form.elements.laboratorio_id.value = reserva.laboratorio_id;
  form.elements.data.value = reserva.data;
  form.elements.status.value = reserva.status;
  form.elements.inicio.value = reserva.inicio;
  form.elements.fim.value = reserva.fim;
  form.elements.disciplina.value = reserva.disciplina;
  form.elements.quantidade_alunos.value = reserva.quantidade_alunos;
  form.elements.finalidade.value = reserva.finalidade;
  dialogo.showModal();
}

async function cancelarReserva(reserva) {
  if (!confirm(`Cancelar a reserva de ${reserva.laboratorio} em ${dataLocal(reserva.data)}?`)) return;
  try {
    await api.reservas.cancelar(reserva.id);
    mostrarMensagem('Reserva cancelada.', 'sucesso');
    await Promise.all([carregarReservas(), carregarDashboard()]);
  } catch (erro) { tratarErro(erro, 'Não foi possível cancelar a reserva.'); }
}

function renderizarProfessores() {
  const tbody = $('#lista-professores');
  tbody.replaceChildren();
  estado.professores.forEach((professor) => {
    const linha = document.createElement('tr');
    linha.append(celula(professor.nome, true), celula(professor.cpf), celula(professor.email));
    const situacao = document.createElement('td');
    const badge = document.createElement('span');
    badge.className = `status-reserva ${Number(professor.ativo) ? 'aprovada' : 'cancelada'}`;
    badge.textContent = Number(professor.ativo) ? 'Ativo' : 'Inativo';
    situacao.append(badge);
    linha.append(situacao);
    const acoes = document.createElement('td');
    acoes.append(botaoRotulo('Editar', () => editarProfessor(professor)));
    acoes.append(botaoRotulo('Excluir', () => excluirProfessor(professor), 'botao-texto perigo'));
    linha.append(acoes);
    tbody.append(linha);
  });
  $('#vazio-professores').hidden = estado.professores.length > 0;
}

function editarProfessor(professor) {
  const form = $('#form-professor');
  form.hidden = false;
  form.reset();
  Object.entries(professor).forEach(([chave, valor]) => {
    if (form.elements[chave]) form.elements[chave].value = valor ?? '';
  });
  $('#titulo-form-professor').textContent = 'Editar professor';
  form.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

async function excluirProfessor(professor) {
  if (!confirm(`Excluir o acesso de ${professor.nome}? Professores com reservas vinculadas não podem ser removidos.`)) return;
  try {
    await api.professores.remover(professor.id);
    mostrarMensagem('Professor removido.', 'sucesso');
    await carregarProfessores();
  } catch (erro) { tratarErro(erro, 'Não foi possível remover o professor.'); }
}

function renderizarSoftwares() {
  const container = $('#lista-softwares');
  container.replaceChildren();
  estado.softwares.forEach((software) => {
    const card = document.createElement('article');
    card.className = 'software-card';
    const conteudo = document.createElement('div');
    const nome = document.createElement('strong');
    nome.textContent = software.nome;
    const descricao = document.createElement('p');
    descricao.textContent = software.descricao || 'Sem descrição adicional';
    conteudo.append(nome, descricao);
    const acoes = document.createElement('div');
    acoes.className = 'acoes-inline';
    acoes.append(
      botaoRotulo('Editar', () => editarSoftware(software)),
      botaoRotulo('Excluir', () => removerSoftware(software), 'botao-texto perigo'),
    );
    card.append(conteudo, acoes);
    container.append(card);
  });
  if (!estado.softwares.length) container.innerHTML = '<p class="estado-vazio">Nenhum software cadastrado.</p>';
}

function renderizarHorarios() {
  const tbody = $('#lista-horarios');
  tbody.replaceChildren();
  const dias = ['', 'Segunda-feira', 'Terça-feira', 'Quarta-feira', 'Quinta-feira', 'Sexta-feira', 'Sábado', 'Domingo'];
  estado.horarios.forEach((horario) => {
    const linha = document.createElement('tr');
    linha.append(celula(dias[Number(horario.dia_semana)] ?? '—', true), celula(horario.inicio), celula(horario.fim));
    const statusTd = document.createElement('td');
    const status = document.createElement('span');
    status.className = `status-reserva ${Number(horario.ativo) ? 'aprovada' : 'cancelada'}`;
    status.textContent = Number(horario.ativo) ? 'Ativo' : 'Desativado';
    statusTd.append(status);
    linha.append(statusTd);
    const acoes = document.createElement('td');
    acoes.append(
      botaoRotulo('Editar', () => editarHorario(horario)),
      botaoRotulo(Number(horario.ativo) ? 'Desativar' : 'Ativar', () => alternarHorario(horario)),
      botaoRotulo('Excluir', () => excluirHorario(horario), 'botao-texto perigo'),
    );
    linha.append(acoes);
    tbody.append(linha);
  });
  $('#vazio-horarios').hidden = estado.horarios.length > 0;
}

function editarHorario(horario) {
  const form = $('#form-horario');
  form.elements.id.value = horario.id;
  form.elements.dia_semana.value = horario.dia_semana;
  form.elements.inicio.value = horario.inicio;
  form.elements.fim.value = horario.fim;
  $('#titulo-form-horario').textContent = 'Editar período';
  $('#cancelar-horario').hidden = false;
  form.scrollIntoView({ behavior: 'smooth', block: 'center' });
}

async function alternarHorario(horario) {
  try {
    await api.horarios.atualizar(horario.id, {
      dia_semana: Number(horario.dia_semana),
      inicio: horario.inicio,
      fim: horario.fim,
      ativo: Number(horario.ativo) ? 0 : 1,
    });
    mostrarMensagem(Number(horario.ativo) ? 'Período desativado.' : 'Período ativado.', 'sucesso');
    await carregarHorarios();
  } catch (erro) { tratarErro(erro, 'Não foi possível atualizar o período.'); }
}

async function excluirHorario(horario) {
  if (!confirm(`Excluir o período de ${horario.inicio} a ${horario.fim}?`)) return;
  try {
    await api.horarios.remover(horario.id);
    mostrarMensagem('Período removido.', 'sucesso');
    await carregarHorarios();
  } catch (erro) { tratarErro(erro, 'Não foi possível remover o período.'); }
}

function editarSoftware(software) {
  const form = $('#form-software');
  form.elements.id.value = software.id;
  form.elements.nome.value = software.nome;
  form.elements.descricao.value = software.descricao;
  $('#titulo-form-software').textContent = 'Editar software';
  $('#cancelar-software').hidden = false;
}

async function removerSoftware(software) {
  if (!confirm(`Remover ${software.nome} do catálogo e dos laboratórios?`)) return;
  try {
    await api.softwares.remover(software.id);
    mostrarMensagem('Software removido do catálogo.', 'sucesso');
    await carregarSoftwares();
    await carregarLaboratorios();
  } catch (erro) { tratarErro(erro, 'Não foi possível remover o software.'); }
}

function navegar(view) {
  if (!estado.usuario || (['professores', 'softwares', 'horarios'].includes(view) && estado.usuario.perfil !== 'administrador')) return;
  $$('.view').forEach((item) => item.classList.toggle('ativa', item.id === `view-${view}`));
  $$('.menu-item').forEach((item) => item.classList.toggle('ativo', item.dataset.view === view));
  const rotulos = { dashboard: 'Visão geral', laboratorios: 'Laboratórios', reservas: 'Reservas', professores: 'Professores', softwares: 'Softwares', horarios: 'Horários disponíveis' };
  $('#titulo-pagina').textContent = rotulos[view] ?? 'Visão geral';
  $('.barra-lateral').classList.remove('aberta');
}

$('#abrir-menu').addEventListener('click', () => $('.barra-lateral').classList.toggle('aberta'));
$$('.menu-item').forEach((item) => item.addEventListener('click', () => navegar(item.dataset.view)));
$$('[data-ir]').forEach((item) => item.addEventListener('click', () => navegar(item.dataset.ir)));

$('#novo-laboratorio').addEventListener('click', () => abrirFormularioLaboratorio());
$$('.fechar-form').forEach((botao) => botao.addEventListener('click', () => { $('#form-laboratorio').hidden = true; }));
$('#form-laboratorio').addEventListener('submit', async (evento) => {
  evento.preventDefault();
  const form = evento.currentTarget;
  const dados = formularioObjeto(form);
  const id = dados.id;
  dados.capacidade = Number(dados.capacidade);
  dados.software_ids = idsMarcados($('#opcoes-software-lab'));
  delete dados.id;
  try {
    if (id) await api.laboratorios.atualizar(id, dados);
    else await api.laboratorios.criar(dados);
    form.hidden = true;
    mostrarMensagem(id ? 'Laboratório atualizado.' : 'Laboratório cadastrado.', 'sucesso');
    await carregarLaboratorios();
  } catch (erro) { tratarErro(erro, 'Não foi possível salvar o laboratório.'); }
});

$('#form-computador').addEventListener('submit', async (evento) => {
  evento.preventDefault();
  const form = evento.currentTarget;
  const dados = formularioObjeto(form);
  const laboratorioId = dados.laboratorio_id;
  const id = dados.id;
  dados.software_ids = idsMarcados($('#opcoes-software-pc'));
  delete dados.laboratorio_id;
  delete dados.id;
  try {
    const computadores = api.laboratorios.computadores(laboratorioId);
    if (id) await computadores.atualizar(id, dados);
    else await computadores.criar(dados);
    $('#form-computador-painel').hidden = true;
    mostrarMensagem(id ? 'Computador atualizado.' : 'Computador cadastrado.', 'sucesso');
    await carregarLaboratorios();
  } catch (erro) { tratarErro(erro, 'Não foi possível salvar o computador.'); }
});
$$('.fechar-computador').forEach((botao) => botao.addEventListener('click', () => { $('#form-computador-painel').hidden = true; }));

$('#form-software').addEventListener('submit', async (evento) => {
  evento.preventDefault();
  const form = evento.currentTarget;
  const dados = formularioObjeto(form);
  const id = dados.id;
  delete dados.id;
  try {
    if (id) await api.softwares.atualizar(id, dados);
    else await api.softwares.criar(dados);
    form.reset();
    form.elements.id.value = '';
    $('#titulo-form-software').textContent = 'Adicionar software';
    $('#cancelar-software').hidden = true;
    mostrarMensagem(id ? 'Software atualizado.' : 'Software cadastrado.', 'sucesso');
    await carregarSoftwares();
    await carregarLaboratorios();
  } catch (erro) { tratarErro(erro, 'Não foi possível salvar o software.'); }
});
$('#cancelar-software').addEventListener('click', () => {
  $('#form-software').reset();
  $('#form-software').elements.id.value = '';
  $('#titulo-form-software').textContent = 'Adicionar software';
  $('#cancelar-software').hidden = true;
});

$('#form-horario').addEventListener('submit', async (evento) => {
  evento.preventDefault();
  const form = evento.currentTarget;
  const dados = formularioObjeto(form);
  const id = dados.id;
  delete dados.id;
  dados.dia_semana = Number(dados.dia_semana);
  dados.ativo = 1;
  try {
    if (id) await api.horarios.atualizar(id, dados);
    else await api.horarios.criar(dados);
    limparFormularioHorario();
    mostrarMensagem(id ? 'Período atualizado.' : 'Período cadastrado.', 'sucesso');
    await carregarHorarios();
  } catch (erro) { tratarErro(erro, 'Não foi possível salvar o horário.'); }
});
$('#cancelar-horario').addEventListener('click', limparFormularioHorario);

function limparFormularioHorario() {
  const form = $('#form-horario');
  form.reset();
  form.elements.id.value = '';
  $('#titulo-form-horario').textContent = 'Adicionar período';
  $('#cancelar-horario').hidden = true;
}

$('#novo-professor').addEventListener('click', () => {
  const form = $('#form-professor');
  form.reset();
  form.elements.id.value = '';
  $('#titulo-form-professor').textContent = 'Novo professor';
  form.hidden = false;
  form.scrollIntoView({ behavior: 'smooth', block: 'start' });
});
$$('.fechar-professor').forEach((botao) => botao.addEventListener('click', () => { $('#form-professor').hidden = true; }));
$('#form-professor').addEventListener('submit', async (evento) => {
  evento.preventDefault();
  const form = evento.currentTarget;
  const dados = formularioObjeto(form);
  const id = dados.id;
  dados.cpf = dados.cpf.replace(/\D/g, '');
  dados.ativo = Number(dados.ativo);
  try {
    if (id) await api.professores.atualizar(id, dados);
    else await api.professores.criar(dados);
    form.hidden = true;
    mostrarMensagem(id ? 'Professor atualizado.' : 'Professor cadastrado.', 'sucesso');
    await carregarProfessores();
  } catch (erro) { tratarErro(erro, 'Não foi possível salvar o professor.'); }
});

$('#form-reserva').addEventListener('submit', async (evento) => {
  evento.preventDefault();
  const dados = formularioObjeto(evento.currentTarget);
  dados.quantidade_alunos = Number(dados.quantidade_alunos);
  dados.professor_id = Number(dados.professor_id);
  dados.software_ids = idsMarcados($('#opcoes-software-reserva'));
  try {
    const resultados = await api.disponibilidade({
      data: dados.data, inicio: dados.inicio, fim: dados.fim,
      capacidade: dados.quantidade_alunos, software_ids: dados.software_ids,
      processador: dados.processador,
      memoria_ram: dados.memoria_ram,
      sistema_operacional: dados.sistema_operacional,
    });
    const container = $('#resultado-disponibilidade');
    container.replaceChildren();
    if (!resultados.length) {
      container.innerHTML = '<p class="estado-vazio">Nenhum laboratório cadastrado.</p>';
      return;
    }
    resultados.forEach((lab) => {
      const card = document.createElement('article');
      card.className = `resultado-card ${lab.atende_requisitos ? 'atende' : ''}`;
      const topo = document.createElement('div');
      topo.className = 'resultado-topo';
      const titulo = document.createElement('div');
      const nome = document.createElement('strong');
      nome.textContent = lab.nome;
      const detalhes = document.createElement('small');
      detalhes.textContent = `${lab.bloco} · ${lab.capacidade} lugares · ${lab.quantidade_computadores} computadores`;
      titulo.append(nome, detalhes);
      const badge = document.createElement('span');
      const requisitosAtendidos = lab.capacidade_atende && lab.especificacoes_atendem && lab.softwares_faltantes.length === 0;
      badge.className = requisitosAtendidos ? 'status-reserva aprovada' : 'status-reserva pendente';
      badge.textContent = requisitosAtendidos
        ? (lab.atende_requisitos ? 'Atende aos requisitos' : 'Requisitos atendidos · indisponível')
        : 'Não atende aos requisitos';
      topo.append(titulo, badge);
      const observacoes = [];
      if (lab.situacao !== 'disponivel') observacoes.push(statusTexto(lab.situacao));
      else if (!lab.disponivel_no_periodo) observacoes.push('Já reservado neste período');
      if (!lab.horario_disponivel) observacoes.push('Fora dos horários semanais configurados');
      if (!lab.capacidade_atende) observacoes.push('Capacidade insuficiente');
      if (lab.softwares_faltantes.length) observacoes.push(`Não possui: ${lab.softwares_faltantes.join(', ')}`);
      if (!lab.especificacoes_atendem) observacoes.push('Especificações dos computadores incompatíveis');
      const texto = document.createElement('p');
      texto.textContent = observacoes.length ? observacoes.join(' · ') : `${lab.softwares.length} software(s) compatível(is).`;
      card.append(topo, texto);
      if (lab.atende_requisitos) {
        card.append(botaoRotulo('Solicitar reserva', async () => {
          try {
            await api.reservas.criar({
              professor_id: dados.professor_id,
              laboratorio_id: Number(lab.id), data: dados.data, inicio: dados.inicio, fim: dados.fim,
              disciplina: dados.disciplina, quantidade_alunos: dados.quantidade_alunos, finalidade: dados.finalidade,
            });
            mostrarMensagem('Reserva enviada para aprovação.', 'sucesso');
            await Promise.all([carregarReservas(), carregarDashboard()]);
          } catch (erro) { tratarErro(erro, 'Não foi possível realizar a reserva.'); }
        }, 'botao botao-primario'));
      }
      container.append(card);
    });
  } catch (erro) { tratarErro(erro, 'Não foi possível consultar a disponibilidade.'); }
});

$$('#filtro-busca, #filtro-capacidade, #filtro-software, #filtro-situacao').forEach((item) => {
  item.addEventListener('input', renderizarLaboratorios);
  item.addEventListener('change', renderizarLaboratorios);
});
$('#filtro-reserva-data').addEventListener('change', renderizarReservas);
$('#fechar-dialog-reserva').addEventListener('click', () => $('#dialog-reserva').close());
$('#cancelar-dialog-reserva').addEventListener('click', () => $('#dialog-reserva').close());
$('#form-alterar-reserva').addEventListener('submit', async (evento) => {
  evento.preventDefault();
  const dados = formularioObjeto(evento.currentTarget);
  const id = dados.id;
  delete dados.id;
  dados.professor_id = Number(dados.professor_id);
  dados.laboratorio_id = Number(dados.laboratorio_id);
  dados.quantidade_alunos = Number(dados.quantidade_alunos);
  try {
    await api.reservas.atualizar(id, dados);
    $('#dialog-reserva').close();
    mostrarMensagem('Reserva alterada.', 'sucesso');
    await Promise.all([carregarReservas(), carregarDashboard()]);
  } catch (erro) { tratarErro(erro, 'Não foi possível alterar a reserva.'); }
});
const dataMinima = new Date();
const hoje = `${dataMinima.getFullYear()}-${String(dataMinima.getMonth() + 1).padStart(2, '0')}-${String(dataMinima.getDate()).padStart(2, '0')}`;
$('#form-reserva').elements.data.min = hoje;
configurarAplicacao({ id: 0, nome: 'Labora', perfil: 'administrador' });
