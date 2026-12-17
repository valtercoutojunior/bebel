-- =============================================================================
-- 0010 — Ajustes das páginas institucionais
--
-- - Adiciona o soft delete (deletado_em) que faltava na tabela paginas
-- - Define o layout "sobre" na página institucional usada em /sobre-nos
-- - Define a ordem de exibição das páginas
-- - Garante que /contato use a página com layout "contato"
-- =============================================================================

-- Soft delete da tabela de páginas (o model já esperava a coluna)
SET @coluna := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'paginas'
      AND COLUMN_NAME = 'deletado_em'
);

SET @sql := IF(
    @coluna = 0,
    'ALTER TABLE paginas ADD COLUMN deletado_em DATETIME NULL DEFAULT NULL AFTER atualizado_em, ADD INDEX idx_paginas_deletado_em (deletado_em)',
    'SELECT "coluna deletado_em já existe" AS aviso'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Página "Sobre" (usa o slug quando não existe nenhuma com o layout 'sobre')
UPDATE paginas
SET template = 'sobre'
WHERE slug = 'sobre-mim'
  AND deletado_em IS NULL;

-- Garante o layout da página de contato
UPDATE paginas
SET template = 'contato'
WHERE slug = 'contato'
  AND deletado_em IS NULL;

-- Ordem de exibição (as páginas sem ordem herdavam 0 e ficavam sem critério)
UPDATE paginas SET ordem = 1 WHERE slug = 'sobre-mim';
UPDATE paginas SET ordem = 2 WHERE slug = 'contato';
UPDATE paginas SET ordem = 3 WHERE slug = 'termos-de-uso';
UPDATE paginas SET ordem = 4 WHERE slug = 'politica-privacidade';
