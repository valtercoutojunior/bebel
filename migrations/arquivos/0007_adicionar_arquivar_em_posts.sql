-- Adiciona a coluna arquivar_em na tabela posts para agendar arquivamento automático

ALTER TABLE posts
    ADD COLUMN arquivar_em DATETIME NULL AFTER publicado_em;

CREATE INDEX idx_post_arquivar ON posts(arquivar_em);
