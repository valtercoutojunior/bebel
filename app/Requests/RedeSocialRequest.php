<?php

namespace App\Requests;

class RedeSocialRequest extends BaseRequest
{
    public function autorizar(): bool
    {
        return true;
    }

    protected function redirecionarPara(): ?string
    {
        return $this->route('id') !== null
            ? '/admin/rede-social/editar/' . $this->route('id')
            : '/admin/rede-social/cadastrar';
    }

    public function regras(): array
    {
        $ignoreId = $this->route('id');

        $uniqueSlug = 'unique:redes_sociais,slug';
        if ($ignoreId !== null) {
            $uniqueSlug .= ",{$ignoreId},id";
        }

        $uniqueNome = 'unique:redes_sociais,nome';
        if ($ignoreId !== null) {
            $uniqueNome .= ",{$ignoreId},id";
        }

        return [
            'nome'   => "required|string|max:100|{$uniqueNome}",
            'slug'   => "nullable|string|max:100|{$uniqueSlug}",
            'url'    => 'required|url|max:255',
            'icone'  => 'nullable|string|max:100',
            'ordem'  => 'nullable|integer|min:0',
            'status' => 'required|in:ativo,inativo',
        ];
    }

    public function mensagens(): array
    {
        return [
            'nome.required'   => 'Informe o nome da rede social',
            'nome.string'     => 'O nome da rede social deve ser um texto',
            'nome.max'        => 'O nome da rede social deve ter no máximo 100 caracteres',
            'nome.unique'     => 'Já existe uma rede social com esse nome',
            'slug.string'     => 'O slug deve ser um texto',
            'slug.max'        => 'O slug deve ter no máximo 100 caracteres',
            'slug.unique'     => 'O slug informado já está em uso',
            'url.required'    => 'Informe a URL da rede social',
            'url.url'         => 'Informe uma URL válida (incluindo https://)',
            'url.max'         => 'A URL deve ter no máximo 255 caracteres',
            'icone.max'       => 'O nome do ícone deve ter no máximo 100 caracteres',
            'ordem.integer'   => 'A ordem deve ser um número inteiro',
            'ordem.min'       => 'A ordem não pode ser negativa',
            'status.required' => 'Selecione o status da rede social',
            'status.in'       => 'O status deve ser ativo ou inativo',
        ];
    }
}
