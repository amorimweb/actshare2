<?php $pageTitle = 'Comprar Mais Prazo — ActShare'; ?>
<?php require __DIR__ . '/../layout/admin-header.php'; ?>

<div class="flex items-center justify-between mb-8">
  <div>
    <h1 class="text-2xl font-bold text-slate-800">Comprar Mais Prazo</h1>
    <p class="text-xs text-slate-400 mt-1">Texto explicativo e as 2 opções de preço/prazo oferecidas ao Gestor quando um aluno precisa de mais tempo de acesso.</p>
  </div>
  <button onclick="salvarComprarMaisPrazo()" id="btn-salvar-cmp" class="bg-primary text-white text-xs font-semibold uppercase tracking-wider px-4 py-2.5 rounded-lg hover:bg-slate-800 transition-all">Salvar</button>
</div>

<div class="bg-amber-50 border border-amber-200 rounded-xl p-4 mb-6 text-xs text-amber-800">
  Produtos com componente de Exame Exemplar Global (QM/AU/EM/TL) nunca mostram a opção "Comprar mais prazo" pro Gestor — essa trava é automática e não depende do texto configurado aqui.
</div>

<div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-5 max-w-2xl">
  <div>
    <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Texto explicativo (exibido no modal pro Gestor)</label>
    <textarea id="cmp-texto" rows="3" class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary/20"></textarea>
  </div>

  <div class="grid grid-cols-2 gap-5">
    <div class="border border-slate-100 rounded-lg p-4">
      <p class="text-xs font-bold text-slate-600 uppercase mb-3">Opção 1</p>
      <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Meses</label>
      <input type="number" id="cmp-op1-meses" min="1" class="w-full border border-slate-200 rounded-lg px-3 py-1.5 text-sm mb-3">
      <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Preço (R$)</label>
      <input type="number" id="cmp-op1-preco" min="0" step="0.01" class="w-full border border-slate-200 rounded-lg px-3 py-1.5 text-sm">
    </div>
    <div class="border border-slate-100 rounded-lg p-4">
      <p class="text-xs font-bold text-slate-600 uppercase mb-3">Opção 2</p>
      <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Meses</label>
      <input type="number" id="cmp-op2-meses" min="1" class="w-full border border-slate-200 rounded-lg px-3 py-1.5 text-sm mb-3">
      <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Preço (R$)</label>
      <input type="number" id="cmp-op2-preco" min="0" step="0.01" class="w-full border border-slate-200 rounded-lg px-3 py-1.5 text-sm">
    </div>
  </div>

  <div id="cmp-msg" class="hidden text-xs rounded-lg px-3 py-2"></div>
</div>

<script src="<?= BASE_PATH ?>/assets/js/admin.js?v=21"></script>
<script>
  document.addEventListener('DOMContentLoaded', carregarComprarMaisPrazo);

  async function carregarComprarMaisPrazo() {
    try {
      const config = await apiFetch(BASE + '/api/admin/configuracoes');
      document.getElementById('cmp-texto').value     = config.comprar_mais_prazo_texto || '';
      document.getElementById('cmp-op1-meses').value = config.comprar_mais_prazo_opcao1_meses ?? 1;
      document.getElementById('cmp-op1-preco').value = config.comprar_mais_prazo_opcao1_preco ?? 0;
      document.getElementById('cmp-op2-meses').value = config.comprar_mais_prazo_opcao2_meses ?? 3;
      document.getElementById('cmp-op2-preco').value = config.comprar_mais_prazo_opcao2_preco ?? 0;
    } catch (e) {
      const msg = document.getElementById('cmp-msg');
      msg.className = 'text-xs rounded-lg px-3 py-2 bg-red-50 text-red-700 border border-red-200 block';
      msg.textContent = 'Erro ao carregar: ' + e.message;
    }
  }

  async function salvarComprarMaisPrazo() {
    const btn = document.getElementById('btn-salvar-cmp');
    const msg = document.getElementById('cmp-msg');
    btn.disabled = true;
    try {
      const body = {
        comprar_mais_prazo_texto:        document.getElementById('cmp-texto').value.trim(),
        comprar_mais_prazo_opcao1_meses: document.getElementById('cmp-op1-meses').value,
        comprar_mais_prazo_opcao1_preco: document.getElementById('cmp-op1-preco').value,
        comprar_mais_prazo_opcao2_meses: document.getElementById('cmp-op2-meses').value,
        comprar_mais_prazo_opcao2_preco: document.getElementById('cmp-op2-preco').value,
      };
      await apiPut(BASE + '/api/admin/configuracoes', body);
      msg.className = 'text-xs rounded-lg px-3 py-2 bg-green-50 text-green-700 border border-green-200 block';
      msg.textContent = 'Salvo com sucesso!';
    } catch (e) {
      msg.className = 'text-xs rounded-lg px-3 py-2 bg-red-50 text-red-700 border border-red-200 block';
      msg.textContent = 'Erro: ' + e.message;
    } finally {
      btn.disabled = false;
    }
  }
</script>

    </div></main></div></body></html>
