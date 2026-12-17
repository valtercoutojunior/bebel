<?php

namespace App\Core;

/**
 * Centraliza o acesso aos erros de validação e aos valores antigos
 * do formulário (old), lidos uma única vez da sessão flash por requisição.
 *
 * Uso nas views (Twig), sem necessidade de import:
 *   {{ old('nome') }}
 *   {{ classeErro('nome') }}
 *   {{ erro('nome') }}
 */
class FormErros
{
    private static bool $carregado = false;
    private static array $erros = [];
    private static array $old = [];

    /**
     * Carrega os dados da sessão flash uma única vez (cache estático).
     *
     * @return void
     */
    private static function carregar(): void
    {
        if (self::$carregado) {
            return;
        }

        $sessao = new Sessao();
        self::$erros = (array) ($sessao->flash('form_errors') ?? []);
        self::$old   = (array) ($sessao->flash('form_old') ?? []);
        self::$carregado = true;
    }

    /**
     * Verifica se um campo possui erro de validação.
     *
     * @param string $campo
     * @return bool
     */
    public static function tem(string $campo): bool
    {
        self::carregar();
        return isset(self::$erros[$campo]);
    }

    /**
     * Retorna a mensagem de erro de um campo, ou null se não houver.
     *
     * @param string $campo
     * @return string|null
     */
    public static function mensagem(string $campo): ?string
    {
        self::carregar();
        return self::$erros[$campo] ?? null;
    }

    /**
     * Retorna o valor antigo (old) de um campo, preservado após erro de validação.
     *
     * @param string $campo
     * @param mixed $default
     * @return mixed
     */
    public static function old(string $campo, mixed $default = ''): mixed
    {
        self::carregar();
        return self::$old[$campo] ?? $default;
    }

    /**
     * Monta a lista de classes CSS do campo, incluindo "is-invalid" se houver erro.
     *
     * @param string $campo
     * @param string $base
     * @return string
     */
    public static function classe(string $campo, string $base = 'form-control'): string
    {
        return $base . (self::tem($campo) ? ' is-invalid' : '');
    }

    /**
     * Retorna o HTML do <div class="invalid-feedback"> pronto, ou string vazia.
     *
     * @param string $campo
     * @return string
     */
    public static function feedbackHtml(string $campo): string
    {
        $mensagem = self::mensagem($campo);

        if ($mensagem === null) {
            return '';
        }

        $mensagemEscapada = htmlspecialchars($mensagem, ENT_QUOTES, 'UTF-8');
        return "<div class=\"invalid-feedback\">{$mensagemEscapada}</div>";
    }

    /**
     * Grava os erros e os valores antigos do formulário na sessão flash,
     * usando chaves genéricas — um formulário por vez em fluxo de redirect.
     *
     * @param array $erros
     * @param array $old
     * @return void
     */
    public static function guardar(array $erros, array $old): void
    {
        $sessao = new Sessao();
        $sessao->criar('form_errors', $erros);
        $sessao->criar('form_old', $old);
    }
}
