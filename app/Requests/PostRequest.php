<?php

namespace App\Requests;


class PostRequest extends BaseRequest
{
    public function autorizar(): bool
    {
        return true;
    }

    protected function redirecionarPara(): ?string
    {
        return $this->route('id') !== null
            ? '/admin/post/editar/' . $this->route('id')
            : '/admin/post/cadastrar';
    }

    public function regras(): array
    {
        return [
            'titulo'               => 'required|string|max:255',
            'slug'                 => 'nullable|string|max:255',
            'usuario_id'           => 'required|integer|exists:usuarios,id',
            'categoria_id'         => 'nullable|integer|exists:categorias,id',
            // O status NÃO é livre: ele é consequência de uma ação do fluxo
            // editorial (aprovar, rejeitar, publicar, arquivar). O campo é
            // aceito apenas para compatibilidade com formulários antigos e
            // é ignorado pelo controller, que delega ao FluxoEditorialService.
            'status_id'            => 'nullable|integer|exists:posts_status,id',
            // Destino da transição editorial escolhida no formulário admin.
            // O valor é o SLUG do status e só é aceito se for uma transição
            // permitida a partir do status atual do post.
            'status_destino'        => 'nullable|string|max:50',
            'resumo'               => 'nullable|string',
            'conteudo'             => 'required|string',
            'permitir_comentarios' => 'nullable|integer|in:0,1',
            'destaque'             => 'nullable|integer|in:0,1',
            'publicado_em'         => 'nullable|date',
            'arquivar_em'          => 'nullable|date|after_or_equal:publicado_em',
            'imagem_destacada'     => 'nullable|image',
        ];
    }

    public function mensagens(): array
    {
        return [
            'titulo.required'        => 'Informe o título do post',
            'titulo.string'          => 'O título do post deve ser um texto',
            'titulo.max'             => 'O título do post deve ter no máximo 255 caracteres',
            'slug.string'            => 'O slug do post deve ser um texto',
            'slug.max'               => 'O slug do post deve ter no máximo 255 caracteres',
            'usuario_id.required'    => 'Selecione o autor do post',
            'usuario_id.exists'      => 'O autor selecionado é inválido',
            'categoria_id.exists'    => 'A categoria selecionada é inválida',
            'status_id.exists'       => 'O status selecionado é inválido',
            'status_destino.string'  => 'O status de destino é inválido',
            'status_destino.max'     => 'O status de destino é inválido',
            'conteudo.required'      => 'O conteúdo do post é obrigatório',
            'conteudo.string'        => 'O conteúdo do post deve ser um texto',
            'publicado_em.date'      => 'Informe uma data de publicação válida',
            'arquivar_em.date'       => 'Informe uma data de arquivamento válida',
            'arquivar_em.after_or_equal' => 'A data de arquivamento deve ser igual ou posterior à data de publicação',
            'imagem_destacada.image' => 'O arquivo enviado deve ser uma imagem válida',
        ];
    }
}
