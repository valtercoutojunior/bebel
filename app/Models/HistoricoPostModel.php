<?php

namespace App\Models;

use App\Database\Conexao;
use App\Database\Model;
use PDO;

/**
 * Model da tabela `historico_posts_eventos`.
 *
 * Guarda o HISTÓRICO EDITORIAL: cada ação do fluxo (criação, envio para
 * revisão, aprovação, rejeição, publicação, arquivamento, exclusão) com o
 * status anterior, o novo e a justificativa.
 *
 * Não confundir com `historico_posts` (model PostVersaoModel), que guarda o
 * snapshot do CONTEÚDO de cada versão do post.
 */
class HistoricoPostModel extends Model
{
    protected string $tabela = 'historico_posts_eventos';

    /** A tabela não possui `atualizado_em`: eventos são imutáveis. */
    public string $colunaAtualizadoEm = '';

    protected ?array $fillable = null;

    protected array $guarded = [];

    public function casts(): array
    {
        return [
            'id'                => 'int',
            'post_id'           => 'int',
            'usuario_id'        => 'int',
            'dados_anteriores'  => 'json',
            'dados_novos'       => 'json',
            'cadastrado_em'     => 'datetime',
        ];
    }

    /**
     * Registra um evento do fluxo editorial.
     *
     * @param array<string, mixed> $dadosAnteriores
     * @param array<string, mixed> $dadosNovos
     */
    public static function registrar(
        int $postId,
        string $acao,
        ?int $usuarioId = null,
        ?string $statusAnterior = null,
        ?string $statusNovo = null,
        ?string $observacao = null,
        ?array $dadosAnteriores = null,
        ?array $dadosNovos = null,
        ?string $ip = null,
        ?string $userAgent = null
    ): ?int {
        $modelo = new self();

        $modelo->fill([
            'post_id'           => $postId,
            'usuario_id'        => $usuarioId,
            'acao'              => substr((string) $acao, 0, 100),
            'status_anterior'   => $statusAnterior,
            'status_novo'       => $statusNovo,
            'observacao'        => $observacao,
            'dados_anteriores'  => $dadosAnteriores,
            'dados_novos'       => $dadosNovos,
            'ip'                => $ip,
            'user_agent'        => $userAgent ? substr($userAgent, 0, 255) : null,
        ]);

        if (!$modelo->salvar()) {
            return null;
        }

        return (int) $modelo->id;
    }

    /**
     * Histórico de um post, do mais recente para o mais antigo.
     *
     * @return array<int, object>
     */
    public static function listarPorPost(int $postId, int $limite = 100): array
    {
        $sql = "SELECT he.*, u.nome AS usuario_nome, u.avatar AS usuario_avatar
                FROM historico_posts_eventos AS he
                LEFT JOIN usuarios AS u ON u.id = he.usuario_id
                WHERE he.post_id = :post_id
                ORDER BY he.cadastrado_em DESC, he.id DESC
                LIMIT {$limite}";

        return (new self())->queryRaw($sql, ['post_id' => $postId], true) ?? [];
    }

    /**
     * Histórico recente de vários posts (usado na listagem da fila editorial).
     *
     * @param array<int, int> $postIds
     * @return array<int, object>
     */
    public static function listarPorPosts(array $postIds, int $limite = 200): array
    {
        $postIds = array_values(array_unique(array_filter(array_map('intval', $postIds))));

        if (empty($postIds)) {
            return [];
        }

        $marcadores = implode(', ', array_fill(0, count($postIds), '?'));

        $sql = "SELECT he.*, u.nome AS usuario_nome
                FROM historico_posts_eventos AS he
                LEFT JOIN usuarios AS u ON u.id = he.usuario_id
                WHERE he.post_id IN ({$marcadores})
                ORDER BY he.cadastrado_em DESC, he.id DESC
                LIMIT {$limite}";

        return (new self())->queryRaw($sql, $postIds, true) ?? [];
    }

    /**
     * Quantidade de eventos por ação, para o painel de auditoria.
     *
     * @return array<int, object>
     */
    public static function totaisPorAcao(?int $postId = null): array
    {
        $filtro = '';
        $params  = [];

        if (!is_null($postId)) {
            $filtro = 'WHERE post_id = :post_id';
            $params = ['post_id' => $postId];
        }

        $sql = "SELECT acao, COUNT(*) AS total
                FROM historico_posts_eventos
                {$filtro}
                GROUP BY acao
                ORDER BY total DESC";

        return (new self())->queryRaw($sql, $params, true) ?? [];
    }

    /**
     * Grava o evento dentro de uma transação já aberta, usando a mesma
     * conexão PDO. Chamado pelos serviços para garantir atomicidade.
     */
    public static function registrarEmTransacao(
        int $postId,
        string $acao,
        ?int $usuarioId = null,
        ?string $statusAnterior = null,
        ?string $statusNovo = null,
        ?string $observacao = null,
        ?array $dadosAnteriores = null,
        ?array $dadosNovos = null,
        ?string $ip = null,
        ?string $userAgent = null
    ): ?int {
        $pdo = Conexao::getInstancia();

        $sql = "INSERT INTO historico_posts_eventos
                    (post_id, usuario_id, acao, status_anterior, status_novo,
                     observacao, dados_anteriores, dados_novos, ip, user_agent)
                VALUES
                    (:post_id, :usuario_id, :acao, :status_anterior, :status_novo,
                     :observacao, :dados_anteriores, :dados_novos, :ip, :user_agent)";

        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                'post_id'          => $postId,
                'usuario_id'       => $usuarioId,
                'acao'             => substr((string) $acao, 0, 100),
                'status_anterior'  => $statusAnterior,
                'status_novo'      => $statusNovo,
                'observacao'       => $observacao,
                'dados_anteriores' => is_null($dadosAnteriores) ? null : json_encode($dadosAnteriores, JSON_UNESCAPED_UNICODE),
                'dados_novos'      => is_null($dadosNovos) ? null : json_encode($dadosNovos, JSON_UNESCAPED_UNICODE),
                'ip'               => $ip,
                'user_agent'       => $userAgent ? substr($userAgent, 0, 255) : null,
            ]);

            return (int) $pdo->lastInsertId();
        } catch (\PDOException $e) {
            error_log('[HistoricoPostModel] Falha ao registrar evento: ' . $e->getMessage());
            return null;
        }
    }
}
