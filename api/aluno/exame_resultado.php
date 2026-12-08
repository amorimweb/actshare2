<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/produtos.php';
$user = requireAuth(); $db = getDB();
$s = $db->prepare('SELECT et.*, ec.tipo exame_tipo, m.curso_id, m.produto_pai_id, m.aluno_id FROM exame_tentativas et JOIN exames_curso ec ON ec.id = et.exame_curso_id JOIN matriculas m ON m.id = et.matricula_id WHERE et.id = ? AND m.aluno_id = ? AND et.finalizado_em IS NOT NULL');
$s->execute([(int)$GLOBALS['_ROUTE']['tentativa_id'], $user['id']]); $t = $s->fetch();
if (!$t) jsonError('Resultado não encontrado.', 404);
$curso = produtoCurso($db, (int)$t['curso_id']);
if (empty($curso['modelo_produto'])) {
    require_once __DIR__ . '/../../includes/produto_componentes.php';
    $produtoId = produtoRaizDaMatricula($t);
    if (produtoTemComponentes($db, $produtoId)) jsonOk(produtoComponenteResultadoTentativa($db, $t, $produtoId, (int)$t['aluno_id']));
}
jsonOk(produtoResultadoTentativa($db, $t, $curso));
