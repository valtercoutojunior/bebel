<?php

namespace App\Models;

use App\Core\Helpers;
use App\Database\Model;
use App\Database\Relacao;
use DateTimeInterface;

/**
 * Model da tabela de categorias.
 *
 * Segue o padrão de um model do Laravel: aqui ficam apenas os
 * metadados (tabela, campos preenchíveis, casts, escopos de consulta).
 * Todo o SQL é montado e executado pela classe App\Database\Model.
 */
class CategoriaModel extends Model
{
    /**
     * Tabela utilizada pelo model.
     */
    protected string $tabela = 'categorias';

    /**
     * Chave primária da tabela.
     */
    protected string $chavePrimaria = 'id';

    /**
     * Campos que podem ser preenchidos em massa (atribuição em massa).
     */
    protected ?array $fillable = [
        'nome',
        'slug',
        'descricao',
        'icone',
        'status',
        'deletado_em'
    ];

    /* ---------------------------------------------------------------------
     |  Casts
     | -------------------------------------------------------------------- */

    /**
     * Conversão automática dos tipos das colunas.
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
     |  Relações
     | -------------------------------------------------------------------- */

    /**
     * Posts vinculados a esta categoria.
     */
    public function posts(): Relacao
    {
        return $this->hasMany(PostModel::class, 'categoria_id');
    }

    /* ---------------------------------------------------------------------
     |  Ciclo de vida
     | -------------------------------------------------------------------- */

    /**
     * Executado antes de salvar (evento saving do Laravel).
     */
    protected function saving(): void
    {
        $this->normalizarTextos();
        $this->normalizarSlug();
        $this->normalizarStatus();
    }

    /**
     * Normaliza os textos da model.
     */
    private function normalizarTextos(): void
    {
        foreach (['nome', 'descricao', 'icone'] as $campo) {
            $valor = $this->getAttribute($campo);
            if (is_string($valor)) {
                $valor = trim($valor);
                $this->setAttribute($campo, $valor === '' ? null : $valor);
            }
        }
    }

    /**
     * Normaliza o status garantindo valores válidos.
     */
    private function normalizarStatus(): void
    {
        $status = (string) ($this->status ?? 'ativa');
        $this->status = in_array($status, ['ativa', 'inativa'], true) ? $status : 'ativa';
    }

    /**
     * Normaliza o slug da categoria, gerando um automaticamente caso esteja vazio.
     */
    private function normalizarSlug(): void
    {
        $slug = trim((string) ($this->slug ?? ''));
        if ($slug === '') {
            $slug = (string) ($this->nome ?? '');
        }
        $this->slug = $this->gerarSlugUnico($slug, $this->id ?? null);
    }

    /* ---------------------------------------------------------------------
     |  Consultas
     | -------------------------------------------------------------------- */

    /**
     * Checa se um slug já existe entre as categorias não deletadas, excluindo um id opcional.
     */
    public function checarSlugExiste(string $slug, ?int $excludeId = null): bool
    {
        $query = $this->newQuery()->where('slug', $slug)->whereNull('deletado_em');
        if (!is_null($excludeId)) {
            $query->where('id', '!=', $excludeId);
        }
        return $query->existe();
    }

    /**
     * Gera um slug único a partir do nome/base.
     */
    public function gerarSlugUnico(string $base, ?int $excludeId = null): string
    {
        $slug      = Helpers::slug($base);
        $candidato = $slug;
        $sufixo    = 0;

        while ($this->checarSlugExiste($candidato, $excludeId)) {
            $sufixo++;
            $candidato = $slug . '-' . $sufixo;
            if ($sufixo > 1000) break;
        }

        return $candidato;
    }

    /**
     * Busca uma categoria pelo ID, ignorando as deletadas.
     */
    public function buscarPorId(int $id): ?CategoriaModel
    {
        return $this->newQuery()->where('id', $id)->whereNull('deletado_em')->first();
    }

    /**
     * Retorna todas as categorias não deletadas, ordenadas por nome.
     */
    public function buscarOrdenadas(): array
    {
        return $this->newQuery()->whereNull('deletado_em')->orderBy('nome', 'ASC')->get();
    }

    /**
     * Retorna apenas as categorias ativas e não deletadas.
     */
    public function buscarAtivas(): array
    {
        return $this->newQuery()
            ->where('status', 'ativa')
            ->whereNull('deletado_em')
            ->orderBy('nome', 'ASC')
            ->get();
    }

    /**
     * Retorna as categorias que estão na lixeira (soft-deletadas).
     */
    public function buscarDeletadas(): array
    {
        return $this->newQuery()
            ->whereNotNull('deletado_em')
            ->orderBy('deletado_em', 'DESC')
            ->get();
    }

    /**
     * Move a categoria para a lixeira (soft delete).
     */
    public function moverParaLixeira(int $id): bool
    {
        $categoria = $this->buscarPorId($id);
        if (!$categoria) {
            return false;
        }
        $categoria->deletado_em = date('Y-m-d H:i:s');
        return $categoria->salvar();
    }

    /**
     * Restaura uma categoria da lixeira.
     */
    public function restaurar(int $id): bool
    {
        $categoria = $this->newQuery()->where('id', $id)->first();
        if (!$categoria) {
            return false;
        }
        $categoria->deletado_em = null;
        return $categoria->salvar();
    }

    /**
     * Remove definitivamente uma categoria.
     */
    public function excluirPermanente(int $id): bool
    {
        $categoria = $this->newQuery()->where('id', $id)->first();
        if (!$categoria) {
            return false;
        }
        return $categoria->deletar();
    }

    /**
     * Retorna todas as categorias ativas e não deletadas, com a contagem de
     * posts publicados de cada uma. Usado na listagem pública.
     */
    public function buscarTudo(): array
    {
        $sql = "SELECT c.id, c.nome, c.slug, c.descricao, c.icone, COUNT(p.id) AS total_posts
                FROM categorias c
                LEFT JOIN posts p ON p.categoria_id = c.id
                    AND p.status_id = (SELECT id FROM posts_status WHERE slug = 'publicado')
                WHERE c.status = 'ativa' AND c.deletado_em IS NULL
                GROUP BY c.id, c.nome, c.slug, c.descricao, c.icone
                ORDER BY c.nome ASC";

        return $this->queryRaw($sql, [], true) ?? [];
    }

    /**
     * Retorna uma lista curta de categorias para a sidebar do site.
     */
    public function buscarCategoriasParaSidebar(int $limite = 5): array
    {
        $sql = "SELECT c.id, c.nome, c.slug, c.icone, COUNT(p.id) AS total_posts
                FROM categorias c
                LEFT JOIN posts p ON p.categoria_id = c.id
                    AND p.status_id = (SELECT id FROM posts_status WHERE slug = 'publicado')
                WHERE c.status = 'ativa' AND c.deletado_em IS NULL
                GROUP BY c.id, c.nome, c.slug
                ORDER BY total_posts DESC, c.nome ASC
                LIMIT {$limite}";

        return $this->queryRaw($sql, [], true) ?? [];
    }

    /**
     * Busca uma categoria pelo slug, ignorando as inativas e deletadas.
     *
     * Usada pelas URLs públicas no formato `/categoria/{slug}`.
     */
    public function buscarPorSlug(string $slug): ?object
    {
        $slug = trim($slug);

        if ($slug === '') {
            return null;
        }

        return $this->newQuery()
            ->where('slug', $slug)
            ->where('status', 'ativa')
            ->whereNull('deletado_em')
            ->first();
    }

    /**
     * Busca uma categoria pelo ID ou pelo slug, ignorando as inativas e deletadas.
     *
     * Aceita tanto `/categoria/1` quanto `/categoria/tecnologia`.
     */
    public function buscarPorIdOuSlug(string|int $identificador): ?object
    {
        if (is_numeric($identificador)) {
            return $this->newQuery()
                ->where('id', (int) $identificador)
                ->where('status', 'ativa')
                ->whereNull('deletado_em')
                ->first();
        }

        return $this->buscarPorSlug((string) $identificador);
    }

    /* ---------------------------------------------------------------------
     |  Accessors
     | -------------------------------------------------------------------- */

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
