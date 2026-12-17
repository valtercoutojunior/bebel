<?php

namespace App\Requests;

use App\Core\Throttle;

class RegistroRequest extends BaseRequest
{
    public function autorizar(): bool
    {
        return true;
    }

    protected function redirecionarPara(): ?string
    {
        return '/admin/cadastrar';
    }

    public function quandoFalhar(): void
    {
        Throttle::registrar('cadastro', 3600);
    }

    public function regras(): array
    {
        return [
            'nome'                 => 'required|string|min:3|max:150',
            'email'                => 'required|email|max:150|unique:usuarios,email',
            'senha'                => 'required|string|min:6|max:50|confirmed',
            'senha_confirmation'   => 'required|string',
        ];
    }

    public function mensagens(): array
    {
        return [
            'nome.required'                 => 'Informe seu nome.',
            'nome.min'                      => 'Informe seu nome (mínimo 3 caracteres).',
            'nome.max'                      => 'O nome deve ter no máximo 150 caracteres.',
            'email.required'                => 'Informe um e-mail válido.',
            'email.email'                   => 'Informe um e-mail válido.',
            'email.max'                     => 'O e-mail deve ter no máximo 150 caracteres.',
            'email.unique'                  => 'Este e-mail já está cadastrado.',
            'senha.required'                => 'A senha deve ter entre 6 e 50 caracteres.',
            'senha.min'                     => 'A senha deve ter entre 6 e 50 caracteres.',
            'senha.max'                     => 'A senha deve ter entre 6 e 50 caracteres.',
            'senha.confirmed'               => 'As senhas não conferem.',
            'senha_confirmation.required'   => 'Confirme sua senha.',
        ];
    }
}