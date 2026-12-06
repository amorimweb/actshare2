<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
requireAdmin(); $db = getDB();
if ($_SERVER['REQUEST_METHOD'] === 'GET') jsonOk($db->query('SELECT q.*, (SELECT COUNT(*) FROM perguntas p WHERE p.quiz_id = q.id) total_perguntas FROM quizzes q ORDER BY q.nome')->fetchAll());
$body = json_decode(file_get_contents('php://input'), true) ?? [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nome = trim($body['nome'] ?? ''); if (!$nome) jsonError('Informe o nome do quiz.', 400);
    $s = $db->prepare('INSERT INTO quizzes (nome, descricao_interna) VALUES (?, ?)'); $s->execute([$nome, $body['descricao_interna'] ?? null]);
    jsonOk(['id' => (int)$db->lastInsertId()], 201);
}
methodNotAllowed();
