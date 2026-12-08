<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/produtos.php';
require_once __DIR__ . '/../../includes/response.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') methodNotAllowed();

$codigo = trim($GLOBALS['_ROUTE']['codigo'] ?? '');
if (empty($codigo)) {
    jsonError('Código do certificado é obrigatório.', 400);
}

$db = getDB();

// 0. Certificado de Exame Exemplar Global (codigo_certificado gravado
// verbatim em exame_tentativas, formato [CÓDIGO_CURSO]-[TIPO]-[tentativa_id]
// — ver api/aluno/exame_finalizar.php). Checado primeiro por ser um match
// exato, sem ambiguidade com o padrão legado de 2 partes abaixo.
$stmtExgl = $db->prepare("
    SELECT et.id, et.matricula_id, m.curso_id, et.codigo_certificado, et.resultado, et.finalizado_em, ec.tipo AS exame_tipo,
           u.nome AS aluno_nome, u.documento AS aluno_documento,
           c.titulo AS curso_nome, c.carga_horaria_horas, c.nome_certificado,
           i.nome AS instrutor_nome, i.assinatura_url
    FROM exame_tentativas et
    JOIN exames_curso ec ON ec.id = et.exame_curso_id
    JOIN matriculas m ON m.id = et.matricula_id
    JOIN usuarios u ON u.id = m.aluno_id
    JOIN cursos c ON c.id = m.curso_id
    LEFT JOIN instrutores i ON c.instrutor_id = i.id
    WHERE et.codigo_certificado = ? AND (et.resultado = 'aprovado' OR (c.modelo_produto = 2 AND ec.tipo = 'AVALIACAO'))
    LIMIT 1
");
$stmtExgl->execute([$codigo]);
$certExgl = $stmtExgl->fetch();

if ($certExgl) {
    $c = produtoCurso($db, (int)$certExgl['curso_id']);
    $parte = $certExgl['exame_tipo'] === 'AVALIACAO' ? 'avaliacao' : 'exame';
    if (!produtoPesquisaOk($db, (int)$certExgl['matricula_id'], produtoPesquisaId($db, $c, $parte), 'tentativa:' . $certExgl['id'])) jsonError('Certificado ainda não liberado.', 404);
    $EXAME_TIPO_LABEL = ['AVALIACAO' => 'Avaliação', 'QM' => 'Exame QM', 'AU' => 'Exame AU', 'EM' => 'Exame EM', 'TL' => 'Exame TL'];
    jsonOk([
        'tipo'                 => 'exame_exgl',
        'cliente_nome'         => $certExgl['aluno_nome'],
        'documento'            => $certExgl['aluno_documento'] ?: '—',
        'curso_nome'           => ($certExgl['nome_certificado'] ?: $certExgl['curso_nome']) . ' — ' . ($EXAME_TIPO_LABEL[$certExgl['exame_tipo']] ?? $certExgl['exame_tipo']),
        'carga_horaria'        => (int)$certExgl['carga_horaria_horas'],
        'data_conclusao'       => $certExgl['finalizado_em'],
        'tipo_texto'           => $certExgl['resultado'] === 'aprovado' ? 'aprovacao' : 'participacao',
        'instrutor_nome'       => $certExgl['instrutor_nome'] ?: 'ActShare',
        'assinatura_url'       => $certExgl['assinatura_url'] ?: '',
        'codigo_autenticidade' => $codigo,
        'valido'               => true,
    ]);
}

// Certificado do treinamento nos modelos 1 e 5, independente do EXGL.
$st = $db->prepare("SELECT m.*, c.titulo curso_nome, c.nome_certificado, c.carga_horaria_horas, u.nome aluno_nome, u.documento FROM matriculas m JOIN cursos c ON c.id = m.curso_id JOIN usuarios u ON u.id = m.aluno_id WHERE c.modelo_produto IN (1,5) AND CONCAT(c.codigo, '-T-', m.id) = ? LIMIT 1");
$st->execute([$codigo]); $treino = $st->fetch();
if ($treino) {
 $c = produtoCurso($db, (int)$treino['curso_id']);
 if (!produtoTreinamentoStatus($db, $c, (int)$treino['id'])['concluido']) jsonError('Certificado ainda não liberado.', 404);
 jsonOk(['tipo'=>'treinamento', 'cliente_nome'=>$treino['aluno_nome'], 'documento'=>$treino['documento'] ?: '—', 'curso_nome'=>$treino['nome_certificado'] ?: $treino['curso_nome'], 'carga_horaria'=>(int)$treino['carga_horaria_horas'], 'data_conclusao'=>$treino['data_conclusao'], 'tipo_texto'=>'participacao', 'codigo_autenticidade'=>$codigo, 'valido'=>true]);
}

// 0.5 Certificado de um componente do Construtor de Produto, padrão
// [CÓDIGO_CURSO]-C[componente_id]-[matricula_id].
if (preg_match('/^(.+)-C(\d+)-(\d+)$/', $codigo, $m)) {
    require_once __DIR__ . '/../../includes/produto_componentes.php';
    $stmtCp = $db->prepare("
        SELECT mt.id matricula_id, mt.aluno_id, mt.curso_id, u.nome aluno_nome, u.documento aluno_documento,
               c.titulo curso_nome, c.carga_horaria_horas, c.nome_certificado, c.codigo
        FROM matriculas mt JOIN usuarios u ON u.id = mt.aluno_id JOIN cursos c ON c.id = mt.curso_id
        WHERE mt.id = ? AND c.codigo = ? LIMIT 1
    ");
    $stmtCp->execute([(int)$m[3], $m[1]]);
    $matCp = $stmtCp->fetch();
    if ($matCp) {
        $cert = produtoComponenteCertificadoInfo($db, (int)$matCp['curso_id'], (int)$matCp['aluno_id'], (int)$m[2]);
        if ($cert && $cert['concluido']) {
            jsonOk([
                'tipo'                 => 'produto_componente',
                'cliente_nome'         => $matCp['aluno_nome'],
                'documento'            => $matCp['aluno_documento'] ?: '—',
                'curso_nome'           => ($matCp['nome_certificado'] ?: $matCp['curso_nome']) . ' — ' . ($cert['certificado_nome'] ?: 'Certificado'),
                'carga_horaria'        => (int)$matCp['carga_horaria_horas'],
                'data_conclusao'       => date('Y-m-d H:i:s'),
                'tipo_texto'           => 'participacao',
                'codigo_autenticidade' => $codigo,
                'valido'               => true,
            ]);
        }
    }
}

// 1. Tenta decodificar o código no padrão [CÓDIGO_CURSO]-[SEQ]
$partes = explode('-', $codigo);
if (count($partes) >= 2) {
    $seq = (int)end($partes);
    // Remove o último elemento (seq) para juntar o resto caso o código do curso contenha hífens
    array_pop($partes);
    $cursoCodigo = implode('-', $partes);

    if ($seq > 0 && !empty($cursoCodigo)) {
        // Busca na tabela matriculas
        $stmt = $db->prepare("
            SELECT m.id, m.concluido, m.data_conclusao, 
                   u.nome AS aluno_nome, u.documento AS aluno_documento,
                   c.titulo AS curso_nome, c.carga_horaria_horas, c.nome_certificado,
                   i.nome AS instrutor_nome, i.assinatura_url
            FROM matriculas m
            JOIN usuarios u ON m.aluno_id = u.id
            JOIN cursos c ON m.curso_id = c.id
            LEFT JOIN instrutores i ON c.instrutor_id = i.id
            WHERE m.id = ? AND c.codigo = ? AND m.concluido = 1
            LIMIT 1
        ");
        $stmt->execute([$seq, $cursoCodigo]);
        $cert = $stmt->fetch();

        if ($cert) {
            // Mesma regra usada na tela do aluno (api/aluno/curso.php): só é
            // "aprovado com sucesso" quem passou numa prova oficial (e_prova).
            // Quem só completou o quizz recebe "participou do treinamento".
            $stmtExam = $db->prepare('
                SELECT COUNT(*)
                FROM quiz_resposta qr
                JOIN aulas a ON qr.aula_id = a.id
                WHERE qr.matricula_id = ? AND a.e_prova = 1 AND qr.aprovado = 1
            ');
            $stmtExam->execute([$cert['id']]);
            $tipoTexto = ((int)$stmtExam->fetchColumn() > 0) ? 'aprovacao' : 'participacao';

            jsonOk([
                'tipo'                 => 'sistema',
                'cliente_nome'         => $cert['aluno_nome'],
                'documento'            => $cert['aluno_documento'] ?: '—',
                'curso_nome'           => $cert['nome_certificado'] ?: $cert['curso_nome'],
                'carga_horaria'        => (int)$cert['carga_horaria_horas'],
                'data_conclusao'       => $cert['data_conclusao'],
                'tipo_texto'           => $tipoTexto,
                'instrutor_nome'       => $cert['instrutor_nome'] ?: 'ActShare',
                'assinatura_url'       => $cert['assinatura_url'] ?: '',
                'codigo_autenticidade' => $codigo,
                'valido'               => true
            ]);
        }
    }
}

// 2. Se não localizou, tenta buscar na tabela de certificados manuais
$stmt = $db->prepare('SELECT * FROM certificados_manuais WHERE codigo_autenticidade = ? LIMIT 1');
$stmt->execute([$codigo]);
$certManual = $stmt->fetch();

if ($certManual) {
    jsonOk([
        'tipo'                 => 'manual',
        'cliente_nome'         => $certManual['cliente_nome'],
        'documento'            => '—',
        'curso_nome'           => $certManual['curso_nome'],
        'carga_horaria'        => (int)$certManual['carga_horaria'],
        'data_conclusao'       => $certManual['data_conclusao'] . ' 00:00:00',
        'tipo_texto'           => $certManual['tipo_texto'],
        'instrutor_nome'       => $certManual['instrutor_nome'],
        'assinatura_url'       => $certManual['assinatura_url'],
        'codigo_autenticidade' => $certManual['codigo_autenticidade'],
        'valido'               => true
    ]);
}

jsonError('Certificado não localizado ou inválido.', 404);
