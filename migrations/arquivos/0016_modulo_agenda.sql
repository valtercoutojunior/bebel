-- =============================================================================
-- 0016 - Módulo de Agenda (FullCalendar)
--
-- Cria a tabela `agendas`, registra as permissões do módulo e vincula essas
-- permissões aos níveis super_administrador e administrador.
--
-- A classificação dos compromissos usa as cores semânticas do Bootstrap 5
-- (primary, secondary, success, danger, warning, info, light, dark), o que
-- permite ao FullCalendar e ao front (classes bg-* / text-* / border-*)
-- renderizarem os eventos sem precisar de valores hex arbitrários.
--
-- A migration é idempotente: pode ser executada mais de uma vez sem duplicar
-- permissões nem vínculos. Os dados de agenda não são alterados por ela.
-- =============================================================================

CREATE TABLE IF NOT EXISTS agendas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    titulo VARCHAR(180) NOT NULL,
    descricao TEXT NULL,
    cliente_nome VARCHAR(150) NULL,
    cliente_email VARCHAR(180) NULL,
    cliente_telefone VARCHAR(30) NULL,
    local VARCHAR(180) NULL,
    data_inicio DATETIME NOT NULL,
    data_fim DATETIME NOT NULL,
    dia_inteiro TINYINT(1) NOT NULL DEFAULT 0,
    status ENUM('agendado', 'confirmado', 'concluido', 'cancelado') NOT NULL DEFAULT 'agendado',
    -- Classificação visual do compromisso usando as cores semânticas do Bootstrap 5.
    -- Substitui o antigo campo `cor` (hex livre). Default = primary (azul),
    -- coerente com o status inicial 'agendado'.
    classificacao ENUM(
        'primary',
        'secondary',
        'success',
        'danger',
        'warning',
        'info',
        'light',
        'dark'
    ) NOT NULL DEFAULT 'primary',
    observacoes TEXT NULL,
    cadastrado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deletado_em TIMESTAMP NULL DEFAULT NULL,
    CONSTRAINT fk_agenda_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON DELETE RESTRICT,
    INDEX idx_agenda_periodo (data_inicio, data_fim),
    INDEX idx_agenda_status (status),
    INDEX idx_agenda_classificacao (classificacao),
    INDEX idx_agenda_usuario (usuario_id),
    INDEX idx_agenda_deletado (deletado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Migração para bases que já tinham a tabela criada com o campo `cor` (hex).
-- Remove o campo antigo e garante o novo campo `classificacao`.
-- Blocos condicionais via information_schema mantêm a idempotência.
-- -----------------------------------------------------------------------------

-- Adiciona `classificacao` caso ainda não exista (bases antigas)
SET @col_classificacao := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'agendas'
      AND COLUMN_NAME  = 'classificacao'
);

SET @sql := IF(
    @col_classificacao = 0,
    'ALTER TABLE agendas
        ADD COLUMN classificacao ENUM(
            ''primary'',''secondary'',''success'',''danger'',
            ''warning'',''info'',''light'',''dark''
        ) NOT NULL DEFAULT ''primary'' AFTER status',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Se a base antiga tinha `cor` em hex, converte os valores conhecidos do
-- Bootstrap 5 para a classificação semântica antes de remover a coluna.
SET @col_cor := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'agendas'
      AND COLUMN_NAME  = 'cor'
);

SET @sql := IF(
    @col_cor > 0,
    'UPDATE agendas SET classificacao = CASE LOWER(cor)
        WHEN ''#0d6efd'' THEN ''primary''
        WHEN ''#6c757d'' THEN ''secondary''
        WHEN ''#198754'' THEN ''success''
        WHEN ''#dc3545'' THEN ''danger''
        WHEN ''#ffc107'' THEN ''warning''
        WHEN ''#0dcaf0'' THEN ''info''
        WHEN ''#f8f9fa'' THEN ''light''
        WHEN ''#212529'' THEN ''dark''
        ELSE classificacao
     END',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Remove a coluna `cor` legada, se existir
SET @sql := IF(
    @col_cor > 0,
    'ALTER TABLE agendas DROP COLUMN cor',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Garante o índice em `classificacao` (idempotente via information_schema)
SET @idx_classificacao := (
    SELECT COUNT(*)
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'agendas'
      AND INDEX_NAME   = 'idx_agenda_classificacao'
);

SET @sql := IF(
    @idx_classificacao = 0,
    'ALTER TABLE agendas ADD INDEX idx_agenda_classificacao (classificacao)',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- -----------------------------------------------------------------------------
-- Permissões do módulo
-- -----------------------------------------------------------------------------
INSERT INTO permissoes (nome, slug, label_slug, modulo, descricao) VALUES
    ('Listagem de Agendas', 'agendas_index', 'Agendas Index', 'agendas',
     'Permite acessar a agenda e visualizar os eventos'),
    ('Cadastrar Agenda', 'agendas_cadastrar', 'Agendas Cadastrar', 'agendas',
     'Permite cadastrar um novo compromisso na agenda'),
    ('Editar Agenda', 'agendas_editar', 'Agendas Editar', 'agendas',
     'Permite editar e mover compromissos da agenda'),
    ('Detalhes da Agenda', 'agendas_detalhes', 'Agendas Detalhes', 'agendas',
     'Permite visualizar os detalhes de um compromisso'),
    ('Excluir Agenda', 'agendas_deletar', 'Agendas Deletar', 'agendas',
     'Permite mover, restaurar e excluir compromissos da agenda')
ON DUPLICATE KEY UPDATE
    nome = VALUES(nome),
    label_slug = VALUES(label_slug),
    modulo = VALUES(modulo),
    descricao = VALUES(descricao);

INSERT IGNORE INTO nivel_permissoes (nivel_id, permissao_id)
SELECT n.id, p.id
FROM niveis_acesso n
CROSS JOIN permissoes p
WHERE n.slug IN ('super_administrador', 'administrador')
  AND p.slug IN (
      'agendas_index',
      'agendas_cadastrar',
      'agendas_editar',
      'agendas_detalhes',
      'agendas_deletar'
  );