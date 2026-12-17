<?php

namespace App\Requests;

use App\Core\Helpers;

class PerfilRequest extends BaseRequest
{
    public function autorizar(): bool
    {
        return $this->usuario() !== null;
    }

    protected function redirecionarPara(): ?string
    {
        return '/admin/perfil';
    }

    /**
     * Normaliza o CPF (somente dígitos) antes das regras, para que a regra
     * `unique` compare sempre contra o valor gravado no banco.
     */
    public function prepararParaValidacao(): void
    {
        $cpf = Helpers::limparNumero((string) $this->request->input('cpf', ''));

        $this->request->replace('cpf', $cpf);
    }

    public function regras(): array
    {
        $usuarioId = (int) ($this->usuario()?->id ?? 0);

        return [
            'nome'        => 'required|string|max:150',
            'email'       => "required|email|max:150|unique:usuarios,email,{$usuarioId},id",
            'cpf'         => "nullable|string|cpf|unique:usuarios,cpf,{$usuarioId},id",
            'telefone'    => 'nullable|string|max:20',
            'biografia'   => 'nullable|string|max:500',
            'cep'         => 'nullable|string|regex:/^\d{5}-?\d{3}$/',
            'endereco'    => 'nullable|string|max:150',
            'numero'      => 'nullable|string|max:10',
            'bairro'      => 'nullable|string|max:100',
            'cidade'      => 'nullable|string|max:100',
            'uf'          => 'nullable|string|in:AC,AL,AP,AM,BA,CE,DF,ES,GO,MA,MT,MS,MG,PA,PB,PR,PE,PI,RJ,RN,RS,RO,RR,SC,SP,SE,TO',
            'complemento' => 'nullable|string|max:150',
            'observacao'  => 'nullable|string|max:1000',
        ];
    }

    public function mensagens(): array
    {
        return [
            'nome.required'     => 'Informe seu nome',
            'nome.string'       => 'O nome deve ser um texto',
            'nome.max'          => 'O nome deve ter no máximo 150 caracteres',

            'email.required'    => 'Informe seu e-mail',
            'email.email'       => 'Informe um e-mail válido',
            'email.max'         => 'O e-mail deve ter no máximo 150 caracteres',
            'email.unique'      => 'Este e-mail já está em uso por outra conta',

            'cpf.cpf'           => 'Informe um CPF válido com 11 dígitos',
            'cpf.unique'        => 'Este CPF já está cadastrado para outra conta',

            'telefone.string'   => 'O telefone deve ser um texto válido',
            'telefone.max'      => 'O telefone deve ter no máximo 20 caracteres',

            'biografia.string'  => 'A biografia deve ser um texto válido',
            'biografia.max'     => 'A biografia deve ter no máximo 500 caracteres',

            'cep.regex'         => 'Informe um CEP válido (ex.: 12345-678)',

            'endereco.string'   => 'O endereço deve ser um texto válido',
            'endereco.max'      => 'O endereço deve ter no máximo 150 caracteres',

            'numero.string'     => 'O número deve ser um texto válido',
            'numero.max'        => 'O número deve ter no máximo 10 caracteres',

            'bairro.string'     => 'O bairro deve ser um texto válido',
            'bairro.max'        => 'O bairro deve ter no máximo 100 caracteres',

            'cidade.string'     => 'A cidade deve ser um texto válido',
            'cidade.max'        => 'A cidade deve ter no máximo 100 caracteres',

            'uf.in'             => 'Informe uma UF válida',

            'complemento.string'  => 'O complemento deve ser um texto válido',
            'complemento.max'     => 'O complemento deve ter no máximo 150 caracteres',

            'observacao.string'   => 'A observação deve ser um texto válido',
            'observacao.max'      => 'A observação deve ter no máximo 1000 caracteres',
        ];
    }
}