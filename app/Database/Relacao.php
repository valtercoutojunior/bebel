<?php

namespace App\Database;

/**
 * Descritor de um relacionamento entre models.
 *
 * A relação NÃO possui SQL nem executa consultas: ela apenas descreve como os
 * modelos se ligam. Quem monta e executa o SQL é sempre a classe Model
 * (através dos métodos resultadosDaRelacao(), contarRegistrosDaRelacao(),
 * vincularNaRelacao(), sincronizarNaRelacao() e desvincularDaRelacao()).
 *
 * Assim uma model declara a relação de forma declarativa, sem SQL:
 *
 *     public function posts(): Relacao
 *     {
 *         return $this->belongsToMany(PostModel::class, 'post_tags', 'tag_id', 'post_id');
 *     }
 *
 * E pode ser usada como no Laravel:
 *
 *     $tag->posts;    // lista carregada sob demanda
 *     $tag->posts()->contar();
 *     TagModel::with('posts')->get();
 */
class Relacao
{
    public const HAS_ONE = 'hasOne';
    public const HAS_MANY = 'hasMany';
    public const BELONGS_TO = 'belongsTo';
    public const BELONGS_TO_MANY = 'belongsToMany';

    /**
     * @param Model        $modelo              Model "dono" da relação.
     * @param string       $tipo                Tipo do relacionamento (constantes desta classe).
     * @param string       $classe              Classe do model relacionado.
     * @param string|null  $chaveEstrangeira    Chave estrangeira.
     * @param string|null  $chaveLocal          Chave usada no model dono.
     * @param string|null  $chaveRelacionada    Chave usada no model relacionado.
     * @param string|null  $tabelaPivo          Tabela pivô (N:N).
     * @param string|null  $chavePivoLocal      Coluna da tabela pivô que aponta para o model dono.
     * @param string|null  $chavePivoRelacionada Coluna da tabela pivô que aponta para o model relacionado.
     */
    public function __construct(
        public readonly Model $modelo,
        public readonly string $tipo,
        public readonly string $classe,
        public readonly ?string $chaveEstrangeira = null,
        public readonly ?string $chaveLocal = null,
        public readonly ?string $chaveRelacionada = null,
        public readonly ?string $tabelaPivo = null,
        public readonly ?string $chavePivoLocal = null,
        public readonly ?string $chavePivoRelacionada = null,
    ) {
    }

    /**
     * Registros relacionados com o model dono.
     *
     * @return array<int, Model>
     */
    public function getResults(): array
    {
        return $this->modelo->resultadosDaRelacao($this);
    }

    /**
     * Todos os registros relacionados com o model dono.
     *
     * @return array<int, Model>
     */
    public function all(): array
    {
        return $this->getResults();
    }

    /**
     * Primeiro registro da relação (belongsTo/hasOne).
     */
    public function get(): ?Model
    {
        return $this->first();
    }


    /**
     * Primeiro registro da relação (belongsTo/hasOne) ou o primeiro da lista.
     */
    public function first(): ?Model
    {
        $resultados = $this->getResults();
        return $resultados[0] ?? null;
    }

    /**
     * Quantidade de registros relacionados.
     */
    public function contar(): int
    {
        return $this->modelo->contarRegistrosDaRelacao($this);
    }

    /**
     * Verifica se existe ao menos um registro relacionado.
     */
    public function existe(): bool
    {
        return $this->contar() > 0;
    }

    /**
     * Valores de uma única coluna dos registros relacionados.
     *
     * @example $tag->posts()->pluck('titulo');
     */
    public function pluck(string $coluna): array
    {
        return $this->modelo->pluckDaRelacao($this, $coluna);
    }

    /**
     * Vincula registros ao model dono através da tabela pivô (N:N).
     *
     * @param int|array    $ids     Id(s) do model relacionado.
     * @param array        $extra   Colunas extras do pivô.
     */
    public function vincular(int|array $ids, array $extra = []): bool
    {
        return $this->modelo->vincularNaRelacao($this, $ids, $extra);
    }

    /**
     * Substitui todos os vínculos da tabela pivô pelos ids informados (N:N).
     *
     * @param array $ids
     */
    public function sincronizar(array $ids): bool
    {
        return $this->modelo->sincronizarNaRelacao($this, $ids);
    }

    /**
     * Remove vínculos da tabela pivô (N:N).
     *
     * @param int|array|null $ids Quando null, remove todos os vínculos do model dono.
     */
    public function desvincular(int|array|null $ids = null): bool
    {
        if (!is_null($ids) && !is_array($ids)) {
            $ids = [$ids];
        }

        return $this->modelo->desvincularDaRelacao($this, $ids);
    }
}
