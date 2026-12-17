-- Migração 0009: Permissões e configurações de conteúdo do site
-- Data: 2026-10-04
-- Descrição:
--   1. Cria as permissões dos CRUDs de Páginas, Redes Sociais e Configurações
--      (usadas pelos controllers MenuController, PaginaController,
--      RedeSocialController e ConfiguracaoController).
--   2. Vincula as novas permissões aos níveis SuperAdministrador e Administrador.
--   3. Cria as configurações do grupo `rodape` (todo o conteúdo do rodapé do site)
--      e do grupo `contato` (dados exibidos na página de contato).
--   4. Corrige as URLs dos itens de menu semeados, que apontavam para rotas
--      inexistentes (/sobre-mim, /termos-de-uso, /politica-privacidade).

-- =====================================================
-- 1. Permissões
-- =====================================================

INSERT IGNORE INTO permissoes (nome, slug, label_slug, modulo, descricao) VALUES
    ('Acessar Páginas',            'paginas_index',            'Paginas Index',            'paginas',        'Permite listar as páginas institucionais do site'),
    ('Cadastrar Páginas',          'paginas_cadastrar',        'Paginas Cadastrar',        'paginas',        'Permite cadastrar novas páginas'),
    ('Editar Páginas',             'paginas_editar',           'Paginas Editar',           'paginas',        'Permite editar páginas existentes'),
    ('Ver Detalhes de Páginas',    'paginas_detalhes',         'Paginas Detalhes',         'paginas',        'Permite ver os detalhes de uma página'),
    ('Excluir Páginas',            'paginas_deletar',          'Paginas Deletar',          'paginas',        'Permite excluir páginas'),
    ('Acessar Redes Sociais',      'redes_sociais_index',      'Redes Sociais Index',      'redes_sociais',  'Permite listar as redes sociais'),
    ('Cadastrar Redes Sociais',    'redes_sociais_cadastrar',  'Redes Sociais Cadastrar',  'redes_sociais',  'Permite cadastrar redes sociais'),
    ('Editar Redes Sociais',       'redes_sociais_editar',     'Redes Sociais Editar',     'redes_sociais',  'Permite editar redes sociais'),
    ('Ver Detalhes de Redes Sociais', 'redes_sociais_detalhes', 'Redes Sociais Detalhes',  'redes_sociais',  'Permite ver os detalhes de uma rede social'),
    ('Excluir Redes Sociais',      'redes_sociais_deletar',    'Redes Sociais Deletar',    'redes_sociais',  'Permite excluir redes sociais'),
    ('Acessar Configurações',      'configuracoes_index',      'Configuracoes Index',      'configuracoes',  'Permite listar os grupos de configurações'),
    ('Cadastrar Configurações',    'configuracoes_cadastrar',  'Configuracoes Cadastrar',  'configuracoes',  'Permite cadastrar novas configurações'),
    ('Editar Configurações',       'configuracoes_editar',     'Configuracoes Editar',     'configuracoes',  'Permite editar as configurações do site (inclui o rodapé)'),
    ('Excluir Configurações',      'configuracoes_deletar',    'Configuracoes Deletar',    'configuracoes',  'Permite excluir configurações');

-- =====================================================
-- 2. Vínculo com os níveis de acesso
-- =====================================================

-- SuperAdministrador e Administrador recebem todas as permissões criadas acima.
INSERT IGNORE INTO nivel_permissoes (nivel_id, permissao_id)
SELECT na.id, p.id
FROM niveis_acesso na
JOIN permissoes p ON p.modulo IN ('paginas', 'redes_sociais', 'configuracoes')
WHERE na.slug IN ('super_administrador', 'administrador');

-- =====================================================
-- 3. Configurações do rodapé e da página de contato
-- =====================================================

-- INSERT IGNORE não funciona aqui: a coluna valor pode receber NULL/'' e a
-- restrição UNIQUE(chave) é o que garante a idempotência.
INSERT INTO configuracoes (grupo, chave, valor, tipo, descricao, autoload) VALUES
    -- Rodapé
    ('rodape', 'rodape_titulo',        'Meu Blog',   'text',     'Título exibido no rodapé do site.', 1),
    ('rodape', 'rodape_descricao',     'Tecnologia, desenvolvimento e boas práticas de software.', 'textarea', 'Texto de apresentação exibido no rodapé.', 1),
    ('rodape', 'rodape_copyright',     'Todos os direitos reservados.', 'text', 'Texto exibido ao lado do ano no rodapé.', 1),
    ('rodape', 'rodape_endereco',      '',           'textarea', 'Endereço exibido no rodapé (opcional).', 1),
    ('rodape', 'rodape_telefone',      '',           'text',     'Telefone exibido no rodapé (opcional).', 1),
    ('rodape', 'rodape_email',         '',           'email',    'E-mail exibido no rodapé (opcional).', 1),
    ('rodape', 'rodape_titulo_links',  'Links',      'text',     'Título da coluna de links do rodapé.', 1),
    ('rodape', 'rodape_titulo_categorias', 'Categorias', 'text',  'Título da coluna de categorias do rodapé.', 1),
    ('rodape', 'rodape_titulo_contato',    'Contato',  'text',     'Título da coluna de contato do rodapé.', 1),
    ('rodape', 'rodape_mostrar_categorias', '1',       'boolean',  'Exibe a coluna de categorias no rodapé.', 1),
    ('rodape', 'rodape_mostrar_contato',    '1',       'boolean',  'Exibe a coluna de contato no rodapé.', 1),
    ('rodape', 'rodape_mostrar_redes',      '1',       'boolean',  'Exibe as redes sociais no rodapé.', 1),
    ('rodape', 'rodape_texto_categorias',   'Navegue pelos nossos assuntos', 'text', 'Chamada acima da lista de categorias do rodapé.', 1),

    -- Página de contato
    ('contato', 'contato_titulo',      'Fale conosco', 'text',     'Título da página de contato.', 1),
    ('contato', 'contato_subtitulo',   'Preencha o formulário e retornaremos assim que possível.', 'textarea', 'Texto de apoio da página de contato.', 1),
    ('contato', 'contato_email',       '',              'email',    'E-mail de contato exibido na página e no rodapé.', 1),
    ('contato', 'contato_telefone',    '',              'text',     'Telefone exibido na página de contato.', 1),
    ('contato', 'contato_whatsapp',    '',              'text',     'Número de WhatsApp (somente dígitos, com DDD).', 1),
    ('contato', 'contato_endereco',    '',              'textarea', 'Endereço exibido na página de contato.', 1),
    ('contato', 'contato_horario',     'Segunda a sexta, das 9h às 18h.', 'text', 'Horário de atendimento.', 1);

-- =====================================================
-- 4. Correção das URLs dos itens de menu semeados
-- =====================================================

-- A página "Sobre" é servida pela rota /sobre-nos.
UPDATE menus_itens SET url = '/sobre-nos' WHERE url = '/sobre-mim';

-- Termos de Uso e Política de Privacidade são páginas institucionais
-- servidas pela rota /pagina/{slug}.
UPDATE menus_itens SET url = '/pagina/termos-de-uso' WHERE url = '/termos-de-uso';
UPDATE menus_itens SET url = '/pagina/politica-privacidade' WHERE url = '/politica-privacidade';
