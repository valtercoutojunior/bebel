<?php

namespace App\Requests;

use App\Core\Helpers;

class UsuarioRequest extends BaseRequest
{
    public function autorizar(): bool
    {
        return true;
    }

    protected function redirecionarPara(): ?string
    {
        return $this->route('id') !== null
            ? '/admin/usuarios?abrir=editar&id=' . $this->route('id')
            : '/admin/usuarios?abrir=cadastrar';
    }

    /**
     * Normaliza o CPF antes das regras.
     *
     * O formulário exibe o CPF formatado (000.000.000-00), mas ele é gravado
     * apenas com dígitos. Sem isso a regra `unique` compararia strings de
     * formatos diferentes e deixaria passar CPFs duplicados.
     */
    public function prepararParaValidacao(): void
    {
        $cpf = Helpers::limparNumero((string) $this->request->input('cpf', ''));

        $this->request->replace('cpf', $cpf);
    }

    public function regras(): array
    {
        $ignoreId = $this->route('id');

        // E-mail único, mas pode ser nulo
        $uniqueEmail = 'unique:usuarios,email';
        if ($ignoreId !== null) {
            $uniqueEmail .= ",{$ignoreId},id";
        }

        // CPF único, mas pode ser nulo
        $cpfUnico = 'unique:usuarios,cpf';
        if ($ignoreId !== null) {
            $cpfUnico .= ",{$ignoreId},id";
        }



        // Senha obrigatória apenas no cadastro; na edição, deixar em branco mantém a atual
        $regraSenha = $ignoreId === null
            ? 'required|string|min:6|max:50|confirmed'
            : 'nullable|string|min:6|max:50|confirmed';

        return [
            'nome'                 => 'required|string|max:150',
            'email'                => "required|email|max:150|{$uniqueEmail}",
            'telefone'             => 'nullable|string|max:20',
            'cpf'                  => "nullable|string|cpf|{$cpfUnico}",
            'biografia'            => 'nullable|string',
            'cep'                  => 'nullable|string|max:9',
            'endereco'             => 'nullable|string|max:150',
            'numero'               => 'nullable|string|max:10',
            'bairro'               => 'nullable|string|max:100',
            'cidade'               => 'nullable|string|max:100',
            'uf'                   => 'nullable|string|in:AC,AL,AP,AM,BA,CE,DF,ES,GO,MA,MT,MS,MG,PA,PB,PR,PE,PI,RJ,RN,RS,RO,RR,SC,SP,SE,TO',
            'complemento'          => 'nullable|string|max:150',
            'observacao'           => 'nullable|string|max:1000',
            'senha'                => $regraSenha,
            'senha_confirmation'   => 'nullable|string|min:6|max:50|same:senha',
            'status'               => 'required|in:ativo,inativo,bloqueado',
            'niveis'               => 'nullable|array',
        ];
    }

    public function mensagens(): array
    {
        return [
            'nome.required'       => 'Informe o nome do usuário',
            'nome.string'         => 'O nome deve ser um texto',
            'nome.max'            => 'O nome deve ter no máximo 150 caracteres',

            'email.required'      => 'Informe o e-mail do usuário',
            'email.email'         => 'Informe um e-mail válido',
            'email.max'           => 'O e-mail deve ter no máximo 150 caracteres',
            'email.unique'        => 'Este e-mail já está em uso por outro usuário',

            'telefone.string'     => 'O telefone deve ser um texto válido',
            'telefone.max'        => 'O telefone deve ter no máximo 20 caracteres',

            'cpf.cpf'              => 'Informe um CPF válido com 11 dígitos',
            'cpf.unique'          => 'Este CPF já está cadastrado para outro usuário',

            'biografia.string'    => 'A biografia deve ser um texto válido',

            'cep.max'           => 'O CEP deve ter no máximo 9 caracteres',

            'endereco.string'     => 'O endereço deve ser um texto válido',
            'endereco.max'        => 'O endereço deve ter no máximo 150 caracteres',

            'numero.string'       => 'O número deve ser um texto válido',
            'numero.max'          => 'O número deve ter no máximo 10 caracteres',

            'bairro.string'       => 'O bairro deve ser um texto válido',
            'bairro.max'          => 'O bairro deve ter no máximo 100 caracteres',

            'cidade.string'       => 'A cidade deve ser um texto válido',
            'cidade.max'          => 'A cidade deve ter no máximo 100 caracteres',

            'uf.in'               => 'Informe uma UF válida',

            'complemento.string'  => 'O complemento deve ser um texto válido',
            'complemento.max'     => 'O complemento deve ter no máximo 150 caracteres',

            'observacao.string'   => 'A observação deve ser um texto válido',
            'observacao.max'      => 'A observação deve ter no máximo 1000 caracteres',

            'senha.required'      => 'A senha é obrigatória para novos usuários',
            'senha.min'           => 'A senha precisa ter no mínimo 6 caracteres',
            'senha.max'           => 'A senha deve ter no máximo 50 caracteres',
            'senha.confirmed'     => 'A confirmação de senha não corresponde',

            'senha_confirmation.same' => 'A confirmação de senha não corresponde',
            'senha_confirmation.min'  => 'A confirmação de senha precisa ter no mínimo 6 caracteres',
            'senha_confirmation.max'  => 'A confirmação de senha deve ter no máximo 50 caracteres',
            
            'status.required'     => 'Selecione o status do usuário',
            'status.in'           => 'O status informado é inválido',

            'niveis.array'        => 'Os níveis de acesso informados são inválidos',
        ];
    }
}