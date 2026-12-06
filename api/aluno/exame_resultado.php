<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/produtos.php';
$user = requireAuth(); $db = getDB();
$s = $db->prepare('SELECT et.*, ec.tipo exame_tipo, m.curso_id FROM exame_tentativas et JOIN exames_curso ec ON ec.id = et.exame_curso_id JOIN matriculas m ON m.id = et.matricula_id WHERE et.id = ? AND m.aluno_id = ? AND et.finalizado_em IS NOT NULL');
$s->execute([(int)$GLOBALS['_ROUTE']['tentativa_id'], $user['id']]); $t = $s->fetch();
if (!$t) jsonError('Resultado não encontrado.', 404);
jsonOk(produtoResultadoTentativa($db, $t, produtoCurso($db, (int)$t['curso_id'])));
