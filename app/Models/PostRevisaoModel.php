<?php

namespace App\Models;

use App\Database\Conexao;
use App\Database\Model;

/**
 * Model da tabela `post_revisoes`.
 *
 * Implementa o versionamento de posts já publicados:
 *
 *   1. O autor edita um post publicado -> abre-se uma REVISÃO (estado
 *      'pendente') com o novo conteúdo e o post recebe `revisao_pendente = 1`.
 *   2. A versão pública continua no ar, intocada.
 *   3. A aprovação copia o conteúdo da revisão para o post, incrementa
 *      `versao_publicada` e cria um snapshot em `historico_posts`.
 *
 * Se a revisão for rejeitada ou descartada, o post volta ao estado anterior
 * sem alteração de conteúdo.
 */
class PostRevisaoModel extends Model
{
    protected string $tabela = 'post_revisoes';

    /** A tabela usa `criado_em` e não possui `atualizado_em`. */
    public string $colunaCriadoEm = 'criado_em';

    public string $colunaAtualizadoEm = '';

    protected ?array $fillable = null;

    protected array $guarded = [];

    public const ESTADO_PENDENTE   = 'pendente';
    public const ESTADO_APROVADA   = 'aprovada';
    public const ESTADO_REJEITADA  = 'rejeitada';
    public const ESTADO_DESCARTADA = 'descartada';

    public function casts(): array
    {
        return [
            'id'           => 'int',
            'post_id'      => 'int',
            'autor_id'     => 'int',
            'categoria_id' => 'int',
            'versao'       => 'int',
            'revisado_por' => 'int',
            'criado_em'    => 'datetime',
            'revisado_em'  => 'datetime',
        ];
    }

    /**
     * Abre (ou reusa) uma revisão pendente para o post informado.
     *
     * Se já existe uma revisão 'pendente' para o post, ela é atualizada com o
     * novo conteúdo, evitando acumular revisões concorrentes.
     *
     * @param array{titulo: string, resumo?: ?string, conteudo: string, slug: string, imagem_destacada?: ?string, categoria_id?: ?int} $dados
     */
    public static function abrir(int $postId, ?int $autorId, array $dados): ?int
    {
        $pdo = Conexao::getInstancia();

        $existente = self::pendenteDe($postId);

        if ($existente) {
            $stmt = $pdo->prepare(
                'UPDATE post_revisoes
                 SET titulo = :titulo, resumo = :resumo, conteudo = :conteudo, slug = :slug,
                     imagem_destacada = :imagem_destacada, categoria_id = :categoria_id, autor_id = :autor_id
                 WHERE id = :id'
            );

            $stmt->execute([
                'titulo'           => (string) ($dados['titulo'] ?? ''),
                'resumo'           => $dados['resumo'] ?? null,
                'conteudo'         => (string) ($dados['conteudo'] ?? ''),
                'slug'             => (string) ($dados['slug'] ?? ''),
                'imagem_destacada' => $dados['imagem_destacada'] ?? null,
                'categoria_id'     => !empty($dados['categoria_id']) ? (int) $dados['categoria_id'] : null,
                'autor_id'         => $autorId,
                'id'               => (int) $existente->id,
            ]);

            return (int) $existente->id;
        }

        $versao = self::proximaVersao($postId);

        $sql = "INSERT INTO post_revisoes
                    (post_id, autor_id, titulo, resumo, conteudo, slug,
                     imagem_destacada, categoria_id, versao, estado)
                VALUES
                    (:post_id, :autor_id, :titulo, :resumo, :conteudo, :slug,
                     :imagem_destacada, :categoria_id, :versao, 'pendente')";

        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                'post_id'          => $postId,
                'autor_id'         => $autorId,
                'titulo'           => (string) ($dados['titulo'] ?? ''),
                'resumo'           => $dados['resumo'] ?? null,
                'conteudo'         => (string) ($dados['conteudo'] ?? ''),
                'slug'             => (string) ($dados['slug'] ?? ''),
                'imagem_destacada' => $dados['imagem_destacada'] ?? null,
                'categoria_id'     => !empty($dados['categoria_id']) ? (int) $dados['categoria_id'] : null,
                'versao'           => $versao,
            ]);

            return (int) $pdo->lastInsertId();
        } catch (\PDOException $e) {
            error_log('[PostRevisaoModel] Falha ao abrir revisão: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Revisão pendente de um post (se houver).
     */
    public static function pendenteDe(int $postId): ?object
    {
        $sql = "SELECT * FROM post_revisoes
                WHERE post_id = :post_id AND estado = 'pendente'
                ORDER BY id DESC LIMIT 1";

        return (new self())->queryRaw($sql, ['post_id' => $postId], false) ?? null;
    }

    /**
     * Próxima versão de revisão de um post (baseada no histórico de revisões).
     */
    public static function proximaVersao(int $postId): int
    {
        $pdo = Conexao::getInstancia();

        $stmt = $pdo->prepare('SELECT COALESCE(MAX(versao), 0) AS maior FROM post_revisoes WHERE post_id = :post_id');
        $stmt->execute(['post_id' => $postId]);

        $resultado = $stmt->fetch(\PDO::FETCH_OBJ);

        return ((int) ($resultado->maior ?? 0)) + 1;
    }

    /**
     * Marca a revisão como revisada.
     */
    public static function marcarRevisada(int $revisaoId, string $estado, ?int $revisorId, ?string $observacao = null): bool
    {
        $pdo = Conexao::getInstancia();

        $sql = "UPDATE post_revisoes
                SET estado = :estado, revisado_por = :revisor, revisado_em = NOW(), observacao = :observacao
                WHERE id = :id";

        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                'estado'     => $estado,
                'revisor'    => $revisorId,
                'observacao' => $observacao,
                'id'         => $revisaoId,
            ]);

            return $stmt->rowCount() > 0;
        } catch (\PDOException $e) {
            error_log('[PostRevisaoModel] Falha ao marcar revisão: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Revisões de um post, da mais recente para a mais antiga.
     *
     * @return array<int, object>
     */
    public static function listarPorPost(int $postId, int $limite = 50): array
    {
        $sql = "SELECT pr.*, u.nome AS autor_nome, r.nome AS revisor_nome
                FROM post_revisoes AS pr
                LEFT JOIN usuarios AS u ON u.id = pr.autor_id
                LEFT JOIN usuarios AS r ON r.id = pr.revisado_por
                WHERE pr.post_id = :post_id
                ORDER BY pr.id DESC
                LIMIT {$limite}";

        return (new self())->queryRaw($sql, ['post_id' => $postId], true) ?? [];
    }

    /**
     * Fila de revisões pendentes de todo o sistema.
     *
     * @return array<int, object>
     */
    public static function listarPendentes(int $limite = 50, int $offset = 0): array
    {
        $sql = "SELECT pr.*, p.titulo AS post_titulo, p.slug AS post_slug,
                       p.status_id AS post_status_id, u.nome AS autor_nome
                FROM post_revisoes AS pr
                INNER JOIN posts AS p ON p.id = pr.post_id
                LEFT JOIN usuarios AS u ON u.id = pr.autor_id
                WHERE pr.estado = 'pendente'
                ORDER BY pr.criado_em ASC, pr.id ASC
                LIMIT {$limite} OFFSET {$offset}";

        return (new self())->queryRaw($sql, [], true) ?? [];
    }

    /**
     * Conta as revisões pendentes.
     */
    public static function contarPendentes(): int
    {
        $sql = "SELECT COUNT(*) AS total FROM post_revisoes WHERE estado = 'pendente'";

        $resultado = (new self())->queryRaw($sql, [], false);

        return (int) ($resultado->total ?? 0);
    }
}
