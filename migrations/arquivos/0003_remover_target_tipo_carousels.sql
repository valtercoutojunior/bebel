-- Remove as colunas target e tipo da tabela carousels
SET @col_target = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'carousels' AND column_name = 'target');
SET @sql_drop_target = IF(@col_target > 0, 'ALTER TABLE carousels DROP COLUMN target', 'SELECT 1');
PREPARE stmt_target FROM @sql_drop_target;
EXECUTE stmt_target;
DEALLOCATE PREPARE stmt_target;

SET @col_tipo = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'carousels' AND column_name = 'tipo');
SET @sql_drop_tipo = IF(@col_tipo > 0, 'ALTER TABLE carousels DROP COLUMN tipo', 'SELECT 1');
PREPARE stmt_tipo FROM @sql_drop_tipo;
EXECUTE stmt_tipo;
DEALLOCATE PREPARE stmt_tipo;