-- Lote V17 — Fase 1: fundação de dados (aditivo, não quebra nada existente)
-- Ver docs/plano-v17.md para o plano completo e os pontos ainda em aberto.

SET NAMES utf8mb4;

-- Item V17: unidade de competência EM (Environmental Management / ISO 14001),
-- confirmada pelo cliente como a 4ª sigla da Exemplar Global ao lado de
-- QM (ISO 9001), AU (ISO 19011) e TL (liderança de equipe).
ALTER TABLE exames_curso
  MODIFY COLUMN tipo ENUM('AVALIACAO','QM','AU','EM','TL') NOT NULL;

-- Agrupamento das perguntas do Exame Exemplar Global (e futuramente da
-- Avaliação) em "Assunto", pra montar a prova escolhendo quantas perguntas
-- de cada assunto entram — a legenda do assunto não aparece pro aluno.
CREATE TABLE IF NOT EXISTS exame_assuntos (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  exame_curso_id  INT UNSIGNED NOT NULL,
  nome            VARCHAR(150) NOT NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY fk_assunto_exame (exame_curso_id),
  CONSTRAINT fk_assunto_exame FOREIGN KEY (exame_curso_id) REFERENCES exames_curso (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE exame_perguntas
  ADD COLUMN IF NOT EXISTS assunto_id INT UNSIGNED DEFAULT NULL AFTER exame_curso_id,
  ADD CONSTRAINT fk_exameperg_assunto FOREIGN KEY (assunto_id) REFERENCES exame_assuntos (id) ON DELETE SET NULL;

-- Pesquisas de satisfação nomeadas e reutilizáveis (hoje só existe UMA
-- pesquisa global em pesquisa_perguntas). "Pesquisa Padrão" recebe as
-- perguntas já cadastradas, preservando o que já existe.
CREATE TABLE IF NOT EXISTS pesquisas (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nome        VARCHAR(150) NOT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO pesquisas (id, nome) VALUES (1, 'Pesquisa Padrão')
  ON DUPLICATE KEY UPDATE nome = nome;

ALTER TABLE pesquisa_perguntas
  ADD COLUMN IF NOT EXISTS pesquisa_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id,
  ADD CONSTRAINT fk_pesqperg_pesquisa FOREIGN KEY (pesquisa_id) REFERENCES pesquisas (id) ON DELETE CASCADE;

-- Contexto da resposta: permite responder a pesquisa separadamente para o
-- Treinamento e para o Exame EXGL do mesmo produto (hoje a UNIQUE KEY
-- (matricula_id, pergunta_id) impediria isso). '' (vazio) = comportamento
-- atual (uma resposta por matrícula/pergunta) — importante ser NOT NULL
-- com default fixo, e não NULL: numa UNIQUE KEY o MySQL/MariaDB trata cada
-- NULL como distinto dos demais, o que quebraria o INSERT ... ON DUPLICATE
-- KEY UPDATE que a Pesquisa de Satisfação já usa hoje (passaria a duplicar
-- resposta a cada novo envio em vez de atualizar).
ALTER TABLE pesquisa_respostas
  DROP INDEX uq_mat_perg,
  ADD COLUMN IF NOT EXISTS contexto VARCHAR(40) NOT NULL DEFAULT '' AFTER pergunta_id,
  ADD UNIQUE KEY uq_mat_perg_contexto (matricula_id, pergunta_id, contexto);

-- Gerador/Editor de Certificados: templates reutilizáveis entre produtos,
-- por layout base (ActShare ou Exemplar Global) e tipo (Participação ou
-- Sucesso). Os campos certificado_template_url/certificado_config em
-- `cursos` continuam funcionando — certificado_template_id é a migração
-- gradual, só usado quando preenchido.
CREATE TABLE IF NOT EXISTS certificado_templates (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nome           VARCHAR(150) NOT NULL,
  layout_base    ENUM('actshare','exgl') NOT NULL DEFAULT 'actshare',
  tipo           ENUM('participacao','sucesso') NOT NULL DEFAULT 'participacao',
  html_template  LONGTEXT DEFAULT NULL,
  ativo          TINYINT(1) NOT NULL DEFAULT 1,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE cursos
  ADD COLUMN IF NOT EXISTS certificado_template_id INT UNSIGNED DEFAULT NULL AFTER certificado_liberacao,
  ADD CONSTRAINT fk_curso_certtemplate FOREIGN KEY (certificado_template_id) REFERENCES certificado_templates (id) ON DELETE SET NULL;

ALTER TABLE exames_curso
  ADD COLUMN IF NOT EXISTS certificado_template_id INT UNSIGNED DEFAULT NULL AFTER ativo,
  ADD CONSTRAINT fk_exame_certtemplate FOREIGN KEY (certificado_template_id) REFERENCES certificado_templates (id) ON DELETE SET NULL;

-- Combo com hierarquia de níveis: produtos do mesmo nível liberam juntos;
-- nível N só libera quando todos os produtos do nível N-1 estiverem
-- concluídos. Padrão 1 = sem hierarquia (comportamento atual).
ALTER TABLE combo_itens
  ADD COLUMN IF NOT EXISTS nivel_hierarquia INT UNSIGNED NOT NULL DEFAULT 1 AFTER ordem;

-- Desconto PIX por produto: frase exibida no carrinho + percentual.
ALTER TABLE cursos
  ADD COLUMN IF NOT EXISTS frase_desconto_pix VARCHAR(250) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS percentual_desconto_pix DECIMAL(5,2) DEFAULT NULL;

-- "Comprar mais prazo": texto explicativo + as 2 opções de preço/prazo,
-- editáveis em Configurações. Chaves achatadas (mesmo padrão de
-- desconto_progressivo_faixaN_*), não um blob JSON — reaproveitado em toda
-- a plataforma, não é por produto.
INSERT INTO configuracoes (chave, valor) VALUES
  ('comprar_mais_prazo_texto',        'Comprando mais tempo, você garante acesso estendido ao treinamento.'),
  ('comprar_mais_prazo_opcao1_meses', '1'),
  ('comprar_mais_prazo_opcao1_preco', '50'),
  ('comprar_mais_prazo_opcao2_meses', '3'),
  ('comprar_mais_prazo_opcao2_preco', '100')
ON DUPLICATE KEY UPDATE valor = valor;
