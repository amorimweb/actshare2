-- Lote V17 — Fase 4: UX do Aluno/Gestor (aditivo)
-- Ver docs/plano-v17.md seção 5.

SET NAMES utf8mb4;

-- "Comprar mais prazo": item de pedido especial que, ao ser pago, estende
-- data_fim_acesso de uma matrícula já existente em vez de criar uma
-- matrícula nova. curso_id/combo_id ficam NULL nesse tipo de item.
ALTER TABLE itens_pedido
  ADD COLUMN IF NOT EXISTS matricula_extensao_id INT UNSIGNED DEFAULT NULL AFTER combo_id,
  ADD COLUMN IF NOT EXISTS meses_extensao INT UNSIGNED DEFAULT NULL AFTER matricula_extensao_id;

ALTER TABLE itens_pedido
  ADD CONSTRAINT fk_item_matricula_extensao FOREIGN KEY (matricula_extensao_id) REFERENCES matriculas (id) ON DELETE CASCADE;
