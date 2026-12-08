<?php $pageTitle = 'Templates de Certificado — ActShare'; ?>
<?php require __DIR__ . '/../layout/admin-header.php'; ?>

<div class="flex items-center justify-between mb-8">
  <div>
    <h1 class="text-2xl font-bold text-slate-800">Templates de Certificado</h1>
    <p class="text-xs text-slate-400 mt-1">Modelos de certificado reutilizáveis entre treinamentos e exames — layout base × tipo de resultado.</p>
  </div>
  <button onclick="abrirModalCertTemplate()" class="bg-primary text-white text-sm font-medium px-4 py-2 rounded-lg hover:bg-blue-900 transition-colors">
    + Novo Template
  </button>
</div>

<div class="bg-amber-50 border border-amber-200 rounded-xl p-4 mb-6 text-xs text-amber-800">
  Use os placeholders <code class="bg-white/60 px-1 rounded">{{nome_aluno}}</code>, <code class="bg-white/60 px-1 rounded">{{curso_titulo}}</code>, <code class="bg-white/60 px-1 rounded">{{carga_horaria}}</code>, <code class="bg-white/60 px-1 rounded">{{data_conclusao}}</code>, <code class="bg-white/60 px-1 rounded">{{instrutor_nome}}</code> e <code class="bg-white/60 px-1 rounded">{{codigo_autenticidade}}</code> no HTML — eles são substituídos por dados reais na emissão. Vincular um template a um curso/exame específico ainda será feito numa próxima etapa.
</div>

<div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
  <table class="w-full text-sm">
    <thead class="bg-gray-50 text-left">
      <tr>
        <th class="px-5 py-3 font-medium text-gray-600">Nome</th>
        <th class="px-5 py-3 font-medium text-gray-600">Layout</th>
        <th class="px-5 py-3 font-medium text-gray-600">Tipo</th>
        <th class="px-5 py-3 font-medium text-gray-600">Status</th>
        <th class="px-5 py-3 font-medium text-gray-600">Ações</th>
      </tr>
    </thead>
    <tbody id="cert-templates-tbody" class="divide-y divide-gray-100">
      <tr><td colspan="5" class="text-center py-8 text-gray-400">Carregando...</td></tr>
    </tbody>
  </table>
</div>

<!-- Modal -->
<div id="modal-cert-template" class="hidden fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
  <div class="bg-white rounded-2xl w-full max-w-3xl p-6 max-h-[90vh] overflow-y-auto">
    <h2 id="modal-cert-template-titulo" class="text-lg font-bold text-gray-800 mb-5">Novo Template</h2>
    <form id="form-cert-template" class="space-y-4">
      <input type="hidden" id="ct-id">
      <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Nome *</label>
        <input type="text" id="ct-nome" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary">
      </div>
      <div class="grid grid-cols-3 gap-3">
        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">Layout Base</label>
          <select id="ct-layout" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white">
            <option value="actshare">ActShare</option>
            <option value="exgl">Exemplar Global</option>
          </select>
        </div>
        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">Tipo</label>
          <select id="ct-tipo" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white">
            <option value="participacao">Certificado de Participação</option>
            <option value="sucesso">Certificado de Sucesso</option>
          </select>
        </div>
        <div class="flex items-end pb-2">
          <label class="flex items-center gap-2 text-sm font-medium text-gray-700">
            <input type="checkbox" id="ct-ativo" checked class="rounded accent-primary"> Ativo
          </label>
        </div>
      </div>
      <div>
        <div class="flex items-center justify-between mb-1">
          <label class="block text-sm font-medium text-gray-700">HTML do Certificado</label>
          <button type="button" onclick="previewCertTemplate()" class="text-xs text-primary font-semibold hover:underline">Pré-visualizar</button>
        </div>
        <textarea id="ct-html" rows="12" placeholder="<div style='text-align:center;padding:40px'>...Certificamos que {{nome_aluno}} concluiu...</div>" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-xs font-mono"></textarea>
      </div>
      <div id="ct-erro" class="hidden bg-red-50 border border-red-200 text-red-700 text-sm rounded-lg px-4 py-2"></div>
      <div class="flex gap-3 pt-2">
        <button type="submit" id="btn-salvar-ct" class="flex-1 bg-primary text-white font-medium py-2.5 rounded-lg hover:bg-blue-900 transition-colors disabled:opacity-60">Salvar</button>
        <button type="button" onclick="document.getElementById('modal-cert-template').classList.add('hidden')" class="px-4 py-2.5 border border-gray-300 text-gray-700 rounded-lg">Cancelar</button>
      </div>
    </form>
  </div>
</div>

<script src="<?= BASE_PATH ?>/assets/js/admin.js?v=22"></script>
<script>
  let _certTemplatesList = [];
  const CT_LAYOUT_LABEL = { actshare: 'ActShare', exgl: 'Exemplar Global' };
  const CT_TIPO_LABEL = { participacao: 'Participação', sucesso: 'Sucesso' };

  document.addEventListener('DOMContentLoaded', carregarCertTemplates);

  async function carregarCertTemplates() {
    const tbody = document.getElementById('cert-templates-tbody');
    try {
      _certTemplatesList = await apiFetch(BASE + '/api/admin/certificado-templates');
      tbody.innerHTML = _certTemplatesList.length
        ? _certTemplatesList.map(t => `
            <tr class="hover:bg-gray-50">
              <td class="px-5 py-3 font-medium text-gray-800">${esc(t.nome)}</td>
              <td class="px-5 py-3 text-gray-500 text-xs">${CT_LAYOUT_LABEL[t.layout_base] || t.layout_base}</td>
              <td class="px-5 py-3 text-gray-500 text-xs">${CT_TIPO_LABEL[t.tipo] || t.tipo}</td>
              <td class="px-5 py-3">
                <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium ${t.ativo ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500'}">${t.ativo ? 'Ativo' : 'Inativo'}</span>
              </td>
              <td class="px-5 py-3">
                <button onclick="abrirModalCertTemplate(${t.id})" class="text-xs text-primary hover:underline mr-3">Editar</button>
                <button onclick="excluirCertTemplate(${t.id})" class="text-xs text-red-500 hover:underline">Excluir</button>
              </td>
            </tr>
          `).join('')
        : '<tr><td colspan="5" class="text-center py-8 text-gray-400">Nenhum template cadastrado.</td></tr>';
    } catch (e) {
      tbody.innerHTML = `<tr><td colspan="5" class="text-center py-8 text-red-400">Erro: ${e.message}</td></tr>`;
    }
  }

  async function abrirModalCertTemplate(id) {
    document.getElementById('ct-erro').classList.add('hidden');
    if (id) {
      const t = await apiFetch(BASE + '/api/admin/certificado-templates/' + id);
      document.getElementById('modal-cert-template-titulo').textContent = 'Editar Template';
      document.getElementById('ct-id').value = t.id;
      document.getElementById('ct-nome').value = t.nome;
      document.getElementById('ct-layout').value = t.layout_base;
      document.getElementById('ct-tipo').value = t.tipo;
      document.getElementById('ct-ativo').checked = t.ativo == 1;
      document.getElementById('ct-html').value = t.html_template || '';
    } else {
      document.getElementById('modal-cert-template-titulo').textContent = 'Novo Template';
      document.getElementById('ct-id').value = '';
      document.getElementById('ct-nome').value = '';
      document.getElementById('ct-layout').value = 'actshare';
      document.getElementById('ct-tipo').value = 'participacao';
      document.getElementById('ct-ativo').checked = true;
      document.getElementById('ct-html').value = '';
    }
    document.getElementById('modal-cert-template').classList.remove('hidden');
  }

  function previewCertTemplate() {
    const amostras = {
      nome_aluno: 'João da Silva',
      curso_titulo: 'ISO 14001:2026 — Sistema de Gestão Ambiental',
      carga_horaria: '20h',
      data_conclusao: new Date().toLocaleDateString('pt-BR'),
      instrutor_nome: 'Dra. Ana Paula Rocha',
      codigo_autenticidade: 'AMOSTRA-0000',
    };
    let html = document.getElementById('ct-html').value || '<p style="padding:40px;text-align:center;color:#999">Sem conteúdo ainda.</p>';
    Object.keys(amostras).forEach(k => {
      html = html.replaceAll('{{' + k + '}}', amostras[k]);
    });
    const win = window.open('', '_blank');
    win.document.write(html);
    win.document.close();
  }

  document.getElementById('form-cert-template').addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = document.getElementById('btn-salvar-ct');
    const err = document.getElementById('ct-erro');
    btn.disabled = true; err.classList.add('hidden');

    const id = document.getElementById('ct-id').value;
    const body = {
      nome: document.getElementById('ct-nome').value,
      layout_base: document.getElementById('ct-layout').value,
      tipo: document.getElementById('ct-tipo').value,
      ativo: document.getElementById('ct-ativo').checked ? 1 : 0,
      html_template: document.getElementById('ct-html').value,
    };

    try {
      if (id) await apiPut(BASE + '/api/admin/certificado-templates/' + id, body);
      else    await apiPost(BASE + '/api/admin/certificado-templates', body);
      document.getElementById('modal-cert-template').classList.add('hidden');
      carregarCertTemplates();
    } catch (ex) { err.textContent = ex.message; err.classList.remove('hidden'); }
    finally { btn.disabled = false; }
  });

  async function excluirCertTemplate(id) {
    if (!confirm('Excluir este template? Cursos/exames que o usam ficam sem template vinculado.')) return;
    try { await apiDelete(BASE + '/api/admin/certificado-templates/' + id); carregarCertTemplates(); }
    catch (e) { alert(e.message); }
  }

  function esc(s) {
    if (!s) return '';
    return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
  }
</script>

    </div></main></div></body></html>
