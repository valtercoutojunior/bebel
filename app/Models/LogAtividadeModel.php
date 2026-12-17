<?php

namespace App\Models;

use App\Database\Model;

/**
 * Model da tabela `logs_atividade`.
 *
 * É o LOG DE AUDITORIA GERAL do sistema. Antes da migration 0014 a tabela
 * existia e já tinha o formato pedido pela especificação
 * (usuario_id, ip, navegador, acao, entidade, entidade_id, detalhes), mas
 * nenhuma parte da aplicação gravava nela. A migration acrescentou
 * `modulo` (agrupamento) e `resultado` (sucesso / negado / erro).
 */
class LogAtividadeModel extends Model
{
    protected string $tabela = 'logs_atividade';

    /** Logs são imutáveis: não existe `atualizado_em` na tabela. */
    public string $colunaAtualizadoEm = '';

    protected ?array $fillable = null;

    protected array $guarded = [];

    public function casts(): array
    {
        return [
            'id'            => 'int',
            'usuario_id'    => 'int',
            'entidade_id'   => 'int',
            'detalhes'      => 'json',
            'cadastrado_em' => 'datetime',
        ];
    }

    /**
     * Grava um registro no log de atividade.
     *
     * @param array<string, mixed> $detalhes
     */
    public static function registrar(
        string $modulo,
        string $acao,
        string $entidade,
        ?int $entidadeId = null,
        array $detalhes = [],
        string $resultado = 'sucesso',
        ?int $usuarioId = null,
        ?string $ip = null,
        ?string $navegador = null
    ): ?int {
        $modelo = new self();

        $modelo->fill([
            'usuario_id'  => $usuarioId,
            'modulo'      => substr($modulo, 0, 100),
            'ip'          => $ip,
            'navegador'   => $navegador ? substr($navegador, 0, 255) : null,
            'acao'        => substr($acao, 0, 150),
            'entidade'    => substr($entidade, 0, 100),
            'entidade_id' => $entidadeId,
            'detalhes'    => empty($detalhes) ? null : $detalhes,
            'resultado'   => substr($resultado, 0, 20),
        ]);

        if (!$modelo->salvar()) {
            return null;
        }

        return (int) $modelo->id;
    }

    /**
     * Lista os logs aplicando filtros opcionais.
     *
     * @param array{modulo?: string, acao?: string, entidade?: string, entidade_id?: int, usuario_id?: int, resultado?: string, busca?: string, data_inicio?: string, data_fim?: string} $filtros
     * @return array<int, object>
     */
    public static function listar(array $filtros = [], int $limite = 50, int $offset = 0): array
    {
        [$condicoes, $params] = self::condicoes($filtros);

        $sql = "SELECT la.*, u.nome AS usuario_nome, u.avatar AS usuario_avatar
                FROM logs_atividade AS la
                LEFT JOIN usuarios AS u ON u.id = la.usuario_id";

        if ($condicoes !== '') {
            $sql .= " WHERE {$condicoes}";
        }

        $sql .= " ORDER BY la.cadastrado_em DESC, la.id DESC LIMIT {$limite} OFFSET {$offset}";

        return (new self())->queryRaw($sql, $params, true) ?? [];
    }

    /**
     * Conta os registros que atendem aos filtros.
     *
     * @param array<string, mixed> $filtros
     */
    public static function contar(array $filtros = []): int
    {
        [$condicoes, $params] = self::condicoes($filtros);

        $sql = "SELECT COUNT(*) AS total FROM logs_atividade AS la";

        if ($condicoes !== '') {
            $sql .= " WHERE {$condicoes}";
        }

        $total = (new self())->queryRaw($sql, $params, false);

        return (int) ($total->total ?? 0);
    }

    /**
     * Monta as condições WHERE dos filtros de log.
     *
     * @param array<string, mixed> $filtros
     * @return array{0: string, 1: array<string, mixed>}
     */
    private static function condicoes(array $filtros): array
    {
        $condicoes = [];
        $params    = [];

        if (!empty($filtros['modulo'])) {
            $condicoes[]    = 'la.modulo = :modulo';
            $params['modulo'] = $filtros['modulo'];
        }

        if (!empty($filtros['acao'])) {
            $condicoes[]   = 'la.acao LIKE :acao';
            $params['acao'] = '%' . $filtros['acao'] . '%';
        }

        if (!empty($filtros['entidade'])) {
            $condicoes[]       = 'la.entidade = :entidade';
            $params['entidade'] = $filtros['entidade'];
        }

        if (!empty($filtros['resultado'])) {
            $condicoes[]       = 'la.resultado = :resultado';
            $params['resultado'] = $filtros['resultado'];
        }

        if (!empty($filtros['usuario_id'])) {
            $condicoes[]       = 'la.usuario_id = :usuario_id';
            $params['usuario_id'] = (int) $filtros['usuario_id'];
        }

        if (!empty($filtros['entidade_id'])) {
            $condicoes[]       = 'la.entidade_id = :entidade_id';
            $params['entidade_id'] = (int) $filtros['entidade_id'];
        }

        if (!empty($filtros['data_inicio'])) {
            $condicoes[]       = 'la.cadastrado_em >= :data_inicio';
            $params['data_inicio'] = $filtros['data_inicio'] . ' 00:00:00';
        }

        if (!empty($filtros['data_fim'])) {
            $condicoes[]     = 'la.cadastrado_em <= :data_fim';
            $params['data_fim'] = $filtros['data_fim'] . ' 23:59:59';
        }

        $busca = trim((string) ($filtros['busca'] ?? ''));

        if ($busca !== '') {
            $condicoes[]   = '(la.acao LIKE :busca OR la.entidade LIKE :busca2 OR la.ip LIKE :busca3)';
            $params['busca']  = "%{$busca}%";
            $params['busca2'] = "%{$busca}%";
            $params['busca3'] = "%{$busca}%";
        }

        return [implode(' AND ', $condicoes), $params];
    }

    /**
     * Totais por módulo, para o resumo da tela de auditoria.
     *
     * @return array<int, object>
     */
    public static function totaisPorModulo(): array
    {
        $sql = "SELECT modulo, COUNT(*) AS total
                FROM logs_atividade
                GROUP BY modulo
                ORDER BY total DESC";

        return (new self())->queryRaw($sql, [], true) ?? [];
    }
}
