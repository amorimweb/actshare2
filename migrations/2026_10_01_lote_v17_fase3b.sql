-- Lote V17 — Fase 3 (continuação): pesquisa própria do Exame Exemplar Global
-- Ver docs/plano-v17.md seção 4.

SET NAMES utf8mb4;

-- Cada pesquisa agora declara se é a pesquisa do Treinamento (comportamento
-- atual, id=1 = Pesquisa Padrão) ou a pesquisa do Exame Exemplar Global
-- (compartilhada entre QM/AU/EM/TL — texto do escopo: "pode haver um
-- questionário compartilhado... cada resposta vinculada à unidade
-- correspondente", por isso pesquisa_respostas.contexto, criado na Fase 1,
-- guarda o exame_curso_id da tentativa).
ALTER TABLE pesquisas
  ADD COLUMN IF NOT EXISTS aplicavel_a ENUM('treinamento','exame_exgl') NOT NULL DEFAULT 'treinamento' AFTER nome;

UPDATE pesquisas SET aplicavel_a = 'treinamento' WHERE id = 1;
