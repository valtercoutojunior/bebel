<?php

namespace App\Core;

/**
 * Proteção contra CSRF (Cross-Site Request Forgery).
 *
 * Gera um token por sessão e valida o token enviado nas requisições
 * que alteram estado (POST/PUT/PATCH/DELETE) usando comparação segura
 * com hash_equals().
 */
class Csrf
{
    /**
     * Retorna (e gera, se necessário) o token CSRF da sessão atual.
     *
     * @return string
     */
    public static function token(): string
    {
        $sessao = new Sessao();

        if (!$sessao->checar('_csrf_token')) {
            $sessao->criar('_csrf_token', bin2hex(random_bytes(32)));
        }

        return (string) ($_SESSION['_csrf_token'] ?? '');
    }

    /**
     * Gera o campo oculto <input> pronto para ser inserido nos formulários.
     *
     * @return string
     */
    public static function campo(): string
    {
        return '<input type="hidden" name="_token" value="'
            . htmlspecialchars(self::token(), ENT_QUOTES, 'UTF-8')
            . '">';
    }

    /**
     * Valida o token enviado na requisição contra o token da sessão.
     * Aceita o campo POST `_token` ou o header `X-CSRF-TOKEN`.
     *
     * @return bool
     */
    public static function validar(): bool
    {
        $enviado = $_POST['_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;

        if (!is_string($enviado) || $enviado === '') {
            return false;
        }

        $esperado = self::token();

        return $esperado !== '' && hash_equals($esperado, $enviado);
    }
}