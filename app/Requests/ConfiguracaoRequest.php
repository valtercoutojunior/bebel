<?php

namespace App\Requests;

class ConfiguracaoRequest extends BaseRequest
{
    public function autorizar(): bool
    {
        return true;
    }

    protected function redirecionarPara(): ?string
    {
        $grupo = $this->route('grupo') ?? $this->input('grupo');

        return '/admin/configuracoes/' . $grupo;
    }

    public function regras(): array
    {
        return [
            'grupo' => 'required|string|max:80',
            'chave' => 'required|string|max:120',
            'valor' => 'nullable',
            'tipo'  => 'required|string|max:50',
            'descricao' => 'nullable|string|max:255',
            'autoload'  => 'nullable|boolean',
        ];
    }

    public function mensagens(): array
    {
        return [
            'grupo.required'     => 'Selecione o grupo da configuração',
            'grupo.max'          => 'O grupo deve ter no máximo 80 caracteres',
            'chave.required'     => 'Informe a chave da configuração',
            'chave.max'          => 'A chave deve ter no máximo 120 caracteres',
            'tipo.required'      => 'Selecione o tipo do campo',
            'tipo.max'           => 'O tipo deve ter no máximo 50 caracteres',
            'descricao.max'      => 'A descrição deve ter no máximo 255 caracteres',
            'autoload.boolean'   => 'O campo "carregar automaticamente" é inválido',
        ];
    }
}
