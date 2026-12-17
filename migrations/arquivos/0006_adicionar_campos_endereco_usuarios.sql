-- Adiciona os campos de endereço (opcionais) na tabela usuarios

ALTER TABLE usuarios
    ADD COLUMN cep VARCHAR(9) NULL AFTER biografia,
    ADD COLUMN endereco VARCHAR(150) NULL AFTER cep,
    ADD COLUMN numero VARCHAR(10) NULL AFTER endereco,
    ADD COLUMN bairro VARCHAR(100) NULL AFTER numero,
    ADD COLUMN cidade VARCHAR(100) NULL AFTER bairro,
    ADD COLUMN uf CHAR(2) NULL AFTER cidade,
    ADD COLUMN complemento VARCHAR(150) NULL AFTER uf,
    ADD COLUMN observacao TEXT NULL AFTER complemento;