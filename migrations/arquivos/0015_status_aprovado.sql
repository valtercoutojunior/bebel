-- =============================================================================
-- 0015 — Status "Aprovado" do fluxo editorial
--
-- A especificação distingue duas etapas que antes estavam misturadas:
--   Revisão → Aprovação → Publicação
--
-- Até a migration 0014 o único caminho era "pendente" → "publicado", o que
-- impedia registrar o ato de aprovação como um evento próprio na auditoria e
-- não permitia separar as permissões `posts_aprovar` de `posts_publicar`.
--
-- O novo status "aprovado" representa o post que já passou pela revisão e
-- aguarda a decisão de publicar. Nenhum post foi alterado: a migration apenas
-- insere a linha do status e reordena a exibição.
--
-- Idempotente: pode ser executada mais de uma vez sem efeito colateral.
-- =============================================================================

INSERT IGNORE INTO posts_status (nome, slug, descricao, cor, icone, ordem, visivel, editorial)
VALUES (
    'Aprovado',
    'aprovado',
    'Post aprovado na revisão, aguardando publicação.',
    '#20c997',
    'fas fa-check-double',
    5,
    1,
    1
);

-- Reordena: rascunho → pendente → em revisão → rejeitado → aprovado →
-- agendado → publicado → arquivado → lixeira.
UPDATE posts_status SET ordem = 5 WHERE slug = 'aprovado';
UPDATE posts_status SET ordem = 6 WHERE slug = 'agendado';
UPDATE posts_status SET ordem = 7 WHERE slug = 'publicado';
UPDATE posts_status SET ordem = 8 WHERE slug = 'arquivado';
UPDATE posts_status SET ordem = 9 WHERE slug = 'lixeira';

-- "Em revisão" também é um estado do fluxo editorial (é onde o revisor pega o
-- post da fila) e por isso precisa aparecer nos filtros da fila editorial.
UPDATE posts_status SET editorial = 1 WHERE slug = 'em-revisao';
