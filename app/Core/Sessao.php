<?php

namespace App\Core;

class Sessao
{
    //Construtor da classe, iniciando a sessão
    public function __construct()
    {
        //Verifica se já existe uma sessão aberta, caso não, inicia uma
        if (!session_id()) {

            // Hardening do cookie de sessão
            $seguro = !Helpers::localhost(); // cookie 'secure' somente em produção (HTTPS)
            $params = [
                'lifetime' => 0,
                'path'     => '/',
                'domain'   => '',
                'secure'   => $seguro,
                'httponly' => true,
                'samesite' => 'Lax',
            ];

            session_set_cookie_params($params);
            session_start();
        }
    }


    public function __get($atributo)
    {
        if (!empty($_SESSION[$atributo])) {
            return $_SESSION[$atributo];
        }
    }


    public function criar(string $chave, mixed $valor): Sessao
    {
        $_SESSION[$chave] = (is_array($valor) ? (object)$valor : $valor);
        return $this;
    }

    public function carregar(): ?object
    {
        return (object)$_SESSION;
    }

    public function checar(string $chave): bool
    {
        return isset($_SESSION[$chave]);
    }

    public function limpar(string $chave): Sessao
    {
        //Se a chave existir, remove ela
        unset($_SESSION[$chave]);
        return $this;
    }

    public function deletar(): Sessao
    {
        session_destroy();
        return $this;
    }


    public function flash(string $chave = 'flash'): mixed
    {
        if ($this->checar($chave)) {
            $valor = $_SESSION[$chave];
            unset($_SESSION[$chave]);
            return $valor;
        }
        return null;
    }
}
