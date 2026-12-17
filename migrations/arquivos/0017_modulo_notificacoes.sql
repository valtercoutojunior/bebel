CREATE TABLE IF NOT EXISTS notificacoes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NULL DEFAULT NULL,
    criado_por_id INT UNSIGNED NULL DEFAULT NULL,
    titulo VARCHAR(150) NOT NULL,
    mensagem TEXT NOT NULL,
    tipo ENUM('primary', 'info', 'success', 'warning', 'danger') NOT NULL DEFAULT 'info',
    icone VARCHAR(100) NOT NULL DEFAULT 'bi bi-bell-fill',
    url VARCHAR(255) NULL DEFAULT NULL,
    lido TINYINT(1) NOT NULL DEFAULT 0,
    cadastrado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deletado_em TIMESTAMP NULL DEFAULT NULL,
    CONSTRAINT fk_notificacao_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON DELETE SET NULL,
    CONSTRAINT fk_notificacao_criador
        FOREIGN KEY (criado_por_id) REFERENCES usuarios(id)
        ON DELETE SET NULL,
    INDEX idx_notificacao_usuario (usuario_id),
    INDEX idx_notificacao_lido (lido),
    INDEX idx_notificacao_tipo (tipo),
    INDEX idx_notificacao_cadastrado (cadastrado_em),
    INDEX idx_notificacao_deletado (deletado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permissoes (nome, slug, label_slug, modulo, descricao) VALUES
    ('Listagem de Notificações', 'notificacoes_index', 'Notificacoes Index', 'notificacoes',
     'Permite acessar a listagem de notificações'),
    ('Cadastrar Notificação', 'notificacoes_cadastrar', 'Notificacoes Cadastrar', 'notificacoes',
     'Permite cadastrar uma nova notificação'),
    ('Editar Notificação', 'notificacoes_editar', 'Notificacoes Editar', 'notificacoes',
     'Permite editar uma notificação existente'),
    ('Detalhes da Notificação', 'notificacoes_detalhes', 'Notificacoes Detalhes', 'notificacoes',
     'Permite visualizar os detalhes de uma notificação'),
    ('Excluir Notificação', 'notificacoes_deletar', 'Notificacoes Deletar', 'notificacoes',
     'Permite excluir uma notificação')
ON DUPLICATE KEY UPDATE
    nome = VALUES(nome),
    label_slug = VALUES(label_slug),
    modulo = VALUES(modulo),
    descricao = VALUES(descricao);

INSERT IGNORE INTO nivel_permissoes (nivel_id, permissao_id)
SELECT n.id, p.id
FROM niveis_acesso n
CROSS JOIN permissoes p
WHERE n.slug IN ('super_administrador', 'administrador')
  AND p.slug IN (
      'notificacoes_index',
      'notificacoes_cadastrar',
      'notificacoes_editar',
      'notificacoes_detalhes',
      'notificacoes_deletar'
  );

INSERT INTO notificacoes (usuario_id, titulo, mensagem, tipo, icone, url, lido)
SELECT NULL, 'Bem-vindo ao painel', 'Seu painel administrativo está pronto para uso.', 'success', 'bi bi-check-circle-fill', '/admin/dashboard', 1
WHERE NOT EXISTS (SELECT 1 FROM notificacoes WHERE titulo = 'Bem-vindo ao painel');

INSERT INTO notificacoes (usuario_id, titulo, mensagem, tipo, icone, url, lido)
SELECT NULL, 'Novo contato recebido', 'Karina Schueler enviou uma mensagem pelo formulário do site.', 'primary', 'bi bi-envelope-fill', '/admin/contatos', 0
WHERE NOT EXISTS (SELECT 1 FROM notificacoes WHERE titulo = 'Novo contato recebido');
