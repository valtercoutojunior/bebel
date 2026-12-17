<?php

namespace App\Services;

use App\Database\Conexao;
use App\Models\HistoricoPostModel;
use App\Models\PostStatusModel;
use PDO;

/**
 * Tarefas automáticas do fluxo editorial.
 *
 * Executadas por cron: publica os posts agendados cuja data chegou e
 * arquiva os posts publicados que atingiram a data de arquivamento.
 *
 * O status é resolvido por SLUG — nunca por id numérico fixo.
 */
class PostService
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Conexao::getInstancia();
    }

    public function executar(): void
    {
        $this->publicarPostsAgendados();
        $this->arquivarPosts();
    }

    /**
     * Publica os posts agendados cuja data de publicação já chegou.
     */
    private function publicarPostsAgendados(): int
    {
        $publicado = PostStatusModel::idPorSlug(PostStatusModel::PUBLICADO);
        $agendado  = PostStatusModel::idPorSlug(PostStatusModel::AGENDADO);

        if (is_null($publicado) || is_null($agendado)) {
            return 0;
        }

        $stmt = $this->db->prepare("
            UPDATE posts
            SET status_id = :publicado, publicado_em = NOW(), publicado_por = NULL
            WHERE status_id = :agendado
              AND publicado_em IS NOT NULL
              AND publicado_em <= NOW()
              AND deletado_em IS NULL
        ");

        $stmt->execute([
            'publicado' => $publicado,
            'agendado'  => $agendado,
        ]);

        $total = $stmt->rowCount();

        if ($total > 0) {
            $this->registrarEventos(
                PostStatusModel::AGENDADO,
                PostStatusModel::PUBLICADO,
                'post_publicado',
                'Publicação automática por agendamento.'
            );
        }

        return $total;
    }

    /**
     * Arquiva os posts publicados que atingiram a data de arquivamento.
     */
    private function arquivarPosts(): int
    {
        $publicado = PostStatusModel::idPorSlug(PostStatusModel::PUBLICADO);
        $arquivado = PostStatusModel::idPorSlug(PostStatusModel::ARQUIVADO);

        if (is_null($publicado) || is_null($arquivado)) {
            return 0;
        }

        $stmt = $this->db->prepare("
            UPDATE posts
            SET status_id = :arquivado
            WHERE status_id = :publicado
              AND arquivar_em IS NOT NULL
              AND arquivar_em <= NOW()
              AND deletado_em IS NULL
        ");

        $stmt->execute([
            'publicado' => $publicado,
            'arquivado' => $arquivado,
        ]);

        $total = $stmt->rowCount();

        if ($total > 0) {
            $this->registrarEventos(
                PostStatusModel::PUBLICADO,
                PostStatusModel::ARQUIVADO,
                'post_arquivado',
                'Arquivamento automático por data.'
            );
        }

        return $total;
    }

    /**
     * Registra no histórico editorial as transições feitas pelo sistema.
     * O `usuario_id` fica nulo porque a ação foi automática (cron).
     */
    private function registrarEventos(string $origem, string $destino, string $acao, string $observacao): void
    {
        $origemId = PostStatusModel::idPorSlug($origem);
        $destinoId = PostStatusModel::idPorSlug($destino);

        if (is_null($origemId) || is_null($destinoId)) {
            return;
        }

        $posts = $this->db->prepare("
            SELECT id FROM posts
            WHERE status_id = :destino AND deletado_em IS NULL
        ");

        $posts->execute(['destino' => $destinoId]);

        foreach ($posts->fetchAll(PDO::FETCH_COLUMN) as $postId) {
            HistoricoPostModel::registrar(
                (int) $postId,
                $acao,
                null,
                $origem,
                $destino,
                $observacao,
                ['status' => $origem],
                ['status' => $destino]
            );
        }
    }
}
