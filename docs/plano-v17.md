# Plano técnico e status — EscopoV17 (revisão 22/09/26)

> **Este documento é atualizado conforme o trabalho avança.** Se uma sessão nova (sem histórico de conversa) for continuar este trabalho, leia a seção 0 (Status) primeiro — ela diz exatamente onde parou.

Baseado na leitura do `EscopoV17.docx` (texto + diagramas) e no schema do banco `actshare`. Não é uma especificação fechada — ver seção 6 "Pontos a confirmar".

---

## 0. Status (atualizado em 2026-10-01)

| Fase | Status | Deploy em produção |
| --- | --- | --- |
| **Fase 1** — Fundação de dados (schema) | ✅ Completa | ✅ **Aplicada em produção** |
| **Fase 2** — Admin: cadastro dos novos conceitos | ✅ Completa, testada localmente | ❌ **Não subida** (arquivos só locais) |
| **Fase 3** — Motor de regras | ✅ Completa (exceto item documentado como não resolvido) | ❌ Não subida |
| **Fase 4** — UX do Aluno | ✅ Completa (exceto item documentado como "mantido como está") | ❌ Não subida |
| **Fase 5** — Loja/Carrinho (desconto PIX) | ✅ Completa (escopo informacional) | ❌ Não subida |

**✅ Teste end-to-end em navegador (local) concluído em 2026-10-01** — todos os itens das fases 3b/4/5 foram exercitados de ponta a ponta em `localhost` (login real, dados reais, fluxo completo). Achados e correções: ver seção 9. **Nada disso foi subido pra produção ainda** — só código local + banco local.

### O que fazer se esta sessão for interrompida
1. Reabrir este arquivo (`docs/plano-v17.md`) e ver a tabela acima.
2. Rodar `git status` na raiz do projeto (`C:\xampp\htdocs\actshare`) pra ver exatamente quais arquivos estão modificados/novos localmente — a Fase 2 inteira (e o que já foi feito da Fase 3) está em arquivos locais ainda não enviados ao servidor.
3. **Antes de subir qualquer coisa pro servidor**, confirmar que a migration `migrations/2026_10_01_lote_v17_fase1.sql` já foi aplicada em produção (ela já foi — ver seção 1). Se uma fase futura precisar de nova migration, ela vai estar em `migrations/` com data posterior a essa.
4. O banco local (XAMPP MySQL, database `actshare`) é recriado do zero com: `schema.sql` → `seed.sql` → migrations em ordem cronológica (ver nomes de arquivo em `migrations/`). Se o MySQL local não estiver rodando, inicie com `/c/xampp/mysql_start.bat` e o Apache com `/c/xampp/apache_start.bat` (ambos em background).
5. **Credenciais de produção**: host do banco e phpMyAdmin estão em `.env` (comentado) e foram usados via `https://php-myadmin.net/db_sql.php?db=if0_42054685_actshare` numa sessão de browser logada. Rodar SQL direto em produção exige confirmação explícita do usuário a cada vez — nunca fazer isso sem perguntar.
6. **Cuidado com cache do `admin.js`**: toda vez que esse arquivo for editado, é preciso bumpar a query string `?v=N` em **todas** as views que o incluem (`grep -rl "admin.js?v=N" views/ | xargs sed -i 's/admin.js?v=N/admin.js?v=N+1/g'`), senão o navegador serve a versão antiga em cache e as mudanças parecem não funcionar. Isso já causou confusão real nesta sessão (ver seção 7).

---

## 1. O que já existe e pode ser reaproveitado

O V17 pede um modelo "Combo → Produto → Componente", mas grande parte dos componentes **já existia** como mecanismos separados, só não unificados:

| Componente do V17 | Equivalente atual | Gap (antes da Fase 1/2) |
| --- | --- | --- |
| Treinamento + Quizz | `cursos` + `modulos` + `aulas` + `perguntas`/`opcoes` (via `aulas.e_prova`) | Nenhum — já funciona |
| Avaliação | `avaliacao_tentativas` + `perguntas`/`opcoes` (mesmo motor do Quizz comum, via `aulas.e_prova`/`exemplar_global`) | Ver ponto em aberto #1 na seção 6 — ainda não resolvido |
| Exame Exemplar Global | `exames_curso` (tipo ENUM, agora com EM) + `exame_perguntas`/`exame_opcoes` + `exame_tentativas` (já tinha `prazo_retake_ate`) | ✅ EM adicionado; ✅ Assuntos implementado (Fase 1+2) |
| Pesquisa de Satisfação | Antes: uma única pesquisa global. Agora: `pesquisas` (nomeadas) | ✅ Resolvido na Fase 1+2 |
| Certificado | Antes: 1 template solto por curso (`certificado_template_url`). Agora: `certificado_templates` (CRUD) | ✅ CRUD+preview feito (Fase 2); ⬜ ainda não integrado na emissão real (fica pra Fase 3/4) |
| Combo com hierarquia de níveis | `combo_itens.nivel_hierarquia` | ✅ Resolvido na Fase 1+2 |
| "Comprar mais prazo" | Tela de config + (ainda falta o modal no Painel Gestor) | ✅ Config feita (Fase 2); ⬜ modal do Gestor é Fase 4 |
| Desconto PIX | Campos no cadastro de produto feitos; falta exibir no carrinho | ✅ Campos feitos (Fase 2); ⬜ exibição no carrinho é Fase 5 |

---

## 2. Schema aplicado (Fase 1 — migration `migrations/2026_10_01_lote_v17_fase1.sql`)

**Já rodado em produção e local.** Resumo do que mudou:

1. `exames_curso.tipo` ENUM agora inclui `EM` (Environmental/ISO 14001). Confirmado com o cliente: QM=ISO 9001, AU=ISO 19011, EM=ISO 14001, TL=liderança de equipe (as 4 Competency Units da Exemplar Global).
2. Tabela nova `exame_assuntos` (`id`, `exame_curso_id`, `nome`) + `exame_perguntas.assunto_id` (FK, `ON DELETE SET NULL`).
3. Tabela nova `pesquisas` (`id`, `nome`) + `pesquisa_perguntas.pesquisa_id` (FK, `ON DELETE CASCADE`, default `1` = "Pesquisa Padrão") + `pesquisa_respostas.contexto` (`VARCHAR(40) NOT NULL DEFAULT ''` — **importante: não é NULL**, ver nota no arquivo da migration sobre por que isso quebraria o `ON DUPLICATE KEY UPDATE`).
4. Tabela nova `certificado_templates` (`id`, `nome`, `layout_base` ENUM('actshare','exgl'), `tipo` ENUM('participacao','sucesso'), `html_template`, `ativo`) + `cursos.certificado_template_id` e `exames_curso.certificado_template_id` (FKs `ON DELETE SET NULL`, ainda não usadas por nenhum código de emissão).
5. `combo_itens.nivel_hierarquia` (INT, default 1).
6. `cursos.frase_desconto_pix` (VARCHAR) e `cursos.percentual_desconto_pix` (DECIMAL).
7. `configuracoes`: chaves `comprar_mais_prazo_texto`, `comprar_mais_prazo_opcao1_meses`, `comprar_mais_prazo_opcao1_preco`, `comprar_mais_prazo_opcao2_meses`, `comprar_mais_prazo_opcao2_preco` — **chaves soltas** (não um blob JSON — decisão tomada depois de eu errar isso na primeira versão da migration; ver seção 7).

---

## 3. O que foi construído na Fase 2 (admin) — tudo local, não deployado

| Item | Arquivos principais | Testado? |
| --- | --- | --- |
| "Categoria" → "Categoria/Menu" | `views/admin/cursos.php`, `views/admin/curso-detalhe.php` | ✅ |
| Desconto PIX no cadastro de curso | `views/admin/curso-detalhe.php`, `assets/js/admin.js`, `api/cursos/item.php` | ✅ |
| Tipo **EM** em todo o sistema (7 lugares que tinham QM/AU/TL hardcoded) | `api/admin/cursos_exames.php`, `api/aluno/exame_finalizar.php`, `assets/js/admin.js` (2x), `assets/js/cursos.js`, `views/curso-detalhe.php`, `views/carrinho.php`, `views/painel-exame.php` | ✅ |
| Tela "Comprar Mais Prazo" (Configurações) | `views/admin/comprar-mais-prazo.php` (nova), link em `views/layout/admin-header.php`, rota em `index.php` | ✅ |
| Combo: nível de hierarquia por item | `views/admin/combos.php`, `assets/js/admin.js`, `api/combos/index.php`, `api/combos/item.php` | ✅ |
| Tela de Assuntos (dentro do Banco de Questões do Exame) | `views/admin/curso-detalhe.php`, `assets/js/admin.js`, `api/admin/exame_assuntos.php` (novo), `api/admin/exame_assuntos_item.php` (novo), `api/admin/exame_perguntas.php` (atualizado) | ✅ |
| Pesquisas nomeadas (CRUD) | `views/admin/satisfacao.php`, `assets/js/satisfacao-admin.js`, `api/admin/pesquisas.php` (novo), `api/admin/pesquisas_item.php` (novo), `api/admin/satisfacao.php` (atualizado) | ✅ |
| Gerador/Editor de Certificados (CRUD + preview) | `views/admin/certificado-templates.php` (nova), `api/admin/certificado_templates.php` (novo), `api/admin/certificado_templates_item.php` (novo), link no `admin-header.php`, rota no `index.php` | ✅ |

Todas as rotas novas foram registradas em `api/router.php`.

**Pendência de deploy**: ~40 arquivos modificados/novos (ver `git status` na raiz). Mais prático subir a pasta inteira via FileZilla do que arquivo por arquivo.

---

## 4. Fase 3 — Motor de regras (em andamento)

Esta é a parte mais importante do V17: decidir automaticamente **pesquisa → certificado → mensagem** conforme o aluno conclui cada componente de um produto.

### ✅ Já implementado e testado (local, não deployado)

1. **Bug de regressão corrigido**: `includes/matriculas.php` e `api/aluno/satisfacao.php` agora filtram por `pesquisa_id = 1` (Pesquisa Padrão/Treinamento) em vez de contar perguntas de todas as pesquisas — ver log técnico item 6 na seção 7. Sem isso, criar qualquer pesquisa nova (ex. uma do Exame EXGL) quebraria a liberação de certificado de **todos** os treinamentos da plataforma.
2. **Regra "1 tentativa gratuita" do Exame EXGL** (`api/aluno/exame.php` + `api/aluno/exame_finalizar.php`): antes, o sistema concedia uma nova janela de 1 ano a cada reprovação (retry infinito). Agora conta tentativas finalizadas: na 1ª reprovação concede `prazo_retake_ate` (+1 ano); na 2ª reprovação NÃO concede nova janela, e uma 3ª tentativa é bloqueada com a mensagem "precisa adquirir o produto novamente" — bate com a regra do escopo ("Reprovado na 1ª tentativa, refaz; reprovado de novo, não recebe nada").
3. **Geração de código de certificado no Exame EXGL** (novidade — esse fluxo nunca gerou certificado nenhum antes): nova coluna `exame_tentativas.codigo_certificado` (migration `2026_10_01_lote_v17_fase3.sql`), preenchida só quando `resultado = 'aprovado'`, no formato `{codigo_curso}-{tipo_exame}-{tentativa_id}` (mesma convenção do certificado de Treinamento em `views/certificado.php`). Retornado no JSON de `exame_finalizar.php` como `codigo_certificado`.
   - Testado os 3 cenários: 1ª reprovação (ganha prazo, sem código) → 2ª reprovação (sem prazo, sem código) → 3ª tentativa bloqueada → (num teste separado) aprovação direta gera o código corretamente e bloqueia novas tentativas.

### ⬜ Ainda falta nesta fase

1. **Pesquisa de satisfação própria do Exame EXGL**: hoje o aluno nunca é solicitado a responder uma pesquisa antes do resultado do exame aparecer — só existe esse gate para o Treinamento. Precisa: (a) decidir/criar a pesquisa "padrão" pro EXGL (o admin já pode criar via a tela de Pesquisas da Fase 2), (b) gate no fluxo de `exame_finalizar.php`/frontend pra exigir a resposta antes de mostrar o resultado (ligado à Fase 4 — "pesquisa ANTES do resultado aparecer" é uma mudança de UX, não só de backend).
2. **Certificado de Treinamento (Produto 1) e de Avaliação (Produto 2/3)**: ainda não revisitei esse código nesta fase — o certificado de Treinamento já funciona (sistema antigo, coordenadas + imagem de fundo, em `views/certificado.php`, **não mexido e não deve ser mexido sem necessidade real** — está em produção e funcionando). A Avaliação (via `avaliacao_tentativas`) continua sem nenhuma emissão de certificado, igual ao Exame EXGL estava antes desta sessão.
3. **Cascata de prazos do Combo Misto**: prazo único por padrão (do combo), exceto Exame EXGL reprovado — aí só aquele produto específico tem o prazo estendido (isso já existe a nível de matrícula individual via `prazo_retake_ate`/`data_fim_acesso`, mas a regra "os DEMAIS produtos do combo continuam no prazo original" ainda não foi verificada/implementada — depende de como `combo_itens.nivel_hierarquia` se conecta com `matriculas.data_fim_acesso` por produto, ainda não mapeado).
4. **Bloqueio de "Comprar mais prazo"** para produtos com componente EXGL — a config já existe (Fase 2), mas o botão em si é Fase 4 (Painel Gestor/Alunos), então o bloqueio só faz sentido implementar junto com esse botão.
5. Decisão ainda pendente da seção 6, item 1 (Avaliação vs Exame EXGL — dois motores) — **não resolvida**, a Avaliação continua no motor antigo.

### Pontos de atenção pra continuar
- `views/certificado.php` (certificado de Treinamento) usa um sistema de coordenadas/imagem de fundo **completamente diferente** de `certificado_templates.html_template` (HTML com placeholders) criado na Fase 2. São dois sistemas paralelos por design — a ideia é usar `certificado_templates` só pra fluxos NOVOS (EXGL, Avaliação), nunca para substituir o certificado de Treinamento que já funciona em produção. Ainda falta de fato gerar o HTML final (buscar o template, substituir os placeholders com dados reais) quando o aluno for visualizar o certificado do exame — hoje só o `codigo_certificado` é gerado, a exibição em si é Fase 4.
- A função de decisão de Avaliação, se/quando migrada pro motor novo, seria chamada a partir de `api/aluno/quiz/responder.php` (hoje grava em `avaliacao_tentativas`, cujo campo `codigo_certificado` existe no schema mas **nunca foi escrito por nenhum código** — confirmado via busca no repo inteiro).

---

## 5. Fases futuras (ainda não iniciadas)

**Fase 4 — UX do Aluno**
- Quizz: uma pergunta por tela, navegação (Avançar/Voltar/Primeira/Última), botão Finalizar com confirmação, tela de correção.
- Fluxo de resultado (Avaliação/EXGL): pesquisa de satisfação ANTES do resultado aparecer; mensagens diferenciadas (aprovado / reprovado 1ª vez / reprovado 2ª vez).
- Botão "Certificado" no card do aluno — visível sempre, ativo só quando aprovado.
- "Comprar mais prazo" no Painel Gestor/Alunos (modal com texto + 2 opções editáveis, lendo as chaves de `configuracoes` já criadas na Fase 1).

**Fase 5 — Loja/Carrinho**
- Desconto PIX: frase + % (já cadastrados por produto na Fase 2) exibidos no carrinho abaixo do valor.

---

## 6. Pontos a confirmar (podem mudar o desenho da Fase 3)

1. **[NÃO RESOLVIDO] Avaliação vs Exame EXGL — dois motores diferentes.** `avaliacao_tentativas` usa o motor antigo (`perguntas`/`opcoes`, via `aulas.e_prova`), enquanto o Exame EXGL usa o motor novo (`exames_curso`/`exame_perguntas`). O escopo pede os três (Quizz, Avaliação, EXGL) num único gerador de perguntas. Decisão pendente: migrar Avaliação pro motor novo (usando `exames_curso` com tipo `AVALIACAO`, que já existe) antes de escrever o motor de regras da Fase 3? Isso é mais limpo mas exige migração de dado real se já houver avaliações em produção.
2. **[RESOLVIDO]** EM = Environmental Management (ISO 14001) — confirmado pelo usuário via pesquisa sobre Exemplar Global.
3. Pesquisa por contexto: confirmar que perguntas não são compartilhadas entre pesquisas diferentes (ex. "Treinamento 1" e "Pesquisa EXGL 1" nunca reaproveitam a mesma pergunta) — o schema atual já assume isso (`pesquisa_perguntas.pesquisa_id` é fixo por pergunta).
4. Hierarquia do combo: confirmar se dá pra ter mais de 3 níveis na prática, e se um Produto pode pertencer a mais de um Combo com níveis diferentes em cada (o schema atual permite tecnicamente, sem limite).
5. "Pendência Eduardo" (como comprovar certificação QM/AU/EM no ato da compra) é decisão de negócio, não técnica — fora do escopo de código até ser definida.
6. Painel Aluno em lista — o próprio documento do cliente marca essa seção como "pode mudar", não implementar ainda.

---

## 7. Decisões e bugs encontrados durante a implementação (log técnico)

Registrado aqui porque são coisas que já causaram retrabalho nesta sessão — não repetir:

1. **`comprar_mais_prazo` como JSON blob vs chaves soltas**: a primeira versão da migration da Fase 1 salvava um único JSON em `configuracoes`. Troquei pra chaves soltas (`comprar_mais_prazo_texto`, `_opcao1_meses`, etc.) porque é o padrão que o resto do projeto já usa (`desconto_progressivo_faixaN_*`) e o endpoint `api/admin/configuracoes.php` já faz cast automático de valor numérico — um blob JSON quebraria esse comportamento.
2. **`pesquisa_respostas.contexto` como NULL vs `''`**: `NULL` numa `UNIQUE KEY` do MySQL/MariaDB nunca é igual a outro `NULL` — isso quebraria silenciosamente o `INSERT ... ON DUPLICATE KEY UPDATE` que a Pesquisa de Satisfação já usa (passaria a duplicar resposta em vez de atualizar). Corrigido pra `NOT NULL DEFAULT ''`.
3. **Bug de SQL pré-existente em `api/admin/satisfacao.php`**: a query do relatório montava `"AND " . $whereSql` onde `$whereSql` já incluía a palavra `WHERE`, gerando `AND WHERE ...` (erro de sintaxe) sempre que um filtro (Curso/Cliente/Aluno) era usado. Nunca tinha sido notado porque nenhum filtro era obrigatório até eu adicionar `pesquisa_id` como filtro sempre presente. Corrigido.
4. **Cache do `admin.js`**: esse arquivo é compartilhado por ~13 telas admin, cada uma com sua própria tag `<script src=".../admin.js?v=N">`. Editar o arquivo sem bumpar o `?v=N` em **todas** as telas faz o navegador continuar servindo a versão em cache — isso mascarou testes por um tempo nesta sessão (parecia que uma feature nova "não funcionava" quando na verdade era só cache). Sempre bumpar a versão em todas as views de uma vez: `grep -rl "admin.js?v=N" views/ | xargs sed -i 's/admin.js?v=N/admin.js?v=N+1/g'`.
5. **phpMyAdmin em produção (`php-myadmin.net`) via automação de browser**: digitar no editor CodeMirror logo após um `navigate()` falha silenciosamente (o valor não sincroniza com o textarea subjacente a tempo). Sempre fazer `navigate` → esperar → clicar no editor → digitar, como passos separados, nunca no mesmo lote imediatamente após o navigate. Além disso, o classificador de segurança do Claude Code bloqueia tentativas de executar SQL de escrita (INSERT/ALTER/CREATE) diretamente em produção via automação — isso é intencional, e nesses casos o SQL deve ser passado pro usuário rodar manualmente.
6. **[Fase 3] Bug de regressão real encontrado e corrigido**: `includes/matriculas.php` (`recalcularConclusaoMatricula`) e `api/aluno/satisfacao.php` contavam **todas** as perguntas de `pesquisa_perguntas`/`pesquisa_respostas` sem filtrar por `pesquisa_id`. Antes da Fase 1/2 isso não importava (só existia uma pesquisa). Agora que o admin pode criar novas pesquisas nomeadas, isso faria o sistema exigir resposta de pesquisas **de outros produtos** (ex. uma pesquisa do Exame EXGL) antes de liberar o certificado do Treinamento. Corrigido pra filtrar explicitamente `pesquisa_id = 1` (Pesquisa Padrão = Treinamento) nos dois arquivos. Testado localmente: criei uma 2ª pesquisa com pergunta própria e confirmei que a conclusão do treinamento continua funcionando normalmente, sem exigir a resposta da outra pesquisa.
7. **Produção já estava mais atualizada do que o esperado** em vários pontos ao longo deste projeto (ex.: bugs do EscopoV16 que achávamos pendentes já tinham sido corrigidos num deploy anterior). Sempre testar ao vivo em produção antes de assumir que algo ainda está quebrado.

---

## 8. Fase 3 (continuação) + Fase 4 + Fase 5 — o que foi construído

Implementado nesta rodada (local, não deployado, não testado em navegador ainda — ver aviso na seção 0):

### Fase 3 (continuação)
- **Cascata de prazos do Combo Misto**: verificado, **não precisou de código novo**. Cada curso de um combo vira uma linha independente em `matriculas` na compra (mesmo prazo inicial, linhas separadas). Como o retry do EXGL só faz `UPDATE matriculas ... WHERE id = ?` (uma linha específica), os outros produtos do combo nunca são afetados — o desenho atual já satisfaz a regra por acidente de arquitetura.
- **Pesquisa própria do Exame EXGL**: migration `2026_10_01_lote_v17_fase3b.sql` adiciona `pesquisas.aplicavel_a` ENUM('treinamento','exame_exgl'). Admin marca uma pesquisa como "Exame Exemplar Global" na tela de Pesquisas. Novo endpoint `api/aluno/exame_pesquisa.php` (GET status / POST responder), usando `pesquisa_respostas.contexto = exame_curso_id` pra isolar a resposta por tipo de exame (QM/AU/EM/TL), já que a pesquisa é compartilhada entre eles mas cada resposta deve ficar vinculada à unidade correspondente (texto do escopo). `api/aluno/exame_finalizar.php` agora retorna `pesquisa_pendente: true/false`.
- **Vínculo de template de certificado por tipo de exame**: `exames_curso.certificado_template_id` agora é editável na tela de Admin/Curso (seletor "Template de Certificado" em cada card QM/AU/EM/TL/Avaliação) — `api/admin/cursos_exames.php` GET agora retorna `{exames, templates}` em vez de um array solto (**mudança de contrato**, frontend já ajustado).
- **Exibição do certificado do Exame EXGL**: `api/certificados/validar.php` ganhou um novo branch (checado primeiro, por match exato) que reconhece `exame_tentativas.codigo_certificado` — reaproveita 100% a tela/print já existente (`views/validar-certificado.php`), sem duplicar UI.

### Fase 4 — UX do Aluno
- **Quizz uma-pergunta-por-tela**: implementado como camada aditiva em `assets/js/quiz.js` — os blocos de pergunta ganharam `data-qidx` + `hidden`, navegação (« Primeira / ‹ Voltar / Avançar › / Última »), contador "X de Y". **Proctoring, timer, lógica de retry/avançar e o motor de submissão não foram tocados** (risco alto de quebrar algo em produção que já funciona). O gabarito/correção continua mostrando tudo em lista vertical (já era assim, e já atende o pedido do escopo pra essa parte). Botão "Enviar Respostas" virou "Finalizar Quizz" com confirmação (`confirmarFinalizarQuizz`) que avisa quantas perguntas faltam antes de enviar.
- **Resultado do Exame EXGL com pesquisa antes + mensagens diferenciadas**: `views/painel-exame.php` ganhou a tela de pesquisa (gate antes do resultado, usando o novo endpoint), mensagem distinta pra reprovado-1ª-vez (com prazo) vs reprovado-2ª-vez (sem prazo, "precisa comprar de novo"), e um botão "Ver Certificado" linkando pra `/validar-certificado?codigo=...` quando aprovado.
- **Botão Certificado no card do aluno**: **decisão: não mexido.** O Painel do Aluno já tem uma aba "Certificados" separada que cumpre a mesma função (só mostra/libera o link quando `concluido=1`) — é uma UX diferente da pedida literalmente (botão inline sempre visível mas desabilitado), mas funcionalmente equivalente e já em produção. Risco de regressão não compensava o ganho estético.
- **"Comprar mais prazo" no Painel Gestor/Alunos**: implementado de ponta a ponta, não só o botão:
  - Migration `2026_10_01_lote_v17_fase4.sql`: `itens_pedido.matricula_extensao_id` + `itens_pedido.meses_extensao` (item de pedido especial que estende uma matrícula existente em vez de criar uma nova).
  - `views/gestor/dashboard.php`: botão "Comprar mais prazo" (trocou "Comprar +"), com `temExameExgl()` escondendo o botão e mostrando "Indisponível" pra produtos com QM/AU/EM/TL selecionado. Modal lê a config da Fase 2 (texto + 2 opções) e manda pro carrinho via `?comprar_mais_prazo=ID&opcao=opcaoN&titulo=...`.
  - `views/carrinho.php`: lê esses parâmetros da URL, adiciona um item `{tipo:'prazo_extra', ...}` ao carrinho (localStorage), renderiza com card visual distinto (sem stepper de vagas, sem checkbox de exame).
  - `views/checkout.php`: mapeia esse tipo de item separadamente antes de enviar pro backend.
  - `api/checkout/criar-pedido.php`: novo branch que valida a matrícula (pertence ao comprador/organização, **sem** exame EXGL — trava reforçada no backend também, não só escondendo o botão), calcula o preço pela config, e grava o item com `matricula_extensao_id`/`meses_extensao`.
  - `includes/pedidos.php` (`liberarMatriculasDoPedido`): ao confirmar pagamento, item de extensão soma os meses à `data_fim_acesso` atual da matrícula (a partir do maior entre "agora" e o prazo que já tinha, não reinicia do zero) — **não** passa pelo fluxo normal de criar/atualizar matrícula de curso.

### Fase 5 — Loja/Carrinho
- **Desconto PIX no carrinho**: `views/carrinho.php` agora busca `frase_desconto_pix` de cada curso (campo já cadastrado na Fase 2) e exibe como uma linha verde abaixo do "Valor unitário" do item, quando preenchida. **Decisão de escopo**: implementado só como exibição informativa (era literalmente o que o texto do escopo pedia — "incluir frase"), **não** recalcula o total automaticamente por forma de pagamento — isso exigiria mudanças mais profundas no cálculo de preço do checkout/backend que não estavam claramente especificadas.

### Arquivos novos desta seção
`api/aluno/exame_pesquisa.php`, `migrations/2026_10_01_lote_v17_fase3b.sql`, `migrations/2026_10_01_lote_v17_fase4.sql`.

### Decisão ainda não resolvida (carregada da seção 6)
Avaliação continua no motor antigo (`avaliacao_tentativas`/`perguntas`, via `aulas.e_prova`) — **não foi migrada** pro motor do Exame EXGL nesta rodada. Ela continua sem gerar certificado (mesmo estado de antes desta sessão).

---

## 9. Teste end-to-end (navegador, local) — 2026-10-01

Todos os itens abaixo foram exercitados de ponta a ponta em `http://localhost/actshare` com dados reais (login como admin, gestor e aluno de teste), não só lidos no código. Três bugs reais foram encontrados e corrigidos durante o teste (nenhum deles era óbvio por leitura de código isolada).

### Itens testados e confirmados OK
1. **Seletor "Template de Certificado" por exame** (`views/admin/cursos.php`) — criado template, vinculado ao exame EM, salvo, recarregado: persiste corretamente. Contrato novo de `api/admin/cursos_exames.php` (`{exames, templates}`) confirmado funcionando no front.
2. **Validação de certificado EXGL** (`api/certificados/validar.php`) — testado com `exame_tentativas.codigo_certificado` real: mostra aluno, "Curso — Exame EM", data, instrutor corretamente.
3. **Fluxo completo do Exame EXGL** — matrícula com exame EM → responde exame → aprovado → gate da pesquisa de satisfação (`aplicavel_a='exame_exgl'`) → resposta registrada com `contexto=exame_curso_id` → tela de resultado → link "Ver Certificado" → página de validação. Ponta a ponta sem intervenção manual no banco a partir do clique "Finalizar Exame".
4. **Quizz uma-pergunta-por-tela** (`assets/js/quiz.js`) — navegação « ‹ Avançar › » testada com um quiz de 3 perguntas reais (não só 1), incluindo finalização com confirmação de perguntas não respondidas.
5. **"Comprar mais prazo" ponta a ponta** — testado com usuário gestor real (organização + membro): botão escondido corretamente quando a matrícula tem exame EXGL (`Indisponível`), modal → carrinho → checkout → PIX → confirmação de pagamento simulada (`api/checkout/simular-pagamento.php`) → `matriculas.data_fim_acesso` estendida corretamente (+3 meses a partir do maior entre "agora" e o prazo anterior).
6. **Frase de desconto PIX no carrinho** — exibida corretamente abaixo do "Valor unitário" quando `cursos.frase_desconto_pix` está preenchido.

### Bugs encontrados e corrigidos nesta rodada de teste

**Bug 1 — Cache do `satisfacao-admin.js` (mesma causa-raiz do bug já documentado pro `admin.js`, seção 7).** Ao adicionar o campo `aplicavel_a` nesse arquivo (Fase 3 continuação), a versão `?v=2` não foi incrementada. Resultado: a pesquisa criada pela UI sempre salvava `aplicavel_a='treinamento'`, mesmo escolhendo "Exame Exemplar Global" no formulário — o gate da pesquisa do Exame EXGL nunca teria disparado em produção. **Corrigido**: `views/admin/satisfacao.php` → `?v=3`.

**Bug 2 — `/api/admin/configuracoes` chamado fora do admin (real, não era só cache).** Dois lugares novos da Fase 4 buscavam a config de "Comprar mais prazo" chamando o endpoint `api/admin/configuracoes`, que exige `requireAdmin()`. Um gestor (papel `gestor`, não `admin`) logado tentando usar "Comprar mais prazo" recebia "Acesso negado" — no modal do painel (erro visível) e, pior, **silenciosamente** no carrinho (o item nunca era adicionado, sem nenhum aviso ao usuário, por causa do catch silencioso documentado no próprio código). Ou seja: o recurso inteiro não funcionava pra nenhum gestor, só funcionaria testado como admin.
  - **Correção**: criado endpoint público `api/configuracoes/comprar-mais-prazo.php` (mesmo padrão do já existente `api/configuracoes/desconto-progressivo.php` — sem `requireAdmin()`, expõe só as 5 chaves necessárias), registrado em `api/router.php`. Atualizados os dois call-sites: `views/gestor/dashboard.php` (`abrirModalComprarMaisPrazo`) e `views/carrinho.php` (`adicionarExtensaoPrazoDaURL`).

**Bug 3 — Numeração das perguntas do Quizz sempre mostrava "1."** (pré-existente, não introduzido nesta sessão, mas só ficou visível/confuso depois que a navegação uma-pergunta-por-tela acrescentou o contador "X de Y" ao lado). Causa: um formatador de texto global (`assets/js/ui.js`, `enhance()`) varre todo texto da página e converte qualquer linha que comece com `"N. "` em lista HTML `<ol><li>`, que sempre renderiza "1." via numeração nativa do navegador — o número real (`${i+1}`) virava texto do `<li>` e o "1." visível não tinha relação com a posição real. **Corrigido**: número da pergunta isolado num `<span>` próprio (`assets/js/quiz.js`, linha ~133), fora do nó de texto que o formatador global varre — mesmo efeito visual, mas não é mais interpretado como marcador de lista. Versão bumpada: `views/painel-curso.php` → `quiz.js?v=4`.

### Ambiente local — ajuste de schema (não é bug do V17)
O banco local estava sem a coluna `organizacoes.certificado_acesso` (feature pré-existente, anterior ao V17, com script de migração próprio em `api/debug/migrate.php` que nunca tinha sido rodado localmente). Sem ela, `api/aluno/curso.php` quebrava com erro fatal ao abrir qualquer aula. Rodado localmente: `ALTER TABLE organizacoes ADD COLUMN certificado_acesso ENUM('empresa','aluno','ambos') DEFAULT NULL AFTER ativo;`. Não precisa de migration nova — é só sincronização do ambiente local com o que produção (supostamente) já tem.

### Pendências após este teste
- Rodar as migrations `fase3.sql`, `fase3b.sql` e `fase4.sql` em produção (só `fase1.sql` está confirmada aplicada lá).
- Subir todos os arquivos modificados/novos desta sessão via FileZilla (ver `git status` para a lista completa).
- Confirmar em produção que `organizacoes.certificado_acesso` já existe (provavelmente sim, já que o código que a usa é anterior a esta sessão); se não existir, rodar a mesma migration lá.
