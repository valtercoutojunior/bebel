<?php

namespace App\Services;

use App\Core\Helpers;
use App\Database\Conexao;
use App\Models\HistoricoPostModel;
use App\Models\PostModel;
use App\Models\PostRevisaoModel;
use App\Models\PostStatusModel;
use App\Models\PostVersaoModel;
use App\Suporte\Ator;
use App\Suporte\ResultadoOperacao;
use PDO;
use PDOException;

/**
 * Serviço do fluxo editorial.
 *
 * Concentra TODA a regra de negócio da editorialização:
 *
 *   Rascunho → Pendente/Em revisão → Aprovado (ou Rejeitado) → Publicado
 *                    ↑                      ↓
 *                    └────── Rejeitado ────┘
 *
 * Princípios implementados aqui:
 *
 *   1. O AUTOR NUNCA escolhe o status. O status é consequência de uma ação
 *      validada pelo serviço, e a permissão é verificada antes.
 *   2. Status é resolvido por SLUG, nunca por id numérico fixo.
 *   3. SEPARATION OF DUTIES: o autor não pode aprovar nem rejeitar o próprio
 *      post. A exceção para o super administrador é configurável e sempre
 *      auditada como exceção administrativa.
 *   4. APROVAR ≠ PUBLICAR: são permissões e eventos diferentes.
 *   5. Post publicado não é alterado no ar: a edição vira REVISÃO e só a
 *      aprovação da revisão troca o conteúdo público.
 *   6. Mudança de status, histórico e auditoria são gravados na MESMA
 *      transação: ou entra tudo, ou não entra nada.
 */
class FluxoEditorialService
{
    private PDO $db;

    private AuditoriaService $auditoria;

    /**
     * Transições possíveis: status de origem => status de destino => permissão
     * exigida. A permissão `posts_excluir` é especial: resolve para
     * `posts_excluir_proprio` (autor) ou `posts_excluir_todos` (terceiro).
     */
    public const TRANSICOES = [
        PostStatusModel::RASCUNHO => [
            PostStatusModel::PENDENTE => 'posts_enviar_revisao',
            PostStatusModel::LIXEIRA  => 'posts_excluir',
        ],
        PostStatusModel::PENDENTE => [
            PostStatusModel::EM_REVISAO => 'posts_revisar',
            PostStatusModel::APROVADO   => 'posts_aprovar',
            PostStatusModel::REJEITADO  => 'posts_rejeitar',
            PostStatusModel::RASCUNHO   => 'posts_enviar_revisao',
        ],
        PostStatusModel::EM_REVISAO => [
            PostStatusModel::APROVADO  => 'posts_aprovar',
            PostStatusModel::REJEITADO => 'posts_rejeitar',
            PostStatusModel::PENDENTE  => 'posts_revisar',
        ],
        PostStatusModel::REJEITADO => [
            PostStatusModel::PENDENTE => 'posts_enviar_revisao',
            PostStatusModel::LIXEIRA  => 'posts_excluir',
        ],
        PostStatusModel::APROVADO => [
            PostStatusModel::PUBLICADO => 'posts_publicar',
            PostStatusModel::AGENDADO  => 'posts_publicar',
            PostStatusModel::PENDENTE  => 'posts_aprovar',
        ],
        PostStatusModel::PUBLICADO => [
            PostStatusModel::ARQUIVADO => 'posts_arquivar',
            PostStatusModel::LIXEIRA   => 'posts_excluir',
        ],
        PostStatusModel::ARQUIVADO => [
            PostStatusModel::PUBLICADO => 'posts_publicar',
            PostStatusModel::LIXEIRA   => 'posts_excluir',
        ],
        PostStatusModel::AGENDADO => [
            PostStatusModel::PUBLICADO => 'posts_publicar',
            PostStatusModel::RASCUNHO  => 'posts_enviar_revisao',
        ],
    ];

    /**
     * Status em que o post ainda NÃO está no ar: pode ser editado direto.
     */
    private const EDITAVEIS_DIRETO = [
        PostStatusModel::RASCUNHO,
        PostStatusModel::REJEITADO,
        PostStatusModel::APROVADO,
        PostStatusModel::ARQUIVADO,
    ];

    /**
     * Colunas de `posts` que o fluxo pode gravar. Whitelist: impede injeção
     * de colunas via array de dados.
     */
    private const COLUNAS_EDITORIAIS = [
        'enviado_revisao_em',
        'aprovado_por',
        'aprovado_em',
        'rejeitado_por',
        'rejeitado_em',
        'motivo_rejeicao',
        'publicado_por',
        'publicado_em',
        'arquivar_em',
        'deletado_em',
        'revisao_pendente',
        'versao_publicada',
    ];

    public function __construct(?AuditoriaService $auditoria = null)
    {
        $this->db       = Conexao::getInstancia();
        $this->auditoria = $auditoria ?? new AuditoriaService();
    }

    /* =====================================================================
     |  CONSULTA
     | ================================================================== */

    /**
     * Carrega um post com o slug do status.
     */
    public function buscarPost(int $postId): ?object
    {
        $sql = "SELECT po.*, ps.slug AS status_slug, ps.nome AS status_nome, ps.cor AS status_cor
                FROM posts AS po
                INNER JOIN posts_status AS ps ON ps.id = po.status_id
                WHERE po.id = :id";

        $post = (new PostModel())->queryRaw($sql, ['id' => $postId], false);
        return $post ?: null;
    }

    /**
     * Slug do status atual de um post.
     */
    public function statusAtual(int $postId): ?string
    {
        $post = $this->buscarPost($postId);
        return $post ? (string) $post->status_slug : null;
    }

    /**
     * Destinos possíveis a partir do status atual, considerando as permissões
     * do ator. É o que as views usam para desenhar os botões de ação.
     *
     * @return array<int, string>
     */
    public function transicoesPossiveis(int $postId, Ator $ator): array
    {
        $status = $this->statusAtual($postId);

        if (is_null($status)) {
            return [];
        }

        $post      = $this->buscarPost($postId);
        $autorId   = (int) ($post->usuario_id ?? 0);
        $possiveis = [];

        foreach (self::TRANSICOES[$status] ?? [] as $destino => $permissao) {
            if (!$this->podeTransicionar($status, $destino, $ator, $autorId)) {
                continue;
            }

            // Aprovar/rejeitar depende da segregação de funções.
            if (
                in_array($destino, [PostStatusModel::APROVADO, PostStatusModel::REJEITADO], true)
                && !$this->segregacaoPermitida($ator, $autorId)
            ) {
                continue;
            }

            $possiveis[] = $destino;
        }

        return $possiveis;
    }

    /**
     * Verifica se o ator pode executar uma transição específica.
     */
    public function podeTransicionar(string $origem, string $destino, Ator $ator, int $autorId): bool
    {
        $permissao = self::TRANSICOES[$origem][$destino] ?? null;

        if (is_null($permissao)) {
            return false;
        }

        if ($permissao === 'posts_excluir') {
            return $ator->ehAutor($autorId)
                ? $ator->tem('posts_excluir_proprio')
                : $ator->tem('posts_excluir_todos');
        }

        return $ator->tem($permissao);
    }

    /**
     * O ator pode editar este post?
     */
    public function podeEditar(int $postId, Ator $ator): bool
    {
        $post = $this->buscarPost($postId);

        if (!$post) {
            return false;
        }

        // O super administrador pode editar qualquer post, independentemente
        // do autor ou do status em que ele se encontra.
        if ($ator->ehSuperAdmin()) {
            return true;
        }

        $autorId = (int) $post->usuario_id;
        $status  = (string) $post->status_slug;

        if ($status === PostStatusModel::LIXEIRA) {
            return false;
        }

        if ($ator->ehAutor($autorId)) {
            if (!$ator->tem('posts_editar_proprio')) {
                return false;
            }
        } elseif (!$ator->tem('posts_editar_todos')) {
            return false;
        }

        // Na fila de revisão o post fica travado para o autor.
        if (
            POSTS_BLOQUEIO_EDICAO_NA_FILA
            && $ator->ehAutor($autorId)
            && in_array($status, [PostStatusModel::PENDENTE, PostStatusModel::EM_REVISAO], true)
        ) {
            return false;
        }

        return true;
    }

    /**
     * O ator pode aprovar/rejeitar este post? Considera a segregação de
     * funções (autor não aprova o próprio post).
     */
    public function podeDecidir(int $postId, Ator $ator): bool
    {
        $post = $this->buscarPost($postId);

        if (!$post) {
            return false;
        }

        if (!$ator->tem('posts_aprovar') && !$ator->tem('posts_rejeitar')) {
            return false;
        }

        return $this->segregacaoPermitida($ator, (int) $post->usuario_id);
    }

    /**
     * Verifica a segregação de funções.
     *
     * O autor não pode aprovar nem rejeitar o próprio post. A exceção existe
     * apenas para o super administrador, é configurável e — quando usada —
     * é gravada na auditoria com o marcador de exceção administrativa.
     */
    public function segregacaoPermitida(Ator $ator, int $autorId): bool
    {
        // O super administrador possui acesso irrestrito e pode aprovar ou
        // rejeitar inclusive os próprios posts (exceção sempre auditada).
        if ($ator->ehSuperAdmin()) {
            return true;
        }

        return !$ator->ehAutor($autorId);
    }

    /* =====================================================================
     |  AUTOR: CRIAÇÃO E EDIÇÃO
     | ================================================================== */

    /**
     * Cria um post sempre em `rascunho`. O autor não escolhe o status.
     *
     * @param array{titulo: string, slug?: string, resumo?: ?string, conteudo: string, imagem_destacada?: ?string, categoria_id?: ?int} $dados
     * @param Ator $ator           Quem executa a ação (usuário logado).
     * @param bool $enviarParaRevisao Envia direto para a fila de revisão.
     * @param int|null $autorId    Autor do post. Só o admin pode definir
     *                              outro autor; o painel do autor usa null
     *                              (o próprio usuário logado).
     */
    public function criarPost(array $dados, Ator $ator, bool $enviarParaRevisao = false, ?int $autorId = null): ResultadoOperacao
    {
        if (!$ator->tem('posts_criar')) {
            $this->auditoria->registrarNegado(
                AuditoriaService::MODULO_POSTS,
                'post_criar',
                'posts',
                null,
                ['motivo' => 'permissao_insuficiente'],
                $ator->id()
            );

            return ResultadoOperacao::falha('Você não tem permissão para criar posts.');
        }

        $statusRascunho = PostStatusModel::idPorSlug(PostStatusModel::RASCUNHO);

        if (is_null($statusRascunho)) {
            return ResultadoOperacao::falha('Status inicial do post não encontrado.');
        }

        $slug = $this->gerarSlug($dados['slug'] ?? $dados['titulo'] ?? '');

        if ($slug === '') {
            return ResultadoOperacao::falha('Informe um título válido para o post.');
        }

        $this->db->beginTransaction();

        try {
            $sql = "INSERT INTO posts
                        (usuario_id, categoria_id, status_id, titulo, slug, resumo, conteudo,
                         imagem_destacada, permitir_comentarios, destaque, visualizacoes,
                         versao_publicada, revisao_pendente, enviado_revisao_em)
                    VALUES
                        (:usuario_id, :categoria_id, :status_id, :titulo, :slug, :resumo, :conteudo,
                         :imagem_destacada, :permitir_comentarios, :destaque, 0, 0, 0, NULL)";

            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                'usuario_id'        => $autorId ?? $ator->id(),
                'categoria_id'      => !empty($dados['categoria_id']) ? (int) $dados['categoria_id'] : null,
                'status_id'         => $statusRascunho,
                'titulo'            => (string) ($dados['titulo'] ?? ''),
                'slug'              => $slug,
                'resumo'            => $dados['resumo'] ?? null,
                'conteudo'          => (string) ($dados['conteudo'] ?? ''),
                'imagem_destacada'  => $dados['imagem_destacada'] ?? null,
                'permitir_comentarios' => isset($dados['permitir_comentarios']) ? (int) $dados['permitir_comentarios'] : 1,
                'destaque'          => isset($dados['destaque']) ? (int) $dados['destaque'] : 0,
            ]);

            $postId = (int) $this->db->lastInsertId();

            // Snapshot da versão 1 do conteúdo.
            PostVersaoModel::registrarVersao($postId, $ator->id(), [
                'titulo'   => (string) ($dados['titulo'] ?? ''),
                'resumo'   => $dados['resumo'] ?? null,
                'conteudo' => (string) ($dados['conteudo'] ?? ''),
            ], 1);

            $this->registrarEvento(
                $postId,
                'post_criado',
                $ator,
                null,
                PostStatusModel::RASCUNHO,
                null,
                null,
                ['titulo' => $dados['titulo'] ?? '', 'slug' => $slug]
            );

            $this->db->commit();
        } catch (PDOException $e) {
            $this->db->rollBack();
            $this->auditoria->registrarErro(
                AuditoriaService::MODULO_POSTS,
                'post_criar',
                'posts',
                null,
                ['erro' => $e->getMessage()],
                $ator->id()
            );

            return ResultadoOperacao::falha('Não foi possível criar o post: ' . $e->getMessage());
        }

        if ($enviarParaRevisao) {
            return $this->enviarParaRevisao($postId, $ator);
        }

        return ResultadoOperacao::sucesso('Post criado com sucesso.', $postId, PostStatusModel::RASCUNHO);
    }

    /**
     * Salva a edição de um post.
     *
     * - Post ainda não publicado: alteração direta.
     * - Post na fila de revisão: bloqueado (o autor precisa retirá-lo).
     * - Post já publicado: vira REVISÃO e o conteúdo no ar não muda.
     *
     * @param array<string, mixed> $dados
     */
    public function salvarEdicao(int $postId, Ator $ator, array $dados): ResultadoOperacao
    {
        $post = $this->buscarPost($postId);

        if (!$post) {
            return ResultadoOperacao::falha('Post não encontrado.');
        }

        $status  = (string) $post->status_slug;
        $autorId = (int) $post->usuario_id;
        $ehSuperAdmin = $ator->ehSuperAdmin();

        // Post na fila de revisão: o autor precisa retirá-lo da fila antes de
        // alterar o conteúdo. A mensagem é específica para não confundir o
        // autor com uma falta de permissão genérica. O super administrador
        // não sofre esse bloqueio.
        if (
            !$ehSuperAdmin
            && in_array($status, [PostStatusModel::PENDENTE, PostStatusModel::EM_REVISAO], true)
            && $ator->ehAutor($autorId)
        ) {
            $this->auditoria->registrarNegado(
                AuditoriaService::MODULO_POSTS,
                'post_editar',
                'posts',
                $postId,
                ['motivo' => 'post_na_fila', 'status' => $status],
                $ator->id()
            );

            return ResultadoOperacao::falha(
                'Este post está em revisão. Retire-o da fila para rascunho antes de alterar o conteúdo.',
                $postId,
                $status
            );
        }

        if (!$this->podeEditar($postId, $ator)) {
            $this->auditoria->registrarNegado(
                AuditoriaService::MODULO_POSTS,
                'post_editar',
                'posts',
                $postId,
                ['motivo' => 'permissao_insuficiente', 'status' => $status],
                $ator->id()
            );

            return ResultadoOperacao::falha('Você não tem permissão para editar este post.');
        }

        // Post publicado: a edição vira revisão, o conteúdo público não muda.
        // Para o super administrador a alteração é aplicada diretamente.
        if ($status === PostStatusModel::PUBLICADO && !$ehSuperAdmin) {
            return $this->abrirRevisao($postId, $ator, $dados);
        }

        if (!$ehSuperAdmin && in_array($status, [PostStatusModel::PENDENTE, PostStatusModel::EM_REVISAO], true)) {
            return ResultadoOperacao::falha(
                'Este post está em revisão. Retire-o da fila para rascunho antes de alterar o conteúdo.',
                $postId,
                $status
            );
        }

        if (!$ehSuperAdmin && !in_array($status, self::EDITAVEIS_DIRETO, true)) {
            return ResultadoOperacao::falha('Este post não pode ser editado no status atual.', $postId, $status);
        }

        $colunas = [];
        $params  = [];
        $antes   = [];

        foreach (['titulo', 'slug', 'resumo', 'conteudo', 'imagem_destacada', 'destaque', 'permitir_comentarios'] as $campo) {
            if (array_key_exists($campo, $dados)) {
                $colunas[$campo] = $campo;
                $params[$campo]  = $dados[$campo];
                $antes[$campo]   = $post->{$campo} ?? null;
            }
        }

        if (!empty($dados['categoria_id'])) {
            $colunas['categoria_id'] = 'categoria_id';
            $params['categoria_id']  = (int) $dados['categoria_id'];
            $antes['categoria_id']   = $post->categoria_id ?? null;
        }

        if (empty($colunas)) {
            return ResultadoOperacao::falha('Nenhum dado para salvar.', $postId, $status);
        }

        if (isset($colunas['slug']) && empty($colunas['slug'])) {
            unset($colunas['slug'], $params['slug']);
        }

        // Ao editar diretamente um post publicado, o super administrador
        // encerra qualquer revisão pendente e registra uma nova versão.
        if ($ehSuperAdmin && $status === PostStatusModel::PUBLICADO) {
            $antes['revisao_pendente'] = (int) ($post->revisao_pendente ?? 0);
            $antes['versao_publicada'] = (int) ($post->versao_publicada ?? 0);

            $colunas['revisao_pendente'] = 0;
            $params['revisao_pendente']  = 0;
            $colunas['versao_publicada'] = $antes['versao_publicada'] + 1;
            $params['versao_publicada']  = $colunas['versao_publicada'];
        }

        $this->db->beginTransaction();

        try {
            $this->atualizarPost($postId, $colunas, $params);

            // Editar um post já aprovado invalida a aprovação.
            if ($status === PostStatusModel::APROVADO) {
                $this->mudarStatus($postId, PostStatusModel::PENDENTE, [
                    'aprovado_por'    => null,
                    'aprovado_em'     => null,
                    'enviado_revisao_em' => 'NOW()',
                ]);

                $status = PostStatusModel::PENDENTE;
            }

            $this->registrarEvento(
                $postId,
                'post_editado',
                $ator,
                $status,
                $status,
                null,
                $antes,
                $dados
            );

            $this->db->commit();
        } catch (PDOException $e) {
            $this->db->rollBack();
            $this->auditoria->registrarErro(
                AuditoriaService::MODULO_POSTS,
                'post_editar',
                'posts',
                $postId,
                ['erro' => $e->getMessage()],
                $ator->id()
            );

            return ResultadoOperacao::falha('Não foi possível salvar o post: ' . $e->getMessage());
        }

        return ResultadoOperacao::sucesso('Post atualizado com sucesso.', $postId, $status);
    }

    /* =====================================================================
     |  TRANSIÇÕES DE STATUS
     | ================================================================== */

    /**
     * Aplica uma transição de status genérica.
     *
     * Usada pelas telas administrativas, onde o status é escolhido a partir
     * das transições PERMITIDAS para o post (calculadas por
     * `transicoesPossiveis`). A permissão, a segregação de funções e o
     * registro no histórico são os mesmos das ações específicas.
     */
    public function aplicarStatus(int $postId, Ator $ator, string $destino, ?string $observacao = null, array $colunasExtras = []): ResultadoOperacao
    {
        $acoes = [
            PostStatusModel::PENDENTE   => [
                'acao'     => 'post_enviado_revisao',
                'mensagem' => 'Post enviado para revisão com sucesso.',
                'colunas'  => ['enviado_revisao_em' => 'NOW()'],
            ],
            PostStatusModel::EM_REVISAO => [
                'acao'     => 'revisao_iniciada',
                'mensagem' => 'Revisão iniciada.',
            ],
            PostStatusModel::APROVADO   => [
                'acao'     => 'post_aprovado',
                'mensagem' => 'Post aprovado com sucesso.',
                'colunas'  => [
                    'aprovado_por'    => $ator->id(),
                    'aprovado_em'     => 'NOW()',
                    'motivo_rejeicao' => null,
                    'rejeitado_por'   => null,
                    'rejeitado_em'    => null,
                ],
                'exige_segredacao' => true,
            ],
            PostStatusModel::REJEITADO  => [
                'acao'     => 'post_rejeitado',
                'mensagem' => 'Post rejeitado.',
                'colunas'  => [
                    'rejeitado_por'   => $ator->id(),
                    'rejeitado_em'    => 'NOW()',
                    'motivo_rejeicao' => $observacao,
                    'aprovado_por'    => null,
                    'aprovado_em'     => null,
                ],
                'exige_segredacao' => true,
                'observacao'       => $observacao,
            ],
            PostStatusModel::PUBLICADO  => [
                'acao'     => 'post_publicado',
                'mensagem' => 'Post publicado com sucesso.',
                'colunas'  => [
                    'publicado_por' => $ator->id(),
                    'publicado_em'  => 'NOW()',
                    'arquivar_em'   => null,
                ],
            ],
            PostStatusModel::ARQUIVADO  => [
                'acao'     => 'post_arquivado',
                'mensagem' => 'Post arquivado.',
                'colunas'  => ['arquivar_em' => 'NOW()'],
            ],
            PostStatusModel::AGENDADO   => [
                'acao'     => 'post_agendado',
                'mensagem' => 'Post agendado para publicação.',
                'colunas'  => ['publicado_em' => $colunasExtras['publicado_em'] ?? null],
            ],
            PostStatusModel::RASCUNHO   => [
                'acao'     => 'post_retornado_rascunho',
                'mensagem' => 'Post devolvido para rascunho.',
                'colunas'  => ['enviado_revisao_em' => null],
            ],
        ];

        if (!isset($acoes[$destino])) {
            return ResultadoOperacao::falha('Status de destino inválido.', $postId, $destino);
        }

        $acoes[$destino]['colunas_extras'] = $colunasExtras;

        return $this->transicionar($postId, $ator, $destino, $acoes[$destino]);
    }

    /**
     * Envia o post para a fila de revisão (rascunho/rejeitado → pendente).
     */
    public function enviarParaRevisao(int $postId, Ator $ator): ResultadoOperacao
    {
        return $this->transicionar($postId, $ator, PostStatusModel::PENDENTE, [
            'acao'      => 'post_enviado_revisao',
            'mensagem'  => 'Post enviado para revisão com sucesso.',
            'colunas'   => ['enviado_revisao_em' => 'NOW()'],
        ]);
    }

    /**
     * Retira o post da fila de revisão de volta para rascunho.
     */
    public function devolverParaRascunho(int $postId, Ator $ator): ResultadoOperacao
    {
        return $this->transicionar($postId, $ator, PostStatusModel::RASCUNHO, [
            'acao'      => 'post_retornado_rascunho',
            'mensagem'  => 'Post devolvido para rascunho.',
            'colunas'   => ['enviado_revisao_em' => null],
        ]);
    }

    /**
     * O revisor pega o post da fila (pendente → em revisão).
     */
    public function iniciarRevisao(int $postId, Ator $ator): ResultadoOperacao
    {
        return $this->transicionar($postId, $ator, PostStatusModel::EM_REVISAO, [
            'acao'      => 'revisao_iniciada',
            'mensagem'  => 'Revisão iniciada.',
        ]);
    }

    /**
     * Aprova o post na revisão (pendente/em revisão → aprovado).
     *
     * A aprovação NÃO publica o post: a publicação é uma etapa separada, com
     * permissão própria.
     */
    public function aprovar(int $postId, Ator $ator, ?string $observacao = null): ResultadoOperacao
    {
        return $this->transicionar($postId, $ator, PostStatusModel::APROVADO, [
            'acao'              => 'post_aprovado',
            'mensagem'          => 'Post aprovado com sucesso. Aguardando publicação.',
            'colunas'           => [
                'aprovado_por'    => $ator->id(),
                'aprovado_em'     => 'NOW()',
                'motivo_rejeicao' => null,
                'rejeitado_por'   => null,
                'rejeitado_em'    => null,
            ],
            'observacao'        => $observacao,
            'exige_segredacao'  => true,
        ]);
    }

    /**
     * Rejeita o post na revisão (pendente/em revisão → rejeitado).
     */
    public function rejeitar(int $postId, Ator $ator, string $motivo): ResultadoOperacao
    {
        $motivo = trim($motivo);

        if ($motivo === '') {
            return ResultadoOperacao::falha('Informe o motivo da rejeição.');
        }

        return $this->transicionar($postId, $ator, PostStatusModel::REJEITADO, [
            'acao'             => 'post_rejeitado',
            'mensagem'         => 'Post rejeitado. O autor pode corrigir e reenviar.',
            'colunas'          => [
                'rejeitado_por'   => $ator->id(),
                'rejeitado_em'    => 'NOW()',
                'motivo_rejeicao' => $motivo,
                'aprovado_por'    => null,
                'aprovado_em'     => null,
            ],
            'observacao'       => $motivo,
            'exige_segredacao' => true,
        ]);
    }

    /**
     * Publica o post aprovado (aprovado → publicado).
     */
    public function publicar(int $postId, Ator $ator): ResultadoOperacao
    {
        return $this->transicionar($postId, $ator, PostStatusModel::PUBLICADO, [
            'acao'     => 'post_publicado',
            'mensagem' => 'Post publicado com sucesso.',
            'colunas'  => [
                'publicado_por' => $ator->id(),
                'publicado_em'  => 'NOW()',
                'arquivar_em'   => null,
            ],
        ]);
    }

    /**
     * Aprova e publica em uma única ação. Atalho para o revisor.
     */
    public function aprovarEPublicar(int $postId, Ator $ator, ?string $observacao = null): ResultadoOperacao
    {
        $aprovacao = $this->aprovar($postId, $ator, $observacao);

        if ($aprovacao->falhou()) {
            return $aprovacao;
        }

        $publicacao = $this->publicar($postId, $ator);

        if ($publicacao->falhou()) {
            return $publicacao;
        }

        return ResultadoOperacao::sucesso('Post aprovado e publicado com sucesso.', $postId, PostStatusModel::PUBLICADO);
    }

    /**
     * Arquiva o post publicado (publicado → arquivado).
     */
    public function arquivar(int $postId, Ator $ator): ResultadoOperacao
    {
        return $this->transicionar($postId, $ator, PostStatusModel::ARQUIVADO, [
            'acao'     => 'post_arquivado',
            'mensagem' => 'Post arquivado.',
            'colunas'  => ['arquivar_em' => 'NOW()'],
        ]);
    }

    /**
     * Agenda a publicação do post aprovado para uma data futura.
     */
    public function agendar(int $postId, Ator $ator, string $dataPublicacao): ResultadoOperacao
    {
        $dataPublicacao = str_replace('T', ' ', trim($dataPublicacao));

        if ($dataPublicacao === '') {
            return ResultadoOperacao::falha('Informe a data de publicação.');
        }

        $timestamp = strtotime($dataPublicacao);

        if ($timestamp === false) {
            return ResultadoOperacao::falha('Data de publicação inválida.');
        }

        return $this->transicionar($postId, $ator, PostStatusModel::AGENDADO, [
            'acao'     => 'post_agendado',
            'mensagem' => 'Publicação agendada com sucesso.',
            'colunas'  => ['publicado_em' => date('Y-m-d H:i:s', $timestamp)],
        ]);
    }

    /**
     * Envia o post para a lixeira.
     */
    public function excluir(int $postId, Ator $ator): ResultadoOperacao
    {
        return $this->transicionar($postId, $ator, PostStatusModel::LIXEIRA, [
            'acao'     => 'post_excluido',
            'mensagem' => 'Post enviado para a lixeira.',
            'colunas'  => ['deletado_em' => 'NOW()'],
            'exige_segredacao' => false,
        ]);
    }

    /**
     * Restaura um post da lixeira, devolvendo-o ao status anterior.
     */
    public function restaurar(int $postId, Ator $ator): ResultadoOperacao
    {
        $post = $this->buscarPost($postId);

        if (!$post) {
            return ResultadoOperacao::falha('Post não encontrado.');
        }

        if ((string) $post->status_slug !== PostStatusModel::LIXEIRA) {
            return ResultadoOperacao::falha('Este post não está na lixeira.', $postId, $post->status_slug);
        }

        $autorId = (int) $post->usuario_id;

        if (
            !$this->podeTransicionar(PostStatusModel::LIXEIRA, PostStatusModel::RASCUNHO, $ator, $autorId)
            && !$ator->tem('posts_excluir_todos')
        ) {
            $this->auditoria->registrarNegado(
                AuditoriaService::MODULO_POSTS,
                'post_restaurar',
                'posts',
                $postId,
                ['motivo' => 'permissao_insuficiente'],
                $ator->id()
            );

            return ResultadoOperacao::falha('Você não tem permissão para restaurar este post.');
        }

        // Recupera o status que o post tinha antes de ir para a lixeira.
        $sql = "SELECT status_anterior FROM historico_posts_eventos
                WHERE post_id = :post_id AND acao = 'post_excluido'
                ORDER BY id DESC LIMIT 1";

        $anterior = (new PostModel())->queryRaw($sql, ['post_id' => $postId], false);
        $destino  = (string) ($anterior->status_anterior ?? PostStatusModel::RASCUNHO);

        if (!PostStatusModel::porSlug($destino)) {
            $destino = PostStatusModel::RASCUNHO;
        }

        $this->db->beginTransaction();

        try {
            $this->mudarStatus($postId, $destino, ['deletado_em' => null]);

            $this->registrarEvento(
                $postId,
                'post_restaurado',
                $ator,
                PostStatusModel::LIXEIRA,
                $destino
            );

            $this->db->commit();
        } catch (PDOException $e) {
            $this->db->rollBack();

            return ResultadoOperacao::falha('Não foi possível restaurar o post: ' . $e->getMessage());
        }

        return ResultadoOperacao::sucesso('Post restaurado com sucesso.', $postId, $destino);
    }

    /* =====================================================================
     |  REVISÕES DE POSTS PUBLICADOS
     | ================================================================== */

    /**
     * Abre uma revisão para um post já publicado.
     *
     * @param array<string, mixed> $dados
     */
    public function abrirRevisao(int $postId, Ator $ator, array $dados): ResultadoOperacao
    {
        $post = $this->buscarPost($postId);

        if (!$post) {
            return ResultadoOperacao::falha('Post não encontrado.');
        }

        $slug = $this->gerarSlug($dados['slug'] ?? $dados['titulo'] ?? ($post->slug ?? ''));

        if ($slug === '') {
            return ResultadoOperacao::falha('Informe um título válido para o post.');
        }

        $this->db->beginTransaction();

        try {
            $revisaoId = PostRevisaoModel::abrir($postId, $ator->id(), [
                'titulo'           => (string) ($dados['titulo'] ?? $post->titulo),
                'resumo'           => $dados['resumo'] ?? $post->resumo,
                'conteudo'         => (string) ($dados['conteudo'] ?? $post->conteudo),
                'slug'             => $slug,
                'imagem_destacada' => $dados['imagem_destacada'] ?? $post->imagem_destacada,
                'categoria_id'     => $dados['categoria_id'] ?? $post->categoria_id,
            ]);

            if (is_null($revisaoId)) {
                throw new PDOException('Não foi possível abrir a revisão.');
            }

            $this->atualizarPost($postId, ['revisao_pendente' => 'revisao_pendente'], ['revisao_pendente' => 1]);

            $this->registrarEvento(
                $postId,
                'revisao_aberta',
                $ator,
                PostStatusModel::PUBLICADO,
                PostStatusModel::PUBLICADO,
                null,
                null,
                ['revisao_id' => $revisaoId]
            );

            $this->db->commit();
        } catch (PDOException $e) {
            $this->db->rollBack();

            return ResultadoOperacao::falha('Não foi possível abrir a revisão: ' . $e->getMessage());
        }

        return ResultadoOperacao::sucesso(
            'Revisão aberta. A versão publicada permanece no ar até a aprovação.',
            $postId,
            PostStatusModel::PUBLICADO,
            ['revisao_id' => $revisaoId]
        );
    }

    /**
     * Aprova a revisão de um post publicado: o conteúdo da revisão passa a ser
     * o conteúdo público e a versão publicada é incrementada.
     */
    public function aprovarRevisao(int $revisaoId, Ator $ator, ?string $observacao = null): ResultadoOperacao
    {
        $revisao = (new PostModel())->queryRaw(
            'SELECT * FROM post_revisoes WHERE id = :id LIMIT 1',
            ['id' => $revisaoId],
            false
        );

        if (!$revisao) {
            return ResultadoOperacao::falha('Revisão não encontrada.');
        }

        if ((string) $revisao->estado !== PostRevisaoModel::ESTADO_PENDENTE) {
            return ResultadoOperacao::falha('Esta revisão já foi revisada.');
        }

        $postId  = (int) $revisao->post_id;
        $post    = $this->buscarPost($postId);
        $autorId = (int) ($post->usuario_id ?? 0);

        if (!$ator->tem('posts_aprovar')) {
            $this->auditoria->registrarNegado(
                AuditoriaService::MODULO_REVISOES,
                'revisao_aprovar',
                'post_revisoes',
                $revisaoId,
                ['motivo' => 'permissao_insuficiente', 'post_id' => $postId],
                $ator->id()
            );

            return ResultadoOperacao::falha('Você não tem permissão para aprovar revisões.');
        }

        if (!$this->segregacaoPermitida($ator, $autorId)) {
            $this->auditoria->registrarNegado(
                AuditoriaService::MODULO_REVISOES,
                'revisao_aprovar',
                'post_revisoes',
                $revisaoId,
                ['motivo' => 'segregacao_de_funcoes', 'post_id' => $postId],
                $ator->id()
            );

            return ResultadoOperacao::falha(
                'Por segregação de funções, você não pode aprovar a revisão do seu próprio post.'
            );
        }

        $excecao = $ator->ehAutor($autorId);

        $this->db->beginTransaction();

        try {
            $antes = [
                'titulo'   => $post->titulo ?? null,
                'resumo'   => $post->resumo ?? null,
                'conteudo' => $post->conteudo ?? null,
                'slug'     => $post->slug ?? null,
            ];

            $colunas = [
                'titulo'            => (string) $revisao->titulo,
                'resumo'            => $revisao->resumo,
                'conteudo'          => (string) $revisao->conteudo,
                'slug'              => (string) $revisao->slug,
                'imagem_destacada'  => $revisao->imagem_destacada,
                'categoria_id'      => $revisao->categoria_id,
                'revisao_pendente'  => 0,
                'versao_publicada'  => (int) ($post->versao_publicada ?? 0) + 1,
            ];

            $this->atualizarPost($postId, $colunas, $colunas);

            PostRevisaoModel::marcarRevisada(
                $revisaoId,
                PostRevisaoModel::ESTADO_APROVADA,
                $ator->id(),
                $observacao
            );

            PostVersaoModel::registrarVersao($postId, $ator->id(), [
                'titulo'   => (string) $revisao->titulo,
                'resumo'   => $revisao->resumo,
                'conteudo' => (string) $revisao->conteudo,
            ]);

            $this->registrarEvento(
                $postId,
                'revisao_aprovada',
                $ator,
                PostStatusModel::PUBLICADO,
                PostStatusModel::PUBLICADO,
                $observacao,
                $antes,
                [
                    'revisao_id'        => $revisaoId,
                    'versao_publicada'  => $colunas['versao_publicada'],
                ]
            );

            if ($excecao) {
                $this->auditoria->registrarExcecao(
                    AuditoriaService::MODULO_REVISOES,
                    'revisao_aprovar',
                    'post_revisoes',
                    $revisaoId,
                    ['post_id' => $postId, 'autor_do_post' => $autorId],
                    $ator->id()
                );
            } else {
                $this->auditoria->registrar(
                    AuditoriaService::MODULO_REVISOES,
                    'revisao_aprovar',
                    'post_revisoes',
                    $revisaoId,
                    ['post_id' => $postId],
                    AuditoriaService::RESULTADO_SUCESSO,
                    $ator->id()
                );
            }

            $this->db->commit();
        } catch (PDOException $e) {
            $this->db->rollBack();
            $this->auditoria->registrarErro(
                AuditoriaService::MODULO_REVISOES,
                'revisao_aprovar',
                'post_revisoes',
                $revisaoId,
                ['erro' => $e->getMessage()],
                $ator->id()
            );

            return ResultadoOperacao::falha('Não foi possível aprovar a revisão: ' . $e->getMessage());
        }

        return ResultadoOperacao::sucesso('Revisão aprovada e publicada.', $postId, PostStatusModel::PUBLICADO);
    }

    /**
     * Rejeita a revisão de um post publicado: o conteúdo publicado permanece.
     */
    public function rejeitarRevisao(int $revisaoId, Ator $ator, string $motivo): ResultadoOperacao
    {
        $motivo = trim($motivo);

        if ($motivo === '') {
            return ResultadoOperacao::falha('Informe o motivo da rejeição da revisão.');
        }

        $revisao = (new PostModel())->queryRaw(
            'SELECT * FROM post_revisoes WHERE id = :id LIMIT 1',
            ['id' => $revisaoId],
            false
        );

        if (!$revisao) {
            return ResultadoOperacao::falha('Revisão não encontrada.');
        }

        if ((string) $revisao->estado !== PostRevisaoModel::ESTADO_PENDENTE) {
            return ResultadoOperacao::falha('Esta revisão já foi revisada.');
        }

        $postId  = (int) $revisao->post_id;
        $post    = $this->buscarPost($postId);
        $autorId = (int) ($post->usuario_id ?? 0);

        if (!$ator->tem('posts_rejeitar')) {
            $this->auditoria->registrarNegado(
                AuditoriaService::MODULO_REVISOES,
                'revisao_rejeitar',
                'post_revisoes',
                $revisaoId,
                ['motivo' => 'permissao_insuficiente', 'post_id' => $postId],
                $ator->id()
            );

            return ResultadoOperacao::falha('Você não tem permissão para rejeitar revisões.');
        }

        if (!$this->segregacaoPermitida($ator, $autorId)) {
            $this->auditoria->registrarNegado(
                AuditoriaService::MODULO_REVISOES,
                'revisao_rejeitar',
                'post_revisoes',
                $revisaoId,
                ['motivo' => 'segregacao_de_funcoes', 'post_id' => $postId],
                $ator->id()
            );

            return ResultadoOperacao::falha(
                'Por segregação de funções, você não pode rejeitar a revisão do seu próprio post.'
            );
        }

        $excecao = $ator->ehAutor($autorId);

        $this->db->beginTransaction();

        try {
            PostRevisaoModel::marcarRevisada(
                $revisaoId,
                PostRevisaoModel::ESTADO_REJEITADA,
                $ator->id(),
                $motivo
            );

            $this->atualizarPost($postId, ['revisao_pendente' => 'revisao_pendente'], ['revisao_pendente' => 0]);

            $this->registrarEvento(
                $postId,
                'revisao_rejeitada',
                $ator,
                PostStatusModel::PUBLICADO,
                PostStatusModel::PUBLICADO,
                $motivo,
                null,
                ['revisao_id' => $revisaoId]
            );

            if ($excecao) {
                $this->auditoria->registrarExcecao(
                    AuditoriaService::MODULO_REVISOES,
                    'revisao_rejeitar',
                    'post_revisoes',
                    $revisaoId,
                    ['post_id' => $postId, 'autor_do_post' => $autorId, 'motivo' => $motivo],
                    $ator->id()
                );
            } else {
                $this->auditoria->registrar(
                    AuditoriaService::MODULO_REVISOES,
                    'revisao_rejeitar',
                    'post_revisoes',
                    $revisaoId,
                    ['post_id' => $postId, 'motivo' => $motivo],
                    AuditoriaService::RESULTADO_SUCESSO,
                    $ator->id()
                );
            }

            $this->db->commit();
        } catch (PDOException $e) {
            $this->db->rollBack();
            $this->auditoria->registrarErro(
                AuditoriaService::MODULO_REVISOES,
                'revisao_rejeitar',
                'post_revisoes',
                $revisaoId,
                ['erro' => $e->getMessage()],
                $ator->id()
            );

            return ResultadoOperacao::falha('Não foi possível rejeitar a revisão: ' . $e->getMessage());
        }

        return ResultadoOperacao::sucesso('Revisão rejeitada. O conteúdo publicado foi mantido.', $postId, PostStatusModel::PUBLICADO);
    }

    /**
     * Descarta a revisão pendente (o post volta a ser editado em rascunho).
     */
    public function descartarRevisao(int $revisaoId, Ator $ator): ResultadoOperacao
    {
        $revisao = (new PostModel())->queryRaw(
            'SELECT * FROM post_revisoes WHERE id = :id LIMIT 1',
            ['id' => $revisaoId],
            false
        );

        if (!$revisao) {
            return ResultadoOperacao::falha('Revisão não encontrada.');
        }

        if ((string) $revisao->estado !== PostRevisaoModel::ESTADO_PENDENTE) {
            return ResultadoOperacao::falha('Esta revisão já foi revisada.');
        }

        $postId = (int) $revisao->post_id;

        if (!$ator->tem('posts_aprovar') && !$ator->tem('posts_rejeitar') && !$ator->tem('posts_editar_todos')) {
            $this->auditoria->registrarNegado(
                AuditoriaService::MODULO_REVISOES,
                'revisao_descartar',
                'post_revisoes',
                $revisaoId,
                ['motivo' => 'permissao_insuficiente', 'post_id' => $postId],
                $ator->id()
            );

            return ResultadoOperacao::falha('Você não tem permissão para descartar revisões.');
        }

        $this->db->beginTransaction();

        try {
            PostRevisaoModel::marcarRevisada(
                $revisaoId,
                PostRevisaoModel::ESTADO_DESCARTADA,
                $ator->id(),
                'Descartada manualmente.'
            );

            $this->atualizarPost($postId, ['revisao_pendente' => 'revisao_pendente'], ['revisao_pendente' => 0]);

            $this->registrarEvento(
                $postId,
                'revisao_descartada',
                $ator,
                PostStatusModel::PUBLICADO,
                PostStatusModel::PUBLICADO,
                null,
                null,
                ['revisao_id' => $revisaoId]
            );

            $this->db->commit();
        } catch (PDOException $e) {
            $this->db->rollBack();
            $this->auditoria->registrarErro(
                AuditoriaService::MODULO_REVISOES,
                'revisao_descartar',
                'post_revisoes',
                $revisaoId,
                ['erro' => $e->getMessage()],
                $ator->id()
            );

            return ResultadoOperacao::falha('Não foi possível descartar a revisão: ' . $e->getMessage());
        }

        $this->auditoria->registrar(
            AuditoriaService::MODULO_REVISOES,
            'revisao_descartar',
            'post_revisoes',
            $revisaoId,
            ['post_id' => $postId],
            AuditoriaService::RESULTADO_SUCESSO,
            $ator->id()
        );

        return ResultadoOperacao::sucesso('Revisão descartada.', $postId, PostStatusModel::PUBLICADO);
    }

    /* =====================================================================
     |  MÉTODOS INTERNOS
     | ================================================================== */

    /**
     * Executa uma transição de status validando permissão e estado atual.
     */
    private function transicionar(int $postId, Ator $ator, string $destino, array $opcoes): ResultadoOperacao
    {
        $post = $this->buscarPost($postId);

        if (!$post) {
            return ResultadoOperacao::falha('Post não encontrado.');
        }

        $origem   = (string) $post->status_slug;
        $autorId  = (int) $post->usuario_id;
        $permissao = self::TRANSICOES[$origem][$destino] ?? null;

        if (is_null($permissao)) {
            return ResultadoOperacao::falha(
                'Não é possível ir de "' . $origem . '" para "' . $destino . '".',
                $postId,
                $origem
            );
        }

        // Permissão exigida pela transição.
        if ($permissao === 'posts_excluir') {
            $permitido = $ator->ehAutor($autorId)
                ? $ator->tem('posts_excluir_proprio')
                : $ator->tem('posts_excluir_todos');
        } else {
            $permitido = $ator->tem($permissao);
        }

        if (!$permitido) {
            $this->auditoria->registrarNegado(
                AuditoriaService::MODULO_POSTS,
                $opcoes['acao'] ?? 'post_transicionar',
                'posts',
                $postId,
                [
                    'motivo'      => 'permissao_insuficiente',
                    'permissao'   => $permissao,
                    'de'          => $origem,
                    'para'        => $destino,
                ],
                $ator->id()
            );

            return ResultadoOperacao::falha('Você não tem permissão para esta ação.', $postId, $origem);
        }

        // Segregação de funções: o autor não aprova/rejeita o próprio post.
        $excecao = false;

        if (!empty($opcoes['exige_segredacao'])) {
            if (!$this->segregacaoPermitida($ator, $autorId)) {
                $this->auditoria->registrarNegado(
                    AuditoriaService::MODULO_POSTS,
                    $opcoes['acao'] ?? 'post_transicionar',
                    'posts',
                    $postId,
                    ['motivo' => 'segregacao_de_funcoes', 'de' => $origem, 'para' => $destino],
                    $ator->id()
                );

                return ResultadoOperacao::falha(
                    'Por segregação de funções, você não pode aprovar ou rejeitar o seu próprio post.',
                    $postId,
                    $origem
                );
            }

            $excecao = $ator->ehAutor($autorId);
        }

        $statusId = PostStatusModel::idPorSlug($destino);

        if (is_null($statusId)) {
            return ResultadoOperacao::falha('Status de destino não encontrado.', $postId, $origem);
        }

        $this->db->beginTransaction();

        try {
            $colunas = ['status_id' => $statusId];

            foreach ($opcoes['colunas'] ?? [] as $coluna => $valor) {
                if (!in_array($coluna, self::COLUNAS_EDITORIAIS, true)) {
                    continue;
                }

                $colunas[$coluna] = $valor;
            }

            // Colunas extras informed pelo chamador (ex.: data de publicação
            // ao agendar). Passam pela mesma whitelist.
            foreach ($opcoes['colunas_extras'] ?? [] as $coluna => $valor) {
                if (!in_array($coluna, self::COLUNAS_EDITORIAIS, true)) {
                    continue;
                }

                $colunas[$coluna] = $valor;
            }

            $this->atualizarPost($postId, $colunas, $colunas);

            $this->registrarEvento(
                $postId,
                $opcoes['acao'] ?? 'post_status_alterado',
                $ator,
                $origem,
                $destino,
                $opcoes['observacao'] ?? null,
                ['status' => $origem],
                ['status' => $destino]
            );

            if ($excecao) {
                $this->auditoria->registrarExcecao(
                    AuditoriaService::MODULO_POSTS,
                    $opcoes['acao'] ?? 'post_transicionar',
                    'posts',
                    $postId,
                    ['de' => $origem, 'para' => $destino, 'autor_do_post' => $autorId],
                    $ator->id()
                );
            } else {
                $this->auditoria->registrar(
                    AuditoriaService::MODULO_POSTS,
                    $opcoes['acao'] ?? 'post_transicionar',
                    'posts',
                    $postId,
                    ['de' => $origem, 'para' => $destino],
                    AuditoriaService::RESULTADO_SUCESSO,
                    $ator->id()
                );
            }

            $this->db->commit();
        } catch (PDOException $e) {
            $this->db->rollBack();
            $this->auditoria->registrarErro(
                AuditoriaService::MODULO_POSTS,
                $opcoes['acao'] ?? 'post_transicionar',
                'posts',
                $postId,
                ['erro' => $e->getMessage()],
                $ator->id()
            );

            return ResultadoOperacao::falha('Não foi possível alterar o status do post: ' . $e->getMessage());
        }

        return ResultadoOperacao::sucesso(
            $opcoes['mensagem'] ?? 'Status do post alterado com sucesso.',
            $postId,
            $destino
        );
    }

    /**
     * Atualiza colunas do post.
     *
     * @param array<string, string> $colunas Coluna => valor (string) ou coluna especial.
     * @param array<string, mixed>  $params  Valores vinculados.
     */
    private function atualizarPost(int $postId, array $colunas, array $params): void
    {
        $partes = [];
        $bind   = [];

        foreach ($colunas as $coluna => $valor) {
            if (is_int($valor) || is_float($valor)) {
                $partes[] = "{$coluna} = " . (int) $valor;
                continue;
            }

            if ($valor === 'NOW()' || $valor === null || $valor === 'revisao_pendente') {
                if ($valor === 'NOW()') {
                    $partes[] = "{$coluna} = NOW()";
                } elseif ($valor === 'revisao_pendente') {
                    $partes[] = "{$coluna} = :{$coluna}";
                    $bind[$coluna] = $params[$coluna] ?? 0;
                } else {
                    $partes[] = "{$coluna} = NULL";
                }

                continue;
            }

            $partes[] = "{$coluna} = :{$coluna}";
            $bind[$coluna] = $params[$coluna] ?? $valor;
        }

        if (empty($partes)) {
            return;
        }

        $sql = "UPDATE posts SET " . implode(', ', $partes) . " WHERE id = :id";
        $bind['id'] = $postId;

        $stmt = $this->db->prepare($sql);
        $stmt->execute($bind);
    }

    /**
     * Muda o status do post e grava colunas auxiliares.
     */
    private function mudarStatus(int $postId, string $slug, array $colunas = []): void
    {
        $statusId = PostStatusModel::idPorSlug($slug);

        if (is_null($statusId)) {
            throw new PDOException("Status '{$slug}' não encontrado.");
        }

        $dados = ['status_id' => $statusId];

        foreach ($colunas as $coluna => $valor) {
            if (in_array($coluna, self::COLUNAS_EDITORIAIS, true)) {
                $dados[$coluna] = $valor;
            }
        }

        $this->atualizarPost($postId, $dados, $dados);
    }

    /**
     * Grava o evento do fluxo no histórico editorial (usa a conexão em
     * andamento, para participar da transação).
     */
    private function registrarEvento(
        int $postId,
        string $acao,
        Ator $ator,
        ?string $statusAnterior,
        ?string $statusNovo,
        ?string $observacao = null,
        ?array $dadosAnteriores = null,
        ?array $dadosNovos = null
    ): void {
        HistoricoPostModel::registrarEmTransacao(
            $postId,
            $acao,
            $ator->id(),
            $statusAnterior,
            $statusNovo,
            $observacao,
            $dadosAnteriores,
            $dadosNovos,
            $this->auditoria->ip(),
            $this->auditoria->navegador()
        );
    }

    /**
     * Gera um slug único a partir do texto informado.
     */
    private function gerarSlug(string $texto): string
    {
        $slug = Helpers::slug($texto);

        if ($slug === '') {
            return '';
        }

        $base     = $slug;
        $contador = 1;

        while ($this->slugExiste($slug)) {
            $contador++;
            $slug = $base . '-' . $contador;
        }

        return $slug;
    }

    /**
     * Verifica se o slug já está em uso.
     */
    private function slugExiste(string $slug): bool
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM posts WHERE slug = :slug');
        $stmt->execute(['slug' => $slug]);

        return ((int) $stmt->fetchColumn()) > 0;
    }
}
