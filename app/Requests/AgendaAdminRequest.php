<?php

namespace App\Requests;

class AgendaAdminRequest extends AgendaRequest
{
    protected function redirecionarPara(): ?string
    {
        $id = (int) $this->route('id', 0);

        return $id > 0 ? '/admin/agenda/editar/' . $id : '/admin/agenda/cadastrar';
    }
}
