<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';

requireAdmin();
$id = (int)($GLOBALS['_ROUTE']['id'] ?? 0);
if (!$id) jsonError('ID inválido.', 400);

$db = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'PUT') {
    $stmt = $db->prepare('SELECT id FROM pesquisas WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    if (!$stmt->fetch()) jsonError('Pesquisa não encontrada.', 404);

    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $nome = trim($body['nome'] ?? '');
    if (!$nome) jsonError('O nome da pesquisa é obrigatório.', 400);

    // A Pesquisa Padrão (id=1) é sempre do Treinamento — não pode virar EXGL.
    if ($id === 1) {
        $db->prepare('UPDATE pesquisas SET nome = ? WHERE id = ?')->execute([$nome, $id]);
    } else {
        $aplicavelA = in_array($body['aplicavel_a'] ?? '', ['treinamento', 'avaliacao', 'exame_exgl'], true) ? $body['aplicavel_a'] : 'treinamento';
        $db->prepare('UPDATE pesquisas SET nome = ?, aplicavel_a = ? WHERE id = ?')->execute([$nome, $aplicavelA, $id]);
    }
    jsonOk(['success' => true]);
}

if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
    $stmt = $db->prepare('SELECT id FROM pesquisas WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    if (!$stmt->fetch()) jsonError('Pesquisa não encontrada.', 404);

    $total = (int)$db->query('SELECT COUNT(*) FROM pesquisas')->fetchColumn();
    if ($total <= 1) jsonError('É preciso manter pelo menos uma pesquisa cadastrada.', 400);

    // Apaga em cascata as perguntas e respostas dessa pesquisa (FK ON DELETE CASCADE).
    $db->prepare('DELETE FROM pesquisas WHERE id = ?')->execute([$id]);
    jsonOk(['success' => true]);
}

methodNotAllowed();
