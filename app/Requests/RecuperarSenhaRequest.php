<?php

namespace App\Requests;

use App\Core\Request;

class RecuperarSenhaRequest extends BaseRequest
{
    public function autorizar(): bool
    {
        return true;
    }

    protected function redirecionarPara(): ?string
    {
        return $this->route('token') !== null
            ? '/admin/redefinir-senha/' . $this->route('token')
            : '/admin/esqueci-senha';
    }

    public function regras(): array
    {
        // Fluxo de redefinição de senha (formulário com token)
        if ($this->request->tem('token')) {
            return [
                'senha'              => 'required|string|min:6|max:50|confirmed',
                'senha_confirmation' => 'required|string',
            ];
        }

        // Fluxo de solicitação do link de recuperação
        return [
            'email' => 'required|email|max:150',
        ];
    }

    public function mensagens(): array
    {
        return [
            'email.required'              => 'Informe o e-mail cadastrado.',
            'email.email'                 => 'Informe um e-mail válido.',
            'email.max'                   => 'O e-mail deve ter no máximo 150 caracteres.',

            'senha.required'              => 'Informe a nova senha.',
            'senha.min'                   => 'A nova senha deve ter no mínimo 6 caracteres.',
            'senha.max'                   => 'A nova senha deve ter no máximo 50 caracteres.',
            'senha.confirmed'             => 'A confirmação não corresponde à nova senha.',

            'senha_confirmation.required' => 'Confirme a nova senha.',
        ];
    }
}