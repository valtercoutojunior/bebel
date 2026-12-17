<?php

namespace App\Models;

use App\Database\Model;
use App\Database\Relacao;

/**
 * Model da tabela pivô de post_tags.
 *
 * Segue o padrão Laravel: declara propriedades, casts e relations.
 */
class PostTagModel extends Model
{
    /**
     * Tabela utilizada pelo model.
     */
    protected string $tabela = 'post_tags';

    /**
     * Chave primária da tabela.
     */
    protected string $chavePrimaria = 'id';

    /**
     * Campos que podem ser preenchidos em massa.
     */
    protected ?array $fillable = [
        'post_id',
        'tag_id',
    ];

    /**
     * Conversão automática dos tipos das colunas.
     */
    public function casts(): array
    {
        return [
            'id'            => 'int',
            'post_id'       => 'int',
            'tag_id'        => 'int',
            'cadastrado_em' => 'datetime',
        ];
    }

    /**
     * Retorna todas as vinculações post-tag, com os dados do post e da tag.
     */
    public function buscarTodasComRelacoes(): array
    {
        $sql = "SELECT pt.id, pt.post_id, pt.tag_id, pt.cadastrado_em,
                       po.titulo AS post_titulo, po.slug AS post_slug,
                       tg.nome AS tag_nome, tg.slug AS tag_slug
                FROM {$this->tabela} AS pt
                INNER JOIN posts AS po ON po.id = pt.post_id
                INNER JOIN tags AS tg ON tg.id = pt.tag_id
                ORDER BY po.titulo ASC, tg.nome ASC";

        return $this->queryRaw($sql, [], true) ?? [];
    }

    /**
     * Retorna uma vinculação post-tag pelo id, com os dados do post e da tag.
     */
    public function buscarDetalhes(int $id): bool|object
    {
        $sql = "SELECT pt.id, pt.post_id, pt.tag_id, pt.cadastrado_em,
                       po.titulo AS post_titulo, po.slug AS post_slug,
                       tg.nome AS tag_nome, tg.slug AS tag_slug
                FROM {$this->tabela} AS pt
                INNER JOIN posts AS po ON po.id = pt.post_id
                INNER JOIN tags AS tg ON tg.id = pt.tag_id
                WHERE pt.id = :id";

        $resultado = $this->queryRaw($sql, ['id' => $id], false);
        return $resultado ?? false;
    }

    /**
     * Retorna os IDs das tags vinculadas a um post.
     */
    public function buscarTagsDoPost(int $postId): array
    {
        $post = (new PostModel())->newQuery()->find($postId);

        if (!$post) {
            return [];
        }

        return array_map('intval', $post->tags()->pluck('id'));
    }

    /**
     * Retorna as tags vinculadas a um post com os dados de cada tag.
     *
     * Usado na tela de detalhes do post, onde é necessário exibir o nome e o
     * slug de cada tag vinculada (e não apenas os ids).
     *
     * @param int $postId
     * @return array<int, object>
     */
    public function buscarTagsComDadosDoPost(int $postId): array
    {
        $sql = "SELECT tg.id, tg.nome, tg.slug
                FROM {$this->tabela} AS pt
                INNER JOIN tags AS tg ON tg.id = pt.tag_id
                WHERE pt.post_id = :post_id
                ORDER BY tg.nome ASC";

        return $this->queryRaw($sql, ['post_id' => $postId], true) ?? [];
    }

    /**
     * Sincroniza as tags vinculadas a um post (post_tags).
     */
    public function sincronizarTags(int $postId, array $tagIds): bool
    {
        $post = (new PostModel())->newQuery()->find($postId);

        if (!$post) {
            $this->erro = 'Post não encontrado.';
            return false;
        }

        return $post->tags()->sincronizar($tagIds);
    }
}