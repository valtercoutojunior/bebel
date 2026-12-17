-- Personalização dos elementos do carrossel (cores e posições via classes do Bootstrap 5)
ALTER TABLE banners
    ADD COLUMN titulo_cor VARCHAR(50) NULL DEFAULT 'text-white' AFTER titulo,
    ADD COLUMN titulo_posicao VARCHAR(50) NULL DEFAULT 'text-center' AFTER titulo_cor,
    ADD COLUMN subtitulo_cor VARCHAR(50) NULL DEFAULT 'text-light' AFTER subtitulo,
    ADD COLUMN subtitulo_posicao VARCHAR(50) NULL DEFAULT 'text-center' AFTER subtitulo_cor,
    ADD COLUMN botao VARCHAR(100) NULL AFTER subtitulo_posicao,
    ADD COLUMN botao_cor VARCHAR(50) NULL DEFAULT 'btn-primary' AFTER botao,
    ADD COLUMN botao_posicao VARCHAR(50) NULL DEFAULT 'text-center' AFTER botao_cor;