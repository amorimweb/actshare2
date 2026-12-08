<?php
require_once __DIR__ . '/../../includes/produtos.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';

$user = requireAuth();
$exameCursoId = (int)($GLOBALS['_ROUTE']['exame_curso_id'] ?? 0);
if (!$exameCursoId) jsonError('Exame inválido.', 400);
if ($_SERVER['REQUEST_METHOD'] !== 'GET') methodNotAllowed();

$db = getDB();

$stmt = $db->prepare('SELECT * FROM exames_curso WHERE id = ? AND ativo = 1 LIMIT 1');
$stmt->execute([$exameCursoId]);
$exame = $stmt->fetch();
if (!$exame) jsonError('Exame não encontrado.', 404);

// Confirma que o aluno está matriculado no curso e optou por esse exame
$stmt = $db->prepare('SELECT * FROM matriculas WHERE aluno_id = ? AND curso_id = ? LIMIT 1');
$stmt->execute([$user['id'], $exame['curso_id']]);
$matricula = $stmt->fetch();
if (!$matricula) jsonError('Você não está matriculado neste treinamento.', 403);

$curso = produtoCurso($db, (int)$matricula['curso_id']);
produtoVerificarAcesso($db, $matricula);
if ((int)($curso['modelo_produto'] ?? 0) === 2 && !produtoTreinamentoStatus($db, $curso, (int)$matricula['id'])['concluido']) jsonError('Conclua o treinamento, os quizzes e a pesquisa antes da avaliação.', 403);
if (empty($curso['modelo_produto'])) {
    require_once __DIR__ . '/../../includes/produto_componentes.php';
    $produtoId = produtoRaizDaMatricula($matricula);
    $podeIniciar = produtoComponenteExamePodeIniciar($db, $produtoId, (int)$user['id'], $exameCursoId);
    if ($podeIniciar === false) jsonError('Conclua os componentes do nível anterior deste produto antes de fazer esta avaliação.', 403);
}
$selecionados = !empty($curso['modelo_produto']) ? produtoTiposExame($curso) : array_filter(explode(',', $matricula['exames_selecionados'] ?? ''));
if (!in_array($exame['tipo'], $selecionados)) {
    jsonError('Você não optou por este exame na compra do treinamento.', 403);
}

// Já existe tentativa em aberto? Retoma. Já existe tentativa finalizada?
// Regra do Exame Exemplar Global (escopo V17): só 1 tentativa gratuita de
// refazer após reprovação, dentro de 1 ano. Reprovando a 2ª vez, não há
// mais refação grátis — precisa comprar o produto de novo. Por isso a trava
// é por CONTAGEM de tentativas já finalizadas, não só pelo prazo da última.
$stmt = $db->prepare('SELECT * FROM exame_tentativas WHERE matricula_id = ? AND exame_curso_id = ? ORDER BY id DESC LIMIT 1');
$stmt->execute([$matricula['id'], $exameCursoId]);
$tentativaExistente = $stmt->fetch();

if ($tentativaExistente && $tentativaExistente['finalizado_em']) {
    if ($tentativaExistente['resultado'] === 'aprovado' || $exame['tipo'] === 'AVALIACAO') {
        $resultadoFinal = (empty($curso['modelo_produto']) && produtoTemComponentes($db, $produtoId ?? produtoRaizDaMatricula($matricula)))
            ? produtoComponenteResultadoTentativa($db, $tentativaExistente + ['exame_tipo' => $exame['tipo']], $produtoId ?? produtoRaizDaMatricula($matricula), (int)$user['id'])
            : produtoResultadoTentativa($db, $tentativaExistente + ['exame_tipo' => $exame['tipo']], $curso);
        jsonOk(['resultado_final' => $resultadoFinal]);
    }

    $stmtCount = $db->prepare("SELECT COUNT(*) FROM exame_tentativas WHERE matricula_id = ? AND exame_curso_id = ? AND finalizado_em IS NOT NULL");
    $stmtCount->execute([$matricula['id'], $exameCursoId]);
    $tentativasFinalizadas = (int)$stmtCount->fetchColumn();

    if ($tentativasFinalizadas >= 2) {
        jsonError('Você já utilizou sua tentativa gratuita de refazer este exame. Para tentar novamente, é necessário adquirir o produto novamente.', 400);
    }
    if (!$tentativaExistente['prazo_retake_ate'] || strtotime($tentativaExistente['prazo_retake_ate']) < time()) {
        jsonError('O prazo para refazer este exame (1 ano após a reprovação) expirou.', 400);
    }
}

if ($tentativaExistente && !$tentativaExistente['finalizado_em']) {
    // Retoma a tentativa em andamento com as mesmas perguntas já sorteadas
    $tentativaId = $tentativaExistente['id'];
    $perguntaIds = json_decode($tentativaExistente['respostas_json'] ?? '[]', true)['sorteio'] ?? [];
} else {
    // Sorteia N perguntas do banco do exame
    $planoAssuntos = json_decode($exame['assuntos_config'] ?? '[]', true) ?: [];
    $stmt = $db->prepare('SELECT id FROM exame_perguntas WHERE exame_curso_id = ? ORDER BY RAND() LIMIT ?');
    $stmt->bindValue(1, $exameCursoId, PDO::PARAM_INT);
    $stmt->bindValue(2, (int)$exame['numero_questoes'], PDO::PARAM_INT);
    $stmt->execute();
    $perguntaIds = array_column($stmt->fetchAll(), 'id');
    if ($planoAssuntos) {
        $perguntaIds = [];
        foreach ($planoAssuntos as $assunto => $qtd) {
            $st = $db->prepare('SELECT id FROM exame_perguntas WHERE exame_curso_id = ? AND assunto_id = ? ORDER BY RAND() LIMIT ?');
            $st->bindValue(1, $exameCursoId, PDO::PARAM_INT); $st->bindValue(2, (int)$assunto, PDO::PARAM_INT); $st->bindValue(3, (int)$qtd, PDO::PARAM_INT); $st->execute();
            $ids = array_column($st->fetchAll(), 'id');
            if (count($ids) !== (int)$qtd) jsonError('Banco de questões insuficiente para um dos assuntos. Fale com o administrador.', 400);
            $perguntaIds = array_merge($perguntaIds, $ids);
        }
        shuffle($perguntaIds);
    } elseif (count($perguntaIds) < (int)$exame['numero_questoes']) jsonError('O banco ainda não tem a quantidade de questões configurada.', 400);

    if (count($perguntaIds) < 1) {
        jsonError('Este exame ainda não tem perguntas cadastradas. Fale com o administrador.', 400);
    }

    $stmt = $db->prepare('INSERT INTO exame_tentativas (matricula_id, exame_curso_id, respostas_json) VALUES (?, ?, ?)');
    $stmt->execute([$matricula['id'], $exameCursoId, json_encode(['sorteio' => $perguntaIds])]);
    $tentativaId = (int)$db->lastInsertId();
}

// Monta as perguntas sorteadas (sem revelar qual alternativa é a correta)
$placeholders = implode(',', array_fill(0, count($perguntaIds), '?'));
$stmt = $db->prepare("SELECT id, texto, imagem_url FROM exame_perguntas WHERE id IN ($placeholders)");
$stmt->execute($perguntaIds);
$perguntasPorId = [];
foreach ($stmt->fetchAll() as $p) { $perguntasPorId[$p['id']] = $p; }

$perguntas = [];
foreach ($perguntaIds as $pid) {
    if (!isset($perguntasPorId[$pid])) continue;
    $p = $perguntasPorId[$pid];
    $stmtOp = $db->prepare('SELECT id, texto FROM exame_opcoes WHERE pergunta_id = ? ORDER BY RAND()');
    $stmtOp->execute([$pid]);
    $p['opcoes'] = $stmtOp->fetchAll();
    $perguntas[] = $p;
}

// Tempo restante calculado no servidor (evita qualquer problema de fuso
// horário entre o horário gravado no banco e o relógio do navegador do aluno).
$iniciadoEm = $tentativaExistente['iniciado_em'] ?? date('Y-m-d H:i:s');
$segundosDecorridos = time() - strtotime($iniciadoEm);
$segundosRestantes = max(0, ((int)$exame['tempo_limite_minutos'] * 60) - $segundosDecorridos);

jsonOk([
    'tentativa_id' => $tentativaId,
    'exame' => ['tipo' => $exame['tipo'], 'nome' => $exame['nome'], 'tempo_limite_minutos' => (int)$exame['tempo_limite_minutos']],
    'segundos_restantes' => $segundosRestantes,
    'perguntas' => $perguntas,
]);
