<?php

namespace App\Models;

use App\Core\Helpers;
use App\Database\Model;

/**
 * Model da tabela de permissoes.
 *
 * Segue o padrão Laravel: declara propriedades, casts e métodos de consulta.
 */
class PermissaoModel extends Model
{
    /**
     * Tabela utilizada pelo model.
     */
    protected string $tabela = 'permissoes';

    /**
     * Chave primária da tabela.
     */
    protected string $chavePrimaria = 'id';

    /**
     * Campos que podem ser preenchidos em massa.
     */
    protected ?array $fillable = [
        'nome',
        'label_slug',
        'slug',
        'descricao',
        'modulo',
    ];

    /**
     * Conversão automática dos tipos das colunas.
     */
    public function casts(): array
    {
        return [
            'id'            => 'int',
            'cadastrado_em' => 'datetime',
            'atualizado_em' => 'datetime',
        ];
    }

    /**
     * Executado antes de salvar.
     */
    protected function saving(): void
    {
        $this->normalizarTextos();
        $this->normalizarSlug();
    }

    /**
     * Normaliza os textos removendo espaços extras.
     */
    private function normalizarTextos(): void
    {
        foreach (['nome', 'descricao'] as $campo) {
            $valor = trim((string) ($this->getAttribute($campo) ?? ''));
            $this->setAttribute($campo, $valor === '' ? null : $valor);
        }

        // Coluna NOT NULL: normaliza apenas os espaços, nunca vira null
        $this->label_slug = trim((string) ($this->label_slug ?? ''));

        $this->modulo = $this->moduloCanonico((string) ($this->modulo ?? ''));
    }

    /**
     * Normaliza o slug, garantindo que seja único.
     */
    private function normalizarSlug(): void
    {
        $slug = trim((string) ($this->slug ?? ''));
        if ($slug === '') {
            $slug = (string) ($this->nome ?? '');
        }
        $this->slug = $this->gerarSlugUnico($slug, $this->id ?? null);
    }

    /**
     * Checa se um slug já existe.
     */
    public function checarSlugExiste(string $slug, ?int $excludeId = null): bool
    {
        $query = $this->newQuery()->where('slug', $slug);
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
        // Helpers::slug() usa hífen como separador, mas o catálogo de permissões
        // usa underscore (ex.: posts_index), igual aos módulos e aos slugs
        // já cadastrados. Normaliza para underscore.
        $slug = str_replace('-', '_', Helpers::slug($base));
        $sufixo = 0;
        $candidato = $slug;
        while ($this->checarSlugExiste($candidato, $excludeId)) {
            $sufixo++;
            $candidato = $slug . '_' . $sufixo;
            if ($sufixo > 1000) break;
        }
        return $candidato;
    }

    /**
     * Retorna a grafia "canônica" de um módulo já existente.
     */
    public function moduloCanonico(string $modulo): string
    {
        $modulo = trim($modulo);
        if ($modulo === '') {
            return 'Geral';
        }

        foreach ($this->buscarModulos() as $existente) {
            if (mb_strtolower($existente->modulo) === mb_strtolower($modulo)) {
                return $existente->modulo;
            }
        }

        return $modulo;
    }

    /**
     * Retorna todas as permissões, ordenadas por módulo e nome.
     */
    public function buscarOrdenadas(): array
    {
        return $this->newQuery()->orderBy('modulo', 'ASC')->orderBy('nome', 'ASC')->get();
    }

    /**
     * Busca permissões para o DataTables.
     */
    public function buscarParaDatatable(string $busca, string $colunaOrdenar, string $direcao, int $inicio, int $limite, string $modulo = ''): array
    {
        $colunasPermitidas = ['id', 'nome', 'slug', 'modulo', 'cadastrado_em'];
        if (!in_array($colunaOrdenar, $colunasPermitidas, true)) {
            $colunaOrdenar = 'modulo';
        }
        $direcao = strtoupper($direcao) === 'DESC' ? 'DESC' : 'ASC';

        $total = $this->newQuery()->count();

        $query = $this->newQuery();

        if ($busca !== '') {
            $query->whereRaw('(nome LIKE ? OR slug LIKE ? OR modulo LIKE ? OR descricao LIKE ?)', 
                ['%' . $busca . '%', '%' . $busca . '%', '%' . $busca . '%', '%' . $busca . '%']);
        }

        if ($modulo !== '') {
            $query->where('modulo', $modulo);
        }

        // Clonar para contar
        $queryCount = clone $query;
        $filtrados = $queryCount->count();

        $dados = $query->orderBy($colunaOrdenar, $direcao)
            ->limit($limite)
            ->offset($inicio)
            ->get();

        return [
            'total'     => $total,
            'filtrados' => $filtrados,
            'dados'     => $dados,
        ];
    }

    /**
     * Retorna a lista de módulos distintos já cadastrados.
     */
    public function buscarModulos(): array
    {
        return $this->queryRaw("SELECT DISTINCT modulo FROM {$this->tabela} ORDER BY modulo ASC", [], true) ?? [];
    }

    /**
     * Retorna todas as permissoes de acordo com o nivel de acesso.
     */
    public function permissoesPorNivelAcesso(?int $nivelAcesso): array
    {
        if ($nivelAcesso === null) {
            return [];
        }

        $query = "SELECT p.*
                  FROM {$this->tabela} AS p
                  INNER JOIN nivel_permissoes AS np ON np.permissao_id = p.id
                  WHERE np.nivel_id = :nivelAcesso
                  ORDER BY p.modulo ASC, p.nome ASC";

        return $this->queryRaw($query, ['nivelAcesso' => $nivelAcesso], true) ?? [];
    }
}