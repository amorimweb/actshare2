<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';

requireAdmin();
$id = (int)($GLOBALS['_ROUTE']['id'] ?? 0);
if (!$id) jsonError('ID inválido.', 400);

$db = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $db->prepare('SELECT * FROM certificado_templates WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $tpl = $stmt->fetch();
    if (!$tpl) jsonError('Template não encontrado.', 404);
    jsonOk($tpl);
}

if ($_SERVER['REQUEST_METHOD'] === 'PUT') {
    $stmt = $db->prepare('SELECT id FROM certificado_templates WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    if (!$stmt->fetch()) jsonError('Template não encontrado.', 404);

    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $nome = trim($body['nome'] ?? '');
    $layoutBase = in_array($body['layout_base'] ?? '', ['actshare', 'exgl'], true) ? $body['layout_base'] : 'actshare';
    $tipo = in_array($body['tipo'] ?? '', ['participacao', 'sucesso'], true) ? $body['tipo'] : 'participacao';
    $htmlTemplate = $body['html_template'] ?? '';
    $ativo = !empty($body['ativo']) ? 1 : 0;

    if (!$nome) jsonError('O nome do template é obrigatório.', 400);

    $stmt = $db->prepare('UPDATE certificado_templates SET nome=?, layout_base=?, tipo=?, html_template=?, ativo=? WHERE id=?');
    $stmt->execute([$nome, $layoutBase, $tipo, $htmlTemplate, $ativo, $id]);
    jsonOk(['success' => true]);
}

if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
    $stmt = $db->prepare('SELECT id FROM certificado_templates WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    if (!$stmt->fetch()) jsonError('Template não encontrado.', 404);

    // cursos/exames_curso que apontam pra este template ficam com
    // certificado_template_id = NULL (FK ON DELETE SET NULL).
    $db->prepare('DELETE FROM certificado_templates WHERE id = ?')->execute([$id]);
    jsonOk(['success' => true]);
}

methodNotAllowed();
