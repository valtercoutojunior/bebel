<?php

namespace App\Suporte;

/**
 * Filtros das listagens paginadas de posts.
 *
 * Concentra a leitura, a sanitização e a montagem dos links de paginação para
 * que o painel admin e o painel do usuário usem exatamente os mesmos
 * parâmetros de URL (busca, status, categoria, comentarios, ordem, pagina).
 *
 * Tudo que vem da query string passa por aqui antes de chegar ao model, e o
 * model ainda usa parâmetros vinculados no SQL — nunca interpolação.
 */
final class FiltroListagem
{
    /**
     * Slugs de status aceitos pela listagem.
     *
     * O conjunto acompanha o fluxo editorial: rascunho, pendente, em revisão,
     * rejeitado, aprovado, agendado, publicado e arquivado. A lixeira não entra
     * aqui — é uma listagem separada.
     *
     * @var array<int, string>
     */
    public const STATUS = [
        'publicado',
        'agendado',
        'aprovado',
        'em-revisao',
        'pendente',
        'rejeitado',
        'rascunho',
        'arquivado',
    ];

    /**
     * @var array<int, string>
     */
    public const COMENTARIOS = ['sim', 'nao'];

    /**
     * @var array<int, string>
     */
    public const ORDENS = ['recentes', 'antigos', 'views', 'titulo'];

    /**
     * Quantidade máxima de caracteres aceita na busca textual.
     */
    private const BUSCA_MAX = 120;

    /**
     * Lê e sanitiza os filtros da requisição atual.
     *
     * @return array{busca: string, status: string, categoria: int, comentarios: string, ordem: string}
     */
    public static function daRequisicao(): array
    {
        return [
            'busca'       => self::texto($_GET['busca'] ?? ''),
            'status'      => self::opcao($_GET['status'] ?? '', self::STATUS),
            'categoria'   => self::inteiro($_GET['categoria'] ?? 0),
            'comentarios' => self::opcao($_GET['comentarios'] ?? '', self::COMENTARIOS),
            'ordem'       => self::opcao($_GET['ordem'] ?? '', self::ORDENS),
        ];
    }

    /**
     * Página atual solicitada (mínimo 1).
     */
    public static function pagina(): int
    {
        return max(1, (int) ($_GET['pagina'] ?? 1));
    }

    /**
     * Normaliza a quantidade de itens por página.
     */
    public static function porPagina(int $padrao, int $maximo = 100): int
    {
        $valor = (int) ($_GET['por_pagina'] ?? 0);

        if ($valor <= 0) {
            return $padrao;
        }

        return min($valor, $maximo);
    }

    /**
     * Indica se algum filtro está em uso (para exibir o botão de limpar).
     */
    public static function temFiltro(array $filtros): bool
    {
        return self::limpos($filtros) !== [];
    }

    /**
     * Query string com os filtros, sem o parâmetro de página.
     */
    public static function query(array $filtros): string
    {
        $limpos = self::limpos($filtros);

        return $limpos === [] ? '' : http_build_query($limpos);
    }

    /**
     * Descarta filtros vazios, preservando os valores não nulos.
     *
     * Sem isso, "publicado", "views" ou qualquer busca textual seriam
     * descartados por uma comparação numérica — textos convertidos para
     * inteiro resultam em zero.
     *
     * @return array<string, string|int>
     */
    private static function limpos(array $filtros): array
    {
        $limpos = [];

        foreach ($filtros as $chave => $valor) {
            if (is_int($valor) || is_float($valor)) {
                if ((int) $valor <= 0) {
                    continue;
                }

                $limpos[$chave] = (int) $valor;

                continue;
            }

            $texto = trim((string) $valor);

            if ($texto === '') {
                continue;
            }

            $limpos[$chave] = $texto;
        }

        return $limpos;
    }

    /**
     * URL de uma página da listagem, preservando os filtros ativos.
     */
    public static function url(string $rota, array $filtros, int $pagina): string
    {
        $query = self::query($filtros);

        return '/' . ltrim($rota, '/')
            . ($query === '' ? '?' : "?{$query}&")
            . "pagina={$pagina}";
    }

    /**
     * URL da listagem sem nenhum filtro, já na primeira página.
     */
    public static function urlLimpa(string $rota): string
    {
        return '/' . ltrim($rota, '/');
    }

    /**
     * Texto livre: recorta e remove caracteres de controle.
     */
    private static function texto(mixed $valor): string
    {
        $texto = trim((string) $valor);
        $texto = preg_replace('/[\x00-\x1F\x7F]/u', '', $texto) ?? '';

        return mb_substr($texto, 0, self::BUSCA_MAX);
    }

    /**
     * Mantém o valor apenas se estiver na lista de permissões.
     */
    private static function opcao(mixed $valor, array $aceitas): string
    {
        $texto = strtolower(trim((string) $valor));

        return in_array($texto, $aceitas, true) ? $texto : '';
    }

    /**
     * Inteiro positivo, aceitando apenas strings puramente numéricas.
     *
     * Sem essa restrição, "1 OR 1=1" seria convertido para 1 e aplicado como
     * se fosse uma categoria válida.
     */
    private static function inteiro(mixed $valor): int
    {
        if (is_int($valor)) {
            return max(0, $valor);
        }

        $texto = trim((string) $valor);

        if ($texto === '' || preg_match('/^\d+$/', $texto) !== 1) {
            return 0;
        }

        return max(0, (int) $texto);
    }
}