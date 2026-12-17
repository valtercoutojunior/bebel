-- =============================================================================
-- 0012 — Coluna atualizado_em nas tabelas que faltavam
--
-- A classe App\Database\Model usa $timestamps = true e grava sempre
-- `atualizado_em`. As tabelas abaixo foram criadas sem essa coluna, o que
-- fazia o INSERT falhar com "Unknown column 'atualizado_em'" em:
--   - contatos  : formulário público de contato
--   - auditoria  : registros de auditoria
--   - post_tags  : vínculo post-tag
-- =============================================================================

-- contatos
SET @coluna := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'contatos'
      AND COLUMN_NAME = 'atualizado_em'
);

SET @sql := IF(
    @coluna = 0,
    'ALTER TABLE contatos ADD COLUMN atualizado_em DATETIME NULL DEFAULT NULL AFTER cadastrado_em',
    'SELECT "contatos.atualizado_em já existe" AS aviso'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- auditoria
SET @coluna := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'auditoria'
      AND COLUMN_NAME = 'atualizado_em'
);

SET @sql := IF(
    @coluna = 0,
    'ALTER TABLE auditoria ADD COLUMN atualizado_em DATETIME NULL DEFAULT NULL AFTER cadastrado_em',
    'SELECT "auditoria.atualizado_em já existe" AS aviso'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- post_tags
SET @coluna := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'post_tags'
      AND COLUMN_NAME = 'atualizado_em'
);

SET @sql := IF(
    @coluna = 0,
    'ALTER TABLE post_tags ADD COLUMN atualizado_em DATETIME NULL DEFAULT NULL AFTER cadastrado_em',
    'SELECT "post_tags.atualizado_em já existe" AS aviso'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Registros existentes assumem a data de criação como última atualização
UPDATE contatos SET atualizado_em = cadastrado_em WHERE atualizado_em IS NULL;
UPDATE auditoria SET atualizado_em = cadastrado_em WHERE atualizado_em IS NULL;
UPDATE post_tags SET atualizado_em = cadastrado_em WHERE atualizado_em IS NULL;
