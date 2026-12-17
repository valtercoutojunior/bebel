<?php

namespace App\Models;

use App\Database\Conexao;
use App\Database\Model;

/**
 * Model da tabela `historico_posts`.
 *
 * Guarda o SNAPSHOT DE VERSÕES do conteúdo do post (título, resumo e
 * conteúdo de cada versão). É o que alimenta o "versionamento de posts"
 * pedido na especificação.
 *
 * O histórico de AÇÕES do fluxo editorial fica em HistoricoPostModel
 * (tabela `historico_posts_eventos`).
 */
class PostVersaoModel extends Model
{
    protected string $tabela = 'historico_posts';

    /** A tabela não possui `atualizado_em`: versões são imutáveis. */
    public string $colunaAtualizadoEm = '';

    protected ?array $fillable = null;

    protected array $guarded = [];

    public function casts(): array
    {
        return [
            'id'            => 'int',
            'post_id'       => 'int',
            'usuario_id'    => 'int',
            'versao'        => 'int',
            'cadastrado_em' => 'datetime',
        ];
    }

    /**
     * Registra o snapshot de uma versão do post.
     *
     * @param array{titulo?: string, resumo?: ?string, conteudo?: string} $dados
     */
    public static function registrarVersao(
        int $postId,
        int $usuarioId,
        array $dados,
        ?int $versao = null
    ): ?int {
        $pdo = Conexao::getInstancia();

        if (is_null($versao)) {
            $versao = self::proximaVersao($postId);
        }

        $sql = "INSERT INTO historico_posts
                    (post_id, usuario_id, titulo, resumo, conteudo, versao)
                VALUES
                    (:post_id, :usuario_id, :titulo, :resumo, :conteudo, :versao)";

        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                'post_id'    => $postId,
                'usuario_id' => $usuarioId,
                'titulo'     => (string) ($dados['titulo'] ?? ''),
                'resumo'     => $dados['resumo'] ?? null,
                'conteudo'   => (string) ($dados['conteudo'] ?? ''),
                'versao'     => $versao,
            ]);

            return (int) $pdo->lastInsertId();
        } catch (\PDOException $e) {
            error_log('[PostVersaoModel] Falha ao registrar versão: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Próximo número de versão de um post.
     */
    public static function proximaVersao(int $postId): int
    {
        $pdo = Conexao::getInstancia();

        $stmt = $pdo->prepare('SELECT COALESCE(MAX(versao), 0) AS maior FROM historico_posts WHERE post_id = :post_id');
        $stmt->execute(['post_id' => $postId]);

        $resultado = $stmt->fetch(\PDO::FETCH_OBJ);

        return ((int) ($resultado->maior ?? 0)) + 1;
    }

    /**
     * Versões de um post, da mais recente para a mais antiga.
     *
     * @return array<int, object>
     */
    public static function listarPorPost(int $postId, int $limite = 50): array
    {
        $sql = "SELECT hv.*, u.nome AS usuario_nome
                FROM historico_posts AS hv
                LEFT JOIN usuarios AS u ON u.id = hv.usuario_id
                WHERE hv.post_id = :post_id
                ORDER BY hv.versao DESC, hv.id DESC
                LIMIT {$limite}";

        return (new self())->queryRaw($sql, ['post_id' => $postId], true) ?? [];
    }

    /**
     * Recupera uma versão específica.
     */
    public static function buscarVersao(int $postId, int $versao): ?object
    {
        $sql = 'SELECT * FROM historico_posts WHERE post_id = :post_id AND versao = :versao LIMIT 1';

        $resultado = (new self())->queryRaw($sql, ['post_id' => $postId, 'versao' => $versao], false);

        return $resultado ?? null;
    }
}
