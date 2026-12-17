<?php

namespace App\Requests;

class NivelAcessoRequest extends BaseRequest
{
    public function autorizar(): bool
    {
        return true;
    }

    protected function redirecionarPara(): ?string
    {
        return $this->route('id') !== null
            ? '/admin/niveis-acesso/editar/' . $this->route('id')
            : '/admin/niveis-acesso/cadastrar';
    }

    public function regras(): array
    {
        $id = $this->route('id');

        return [
            'nome'      => 'required|string|max:255|unique:niveis_acesso,nome' . ($id ? ",{$id}" : ''),
            'slug'      => 'nullable|string|max:255|unique:niveis_acesso,slug' . ($id ? ",{$id}" : ''),
            'descricao' => 'nullable|string|max:1000',
        ];
    }

    public function mensagens(): array
    {
        return [
            'nome.required'      => 'O nome do nível é obrigatório',
            'nome.string'        => 'O nome do nível deve ser um texto válido',
            'nome.max'           => 'O nome do nível deve ter no máximo 255 caracteres',
            'nome.unique'        => 'Já existe um nível com este nome',

            'slug.string'        => 'O slug deve ser um texto válido',
            'slug.max'           => 'O slug deve ter no máximo 255 caracteres',
            'slug.unique'        => 'Já existe um nível com este slug',

            'descricao.string'   => 'A descrição deve ser um texto válido',
            'descricao.max'      => 'A descrição deve ter no máximo 1000 caracteres',
        ];
    }
}
