<?php // Incluído nos formulários de criação e edição. $produtoPrefix identifica os campos. ?>
<section class="border rounded-xl p-4 space-y-4" data-produto-config="<?= $produtoPrefix ?>">
  <h3 class="font-bold text-gray-800">Modelo e componentes do produto</h3>

  <div class="border-2 border-primary/30 rounded-xl p-4 bg-primary/5 space-y-3">
    <div class="flex items-center justify-between flex-wrap gap-2">
      <h4 class="font-bold text-gray-800">🧩 Construtor de Produto</h4>
      <div class="flex gap-2 flex-wrap text-xs">
        <button type="button" onclick="pcAdicionarComponente('<?= $produtoPrefix ?>','treinamento')" class="bg-white border border-primary text-primary font-semibold px-3 py-1.5 rounded-lg hover:bg-primary hover:text-white transition-colors">+ Treinamento</button>
        <button type="button" onclick="pcAdicionarComponente('<?= $produtoPrefix ?>','exame')" class="bg-white border border-primary text-primary font-semibold px-3 py-1.5 rounded-lg hover:bg-primary hover:text-white transition-colors">+ Avaliação/Exame</button>
        <button type="button" onclick="pcAdicionarComponente('<?= $produtoPrefix ?>','pesquisa')" class="bg-white border border-primary text-primary font-semibold px-3 py-1.5 rounded-lg hover:bg-primary hover:text-white transition-colors">+ Pesquisa</button>
        <button type="button" onclick="pcAdicionarComponente('<?= $produtoPrefix ?>','certificado')" class="bg-white border border-primary text-primary font-semibold px-3 py-1.5 rounded-lg hover:bg-primary hover:text-white transition-colors">+ Certificado</button>
      </div>
    </div>
    <p class="text-xs text-gray-500">Arraste o <strong>⠿</strong> para reordenar ou mudar de nível. Componentes no <strong>mesmo nível</strong> podem ser feitos em qualquer ordem entre si; um nível só libera depois que todo o nível anterior for concluído. Pesquisa e Certificado sempre esperam o Treinamento/Exame "irmão" escolhido terminar, não importa o nível.</p>
    <p id="<?= $produtoPrefix ?>-pc-aviso" class="text-sm text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2 hidden"></p>
    <div id="<?= $produtoPrefix ?>-pc-niveis" class="space-y-3"></div>
    <button type="button" onclick="pcNovoNivel('<?= $produtoPrefix ?>')" class="text-xs text-primary font-semibold hover:underline">+ Novo nível</button>
    <div class="flex items-center justify-between border-t border-primary/20 pt-3">
      <button type="button" onclick="pcSalvarComponentes('<?= $produtoPrefix ?>')" class="bg-primary text-white text-xs font-bold px-4 py-2 rounded-lg hover:bg-blue-900">Salvar Componentes</button>
      <span id="<?= $produtoPrefix ?>-pc-status" class="text-xs text-emerald-700"></span>
    </div>
  </div>

  <details class="border rounded-xl p-3">
  <summary class="cursor-pointer text-sm font-semibold text-gray-500">Modelo antigo (compatibilidade — produtos já cadastrados antes do construtor)</summary>
  <div class="pt-3 space-y-4">
  <p class="text-sm text-gray-500">Escolha o modelo. Depois selecione as pesquisas e os certificados que já cadastrou nas bibliotecas.</p>
  <label class="block text-sm font-semibold">Tipo de produto
    <select id="<?= $produtoPrefix ?>-modelo" class="w-full border rounded-lg p-2 mt-1" onchange="atualizarModeloProduto('<?= $produtoPrefix ?>')">
      <option value="">Escolha o modelo antes de cadastrar o produto</option>
      <option value="0">Cadastro anterior — manter funcionamento atual</option>
      <option value="1">1 — Treinamento e quizzes</option>
      <option value="2">2 — Treinamento, quizzes e avaliação</option>
      <option value="3">3 — Somente avaliação</option>
      <option value="4">4 — Somente exame Exemplar Global</option>
      <option value="5">5 — Treinamento e exame Exemplar Global em paralelo</option>
    </select>
  </label>
  <p id="<?= $produtoPrefix ?>-fluxo" class="text-sm text-gray-600"></p>
  <div data-modelos="4,5"><label class="text-sm font-semibold">Tipo de exame EXGL</label><select id="<?= $produtoPrefix ?>-tipo_exgl" class="w-full border rounded-lg p-2"><option>QM</option><option>AU</option><option>EM</option><option>TL</option></select></div>
  <?php foreach ([
      'treinamento' => ['pesquisa_modelos' => '1,2,5', 'nome' => 'Treinamento e quizzes',     'cert' => 'participacao', 'cert_modelos' => '1,2,5', 'cert_nome' => 'Certificado de participação'],
      'avaliacao'   => ['pesquisa_modelos' => '3',     'nome' => 'Avaliação',                 'cert' => 'sucesso',      'cert_modelos' => '2,3',   'cert_nome' => 'Certificado de sucesso da avaliação'],
      'exame'       => ['pesquisa_modelos' => '4,5',   'nome' => 'Exame Exemplar Global',     'cert' => 'exgl',         'cert_modelos' => '4,5',   'cert_nome' => 'Certificado de sucesso EXGL'],
  ] as $parte => $cfg): ?>
    <div data-modelos="<?= $cfg['pesquisa_modelos'] ?>" class="space-y-2">
      <h4 class="font-semibold text-sm"><?= $cfg['nome'] ?></h4>
      <label class="block text-sm">Pesquisa de satisfação<select data-pesquisa="<?= $parte ?>" id="<?= $produtoPrefix ?>-pesquisa_<?= $parte ?>_id" class="w-full border rounded-lg p-2"></select></label>
      <label class="block text-xs text-gray-500">Descrição interna deste componente (somente admin)<textarea id="<?= $produtoPrefix ?>-descricao_<?= $parte ?>" rows="2" class="w-full border rounded-lg p-2"></textarea></label>
    </div>
    <?php if ($parte === 'avaliacao'): ?>
      <div data-modelos="2"><label class="block text-xs text-gray-500">Descrição interna da avaliação<textarea id="<?= $produtoPrefix ?>-descricao_avaliacao_modelo2" rows="2" class="w-full border rounded-lg p-2"></textarea></label><p class="text-sm text-gray-500">A avaliação usa a pesquisa respondida após o treinamento. Não há uma segunda pesquisa nesse modelo.</p></div>
    <?php endif; ?>
    <div data-modelos="<?= $cfg['cert_modelos'] ?>" class="space-y-2">
      <label class="block text-sm font-semibold"><?= $cfg['cert_nome'] ?><select data-certificado="<?= $cfg['cert'] ?>" id="<?= $produtoPrefix ?>-certificado_<?= $cfg['cert'] ?>_id" class="w-full border rounded-lg p-2 mt-1"></select></label>
      <label class="block text-xs text-gray-500">Descrição interna do certificado<textarea id="<?= $produtoPrefix ?>-descricao_certificado_<?= $cfg['cert'] ?>" rows="2" class="w-full border rounded-lg p-2"></textarea></label>
    </div>
  <?php endforeach; ?>
  <p class="text-xs text-gray-500">Sem pesquisa: essa etapa não será exigida. Certificado padrão: usa o modelo básico do sistema. As questões são configuradas depois, na página do produto.</p>
  <p class="text-sm">
    <a href="<?= BASE_PATH ?>/admin/satisfacao" target="_blank" class="text-primary">Biblioteca de pesquisas</a>
    (<a href="<?= BASE_PATH ?>/admin/satisfacao?novo=1" target="_blank" class="text-primary font-semibold">+ Nova</a>)
    · <a href="<?= BASE_PATH ?>/admin/certificado-templates" target="_blank" class="text-primary">Biblioteca de certificados</a>
    · <a href="<?= BASE_PATH ?>/admin/perguntas" target="_blank" class="text-primary">Biblioteca de quizzes</a>
    (<a href="<?= BASE_PATH ?>/admin/perguntas?novo=1" target="_blank" class="text-primary font-semibold">+ Nova</a>)
  </p>
  <p id="<?= $produtoPrefix ?>-config-erro" role="alert" class="text-red-600 text-sm"></p>
  </div>
  </details>
</section>
