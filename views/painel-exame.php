<?php $pageTitle = 'Exame — ActShare'; ?>
<?php require __DIR__ . '/layout/header.php'; ?>

<div class="max-w-3xl mx-auto px-4 py-10">

  <div id="exame-escolha" class="hidden">
    <h1 class="text-2xl font-bold text-gray-800 mb-6">Escolha o exame</h1>
    <div id="exame-escolha-lista" class="grid sm:grid-cols-2 gap-4"></div>
  </div>

  <div id="exame-loading" class="text-center py-16 text-gray-400">
    <div class="inline-block w-8 h-8 border-4 border-primary border-t-transparent rounded-full animate-spin mb-3"></div>
    <p>Carregando exame...</p>
  </div>

  <div id="exame-bloqueado" class="hidden bg-white border border-gray-200 rounded-2xl p-10 text-center">
    <h2 class="text-lg font-bold text-gray-800 mb-2">Não foi possível abrir o exame</h2>
    <p id="exame-bloqueado-msg" class="text-sm text-gray-500"></p>
    <a href="<?= BASE_PATH ?>/painel" class="inline-block mt-6 text-primary font-semibold hover:underline">← Voltar ao Painel</a>
  </div>

  <!-- Prova em andamento -->
  <div id="exame-prova" class="hidden">
    <div class="flex items-center justify-between mb-6 sticky top-16 bg-gray-50/95 backdrop-blur py-3 z-10">
      <h1 id="exame-titulo" class="text-xl font-bold text-gray-800"></h1>
      <div class="flex items-center gap-2 bg-white border border-gray-200 rounded-xl px-4 py-2 shadow-sm">
        <svg class="w-4 h-4 text-orange-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
        <span id="exame-timer" class="font-mono font-bold text-gray-800 text-sm">--:--</span>
      </div>
    </div>

    <div id="exame-perguntas-container" class="space-y-6"></div>

    <button onclick="finalizarExame()" class="w-full bg-secondary text-white font-bold py-3.5 rounded-xl hover:bg-green-600 transition-colors mt-6">
      Finalizar Exame
    </button>
  </div>

  <!-- Confirmação antes de finalizar -->
  <div id="modal-confirmar-exame" class="hidden fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
    <div class="bg-white rounded-2xl w-full max-w-md p-6">
      <h2 class="text-lg font-bold text-gray-800 mb-3">Finalizar exame?</h2>
      <p id="confirmar-exame-texto" class="text-sm text-gray-600 mb-6">Tem certeza que deseja finalizar? Essa ação não pode ser desfeita.</p>
      <div class="flex gap-3">
        <button onclick="confirmarFinalizarExame()" class="flex-1 bg-secondary text-white font-bold py-2.5 rounded-lg">Sim, finalizar</button>
        <button onclick="document.getElementById('modal-confirmar-exame').classList.add('hidden')" class="px-4 py-2.5 border border-gray-300 text-gray-700 rounded-lg">Cancelar</button>
      </div>
    </div>
  </div>

  <!-- Pesquisa de satisfação do Exame (respondida ANTES do resultado aparecer) -->
  <div id="exame-pesquisa" class="hidden bg-white border border-gray-200 rounded-2xl p-8">
    <h2 class="text-lg font-bold text-gray-800 mb-1">Antes de ver seu resultado...</h2>
    <p class="text-sm text-gray-500 mb-6">Responda rapidamente esta pesquisa de satisfação sobre o exame.</p>
    <div id="exame-pesquisa-perguntas" class="space-y-5"></div>
    <button onclick="enviarPesquisaExame()" class="w-full bg-secondary text-white font-bold py-3 rounded-xl hover:bg-green-600 transition-colors mt-6">
      Enviar e ver resultado
    </button>
    <p id="exame-pesquisa-erro" class="hidden text-xs text-red-600 mt-2"></p>
  </div>

  <!-- Resultado -->
  <div id="exame-resultado" class="hidden bg-white border border-gray-200 rounded-2xl p-10 text-center">
    <div id="resultado-icone" class="w-16 h-16 rounded-full mx-auto mb-4 flex items-center justify-center"></div>
    <h2 id="resultado-titulo" class="text-xl font-bold mb-2"></h2>
    <p id="resultado-detalhe" class="text-sm text-gray-500 mb-1"></p>
    <p id="resultado-retake" class="text-xs text-amber-600 mt-2"></p>
    <a id="resultado-certificado-link" href="#" target="_blank" class="hidden inline-block mt-4 bg-primary text-white font-semibold px-6 py-2.5 rounded-xl text-sm hover:bg-blue-900 transition-colors">
      Ver Certificado
    </a>
    <br>
    <a href="<?= BASE_PATH ?>/painel" class="inline-block mt-6 text-primary font-semibold hover:underline">← Voltar ao Painel</a>
  </div>

</div>

<script>
  const cursoId = <?= (int)($_GET['id'] ?? 0) ?>;
  const EXAME_TIPO_LABEL = { AVALIACAO: 'Avaliação', QM: 'Exame QM', AU: 'Exame AU', EM: 'Exame EM', TL: 'Exame TL' };
  let tentativaAtual = null;
  let perguntasAtuais = [];
  let respostasAtuais = {};
  let timerInterval = null;
  let fimPrazo = null;
  let exameCursoAtualId = null;
  let resultadoPendente = null;
  let respostasPesquisaExame = {};

  document.addEventListener('DOMContentLoaded', async () => {
    const user = authGetUser();
    if (!user) { window.location.href = BASE + '/login?redirect=' + encodeURIComponent(location.href); return; }

    const exameIdParam = new URLSearchParams(location.search).get('exame_id');
    if (exameIdParam) {
      iniciarExame(parseInt(exameIdParam));
      return;
    }

    // Sem exame_id na URL: descobre quais exames o aluno escolheu para este curso
    try {
      const matriculas = await apiFetch(BASE + '/api/aluno/matriculas');
      const matricula = matriculas.find(m => m.curso_id == cursoId);
      const selecionados = (matricula?.exames_selecionados || '').split(',').filter(Boolean);
      if (!selecionados.length) {
        mostrarBloqueado('Você não optou por nenhuma Avaliação/Exame neste treinamento.');
        return;
      }

      const curso = await apiFetch(BASE + '/api/cursos/' + cursoId);
      const examesDisponiveis = (curso.exames || []).filter(ex => selecionados.includes(ex.tipo));

      if (examesDisponiveis.length === 1) {
        iniciarExame(examesDisponiveis[0].id);
        return;
      }

      document.getElementById('exame-loading').classList.add('hidden');
      document.getElementById('exame-escolha').classList.remove('hidden');
      document.getElementById('exame-escolha-lista').innerHTML = examesDisponiveis.map(ex => `
        <button onclick="iniciarExame(${ex.id})" class="text-left border border-gray-200 rounded-xl p-5 hover:border-primary hover:shadow-md transition-all bg-white">
          <span class="font-bold text-gray-800">${EXAME_TIPO_LABEL[ex.tipo] || ex.tipo}</span>
        </button>
      `).join('');
    } catch (e) {
      mostrarBloqueado(e.message || 'Erro ao carregar exame.');
    }
  });

  function mostrarBloqueado(msg) {
    document.getElementById('exame-loading').classList.add('hidden');
    document.getElementById('exame-escolha').classList.add('hidden');
    document.getElementById('exame-bloqueado').classList.remove('hidden');
    document.getElementById('exame-bloqueado-msg').textContent = msg;
  }

  async function iniciarExame(exameCursoId) {
    exameCursoAtualId = exameCursoId;
    document.getElementById('exame-escolha').classList.add('hidden');
    document.getElementById('exame-loading').classList.remove('hidden');
    try {
      const data = await apiFetch(BASE + '/api/aluno/exame/' + exameCursoId);
      if (data.resultado_final) {
        document.getElementById('exame-loading').classList.add('hidden');
        resultadoPendente = data.resultado_final; tentativaAtual = resultadoPendente.tentativa_id;
        if (resultadoPendente.pesquisa_pendente) await abrirPesquisaExame(); else exibirResultadoExame(resultadoPendente);
        return;
      }
      tentativaAtual = data.tentativa_id;
      perguntasAtuais = data.perguntas;
      respostasAtuais = {};

      document.getElementById('exame-loading').classList.add('hidden');
      document.getElementById('exame-prova').classList.remove('hidden');
      document.getElementById('exame-titulo').textContent = EXAME_TIPO_LABEL[data.exame.tipo] || data.exame.nome || 'Exame';

      // Tempo restante já vem calculado do servidor — evita qualquer
      // problema de fuso horário entre o banco e o navegador do aluno.
      fimPrazo = Date.now() + data.segundos_restantes * 1000;
      iniciarTimer();

      renderPerguntasExame();
    } catch (e) {
      mostrarBloqueado(e.message || 'Erro ao iniciar exame.');
    }
  }

  function renderPerguntasExame() {
    const container = document.getElementById('exame-perguntas-container');
    container.innerHTML = perguntasAtuais.map((p, i) => `
      <div class="bg-white border border-gray-200 rounded-xl p-5">
        <p class="font-semibold text-gray-800 mb-3">${i + 1}. ${esc(p.texto)}</p>
        ${p.imagem_url ? `<img src="${esc(p.imagem_url)}" class="max-w-full rounded-lg mb-3">` : ''}
        <div class="space-y-2">
          ${p.opcoes.map(o => `
            <label class="flex items-center gap-2 border border-gray-200 rounded-lg px-3 py-2 cursor-pointer hover:bg-gray-50">
              <input type="checkbox" onchange="marcarResposta(${p.id}, ${o.id}, this.checked)" class="accent-primary">
              <span class="text-sm text-gray-700">${esc(o.texto)}</span>
            </label>
          `).join('')}
        </div>
      </div>
    `).join('');
  }

  function marcarResposta(perguntaId, opcaoId, marcado) {
    if (!respostasAtuais[perguntaId]) respostasAtuais[perguntaId] = [];
    if (marcado) {
      respostasAtuais[perguntaId].push(opcaoId);
    } else {
      respostasAtuais[perguntaId] = respostasAtuais[perguntaId].filter(id => id !== opcaoId);
    }
  }

  function iniciarTimer() {
    atualizarTimer();
    timerInterval = setInterval(atualizarTimer, 1000);
  }

  function atualizarTimer() {
    const restanteMs = fimPrazo - Date.now();
    if (restanteMs <= 0) {
      clearInterval(timerInterval);
      document.getElementById('exame-timer').textContent = '00:00';
      confirmarFinalizarExame(); // tempo esgotado: finaliza automaticamente
      return;
    }
    const min = Math.floor(restanteMs / 60000);
    const seg = Math.floor((restanteMs % 60000) / 1000);
    document.getElementById('exame-timer').textContent = `${String(min).padStart(2, '0')}:${String(seg).padStart(2, '0')}`;
  }

  function finalizarExame() {
    const totalPerguntas = perguntasAtuais.length;
    const respondidas = Object.values(respostasAtuais).filter(r => r.length > 0).length;
    const faltam = totalPerguntas - respondidas;

    document.getElementById('confirmar-exame-texto').textContent = faltam > 0
      ? `Ainda faltam ${faltam} pergunta(s). Responda todas antes de finalizar.`
      : 'Tem certeza que deseja finalizar? Essa ação não pode ser desfeita.';
    if (faltam > 0) return;
    document.getElementById('modal-confirmar-exame').classList.remove('hidden');
  }

  async function confirmarFinalizarExame() {
    document.getElementById('modal-confirmar-exame').classList.add('hidden');
    clearInterval(timerInterval);

    try {
      const resultado = await apiPost(BASE + '/api/aluno/exame/' + tentativaAtual + '/finalizar', { respostas: respostasAtuais });
      resultadoPendente = resultado;
      document.getElementById('exame-prova').classList.add('hidden');

      if (resultado.pesquisa_pendente) {
        await abrirPesquisaExame();
      } else {
        exibirResultadoExame(resultado);
      }
    } catch (e) {
      alert(e.message || 'Erro ao finalizar exame.');
    }
  }

  async function abrirPesquisaExame() {
    try {
      const status = await apiFetch(BASE + '/api/aluno/exame-pesquisa?tentativa_id=' + tentativaAtual);
      if (status.respondida || !status.aplicavel) {
        resultadoPendente = await apiFetch(BASE + '/api/aluno/exame/' + tentativaAtual + '/resultado');
        exibirResultadoExame(resultadoPendente);
        return;
      }
      respostasPesquisaExame = {};
      const container = document.getElementById('exame-pesquisa-perguntas');
      container.innerHTML = status.perguntas.map(p => `
        <div>
          <p class="text-sm font-medium text-gray-700 mb-2">${esc(p.texto)}</p>
          <div class="flex gap-2">
            ${[1,2,3,4,5].map(n => `
              <button type="button" onclick="marcarNotaPesquisaExame(${p.id}, ${n}, this)" class="nota-pesquisa-exame-${p.id} w-10 h-10 rounded-full border border-gray-300 text-sm font-bold text-gray-600 hover:border-primary">${n}</button>
            `).join('')}
          </div>
        </div>
      `).join('');
      document.getElementById('exame-pesquisa').classList.remove('hidden');
    } catch (e) {
      // Se a checagem da pesquisa falhar por qualquer motivo, não trava o
      // aluno sem ver o resultado — segue direto pra exibição.
      document.getElementById('exame-pesquisa').classList.remove('hidden');
      document.getElementById('exame-pesquisa-erro').textContent = 'Não foi possível carregar a pesquisa. Recarregue a página para tentar novamente.';
      document.getElementById('exame-pesquisa-erro').classList.remove('hidden');
    }
  }

  function marcarNotaPesquisaExame(perguntaId, nota, btn) {
    respostasPesquisaExame[perguntaId] = nota;
    document.querySelectorAll('.nota-pesquisa-exame-' + perguntaId).forEach(b => {
      b.classList.remove('bg-primary', 'text-white', 'border-primary');
    });
    btn.classList.add('bg-primary', 'text-white', 'border-primary');
  }

  async function enviarPesquisaExame() {
    const err = document.getElementById('exame-pesquisa-erro');
    err.classList.add('hidden');
    try {
      await apiPost(BASE + '/api/aluno/exame-pesquisa', {
        tentativa_id: tentativaAtual,
        respostas: respostasPesquisaExame,
      });
      document.getElementById('exame-pesquisa').classList.add('hidden');
      resultadoPendente = await apiFetch(BASE + '/api/aluno/exame/' + tentativaAtual + '/resultado');
      exibirResultadoExame(resultadoPendente);
    } catch (e) {
      err.textContent = e.message || 'Responda todas as perguntas antes de continuar.';
      err.classList.remove('hidden');
    }
  }

  function exibirResultadoExame(resultado) {
    if (resultado.pesquisa_pendente) { abrirPesquisaExame(); return; }
    document.getElementById('exame-resultado').classList.remove('hidden');

    const aprovado = resultado.resultado === 'aprovado';
    document.getElementById('resultado-icone').className = `w-16 h-16 rounded-full mx-auto mb-4 flex items-center justify-center ${aprovado ? 'bg-green-100 text-green-600' : 'bg-red-100 text-red-600'}`;
    document.getElementById('resultado-icone').innerHTML = aprovado
      ? '<svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>'
      : '<svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>';

    document.getElementById('resultado-titulo').textContent = aprovado ? 'Aprovado!' : 'Reprovado';
    document.getElementById('resultado-titulo').className = `text-xl font-bold mb-2 ${aprovado ? 'text-green-700' : 'text-red-700'}`;
    document.getElementById('resultado-detalhe').textContent =
      `Do total de ${resultado.total_questoes} questões, você acertou ${resultado.acertos}, errou ${resultado.erros}, não respondeu ${resultado.nao_respondidas} (${resultado.percentual}% de acerto).`;

    const retakeEl = document.getElementById('resultado-retake');
    retakeEl.textContent = '';
    if (!aprovado && resultado.exame_tipo === 'AVALIACAO') retakeEl.textContent = resultado.certificado_tipo === 'participacao' ? 'Seu certificado de participação está disponível.' : 'Você não tem direito ao certificado.';
    if (!aprovado && resultado.exame_tipo !== 'AVALIACAO') {
      if (resultado.prazo_retake_ate) {
        const data = new Date(resultado.prazo_retake_ate.replace(' ', 'T'));
        retakeEl.textContent = `Você pode refazer este exame gratuitamente até ${data.toLocaleDateString('pt-BR')}.`;
      } else {
        retakeEl.textContent = 'Você já utilizou sua tentativa gratuita de refazer este exame. Para tentar novamente, é necessário adquirir o produto novamente.';
      }
    }

    const certLink = document.getElementById('resultado-certificado-link');
    if (resultado.codigo_certificado) {
      certLink.href = resultado.modelo ? BASE + '/certificado-produto?curso=' + cursoId + '&parte=' + (resultado.exame_tipo === 'AVALIACAO' ? 'avaliacao' : 'exame') : BASE + '/validar-certificado?codigo=' + encodeURIComponent(resultado.codigo_certificado);
      certLink.classList.remove('hidden');
    }
  }

  function esc(s) {
    if (!s) return '';
    return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
  }
</script>

<?php require __DIR__ . '/layout/footer.php'; ?>
