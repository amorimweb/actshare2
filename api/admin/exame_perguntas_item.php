<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';

requireAdmin();
$id = (int)($GLOBALS['_ROUTE']['id'] ?? 0);
if (!$id) jsonError('ID inválido.', 400);

$db = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'PUT') {
    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $stmt = $db->prepare('SELECT exame_curso_id FROM exame_perguntas WHERE id = ?'); $stmt->execute([$id]); $exameId = $stmt->fetchColumn();
    if (!$exameId) jsonError('Pergunta não encontrada.', 404);
    $texto = trim($body['texto'] ?? ''); $opcoes = $body['opcoes'] ?? [];
    if (!$texto || count($opcoes) < 2 || count($opcoes) > 5) jsonError('Preencha a pergunta e entre duas e cinco alternativas.', 400);
    $assuntoId = (int)($body['assunto_id'] ?? 0) ?: null;
    if ($assuntoId) { $stmt = $db->prepare('SELECT 1 FROM exame_assuntos WHERE id = ? AND exame_curso_id = ?'); $stmt->execute([$assuntoId, $exameId]); if (!$stmt->fetchColumn()) jsonError('Assunto inválido.', 400); }
    $db->beginTransaction();
    try {
        $stmt = $db->prepare('UPDATE exame_perguntas SET texto = ?, justificativa = ?, assunto_id = ? WHERE id = ?'); $stmt->execute([$texto, $body['justificativa'] ?? null, $assuntoId, $id]);
        $db->prepare('DELETE FROM exame_opcoes WHERE pergunta_id = ?')->execute([$id]);
        $stmt = $db->prepare('INSERT INTO exame_opcoes (pergunta_id, texto, correta) VALUES (?, ?, ?)'); $correta = false;
        foreach ($opcoes as $o) { if (!trim($o['texto'] ?? '')) throw new InvalidArgumentException('Preencha todas as alternativas.'); $correta = $correta || !empty($o['correta']); $stmt->execute([$id, trim($o['texto']), !empty($o['correta']) ? 1 : 0]); }
        if (!$correta) throw new InvalidArgumentException('Marque uma alternativa correta.');
        $db->commit(); jsonOk(['success' => true]);
    } catch (Throwable $e) { $db->rollBack(); jsonError($e->getMessage(), 400); }
}
if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
    $stmt = $db->prepare('SELECT id FROM exame_perguntas WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    if (!$stmt->fetch()) jsonError('Pergunta não encontrada.', 404);

    $db->prepare('DELETE FROM exame_perguntas WHERE id = ?')->execute([$id]);
    jsonOk(['success' => true]);
}

methodNotAllowed();
