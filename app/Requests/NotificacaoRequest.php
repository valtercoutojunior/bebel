<?php

namespace App\Requests;

class NotificacaoRequest extends BaseRequest
{
    public function autorizar(): bool
    {
        return true;
    }

    protected function redirecionarPara(): ?string
    {
        return $this->route('id') !== null
            ? '/admin/notificacao/editar/' . $this->route('id')
            : '/admin/notificacao/cadastrar';
    }

    public function regras(): array
    {
        return [
            'titulo'     => 'required|string|max:150',
            'mensagem'   => 'required|string|max:1000',
            'tipo'       => 'required|in:primary,info,success,warning,danger',
            'icone'      => 'nullable|string|max:100',
            'url'        => 'nullable|string|max:255',
            'usuario_id' => 'nullable|integer',
            'lido'       => 'nullable|boolean',
        ];
    }

    public function mensagens(): array
    {
        return [
            'titulo.required'   => 'O título da notificação é obrigatório',
            'titulo.string'     => 'O título deve ser um texto válido',
            'titulo.max'        => 'O título deve ter no máximo 150 caracteres',
            'mensagem.required' => 'A mensagem da notificação é obrigatória',
            'mensagem.string'   => 'A mensagem deve ser um texto válido',
            'mensagem.max'      => 'A mensagem deve ter no máximo 1000 caracteres',
            'tipo.required'     => 'Selecione o tipo da notificação',
            'tipo.in'           => 'O tipo informado é inválido',
            'icone.string'      => 'O ícone deve ser um texto válido',
            'icone.max'         => 'O ícone deve ter no máximo 100 caracteres',
            'url.string'        => 'A URL deve ser um texto válido',
            'url.max'           => 'A URL deve ter no máximo 255 caracteres',
            'usuario_id.integer'=> 'O destinatário informado é inválido',
            'lido.boolean'      => 'O status de leitura informado é inválido',
        ];
    }
}
