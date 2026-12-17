<?php

namespace App\Controllers\Admin;

use App\Core\Auditoria;
use App\Core\Helpers;
use App\Models\MenuItemModel;
use App\Models\MenuModel;
use App\Requests\MenuItemRequest;
use App\Requests\MenuRequest;

/**
 * CRUD dos menus do site (cabeçalho, rodapé, menu mobile, etc.) e dos
 * seus itens. É a base da navegação do site gerida pelo painel.
 */
class MenuController extends AdminController
{
    /**
     * Lista os menus não deletados.
     *
     * @return void
     */
    public function index(): void
    {
        $this->exigirPermissao('menus_index', '/admin/dashboard');

        $menuModel = new MenuModel();
        $menus     = $menuModel->buscarOrdenadas();

        echo $this->template->renderizar('menus/index.html', [
            'titulo'    => 'Menus',
            'subtitulo' => 'Gerencie os menus e a navegação do site',
            'menus'     => $menus,
            'totaisItens' => $menuModel->contarItensDeVarios($menus),
        ]);
    }

    /**
     * Exibe o formulário de cadastro.
     *
     * @return void
     */
    public function cadastrar(): void
    {
        $this->exigirPermissao('menus_cadastrar', '/admin/menus');

        echo $this->template->renderizar('menus/formulario.html', [
            'titulo'    => 'Novo Menu',
            'subtitulo' => 'Cadastre um novo menu para o site',
        ]);
    }

    /**
     * Processa o cadastro de um menu.
     *
     * @return void
     */
    public function armazenar(MenuRequest $request): void
    {
        $this->exigirPermissao('menus_cadastrar', '/admin/menus');

        $dados = $request->validados();
        $menu  = (new MenuModel())->fill($dados);

        if ($menu->salvar()) {
            Auditoria::criar('menus', (int) $menu->id, [
                'nome'        => $menu->nome,
                'slug'        => $menu->slug,
                'localizacao' => $menu->localizacao,
                'status'      => $menu->status,
            ]);
            $this->mensagem->sucesso('Menu criado com sucesso.')->flash();
            Helpers::redirecionar('/admin/menus');
            return;
        }

        $this->mensagem->erro('Erro ao criar menu.')->flash();
        Helpers::redirecionar('/admin/menu/cadastrar');
    }

    /**
     * Exibe o formulário de edição.
     *
     * @param int $id
     * @return void
     */
    public function editar(int $id): void
    {
        $this->exigirPermissao('menus_editar', '/admin/menus');

        $menu = (new MenuModel())->buscarPorId($id);

        if (!$menu) {
            $this->mensagem->erro('Menu não encontrado.')->flash();
            Helpers::redirecionar('/admin/menus');
            return;
        }

        echo $this->template->renderizar('menus/formulario.html', [
            'titulo'    => 'Editar Menu',
            'subtitulo' => 'Atualize os dados do menu',
            'menu'      => $menu,
        ]);
    }

    /**
     * Processa a atualização de um menu.
     *
     * @param int $id
     * @return void
     */
    public function atualizar(int $id, MenuRequest $request): void
    {
        $this->exigirPermissao('menus_editar', '/admin/menus');

        $menu = (new MenuModel())->buscarPorId($id);

        if (!$menu) {
            $this->mensagem->erro('Menu não encontrado.')->flash();
            Helpers::redirecionar('/admin/menus');
            return;
        }

        $dados   = $request->validados();
        $antes   = ['nome' => $menu->nome, 'status' => $menu->status];
        $menu->fill($dados);

        if ($menu->salvar()) {
            Auditoria::atualizar('menus', $id, $antes, [
                'nome'   => $menu->nome,
                'status' => $menu->status,
            ]);
            $this->mensagem->sucesso('Menu atualizado com sucesso.')->flash();
            Helpers::redirecionar('/admin/menus');
            return;
        }

        $this->mensagem->erro('Erro ao atualizar menu.')->flash();
        Helpers::redirecionar('/admin/menu/editar/' . $id);
    }

    /**
     * Exibe os detalhes de um menu e a gestão dos seus itens.
     *
     * @param int $id
     * @return void
     */
    public function detalhes(int $id): void
    {
        $this->exigirPermissao('menus_detalhes', '/admin/menus');

        $menuModel = new MenuModel();
        $menu      = $menuModel->buscarPorId($id);

        if (!$menu) {
            $this->mensagem->erro('Menu não encontrado.')->flash();
            Helpers::redirecionar('/admin/menus');
            return;
        }

        echo $this->template->renderizar('menus/detalhes.html', [
            'titulo'    => 'Itens do Menu',
            'subtitulo' => 'Organize os itens exibidos em "' . $menu->nome . '"',
            'menu'      => $menu,
            'itens'     => $menuModel->arvoreDeItens($id),
            'totalItens' => $menuModel->contarItens($id),
        ]);
    }

    /**
     * Move um menu para a lixeira (soft delete).
     *
     * @param int $id
     * @return void
     */
    public function deletar(int $id): void
    {
        $this->exigirPermissao('menus_deletar', '/admin/menus');

        $menuModel = new MenuModel();

        if (!$menuModel->buscarPorId($id)) {
            $this->mensagem->erro('Menu não encontrado.')->flash();
            Helpers::redirecionar('/admin/menus');
            return;
        }

        if ($menuModel->moverParaLixeira($id)) {
            Auditoria::excluir('menus', $id, ['permanente' => false]);
            $this->mensagem->sucesso('Menu movido para a lixeira.')->flash();
        } else {
            $this->mensagem->erro('Erro ao excluir menu.')->flash();
        }

        Helpers::redirecionar('/admin/menus');
    }

    /**
     * Lista os menus na lixeira.
     *
     * @return void
     */
    public function lixeira(): void
    {
        $this->exigirPermissao('menus_deletar', '/admin/menus');

        echo $this->template->renderizar('menus/lixeira.html', [
            'titulo'    => 'Lixeira de Menus',
            'subtitulo' => 'Menus excluídos — restaure ou remova definitivamente',
            'menus'     => (new MenuModel())->buscarDeletadas(),
        ]);
    }

    /**
     * Restaura um menu da lixeira.
     *
     * @param int $id
     * @return void
     */
    public function restaurar(int $id): void
    {
        $this->exigirPermissao('menus_deletar', '/admin/menus');

        if ((new MenuModel())->restaurar($id)) {
            Auditoria::registrar('restore', 'menus', $id);
            $this->mensagem->sucesso('Menu restaurado com sucesso.')->flash();
        } else {
            $this->mensagem->erro('Erro ao restaurar menu.')->flash();
        }

        Helpers::redirecionar('/admin/menu/lixeira');
    }

    /**
     * Remove definitivamente um menu da lixeira.
     *
     * @param int $id
     * @return void
     */
    public function excluirPermanente(int $id): void
    {
        $this->exigirPermissao('menus_deletar', '/admin/menus');

        if ((new MenuModel())->excluirPermanente($id)) {
            Auditoria::excluir('menus', $id, ['permanente' => true]);
            $this->mensagem->sucesso('Menu excluído permanentemente.')->flash();
        } else {
            $this->mensagem->erro('Erro ao excluir menu permanentemente.')->flash();
        }

        Helpers::redirecionar('/admin/menu/lixeira');
    }

    /* =====================================================================
     |  ITENS DO MENU
     | ================================================================== */

    /**
     * Exibe o formulário de cadastro de um item.
     *
     * @param int $menuId
     * @return void
     */
    public function cadastrarItem(int $menuId): void
    {
        $this->exigirPermissao('menus_cadastrar', '/admin/menus');

        $menuModel = new MenuModel();
        $menu      = $menuModel->buscarPorId($menuId);

        if (!$menu) {
            $this->mensagem->erro('Menu não encontrado.')->flash();
            Helpers::redirecionar('/admin/menus');
            return;
        }

        echo $this->template->renderizar('menus/item_formulario.html', [
            'titulo'    => 'Novo Item',
            'subtitulo' => 'Adicione um item ao menu "' . $menu->nome . '"',
            'menu'      => $menu,
            'candidatosPai' => (new MenuItemModel())->candidatosAPai($menuId),
            'proximaOrdem'  => (new MenuItemModel())->proximaOrdem($menuId),
        ]);
    }

    /**
     * Processa o cadastro de um item.
     *
     * @param int $menuId
     * @return void
     */
    public function armazenarItem(int $menuId, MenuItemRequest $request): void
    {
        $this->exigirPermissao('menus_cadastrar', '/admin/menus');

        $menuModel = new MenuModel();
        $menu      = $menuModel->buscarPorId($menuId);

        if (!$menu) {
            $this->mensagem->erro('Menu não encontrado.')->flash();
            Helpers::redirecionar('/admin/menus');
            return;
        }

        $dados = $request->validados();

        $item = (new MenuItemModel())->fill([
            'menu_id'    => $menuId,
            'parent_id'  => $dados['parent_id'] ?: null,
            'titulo'     => $dados['titulo'],
            'url'        => MenuItemModel::normalizarUrl($dados['url'] ?? null),
            'target'     => $dados['target'] ?? '_self',
            'classe_css' => $dados['classe_css'] ?? null,
            'icone'      => $dados['icone'] ?? null,
            'ordem'      => $dados['ordem'] ?? (new MenuItemModel())->proximaOrdem($menuId),
        ]);

        if ($item->salvar()) {
            Auditoria::criar('menus_itens', (int) $item->id, [
                'menu_id' => $menuId,
                'titulo'  => $item->titulo,
                'url'     => $item->url,
            ]);
            $this->mensagem->sucesso('Item adicionado ao menu.')->flash();
            Helpers::redirecionar('/admin/menu/detalhes/' . $menuId);
            return;
        }

        $this->mensagem->erro('Erro ao adicionar o item ao menu.')->flash();
        Helpers::redirecionar('/admin/menu/item/cadastrar/' . $menuId);
    }

    /**
     * Exibe o formulário de edição de um item.
     *
     * @param int $id
     * @return void
     */
    public function editarItem(int $id): void
    {
        $this->exigirPermissao('menus_editar', '/admin/menus');

        $itemModel = new MenuItemModel();
        $item      = $itemModel->buscarPorId($id);

        if (!$item) {
            $this->mensagem->erro('Item não encontrado.')->flash();
            Helpers::redirecionar('/admin/menus');
            return;
        }

        $menu = (new MenuModel())->buscarPorId((int) $item->menu_id);

        if (!$menu) {
            $this->mensagem->erro('Menu do item não encontrado.')->flash();
            Helpers::redirecionar('/admin/menus');
            return;
        }

        echo $this->template->renderizar('menus/item_formulario.html', [
            'titulo'    => 'Editar Item',
            'subtitulo' => 'Atualize o item do menu "' . $menu->nome . '"',
            'menu'      => $menu,
            'item'      => $item,
            'candidatosPai' => $itemModel->candidatosAPai((int) $item->menu_id, $id),
        ]);
    }

    /**
     * Processa a atualização de um item.
     *
     * @param int $id
     * @return void
     */
    public function atualizarItem(int $id, MenuItemRequest $request): void
    {
        $this->exigirPermissao('menus_editar', '/admin/menus');

        $itemModel = new MenuItemModel();
        $item      = $itemModel->buscarPorId($id);

        if (!$item) {
            $this->mensagem->erro('Item não encontrado.')->flash();
            Helpers::redirecionar('/admin/menus');
            return;
        }

        $parentId = $request->validados()['parent_id'] ?? null;

        // Impede criar ciclos (item pai de si mesmo / de um descendente)
        if ($parentId && !$itemModel->podeSerPai((int) $parentId, $id)) {
            $this->mensagem->erro('O item pai selecionado geraria um ciclo no menu.')->flash();
            Helpers::redirecionar('/admin/menu/item/editar/' . $id);
            return;
        }

        $antes = ['titulo' => $item->titulo, 'url' => $item->url, 'parent_id' => $item->parent_id];

        $item->fill([
            'parent_id'  => $parentId ?: null,
            'titulo'     => $request->validados()['titulo'],
            'url'        => MenuItemModel::normalizarUrl($request->validados()['url'] ?? null),
            'target'     => $request->validados()['target'] ?? '_self',
            'classe_css' => $request->validados()['classe_css'] ?? null,
            'icone'      => $request->validados()['icone'] ?? null,
            'ordem'      => $request->validados()['ordem'] ?? $item->ordem,
        ]);

        if ($item->salvar()) {
            Auditoria::atualizar('menus_itens', $id, $antes, [
                'titulo' => $item->titulo,
                'url'    => $item->url,
            ]);
            $this->mensagem->sucesso('Item atualizado com sucesso.')->flash();
            Helpers::redirecionar('/admin/menu/detalhes/' . (int) $item->menu_id);
            return;
        }

        $this->mensagem->erro('Erro ao atualizar o item.')->flash();
        Helpers::redirecionar('/admin/menu/item/editar/' . $id);
    }

    /**
     * Move um item para a lixeira.
     *
     * @param int $id
     * @return void
     */
    public function deletarItem(int $id): void
    {
        $this->exigirPermissao('menus_deletar', '/admin/menus');

        $itemModel = new MenuItemModel();
        $item      = $itemModel->buscarPorId($id);

        if (!$item) {
            $this->mensagem->erro('Item não encontrado.')->flash();
            Helpers::redirecionar('/admin/menus');
            return;
        }

        $menuId = (int) $item->menu_id;

        if ($itemModel->moverParaLixeira($id)) {
            Auditoria::excluir('menus_itens', $id, ['titulo' => $item->titulo]);
            $this->mensagem->sucesso('Item removido do menu.')->flash();
        } else {
            $this->mensagem->erro('Erro ao remover o item do menu.')->flash();
        }

        Helpers::redirecionar('/admin/menu/detalhes/' . $menuId);
    }

    /**
     * Move um item para cima na ordem do menu.
     *
     * @param int $id
     * @return void
     */
    public function moverItemParaCima(int $id): void
    {
        $this->exigirPermissao('menus_editar', '/admin/menus');

        $itemModel = new MenuItemModel();
        $item      = $itemModel->buscarPorId($id);

        if (!$item) {
            $this->mensagem->erro('Item não encontrado.')->flash();
            Helpers::redirecionar('/admin/menus');
            return;
        }

        $itemModel->moverParaCima($id);

        Helpers::redirecionar('/admin/menu/detalhes/' . (int) $item->menu_id);
    }

    /**
     * Move um item para baixo na ordem do menu.
     *
     * @param int $id
     * @return void
     */
    public function moverItemParaBaixo(int $id): void
    {
        $this->exigirPermissao('menus_editar', '/admin/menus');

        $itemModel = new MenuItemModel();
        $item      = $itemModel->buscarPorId($id);

        if (!$item) {
            $this->mensagem->erro('Item não encontrado.')->flash();
            Helpers::redirecionar('/admin/menus');
            return;
        }

        $itemModel->moverParaBaixo($id);

        Helpers::redirecionar('/admin/menu/detalhes/' . (int) $item->menu_id);
    }
}
