<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/produtos.php';
$user = requireAuth(); $db = getDB(); $id = (int)$GLOBALS['_ROUTE']['id'];
$s = $db->prepare('SELECT * FROM matriculas WHERE curso_id = ? AND aluno_id = ?'); $s->execute([$id, $user['id']]); $m = $s->fetch();
if (!$m) jsonError('Você não está matriculado neste produto.', 403);
produtoVerificarAcesso($db, $m);
$curso = produtoCurso($db, $id);
if (!empty($curso['modelo_produto'])) {
    $status = produtoStatus($db, $curso, $m);
    produtoRecalcular($db, $curso, $m);
    jsonOk(['curso' => produtoPublico($curso), 'matricula' => $m, 'status' => $status]);
}
require_once __DIR__ . '/../../includes/produto_componentes.php';
if (produtoTemComponentes($db, $id)) {
    $status = produtoComponentesRecalcular($db, $id, (int)$user['id']);
    jsonOk(['novo' => true, 'curso' => produtoPublico($curso), 'matricula' => $m, 'status' => $status]);
}
jsonOk(['legado' => true]);
