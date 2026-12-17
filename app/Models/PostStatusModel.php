<?php

namespace App\Models;

use App\Database\Model;

/**
 * Model da tabela `posts_status`.
 *
 * Centraliza a resolução de status por SLUG. Nenhuma parte do código deve
 * mais confiar em `status_id` numérico fixo (o antigo `status_id = 4`): os
 * ids dependem da ordem de inserção e mudam a cada instalação nova.
 */
class PostStatusModel extends Model
{
    protected string $tabela = 'posts_status';

    /* ---------------------------------------------------------------------
     |  Slugs canônicos do fluxo editorial
     | -------------------------------------------------------------------- */

    public const RASCUNHO   = 'rascunho';
    public const PENDENTE   = 'pendente';
    public const EM_REVISAO = 'em-revisao';
    public const REJEITADO  = 'rejeitado';
    public const APROVADO   = 'aprovado';
    public const AGENDADO   = 'agendado';
    public const PUBLICADO  = 'publicado';
    public const ARQUIVADO  = 'arquivado';
    public const LIXEIRA    = 'lixeira';

    /**
     * Cache dos status indexados por slug, válido apenas durante a requisição.
     *
     * @var array<string, object>|null
     */
    private static ?array $cachePorSlug = null;

    /**
     * @var array<int, string>|null
     */
    private static ?array $cachePorId = null;

    /**
     * Limpa o cache de status. Usado pelos testes e após alterações na tabela.
     */
    public static function limparCache(): void
    {
        self::$cachePorSlug = null;
        self::$cachePorId   = null;
    }

    /* ---------------------------------------------------------------------
     |  Consultas
     | -------------------------------------------------------------------- */

    /**
     * Todos os status ativos, indexados por slug.
     *
     * @return array<string, object>
     */
    public static function todos(): array
    {
        if (!is_null(self::$cachePorSlug)) {
            return self::$cachePorSlug;
        }

        $modelos = (new self())
            ->newQuery()
            ->where('status', 'ativo')
            ->whereNull('deletado_em')
            ->orderBy('ordem')
            ->get();

        $porSlug = [];
        $porId   = [];

        foreach ($modelos as $modelo) {
            $slug         = (string) $modelo->slug;
            $porSlug[$slug] = $modelo;
            $porId[(int) $modelo->id] = $slug;
        }

        self::$cachePorSlug = $porSlug;
        self::$cachePorId   = $porId;

        return self::$cachePorSlug;
    }

    /**
     * Status do fluxo editorial (marcados com `editorial = 1`).
     *
     * @return array<int, object>
     */
    public static function editoriais(): array
    {
        return array_values(array_filter(
            self::todos(),
            static fn($modelo): bool => (int) ($modelo->editorial ?? 0) === 1
        ));
    }

    /**
     * Busca um status pelo slug.
     */
    public static function porSlug(string $slug): ?object
    {
        $slug = trim($slug);

        if ($slug === '') {
            return null;
        }

        return self::todos()[$slug] ?? null;
    }

    /**
     * Retorna o id do status a partir do slug.
     */
    public static function idPorSlug(string $slug): ?int
    {
        $modelo = self::porSlug($slug);

        return $modelo ? (int) $modelo->id : null;
    }

    /**
     * Retorna o slug do status a partir do id.
     */
    public static function slugPorId(int $id): ?string
    {
        self::todos();

        return self::$cachePorId[$id] ?? null;
    }

    /**
     * Retorna o slug do status, com fallback para 'desconhecido'.
     */
    public static function slugOuPadrao(?int $statusId, string $padrao = 'desconhecido'): string
    {
        if (is_null($statusId)) {
            return $padrao;
        }

        return self::slugPorId((int) $statusId) ?? $padrao;
    }

    /**
     * Verifica se o status informado é o de publicado.
     */
    public static function ehPublicado(?int $statusId): bool
    {
        return self::slugOuPadrao($statusId, '') === self::PUBLICADO;
    }

    /**
     * Verifica se o status informado é o de rascunho.
     */
    public static function ehRascunho(?int $statusId): bool
    {
        return self::slugOuPadrao($statusId, '') === self::RASCUNHO;
    }

    /**
     * Verifica se o status informado está na fila de revisão.
     */
    public static function ehPendente(?int $statusId): bool
    {
        return in_array(
            self::slugOuPadrao($statusId, ''),
            [self::PENDENTE, self::EM_REVISAO],
            true
        );
    }

    /**
     * Destinos que o autor pode escolher ao enviar um post para a fila.
     *
     * @return array<int, array{slug: string, nome: string}>
     */
    public static function opcoesDoAutor(): array
    {
        $opcoes = [];

        foreach ([self::RASCUNHO, self::PENDENTE, self::REJEITADO] as $slug) {
            $modelo = self::porSlug($slug);

            if ($modelo) {
                $opcoes[] = [
                    'slug' => $slug,
                    'nome' => (string) $modelo->nome,
                    'cor'  => (string) ($modelo->cor ?? ''),
                ];
            }
        }

        return $opcoes;
    }

    /**
     * Opções (slug/nome) para um conjunto de slugs, na ordem informada.
     * Slugs inexistentes são ignorados.
     *
     * @param array<int, string> $slugs
     * @return array<int, array{slug: string, nome: string, cor: string}>
     */
    public static function opcoesPorSlugs(array $slugs): array
    {
        $opcoes = [];

        foreach ($slugs as $slug) {
            $modelo = self::porSlug((string) $slug);

            if ($modelo) {
                $opcoes[] = [
                    'slug' => (string) $modelo->slug,
                    'nome' => (string) $modelo->nome,
                    'cor'  => (string) ($modelo->cor ?? ''),
                ];
            }
        }

        return $opcoes;
    }

    /**
     * Lista simples (id/nome/slug) para popular selects das telas.
     *
     * @return array<int, object>
     */
    public static function listar(bool $somenteEditorial = false): array
    {
        $status = $somenteEditorial ? self::editoriais() : array_values(self::todos());

        return array_map(static fn($modelo): object => (object) [
            'id'        => (int) $modelo->id,
            'nome'      => (string) $modelo->nome,
            'slug'      => (string) $modelo->slug,
            'cor'       => (string) ($modelo->cor ?? ''),
            'icone'     => (string) ($modelo->icone ?? ''),
            'ordem'     => (int) ($modelo->ordem ?? 0),
            'editorial' => (int) ($modelo->editorial ?? 0),
        ], $status);
    }
}
