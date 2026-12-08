<?php
require_once __DIR__ . '/../../includes/produtos.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';

$user = requireAuth();
$tentativaId = (int)($GLOBALS['_ROUTE']['tentativa_id'] ?? 0);
if (!$tentativaId) jsonError('Tentativa inválida.', 400);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') methodNotAllowed();

$db = getDB();
$body = json_decode(file_get_contents('php://input'), true) ?? [];
$respostas = $body['respostas'] ?? []; // { pergunta_id: opcao_id }

$stmt = $db->prepare('
    SELECT et.*, ec.tipo AS exame_tipo, ec.nota_corte_tipo, ec.nota_corte_valor, ec.tempo_limite_minutos, ec.prazo_refazer_dias,
           m.aluno_id, m.curso_id, m.produto_pai_id, m.id AS matricula_id, c.codigo AS curso_codigo
    FROM exame_tentativas et
    JOIN exames_curso ec ON ec.id = et.exame_curso_id
    JOIN matriculas m ON m.id = et.matricula_id
    JOIN cursos c ON c.id = m.curso_id
    WHERE et.id = ?
    LIMIT 1
');
$stmt->execute([$tentativaId]);
$tentativa = $stmt->fetch();

if (!$tentativa) jsonError('Tentativa não encontrada.', 404);
if ((int)$tentativa['aluno_id'] !== (int)$user['id']) jsonError('Acesso negado.', 403);
if ($tentativa['finalizado_em']) jsonError('Este exame já foi finalizado.', 400);

$sorteio = json_decode($tentativa['respostas_json'] ?? '[]', true)['sorteio'] ?? [];
$totalQuestoes = count($sorteio);

$esgotado = (int)$tentativa['tempo_limite_minutos'] > 0 && time() >= strtotime($tentativa['iniciado_em']) + 60 * (int)$tentativa['tempo_limite_minutos'];
if (!$esgotado && count($respostas) < $totalQuestoes) jsonError('Responda todas as perguntas antes de finalizar.', 400);
$acertos = 0;
$erros = 0;
$naoRespondidas = 0;
$detalhe = [];

foreach ($sorteio as $perguntaId) {
    $stmtOp = $db->prepare('SELECT id, correta FROM exame_opcoes WHERE pergunta_id = ?');
    $stmtOp->execute([$perguntaId]);
    $opcoes = $stmtOp->fetchAll();
    $corretasIds = array_column(array_filter($opcoes, fn($o) => (int)$o['correta'] === 1), 'id');

    $marcadas = $respostas[$perguntaId] ?? null;
    if ($marcadas === null || (is_array($marcadas) && count($marcadas) === 0)) {
        $naoRespondidas++;
        $detalhe[$perguntaId] = ['marcadas' => [], 'correto' => false];
        continue;
    }

    $marcadasArr = is_array($marcadas) ? array_map('intval', $marcadas) : [(int)$marcadas];
    sort($marcadasArr);
    $corretasArr = array_map('intval', $corretasIds);
    sort($corretasArr);

    $correto = ($marcadasArr === $corretasArr);
    if ($correto) $acertos++; else $erros++;
    $detalhe[$perguntaId] = ['marcadas' => $marcadasArr, 'correto' => $correto];
}

// Aplica a nota de corte configurada no produto (qtd. de acertos ou %)
if ($tentativa['nota_corte_tipo'] === 'questoes') {
    $aprovado = $acertos >= (int)$tentativa['nota_corte_valor'];
} else {
    $percentual = $totalQuestoes > 0 ? ($acertos / $totalQuestoes) * 100 : 0;
    $aprovado = $percentual >= (int)$tentativa['nota_corte_valor'];
}
$resultado = $aprovado ? 'aprovado' : 'reprovado';

$db->beginTransaction();
try {
    $prazoRetakeAte = null;
    if (!$aprovado) {
        // Exame Exemplar Global (QM/AU/EM/TL): reprovado pode refazer em até 1
        // ano, e o prazo do próprio treinamento é adiado junto (o aluno não
        // fica sem acesso ao curso enquanto aguarda a nova tentativa). Mas só
        // na 1ª reprovação — é uma ÚNICA tentativa gratuita extra (escopo
        // V17); reprovando de novo, não abre nova janela de refação (quem
        // bloqueia tentativa nova é api/aluno/exame.php, contando tentativas
        // finalizadas >= 2 — aqui só evitamos conceder prazo_retake_ate à toa).
        if (in_array($tentativa['exame_tipo'], ['QM', 'AU', 'EM', 'TL'])) {
            $stmtCountFalhas = $db->prepare("
                SELECT COUNT(*) FROM exame_tentativas
                WHERE matricula_id = ? AND exame_curso_id = ? AND finalizado_em IS NOT NULL AND id != ?
            ");
            $stmtCountFalhas->execute([$tentativa['matricula_id'], $tentativa['exame_curso_id'], $tentativaId]);
            $tentativasAnteriores = (int)$stmtCountFalhas->fetchColumn();

            if ($tentativasAnteriores === 0) {
                $prazoRetakeAte = date('Y-m-d H:i:s', strtotime('+' . (int)$tentativa['prazo_refazer_dias'] . ' days'));
                $db->prepare('UPDATE matriculas SET data_fim_acesso = ? WHERE id = ?')
                   ->execute([$prazoRetakeAte, $tentativa['matricula_id']]);
            }
        }
    }

    // Código de certificado: só é gerado quando aprovado (Produto 4 do
    // escopo V17 — reprovado não recebe certificado nenhum). Mesmo padrão
    // de código usado no certificado de Treinamento (views/certificado.php):
    // {codigo_curso}-{...}-{id}.
    $curso = produtoCurso($db, (int)$tentativa['curso_id']);
    $codigoCertificado = ($aprovado || (int)($curso['modelo_produto'] ?? 0) === 2)
        ? strtoupper(($tentativa['curso_codigo'] ?: 'CUR') . '-' . $tentativa['exame_tipo'] . '-' . $tentativaId)
        : null;

    $stmtUpd = $db->prepare('
        UPDATE exame_tentativas
        SET finalizado_em = NOW(), total_questoes = ?, acertos = ?, erros = ?, nao_respondidas = ?,
            resultado = ?, respostas_json = ?, prazo_retake_ate = ?, codigo_certificado = ?
        WHERE id = ?
    ');
    $stmtUpd->execute([
        $totalQuestoes, $acertos, $erros, $naoRespondidas, $resultado,
        json_encode(['sorteio' => $sorteio, 'detalhe' => $detalhe]), $prazoRetakeAte, $codigoCertificado, $tentativaId,
    ]);

    $db->commit();
} catch (Exception $e) {
    $db->rollBack();
    jsonError($e->getMessage(), 500);
}

$s = $db->prepare('SELECT * FROM exame_tentativas WHERE id = ?'); $s->execute([$tentativaId]);
$final = $s->fetch() + ['exame_tipo' => $tentativa['exame_tipo']];
if (!empty($curso['modelo_produto'])) {
    produtoRecalcular($db, $curso, ['id' => $tentativa['matricula_id']]);
    jsonOk(produtoResultadoTentativa($db, $final, $curso));
}
require_once __DIR__ . '/../../includes/produto_componentes.php';
$produtoId = produtoRaizDaMatricula(['curso_id' => $tentativa['curso_id'], 'produto_pai_id' => $tentativa['produto_pai_id']]);
if (produtoTemComponentes($db, $produtoId)) {
    produtoComponentesRecalcular($db, $produtoId, (int)$tentativa['aluno_id']);
    jsonOk(produtoComponenteResultadoTentativa($db, $final, $produtoId, (int)$tentativa['aluno_id']));
}
jsonOk(produtoResultadoTentativa($db, $final, $curso));
