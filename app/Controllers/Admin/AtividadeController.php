<?php

namespace App\Controllers\Admin;

use App\Core\Helpers;
use App\Models\LogAtividadeModel;
use App\Models\UsuarioModel;

/**
 * Log geral de atividade do sistema (tabela `logs_atividade`).
 *
 * Registra quem fez o quê, com que resultado e de onde. É o complemento da
 * auditoria por usuário: aqui a visão é por evento, com filtros.
 */
class AtividadeController extends AdminController
{
    /**
     * Listagem paginada dos registros de atividade.
     */
    public function index(): void
    {
        $this->exigirPermissao('auditoria_index', '/admin/dashboard');

        $filtros = $this->filtrosDaRequisicao();

        $porPagina = 25;
        $pagina    = max(1, (int) ($_GET['pagina'] ?? 1));
        $offset    = ($pagina - 1) * $porPagina;

        $total    = LogAtividadeModel::contar($filtros);
        $registros = LogAtividadeModel::listar($filtros, $porPagina, $offset);

        echo $this->template->renderizar('atividade/index.html', [
            'titulo'       => 'Log de Atividade',
            'subtitulo'    => 'Ações registradas no sistema, com autor, resultado e detalhes',
            'registros'    => $registros,
            'total'        => $total,
            'pagina'       => $pagina,
            'porPagina'    => $porPagina,
            'totalPaginas' => $porPagina > 0 ? (int) ceil($total / $porPagina) : 1,
            'filtros'      => $filtros,
            'query'        => $this->queryString($filtros),
            'modulos'      => $this->modulos(),
            'totais'       => LogAtividadeModel::totaisPorModulo(),
            'usuarios'     => (new UsuarioModel())->buscarAtivos(),
        ]);
    }

    /**
     * Monta a query string dos filtros (sem o parâmetro `pagina`).
     */
    private function queryString(array $filtros): string
    {
        $partes = [];

        foreach ($filtros as $chave => $valor) {
            if ($valor === '' || $valor === null || $valor === 0) {
                continue;
            }

            $partes[] = $chave . '=' . rawurlencode((string) $valor);
        }

        return implode('&', $partes);
    }

    /**
     * Exporta os registros filtrados em CSV.
     */
    public function exportar(): void
    {
        $this->exigirPermissao('auditoria_exportar', '/admin/atividade');

        $filtros   = $this->filtrosDaRequisicao();
        $registros = LogAtividadeModel::listar($filtros, 5000, 0);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="atividade-' . date('Y-m-d-His') . '.csv"');
        header('Pragma: no-cache');

        $saida = fopen('php://output', 'w');

        fputs($saida, "\xEF\xBB\xBF"); // BOM para o Excel ler UTF-8
        fputcsv($saida, ['ID', 'Data', 'Usuário', 'Módulo', 'Ação', 'Entidade', 'Registro', 'Resultado', 'IP', 'Detalhes'], ',', '"', '');

        foreach ($registros as $registro) {
            $detalhes = is_array($registro->detalhes)
                ? json_encode($registro->detalhes, JSON_UNESCAPED_UNICODE)
                : (string) ($registro->detalhes ?? '');

            fputcsv($saida, [
                $registro->id,
                $registro->cadastrado_em,
                $registro->usuario_nome ?? 'Sistema',
                $registro->modulo,
                $registro->acao,
                $registro->entidade,
                $registro->entidade_id,
                $registro->resultado,
                $registro->ip ?? '',
                $detalhes,
            ], ',', '"', '');
        }

        fclose($saida);
        exit;
    }

    /**
     * Lê e sanitiza os filtros vindos da query string.
     */
    private function filtrosDaRequisicao(): array
    {
        $busca = trim((string) ($_GET['busca'] ?? ''));

        return [
            'busca'       => $busca,
            'modulo'      => trim((string) ($_GET['modulo'] ?? '')),
            'resultado'   => trim((string) ($_GET['resultado'] ?? '')),
            'usuario_id'  => (int) ($_GET['usuario_id'] ?? 0),
            'entidade'    => trim((string) ($_GET['entidade'] ?? '')),
            'data_inicio' => trim((string) ($_GET['data_inicio'] ?? '')),
            'data_fim'    => trim((string) ($_GET['data_fim'] ?? '')),
        ];
    }

    /**
     * Módulos disponíveis no log, para popular o filtro.
     */
    private function modulos(): array
    {
        $modulos = [];

        foreach (LogAtividadeModel::totaisPorModulo() as $total) {
            $modulos[] = (string) $total->modulo;
        }

        return $modulos;
    }
}
