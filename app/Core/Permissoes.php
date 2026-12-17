<?php

namespace App\Core;

use App\Controllers\UsuarioController;

class Permissoes
{
    /**
     * Retorna o usuário logado (ou null).
     *
     * @return mixed|null
     */
    public static function usuario()
    {
        return UsuarioController::usuario();
    }

    /**
     * Verifica se o usuário logado possui a permissão informada (por slug).
     *
     * @param string $slug
     * @return bool
     */
    public static function temPermissao(string $slug): bool
    {
        $usuario = self::usuario();
        if (!$usuario) {
            return false;
        }

        if (method_exists($usuario, 'isSuperAdmin') && $usuario->isSuperAdmin()) {
            return true;
        }

        return method_exists($usuario, 'temPermissao') ? $usuario->temPermissao($slug) : false;
    }

    /**
     * Verifica se o usuário possui determinado nível (id, slug ou nome).
     *
     * @param int|string $nivel
     * @return bool
     */
    public static function temNivel($nivel): bool
    {
        $usuario = self::usuario();

        if (!$usuario) {
            return false;
        }

        if (method_exists($usuario, 'isSuperAdmin') && $usuario->isSuperAdmin()) {
            return true;
        }
        return method_exists($usuario, 'temNivel') ? $usuario->temNivel($nivel) : false;
    }


    /**
     * Verifica se o usuário logado tem o nivel de acesso super_admin
     *
     * @return boolean
     */
    public static function ehSuperAdmin(): bool
    {
        $usuario = self::usuario();

        return $usuario !== null && method_exists($usuario, 'isSuperAdmin') && $usuario->isSuperAdmin();
    }

    /**
     * Verifica se o usuário logado tem acesso ao painel administrativo,
     * ou seja, possui os níveis "administrador" ou "super_administrador".
     *
     * @return boolean
     */
    public static function ehAdministrador(): bool
    {
        return self::temNivel('administrador');
    }

    /**
     * Verifica se o usuário logado integra a equipe editorial, ou seja,
     * possui o nível "editor" (ou é administrador/super administrador).
     *
     * A equipe editorial entra no painel administrativo, mas só enxerga e
     * executa o que as suas permissões permitem.
     *
     * @return boolean
     */
    public static function ehEquipeEditorial(): bool
    {
        return self::ehAdministrador() || self::temNivel('editor');
    }

    //Verifica se o usuário está logado
    public static function logado(): bool
    {
        return self::usuario() !== null;
    }


    /**
     * Retorna os níveis de acesso do usuário logado.
     *
     * @return array
     */
    public static function niveisAcesso(): array
    {
        $usuario = self::usuario();
        if (!$usuario || !method_exists($usuario, 'niveis')) {
            return [];
        }

        return $usuario->niveis();
    }


    /**
     * Retorna os nomes dos níveis de acesso do usuário 
     * logado como uma string separada por vírgulas.
     *
     * @return string
     */    
    public static function niveisAcessoNomes(): string
    {
        $niveis = self::niveisAcesso();
        if (empty($niveis)) {
            return '';
        }

        return implode(', ', array_map(fn($nivel) => $nivel->nome, $niveis));
    }
}
