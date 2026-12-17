<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Helpers;
use App\Core\Sessao;
use App\Models\UsuarioModel;

class UsuarioController extends Controller
{

    public function __construct()
    {
        parent::__construct('templates/site/views/');
    }

    /**
     * Função que verificará se existe uma sessão de usuário ativa
     * caso exista essa sessão ele retorna o objeto $usuario com os dados 
     * do usuário logado e pode ser chamado em qualquer lugar do sistema pelo
     * objeto $usuario
     *
     * @return UsuarioModel|null
     */
    public static function usuario(): ?UsuarioModel
    {
        //Instancia da classe Sessao
        $sessao = new Sessao();
        //Verifica se existe uma sessão de usuário ativa pelo chave 'usuarioId'
        if(!$sessao->checar('usuarioId')) {
            //Se não existir retorna null
            return null;
        }
        //Se existir retorna o usuário logado com os seus dados pelo id
        return (new UsuarioModel())->buscarPorId($sessao->usuarioId);
    }


  
}
