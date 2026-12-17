-- Controle de visibilidade dos elementos do carousel (título, subtítulo e botão)
-- true (1) = exibe no site | false (0) = não exibe

SET @col_titulo = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'carousels' AND column_name = 'mostrar_titulo');
SET @sql_titulo = IF(@col_titulo = 0, 'ALTER TABLE carousels ADD COLUMN mostrar_titulo TINYINT(1) NOT NULL DEFAULT 1 AFTER titulo', 'SELECT 1');
PREPARE stmt_titulo FROM @sql_titulo;
EXECUTE stmt_titulo;
DEALLOCATE PREPARE stmt_titulo;

SET @col_subtitulo = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'carousels' AND column_name = 'mostrar_subtitulo');
SET @sql_subtitulo = IF(@col_subtitulo = 0, 'ALTER TABLE carousels ADD COLUMN mostrar_subtitulo TINYINT(1) NOT NULL DEFAULT 1 AFTER subtitulo', 'SELECT 1');
PREPARE stmt_subtitulo FROM @sql_subtitulo;
EXECUTE stmt_subtitulo;
DEALLOCATE PREPARE stmt_subtitulo;

SET @col_botao = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'carousels' AND column_name = 'mostrar_botao');
SET @sql_botao = IF(@col_botao = 0, 'ALTER TABLE carousels ADD COLUMN mostrar_botao TINYINT(1) NOT NULL DEFAULT 1 AFTER botao', 'SELECT 1');
PREPARE stmt_botao FROM @sql_botao;
EXECUTE stmt_botao;
DEALLOCATE PREPARE stmt_botao;
