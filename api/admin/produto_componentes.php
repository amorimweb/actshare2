<?php
// Construtor de Produto: monta um Produto (cursos.id) a partir de componentes soltos
// (Treinamento+Quizz, Avaliação/Exame, Pesquisa de Satisfação, Certificado), cada um
// com um nível de hierarquia (mesmo nível = pode ser feito em qualquer ordem entre si;
// nível maior só libera após concluir todo o nível anterior) e, para Pesquisa/Certificado,
// uma dependência direta do componente irmão (Treinamento ou Exame) que precisa estar
// concluído antes dele.
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';

requireAdmin();
$cursoId = (int)($GLOBALS['_ROUTE']['id'] ?? 0);
if (!$cursoId) jsonError('ID do produto inválido.', 400);

$db = getDB();
$stmtCheck = $db->prepare('SELECT id FROM cursos WHERE id = ?');
$stmtCheck->execute([$cursoId]);
if (!$stmtCheck->fetchColumn()) jsonError('Produto não encontrado.', 404);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $db->prepare('SELECT * FROM produto_componentes WHERE curso_id = ? ORDER BY nivel_hierarquia, ordem, id');
    $stmt->execute([$cursoId]);
    $componentes = $stmt->fetchAll();

    $treinamentos = $db->query("SELECT id, titulo FROM cursos ORDER BY titulo")->fetchAll();

    $exames = $db->query("
        SELECT ec.id, ec.tipo, ec.nome, ec.curso_id, c.titulo AS curso_titulo
        FROM exames_curso ec JOIN cursos c ON c.id = ec.curso_id
        ORDER BY c.titulo, ec.tipo
    ")->fetchAll();

    $pesquisas = $db->query('SELECT id, nome, aplicavel_a FROM pesquisas ORDER BY nome')->fetchAll();
    $certificados = $db->query("SELECT id, nome, layout_base, tipo FROM certificado_templates WHERE ativo = 1 ORDER BY nome")->fetchAll();

    jsonOk([
        'componentes'  => $componentes,
        'treinamentos' => $treinamentos,
        'exames'       => $exames,
        'pesquisas'    => $pesquisas,
        'certificados' => $certificados,
    ]);
}

if ($_SERVER['REQUEST_METHOD'] === 'PUT') {
    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $itens = $body['itens'] ?? [];
    if (!is_array($itens)) jsonError('Lista de componentes inválida.', 400);

    $tiposValidos = ['treinamento', 'exame', 'pesquisa', 'certificado'];

    $db->beginTransaction();
    try {
        $db->prepare('DELETE FROM produto_componentes WHERE curso_id = ?')->execute([$cursoId]);

        $insert = $db->prepare('
            INSERT INTO produto_componentes
                (curso_id, tipo, treinamento_curso_id, exame_id, pesquisa_id, certificado_template_id, nivel_hierarquia, ordem)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ');

        $idxParaId = [];
        $dependencias = []; // novoId => idx do item do qual depende

        foreach ($itens as $idx => $item) {
            $tipo = $item['tipo'] ?? '';
            if (!in_array($tipo, $tiposValidos, true)) throw new InvalidArgumentException('Tipo de componente inválido: ' . $tipo);

            $treinamentoCursoId = $tipo === 'treinamento' ? (int)($item['treinamento_curso_id'] ?? 0) ?: null : null;
            $exameId            = $tipo === 'exame'       ? (int)($item['exame_id'] ?? 0) ?: null : null;
            $pesquisaId         = $tipo === 'pesquisa'    ? (int)($item['pesquisa_id'] ?? 0) ?: null : null;
            $certificadoId      = $tipo === 'certificado' ? (int)($item['certificado_template_id'] ?? 0) ?: null : null;

            if ($tipo === 'treinamento' && !$treinamentoCursoId) throw new InvalidArgumentException('Selecione o treinamento do componente.');
            if ($tipo === 'exame' && !$exameId) throw new InvalidArgumentException('Selecione a avaliação/exame do componente.');
            if ($tipo === 'pesquisa' && !$pesquisaId) throw new InvalidArgumentException('Selecione a pesquisa do componente.');
            if ($tipo === 'certificado' && !$certificadoId) throw new InvalidArgumentException('Selecione o certificado do componente.');

            $nivel = max(1, (int)($item['nivel_hierarquia'] ?? 1));

            $insert->execute([$cursoId, $tipo, $treinamentoCursoId, $exameId, $pesquisaId, $certificadoId, $nivel, (int)$idx]);
            $novoId = (int)$db->lastInsertId();
            $idxParaId[$idx] = $novoId;

            if (($tipo === 'pesquisa' || $tipo === 'certificado') && isset($item['depende_de_idx']) && $item['depende_de_idx'] !== '' && $item['depende_de_idx'] !== null) {
                $dependencias[$novoId] = (int)$item['depende_de_idx'];
            }
        }

        if ($dependencias) {
            $update = $db->prepare('UPDATE produto_componentes SET depende_de_componente_id = ? WHERE id = ?');
            foreach ($dependencias as $novoId => $dependeIdx) {
                if (!isset($idxParaId[$dependeIdx])) continue; // dependência inválida, ignora silenciosamente
                $update->execute([$idxParaId[$dependeIdx], $novoId]);
            }
        }

        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        jsonError($e->getMessage(), 400);
    }

    jsonOk(['success' => true]);
}

methodNotAllowed();
