<?php

namespace App\Requests;

class EnderecoPainelRequest extends BaseRequest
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
            'cep.regex'          => 'Informe um CEP válido (ex.: 12345-678)',
            'endereco.string'    => 'O endereço deve ser um texto válido',
            'endereco.max'       => 'O endereço deve ter no máximo 150 caracteres',
            'numero.string'      => 'O número deve ser um texto válido',
            'numero.max'         => 'O número deve ter no máximo 10 caracteres',
            'bairro.string'      => 'O bairro deve ser um texto válido',
            'bairro.max'         => 'O bairro deve ter no máximo 100 caracteres',
            'cidade.string'      => 'A cidade deve ser um texto válido',
            'cidade.max'         => 'A cidade deve ter no máximo 100 caracteres',
            'uf.in'              => 'Informe uma UF válida',
            'complemento.string' => 'O complemento deve ser um texto válido',
            'complemento.max'    => 'O complemento deve ter no máximo 150 caracteres',
            'observacao.string'  => 'A observação deve ser um texto válido',
            'observacao.max'     => 'A observação deve ter no máximo 1000 caracteres',
        ];
    }
}