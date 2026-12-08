const fluxosProduto = {
  0: 'O cadastro anterior será preservado. Escolha um modelo para novos produtos.',
  '': 'Primeiro escolha um modelo de produto para definir as etapas.',
  1: 'Treinamento e quizzes → pesquisa do treinamento → cert. participação.',
  2: 'Treinamento e quizzes → pesquisa do treinamento → avaliação. Reprovado: cert. participação. Aprovado: cert. sucesso da avaliação.',
  3: 'Avaliação → pesquisa da avaliação → resultado. Aprovado: cert. sucesso da avaliação. Reprovado: nenhum certificado.',
  4: 'Exame EXGL → pesquisa do exame → resultado. Aprovado: cert. sucesso EXGL. Reprovado: nenhum certificado.',
  5: 'Dois caminhos independentes: treinamento → pesquisa → cert. participação; EXGL → pesquisa → cert. sucesso EXGL se aprovado.'
};
function atualizarModeloProduto(prefix) {
  const modelo = document.getElementById(prefix + '-modelo').value;
  document.getElementById(prefix + '-dados').hidden = modelo === '';
  document.getElementById(prefix + '-fluxo').textContent = fluxosProduto[modelo];
  document.querySelector(`[data-produto-config="${prefix}"]`).querySelectorAll('[data-modelos]').forEach(el => el.hidden = !el.dataset.modelos.split(',').includes(modelo));
  // Produto avulso (só Avaliação ou só Exame EXGL, sem treinamento) não tem carga horária.
  const campoCarga = document.getElementById(prefix + '-campo-carga');
  if (campoCarga) campoCarga.hidden = ['3', '4'].includes(modelo);
}
async function preencherConfigProduto(prefix, curso = {}) {
  const root = document.querySelector(`[data-produto-config="${prefix}"]`);
  if (!root) return;
  let config = {};
  try { config = JSON.parse(curso.componentes_config || '{}'); } catch (_) {}
  document.getElementById(prefix + '-modelo').value = curso.id ? (curso.modelo_produto || 0) : '';
  document.getElementById(prefix + '-tipo_exgl').value = config.tipo_exgl || 'QM';
  root.querySelectorAll('textarea').forEach(field => field.value = config[field.id.slice(prefix.length + 1)] || '');
  document.getElementById(prefix + '-descricao_avaliacao_modelo2').value = config.descricao_avaliacao || '';
  document.getElementById(prefix + '-modelo').required = !curso.id;
  document.querySelector(`#${prefix}-modelo option[value="0"]`).hidden = !curso.id;
  atualizarModeloProduto(prefix);
  try {
    const [pesquisas, certificados] = await Promise.all([apiFetch(BASE + '/api/admin/pesquisas'), apiFetch(BASE + '/api/admin/certificado-templates')]);
    root.querySelectorAll('[data-pesquisa]').forEach(select => {
      const tipo = select.dataset.pesquisa === 'exame' ? 'exame_exgl' : select.dataset.pesquisa;
      select.replaceChildren(new Option('Sem pesquisa de satisfação', ''));
      pesquisas.filter(p => p.aplicavel_a === tipo).forEach(p => select.add(new Option(p.nome, p.id)));
      select.value = config['pesquisa_' + select.dataset.pesquisa + '_id'] || (tipo === 'treinamento' && !curso.id ? '1' : '');
    });
    root.querySelectorAll('[data-certificado]').forEach(select => {
      select.replaceChildren(new Option('Certificado padrão do sistema', ''));
      certificados.filter(t => t.ativo && t.tipo === (select.dataset.certificado === 'participacao' ? 'participacao' : 'sucesso') && (select.dataset.certificado !== 'exgl' || t.layout_base === 'exgl')).forEach(t => select.add(new Option(t.nome, t.id)));
      select.value = config['certificado_' + select.dataset.certificado + '_id'] || '';
    });
    document.getElementById(prefix + '-config-erro').textContent = '';
  } catch (e) { document.getElementById(prefix + '-config-erro').textContent = 'Não foi possível carregar as bibliotecas: ' + e.message; }
  carregarConstrutorProduto(prefix, curso.id || 0);
}

// ============ Construtor de Produto (componentes + nível de hierarquia) ============
window._pcState = window._pcState || {};
window._pcCidSeq = window._pcCidSeq || 1;

async function carregarConstrutorProduto(prefix, cursoId) {
  const aviso = document.getElementById(prefix + '-pc-aviso');
  const niveis = document.getElementById(prefix + '-pc-niveis');
  if (!cursoId) {
    window._pcState[prefix] = null;
    aviso.textContent = 'Salve o produto primeiro (aba "Dados do Produto") para poder montar os componentes aqui.';
    aviso.classList.remove('hidden');
    niveis.innerHTML = '';
    return;
  }
  aviso.classList.add('hidden');
  niveis.innerHTML = '<p class="text-sm text-gray-400">Carregando...</p>';
  try {
    const data = await apiFetch(BASE + '/api/admin/cursos/' + cursoId + '/componentes');
    const itens = data.componentes.map(c => ({
      _cid: window._pcCidSeq++,
      _serverId: c.id,
      tipo: c.tipo,
      treinamento_curso_id: c.treinamento_curso_id,
      exame_id: c.exame_id,
      pesquisa_id: c.pesquisa_id,
      certificado_template_id: c.certificado_template_id,
      nivel_hierarquia: c.nivel_hierarquia,
      _dependeServerId: c.depende_de_componente_id,
      depende_de_cid: null,
    }));
    // resolve depende_de (vem como id de servidor) para o _cid correspondente nesta sessão
    itens.forEach(it => {
      if (it._dependeServerId) {
        const alvo = itens.find(o => o._serverId === it._dependeServerId);
        if (alvo) it.depende_de_cid = alvo._cid;
      }
    });
    window._pcState[prefix] = { cursoId, fontes: data, itens };
    pcRender(prefix);
  } catch (e) {
    niveis.innerHTML = `<p class="text-sm text-red-500">Erro ao carregar componentes: ${esc(e.message)}</p>`;
  }
}

function pcLabelFonte(prefix, tipo, refId) {
  const st = window._pcState[prefix];
  if (!refId || !st) return '(selecione)';
  if (tipo === 'treinamento') { const c = st.fontes.treinamentos.find(x => x.id == refId); return c ? c.titulo : '?'; }
  if (tipo === 'exame') { const e = st.fontes.exames.find(x => x.id == refId); return e ? `${e.curso_titulo} — ${e.tipo}${e.nome ? ' (' + e.nome + ')' : ''}` : '?'; }
  if (tipo === 'pesquisa') { const p = st.fontes.pesquisas.find(x => x.id == refId); return p ? p.nome : '?'; }
  if (tipo === 'certificado') { const c = st.fontes.certificados.find(x => x.id == refId); return c ? c.nome : '?'; }
  return '?';
}

const PC_TIPO_ICONE = { treinamento: '🎓', exame: '📝', pesquisa: '💬', certificado: '🏆' };
const PC_TIPO_LABEL = { treinamento: 'Treinamento', exame: 'Avaliação/Exame', pesquisa: 'Pesquisa', certificado: 'Certificado' };
const PC_TIPO_CAMPO = { treinamento: 'treinamento_curso_id', exame: 'exame_id', pesquisa: 'pesquisa_id', certificado: 'certificado_template_id' };

function pcAvisarSemProduto(prefix) {
  const aviso = document.getElementById(prefix + '-pc-aviso');
  if (!aviso) return;
  aviso.scrollIntoView({ behavior: 'smooth', block: 'center' });
  aviso.classList.add('animate-pulse');
  setTimeout(() => aviso.classList.remove('animate-pulse'), 1500);
}

function pcAdicionarComponente(prefix, tipo) {
  const st = window._pcState[prefix];
  if (!st) { pcAvisarSemProduto(prefix); return; }
  const nivelMax = st.itens.reduce((m, it) => Math.max(m, it.nivel_hierarquia), 1);
  st.itens.push({
    _cid: window._pcCidSeq++, _serverId: null, tipo,
    treinamento_curso_id: null, exame_id: null, pesquisa_id: null, certificado_template_id: null,
    nivel_hierarquia: nivelMax, depende_de_cid: null,
  });
  pcRender(prefix);
}

function pcNovoNivel(prefix) {
  const st = window._pcState[prefix];
  if (!st) { pcAvisarSemProduto(prefix); return; }
  const nivelMax = st.itens.reduce((m, it) => Math.max(m, it.nivel_hierarquia), 0);
  // cria um nível vazio "fantasma" só pra existir uma faixa pra arrastar — some sozinho se nada for solto nele
  const niveis = document.getElementById(prefix + '-pc-niveis');
  niveis.dataset.nivelExtra = String(nivelMax + 1);
  pcRender(prefix);
}

function pcRemover(prefix, cid) {
  const st = window._pcState[prefix];
  if (!st) return;
  st.itens = st.itens.filter(it => it._cid !== cid);
  st.itens.forEach(it => { if (it.depende_de_cid === cid) it.depende_de_cid = null; });
  pcRender(prefix);
}

function pcSetCampo(prefix, cid, campo, valor) {
  const st = window._pcState[prefix];
  const it = st?.itens.find(i => i._cid === cid);
  if (!it) return;
  it[campo] = campo === 'nivel_hierarquia' ? Math.max(1, parseInt(valor) || 1) : (campo === 'depende_de_cid' ? (valor ? parseInt(valor) : null) : (valor ? parseInt(valor) : null));
  pcRender(prefix);
}

function pcRender(prefix) {
  const st = window._pcState[prefix];
  const root = document.getElementById(prefix + '-pc-niveis');
  if (!st) { root.innerHTML = ''; return; }

  const niveisSet = new Set(st.itens.map(it => it.nivel_hierarquia));
  const extra = parseInt(root.dataset.nivelExtra || '0');
  if (extra) niveisSet.add(extra);
  const niveis = [...niveisSet].sort((a, b) => a - b);
  if (!niveis.length) niveis.push(1);

  const opcoesDepende = st.itens.filter(it => it.tipo === 'treinamento' || it.tipo === 'exame');

  root.innerHTML = niveis.map(nivel => {
    const itensNivel = st.itens.filter(it => it.nivel_hierarquia === nivel);
    const linhas = itensNivel.map(it => {
      let seletor = '';
      if (it.tipo === 'treinamento') {
        seletor = `<select onchange="pcSetCampo('${prefix}',${it._cid},'treinamento_curso_id',this.value)" class="flex-1 border rounded-lg p-1.5 text-xs">
          <option value="">Selecione o treinamento...</option>
          ${st.fontes.treinamentos.map(c => `<option value="${c.id}" ${c.id == it.treinamento_curso_id ? 'selected' : ''}>${esc(c.titulo)}</option>`).join('')}
        </select>`;
      } else if (it.tipo === 'exame') {
        seletor = `<select onchange="pcSetCampo('${prefix}',${it._cid},'exame_id',this.value)" class="flex-1 border rounded-lg p-1.5 text-xs">
          <option value="">Selecione a avaliação/exame...</option>
          ${st.fontes.exames.map(e => `<option value="${e.id}" ${e.id == it.exame_id ? 'selected' : ''}>${esc(e.curso_titulo)} — ${esc(e.tipo)}${e.nome ? ' (' + esc(e.nome) + ')' : ''}</option>`).join('')}
        </select>`;
      } else if (it.tipo === 'pesquisa') {
        seletor = `<select onchange="pcSetCampo('${prefix}',${it._cid},'pesquisa_id',this.value)" class="flex-1 border rounded-lg p-1.5 text-xs">
          <option value="">Selecione a pesquisa...</option>
          ${st.fontes.pesquisas.map(p => `<option value="${p.id}" ${p.id == it.pesquisa_id ? 'selected' : ''}>${esc(p.nome)}</option>`).join('')}
        </select>`;
      } else {
        seletor = `<select onchange="pcSetCampo('${prefix}',${it._cid},'certificado_template_id',this.value)" class="flex-1 border rounded-lg p-1.5 text-xs">
          <option value="">Selecione o certificado...</option>
          ${st.fontes.certificados.map(c => `<option value="${c.id}" ${c.id == it.certificado_template_id ? 'selected' : ''}>${esc(c.nome)}</option>`).join('')}
        </select>`;
      }
      const depende = (it.tipo === 'pesquisa' || it.tipo === 'certificado') ? `
        <select onchange="pcSetCampo('${prefix}',${it._cid},'depende_de_cid',this.value)" class="border rounded-lg p-1.5 text-xs text-gray-500">
          <option value="">Não depende de nenhum</option>
          ${opcoesDepende.map(o => `<option value="${o._cid}" ${o._cid === it.depende_de_cid ? 'selected' : ''}>Após: ${PC_TIPO_ICONE[o.tipo]} ${esc(pcLabelFonte(prefix, o.tipo, o[PC_TIPO_CAMPO[o.tipo]]))}</option>`).join('')}
        </select>` : '';
      return `
        <div class="flex items-center gap-2 bg-white border border-gray-200 rounded-lg p-2" draggable="true"
             ondragstart="pcDragStart(event,${it._cid})" ondragover="event.preventDefault()" ondrop="pcDrop(event,'${prefix}',${nivel})">
          <span class="cursor-grab text-gray-400 select-none" title="Arraste para reordenar ou mudar de nível">⠿</span>
          <span class="text-base" title="${PC_TIPO_LABEL[it.tipo]}">${PC_TIPO_ICONE[it.tipo]}</span>
          ${seletor}
          ${depende}
          <button type="button" onclick="pcRemover('${prefix}',${it._cid})" class="text-red-400 hover:text-red-600 text-xs font-bold px-1">✕</button>
        </div>`;
    }).join('') || '<p class="text-xs text-gray-400 italic py-2">Arraste um componente para cá.</p>';

    return `
      <div class="border border-dashed border-gray-300 rounded-lg p-3 bg-gray-50/50" ondragover="event.preventDefault()" ondrop="pcDrop(event,'${prefix}',${nivel})">
        <div class="flex items-center gap-2 mb-2">
          <span class="text-xs font-bold text-gray-500 uppercase tracking-wide">Nível ${nivel}</span>
          <span class="text-[10px] text-gray-400">— podem ser feitos em qualquer ordem entre si</span>
        </div>
        <div class="space-y-1.5">${linhas}</div>
      </div>`;
  }).join('');
}

let _pcDragCid = null;
function pcDragStart(event, cid) { _pcDragCid = cid; event.dataTransfer.effectAllowed = 'move'; }
function pcDrop(event, prefix, nivelDestino) {
  event.preventDefault();
  const st = window._pcState[prefix];
  const it = st?.itens.find(i => i._cid === _pcDragCid);
  if (!it) return;
  it.nivel_hierarquia = nivelDestino;
  document.getElementById(prefix + '-pc-niveis').dataset.nivelExtra = '';
  pcRender(prefix);
}

async function pcSalvarComponentes(prefix) {
  const st = window._pcState[prefix];
  const status = document.getElementById(prefix + '-pc-status');
  if (!st) return;
  for (const it of st.itens) {
    if (!it[PC_TIPO_CAMPO[it.tipo]]) {
      status.className = 'text-xs text-red-600'; status.textContent = `Falta escolher o item de um componente ${PC_TIPO_LABEL[it.tipo]}.`;
      return;
    }
  }
  const cidParaIdx = {};
  st.itens.forEach((it, idx) => cidParaIdx[it._cid] = idx);
  const itens = st.itens.map(it => ({
    tipo: it.tipo,
    treinamento_curso_id: it.treinamento_curso_id,
    exame_id: it.exame_id,
    pesquisa_id: it.pesquisa_id,
    certificado_template_id: it.certificado_template_id,
    nivel_hierarquia: it.nivel_hierarquia,
    depende_de_idx: it.depende_de_cid != null ? cidParaIdx[it.depende_de_cid] : null,
  }));
  try {
    await apiPut(BASE + '/api/admin/cursos/' + st.cursoId + '/componentes', { itens });
    status.className = 'text-xs text-emerald-700'; status.textContent = 'Componentes salvos!';
    setTimeout(() => { if (status.textContent === 'Componentes salvos!') status.textContent = ''; }, 3000);
  } catch (e) {
    status.className = 'text-xs text-red-600'; status.textContent = 'Erro: ' + e.message;
  }
}
function lerConfigProduto(prefix) {
  const modelo = Number(document.getElementById(prefix + '-modelo')?.value || 0);
  if (!modelo) return {};
  const config = {};
  document.querySelector(`[data-produto-config="${prefix}"]`).querySelectorAll('select,textarea').forEach(field => {
    const key = field.id.slice(prefix.length + 1);
    if (key !== 'modelo') config[key] = field.value || null;
  });
  if (modelo === 2) config.descricao_avaliacao = config.descricao_avaliacao_modelo2;
  delete config.descricao_avaliacao_modelo2;
  return {modelo_produto: modelo, componentes_config: config};
}
