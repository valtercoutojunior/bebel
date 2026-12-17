<?php

namespace App\Requests;

class PermissaoRequest extends BaseRequest
{
    public function autorizar(): bool
    {
        return true;
    }

    protected function redirecionarPara(): ?string
    {
        return $this->route('id') !== null
            ? '/admin/permissao/editar/' . $this->route('id')
            : '/admin/permissao/cadastrar';
    }

    public function regras(): array
    {
        $ignoreId = $this->route('id');

        $uniqueSlug = 'unique:permissoes,slug';

        if ($ignoreId !== null) {
            $uniqueSlug .= ",{$ignoreId},id";
        }

        return [
            'nome'       => 'required|string|min:4|max:150',
            'label_slug' => 'required|string|min:4|max:150',
            'slug'       => "required|string|min:4|max:150|{$uniqueSlug}",
            'modulo'     => 'required|string|min:4|max:100',
            'descricao'  => 'nullable|string|max:255',
        ];
    }

    public function mensagens(): array
    {
        return [
            'nome.required'       => 'Informe o nome da permissão',
            'nome.string'         => 'O nome da permissão deve ser um texto',
            'nome.min'            => 'O nome da permissão deve pelo menos 4 caractéres',
            'nome.max'            => 'O nome da permissão deve ter no máximo 150 caractéres',

            'label_slug.required' => 'Informe o label usado para gerar o slug',
            'label_slug.string'   => 'O label deve ser um texto',
            'label_slug.min'      => 'O label deve pelo menos 4 caractéres',
            'label_slug.max'      => 'O label deve ter no máximo 150 caractéres',

            'slug.required'       => 'O slug da permissão é obrigatório',
            'slug.string'         => 'O slug da permissão deve ser um texto',
            'slug.min'            => 'O slug da permissão deve pelo menos 4 caractéres',
            'slug.max'            => 'O slug da permissão deve ter no máximo 150 caractéres',
            'slug.unique'         => 'O slug informado já está em uso',

            'modulo.required'     => 'Selecione ou cadastre um módulo',
            'modulo.string'       => 'O módulo da permissão deve ser um texto',
            'modulo.min'          => 'O módulo da permissão deve pelo menos 4 caractéres',
            'modulo.max'          => 'O módulo da permissão deve ter no máximo 100 caractéres',

            'descricao.string'    => 'A descrição da permissão deve ser um texto válido',
            'descricao.max'       => 'A descrição da permissão deve ter no máximo 255 caractéres',
        ];
    }
}
