<?php

namespace App\Requests;

class TagRequest extends BaseRequest
{
    public function autorizar(): bool
    {
        return true;
    }

    protected function redirecionarPara(): ?string
    {
        return $this->route('id') !== null
            ? '/admin/tag/editar/' . $this->route('id')
            : '/admin/tag/cadastrar';
    }

    public function regras(): array
    {
        $ignoreId = $this->route('id');

        $uniqueNome = 'unique:tags,nome';
        $uniqueSlug = 'unique:tags,slug';

        if ($ignoreId !== null) {
            $uniqueNome .= ",{$ignoreId},id";
            $uniqueSlug .= ",{$ignoreId},id";
        }

        return [
            'nome'      => "required|string|max:100|{$uniqueNome}",
            'slug'      => "nullable|string|max:100|{$uniqueSlug}",
            'descricao' => 'nullable|string|max:255',
        ];
    }

    public function mensagens(): array
    {
        return [
            'nome.required'     => 'O nome da tag é obrigatório',
            'nome.string'       => 'O nome da tag deve ser um texto',
            'nome.max'          => 'O nome da tag deve ter no máximo 100 caractéres',
            'nome.unique'       => 'O nome informado já está em uso',
            'slug.string'       => 'O slug deve ser um texto válido',
            'slug.max'          => 'O slug deve ter no máximo 100 caractéres',
            'slug.unique'       => 'O slug informado já está em uso',
            'descricao.string'  => 'A descrição deve ser um texto válido',
            'descricao.max'     => 'A descrição deve ter no máximo 255 caractéres',
        ];
    }
}
