<?php
// Execute: php tests/produtos-v17.php. Todas as alterações são revertidas.
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/produtos.php';
if (!in_array(DB_HOST, ['localhost', '127.0.0.1'])) throw new RuntimeException('Use somente um banco local para estes testes.');
$db = getDB(); $db->beginTransaction(); $checks = 0;
function check(bool $condition, string $message): void { global $checks; if (!$condition) throw new RuntimeException($message); $checks++; }
function record(PDO $db, string $table, array $values): int {
    $sql = 'INSERT INTO ' . $table . ' (' . implode(',', array_keys($values)) . ') VALUES (' . implode(',', array_fill(0, count($values), '?')) . ')';
    $db->prepare($sql)->execute(array_values($values)); return (int)$db->lastInsertId();
}
try {
    $aluno = record($db, 'usuarios', ['nome'=>'Teste V17', 'email'=>'v17-' . uniqid() . '@example.invalid', 'senha_hash'=>'sem-login', 'role'=>'aluno']);
    $outro = record($db, 'usuarios', ['nome'=>'Outro teste V17', 'email'=>'v17-' . uniqid() . '@example.invalid', 'senha_hash'=>'sem-login', 'role'=>'aluno']);
    $pesquisas = []; $perguntas = [];
    foreach (['treinamento','avaliacao','exame_exgl'] as $parte) {
        $pesquisas[$parte] = record($db, 'pesquisas', ['nome'=>'Teste ' . $parte, 'aplicavel_a'=>$parte]);
        $perguntas[$parte] = record($db, 'pesquisa_perguntas', ['pesquisa_id'=>$pesquisas[$parte], 'texto'=>'Como foi?']);
    }
    for ($modelo = 1; $modelo <= 5; $modelo++) {
        $id = record($db, 'cursos', ['titulo'=>'Teste modelo ' . $modelo, 'codigo'=>'TESTEV17' . $modelo]);
        $config = ['tipo_exgl'=>'QM','pesquisa_treinamento_id'=>$pesquisas['treinamento'], 'pesquisa_avaliacao_id'=>$pesquisas['avaliacao'], 'pesquisa_exame_id'=>$pesquisas['exame_exgl']];
        produtoSalvar($db, $id, ['modelo_produto'=>$modelo, 'componentes_config'=>$config]);
        $curso = produtoCurso($db, $id);
        $mid = record($db, 'matriculas', ['aluno_id'=>$aluno, 'curso_id'=>$id]); $matricula = ['id'=>$mid];
        $status = produtoStatus($db, $curso, $matricula);
        check(!$status['concluido'] && !$status['certificados'], 'Produto não pode nascer concluído.');
        check(($status['treinamento'] !== null) === in_array($modelo,[1,2,5]), 'Modelos 3 e 4 não têm treinamento.');
        if (in_array($modelo,[1,2,5])) {
            $mod = record($db, 'modulos', ['curso_id'=>$id, 'titulo'=>'Módulo']);
            $aula = record($db, 'aulas', ['modulo_id'=>$mod, 'titulo'=>'Aula']);
            record($db, 'progresso_aula', ['matricula_id'=>$mid, 'aula_id'=>$aula, 'concluida'=>1]);
            check(!produtoStatus($db,$curso,$matricula)['certificados'], 'Pesquisa bloqueia certificado do treinamento.');
            record($db, 'pesquisa_respostas', ['matricula_id'=>$mid, 'pergunta_id'=>$perguntas['treinamento'], 'nota'=>5, 'contexto'=>'']);
            $status = produtoStatus($db, $curso, $matricula);
            check(count($status['certificados']) === ($modelo === 2 ? 0 : 1), 'Produto 2 não emite certificado antes da avaliação.');
            if ($modelo === 1) { check($status['concluido'], 'Produto 1 conclui após treinamento e pesquisa.'); continue; }
            if ($modelo === 5) check(!$status['concluido'], 'Produto 5 exige os dois caminhos para concluir o produto.');
        }
        $exameId = (int)$status['exame']['id'];
        $tentativa = record($db, 'exame_tentativas', ['matricula_id'=>$mid, 'exame_curso_id'=>$exameId, 'finalizado_em'=>date('Y-m-d H:i:s'), 'resultado'=>'reprovado', 'total_questoes'=>2, 'acertos'=>0, 'erros'=>2, 'nao_respondidas'=>0]);
        if ($modelo === 2) {
            $status = produtoStatus($db,$curso,$matricula);
            check($status['certificados'][0]['tipo'] === 'participacao', 'Reprovado no Produto 2 recebe participação.');
        } else {
            $parte = $modelo === 3 ? 'avaliacao' : 'exame_exgl';
            $outroMid = record($db, 'matriculas', ['aluno_id'=>$outro, 'curso_id'=>$id]);
            record($db, 'pesquisa_respostas', ['matricula_id'=>$outroMid, 'pergunta_id'=>$perguntas[$parte], 'nota'=>5, 'contexto'=>'tentativa:' . $tentativa]);
            $status = produtoStatus($db,$curso,$matricula);
            check(!$status['exame']['pesquisa_ok'] && !isset($status['exame']['resultado']), 'Resposta de outro aluno não revela o resultado.');
            record($db, 'pesquisa_respostas', ['matricula_id'=>$mid, 'pergunta_id'=>$perguntas[$parte], 'nota'=>5, 'contexto'=>'tentativa:' . $tentativa]);
            $status = produtoStatus($db,$curso,$matricula);
            check(count($status['certificados']) === ($modelo === 5 ? 1 : 0), 'Reprovação não emite certificado de sucesso.');
            $segunda = record($db, 'exame_tentativas', ['matricula_id'=>$mid, 'exame_curso_id'=>$exameId, 'finalizado_em'=>date('Y-m-d H:i:s'), 'resultado'=>'aprovado', 'total_questoes'=>2, 'acertos'=>2, 'erros'=>0, 'nao_respondidas'=>0]);
            check(!produtoStatus($db,$curso,$matricula)['exame']['pesquisa_ok'], 'Segunda tentativa exige nova pesquisa.');
            record($db, 'pesquisa_respostas', ['matricula_id'=>$mid, 'pergunta_id'=>$perguntas[$parte], 'nota'=>5, 'contexto'=>'tentativa:' . $segunda]);
        }
        if ($modelo === 2) $db->prepare("UPDATE exame_tentativas SET resultado = 'aprovado' WHERE id = ?")->execute([$tentativa]);
        $status = produtoStatus($db,$curso,$matricula);
        check($status['concluido'] && end($status['certificados'])['tipo'] === 'sucesso', 'Aprovação e pesquisa liberam sucesso.');
        if ($modelo === 5) check(count($status['certificados']) === 2, 'Produto 5 emite dois certificados independentes.');
        try { produtoSalvar($db,$id,['modelo_produto'=>1,'componentes_config'=>[]]); throw new RuntimeException('Modelo de produto matriculado foi alterado.'); }
        catch (InvalidArgumentException $expected) { $checks++; }
    }
    // Pesquisa opcional e assuntos: produto independente com avaliação sem pesquisa.
    $id = record($db,'cursos',['titulo'=>'Sem pesquisa','codigo'=>'TESTEV17SP']);
    produtoSalvar($db,$id,['modelo_produto'=>3,'componentes_config'=>[]]);
    check(produtoPesquisaId($db,produtoCurso($db,$id),'avaliacao') === null,'Pesquisa pode ser omitida por produto.');
    $quiz = record($db,'quizzes',['nome'=>'Quiz independente']);
    record($db,'perguntas',['quiz_id'=>$quiz,'texto'=>'Pergunta','justificativa'=>'Explicação']);
    check((int)$db->query('SELECT COUNT(*) FROM perguntas WHERE quiz_id = ' . $quiz . ' AND aula_id IS NULL')->fetchColumn() === 1,'Quiz da biblioteca não depende de uma aula.');
    echo $checks . " verificações V17 passaram. Dados de teste revertidos.\n";
} finally { $db->rollBack(); }
