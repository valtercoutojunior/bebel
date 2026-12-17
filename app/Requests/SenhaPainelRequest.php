<?php

namespace App\Requests;

class SenhaPainelRequest extends BaseRequest
{
    public function autorizar(): bool
    {
        return $this->usuario() !== null;
    }

    protected function redirecionarPara(): ?string
    {
        return '/painel/perfil';
    }

    public function regras(): array
    {
        return [
            'senha_atual'                 => 'required|string',
            'senha_nova'                  => 'required|string|min:6|max:50|confirmed',
            'senha_nova_confirmation'     => 'required|string',
        ];
    }

    public function mensagens(): array
    {
        return [
            'senha_atual.required'             => 'Informe sua senha atual',
            'senha_nova.required'              => 'Informe a nova senha',
            'senha_nova.min'                   => 'A nova senha precisa ter no mínimo 6 caracteres',
            'senha_nova.max'                   => 'A nova senha deve ter no máximo 50 caracteres',
            'senha_nova.confirmed'             => 'A confirmação não corresponde à nova senha',
            'senha_nova_confirmation.required' => 'Confirme a nova senha',
        ];
    }
}