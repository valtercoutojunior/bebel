-- Garante a existência das tabelas de menus e de itens de menus.
-- São idempotentes (CREATE TABLE IF NOT EXISTS), seguros para bancos que já
-- possuem as tabelas (criadas pelo baseline da DatabaseSetup) e para bancos
-- mais antigos que ainda não as possuem.

CREATE TABLE IF NOT EXISTS menus (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(150) NOT NULL,
    slug VARCHAR(150) NOT NULL,
    descricao VARCHAR(255) NULL,
    localizacao VARCHAR(100) NULL,
    icone VARCHAR(100) NULL,
    status ENUM('ativo', 'inativo') DEFAULT 'inativo',
    cadastrado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deletado_em TIMESTAMP NULL,
    CONSTRAINT uk_menu_nome UNIQUE(nome),
    CONSTRAINT uk_menu_slug UNIQUE(slug),
    INDEX idx_menu_status(status),
    INDEX idx_menu_localizacao(localizacao)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS menus_itens (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    menu_id INT UNSIGNED NOT NULL,
    parent_id INT UNSIGNED NULL,
    titulo VARCHAR(150) NOT NULL,
    url VARCHAR(255) NULL,
    target VARCHAR(20) DEFAULT '_self',
    classe_css VARCHAR(100) NULL,
    icone VARCHAR(100) NULL,
    ordem INT DEFAULT 0,
    cadastrado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deletado_em TIMESTAMP NULL,
    CONSTRAINT fk_mi_menu FOREIGN KEY (menu_id) REFERENCES menus (id) ON DELETE CASCADE,
    CONSTRAINT fk_mi_parent FOREIGN KEY (parent_id) REFERENCES menus_itens (id) ON DELETE SET NULL,
    INDEX idx_mi_menu (menu_id),
    INDEX idx_mi_parent (parent_id),
    INDEX idx_mi_ordem (ordem)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
