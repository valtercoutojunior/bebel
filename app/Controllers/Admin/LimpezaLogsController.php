<?php

namespace App\Controllers\Admin;

use App\Core\Helpers;
use App\Services\LimpezaLogsService;

class LimpezaLogsController extends AdminController
{
    /**
     * Exibe a página de gerenciamento de logs com estatísticas.
     */
    public function index(): void
    {
        $this->exigirPermissao('posts_index', '/admin/dashboard');

        $service = new LimpezaLogsService();
        $estatisticas = $service->estatisticas();

        echo $this->template->renderizar('limpeza_logs/index.html', [
            'titulo'        => 'Gerenciamento de Logs',
            'subtitulo'     => 'Limpeza e manutenção das tabelas de logs e auditoria',
            'estatisticas'  => $estatisticas,
        ]);
    }

    /**
     * Executa a limpeza dos logs antigos.
     */
    public function limpar(): void
    {
        $this->exigirPermissao('posts_index', '/admin/dashboard');

        $service = new LimpezaLogsService();
        $resultado = $service->executar();

        $total = $resultado['logs'] + $resultado['auditoria'];

        if ($total > 0) {
            $this->mensagem->sucesso(
                "Limpeza concluída! Removidos {$resultado['logs']} logs de atividade e {$resultado['auditoria']} registros de auditoria."
            )->flash();
        } else {
            $this->mensagem->aviso('Nenhum registro antigo encontrado para limpeza.')->flash();
        }

        Helpers::redirecionar('/admin/limpeza-logs');
    }
}
