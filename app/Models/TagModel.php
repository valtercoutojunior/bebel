<?php

namespace App\Models;

use App\Core\Helpers;
use App\Database\Model;
use App\Database\Relacao;
use DateTimeInterface;

/**
 * Model da tabela de tags.
 *
 * Segue o mesmo padrão de um model do Laravel: aqui ficam apenas os
 * metadados (tabela, campos preenchíveis, casts e relações). Todo o SQL é
 * montado e executado pela classe App\Database\Model.
 *
 * Uso no controller:
 *
 *     // listagem com as relações carregadas (1 query para as tags + 1 para os posts)
 *     $tags = (new TagModel())->with('posts')->orderBy('nome')->get();
 *
 *     // criação
 *     $tag = (new TagModel())->fill($dados)->save();
 *
 *     // edição
 *     $tag = (new TagModel())->find($id);
 *     $tag->fill($dados)->save();
 *
 *     // acesso às relações (igual ao Eloquent)
 *     $tag->posts;              // lista de PostModel
 *     $tag->posts()->contar();  // quantidade de posts da tag
 */
class TagModel extends Model
{
    /**
     * Tabela utilizada pelo model.
     */
    protected string $tabela = 'tags';

    /**
     * Chave primária da tabela.
     */
    protected string $chavePrimaria = 'id';

    /**
     * Campos que podem ser preenchidos em massa (atribuição em massa).
     *
     * Todo campo fora desta lista é bloqueado pelo fill().
     */
    protected ?array $fillable = [
        'nome',
        'slug',
        'descricao'
    ];

    /* ---------------------------------------------------------------------
     |  Casts
     | -------------------------------------------------------------------- */

    /**
     * Conversão automática dos tipos das colunas.
     *
     * As colunas de data passam a ser lidas como DateTimeImmutable e podem ser
     * atribuídas com string ou objeto DateTime.
     *
     * @return array<string, string>
     */
    public function casts(): array
    {
        return [
            'id'            => 'int',
            'cadastrado_em' => 'datetime',
            'atualizado_em' => 'datetime',
            'deletado_em'   => 'datetime',
        ];
    }

    /* ---------------------------------------------------------------------
     |  Relações (declaradas sem SQL)
     | -------------------------------------------------------------------- */

    /**
     * Posts vinculados à tag (N:N via tabela post_tags).
     */
    public function posts(): Relacao
    {
        return $this->belongsToMany(PostModel::class, 'post_tags', 'tag_id', 'post_id');
    }

    /**
     * Vínculos da tag com os posts (1:N via post_tags.tag_id).
     */
    public function postTags(): Relacao
    {
        return $this->hasMany(PostTagModel::class, 'tag_id');
    }

    /* ---------------------------------------------------------------------
     |  Ciclo de vida
     | -------------------------------------------------------------------- */

    /**
     * Executado antes de salvar (evento saving do Laravel).
     *
     * Gera o slug a partir do nome quando ele não informado.
     */
    protected function saving(): void
    {
        $slug = trim((string) ($this->slug ?? ''));

        if ($slug === '') {
            $this->slug = $this->gerarSlugUnico((string) ($this->nome ?? ''));
            return;
        }

        $this->slug = Helpers::slug($slug);
    }

    /* ---------------------------------------------------------------------
     |  Consultas
     | -------------------------------------------------------------------- */

    /**
     * Retorna todas as tags, ordenadas por nome — usadas no formulário de posts.
     *
     * @return array<int, TagModel>
     */
    public function buscarOrdenadas(): array
    {
        return $this->orderBy('nome')->get();
    }

    /**
     * Retorna as tags com a quantidade de posts, usando o carregamento
     * antecipado das relações (comportamento equivalente ao with('posts')).
     *
     * @return array<int, TagModel>
     */
    public function buscarComQuantidadeDePosts(): array
    {
        return $this
            ->with('posts')
            ->orderBy('nome')
            ->get();
    }

    /**
     * Retorna a tag com os posts carregados.
     */
    public function buscarComRelacoes(int $id): ?TagModel
    {
        return $this->newQuery()->with('posts')->find($id);
    }

    /* ---------------------------------------------------------------------
     |  Slug
     | -------------------------------------------------------------------- */

    /**
     * Verifica se o slug informado já pertence a outra tag.
     */
    public function checarSlugExiste(string $slug, ?int $excludeId = null): bool
    {
        $consulta = $this->newQuery()->where('slug', $slug);

        if (!is_null($excludeId)) {
            $consulta->where('id', '!=', $excludeId);
        }

        return $consulta->existe();
    }

    /**
     * Gera um slug único a partir do texto informado.
     */
    public function gerarSlugUnico(string $base, ?int $excludeId = null): string
    {
        $slug      = Helpers::slug($base);
        $candidato = $slug;
        $sufixo    = 0;

        while ($this->checarSlugExiste($candidato, $excludeId)) {
            $sufixo++;
            $candidato = $slug . '_' . $sufixo;

            if ($sufixo > 1000) {
                break;
            }
        }

        return $candidato;
    }

    /* ---------------------------------------------------------------------
     |  Accessors
     | -------------------------------------------------------------------- */

    /**
     * Data de cadastro formatada em pt-BR (ex.: 01/03/2026 23:45:35).
     */
    public function getCadastradoEmFormatado(): ?string
    {
        return $this->formatarData($this->cadastrado_em);
    }

    /**
     * Data de atualização formatada em pt-BR.
     */
    public function getAtualizadoEmFormatado(): ?string
    {
        return $this->formatarData($this->atualizado_em);
    }

    /**
     * Formata uma data (string ou DateTimeInterface) em pt-BR.
     *
     * @param DateTimeInterface|string|null $data
     */
    public function formatarData($data, string $formato = 'd/m/Y H:i:s'): ?string
    {
        if ($data === null || $data === '') {
            return null;
        }

        $objeto = $data instanceof DateTimeInterface ? $data : $this->asDateTime($data);

        return $objeto ? $objeto->format($formato) : null;
    }
}
