<?php $pageTitle = 'Editar Curso — ActShare'; ?>
<?php require __DIR__ . '/../layout/admin-header.php'; ?>

<div class="mb-6">
  <a href="<?= BASE_PATH ?>/admin/cursos" class="text-sm text-primary hover:underline">← Voltar aos cursos</a>
</div>

<div id="curso-admin-loading" class="text-gray-400 py-12 text-center">Carregando...</div>

<div id="curso-admin-content" class="hidden space-y-8">
  <!-- Info do curso -->
  <div class="bg-white rounded-xl border border-gray-200 p-6">
    <div class="flex items-center justify-between mb-4">
      <h1 id="ca-titulo" class="text-xl font-bold text-gray-800"></h1>
      <div class="flex gap-2">
        <a href="<?= BASE_PATH ?>/admin/pedidos?curso_id=<?= (int)($_GET['id'] ?? 0) ?>" class="text-sm border border-gray-300 text-gray-700 px-3 py-1.5 rounded-lg hover:bg-gray-50" title="Cria um pedido manual (fora da loja) já com este curso selecionado — uso típico para contratos B2B negociados diretamente com uma empresa.">+ Pedido Manual (B2B)</a>
        <button onclick="editarCursoInfo()" class="text-sm border border-gray-300 text-gray-700 px-3 py-1.5 rounded-lg hover:bg-gray-50">Editar</button>
        <button onclick="excluirCurso()" class="text-sm bg-red-50 border border-red-200 text-red-600 px-3 py-1.5 rounded-lg hover:bg-red-100">Excluir</button>
      </div>
    </div>
    <p id="ca-descricao" class="text-gray-500 text-sm"></p>
  </div>

  <!-- Exame Exemplar Global (QM/AU/TL) -->
  <div class="bg-white rounded-xl border border-gray-200 p-6">
    <div class="flex items-center justify-between mb-4">
      <div>
        <h2 class="font-semibold text-gray-700">Exame Exemplar Global</h2>
        <p class="text-xs text-gray-400 mt-0.5">Ative os tipos de exame vendidos junto com este treinamento e defina o preço de cada um.</p>
      </div>
      <button onclick="salvarExamesCurso()" class="text-sm bg-primary text-white px-3 py-1.5 rounded-lg hover:bg-blue-900">Salvar Exames</button>
    </div>
    <div id="exames-curso-list" class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4"></div>
  </div>

  <!-- Modal Banco de Questões do Exame -->
  <div id="modal-exame-perguntas" class="hidden fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
    <div class="bg-white rounded-2xl w-full max-w-2xl p-6 max-h-[90vh] overflow-y-auto">
      <div class="flex items-center justify-between mb-4">
        <h2 id="exame-perguntas-titulo" class="text-lg font-bold text-gray-800">Banco de Questões</h2>
        <button onclick="document.getElementById('modal-exame-perguntas').classList.add('hidden')" class="text-gray-400 hover:text-gray-600">✕</button>
      </div>

      <div class="border border-gray-200 rounded-xl p-4 mb-5">
        <h3 class="text-xs font-bold text-gray-500 uppercase mb-2">Assuntos</h3>
        <p class="text-[10px] text-slate-400 mb-2">Agrupa as perguntas (não aparece pro aluno) — ajuda a montar a prova escolhendo quantas perguntas de cada assunto entram.</p>
        <div id="exame-assuntos-lista" class="flex flex-wrap gap-1.5 mb-2"></div>
        <form id="exame-novo-assunto-form" class="flex gap-2">
          <input type="text" id="exame-assunto-nome" required placeholder="Nome do assunto..." class="flex-1 border border-gray-300 rounded-lg px-3 py-1.5 text-xs">
          <button type="submit" class="text-xs bg-gray-100 text-gray-700 font-semibold px-3 py-1.5 rounded-lg hover:bg-gray-200">+ Assunto</button>
        </form>
      </div>

      <details class="border rounded-lg p-3 mb-4"><summary class="font-semibold text-sm cursor-pointer">Montar prova: quantidade de perguntas por assunto</summary><p class="text-xs text-gray-500 my-2">Informe quantas perguntas sortear de cada assunto. Zero deixa o assunto fora da prova. Sem seleção, será usada a quantidade total configurada.</p><div id="exame-assuntos-config"></div><button type="button" onclick="salvarPlanoAssuntos()" class="text-primary font-semibold text-sm">Salvar seleção de assuntos</button></details>
      <form id="exame-nova-pergunta-form" class="space-y-3 border border-gray-200 rounded-xl p-4 mb-5">
        <h3 class="text-xs font-bold text-gray-500 uppercase">Nova Pergunta</h3>
        <textarea data-rich-text id="exame-pergunta-texto" required rows="2" placeholder="Texto da pergunta..." class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"></textarea>
        <select id="exame-pergunta-assunto" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white">
          <option value="">Sem assunto</option>
        </select>
        <textarea data-rich-text id="exame-pergunta-justificativa" rows="2" placeholder="Justificativa (opcional)..." class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"></textarea>

        <div id="exame-alternativas-container" class="space-y-2"></div>
        <button type="button" onclick="adicionarAlternativaExame()" class="text-xs text-primary font-semibold hover:underline">+ Adicionar alternativa</button>

        <div id="exame-pergunta-erro" class="hidden bg-red-50 border border-red-200 text-red-700 text-xs rounded-lg px-3 py-2"></div>
        <button type="submit" class="w-full bg-primary text-white text-sm font-medium py-2 rounded-lg">Adicionar Pergunta</button>
      </form>

      <p id="exame-pergunta-status" role="status" class="text-sm text-emerald-700"></p>
      <button type="button" onclick="document.getElementById('modal-exame-perguntas').classList.add('hidden')" class="border rounded-lg px-4 py-2 mb-3">Concluir e fechar</button>
      <div id="exame-perguntas-lista" class="space-y-2"></div>
    </div>
  </div>
  <script>
    document.addEventListener('DOMContentLoaded', () => {
      adicionarAlternativaExame();
      adicionarAlternativaExame();
    });
  </script>

  <!-- Módulos e aulas -->
  <div class="bg-white rounded-xl border border-gray-200 p-6">
    <div class="flex items-center justify-between mb-5">
      <h2 class="font-semibold text-gray-700">Módulos</h2>
      <button onclick="abrirModalModulo()" class="text-sm bg-primary text-white px-3 py-1.5 rounded-lg hover:bg-blue-900">+ Módulo</button>
    </div>
    <div id="modulos-admin-list" class="space-y-4"></div>
  </div>
</div>

<!-- Modal módulo -->
<div id="modal-modulo" class="hidden fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
  <div class="bg-white rounded-2xl w-full max-w-md p-6">
    <h2 id="mod-modal-titulo" class="text-lg font-bold text-gray-800 mb-4">Novo Módulo</h2>
    <form id="form-modulo" class="space-y-4">
      <input type="hidden" id="mod-id">
      <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Título *</label>
        <input type="text" id="mod-titulo" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary">
      </div>
      <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Ordem</label>
        <input type="number" id="mod-ordem" value="0" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary">
      </div>
      <div class="flex gap-3">
        <button type="submit" class="flex-1 bg-primary text-white font-medium py-2.5 rounded-lg">Salvar</button>
        <button type="button" onclick="fecharModalModulo()" class="px-4 py-2.5 border border-gray-300 text-gray-700 rounded-lg">Cancelar</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal aula -->
<div id="modal-aula" class="hidden fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
  <div class="bg-white rounded-2xl w-full max-w-md p-6 max-h-[90vh] overflow-y-auto">
    <h2 id="aula-modal-titulo" class="text-lg font-bold text-gray-800 mb-4">Nova Aula</h2>
    <form id="form-aula" class="space-y-4">
      <input type="hidden" id="aula-id">
      <input type="hidden" id="aula-modulo-id">
      
      <div>
        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Título *</label>
        <input type="text" id="aula-titulo" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary">
      </div>

      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Tipo de Conteúdo</label>
          <select id="aula-tipo" onchange="toggleCamposTipoAula()" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-primary">
            <option value="video">Vídeo Aula</option>
            <option value="texto">Texto / Leitura</option>
            <option value="pdf">Material PDF</option>
            <option value="quiz">Quizz / Teste</option>
          </select>
        </div>
        <div>
          <label class="block text-xs font-bold text-gray-500 uppercase mb-1">É Exame Final?</label>
          <select id="aula-e-prova" onchange="toggleCamposTipoAula()" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-primary">
            <option value="0">Não</option>
            <option value="1">Sim</option>
          </select>
        </div>
      </div>

      <div id="campo-url-bloco">
        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">URL do Vídeo / Link Documento</label>
        <input type="url" id="aula-url" placeholder="Link do JW Player, YouTube, Vimeo..." class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary">
        <p class="text-[11px] text-gray-400 mt-1">Cole só o link (não o código &lt;script&gt; ou &lt;iframe&gt; inteiro). No JW Player, use o link que termina em <code class="bg-gray-100 px-1 rounded">.html</code>.</p>
      </div>

      <div>
        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Descrição / Instruções</label>
        <textarea id="aula-descricao" rows="2" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary"></textarea>
      </div>

      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Ordem</label>
          <input type="number" id="aula-ordem" value="0" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary">
        </div>
        <div>
          <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Duração (min)</label>
          <input type="number" id="aula-duracao" value="0" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary">
        </div>
      </div>

      <label class="flex items-center gap-2 text-xs font-semibold text-gray-700 bg-slate-50 border border-slate-200 rounded-lg px-3 py-2">
        <input type="checkbox" id="aula-publica" class="rounded accent-primary">
        Aula Livre — pode ser assistida por qualquer pessoa, sem matrícula no curso
      </label>

      <div id="bloco-materiais" class="hidden bg-slate-50 border border-slate-200 rounded-lg p-3 space-y-2">
        <h4 class="font-bold text-xs text-slate-700">Materiais para Download (até 5MB cada)</h4>
        <div id="materiais-lista" class="space-y-1 text-xs"></div>
        <input type="file" id="material-arquivo" class="w-full text-xs border border-gray-300 rounded-lg px-2 py-1.5 bg-white">
        <button type="button" onclick="enviarMaterialAula()" class="text-xs bg-slate-700 text-white px-3 py-1.5 rounded-lg hover:bg-slate-800">+ Adicionar Material</button>
        <div id="material-erro" class="hidden text-red-600 text-[11px]"></div>
      </div>

      <!-- Configurações de Quizz e Avaliação -->
      <div id="bloco-quiz-config" class="hidden bg-slate-50 border border-slate-200 rounded-lg p-3 space-y-3">
        <label class="block text-sm">Quiz da biblioteca<select id="aula-quiz-biblioteca" class="w-full border rounded p-2"><option value="">Questões cadastradas diretamente nesta aula</option></select></label><p class="text-xs text-gray-500">Crie o quiz separadamente no Banco de Questões e escolha aqui onde ele será usado.</p>
        <h4 class="font-bold text-xs text-slate-700">Parâmetros do Questionário</h4>
        
        <div>
          <label class="block text-[10px] font-bold text-gray-500 uppercase mb-0.5">Perguntas a sortear no pool</label>
          <input type="number" id="aula-quizz-qtd-perguntas" min="1" value="1" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary">
        </div>

        <div id="bloco-prova-exclusivo" class="hidden space-y-3">
          <label class="flex items-center gap-1.5 text-xs text-gray-700 font-semibold mt-1">
            <input type="checkbox" id="aula-exemplar-global" class="rounded accent-primary"> Exemplar Global
          </label>
          
          <div class="grid grid-cols-2 gap-2">
            <div>
              <label class="block text-[10px] font-bold text-gray-500 uppercase mb-0.5">Nota de Corte</label>
              <select id="aula-nota-corte-tipo" class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-xs bg-white">
                <option value="percentual">Percentual (%)</option>
                <option value="questoes">Qtd Questões</option>
              </select>
            </div>
            <div>
              <label class="block text-[10px] font-bold text-gray-500 uppercase mb-0.5">Valor Nota</label>
              <input type="number" id="aula-nota-corte-valor" min="1" value="70" class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-xs">
            </div>
          </div>

          <div class="grid grid-cols-2 gap-2">
            <div>
              <label class="block text-[10px] font-bold text-gray-500 uppercase mb-0.5">Tempo Limite (min)</label>
              <input type="number" id="aula-tempo-limite" min="0" value="0" class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-xs" title="0 para ilimitado">
            </div>
            <div class="flex items-center">
              <label class="flex items-center gap-1.5 text-[11px] text-gray-700 font-semibold mt-4">
                <input type="checkbox" id="aula-bloquear-proctoring" class="rounded accent-primary"> Proctoring (Anti-cheat)
              </label>
            </div>
          </div>
        </div>
      </div>

      <div class="flex gap-3 pt-2">
        <button type="submit" class="flex-1 bg-primary text-white font-medium py-2.5 rounded-lg">Salvar</button>
        <button type="button" onclick="fecharModalAula()" class="px-4 py-2.5 border border-gray-300 text-gray-700 rounded-lg">Cancelar</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Editar Informações do Curso -->
<div id="modal-editar-curso" class="hidden fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
  <div class="bg-white rounded-2xl w-full max-w-lg p-6 max-h-[90vh] overflow-y-auto">
    <h2 class="text-lg font-bold text-gray-800 mb-5">Editar Informações do Curso</h2>
    <form id="form-editar-curso" class="space-y-4">
      <div id="ec-dados" class="space-y-4">

      <div class="grid grid-cols-3 gap-3">
        <div class="col-span-2">
          <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Título do Curso (Loja) *</label>
          <input type="text" id="ec-titulo" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary">
        </div>
        <div>
          <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Código *</label>
          <input type="text" id="ec-codigo" required maxlength="10" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary uppercase">
        </div>
      </div>

      <div class="grid grid-cols-3 gap-3">
        <div class="col-span-2">
          <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Nome do Produto para o Certificado</label>
          <input type="text" id="ec-nome-certificado" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary">
        </div>
        <div>
          <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Prazo de Término do Produto (Dias)</label>
          <input type="number" id="ec-prazo-acesso" min="0" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary">
        </div>
      </div>

      <div>
        <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Descrição</label>
        <textarea data-rich-text data-rich-color="#27A89E" id="ec-descricao" rows="2" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary"></textarea>
      </div>

      <div class="grid grid-cols-2 gap-3">
        <div id="ec-campo-carga">
          <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Carga Horária (h)</label>
          <input type="number" id="ec-carga" min="0" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary">
        </div>
        <div>
          <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Preço (R$) - se vazio/zero = Livre (Gratuito)</label>
          <input type="number" id="ec-preco" min="0" step="0.01" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary">
        </div>
      </div>

      <div class="grid grid-cols-3 gap-3">
        <div class="col-span-2">
          <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Frase do Desconto PIX</label>
          <input type="text" id="ec-frase-pix" maxlength="250" placeholder="Ex.: 5% de desconto pagando no PIX" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary">
        </div>
        <div>
          <label class="block text-xs font-bold text-gray-700 uppercase mb-1">% Desconto PIX</label>
          <input type="number" id="ec-percentual-pix" min="0" max="100" step="0.01" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary">
        </div>
      </div>

      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Categoria/Menu</label>
          <select id="ec-categoria" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-primary">
            <option value="">Sem categoria</option>
          </select>
        </div>
        <div>
          <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Instrutor</label>
          <select id="ec-instrutor" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-primary">
            <option value="">ActShare</option>
          </select>
        </div>
      </div>

      <div>
        <label class="block text-xs font-bold text-gray-700 uppercase mb-1">URL da Imagem de Capa (Thumbnail)</label>
        <input type="text" id="ec-thumb" data-course-image class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary">
      </div>

      <div class="grid grid-cols-2 gap-3 bg-slate-50 border border-slate-100 p-3 rounded-lg">
        <label class="flex items-center gap-2 text-xs font-semibold text-gray-750">
          <input type="checkbox" id="ec-ativo" class="rounded accent-primary"> Ativo
        </label>
        <label class="flex items-center gap-2 text-xs font-semibold text-gray-750">
          <input type="checkbox" id="ec-publico" class="rounded accent-primary"> Disponível na Loja
        </label>
        <label class="flex items-center gap-2 text-xs font-semibold text-gray-750" title="Mostra um botão (+) ao lado do nome do instrutor na página do curso, que abre o currículo dele.">
          <input type="checkbox" id="ec-exibir-instrutor" class="rounded accent-primary"> Exibir Instrutor
        </label>
      </div>

      <div>
        <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Pré-requisitos (cursos que precisam ser concluídos antes deste)</label>
        <select id="ec-prerequisitos" multiple size="4" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-primary"></select>
        <p class="text-[10px] text-slate-400 mt-0.5">Ctrl/Cmd + clique para selecionar mais de um.</p>
      </div>

      <div class="border-t border-slate-100 pt-4">
        <h3 class="text-xs font-bold text-gray-700 uppercase mb-2">Descrição da página do curso (loja)</h3>
        <p class="text-[10px] text-slate-400 mb-3">Cada caixa tem um toggle "Visível" — controla se aquele bloco aparece na página pública do curso.</p>

        <div class="space-y-3">
          <div>
            <div class="flex items-center justify-between mb-1">
              <label class="text-xs font-bold text-gray-700 uppercase">Vídeo Explicativo (URL embed)</label>
              <label class="flex items-center gap-1.5 text-[10px] font-semibold text-gray-600"><input type="checkbox" id="ec-vis-video" class="rounded accent-primary"> Visível</label>
            </div>
            <input type="url" id="ec-video-explicativo" placeholder="https://..." class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary">
          </div>

          <div>
            <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Diferencial do Treinamento</label>
            <label class="flex items-center gap-1.5 text-[10px] font-semibold text-gray-600 mb-1"><input type="checkbox" id="ec-vis-diferencial" class="rounded accent-primary"> Visível</label>
            <textarea data-rich-text id="ec-diferencial" rows="2" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary"></textarea>
          </div>

          <div>
            <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Conteúdo Programático</label>
            <label class="flex items-center gap-1.5 text-[10px] font-semibold text-gray-600 mb-1"><input type="checkbox" id="ec-vis-conteudo" class="rounded accent-primary"> Visível</label>
            <textarea data-rich-text id="ec-conteudo" rows="2" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary"></textarea>
          </div>

          <div>
            <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Público Alvo</label>
            <label class="flex items-center gap-1.5 text-[10px] font-semibold text-gray-600 mb-1"><input type="checkbox" id="ec-vis-publico-alvo" class="rounded accent-primary"> Visível</label>
            <textarea data-rich-text id="ec-publico-alvo" rows="2" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary"></textarea>
          </div>

          <div>
            <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Demais Condições (material, certificados etc.)</label>
            <label class="flex items-center gap-1.5 text-[10px] font-semibold text-gray-600 mb-1"><input type="checkbox" id="ec-vis-condicoes" class="rounded accent-primary"> Visível</label>
            <textarea data-rich-text id="ec-condicoes" rows="2" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary"></textarea>
          </div>

          <div class="grid grid-cols-2 gap-3 bg-slate-50 border border-slate-100 p-3 rounded-lg">
            <label class="flex items-center gap-2 text-[11px] font-semibold text-gray-700"><input type="checkbox" id="ec-vis-nome" class="rounded accent-primary"> Nome do curso visível</label>
            <label class="flex items-center gap-2 text-[11px] font-semibold text-gray-700"><input type="checkbox" id="ec-vis-breve-descricao" class="rounded accent-primary"> Breve descrição visível</label>
            <label class="flex items-center gap-2 text-[11px] font-semibold text-gray-700"><input type="checkbox" id="ec-vis-carga-horaria" class="rounded accent-primary"> Carga horária visível</label>
            <label class="flex items-center gap-2 text-[11px] font-semibold text-gray-700"><input type="checkbox" id="ec-vis-valor" class="rounded accent-primary"> Valor visível</label>
            <label class="flex items-center gap-2 text-[11px] font-semibold text-gray-700"><input type="checkbox" id="ec-vis-descricao" class="rounded accent-primary"> Descrição visível</label>
          </div>
        </div>
      </div>
      </div>

      <?php $produtoPrefix = 'ec'; require __DIR__ . '/produto-config.php'; ?>

      <div id="ec-form-erro" class="hidden bg-red-50 border border-red-200 text-red-700 text-sm rounded-lg px-4 py-2"></div>

      <div class="flex gap-3 pt-2">
        <button type="submit" id="btn-salvar-ec" class="flex-1 bg-primary text-white font-medium py-2.5 rounded-lg">Salvar Alterações</button>
        <button type="button" onclick="fecharModalEditarCurso()" class="px-4 py-2.5 border border-gray-300 text-gray-700 rounded-lg">Cancelar</button>
      </div>
    </form>
  </div>
</div>

<script src="<?= BASE_PATH ?>/assets/js/produto-admin.js?v=3"></script>
<script src="<?= BASE_PATH ?>/assets/js/admin.js?v=21"></script>
<script>
  const cursoAdminId = <?= (int)($_GET['id'] ?? 0) ?>;
  document.addEventListener('DOMContentLoaded', () => carregarCursoAdmin(cursoAdminId));
  
  function toggleCamposTipoAula() {
    const tipo = document.getElementById('aula-tipo').value;
    const eProva = document.getElementById('aula-e-prova').value === '1';
    const blocoConfig = document.getElementById('bloco-quiz-config');
    const blocoProva = document.getElementById('bloco-prova-exclusivo');
    const blocoUrl = document.getElementById('campo-url-bloco');

    if (tipo === 'quiz' || eProva) {
      blocoConfig.classList.remove('hidden');
      if (eProva) {
        blocoProva.classList.remove('hidden');
        document.getElementById('aula-tipo').value = 'quiz'; // Força tipo quiz se for prova
      } else {
        blocoProva.classList.add('hidden');
      }
      blocoUrl.classList.add('hidden');
    } else {
      blocoConfig.classList.add('hidden');
      blocoUrl.classList.remove('hidden');
    }
  }
</script>

    </div></main></div></body></html>
