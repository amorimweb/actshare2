<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') methodNotAllowed();

$user = requireAuth();
$db   = getDB();

// Matrículas com produto_pai_id são acesso secundário a um componente
// reaproveitado (Construtor de Produto) — não aparecem como produto próprio
// no painel, só o Produto comprado em si (ver includes/produto_componentes.php).
$stmt = $db->prepare('
    SELECT m.*, c.modelo_produto, c.titulo AS curso_titulo, c.thumb_url, c.carga_horaria_horas, i.nome AS instrutor_nome,
        EXISTS(SELECT 1 FROM produto_componentes pc WHERE pc.curso_id = c.id) AS tem_componentes
    FROM matriculas m
    JOIN cursos c ON m.curso_id = c.id
    LEFT JOIN instrutores i ON c.instrutor_id = i.id
    WHERE m.aluno_id = ? AND m.produto_pai_id IS NULL AND (m.vagas_totais IS NULL OR m.participante = 1)
    ORDER BY m.created_at DESC
');
$stmt->execute([$user['id']]);
jsonOk($stmt->fetchAll());
