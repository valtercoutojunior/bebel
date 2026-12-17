<?php

namespace App\Requests;

class CategoriaRequest extends BaseRequest
{
    public function autorizar(): bool
    {
        return true;
    }

    protected function redirecionarPara(): ?string
    {
        return $this->route('id') !== null
            ? '/admin/categoria/editar/' . $this->route('id')
            : '/admin/categoria/cadastrar';
    }

    public function regras(): array
    {
        $ignoreId = $this->route('id');

        $uniqueSlug = 'unique:categorias,slug';
        if ($ignoreId !== null) {
            $uniqueSlug .= ",{$ignoreId},id";
        }

        return [
            'nome'      => 'required|string|max:150',
            'slug'      => "required|string|max:150|{$uniqueSlug}",
            'descricao' => 'nullable|string',
            'icone'     => 'nullable|string|max:100',
            'status'    => 'required|in:ativa,inativa',
        ];
    }

    public function mensagens(): array
    {
        return [
            'nome.required'      => 'Informe o nome da categoria',
            'nome.string'        => 'O nome da categoria deve ser um texto',
            'nome.max'           => 'O nome da categoria deve ter no máximo 150 caracteres',
            'slug.required'      => 'O slug da categoria é obrigatório',
            'slug.string'        => 'O slug da categoria deve ser um texto',
            'slug.max'           => 'O slug da categoria deve ter no máximo 150 caracteres',
            'slug.unique'        => 'O slug informado já está em uso',
            'descricao.string'   => 'A descrição deve ser um texto válido',
            'icone.string'       => 'O ícone informado é inválido',
            'icone.max'          => 'O nome do ícone deve ter no máximo 100 caracteres',
            'status.required'    => 'Selecione o status da categoria',
            'status.in'          => 'O status deve ser ativa ou inativa',
        ];
    }
}
