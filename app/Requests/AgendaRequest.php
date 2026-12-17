<?php

namespace App\Requests;

class AgendaRequest extends BaseRequest
{
    public function autorizar(): bool
    {
        return $this->usuario() !== null;
    }

    protected function redirecionarPara(): ?string
    {
        $id = (int) $this->route('id', 0);

        return $id > 0 ? '/painel/agenda/editar/' . $id : '/painel/agenda/cadastrar';
    }

    public function prepararParaValidacao(): void
    {
        if (trim((string) $this->request->input('status', '')) === '') {
            $this->request->replace('status', 'agendado');
        }

        if (trim((string) $this->request->input('classificacao', '')) === '') {
            $this->request->replace('classificacao', 'primary');
        }

        $this->request->replace('status', strtolower(trim((string) $this->request->input('status', ''))));
        $this->request->replace(
            'classificacao',
            strtolower(trim((string) $this->request->input('classificacao', '')))
        );

        foreach (['data_inicio', 'data_fim'] as $campo) {
            $valor = trim((string) $this->request->input($campo, ''));
            $timestamp = $valor === '' ? false : strtotime($valor);

            if ($timestamp !== false) {
                $this->request->replace($campo, date('Y-m-d H:i:s', $timestamp));
            }
        }
    }

    public function validar(): bool
    {
        $valido = parent::validar();

        $inicio = strtotime((string) $this->request->input('data_inicio', ''));
        $fim    = strtotime((string) $this->request->input('data_fim', ''));

        if ($inicio !== false && $fim !== false && $fim < $inicio) {
            $this->errors['data_fim'] = 'O término deve ser igual ou posterior ao início.';
            $valido = false;
        }

        return $valido;
    }

    public function regras(): array
    {
        return [
            'usuario_id'       => 'nullable|integer',
            'titulo'           => 'required|string|max:180',
            'descricao'        => 'nullable|string',
            'cliente_nome'     => 'nullable|string|max:150',
            'cliente_email'    => 'nullable|email|max:180',
            'cliente_telefone' => 'nullable|string|max:30',
            'local'            => 'nullable|string|max:180',
            'data_inicio'      => 'required|date',
            'data_fim'         => 'required|date|after_or_equal:data_inicio',
            'dia_inteiro'      => 'nullable|boolean',
            'status'           => 'required|in:agendado,confirmado,concluido,cancelado',
            'classificacao'    => 'required|in:primary,secondary,success,danger,warning,info,light,dark',
            'observacoes'      => 'nullable|string',
        ];
    }

    public function mensagens(): array
    {
        return [
            'titulo.required'            => 'Informe o título do compromisso',
            'titulo.string'              => 'O título deve ser um texto',
            'titulo.max'                 => 'O título deve ter no máximo 180 caracteres',

            'cliente_nome.string'        => 'O nome do cliente deve ser um texto',
            'cliente_nome.max'           => 'O nome do cliente deve ter no máximo 150 caracteres',

            'cliente_email.email'        => 'Informe um e-mail válido',
            'cliente_email.max'          => 'O e-mail do cliente deve ter no máximo 180 caracteres',

            'cliente_telefone.string'    => 'O telefone do cliente deve ser um texto',
            'cliente_telefone.max'       => 'O telefone do cliente deve ter no máximo 30 caracteres',

            'local.string'               => 'O local deve ser um texto',
            'local.max'                  => 'O local deve ter no máximo 180 caracteres',

            'data_inicio.required'       => 'Informe a data de início',
            'data_inicio.date'           => 'A data de início deve ser válida',

            'data_fim.required'          => 'Informe a data de término',
            'data_fim.date'              => 'A data de término deve ser válida',
            'data_fim.after_or_equal'    => 'O término deve ser igual ou posterior ao início',

            'status.in'                  => 'Informe um status válido',
            'classificacao.in'           => 'Informe uma classificação válida',
        ];
    }
}
