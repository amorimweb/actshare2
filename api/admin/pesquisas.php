<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';

requireAdmin();
$db = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $db->query('
        SELECT p.*, (SELECT COUNT(*) FROM pesquisa_perguntas pp WHERE pp.pesquisa_id = p.id) AS total_perguntas
        FROM pesquisas p ORDER BY p.id
    ');
    jsonOk($stmt->fetchAll());
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $nome = trim($body['nome'] ?? '');
    $aplicavelA = in_array($body['aplicavel_a'] ?? '', ['treinamento', 'avaliacao', 'exame_exgl'], true) ? $body['aplicavel_a'] : 'treinamento';
    if (!$nome) jsonError('O nome da pesquisa é obrigatório.', 400);

    $stmt = $db->prepare('INSERT INTO pesquisas (nome, aplicavel_a) VALUES (?, ?)');
    $stmt->execute([$nome, $aplicavelA]);
    jsonOk(['id' => (int)$db->lastInsertId(), 'nome' => $nome, 'aplicavel_a' => $aplicavelA], 201);
}

methodNotAllowed();
