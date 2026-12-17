<?php

namespace App\Requests;

class MenuRequest extends BaseRequest
{
    public function autorizar(): bool
    {
        return true;
    }

    protected function redirecionarPara(): ?string
    {
        return $this->route('id') !== null
            ? '/admin/menu/editar/' . $this->route('id')
            : '/admin/menu/cadastrar';
    }

    public function regras(): array
    {
        $ignoreId = $this->route('id');

        $uniqueSlug = 'unique:menus,slug';
        if ($ignoreId !== null) {
            $uniqueSlug .= ",{$ignoreId},id";
        }

        $uniqueNome = 'unique:menus,nome';
        if ($ignoreId !== null) {
            $uniqueNome .= ",{$ignoreId},id";
        }

        return [
            'nome'         => "required|string|max:150|{$uniqueNome}",
            'slug'         => "nullable|string|max:150|{$uniqueSlug}",
            'descricao'    => 'nullable|string|max:255',
            'localizacao'  => 'nullable|string|max:100',
            'icone'        => 'nullable|string|max:100',
            'status'       => 'required|in:ativo,inativo',
        ];
    }

    public function mensagens(): array
    {
        return [
            'nome.required'    => 'Informe o nome do menu',
            'nome.string'      => 'O nome do menu deve ser um texto',
            'nome.max'         => 'O nome do menu deve ter no máximo 150 caracteres',
            'nome.unique'      => 'Já existe um menu com esse nome',
            'slug.string'      => 'O slug do menu deve ser um texto',
            'slug.max'         => 'O slug do menu deve ter no máximo 150 caracteres',
            'slug.unique'      => 'O slug informado já está em uso',
            'descricao.max'    => 'A descrição deve ter no máximo 255 caracteres',
            'localizacao.max'  => 'A localização deve ter no máximo 100 caracteres',
            'icone.max'        => 'O nome do ícone deve ter no máximo 100 caracteres',
            'status.required'  => 'Selecione o status do menu',
            'status.in'        => 'O status deve ser ativo ou inativo',
        ];
    }
}
