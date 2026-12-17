<?php

namespace App\Requests;

class CarouselRequest extends BaseRequest
{
    public function autorizar(): bool
    {
        return true;
    }

    protected function redirecionarPara(): ?string
    {
        return $this->route('id') !== null
            ? '/admin/carousel/editar/' . $this->route('id')
            : '/admin/carousel/cadastrar';
    }

    public function regras(): array
    {
        $edicao = $this->route('id') !== null;

        return [
            'titulo'            => 'nullable|string|max:255',
            'mostrar_titulo'    => 'nullable|boolean',
            'titulo_cor'        => 'nullable|string|max:50',
            'titulo_posicao'    => 'nullable|string|max:50',
            'subtitulo'         => 'nullable|string|max:255',
            'mostrar_subtitulo' => 'nullable|boolean',
            'subtitulo_cor'     => 'nullable|string|max:50',
            'subtitulo_posicao' => 'nullable|string|max:50',
            'descricao'         => 'nullable|string',
            'url'               => 'nullable|string|max:255',
            'ordem'             => 'nullable|integer',
            'status'            => 'required|string',
            'inicio_publicacao' => 'nullable|string',
            'fim_publicacao'    => 'nullable|string',
            'botao'             => 'nullable|string|max:100',
            'mostrar_botao'     => 'nullable|boolean',
            'botao_cor'         => 'nullable|string|max:50',
            'botao_posicao'     => 'nullable|string|max:50',
            'imagem'            => $edicao ? 'nullable|image' : 'required|image',
        ];
    }

    public function mensagens(): array
    {
        return [
            'titulo.string'       => 'O título do carousel deve ser um texto válido',
            'titulo.max'          => 'O título do carousel deve ter no máximo 255 caracteres',
            'subtitulo.string'    => 'O subtítulo do carousel deve ser um texto válido',
            'subtitulo.max'       => 'O subtítulo do carousel deve ter no máximo 255 caracteres',
            'descricao.string'    => 'A descrição do carousel deve ser um texto válido',
            'imagem.required'     => 'A imagem do carousel é obrigatória',
            'imagem.image'        => 'O arquivo enviado deve ser uma imagem válida',
            'url.max'             => 'A URL deve ter no máximo 255 caracteres',
            'ordem.integer'       => 'A ordem deve ser um número inteiro',
            'status.required'     => 'O status do carousel é obrigatório',
        ];
    }
}
