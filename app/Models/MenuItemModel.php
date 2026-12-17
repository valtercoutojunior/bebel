<?php

namespace App\Models;

use App\Core\Helpers;
use App\Database\Model;
use App\Database\Relacao;

/**
 * Model da tabela de itens de menus.
 *
 * Itens podem ter um `parent_id`, o que permite montar menus com
 * submenus (usado, por exemplo, no dropdown de categorias do cabeçalho).
 *
 * @see MenuModel
 */
class MenuItemModel extends Model
{
    /**
     * Tabela utilizada pelo model.
     */
    protected string $tabela = 'menus_itens';

    /**
     * Chave primária da tabela.
     */
    protected string $chavePrimaria = 'id';

    /**
     * Campos que podem ser preenchidos em massa (atribuição em massa).
     */
    protected ?array $fillable = [
        'menu_id',
        'parent_id',
        'titulo',
        'url',
        'target',
        'classe_css',
        'icone',
        'ordem',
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
            'menu_id'       => 'int',
            'parent_id'     => 'int',
            'ordem'         => 'int',
            'cadastrado_em' => 'datetime',
            'atualizado_em' => 'datetime',
            'deletado_em'   => 'datetime',
        ];
    }

    /* ---------------------------------------------------------------------
     |  Relações
     | -------------------------------------------------------------------- */

    /**
     * Menu ao qual este item pertence.
     */
    public function menu(): Relacao
    {
        return $this->belongsTo(MenuModel::class, 'menu_id');
    }

    /**
     * Itens filhos deste item (submenu).
     */
    public function filhos(): Relacao
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /* ---------------------------------------------------------------------
     |  Ciclo de vida
     | -------------------------------------------------------------------- */

    /**
     * Executado antes de salvar (evento saving do Laravel).
     */
    protected function saving(): void
    {
        foreach (['titulo', 'url', 'classe_css', 'icone'] as $campo) {
            $valor = $this->getAttribute($campo);
            if (is_string($valor)) {
                $valor = trim($valor);
                $this->setAttribute($campo, $valor === '' ? null : $valor);
            }
        }

        $this->normalizarTarget();
        $this->normalizarOrdem();
        $this->normalizarParent();
    }

    /**
     * Garante que o target seja _self ou _blank.
     */
    private function normalizarTarget(): void
    {
        $target = (string) ($this->target ?? '_self');
        $this->target = in_array($target, ['_self', '_blank'], true) ? $target : '_self';
    }

    /**
     * Garante que a ordem seja um inteiro positivo.
     */
    private function normalizarOrdem(): void
    {
        $this->ordem = max(0, (int) ($this->ordem ?? 0));
    }

    /**
     * Impede que um item seja pai de si mesmo (loops infinitos na árvore).
     */
    private function normalizarParent(): void
    {
        $parentId = $this->getAttribute('parent_id');

        if ($parentId !== null && (int) $parentId === (int) ($this->id ?? 0)) {
            $this->parent_id = null;
        }
    }

    /* ---------------------------------------------------------------------
     |  Consultas
     | -------------------------------------------------------------------- */

    /**
     * Retorna todos os itens não deletados de um menu, na ordem definida.
     */
    public function buscarPorMenu(int $menuId): array
    {
        return $this->newQuery()
            ->where('menu_id', $menuId)
            ->whereNull('deletado_em')
            ->orderBy('ordem', 'ASC')
            ->orderBy('id', 'ASC')
            ->get();
    }

    /**
     * Retorna os itens de um menu que podem ser pais (não são o próprio item
     * nem descendentes dele, evitando criar ciclos).
     */
    public function candidatosAPai(int $menuId, ?int $ignorarId = null): array
    {
        $itens     = [];
        $descendentes = [];

        if ($ignorarId !== null) {
            $descendentes = $this->descendentesDe($ignorarId);
        }

        foreach ($this->buscarPorMenu($menuId) as $item) {
            if ($ignorarId !== null && (int) $item->id === $ignorarId) {
                continue;
            }

            if (isset($descendentes[(int) $item->id])) {
                continue;
            }

            $itens[] = $item;
        }

        return $itens;
    }

    /**
     * Retorna os IDs de todos os descendentes de um item (filhos, netos, ...).
     *
     * @return array<int, true>
     */
    public function descendentesDe(int $itemId, int $nivel = 0): array
    {
        if ($nivel > 20) {
            return [];
        }

        $ids = [];

        $filhos = $this->newQuery()
            ->where('parent_id', $itemId)
            ->whereNull('deletado_em')
            ->get();

        foreach ($filhos as $filho) {
            $ids[(int) $filho->id] = true;
            $ids += $this->descendentesDe((int) $filho->id, $nivel + 1);
        }

        return $ids;
    }

    /**
     * Busca um item pelo ID, ignorando os deletados.
     */
    public function buscarPorId(int $id): ?MenuItemModel
    {
        return $this->newQuery()->where('id', $id)->whereNull('deletado_em')->first();
    }

    /**
     * Retorna os itens que estão na lixeira.
     */
    public function buscarDeletados(?int $menuId = null): array
    {
        $query = $this->newQuery()->whereNotNull('deletado_em')->orderBy('deletado_em', 'DESC');

        if ($menuId !== null) {
            $query->where('menu_id', $menuId);
        }

        return $query->get();
    }

    /**
     * Retorna a próxima ordem livre de um menu (para novos itens).
     */
    public function proximaOrdem(int $menuId): int
    {
        $resultado = $this->newQuery()
            ->where('menu_id', $menuId)
            ->orderBy('ordem', 'DESC')
            ->first();

        return $resultado ? ((int) $resultado->ordem + 1) : 1;
    }

    /**
     * Verifica se um item pode ser pai de outro (evita ciclos na árvore).
     */
    public function podeSerPai(int $itemPai, int $itemFilho): bool
    {
        if ($itemPai === $itemFilho) {
            return false;
        }

        $atual = $this->buscarPorId($itemPai);
        $visitados = [];

        while ($atual && $atual->parent_id) {
            $paiId = (int) $atual->parent_id;

            if (isset($visitados[$paiId]) || $paiId === $itemFilho) {
                return false;
            }

            $visitados[$paiId] = true;
            $atual = $this->buscarPorId($paiId);
        }

        return true;
    }

    /* ---------------------------------------------------------------------
     |  Ciclo de vida do registro
     | -------------------------------------------------------------------- */

    /**
     * Move um item para a lixeira (soft delete). Os filhos também vão junto.
     */
    public function moverParaLixeira(int $id): bool
    {
        $item = $this->buscarPorId($id);
        if (!$item) {
            return false;
        }

        $item->deletado_em = date('Y-m-d H:i:s');

        if (!$item->salvar()) {
            return false;
        }

        $this->moverDescendentesParaLixeira((int) $id);

        return true;
    }

    /**
     * Move recursivamente os descendentes de um item para a lixeira.
     */
    private function moverDescendentesParaLixeira(int $parentId): void
    {
        $filhos = $this->newQuery()
            ->where('parent_id', $parentId)
            ->whereNull('deletado_em')
            ->get();

        foreach ($filhos as $filho) {
            $filho->deletado_em = date('Y-m-d H:i:s');
            $filho->salvar();
            $this->moverDescendentesParaLixeira((int) $filho->id);
        }
    }

    /**
     * Envia todos os itens de um menu para a lixeira.
     */
    public function moverItensParaLixeira(int $menuId): void
    {
        $itens = $this->newQuery()
            ->where('menu_id', $menuId)
            ->whereNull('deletado_em')
            ->get();

        foreach ($itens as $item) {
            $item->deletado_em = date('Y-m-d H:i:s');
            $item->salvar();
        }
    }

    /**
     * Restaura todos os itens de um menu.
     */
    public function restaurarItens(int $menuId): void
    {
        $itens = $this->newQuery()
            ->where('menu_id', $menuId)
            ->whereNotNull('deletado_em')
            ->get();

        foreach ($itens as $item) {
            $item->deletado_em = null;
            $item->salvar();
        }
    }

    /**
     * Restaura um item da lixeira.
     */
    public function restaurar(int $id): bool
    {
        $item = $this->newQuery()->where('id', $id)->first();
        if (!$item) {
            return false;
        }
        $item->deletado_em = null;
        return $item->salvar();
    }

    /**
     * Remove definitivamente um item.
     */
    public function excluirPermanente(int $id): bool
    {
        $item = $this->newQuery()->where('id', $id)->first();
        if (!$item) {
            return false;
        }
        return $item->deletar();
    }

    /**
     * Move um item uma posição para cima dentro do menu.
     */
    public function moverParaCima(int $id): bool
    {
        return $this->mover($id, -1);
    }

    /**
     * Move um item uma posição para baixo dentro do menu.
     */
    public function moverParaBaixo(int $id): bool
    {
        return $this->mover($id, 1);
    }

    /**
     * Troca a ordem de um item com o vizinho (acima ou abaixo).
     */
    private function mover(int $id, int $direcao): bool
    {
        $item = $this->buscarPorId($id);
        if (!$item) {
            return false;
        }

        $operador = $direcao < 0 ? '<' : '>';

        $vizinho = $this->newQuery()
            ->where('menu_id', (int) $item->menu_id)
            ->whereNull('deletado_em')
            ->where('ordem', $operador, (int) $item->ordem)
            ->orderBy('ordem', $direcao < 0 ? 'DESC' : 'ASC')
            ->first();

        if (!$vizinho) {
            return false;
        }

        $ordemItem    = (int) $item->ordem;
        $ordemVizinho = (int) $vizinho->ordem;

        $item->ordem    = $ordemVizinho;
        $vizinho->ordem = $ordemItem;

        return $item->salvar() && $vizinho->salvar();
    }

    /**
     * Normaliza a URL do item para links internos do site.
     */
    public static function normalizarUrl(?string $url): ?string
    {
        $url = trim((string) $url);

        if ($url === '') {
            return null;
        }

        if (str_starts_with($url, '/') || preg_match('#^https?://#i', $url)) {
            return $url;
        }

        return '/' . Helpers::slug($url);
    }
}
