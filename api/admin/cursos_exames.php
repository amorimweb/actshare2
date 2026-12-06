<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';

requireAdmin();
$cursoId = (int)($GLOBALS['_ROUTE']['id'] ?? 0);
if (!$cursoId) jsonError('ID do curso inválido.', 400);

$db = getDB();
require_once __DIR__ . '/../../includes/produtos.php';
$curso = produtoCurso($db, $cursoId);
$tipos = ['AVALIACAO', 'QM', 'AU', 'EM', 'TL'];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $db->prepare('SELECT * FROM exames_curso WHERE curso_id = ?');
    $stmt->execute([$cursoId]);
    $existentes = [];
    foreach ($stmt->fetchAll() as $row) {
        $existentes[$row['tipo']] = $row;
    }
    $out = [];
    foreach ($tipos as $tipo) {
        $out[] = $existentes[$tipo] ?? [
            'id' => null, 'tipo' => $tipo, 'nome' => null, 'preco' => 0, 'ativo' => 0,
            'prazo_dias' => 180, 'numero_questoes' => 10, 'nota_corte_tipo' => 'percentual',
            'nota_corte_valor' => 70, 'tempo_limite_minutos' => 60, 'certificado_template_id' => null,
        ];
    }

    $templates = $db->query("SELECT id, nome FROM certificado_templates WHERE ativo = 1 ORDER BY nome")->fetchAll();

    jsonOk(['exames' => $out, 'templates' => $templates]);
}

if ($_SERVER['REQUEST_METHOD'] === 'PUT') {
    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $exames = $body['exames'] ?? [];

    $stmt = $db->prepare('
        INSERT INTO exames_curso (curso_id, tipo, nome, preco, ativo, prazo_dias, numero_questoes, nota_corte_tipo, nota_corte_valor, tempo_limite_minutos, certificado_template_id)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE nome = VALUES(nome), preco = VALUES(preco), ativo = VALUES(ativo),
            prazo_dias = VALUES(prazo_dias), numero_questoes = VALUES(numero_questoes),
            nota_corte_tipo = VALUES(nota_corte_tipo), nota_corte_valor = VALUES(nota_corte_valor),
            tempo_limite_minutos = VALUES(tempo_limite_minutos), certificado_template_id = VALUES(certificado_template_id)
    ');
    $db->beginTransaction();
    try {
    foreach ($exames as $ex) {
        $tipo = strtoupper(trim($ex['tipo'] ?? ''));
        if (!in_array($tipo, $tipos)) continue;
        if (!empty($curso['modelo_produto']) && !in_array($tipo, produtoTiposExame($curso))) continue;
        $stmt->execute([
            $cursoId, $tipo, trim($ex['nome'] ?? '') ?: null, !empty($curso['modelo_produto']) ? 0 : (float)($ex['preco'] ?? 0), !empty($curso['modelo_produto']) ? 1 : (!empty($ex['ativo']) ? 1 : 0),
            (int)($ex['prazo_dias'] ?? 180), (int)($ex['numero_questoes'] ?? 10),
            in_array($ex['nota_corte_tipo'] ?? '', ['questoes', 'percentual']) ? $ex['nota_corte_tipo'] : 'percentual',
            (int)($ex['nota_corte_valor'] ?? 70), (int)($ex['tempo_limite_minutos'] ?? 60),
            !empty($ex['certificado_template_id']) ? (int)$ex['certificado_template_id'] : null,
        ]);
        $plano = $ex['assuntos_config'] ?? [];
        if (!is_array($plano)) throw new InvalidArgumentException('Seleção de assuntos inválida.');
        $clean = [];
        foreach ($plano as $assunto => $qtd) {
            if ((int)$qtd < 0) throw new InvalidArgumentException('Quantidade de perguntas inválida.');
            if (!(int)$qtd) continue;
            $st = $db->prepare('SELECT 1 FROM exame_assuntos ea JOIN exames_curso ec ON ec.id = ea.exame_curso_id WHERE ea.id = ? AND ec.curso_id = ? AND ec.tipo = ?');
            $st->execute([(int)$assunto, $cursoId, $tipo]); if (!$st->fetchColumn()) throw new InvalidArgumentException('Assunto não pertence a esta avaliação ou exame.');
            $clean[(int)$assunto] = (int)$qtd;
        }
        $st = $db->prepare('UPDATE exames_curso SET prazo_refazer_dias = ?, assuntos_config = ? WHERE curso_id = ? AND tipo = ?');
        $st->execute([max(1, (int)($ex['prazo_refazer_dias'] ?? 365)), json_encode($clean), $cursoId, $tipo]);
        if ($clean) $db->prepare('UPDATE exames_curso SET numero_questoes = ? WHERE curso_id = ? AND tipo = ?')->execute([array_sum($clean), $cursoId, $tipo]);
    }
    $db->commit();
    } catch (Throwable $e) { $db->rollBack(); jsonError($e->getMessage(), 400); }

    $stmt2 = $db->prepare('SELECT id, tipo FROM exames_curso WHERE curso_id = ?');
    $stmt2->execute([$cursoId]);
    jsonOk(['success' => true, 'exames' => $stmt2->fetchAll()]);
}

methodNotAllowed();
