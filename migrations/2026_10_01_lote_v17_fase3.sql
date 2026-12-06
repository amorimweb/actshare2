-- Lote V17 — Fase 3: motor de regras (aditivo)
-- Ver docs/plano-v17.md seção 4 para o detalhamento da fase.

SET NAMES utf8mb4;

-- Código de certificado do Exame Exemplar Global, gerado só quando aprovado
-- (api/aluno/exame_finalizar.php). Mesma convenção já usada em
-- avaliacao_tentativas.codigo_certificado (ainda não usada - este é o
-- primeiro fluxo a de fato gerar certificado de exame).
ALTER TABLE exame_tentativas
  ADD COLUMN IF NOT EXISTS codigo_certificado VARCHAR(50) DEFAULT NULL AFTER resultado;
