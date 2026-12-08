-- Construtor de Produto (arrasta/monta componentes com nível de hierarquia).
-- Generaliza o que já existia em combo_itens (curso_id/exame_id + nivel_hierarquia),
-- só que escopado a um Produto (cursos.id) em vez de a um Combo, e aceitando
-- também Pesquisa e Certificado como peças soltas, não só Treinamento/Exame.
CREATE TABLE IF NOT EXISTS produto_componentes (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    curso_id INT UNSIGNED NOT NULL COMMENT 'O Produto dono desta lista de componentes',
    tipo ENUM('treinamento','exame','pesquisa','certificado') NOT NULL,
    -- Só um destes é preenchido, de acordo com o tipo:
    treinamento_curso_id INT UNSIGNED NULL COMMENT 'tipo=treinamento: outro cursos.id (aulas/quizz). Pode ser o próprio produto.',
    exame_id INT UNSIGNED NULL COMMENT 'tipo=exame: exames_curso.id (Avaliação ou Exame EXGL já cadastrado)',
    pesquisa_id INT UNSIGNED NULL COMMENT 'tipo=pesquisa: pesquisas.id',
    certificado_template_id INT UNSIGNED NULL COMMENT 'tipo=certificado: certificado_templates.id (certificado do produto como um todo)',
    depende_de_componente_id INT UNSIGNED NULL COMMENT 'tipo=pesquisa/certificado: aponta pro componente irmão (treinamento/exame) que precisa estar concluído antes',
    nivel_hierarquia INT UNSIGNED NOT NULL DEFAULT 1,
    ordem INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_curso (curso_id),
    KEY idx_treinamento (treinamento_curso_id),
    KEY idx_exame (exame_id),
    KEY idx_pesquisa (pesquisa_id),
    KEY idx_certificado (certificado_template_id),
    KEY idx_depende (depende_de_componente_id),
    CONSTRAINT fk_pc_curso FOREIGN KEY (curso_id) REFERENCES cursos(id) ON DELETE CASCADE,
    CONSTRAINT fk_pc_treinamento FOREIGN KEY (treinamento_curso_id) REFERENCES cursos(id) ON DELETE CASCADE,
    CONSTRAINT fk_pc_exame FOREIGN KEY (exame_id) REFERENCES exames_curso(id) ON DELETE CASCADE,
    CONSTRAINT fk_pc_pesquisa FOREIGN KEY (pesquisa_id) REFERENCES pesquisas(id) ON DELETE SET NULL,
    CONSTRAINT fk_pc_certificado FOREIGN KEY (certificado_template_id) REFERENCES certificado_templates(id) ON DELETE SET NULL,
    CONSTRAINT fk_pc_depende FOREIGN KEY (depende_de_componente_id) REFERENCES produto_componentes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Lado do aluno: quando um componente "Treinamento" ou "Avaliação/Exame"
-- aponta para um curso diferente do Produto comprado (reaproveitamento de
-- conteúdo), o aluno precisa de uma matrícula própria nesse curso de origem
-- para abrir aulas/exame — exatamente como já acontece com Combos (combo_id).
-- produto_pai_id marca essa matrícula como "secundária", concedida porque o
-- aluno comprou o Produto em questão (não é uma compra direta desse curso).
ALTER TABLE matriculas
    ADD COLUMN produto_pai_id INT UNSIGNED NULL COMMENT 'Produto (cursos.id) cujo Construtor concedeu esta matrícula de componente reaproveitado' AFTER combo_id,
    ADD KEY idx_produto_pai (produto_pai_id),
    ADD CONSTRAINT fk_matricula_produto_pai FOREIGN KEY (produto_pai_id) REFERENCES cursos(id) ON DELETE SET NULL;
