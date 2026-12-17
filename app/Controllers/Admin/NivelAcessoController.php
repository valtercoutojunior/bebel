<?php

namespace App\Controllers\Admin;

use App\Core\Auditoria;
use App\Core\Helpers;
use App\Models\NivelAcessoModel;

class NivelAcessoController extends AdminController
{
    public function index(): void
    {
        $this->exigirPermissao('niveis_acesso_index', '/admin/dashboard');

        $niveisAcesso = NivelAcessoModel::ordenados()->get();

        echo $this->template->renderizar('niveis_acesso/index.html', [
            'titulo'            => 'Níveis de Acesso do Painel Admin',
            'subtitulo'         => 'Subtítulo do Painel Admin',
            'niveis_acesso'     => $niveisAcesso
        ]);
    }


    /**
     * Lista as permissões do nivel de acesso
     *
     * @param integer $id
     * @return void
     */
    public function permissoes(int $id): void
    {
        $this->exigirPermissao('niveis_acesso_permissoes_index', '/admin/niveis-acesso');

        $nivelAcesso = (new NivelAcessoModel())->find($id);

        if (!$nivelAcesso) {
            $this->mensagem->erro('Nível não encontrado.')->mensagemJS('top center')->flash();
            Helpers::redirecionar('/admin/niveis-acesso');
            return;
        }

        echo $this->template->renderizar('niveis_acesso/permissoes.html', [
            'titulo'            => 'Permissões do Nível de Acesso',
            'subtitulo'         => 'Aqui estão as permissões do nível de acesso.',
            'nivel'             => $nivelAcesso,
            'permissoes_grupos' => $nivelAcesso->permissoesPorModulo(),
        ]);
    }

    public function cadastrar(): void
    {
        $this->exigirPermissao('niveis_acesso_cadastrar', '/admin/niveis-acesso');

        echo $this->template->renderizar('niveis_acesso/formulario.html', [
            'titulo'    => 'Novo Nível de Acesso',
            'subtitulo' => 'Cadastre um novo nível de acesso',
        ]);
    }


    public function armazenar(): void
    {
        $this->exigirPermissao('niveis_acesso_armazenar', '/admin/niveis-acesso');

        $dados = filter_input_array(INPUT_POST, FILTER_UNSAFE_RAW);
        if (empty($dados)) {
            Helpers::redirecionar('/admin/niveis-acesso/cadastrar');
            return;
        }

        $nome = trim($dados['nome'] ?? '');
        if (empty($nome)) {
            $this->mensagem->erro('O nome do nível é obrigatório.')->flash();
            Helpers::redirecionar('/admin/niveis-acesso/cadastrar');
            return;
        }

        $nivel = (new NivelAcessoModel())->fill($dados);

        $success = $nivel->salvar();
        if ($success) {
            Auditoria::criar('niveis_acesso', (int) $nivel->id, [
                'nome'        => $nivel->nome,
                'slug'        => $nivel->slug,
                'descricao'   => $nivel->descricao ?? null,
                'status'      => $nivel->status ?? null,
            ]);
            $this->mensagem->sucesso('Nível criado com sucesso.')->flash();
        } else {
            $this->mensagem->erro('Erro ao criar nível.')->flash();
        }

        Helpers::redirecionar('/admin/niveis-acesso');
    }


    public function editar(int $id): void
    {
        $this->exigirPermissao('niveis_acesso_editar', '/admin/niveis-acesso');

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->atualizar($id);
            return;
        }

        $model = new NivelAcessoModel();
        $nivel = $model->buscarPorId($id);

        if (!$nivel) {
            $this->mensagem->erro('Nível não encontrado.')->flash();
            Helpers::redirecionar('/admin/niveis-acesso');
            return;
        }

        echo $this->template->renderizar('niveis_acesso/formulario.html', ['nivel' => $nivel]);
    }

    public function atualizar(int $id): void
    {
        $this->exigirPermissao('niveis_acesso_atualizar', '/admin/niveis-acesso');

        $dados = filter_input_array(INPUT_POST, FILTER_UNSAFE_RAW);
        $nome = trim($dados['nome'] ?? '');
        if (empty($nome)) {
            $this->mensagem->erro('O nome do nível é obrigatório.')->flash();
            Helpers::redirecionar('/admin/niveis-acesso/editar/' . $id);
            return;
        }

        $nivelAnterior = (new NivelAcessoModel())->buscarPorId($id);
        $nivel = (new NivelAcessoModel())->buscarPorId($id);

        if (!$nivel) {
            $this->mensagem->erro('Nível não encontrado.')->flash();
            Helpers::redirecionar('/admin/niveis-acesso');
            return;
        }

        $nivel->fill($dados);

        $success = $nivel->salvar();
        if ($success) {
            Auditoria::atualizar('niveis_acesso', $id, [
                'nome'      => $nivelAnterior->nome ?? null,
                'slug'      => $nivelAnterior->slug ?? null,
                'descricao' => $nivelAnterior->descricao ?? null,
                'status'    => $nivelAnterior->status ?? null,
            ], [
                'nome'      => $nivel->nome,
                'slug'      => $nivel->slug,
                'descricao' => $nivel->descricao ?? null,
                'status'    => $nivel->status ?? null,
            ]);
            $this->mensagem->sucesso('Nível atualizado com sucesso.')->flash();
        } else {
            $this->mensagem->erro('Erro ao atualizar nível.')->flash();
        }

        Helpers::redirecionar('/admin/niveis-acesso');
    }

    public function detalhes(int $id): void
    {
        $this->exigirPermissao('niveis_acesso_detalhes', '/admin/niveis-acesso');

        $model = new NivelAcessoModel();
        $nivel = $model->buscarPorId($id);

        if (!$nivel) {
            $this->mensagem->erro('Nível não encontrado.')->flash();
            Helpers::redirecionar('/admin/niveis-acesso');
            return;
        }

        $grupos = $nivel->permissoesPorModulo();
        $totalPermissoes = array_sum(array_map('count', $grupos));

        echo $this->template->renderizar('niveis_acesso/detalhes.html', [
            'titulo'            => 'Detalhes do Nível de Acesso',
            'subtitulo'         => 'Informações do nível de acesso selecionado',
            'nivel'             => $nivel,
            'permissoes_grupos' => $grupos,
            'total_permissoes'  => $totalPermissoes,
        ]);
    }

    public function atualizarPermissoes(int $id): void
    {
        $this->exigirPermissao('niveis_acesso_atualizar_permissoes', '/admin/niveis-acesso');

        $model = new NivelAcessoModel();
        $nivel = $model->buscarPorId($id);
        if (!$nivel) {
            $this->mensagem->erro('Nível não encontrado.')->flash();
            Helpers::redirecionar('/admin/niveis-acesso');
            return;
        }

        $dados = filter_input_array(INPUT_POST, FILTER_UNSAFE_RAW);
        $permissaoIds = $dados['permissoes'] ?? [];
        $success = $nivel->sincronizarPermissoes(is_array($permissaoIds) ? $permissaoIds : []);

        if ($success) {
            Auditoria::registrar('update', 'niveis_acesso_permissoes', $id, null, [
                'permissao_ids' => array_map('intval', is_array($permissaoIds) ? $permissaoIds : []),
            ]);
            $this->mensagem->sucesso('Permissões atualizadas com sucesso.')->flash();
        } else {
            $this->mensagem->erro('Erro ao atualizar permissões.')->flash();
        }

        Helpers::redirecionar('/admin/niveis-acesso/permissoes/' . $id);
    }

    public function deletar(int $id): void
    {
        $this->exigirPermissao('niveis_acesso_deletar', '/admin/niveis-acesso');

        $nivelAcesso = NivelAcessoModel::find($id);

        if (!$nivelAcesso) {
            $this->mensagem->erro('Nível não encontrado.')->mensagemJS('top center')->flash();
            Helpers::redirecionar('/admin/niveis-acesso');
            return;
        }


        //Verifica a quantidade de relações do nível de acesso com usuários e permissões
        $totalUsuarios = $this->contarVinculosUsuarios($id);
        $totalPermissoes = $nivelAcesso->permissoes()->contar();

        if ($totalUsuarios > 0 || $totalPermissoes > 0) {
            $detalhe = $totalUsuarios > 0 ? "{$totalUsuarios} usuário(s) vinculado(s)" : "{$totalPermissoes} permissão(ões) vinculada(s)";
            $this->mensagem->erro("Não é possível excluir: há {$detalhe} a este nível. Remova os vínculos antes.")->mensagemJS('top center')->flash();
            Helpers::redirecionar('/admin/niveis-acesso');
            return;
        }


        if ($nivelAcesso->deletar()) {
            Auditoria::excluir('niveis_acesso', $id, [
                'nome'      => $nivelAcesso->nome,
                'slug'      => $nivelAcesso->slug,
                'descricao' => $nivelAcesso->descricao ?? null,
            ]);
            $this->mensagem->sucesso('Nível excluído com sucesso.')->mensagemJS('top center')->flash();
        } else {
            $this->mensagem->erro('Erro ao excluir nível.')->mensagemJS('top center')->flash();
        }

        Helpers::redirecionar('/admin/niveis-acesso');
    }

    private function contarVinculosUsuarios(int $nivelAcessoId): int
    {
        $db = \App\Database\Conexao::getInstancia();
        $stmt = $db->prepare('SELECT COUNT(*) AS total FROM usuario_niveis WHERE nivel_id = :nivel_id');
        $stmt->execute(['nivel_id' => $nivelAcessoId]);
        return (int) ($stmt->fetch()->total ?? 0);
    }
}
