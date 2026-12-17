<?php

namespace App\Requests;

use App\Core\Request;

class PostTagRequest extends BaseRequest
{
    public function autorizar(): bool
    {
        return true;
    }

    protected function redirecionarPara(): ?string
    {
        return $this->route('id') !== null
            ? '/admin/post-tag/editar/' . $this->route('id')
            : '/admin/post-tag/cadastrar';
    }

    public function regras(): array
    {
        return [
            'post_id' => 'required|integer|exists:posts,id',
            'tag_id'  => 'required|integer|exists:tags,id',
        ];
    }

    public function mensagens(): array
    {
        return [
            'post_id.required' => 'Selecione o post',
            'post_id.integer'  => 'O post selecionado é inválido',
            'post_id.exists'   => 'O post selecionado não existe',
            'tag_id.required'  => 'Selecione a tag',
            'tag_id.integer'   => 'A tag selecionada é inválida',
            'tag_id.exists'    => 'A tag selecionada não existe',
        ];
    }
}
