<?php

namespace App\Controllers\Admin;

use App\Core\Helpers;
use App\Models\AuditoriaModel;
use App\Models\UsuarioModel;

class AuditoriaController extends AdminController
{
    /**
     * Lista os usuários que possuem registros de auditoria.
     * O sistema de auditoria possui apenas as ações de exportar e imprimir.
     *
     * @return void
     */
    public function index(): void
    {
        $this->exigirPermissao('auditoria_index', '/admin/dashboard');

        $usuarios = (new AuditoriaModel())->buscarUsuariosComAuditoria();

        echo $this->template->renderizar('auditoria/index.html', [
            'titulo'    => 'Auditoria',
            'subtitulo' => 'Ações dos usuários no sistema',
            'usuarios'  => $usuarios,
        ]);
    }

    /**
     * Exibe a timeline das ações de um usuário específico.
     *
     * @param int $id
     * @return void
     */
    public function usuario(int $id): void
    {
        $this->exigirPermissao('auditoria_detalhes', '/admin/auditoria');

        $model    = new AuditoriaModel();
        $usuario  = (new UsuarioModel())->buscarPorId($id);

        if (!$usuario) {
            $this->mensagem->erro('Usuário não encontrado.')->flash();
            Helpers::redirecionar('/admin/auditoria');
            return;
        }

        $timeline   = $model->timelinePorUsuario($id);
        $totalAcoes = array_sum(array_map('count', $timeline));

        // Enriquece cada ação com uma descrição legível
        foreach ($timeline as $dia => $acoes) {
            foreach ($acoes as $acao) {
                $acao->descricao = $model->descrever($acao);
            }
            $timeline[$dia] = $acoes;
        }

        echo $this->template->renderizar('auditoria/usuario.html', [
            'titulo'     => 'Auditoria do Usuário',
            'subtitulo'  => $usuario->nome,
            'usuario'    => $usuario,
            'timeline'   => $timeline,
            'totalAcoes' => $totalAcoes,
        ]);
    }

    /**
     * Exporta registros de auditoria em formato CSV.
     * Suporta exportação de 1, vários ou todos os usuários.
     *
     * @return void
     */
    public function exportar(): void
    {
        $this->exigirPermissao('auditoria_index', '/admin/auditoria');

        // Usuários selecionados via ?usuario_id[]=1&usuario_id[]=2 (exportar selecionados)
        $usuarioIds = array_filter(array_map('intval', (array) ($_GET['usuario_id'] ?? [])));
        $usuarioIds = $usuarioIds ?: null;

        $model = new AuditoriaModel();
        $acoes = $model->buscarTodasParaExportar($usuarioIds);

        $sufixo = $usuarioIds ? '-selecionados-' . count($acoes) : '';

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="auditoria-' . date('Y-m-d-His') . $sufixo . '.csv"');
        header('Pragma: no-cache');

        $saida = fopen('php://output', 'w');

        fputs($saida, "\xEF\xBB\xBF"); // BOM para o Excel ler UTF-8
        fputcsv($saida, ['ID', 'Usuário', 'Data', 'IP', 'Evento', 'Tabela', 'Registro ID', 'Descrição'], ',', '"', '');

        foreach ($acoes as $acao) {
            fputcsv($saida, [
                $acao->id,
                $acao->usuario_nome ?? 'Usuário removido',
                $acao->cadastrado_em,
                $acao->ip ?? '',
                $acao->evento,
                $acao->tabela,
                $acao->registro_id,
                $model->descrever($acao),
            ], ',', '"', '');
        }

        fclose($saida);
        exit;
    }
}