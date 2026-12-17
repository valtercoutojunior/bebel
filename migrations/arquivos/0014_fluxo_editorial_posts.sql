-- =============================================================================
-- 0014 — Fluxo editorial de posts (rascunho → revisão → publicado)
--
-- Objetivo: criar a base de dados do fluxo editorial com aprovação obrigatória
-- e rastreabilidade, sem destruir nenhum dado existente.
--
-- O que esta migration faz:
--   1. posts_status: cria os status canônicos `pendente` e `rejeitado` e
--      marca a coluna `editorial` para distinguir o fluxo oficial dos status
--      auxiliares já existentes (em-revisao, agendado, lixeira).
--   2. posts: adiciona os campos de rastreio do fluxo (enviado_revisao_em,
--      aprovado_por, aprovado_em, rejeitado_por, rejeitado_em, motivo_rejeicao,
--      publicado_por, revisao_pendente, versao_publicada).
--   3. historico_posts_eventos: nova tabela com o HISTÓRICO EDITORIAL
--      (ações do fluxo), separada de `historico_posts`, que já existe e é o
--      snapshot de VERSÕES do conteúdo.
--   4. post_revisoes: nova tabela com as REVISÕES DE TRABALHO de posts já
--      publicados, para que a versão pública continue no ar até a aprovação.
--   5. logs_atividade: adiciona `modulo` e `resultado` para virar o log de
--      auditoria geral do sistema.
--   6. permissoes: cria as permissões do fluxo editorial e as vincula aos
--      níveis de acesso, sem remover nenhuma permissão existente.
--
-- Idempotente: pode ser executada mais de uma vez sem efeito colateral.
-- =============================================================================


-- =============================================================================
-- 1) Status canônicos do fluxo editorial
-- =============================================================================

-- Coluna auxiliar que marca quais status fazem parte do fluxo oficial.
SET @coluna := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'posts_status'
      AND COLUMN_NAME = 'editorial'
);

SET @sql := IF(
    @coluna = 0,
    'ALTER TABLE posts_status ADD COLUMN editorial TINYINT(1) NOT NULL DEFAULT 0 AFTER visivel',
    'SELECT "posts_status.editorial já existe" AS aviso'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- "Pendente" — aguardando aprovação de um revisor.
INSERT IGNORE INTO posts_status (nome, slug, descricao, cor, icone, ordem, visivel, editorial)
VALUES (
    'Pendente',
    'pendente',
    'Post enviado para revisão, aguardando aprovação de um revisor.',
    '#fd7e14',
    'fas fa-hourglass-half',
    2,
    1,
    1
);

-- "Rejeitado" — devolvido ao autor com justificativa.
INSERT IGNORE INTO posts_status (nome, slug, descricao, cor, icone, ordem, visivel, editorial)
VALUES (
    'Rejeitado',
    'rejeitado',
    'Post reprovado na revisão. O autor pode corrigir e reenviar.',
    '#dc3545',
    'fas fa-times-circle',
    4,
    1,
    1
);

-- Marca os demais status canônicos do fluxo.
UPDATE posts_status SET editorial = 1 WHERE slug IN ('rascunho', 'publicado', 'arquivado');

-- Reordena a exibição: rascunho → pendente → em revisão → rejeitado →
-- agendado → publicado → arquivado → lixeira.
UPDATE posts_status SET ordem = 1 WHERE slug = 'rascunho';
UPDATE posts_status SET ordem = 2 WHERE slug = 'pendente';
UPDATE posts_status SET ordem = 3 WHERE slug = 'em-revisao';
UPDATE posts_status SET ordem = 4 WHERE slug = 'rejeitado';
UPDATE posts_status SET ordem = 5 WHERE slug = 'agendado';
UPDATE posts_status SET ordem = 6 WHERE slug = 'publicado';
UPDATE posts_status SET ordem = 7 WHERE slug = 'arquivado';
UPDATE posts_status SET ordem = 8 WHERE slug = 'lixeira';


-- =============================================================================
-- 2) Campos de rastreio do fluxo editorial em `posts`
-- =============================================================================

-- 2.1) enviado_revisao_em
SET @coluna := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'posts'
      AND COLUMN_NAME = 'enviado_revisao_em'
);

SET @sql := IF(
    @coluna = 0,
    'ALTER TABLE posts ADD COLUMN enviado_revisao_em DATETIME NULL DEFAULT NULL AFTER status_id',
    'SELECT "posts.enviado_revisao_em já existe" AS aviso'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2.2) aprovado_por
SET @coluna := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'posts'
      AND COLUMN_NAME = 'aprovado_por'
);

SET @sql := IF(
    @coluna = 0,
    'ALTER TABLE posts ADD COLUMN aprovado_por INT UNSIGNED NULL DEFAULT NULL AFTER enviado_revisao_em',
    'SELECT "posts.aprovado_por já existe" AS aviso'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2.3) aprovado_em
SET @coluna := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'posts'
      AND COLUMN_NAME = 'aprovado_em'
);

SET @sql := IF(
    @coluna = 0,
    'ALTER TABLE posts ADD COLUMN aprovado_em DATETIME NULL DEFAULT NULL AFTER aprovado_por',
    'SELECT "posts.aprovado_em já existe" AS aviso'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2.4) rejeitado_por
SET @coluna := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'posts'
      AND COLUMN_NAME = 'rejeitado_por'
);

SET @sql := IF(
    @coluna = 0,
    'ALTER TABLE posts ADD COLUMN rejeitado_por INT UNSIGNED NULL DEFAULT NULL AFTER aprovado_em',
    'SELECT "posts.rejeitado_por já existe" AS aviso'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2.5) rejeitado_em
SET @coluna := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'posts'
      AND COLUMN_NAME = 'rejeitado_em'
);

SET @sql := IF(
    @coluna = 0,
    'ALTER TABLE posts ADD COLUMN rejeitado_em DATETIME NULL DEFAULT NULL AFTER rejeitado_por',
    'SELECT "posts.rejeitado_em já existe" AS aviso'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2.6) motivo_rejeicao
SET @coluna := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'posts'
      AND COLUMN_NAME = 'motivo_rejeicao'
);

SET @sql := IF(
    @coluna = 0,
    'ALTER TABLE posts ADD COLUMN motivo_rejeicao TEXT NULL DEFAULT NULL AFTER rejeitado_em',
    'SELECT "posts.motivo_rejeicao já existe" AS aviso'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2.7) publicado_por
SET @coluna := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'posts'
      AND COLUMN_NAME = 'publicado_por'
);

SET @sql := IF(
    @coluna = 0,
    'ALTER TABLE posts ADD COLUMN publicado_por INT UNSIGNED NULL DEFAULT NULL AFTER publicado_em',
    'SELECT "posts.publicado_por já existe" AS aviso'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2.8) revisao_pendente — indica que existe uma revisão de trabalho aberta.
SET @coluna := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'posts'
      AND COLUMN_NAME = 'revisao_pendente'
);

SET @sql := IF(
    @coluna = 0,
    'ALTER TABLE posts ADD COLUMN revisao_pendente TINYINT(1) NOT NULL DEFAULT 0 AFTER publicado_por',
    'SELECT "posts.revisao_pendente já existe" AS aviso'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2.9) versao_publicada — contador de versões públicas do post.
SET @coluna := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'posts'
      AND COLUMN_NAME = 'versao_publicada'
);

SET @sql := IF(
    @coluna = 0,
    'ALTER TABLE posts ADD COLUMN versao_publicada INT UNSIGNED NOT NULL DEFAULT 0 AFTER revisao_pendente',
    'SELECT "posts.versao_publicada já existe" AS aviso'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2.10) Chaves estrangeiras dos usuários responsáveis
SET @constraint := (
    SELECT COUNT(*)
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'posts'
      AND CONSTRAINT_NAME = 'fk_post_aprovado_por'
);

SET @sql := IF(
    @constraint = 0,
    'ALTER TABLE posts ADD CONSTRAINT fk_post_aprovado_por FOREIGN KEY (aprovado_por) REFERENCES usuarios(id) ON DELETE SET NULL',
    'SELECT "fk_post_aprovado_por já existe" AS aviso'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @constraint := (
    SELECT COUNT(*)
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'posts'
      AND CONSTRAINT_NAME = 'fk_post_rejeitado_por'
);

SET @sql := IF(
    @constraint = 0,
    'ALTER TABLE posts ADD CONSTRAINT fk_post_rejeitado_por FOREIGN KEY (rejeitado_por) REFERENCES usuarios(id) ON DELETE SET NULL',
    'SELECT "fk_post_rejeitado_por já existe" AS aviso'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @constraint := (
    SELECT COUNT(*)
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'posts'
      AND CONSTRAINT_NAME = 'fk_post_publicado_por'
);

SET @sql := IF(
    @constraint = 0,
    'ALTER TABLE posts ADD CONSTRAINT fk_post_publicado_por FOREIGN KEY (publicado_por) REFERENCES usuarios(id) ON DELETE SET NULL',
    'SELECT "fk_post_publicado_por já existe" AS aviso'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2.11) Índices de consulta do fluxo
SET @indice := (
    SELECT COUNT(*)
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'posts'
      AND INDEX_NAME = 'idx_post_enviado_revisao'
);

SET @sql := IF(
    @indice = 0,
    'CREATE INDEX idx_post_enviado_revisao ON posts(enviado_revisao_em)',
    'SELECT "idx_post_enviado_revisao já existe" AS aviso'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @indice := (
    SELECT COUNT(*)
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'posts'
      AND INDEX_NAME = 'idx_post_revisao_pendente'
);

SET @sql := IF(
    @indice = 0,
    'CREATE INDEX idx_post_revisao_pendente ON posts(revisao_pendente)',
    'SELECT "idx_post_revisao_pendente já existe" AS aviso'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @indice := (
    SELECT COUNT(*)
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'posts'
      AND INDEX_NAME = 'idx_post_aprovado_por'
);

SET @sql := IF(
    @indice = 0,
    'CREATE INDEX idx_post_aprovado_por ON posts(aprovado_por)',
    'SELECT "idx_post_aprovado_por já existe" AS aviso'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;


-- =============================================================================
-- 3) historico_posts_eventos — histórico editorial (ações do fluxo)
--
-- Separado de `historico_posts`, que é o snapshot de VERSÕES do conteúdo.
-- O post_id usa ON DELETE RESTRICT para que o histórico nunca seja destruído
-- junto com o post; a exclusão lógica (deletado_em) preserva o registro.
-- =============================================================================

CREATE TABLE IF NOT EXISTS historico_posts_eventos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    post_id INT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NULL,
    acao VARCHAR(100) NOT NULL,
    status_anterior VARCHAR(50) NULL,
    status_novo VARCHAR(50) NULL,
    observacao TEXT NULL,
    dados_anteriores JSON NULL,
    dados_novos JSON NULL,
    ip VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    cadastrado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_hpe_post
        FOREIGN KEY (post_id) REFERENCES posts (id)
        ON DELETE RESTRICT,
    CONSTRAINT fk_hpe_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
        ON DELETE SET NULL,
    INDEX idx_hpe_post (post_id),
    INDEX idx_hpe_usuario (usuario_id),
    INDEX idx_hpe_acao (acao),
    INDEX idx_hpe_post_data (post_id, cadastrado_em),
    INDEX idx_hpe_data (cadastrado_em)
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4
  COLLATE = utf8mb4_unicode_ci;


-- =============================================================================
-- 4) post_revisoes — revisões de trabalho de posts já publicados
--
-- Enquanto existe uma revisão aberta, o conteúdo público do post permanece
-- intacto em `posts`. Só a aprovação copia a revisão para o post.
-- =============================================================================

CREATE TABLE IF NOT EXISTS post_revisoes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    post_id INT UNSIGNED NOT NULL,
    autor_id INT UNSIGNED NULL,
    titulo VARCHAR(255) NOT NULL,
    resumo TEXT NULL,
    conteudo LONGTEXT NOT NULL,
    slug VARCHAR(255) NOT NULL,
    imagem_destacada VARCHAR(255) NULL,
    categoria_id INT UNSIGNED NULL,
    versao INT UNSIGNED NOT NULL DEFAULT 1,
    estado ENUM ('pendente', 'aprovada', 'rejeitada', 'descartada')
        NOT NULL DEFAULT 'pendente',
    observacao TEXT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    revisado_por INT UNSIGNED NULL,
    revisado_em DATETIME NULL,
    CONSTRAINT fk_pr_post
        FOREIGN KEY (post_id) REFERENCES posts (id)
        ON DELETE CASCADE,
    CONSTRAINT fk_pr_autor
        FOREIGN KEY (autor_id) REFERENCES usuarios (id)
        ON DELETE SET NULL,
    CONSTRAINT fk_pr_categoria
        FOREIGN KEY (categoria_id) REFERENCES categorias (id)
        ON DELETE SET NULL,
    CONSTRAINT fk_pr_revisor
        FOREIGN KEY (revisado_por) REFERENCES usuarios (id)
        ON DELETE SET NULL,
    INDEX idx_pr_post (post_id),
    INDEX idx_pr_post_estado (post_id, estado),
    INDEX idx_pr_autor (autor_id),
    INDEX idx_pr_estado (estado)
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4
  COLLATE = utf8mb4_unicode_ci;


-- =============================================================================
-- 5) logs_atividade — log de auditoria geral do sistema
--
-- A tabela já existia (usuario_id, ip, navegador, acao, entidade,
-- entidade_id, detalhes). Faltavam `modulo` (agrupamento) e `resultado`
-- (sucesso/negado/erro), exigidos pelo fluxo de auditoria.
-- =============================================================================

SET @coluna := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'logs_atividade'
      AND COLUMN_NAME = 'modulo'
);

SET @sql := IF(
    @coluna = 0,
    'ALTER TABLE logs_atividade ADD COLUMN modulo VARCHAR(100) NULL DEFAULT NULL AFTER usuario_id',
    'SELECT "logs_atividade.modulo já existe" AS aviso'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @coluna := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'logs_atividade'
      AND COLUMN_NAME = 'resultado'
);

SET @sql := IF(
    @coluna = 0,
    'ALTER TABLE logs_atividade ADD COLUMN resultado VARCHAR(20) NULL DEFAULT NULL AFTER detalhes',
    'SELECT "logs_atividade.resultado já existe" AS aviso'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @indice := (
    SELECT COUNT(*)
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'logs_atividade'
      AND INDEX_NAME = 'idx_log_modulo_data'
);

SET @sql := IF(
    @indice = 0,
    'CREATE INDEX idx_log_modulo_data ON logs_atividade(modulo, cadastrado_em)',
    'SELECT "idx_log_modulo_data já existe" AS aviso'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;


-- =============================================================================
-- 6) Permissões do fluxo editorial
-- =============================================================================

INSERT IGNORE INTO permissoes (nome, slug, label_slug, modulo, descricao) VALUES
    ('Visualizar Posts',                 'posts_visualizar',             'Posts Visualizar',             'posts',    'Permite listar e abrir os posts'),
    ('Criar Posts',                      'posts_criar',                  'Posts Criar',                  'posts',    'Permite criar posts e rascunhos'),
    ('Editar os próprios Posts',        'posts_editar_proprio',         'Posts Editar Proprio',         'posts',    'Permite editar os posts de própria autoria'),
    ('Editar qualquer Post',            'posts_editar_todos',           'Posts Editar Todos',           'posts',    'Permite editar posts de qualquer autor'),
    ('Excluir os próprios Posts',       'posts_excluir_proprio',        'Posts Excluir Proprio',        'posts',    'Permite excluir os posts de própria autoria'),
    ('Excluir qualquer Post',           'posts_excluir_todos',          'Posts Excluir Todos',          'posts',    'Permite excluir posts de qualquer autor'),
    ('Enviar Post para Revisão',         'posts_enviar_revisao',         'Posts Enviar Revisao',         'posts',    'Permite enviar um post para revisão editorial'),
    ('Acessar fila de Revisão',         'posts_revisar',                'Posts Revisar',                'posts',    'Permite acessar a fila de posts pendentes'),
    ('Aprovar Posts',                   'posts_aprovar',                'Posts Aprovar',                'posts',    'Permite aprovar posts e torná-los públicos'),
    ('Rejeitar Posts',                  'posts_rejeitar',               'Posts Rejeitar',               'posts',    'Permite rejeitar posts com justificativa'),
    ('Publicar Posts',                  'posts_publicar',               'Posts Publicar',               'posts',    'Permite publicar posts aprovados'),
    ('Arquivar Posts',                  'posts_arquivar',               'Posts Arquivar',               'posts',    'Permite retirar posts publicados do ar'),
    ('Ver Histórico de Posts',          'posts_historico_visualizar',   'Posts Historico Visualizar',   'posts',    'Permite consultar o histórico editorial dos posts'),
    ('Visualizar Auditoria',            'auditoria_visualizar',         'Auditoria Visualizar',         'auditoria','Permite consultar o log de auditoria geral do sistema'),
    ('Exportar Auditoria',              'auditoria_exportar',           'Auditoria Exportar',           'auditoria','Permite exportar o log de auditoria');

-- SuperAdministrador e Administrador: todo o fluxo editorial.
INSERT IGNORE INTO nivel_permissoes (nivel_id, permissao_id)
SELECT na.id, p.id
FROM niveis_acesso na
JOIN permissoes p ON p.slug IN (
    'posts_visualizar', 'posts_criar', 'posts_editar_proprio', 'posts_editar_todos',
    'posts_excluir_proprio', 'posts_excluir_todos', 'posts_enviar_revisao',
    'posts_revisar', 'posts_aprovar', 'posts_rejeitar', 'posts_publicar',
    'posts_arquivar', 'posts_historico_visualizar', 'auditoria_visualizar',
    'auditoria_exportar'
)
WHERE na.slug IN ('super_administrador', 'administrador');

-- Editor: revisa, aprova e rejeita, além de gerenciar os próprios posts.
INSERT IGNORE INTO nivel_permissoes (nivel_id, permissao_id)
SELECT na.id, p.id
FROM niveis_acesso na
JOIN permissoes p ON p.slug IN (
    'posts_visualizar', 'posts_criar', 'posts_editar_proprio', 'posts_editar_todos',
    'posts_excluir_proprio', 'posts_enviar_revisao', 'posts_revisar',
    'posts_aprovar', 'posts_rejeitar', 'posts_publicar', 'posts_arquivar',
    'posts_historico_visualizar'
)
WHERE na.slug = 'editor';

-- Autor: cria, edita e envia os próprios posts para revisão.
INSERT IGNORE INTO nivel_permissoes (nivel_id, permissao_id)
SELECT na.id, p.id
FROM niveis_acesso na
JOIN permissoes p ON p.slug IN (
    'posts_visualizar', 'posts_criar', 'posts_editar_proprio',
    'posts_excluir_proprio', 'posts_enviar_revisao', 'posts_historico_visualizar'
)
WHERE na.slug = 'autor';

-- Colaborador: escreve e envia para revisão, mas não exclui nem revisa.
INSERT IGNORE INTO nivel_permissoes (nivel_id, permissao_id)
SELECT na.id, p.id
FROM niveis_acesso na
JOIN permissoes p ON p.slug IN (
    'posts_visualizar', 'posts_criar', 'posts_editar_proprio',
    'posts_enviar_revisao', 'posts_historico_visualizar'
)
WHERE na.slug = 'colaborador';

-- Assinante: leitor cadastrado, sem acesso ao fluxo editorial.
