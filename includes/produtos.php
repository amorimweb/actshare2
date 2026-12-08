<?php
// Configuração e decisão dos cinco modelos. Cursos legados não são convertidos.
function produtoConfig(array $curso): array {
    return json_decode($curso['componentes_config'] ?? '{}', true) ?: [];
}
function produtoCurso(PDO $db, int $id): array {
    $s = $db->prepare('SELECT * FROM cursos WHERE id = ?'); $s->execute([$id]);
    return $s->fetch() ?: [];
}
function produtoTiposExame(array $curso): array {
    $modelo = (int)($curso['modelo_produto'] ?? 0);
    if (in_array($modelo, [2, 3])) return ['AVALIACAO'];
    if (in_array($modelo, [4, 5])) return [produtoConfig($curso)['tipo_exgl'] ?? 'QM'];
    return [];
}
function produtoSalvar(PDO $db, int $id, array $body): void {
    if (!array_key_exists('modelo_produto', $body)) return;
    $modelo = (int)$body['modelo_produto'];
    if ($modelo < 1 || $modelo > 5) throw new InvalidArgumentException('Escolha um dos cinco modelos de produto.');
    $s = $db->prepare('SELECT COUNT(*) FROM matriculas WHERE curso_id = ?'); $s->execute([$id]);
    $old = produtoCurso($db, $id);
    if ((int)$s->fetchColumn() && (int)($old['modelo_produto'] ?? 0) !== $modelo) {
        throw new InvalidArgumentException('Este produto já tem matrículas. Crie outro produto para mudar o modelo sem alterar os direitos dos alunos.');
    }
    $config = $body['componentes_config'] ?? [];
    if (!is_array($config)) throw new InvalidArgumentException('Configuração de componentes inválida.');
    $clean = ['tipo_exgl' => $config['tipo_exgl'] ?? 'QM'];
    if (!in_array($clean['tipo_exgl'], ['QM','AU','EM','TL'])) throw new InvalidArgumentException('Tipo EXGL inválido.');
    foreach (['treinamento','avaliacao','exame'] as $part) {
        $key = 'pesquisa_' . $part . '_id'; $value = (int)($config[$key] ?? 0);
        if ($value) {
            $s = $db->prepare('SELECT aplicavel_a FROM pesquisas WHERE id = ?'); $s->execute([$value]);
            if ($s->fetchColumn() !== ($part === 'exame' ? 'exame_exgl' : $part)) throw new InvalidArgumentException('Escolha uma pesquisa compatível com o componente ' . $part . '.');
        }
        $clean[$key] = $value ?: null;
        $clean['descricao_' . $part] = trim($config['descricao_' . $part] ?? '');
    }
    foreach (['participacao','sucesso','exgl'] as $part) {
        $key = 'certificado_' . $part . '_id'; $value = (int)($config[$key] ?? 0);
        if ($value) {
            $s = $db->prepare('SELECT tipo, layout_base FROM certificado_templates WHERE id = ? AND ativo = 1'); $s->execute([$value]); $t = $s->fetch();
            if (!$t || $t['tipo'] !== ($part === 'participacao' ? 'participacao' : 'sucesso') || ($part === 'exgl' && $t['layout_base'] !== 'exgl')) throw new InvalidArgumentException('Certificado incompatível com o componente ' . $part . '.');
        }
        $clean[$key] = $value ?: null;
        $clean['descricao_certificado_' . $part] = trim($config['descricao_certificado_' . $part] ?? '');
    }
    $db->prepare('UPDATE cursos SET modelo_produto = ?, componentes_config = ? WHERE id = ?')->execute([$modelo, json_encode($clean, JSON_UNESCAPED_UNICODE), $id]);
    $tipos = produtoTiposExame(['modelo_produto' => $modelo, 'componentes_config' => json_encode($clean)]);
    $db->prepare('UPDATE exames_curso SET ativo = 0 WHERE curso_id = ?')->execute([$id]);
    foreach ($tipos as $tipo) {
        $db->prepare('INSERT INTO exames_curso (curso_id, tipo, preco, ativo) VALUES (?, ?, 0, 1) ON DUPLICATE KEY UPDATE ativo = 1, preco = 0')->execute([$id, $tipo]);
    }
}
function produtoPublico(array $curso): array {
    if ((getAuthUser()['role'] ?? '') !== 'admin') {
        $config = produtoConfig($curso);
        foreach (array_keys($config) as $key) if (str_starts_with($key, 'descricao_')) unset($config[$key]);
        $curso['componentes_config'] = json_encode($config);
    }
    return $curso;
}
function produtoPesquisaId(PDO $db, array $curso, string $parte): ?int {
    if ((int)($curso['modelo_produto'] ?? 0) === 2 && $parte === 'avaliacao') return null;
    if (!empty($curso['modelo_produto'])) return (int)(produtoConfig($curso)['pesquisa_' . $parte . '_id'] ?? 0) ?: null;
    if ($parte === 'treinamento') return 1;
    $s = $db->query("SELECT id FROM pesquisas WHERE aplicavel_a = 'exame_exgl' ORDER BY id LIMIT 1");
    return (int)$s->fetchColumn() ?: null;
}
function produtoResultadoTentativa(PDO $db, array $tentativa, array $curso): array {
    $parte = $tentativa['exame_tipo'] === 'AVALIACAO' ? 'avaliacao' : 'exame';
    $ok = produtoPesquisaOk($db, (int)$tentativa['matricula_id'], produtoPesquisaId($db, $curso, $parte), 'tentativa:' . $tentativa['id']);
    if (!$ok) return ['pesquisa_pendente' => true, 'tentativa_id' => (int)$tentativa['id']];
    $total = (int)$tentativa['total_questoes'];
    return ['pesquisa_pendente' => false, 'tentativa_id' => (int)$tentativa['id'], 'resultado' => $tentativa['resultado'],
        'acertos' => (int)$tentativa['acertos'], 'total_questoes' => $total, 'erros' => (int)$tentativa['erros'],
        'nao_respondidas' => (int)$tentativa['nao_respondidas'], 'percentual' => $total ? round(100 * $tentativa['acertos'] / $total, 1) : 0,
        'prazo_retake_ate' => $tentativa['prazo_retake_ate'], 'codigo_certificado' => $tentativa['codigo_certificado'],
        'exame_tipo' => $tentativa['exame_tipo'], 'modelo' => (int)($curso['modelo_produto'] ?? 0),
        'certificado_tipo' => $tentativa['resultado'] === 'aprovado' ? 'sucesso' : ((int)($curso['modelo_produto'] ?? 0) === 2 ? 'participacao' : null)];
}
function produtoPesquisaOk(PDO $db, int $matriculaId, ?int $pesquisaId, string $contexto = ''): bool {
    if (!$pesquisaId) return true;
    $s = $db->prepare('SELECT COUNT(*) FROM pesquisa_perguntas pp WHERE pp.pesquisa_id = ? AND NOT EXISTS (SELECT 1 FROM pesquisa_respostas pr WHERE pr.pergunta_id = pp.id AND pr.matricula_id = ? AND pr.contexto = ?)');
    $s->execute([$pesquisaId, $matriculaId, $contexto]); return (int)$s->fetchColumn() === 0;
}
function produtoTreinamentoStatus(PDO $db, array $curso, int $matriculaId): array {
    $s = $db->prepare('SELECT COUNT(*) total, COALESCE(SUM(EXISTS(SELECT 1 FROM progresso_aula p WHERE p.aula_id = a.id AND p.matricula_id = ? AND p.concluida = 1)),0) feitas FROM aulas a JOIN modulos m ON m.id = a.modulo_id WHERE m.curso_id = ? AND a.e_prova = 0');
    $s->execute([$matriculaId, $curso['id']]); $r = $s->fetch();
    $aulas = (int)$r['total'] > 0 && (int)$r['feitas'] === (int)$r['total'];
    $pesquisa = produtoPesquisaOk($db, $matriculaId, produtoPesquisaId($db, $curso, 'treinamento'));
    return ['aulas_completas' => $aulas, 'pesquisa_ok' => $pesquisa, 'concluido' => $aulas && $pesquisa, 'percentual' => $r['total'] ? (int)round($r['feitas'] * 100 / $r['total']) : 0];
}
function produtoStatus(PDO $db, array $curso, array $matricula): array {
    $modelo = (int)$curso['modelo_produto']; $id = (int)$matricula['id'];
    $treino = in_array($modelo, [1,2,5]) ? produtoTreinamentoStatus($db, $curso, $id) : null;
    $certs = [];
    if ($treino && $treino['concluido'] && in_array($modelo, [1,5])) $certs[] = ['parte' => 'treinamento', 'tipo' => 'participacao'];
    $exame = null;
    if ($modelo !== 1) {
        $tipo = produtoTiposExame($curso)[0];
        $s = $db->prepare('SELECT * FROM exames_curso WHERE curso_id = ? AND tipo = ? AND ativo = 1'); $s->execute([$curso['id'], $tipo]); $ec = $s->fetch();
        if ($ec) {
            $s = $db->prepare('SELECT * FROM exame_tentativas WHERE matricula_id = ? AND exame_curso_id = ? AND finalizado_em IS NOT NULL ORDER BY id DESC LIMIT 1'); $s->execute([$id, $ec['id']]); $tentativa = $s->fetch();
            $parte = in_array($modelo,[2,3]) ? 'avaliacao' : 'exame';
            $pesquisa = !$tentativa || produtoPesquisaOk($db, $id, produtoPesquisaId($db, $curso, $parte), 'tentativa:' . $tentativa['id']);
            $exame = ['id' => (int)$ec['id'], 'tipo' => $tipo, 'finalizado' => (bool)$tentativa, 'pesquisa_ok' => $pesquisa, 'tentativa_id' => $tentativa ? (int)$tentativa['id'] : null, 'pode_iniciar' => $modelo !== 2 || $treino['concluido']];
            if ($tentativa && $pesquisa) {
                $exame['resultado'] = $tentativa['resultado'];
                $exame['acertos'] = (int)$tentativa['acertos']; $exame['total_questoes'] = (int)$tentativa['total_questoes'];
                if ($tentativa['resultado'] === 'aprovado' || $modelo === 2) $certs[] = ['parte' => $parte, 'tipo' => $tentativa['resultado'] === 'aprovado' ? 'sucesso' : 'participacao', 'tentativa_id' => (int)$tentativa['id']];
            }
        }
    }
    $final = $modelo === 1 ? (bool)$treino['concluido'] : ($exame && $exame['finalizado'] && $exame['pesquisa_ok'] && ($modelo !== 5 || $treino['concluido']));
    return ['modelo' => $modelo, 'treinamento' => $treino, 'exame' => $exame, 'certificados' => $certs, 'concluido' => $final];
}
function produtoRecalcular(PDO $db, array $curso, array $matricula): array {
    $status = produtoStatus($db, $curso, $matricula);
    $percentual = $status['treinamento']['percentual'] ?? ($status['exame']['finalizado'] ? 100 : 0);
    $db->prepare('UPDATE matriculas SET progresso_total = ?, concluido = ?, data_conclusao = IF(? = 1, COALESCE(data_conclusao,NOW()), data_conclusao) WHERE id = ?')->execute([$percentual, (int)$status['concluido'], (int)$status['concluido'], $matricula['id']]);
    return ['percentual' => $percentual, 'concluido' => (int)$status['concluido'], 'aulas_completas' => $status['treinamento']['aulas_completas'] ?? false, 'pesquisa_ok' => $status['treinamento']['pesquisa_ok'] ?? true];
}
function produtoVerificarAcesso(PDO $db, array $matricula): void {
    if (!empty($matricula['data_fim_acesso']) && strtotime($matricula['data_fim_acesso']) < time()) jsonError('O prazo de acesso a este produto terminou.', 403);
    // Curso Inativo: bloqueia mesmo para quem já está matriculado (diferente
    // de "Indisponível na loja", que só some do catálogo mas segue acessível).
    $cursoAcesso = produtoCurso($db, (int)$matricula['curso_id']);
    if (empty($cursoAcesso['ativo'])) jsonError('Este produto está inativo e não pode mais ser utilizado.', 403);
    if (!empty($matricula['combo_id'])) {
        $s = $db->prepare('SELECT nivel_hierarquia FROM combo_itens WHERE combo_id = ? AND curso_id = ?'); $s->execute([$matricula['combo_id'], $matricula['curso_id']]); $nivel = (int)$s->fetchColumn();
        $s = $db->prepare('SELECT c.titulo FROM combo_itens ci JOIN cursos c ON c.id = ci.curso_id WHERE ci.combo_id = ? AND ci.nivel_hierarquia < ? AND NOT EXISTS(SELECT 1 FROM matriculas m WHERE m.aluno_id = ? AND m.curso_id = ci.curso_id AND m.concluido = 1)');
        $s->execute([$matricula['combo_id'], $nivel, $matricula['aluno_id']]); $pendentes = $s->fetchAll();
        if ($pendentes) jsonError('Conclua os produtos dos níveis anteriores: ' . implode(', ', array_column($pendentes, 'titulo')), 403);
        return;
    }
    // Construtor de Produto: o componente (Treinamento/Exame) cujo curso de
    // origem é esta matrícula só libera quando os componentes de nível
    // anterior do Produto estiverem concluídos.
    require_once __DIR__ . '/produto_componentes.php';
    $produtoId = produtoRaizDaMatricula($matricula);
    if (!produtoTemComponentes($db, $produtoId)) return;
    $todos = produtoComponentes($db, $produtoId);
    foreach ($todos as $c) {
        if (in_array($c['tipo'], ['treinamento', 'exame'], true) && (int)$c['resolved_curso_id'] === (int)$matricula['curso_id']) {
            if (!produtoNivelLiberado($db, $produtoId, (int)$matricula['aluno_id'], (int)$c['nivel_hierarquia'], $todos)) {
                jsonError('Conclua os componentes do nível anterior deste produto antes de acessar este.', 403);
            }
            break;
        }
    }
}
function produtoVerificarAula(PDO $db, int $matriculaId, int $aulaId, int $alunoId): array {
    $s = $db->prepare('SELECT m.* FROM matriculas m JOIN modulos mo ON mo.curso_id = m.curso_id JOIN aulas a ON a.modulo_id = mo.id WHERE m.id = ? AND m.aluno_id = ? AND a.id = ?');
    $s->execute([$matriculaId, $alunoId, $aulaId]); $matricula = $s->fetch();
    if (!$matricula) jsonError('Aula não pertence à sua matrícula.', 403);
    produtoVerificarAcesso($db, $matricula);
    $curso = produtoCurso($db, (int)$matricula['curso_id']);
    if (!empty($curso['modelo_produto'])) {
        if (in_array((int)$curso['modelo_produto'], [3,4])) jsonError('Este produto não possui treinamento.', 403);
        $s = $db->prepare('SELECT a.id, a.tipo, a.e_prova FROM aulas a JOIN modulos mo ON mo.id = a.modulo_id WHERE mo.curso_id = ? ORDER BY mo.ordem, mo.id, a.ordem, a.id'); $s->execute([$curso['id']]);
        foreach ($s->fetchAll() as $a) {
            if ((int)$a['id'] === $aulaId) { if ($a['e_prova']) jsonError('Abra a avaliação na página do produto.', 403); break; }
            if ($a['tipo'] === 'quiz' && !$a['e_prova']) {
                $st = $db->prepare('SELECT 1 FROM progresso_aula WHERE matricula_id = ? AND aula_id = ? AND concluida = 1'); $st->execute([$matriculaId, $a['id']]);
                if (!$st->fetchColumn()) jsonError('Finalize o quiz anterior antes de avançar.', 403);
            }
        }
    }
    return $curso;
}
