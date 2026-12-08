<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/produtos.php';
$user = requireAuth(); $db = getDB();
$body = $_SERVER['REQUEST_METHOD'] === 'POST' ? (json_decode(file_get_contents('php://input'), true) ?? []) : $_GET;
$tentativaId = (int)($body['tentativa_id'] ?? 0); $exameId = (int)($body['exame_curso_id'] ?? 0);
$s = $db->prepare('SELECT et.*, ec.tipo exame_tipo, m.curso_id, m.produto_pai_id, m.aluno_id FROM exame_tentativas et JOIN exames_curso ec ON ec.id = et.exame_curso_id JOIN matriculas m ON m.id = et.matricula_id WHERE m.aluno_id = ? AND et.finalizado_em IS NOT NULL AND ((? > 0 AND et.id = ?) OR (? = 0 AND ec.id = ?)) ORDER BY et.id DESC LIMIT 1');
$s->execute([$user['id'], $tentativaId, $tentativaId, $tentativaId, $exameId]); $t = $s->fetch();
if (!$t) jsonError('Finalize sua avaliação ou exame antes da pesquisa.', 403);
$curso = produtoCurso($db, (int)$t['curso_id']);

require_once __DIR__ . '/../../includes/produto_componentes.php';
$produtoId = produtoRaizDaMatricula($t);
$usaComponentes = empty($curso['modelo_produto']) && produtoTemComponentes($db, $produtoId);

if ($usaComponentes) {
    $todos = produtoComponentes($db, $produtoId);
    $exameComponente = null;
    foreach ($todos as $c) if ($c['tipo'] === 'exame' && (int)$c['exame_id'] === (int)$t['exame_curso_id']) { $exameComponente = $c; break; }
    $pesquisaComponente = null;
    if ($exameComponente) foreach ($todos as $c) if ($c['tipo'] === 'pesquisa' && (int)($c['depende_de_componente_id'] ?? 0) === (int)$exameComponente['id']) { $pesquisaComponente = $c; break; }
    $pesquisaId = $pesquisaComponente['pesquisa_id'] ?? null;
    $contexto = $pesquisaComponente ? 'produto_componente:' . $pesquisaComponente['id'] : 'tentativa:' . $t['id'];
    $raiz = produtoComponenteMatricula($db, (int)$t['aluno_id'], $produtoId);
    $matriculaPesquisaId = $raiz ? (int)$raiz['id'] : (int)$t['matricula_id'];
} else {
    $parte = $t['exame_tipo'] === 'AVALIACAO' ? 'avaliacao' : 'exame';
    $pesquisaId = produtoPesquisaId($db, $curso, $parte); $contexto = 'tentativa:' . $t['id'];
    $matriculaPesquisaId = (int)$t['matricula_id'];
}

$s = $db->prepare('SELECT id, texto FROM pesquisa_perguntas WHERE pesquisa_id = ? ORDER BY id'); $s->execute([$pesquisaId ?? 0]); $perguntas = $s->fetchAll();
if ($_SERVER['REQUEST_METHOD'] === 'GET') jsonOk(['aplicavel' => (bool)$perguntas, 'respondida' => produtoPesquisaOk($db, $matriculaPesquisaId, $pesquisaId, $contexto), 'perguntas' => $perguntas, 'tentativa_id' => (int)$t['id']]);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') methodNotAllowed();
$respostas = $body['respostas'] ?? [];
foreach ($perguntas as $p) if ((int)($respostas[$p['id']] ?? 0) < 1 || (int)($respostas[$p['id']] ?? 0) > 5) jsonError('Responda todas as perguntas com uma nota de 1 a 5.', 400);
$db->beginTransaction();
try {
 $s = $db->prepare('INSERT INTO pesquisa_respostas (matricula_id, pergunta_id, nota, contexto) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE nota = VALUES(nota)');
 foreach ($perguntas as $p) $s->execute([$matriculaPesquisaId, $p['id'], (int)$respostas[$p['id']], $contexto]);
 if (!empty($curso['modelo_produto'])) produtoRecalcular($db, $curso, ['id' => $t['matricula_id']]);
 elseif ($usaComponentes) produtoComponentesRecalcular($db, $produtoId, (int)$t['aluno_id']);
 $db->commit();
} catch (Throwable $e) { $db->rollBack(); jsonError('Não foi possível salvar a pesquisa.', 500); }
jsonOk(['success' => true, 'resultado' => $usaComponentes ? produtoComponenteResultadoTentativa($db, $t, $produtoId, (int)$t['aluno_id']) : produtoResultadoTentativa($db, $t, $curso)]);
