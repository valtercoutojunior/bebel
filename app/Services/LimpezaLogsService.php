<?php

namespace App\Services;

use App\Database\Conexao;
use PDO;

class LimpezaLogsService
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Conexao::getInstancia();
    }

    /**
     * Executa a limpeza de todos os logs antigos.
     *
     * @return array{logs:int, auditoria:int} Quantidade de registros removidos de cada tabela.
     */
    public function executar(): array
    {
        return [
            'logs'     => $this->limparLogsAtividade(),
            'auditoria' => $this->limparAuditoria(),
        ];
    }

    /**
     * Remove logs de atividade mais antigos que o número de meses informado.
     *
     * @param int $meses Vida útil dos logs em meses (padrão: 6).
     * @return int Quantidade de registros removidos.
     */
    public function limparLogsAtividade(int $meses = 6): int
    {
        $stmt = $this->db->prepare("
            DELETE FROM logs_atividade
            WHERE cadastrado_em < DATE_SUB(NOW(), INTERVAL :meses MONTH)
            LIMIT 1000
        ");
        $stmt->bindValue(':meses', $meses, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->rowCount();
    }

    /**
     * Remove registros de auditoria mais antigos que o número de meses informado.
     *
     * @param int $meses Vida útil dos registros em meses (padrão: 12).
     * @return int Quantidade de registros removidos.
     */
    public function limparAuditoria(int $meses = 12): int
    {
        $stmt = $this->db->prepare("
            DELETE FROM auditoria
            WHERE cadastrado_em < DATE_SUB(NOW(), INTERVAL :meses MONTH)
            LIMIT 1000
        ");
        $stmt->bindValue(':meses', $meses, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->rowCount();
    }

    /**
     * Retorna estatísticas das tabelas de logs.
     *
     * @return array{logs_total:int, logs_antigos:int, auditoria_total:int, auditoria_antiga:int}
     */
    public function estatisticas(): array
    {
        $logsTotal = $this->db->query("SELECT COUNT(*) FROM logs_atividade")->fetchColumn();
        $logsAntigos = $this->db->query(
            "SELECT COUNT(*) FROM logs_atividade WHERE cadastrado_em < DATE_SUB(NOW(), INTERVAL 6 MONTH)"
        )->fetchColumn();

        $auditoriaTotal = $this->db->query("SELECT COUNT(*) FROM auditoria")->fetchColumn();
        $auditoriaAntiga = $this->db->query(
            "SELECT COUNT(*) FROM auditoria WHERE cadastrado_em < DATE_SUB(NOW(), INTERVAL 12 MONTH)"
        )->fetchColumn();

        return [
            'logs_total'      => (int) $logsTotal,
            'logs_antigos'    => (int) $logsAntigos,
            'auditoria_total' => (int) $auditoriaTotal,
            'auditoria_antiga'=> (int) $auditoriaAntiga,
        ];
    }
}
