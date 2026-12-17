<?php

namespace App\Requests;

class MenuItemRequest extends BaseRequest
{
    public function autorizar(): bool
    {
        return true;
    }

    protected function redirecionarPara(): ?string
    {
        $menuId = $this->route('menuId');

        if ($this->route('id') !== null) {
            return "/admin/menu/item/editar/{$this->route('id')}";
        }

        return "/admin/menu/item/cadastrar/{$menuId}";
    }

    public function regras(): array
    {
        return [
            'menu_id'    => 'required|integer|exists:menus,id',
            'parent_id'  => 'nullable|integer',
            'titulo'     => 'required|string|max:150',
            'url'        => 'nullable|string|max:255',
            'target'     => 'nullable|in:_self,_blank',
            'classe_css' => 'nullable|string|max:100',
            'icone'      => 'nullable|string|max:100',
            'ordem'      => 'nullable|integer|min:0',
        ];
    }

    public function mensagens(): array
    {
        return [
            'menu_id.required'   => 'Menu não informado',
            'menu_id.integer'    => 'Menu inválido',
            'menu_id.exists'     => 'O menu informado não existe',
            'parent_id.integer'  => 'O item pai selecionado é inválido',
            'titulo.required'    => 'Informe o título do item',
            'titulo.string'      => 'O título do item deve ser um texto',
            'titulo.max'         => 'O título do item deve ter no máximo 150 caracteres',
            'url.max'            => 'A URL deve ter no máximo 255 caracteres',
            'target.in'          => 'O alvo do link deve ser _self ou _blank',
            'classe_css.max'     => 'A classe CSS deve ter no máximo 100 caracteres',
            'icone.max'          => 'O nome do ícone deve ter no máximo 100 caracteres',
            'ordem.integer'      => 'A ordem deve ser um número inteiro',
            'ordem.min'          => 'A ordem não pode ser negativa',
        ];
    }
}
