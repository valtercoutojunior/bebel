-- =============================================================================
-- 0011 — Timestamps da tabela de configurações
--
-- A tabela `configuracoes` foi criada sem as colunas de data, mas a classe
-- App\Models\ConfiguracaoModel usa $timestamps = true (padrão da Model),
-- o que fazia todo INSERT falhar com "Unknown column 'cadastrado_em'".
-- =============================================================================

SET @sql := (
    SELECT IF(
        (SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'configuracoes' AND COLUMN_NAME = 'cadastrado_em') = 0,
        'ALTER TABLE configuracoes
            ADD COLUMN cadastrado_em DATETIME NULL DEFAULT CURRENT_TIMESTAMP AFTER autoload,
            ADD COLUMN atualizado_em DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER cadastrado_em',
        'SELECT "colunas de data já existem" AS aviso'
    )
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

UPDATE configuracoes
SET cadastrado_em = NOW(), atualizado_em = NOW()
WHERE cadastrado_em IS NULL OR atualizado_em IS NULL;
