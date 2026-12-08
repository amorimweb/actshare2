<?php
require_once __DIR__ . '/produtos.php';
// Construtor de Produto — lado do aluno. Generaliza o antigo esquema fixo de
// 5 modelos (modelo_produto/componentes_config, ver includes/produtos.php)
// para produtos montados livremente a partir de componentes soltos
// (Treinamento, Avaliação/Exame, Pesquisa, Certificado), cada um com um
// nível de hierarquia: mesmo nível libera em qualquer ordem; nível N só
// libera quando TODOS os componentes do nível N-1 estiverem concluídos.
// Pesquisa/Certificado sempre esperam o componente irmão (depende_de_componente_id)
// concluir, além do próprio nível.
//
// Tudo aqui é aditivo: só entra em ação quando o Produto (cursos.id) tem
// linhas em produto_componentes. Produtos antigos (modelo_produto) e cursos
// avulsos continuam 100% pela lógica de includes/produtos.php.

function produtoTemComponentes(PDO $db, int $produtoId): bool {
    $s = $db->prepare('SELECT EXISTS(SELECT 1 FROM produto_componentes WHERE curso_id = ?)');
    $s->execute([$produtoId]);
    return (bool)$s->fetchColumn();
}

function produtoComponentes(PDO $db, int $produtoId): array {
    $s = $db->prepare("
        SELECT pc.*,
            CASE
                WHEN pc.tipo = 'treinamento' THEN pc.treinamento_curso_id
                WHEN pc.tipo = 'exame' THEN (SELECT ec.curso_id FROM exames_curso ec WHERE ec.id = pc.exame_id)
                ELSE NULL
            END AS resolved_curso_id,
            (SELECT titulo FROM cursos WHERE id = pc.treinamento_curso_id) AS treinamento_titulo,
            (SELECT ec.tipo FROM exames_curso ec WHERE ec.id = pc.exame_id) AS exame_tipo,
            (SELECT ec.nome FROM exames_curso ec WHERE ec.id = pc.exame_id) AS exame_nome,
            (SELECT nome FROM pesquisas WHERE id = pc.pesquisa_id) AS pesquisa_nome,
            (SELECT nome FROM certificado_templates WHERE id = pc.certificado_template_id) AS certificado_nome
        FROM produto_componentes pc
        WHERE pc.curso_id = ?
        ORDER BY pc.nivel_hierarquia, pc.ordem, pc.id
    ");
    $s->execute([$produtoId]);
    return $s->fetchAll();
}

// Produto (cursos.id) "dono" da matrícula — ela própria quando o aluno
// comprou este Produto diretamente, ou o Produto que concedeu acesso a este
// curso de origem como componente reaproveitado (ver produto_pai_id).
function produtoRaizDaMatricula(array $matricula): int {
    return (int)($matricula['produto_pai_id'] ?? 0) ?: (int)$matricula['curso_id'];
}

function produtoComponenteMatricula(PDO $db, int $alunoId, int $cursoId): ?array {
    $s = $db->prepare('SELECT * FROM matriculas WHERE aluno_id = ? AND curso_id = ? LIMIT 1');
    $s->execute([$alunoId, $cursoId]);
    return $s->fetch() ?: null;
}

function produtoComponenteConcluido(PDO $db, int $produtoId, array $componente, int $alunoId, array $todos): bool {
    switch ($componente['tipo']) {
        case 'treinamento':
            $mat = produtoComponenteMatricula($db, $alunoId, (int)$componente['resolved_curso_id']);
            if (!$mat) return false;
            $s = $db->prepare('
                SELECT COUNT(*) total, COALESCE(SUM(EXISTS(SELECT 1 FROM progresso_aula p WHERE p.aula_id = a.id AND p.matricula_id = ? AND p.concluida = 1)),0) feitas
                FROM aulas a JOIN modulos m ON m.id = a.modulo_id
                WHERE m.curso_id = ? AND a.e_prova = 0
            ');
            $s->execute([$mat['id'], $componente['resolved_curso_id']]);
            $r = $s->fetch();
            return (int)$r['total'] > 0 && (int)$r['feitas'] === (int)$r['total'];

        case 'exame':
            $mat = produtoComponenteMatricula($db, $alunoId, (int)$componente['resolved_curso_id']);
            if (!$mat) return false;
            $s = $db->prepare('SELECT 1 FROM exame_tentativas WHERE matricula_id = ? AND exame_curso_id = ? AND finalizado_em IS NOT NULL LIMIT 1');
            $s->execute([$mat['id'], $componente['exame_id']]);
            return (bool)$s->fetchColumn();

        case 'pesquisa':
            $raiz = produtoComponenteMatricula($db, $alunoId, $produtoId);
            if (!$raiz) return false;
            return produtoPesquisaOk($db, (int)$raiz['id'], (int)$componente['pesquisa_id'], 'produto_componente:' . $componente['id']);

        case 'certificado':
            if (!$componente['depende_de_componente_id']) return true;
            foreach ($todos as $c) {
                if ((int)$c['id'] === (int)$componente['depende_de_componente_id']) {
                    return produtoComponenteConcluido($db, $produtoId, $c, $alunoId, $todos);
                }
            }
            return true;
    }
    return false;
}

function produtoNivelLiberado(PDO $db, int $produtoId, int $alunoId, int $nivelAlvo, array $todos): bool {
    foreach ($todos as $c) {
        if ((int)$c['nivel_hierarquia'] < $nivelAlvo && !produtoComponenteConcluido($db, $produtoId, $c, $alunoId, $todos)) return false;
    }
    return true;
}

// Status completo de cada componente para esse aluno: concluído? liberado
// pra iniciar (nível anterior completo + dependência do irmão, se houver)?
function produtoComponentesStatus(PDO $db, int $produtoId, int $alunoId): array {
    $todos = produtoComponentes($db, $produtoId);
    $out = [];
    foreach ($todos as $c) {
        $concluido = produtoComponenteConcluido($db, $produtoId, $c, $alunoId, $todos);
        $liberado  = produtoNivelLiberado($db, $produtoId, $alunoId, (int)$c['nivel_hierarquia'], $todos);
        $dependeOk = true; $dependeTipo = null; $dependeMatriculaId = null;
        if (!empty($c['depende_de_componente_id'])) {
            foreach ($todos as $sib) {
                if ((int)$sib['id'] === (int)$c['depende_de_componente_id']) {
                    $dependeOk = produtoComponenteConcluido($db, $produtoId, $sib, $alunoId, $todos);
                    $dependeTipo = $sib['tipo'];
                    if ($sib['tipo'] === 'treinamento') {
                        $sibMat = produtoComponenteMatricula($db, $alunoId, (int)$sib['resolved_curso_id']);
                        $dependeMatriculaId = $sibMat ? (int)$sibMat['id'] : null;
                    }
                    break;
                }
            }
        }
        $out[] = $c + ['concluido' => $concluido, 'pode_iniciar' => $liberado && $dependeOk, 'depende_tipo' => $dependeTipo, 'depende_matricula_id' => $dependeMatriculaId];
    }
    $final = true;
    foreach ($out as $o) if (!$o['concluido']) { $final = false; break; }
    return ['componentes' => $out, 'concluido' => $final];
}

// Atualiza progresso_total/concluido da matrícula do Produto (igual
// produtoRecalcular/recalcularConclusaoMatricula fazem pro modelo antigo).
function produtoComponentesRecalcular(PDO $db, int $produtoId, int $alunoId): array {
    $status = produtoComponentesStatus($db, $produtoId, $alunoId);
    $total = count($status['componentes']);
    $feitos = count(array_filter($status['componentes'], fn($c) => $c['concluido']));
    $percentual = $total ? (int)round($feitos * 100 / $total) : 100;

    $raiz = produtoComponenteMatricula($db, $alunoId, $produtoId);
    if ($raiz) {
        $db->prepare('UPDATE matriculas SET progresso_total = ?, concluido = ?, data_conclusao = IF(? = 1, COALESCE(data_conclusao, NOW()), data_conclusao) WHERE id = ?')
           ->execute([$percentual, (int)$status['concluido'], (int)$status['concluido'], $raiz['id']]);
    }
    return ['percentual' => $percentual, 'concluido' => (int)$status['concluido']] + $status;
}

// Usado em api/aluno/exame.php: esse exame específico (por exame_curso_id)
// já pode ser iniciado para este aluno nesse Produto? null = não é um
// componente conhecido deste Produto (deixa a checagem antiga decidir).
function produtoComponenteExamePodeIniciar(PDO $db, int $produtoId, int $alunoId, int $exameCursoId): ?bool {
    $status = produtoComponentesStatus($db, $produtoId, $alunoId);
    foreach ($status['componentes'] as $c) {
        if ($c['tipo'] === 'exame' && (int)$c['exame_id'] === $exameCursoId) return $c['pode_iniciar'];
    }
    return null;
}

// Usado em api/aluno/satisfacao.php: dados de um componente de pesquisa
// específico (por id do componente) para este aluno.
function produtoComponentePesquisaInfo(PDO $db, int $produtoId, int $alunoId, int $componenteId): ?array {
    $status = produtoComponentesStatus($db, $produtoId, $alunoId);
    foreach ($status['componentes'] as $c) {
        if ((int)$c['id'] === $componenteId && $c['tipo'] === 'pesquisa') return $c;
    }
    return null;
}

// Usado em views/certificado-produto.php: dados de um componente de
// certificado específico (por id do componente) para este aluno.
function produtoComponenteCertificadoInfo(PDO $db, int $produtoId, int $alunoId, int $componenteId): ?array {
    $status = produtoComponentesStatus($db, $produtoId, $alunoId);
    foreach ($status['componentes'] as $c) {
        if ((int)$c['id'] === $componenteId && $c['tipo'] === 'certificado') return $c;
    }
    return null;
}

// Tipos de exame (AVALIACAO/QM/AU/EM/TL) cujo componente aponta pro próprio
// Produto — usados pra já deixar liberados/selecionados na matrícula raiz
// no momento da compra (sem precisar de matrícula secundária).
function produtoComponentesExamesProprios(PDO $db, int $produtoId): array {
    $tipos = [];
    foreach (produtoComponentes($db, $produtoId) as $c) {
        if ($c['tipo'] === 'exame' && (int)$c['resolved_curso_id'] === $produtoId) {
            $s = $db->prepare('SELECT tipo FROM exames_curso WHERE id = ?');
            $s->execute([$c['exame_id']]);
            if ($tipo = $s->fetchColumn()) $tipos[] = $tipo;
        }
    }
    return array_values(array_unique($tipos));
}

// Equivalente a produtoResultadoTentativa() (includes/produtos.php) para
// exames que são componente de um Produto montado no construtor: acha a
// Pesquisa que depende deste componente de exame (se houver) e usa a
// matrícula do Produto (raiz) — não a do curso de origem do exame — pra
// checar se ela já foi respondida.
function produtoComponenteResultadoTentativa(PDO $db, array $tentativa, int $produtoId, int $alunoId): array {
    $todos = produtoComponentes($db, $produtoId);
    $exameComponente = null;
    foreach ($todos as $c) {
        if ($c['tipo'] === 'exame' && (int)$c['exame_id'] === (int)$tentativa['exame_curso_id']) { $exameComponente = $c; break; }
    }
    $pesquisaOk = true;
    if ($exameComponente) {
        foreach ($todos as $c) {
            if ($c['tipo'] === 'pesquisa' && (int)($c['depende_de_componente_id'] ?? 0) === (int)$exameComponente['id']) {
                $raiz = produtoComponenteMatricula($db, $alunoId, $produtoId);
                $pesquisaOk = $raiz ? produtoPesquisaOk($db, (int)$raiz['id'], (int)$c['pesquisa_id'], 'produto_componente:' . $c['id']) : false;
                break;
            }
        }
    }
    if (!$pesquisaOk) return ['pesquisa_pendente' => true, 'tentativa_id' => (int)$tentativa['id']];
    $total = (int)$tentativa['total_questoes'];
    return [
        'pesquisa_pendente' => false, 'tentativa_id' => (int)$tentativa['id'], 'resultado' => $tentativa['resultado'],
        'acertos' => (int)$tentativa['acertos'], 'total_questoes' => $total, 'erros' => (int)$tentativa['erros'],
        'nao_respondidas' => (int)$tentativa['nao_respondidas'], 'percentual' => $total ? round(100 * $tentativa['acertos'] / $total, 1) : 0,
        'prazo_retake_ate' => $tentativa['prazo_retake_ate'], 'codigo_certificado' => $tentativa['codigo_certificado'],
        'exame_tipo' => $tentativa['exame_tipo'],
    ];
}

// Concede (na compra) as matrículas secundárias necessárias para os
// componentes de Treinamento/Exame que apontam para um curso DIFERENTE do
// Produto comprado — mesmo princípio dos Combos (combo_id), mas aqui
// marcado via produto_pai_id. Não mexe na matrícula do próprio Produto.
function produtoComponentesLiberarAcessosSecundarios(PDO $db, int $alunoId, int $produtoId, string $dataFimAcesso, int $vagas): void {
    $porCurso = []; // cursoId => ['exames' => [tipos]]
    foreach (produtoComponentes($db, $produtoId) as $c) {
        $resolvido = (int)($c['resolved_curso_id'] ?? 0);
        if (!$resolvido || $resolvido === $produtoId) continue;
        if ($c['tipo'] === 'treinamento') {
            $porCurso[$resolvido]['exames'] = $porCurso[$resolvido]['exames'] ?? [];
        } elseif ($c['tipo'] === 'exame') {
            $s = $db->prepare('SELECT tipo FROM exames_curso WHERE id = ?');
            $s->execute([$c['exame_id']]);
            if ($tipo = $s->fetchColumn()) $porCurso[$resolvido]['exames'][] = $tipo;
        }
    }
    foreach ($porCurso as $cursoId => $info) {
        $exames = array_values(array_unique($info['exames']));
        $comProva = $exames ? 1 : 0;
        $examesSel = $exames ? implode(',', $exames) : null;
        if ($vagas === 1) {
            $s = $db->prepare('
                INSERT INTO matriculas (aluno_id, curso_id, data_fim_acesso, vagas_usadas, vagas_totais, participante, com_prova, exames_selecionados, produto_pai_id)
                VALUES (?, ?, ?, 1, NULL, 0, ?, ?, ?)
                ON DUPLICATE KEY UPDATE data_fim_acesso = VALUES(data_fim_acesso), com_prova = VALUES(com_prova), exames_selecionados = VALUES(exames_selecionados), produto_pai_id = VALUES(produto_pai_id)
            ');
            $s->execute([$alunoId, $cursoId, $dataFimAcesso, $comProva, $examesSel, $produtoId]);
        } else {
            $s = $db->prepare('
                INSERT INTO matriculas (aluno_id, curso_id, data_fim_acesso, vagas_usadas, vagas_totais, participante, com_prova, exames_selecionados, produto_pai_id)
                VALUES (?, ?, ?, 0, ?, 0, ?, ?, ?)
                ON DUPLICATE KEY UPDATE vagas_totais = VALUES(vagas_totais), data_fim_acesso = VALUES(data_fim_acesso), com_prova = VALUES(com_prova), exames_selecionados = VALUES(exames_selecionados), produto_pai_id = VALUES(produto_pai_id)
            ');
            $s->execute([$alunoId, $cursoId, $dataFimAcesso, $vagas, $comProva, $examesSel, $produtoId]);
        }
    }
}
