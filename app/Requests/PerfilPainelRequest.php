<?php

namespace App\Requests;

use App\Core\Helpers;

class PerfilPainelRequest extends BaseRequest
{
    public function autorizar(): bool
    {
        return $this->usuario() !== null;
    }

    protected function redirecionarPara(): ?string
    {
        return '/painel/perfil';
    }

    /**
     * Normaliza o CPF (somente dígitos) antes das regras.
     *
     * O formulário exibe o CPF formatado (000.000.000-00), mas ele é gravado
     * apenas com dígitos. Sem isso a regra `unique` compararia strings de
     * formatos diferentes e deixaria passar CPFs duplicados — foi o que
     * permitia gravar "529.982.247-25" no painel e "52998224725" no admin
     * para a mesma pessoa.
     */
    public function prepararParaValidacao(): void
    {
        $cpf = Helpers::limparNumero((string) $this->request->input('cpf', ''));

        $this->request->replace('cpf', $cpf);
    }

    public function regras(): array
    {
        $usuarioId = (int) ($this->usuario()?->id ?? 0);

        //Valida e-mail único, mas pode ser nulo
        $uniqueEmail = "unique:usuarios,email,{$usuarioId},id";

        //Valida CPF único, mas pode ser nulo
        $cpfUnico = "unique:usuarios,cpf,{$usuarioId},id";

        // A senha não é alterada por este formulário: existe uma aba própria
        // (/painel/perfil/senha) tratada pelo SenhaPainelRequest.
        return [
            'nome'      => 'required|string|max:150',
            'email'     => "required|email|max:150|{$uniqueEmail}",
            'cpf'       => "nullable|string|cpf|{$cpfUnico}",
            'telefone'  => 'nullable|string|max:20',
            'biografia' => 'nullable|string',
        ];
    }

    public function mensagens(): array
    {
        return [
            'nome.required'    => 'Informe seu nome',
            'nome.string'      => 'O nome deve ser um texto',
            'nome.max'         => 'O nome deve ter no máximo 150 caracteres',

            'email.required'   => 'Informe seu e-mail',
            'email.email'      => 'Informe um e-mail válido',
            'email.max'        => 'O e-mail deve ter no máximo 150 caracteres',
            'email.unique'     => 'Este e-mail já está em uso por outra conta',

            'cpf.cpf'          => 'Informe um CPF válido com 11 dígitos',
            'cpf.unique'       => 'Este CPF já está cadastrado para outra conta',

            'telefone.string'  => 'O telefone deve ser um texto válido',
            'telefone.max'     => 'O telefone deve ter no máximo 20 caracteres',

            'biografia.string' => 'A biografia deve ser um texto válido',
        ];
    }
}