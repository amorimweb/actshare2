<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/matriculas.php';

$user = requireAuth();
$method = $_SERVER['REQUEST_METHOD'];
$db = getDB();

// Construtor de Produto: a pesquisa do Treinamento vira um componente
// próprio, que pode depender de um Treinamento reaproveitado de OUTRO
// curso (matrícula secundária) — por isso as respostas sempre ficam na
// matrícula RAIZ do Produto, não na matrícula recebida (que pode ser a do
// curso de origem do treinamento).
function satisfacaoComponenteTreinamento(PDO $db, array $matricula, int $alunoId): ?array {
    require_once __DIR__ . '/../../includes/produto_componentes.php';
    $produtoId = produtoRaizDaMatricula($matricula);
    $produtoCursoRaiz = produtoCurso($db, $produtoId);
    if (!empty($produtoCursoRaiz['modelo_produto'])) return null;
    if (!produtoTemComponentes($db, $produtoId)) return null;
    $todos = produtoComponentes($db, $produtoId);
    $treino = null;
    foreach ($todos as $c) if ($c['tipo'] === 'treinamento' && (int)$c['resolved_curso_id'] === (int)$matricula['curso_id']) { $treino = $c; break; }
    if (!$treino) jsonError('Componente de treinamento não encontrado neste produto.', 404);
    if (!produtoComponenteConcluido($db, $produtoId, $treino, $alunoId, $todos)) jsonError('Conclua o treinamento e os quizzes antes de responder à pesquisa.', 403);
    $pesquisa = null;
    foreach ($todos as $c) if ($c['tipo'] === 'pesquisa' && (int)($c['depende_de_componente_id'] ?? 0) === (int)$treino['id']) { $pesquisa = $c; break; }
    $raiz = produtoComponenteMatricula($db, $alunoId, $produtoId);
    return [
        'produto_id' => $produtoId,
        'pesquisa_id' => $pesquisa['pesquisa_id'] ?? null,
        'contexto' => $pesquisa ? 'produto_componente:' . $pesquisa['id'] : null,
        'matricula_id' => $raiz ? (int)$raiz['id'] : (int)$matricula['id'],
    ];
}

if ($method === 'GET') {
    $matriculaId = (int)($GLOBALS['_ROUTE']['matricula_id'] ?? 0);
    if (!$matriculaId) jsonError('ID da matrícula inválido.', 400);

    // Verifica se a matrícula pertence ao aluno
    $stmt = $db->prepare('SELECT * FROM matriculas WHERE id = ? AND aluno_id = ? LIMIT 1');
    $stmt->execute([$matriculaId, $user['id']]);
    $matricula = $stmt->fetch();
    if (!$matricula) jsonError('Matrícula não encontrada.', 403);

    $info = satisfacaoComponenteTreinamento($db, $matricula, (int)$user['id']);
    if ($info) {
        $pesquisaId = $info['pesquisa_id']; $contexto = $info['contexto']; $matriculaPesquisaId = $info['matricula_id'];
        if (!$pesquisaId) jsonOk(['respondida' => true, 'perguntas' => []]);
        $stmt = $db->prepare('SELECT COUNT(*) AS total FROM pesquisa_respostas pr JOIN pesquisa_perguntas pp ON pr.pergunta_id = pp.id WHERE pr.matricula_id = ? AND pp.pesquisa_id = ? AND pr.contexto = ?');
        $stmt->execute([$matriculaPesquisaId, $pesquisaId, $contexto]);
        $res = $stmt->fetch();
        $stmtPerg = $db->prepare('SELECT COUNT(*) AS total FROM pesquisa_perguntas WHERE pesquisa_id = ?'); $stmtPerg->execute([$pesquisaId]); $totalPerg = $stmtPerg->fetch()['total'];
        if ($res && (int)$res['total'] >= (int)$totalPerg && (int)$totalPerg >= 0) jsonOk(['respondida' => true]);
        $stmtPerguntas = $db->prepare('SELECT id, texto FROM pesquisa_perguntas WHERE pesquisa_id = ? ORDER BY id'); $stmtPerguntas->execute([$pesquisaId]); $perguntas = $stmtPerguntas->fetchAll();
        jsonOk(['respondida' => false, 'perguntas' => $perguntas]);
    }

    // Pesquisa do Treinamento é sempre a Pesquisa Padrão (id=1) — pesquisas
    // adicionais (ex.: uma pesquisa própria do Exame Exemplar Global) têm
    // seu próprio fluxo de resposta, fora deste endpoint.
    $curso = produtoCurso($db, (int)$matricula['curso_id']);
    if (!empty($curso['modelo_produto']) && !produtoTreinamentoStatus($db, $curso, $matriculaId)['aulas_completas']) jsonError('Conclua o treinamento e os quizzes antes de responder à pesquisa.', 403);
    $pesquisaId = produtoPesquisaId($db, $curso, 'treinamento');
    if (!$pesquisaId) jsonOk(['respondida' => true, 'perguntas' => []]);

    // Verifica se já respondeu
    $stmt = $db->prepare('
        SELECT COUNT(*) AS total
        FROM pesquisa_respostas pr
        JOIN pesquisa_perguntas pp ON pr.pergunta_id = pp.id
        WHERE pr.matricula_id = ? AND pp.pesquisa_id = ?
    ');
    $stmt->execute([$matriculaId, $pesquisaId]);
    $res = $stmt->fetch();

    // Total de perguntas na pesquisa
    $stmtPerg = $db->prepare('SELECT COUNT(*) AS total FROM pesquisa_perguntas WHERE pesquisa_id = ?');
    $stmtPerg->execute([$pesquisaId]);
    $totalPerg = $stmtPerg->fetch()['total'];

    if ($res && (int)$res['total'] >= (int)$totalPerg && (int)$totalPerg >= 0) {
        jsonOk(['respondida' => true]);
    }

    // Carrega as perguntas para responder
    $stmtPerguntas = $db->prepare('SELECT id, texto FROM pesquisa_perguntas WHERE pesquisa_id = ? ORDER BY id');
    $stmtPerguntas->execute([$pesquisaId]);
    $perguntas = $stmtPerguntas->fetchAll();

    jsonOk([
        'respondida' => false,
        'perguntas'  => $perguntas
    ]);
}

if ($method === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    
    $matriculaId = (int)($body['matricula_id'] ?? 0);
    $respostas   = $body['respostas'] ?? []; // [pergunta_id => nota]

    if (!$matriculaId) {
        jsonError('ID da matrícula é obrigatório.', 400);
    }

    // Verifica se a matrícula pertence ao aluno
    $stmt = $db->prepare('SELECT * FROM matriculas WHERE id = ? AND aluno_id = ? LIMIT 1');
    $stmt->execute([$matriculaId, $user['id']]);
    $matricula = $stmt->fetch();
    if (!$matricula) jsonError('Matrícula não encontrada.', 403);

    $info = satisfacaoComponenteTreinamento($db, $matricula, (int)$user['id']);
    if ($info) {
        $pesquisaId = $info['pesquisa_id']; $contexto = $info['contexto']; $matriculaResposta = $info['matricula_id'];
    } else {
        // Valida que todas as perguntas foram respondidas (sempre da Pesquisa
        // Padrão/Treinamento — ver nota no GET acima).
        $curso = produtoCurso($db, (int)$matricula['curso_id']);
        if (!empty($curso['modelo_produto']) && !produtoTreinamentoStatus($db, $curso, $matriculaId)['aulas_completas']) jsonError('Conclua o treinamento e os quizzes antes de responder à pesquisa.', 403);
        $pesquisaId = produtoPesquisaId($db, $curso, 'treinamento');
        $contexto = null;
        $matriculaResposta = $matriculaId;
    }
    $stmtPerguntas = $db->prepare('SELECT id FROM pesquisa_perguntas WHERE pesquisa_id = ?');
    $stmtPerguntas->execute([$pesquisaId ?? 0]);
    $perguntas = $stmtPerguntas->fetchAll();

    foreach ($perguntas as $p) {
        $nota = isset($respostas[$p['id']]) ? (int)$respostas[$p['id']] : 0;
        if ($nota < 1 || $nota > 5) {
            jsonError('Por favor, responda a todas as questões com notas de 1 a 5.', 400);
        }
    }

    $db->beginTransaction();
    try {
        if ($contexto !== null) {
            $stmtIns = $db->prepare('INSERT INTO pesquisa_respostas (matricula_id, pergunta_id, nota, contexto) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE nota = VALUES(nota)');
            foreach ($perguntas as $p) $stmtIns->execute([$matriculaResposta, $p['id'], (int)$respostas[$p['id']], $contexto]);
        } else {
            $stmtIns = $db->prepare('
                INSERT INTO pesquisa_respostas (matricula_id, pergunta_id, nota)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE nota = VALUES(nota)
            ');
            foreach ($perguntas as $p) {
                $stmtIns->execute([$matriculaId, $p['id'], (int)$respostas[$p['id']]]);
            }
        }

        // Recalcula a conclusão: agora que a pesquisa foi respondida, se as
        // aulas já estavam 100%, é aqui que concluido vira 1 de fato.
        $status = recalcularConclusaoMatricula($db, $matriculaId);

        $db->commit();
        jsonOk(['success' => true] + $status);
    } catch (Exception $e) {
        $db->rollBack();
        jsonError($e->getMessage(), 500);
    }
}

methodNotAllowed();
