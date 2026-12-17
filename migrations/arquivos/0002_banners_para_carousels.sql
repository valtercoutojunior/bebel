-- Renomeia o módulo Banners para Carousels (tabela, permissões e caminhos de imagem)
INSERT INTO carousels
    (id, titulo, titulo_cor, titulo_posicao, subtitulo, subtitulo_cor, subtitulo_posicao, descricao, imagem, url, target, ordem, tipo, status, inicio_publicacao, fim_publicacao, botao, botao_cor, botao_posicao, cadastrado_em, atualizado_em, deletado_em)
SELECT id, titulo, titulo_cor, titulo_posicao, subtitulo, subtitulo_cor, subtitulo_posicao, descricao, imagem, url, target, ordem, tipo, status, inicio_publicacao, fim_publicacao, botao, botao_cor, botao_posicao, cadastrado_em, atualizado_em, deletado_em
FROM banners
WHERE EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'banners');

DROP TABLE IF EXISTS banners;

UPDATE permissoes SET
    slug = REPLACE(slug, 'banners_', 'carousels_'),
    label_slug = REPLACE(label_slug, 'Banners', 'Carousels'),
    modulo = 'carousels',
    nome = REPLACE(nome, 'Banner', 'Carousel'),
    descricao = REPLACE(descricao, 'banner', 'carousel')
WHERE modulo = 'banners' OR slug LIKE 'banners_%';

UPDATE carousels SET imagem = REPLACE(imagem, '/uploads/banners/', '/uploads/carousels/') WHERE imagem LIKE '/uploads/banners/%';