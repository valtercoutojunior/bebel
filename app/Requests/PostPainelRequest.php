<?php

namespace App\Requests;

/**
 * Form Request usado no painel público do usuário (área do site).
 *
 * Diferenças em relação ao PostRequest (admin):
 *
 *   - O AUTOR NÃO escolhe o status do post. A regra do fluxo editorial
 *     (rascunho → revisão → aprovação → publicação) é aplicada pelo
 *     FluxoEditorialService; o formulário do autor apenas declara a
 *     INTENÇÃO ("salvar como rascunho" ou "enviar para revisão").
 *   - O `usuario_id` é sempre forçado no controller para o usuário logado.
 */
class PostPainelRequest extends PostRequest
{
    public function regras(): array
    {
        return [
            'titulo'               => 'required|string|max:255',
            'slug'                 => 'nullable|string|max:255',
            'categoria_id'         => 'nullable|integer|exists:categorias,id',
            'resumo'               => 'nullable|string',
            'conteudo'             => 'required|string',
            'permitir_comentarios' => 'nullable|integer|in:0,1',
            'destaque'             => 'nullable|integer|in:0,1',
            'enviar_revisao'       => 'nullable|integer|in:0,1',
            'imagem_destacada'     => 'nullable|image',
        ];
    }

    public function mensagens(): array
    {
        return [
            'titulo.required'          => 'Informe o título do post',
            'titulo.string'            => 'O título do post deve ser um texto',
            'titulo.max'               => 'O título do post deve ter no máximo 255 caracteres',
            'slug.string'              => 'O slug do post deve ser um texto',
            'slug.max'                 => 'O slug do post deve ter no máximo 255 caracteres',
            'categoria_id.exists'      => 'A categoria selecionada é inválida',
            'conteudo.required'        => 'O conteúdo do post é obrigatório',
            'conteudo.string'          => 'O conteúdo do post deve ser um texto',
            'enviar_revisao.in'        => 'Opção de envio para revisão inválida',
            'imagem_destacada.image'   => 'O arquivo enviado deve ser uma imagem válida',
        ];
    }

    protected function redirecionarPara(): ?string
    {
        $id = $this->route('id');

        return $id !== null ? '/painel/post/editar/' . $id : '/painel/post/cadastrar';
    }
}
