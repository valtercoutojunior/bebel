<?php

namespace App\Requests;

class PaginaRequest extends BaseRequest
{
    public function autorizar(): bool
    {
        return true;
    }

    protected function redirecionarPara(): ?string
    {
        return $this->route('id') !== null
            ? '/admin/pagina/editar/' . $this->route('id')
            : '/admin/pagina/cadastrar';
    }

    public function regras(): array
    {
        $ignoreId = $this->route('id');

        $uniqueSlug = 'unique:paginas,slug';
        if ($ignoreId !== null) {
            $uniqueSlug .= ",{$ignoreId},id";
        }

        return [
            'titulo'    => 'required|string|max:255',
            'slug'      => "nullable|string|max:255|{$uniqueSlug}",
            'resumo'    => 'nullable|string|max:500',
            'conteudo'  => 'nullable|string',
            'template'  => 'required|string|in:' . implode(',', array_keys(\App\Models\PaginaModel::TEMPLATES)),
            'ordem'     => 'nullable|integer|min:0',
            'status'    => 'required|in:rascunho,publicado',
        ];
    }

    public function mensagens(): array
    {
        return [
            'titulo.required' => 'Informe o título da página',
            'titulo.string'   => 'O título da página deve ser um texto',
            'titulo.max'      => 'O título da página deve ter no máximo 255 caracteres',
            'slug.string'     => 'O slug da página deve ser um texto',
            'slug.max'        => 'O slug da página deve ter no máximo 255 caracteres',
            'slug.unique'     => 'O slug informado já está em uso por outra página',
            'resumo.max'      => 'O resumo deve ter no máximo 500 caracteres',
            'conteudo.string' => 'O conteúdo da página deve ser um texto',
            'template.required' => 'Selecione o layout da página',
            'template.in'     => 'O layout selecionado é inválido',
            'ordem.integer'   => 'A ordem deve ser um número inteiro',
            'ordem.min'       => 'A ordem não pode ser negativa',
            'status.required' => 'Selecione o status da página',
            'status.in'       => 'O status deve ser rascunho ou publicado',
        ];
    }
}
