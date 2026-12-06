<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';

requireAdmin();
$db = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $exameCursoId = isset($_GET['exame_curso_id']) ? (int)$_GET['exame_curso_id'] : 0;
    if (!$exameCursoId) jsonError('Informe exame_curso_id.', 400);

    $stmt = $db->prepare('
        SELECT ea.*, (SELECT COUNT(*) FROM exame_perguntas ep WHERE ep.assunto_id = ea.id) AS total_perguntas
        FROM exame_assuntos ea WHERE ea.exame_curso_id = ? ORDER BY ea.nome
    ');
    $stmt->execute([$exameCursoId]);
    jsonOk($stmt->fetchAll());
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $exameCursoId = (int)($body['exame_curso_id'] ?? 0);
    $nome = trim($body['nome'] ?? '');

    if (!$exameCursoId) jsonError('Informe exame_curso_id.', 400);
    if (!$nome) jsonError('O nome do assunto é obrigatório.', 400);

    $stmt = $db->prepare('INSERT INTO exame_assuntos (exame_curso_id, nome) VALUES (?, ?)');
    $stmt->execute([$exameCursoId, $nome]);
    jsonOk(['id' => (int)$db->lastInsertId(), 'nome' => $nome], 201);
}

methodNotAllowed();
