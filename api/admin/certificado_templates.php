<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';

requireAdmin();
$db = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $db->query('SELECT id, nome, layout_base, tipo, ativo, created_at, updated_at FROM certificado_templates ORDER BY nome');
    jsonOk($stmt->fetchAll());
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $nome = trim($body['nome'] ?? '');
    $layoutBase = in_array($body['layout_base'] ?? '', ['actshare', 'exgl'], true) ? $body['layout_base'] : 'actshare';
    $tipo = in_array($body['tipo'] ?? '', ['participacao', 'sucesso'], true) ? $body['tipo'] : 'participacao';
    $htmlTemplate = $body['html_template'] ?? '';
    $ativo = !empty($body['ativo']) ? 1 : 0;

    if (!$nome) jsonError('O nome do template é obrigatório.', 400);

    $stmt = $db->prepare('INSERT INTO certificado_templates (nome, layout_base, tipo, html_template, ativo) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$nome, $layoutBase, $tipo, $htmlTemplate, $ativo]);
    jsonOk(['id' => (int)$db->lastInsertId()], 201);
}

methodNotAllowed();
