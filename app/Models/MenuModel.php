<?php

namespace App\Models;

use App\Core\Helpers;
use App\Database\Model;

/**
 * Model da tabela de menus.
 *
 * Um menu é um conjunto de itens usado pelo site (cabeçalho, rodapé,
 * menu mobile, etc.). Os itens vivem em `menus_itens` e podem ser
 * hierárquicos através de `parent_id`.
 *
 * @see MenuItemModel
 */
class MenuModel extends Model
{
    /**
     * Tabela utilizada pelo model.
     */
    protected string $tabela = 'menus';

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
        'localizacao',
        'icone',
        'status',
        'deletado_em',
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
     * Itens que pertencem a este menu.
     */
    public function itens(): \App\Database\Relacao
    {
        return $this->hasMany(MenuItemModel::class, 'menu_id');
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
        $this->normalizarStatus();
        $this->normalizarSlug();
    }

    /**
     * Normaliza os textos do menu.
     */
    private function normalizarTextos(): void
    {
        foreach (['nome', 'descricao', 'localizacao', 'icone'] as $campo) {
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
        $status = (string) ($this->status ?? 'ativo');
        $this->status = in_array($status, ['ativo', 'inativo'], true) ? $status : 'ativo';
    }

    /**
     * Normaliza o slug, gerando um automaticamente a partir do nome.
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
     * Retorna todos os menus não deletados, ordenados por nome.
     */
    public function buscarOrdenadas(): array
    {
        return $this->newQuery()->whereNull('deletado_em')->orderBy('nome', 'ASC')->get();
    }

    /**
     * Retorna os menus não deletados marcados como ativo.
     */
    public function buscarAtivos(): array
    {
        return $this->newQuery()
            ->where('status', 'ativo')
            ->whereNull('deletado_em')
            ->orderBy('nome', 'ASC')
            ->get();
    }

    /**
     * Retorna os menus que estão na lixeira (soft-deletados).
     */
    public function buscarDeletadas(): array
    {
        return $this->newQuery()
            ->whereNotNull('deletado_em')
            ->orderBy('deletado_em', 'DESC')
            ->get();
    }

    /**
     * Busca um menu pelo ID, ignorando os deletados.
     */
    public function buscarPorId(int $id): ?MenuModel
    {
        return $this->newQuery()->where('id', $id)->whereNull('deletado_em')->first();
    }

    /**
     * Busca um menu pelo slug, ignorando os deletados.
     */
    public function buscarPorSlug(string $slug): ?MenuModel
    {
        return $this->newQuery()->where('slug', $slug)->whereNull('deletado_em')->first();
    }

    /**
     * Busca o menu ativo de uma localização (header, footer, mobile...).
     */
    public function buscarAtivoPorLocalizacao(string $localizacao): ?MenuModel
    {
        return $this->newQuery()
            ->where('localizacao', $localizacao)
            ->where('status', 'ativo')
            ->whereNull('deletado_em')
            ->orderBy('nome', 'ASC')
            ->first();
    }

    /**
     * Retorna todos os itens de um menu, ordenados, já em formato de árvore.
     *
     * Cada item recebe a chave `filhos` com os subitens aninhados.
     *
     * @return array<int, object>
     */
    public function arvoreDeItens(int $menuId): array
    {
        $itens = (new MenuItemModel())->buscarPorMenu($menuId);

        return $this->montarArvore($itens);
    }

    /**
     * Monta a hierarquia de itens a partir de uma lista plana.
     *
     * @param array<int, object> $itens
     * @return array<int, object>
     */
    public function montarArvore(array $itens, ?int $parentId = null): array
    {
        $arvore = [];

        foreach ($itens as $item) {
            $item->filhos = [];

            if ((int) ($item->parent_id ?? 0) !== (int) ($parentId ?? 0)) {
                continue;
            }

            $item->filhos       = $this->montarArvore($itens, (int) $item->id);
            $item->tem_filhos   = count($item->filhos) > 0;
            $arvore[]           = $item;
        }

        return $arvore;
    }

    /**
     * Conta a quantidade de itens de um menu.
     */
    public function contarItens(int $menuId): int
    {
        return (new MenuItemModel())->newQuery()
            ->where('menu_id', $menuId)
            ->whereNull('deletado_em')
            ->count();
    }

    /**
     * Soma a quantidade de itens de vários menus de uma vez (index do admin).
     *
     * @param array<int, MenuModel> $menus
     * @return array<int, int> mapa [menu_id => total de itens]
     */
    public function contarItensDeVarios(array $menus): array
    {
        $totais = [];

        foreach ($menus as $menu) {
            $totais[(int) $menu->id] = $this->contarItens((int) $menu->id);
        }

        return $totais;
    }

    /**
     * Verifica se já existe um menu com o slug informado.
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
     * Gera um slug único a partir da base informada.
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

    /* ---------------------------------------------------------------------
     |  Ciclo de vida do registro
     | -------------------------------------------------------------------- */

    /**
     * Move o menu para a lixeira (soft delete). Os itens do menu também
     * são enviados para a lixeira.
     */
    public function moverParaLixeira(int $id): bool
    {
        $menu = $this->buscarPorId($id);
        if (!$menu) {
            return false;
        }

        $menu->deletado_em = date('Y-m-d H:i:s');

        if (!$menu->salvar()) {
            return false;
        }

        (new MenuItemModel())->moverItensParaLixeira($id);

        return true;
    }

    /**
     * Restaura um menu da lixeira junto com os seus itens.
     */
    public function restaurar(int $id): bool
    {
        $menu = $this->newQuery()->where('id', $id)->first();
        if (!$menu) {
            return false;
        }

        $menu->deletado_em = null;

        if (!$menu->salvar()) {
            return false;
        }

        (new MenuItemModel())->restaurarItens($id);

        return true;
    }

    /**
     * Remove definitivamente um menu (os itens caem em cascata no banco).
     */
    public function excluirPermanente(int $id): bool
    {
        $menu = $this->newQuery()->where('id', $id)->first();
        if (!$menu) {
            return false;
        }
        return $menu->deletar();
    }
}
