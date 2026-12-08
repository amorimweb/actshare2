<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/produtos.php';
$user = requireAuth(); $db = getDB(); $cursoId = (int)($_GET['curso'] ?? 0);
$alunoId = (int)($_GET['aluno_id'] ?? $user['id']);
if ($alunoId !== (int)$user['id'] && $user['role'] !== 'admin') {
    if ($user['role'] !== 'gestor') jsonError('Acesso negado.', 403);
    $context = getGestorContext($user, $db);
    $s = $db->prepare('SELECT 1 FROM membros_organizacao WHERE organizacao_id = ? AND usuario_id = ?'); $s->execute([$context['org_id'], $alunoId]);
    if (!$s->fetchColumn()) jsonError('Acesso negado.', 403);
}
$s = $db->prepare('SELECT m.*, u.nome aluno_nome FROM matriculas m JOIN usuarios u ON u.id = m.aluno_id WHERE m.curso_id = ? AND m.aluno_id = ?'); $s->execute([$cursoId, $alunoId]); $matricula = $s->fetch();
if (!$matricula) jsonError('Matrícula não encontrada.', 404);
if ($user['role'] === 'aluno') {
    $s = $db->prepare("SELECT 1 FROM membros_organizacao mo JOIN organizacoes o ON o.id = mo.organizacao_id WHERE mo.usuario_id = ? AND o.certificado_acesso = 'empresa'"); $s->execute([$alunoId]);
    if ($s->fetchColumn()) jsonError('O certificado está disponível para seu gestor.', 403);
}
$curso = produtoCurso($db, $cursoId);
require_once __DIR__ . '/../includes/produto_componentes.php';
if (empty($curso['modelo_produto']) && isset($_GET['componente_id']) && produtoTemComponentes($db, $cursoId)) {
    $componenteId = (int)$_GET['componente_id'];
    $cert = produtoComponenteCertificadoInfo($db, $cursoId, $alunoId, $componenteId);
    if (!$cert || !$cert['concluido']) jsonError('Este certificado ainda não está disponível. Conclua as etapas necessárias.', 403);
    $s = $db->prepare('SELECT html_template FROM certificado_templates WHERE id = ?'); $s->execute([$cert['certificado_template_id']]); $html = $s->fetchColumn();
    $codigo = strtoupper(($curso['codigo'] ?: 'CUR') . '-C' . $componenteId . '-' . $matricula['id']);
    $s = $db->prepare('SELECT nome FROM instrutores WHERE id = ?'); $s->execute([$curso['instrutor_id']]); $instrutor = $s->fetchColumn() ?: '';
    if (!$html) $html = '<div style="border:8px solid #15324e;padding:60px;text-align:center;font-family:Arial"><h1>Certificado</h1><p>Certificamos que</p><h2>{{nome_aluno}}</h2><p>concluiu {{curso_titulo}}, com carga horária de {{carga_horaria}} horas.</p><p>{{data_conclusao}}</p><p>{{instrutor_nome}}</p><p>Código de autenticidade: {{codigo_autenticidade}}</p></div>';
    $values = ['nome_aluno' => $matricula['aluno_nome'], 'curso_titulo' => $curso['nome_certificado'] ?: $curso['titulo'], 'carga_horaria' => $curso['carga_horaria_horas'], 'data_conclusao' => date('d/m/Y'), 'instrutor_nome' => $instrutor, 'codigo_autenticidade' => $codigo, 'tipo_certificado' => $cert['certificado_nome'] ?: 'Conclusão'];
    foreach ($values as $key => $value) $html = str_replace('{{' . $key . '}}', htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'), $html);
    $pageTitle = 'Certificado — ActShare'; require __DIR__ . '/layout/header.php';
    ?>
    <main class="max-w-6xl mx-auto px-4 py-8">
      <div class="certificado-acoes mb-5"><button onclick="document.getElementById('certificado-documento').contentWindow.print()" class="bg-primary text-white rounded-lg px-5 py-2">Imprimir / salvar em PDF</button> <a href="<?= BASE_PATH ?>/validar-certificado?codigo=<?= urlencode($codigo) ?>" class="text-primary">Validar autenticidade</a></div>
      <iframe id="certificado-documento" title="Certificado" sandbox="allow-same-origin allow-modals" srcdoc="<?= htmlspecialchars($html, ENT_QUOTES, 'UTF-8') ?>" style="width:100%;min-height:750px;border:0"></iframe>
    </main>
    <?php require __DIR__ . '/layout/footer.php'; exit; ?>
<?php }
if (empty($curso['modelo_produto'])) { header('Location: ' . BASE_PATH . '/certificado?curso=' . $cursoId); exit; }
$parte = $_GET['parte'] ?? 'treinamento';
$status = produtoStatus($db, $curso, $matricula); $cert = null;
foreach ($status['certificados'] as $item) if ($item['parte'] === $parte) $cert = $item;
if (!$cert) jsonError('Este certificado ainda não está disponível. Conclua as etapas necessárias.', 403);
$config = produtoConfig($curso);
$key = $parte === 'exame' ? 'exgl' : $cert['tipo'];
$templateId = $config['certificado_' . $key . '_id'] ?? null;
$s = $db->prepare('SELECT html_template FROM certificado_templates WHERE id = ?'); $s->execute([$templateId]); $html = $s->fetchColumn();
$codigo = strtoupper(($curso['codigo'] ?: 'CUR') . '-' . ($parte === 'treinamento' ? 'T-' . $matricula['id'] : ($parte === 'avaliacao' ? 'AVALIACAO' : $config['tipo_exgl']) . '-' . $cert['tentativa_id']));
$s = $db->prepare('SELECT nome FROM instrutores WHERE id = ?'); $s->execute([$curso['instrutor_id']]); $instrutor = $s->fetchColumn() ?: '';
if (!$html) $html = '<div style="border:8px solid #15324e;padding:60px;text-align:center;font-family:Arial"><h1>Certificado de {{tipo_certificado}}</h1><p>Certificamos que</p><h2>{{nome_aluno}}</h2><p>concluiu {{curso_titulo}}, com carga horária de {{carga_horaria}} horas.</p><p>{{data_conclusao}}</p><p>{{instrutor_nome}}</p><p>Código de autenticidade: {{codigo_autenticidade}}</p></div>';
$data = $matricula['data_conclusao'];
if (!empty($cert['tentativa_id'])) { $s = $db->prepare('SELECT finalizado_em FROM exame_tentativas WHERE id = ?'); $s->execute([$cert['tentativa_id']]); $data = $s->fetchColumn(); }
$values = ['nome_aluno' => $matricula['aluno_nome'], 'curso_titulo' => $curso['nome_certificado'] ?: $curso['titulo'], 'carga_horaria' => $curso['carga_horaria_horas'], 'data_conclusao' => date('d/m/Y', strtotime($data ?: 'now')), 'instrutor_nome' => $instrutor, 'codigo_autenticidade' => $codigo, 'tipo_certificado' => $cert['tipo'] === 'participacao' ? 'Participação' : 'Sucesso'];
foreach ($values as $key => $value) $html = str_replace('{{' . $key . '}}', htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'), $html);
$pageTitle = 'Certificado — ActShare'; require __DIR__ . '/layout/header.php';
?>
<main class="max-w-6xl mx-auto px-4 py-8">
  <div class="certificado-acoes mb-5"><button onclick="document.getElementById('certificado-documento').contentWindow.print()" class="bg-primary text-white rounded-lg px-5 py-2">Imprimir / salvar em PDF</button> <a href="<?= BASE_PATH ?>/validar-certificado?codigo=<?= urlencode($codigo) ?>" class="text-primary">Validar autenticidade</a></div>
  <iframe id="certificado-documento" title="Certificado" sandbox="allow-same-origin allow-modals" srcdoc="<?= htmlspecialchars($html, ENT_QUOTES, 'UTF-8') ?>" style="width:100%;min-height:750px;border:0"></iframe>
</main>
<?php require __DIR__ . '/layout/footer.php'; ?>
