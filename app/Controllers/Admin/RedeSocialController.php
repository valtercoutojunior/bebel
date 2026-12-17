<?php

namespace App\Controllers\Admin;

use App\Core\Auditoria;
use App\Core\Helpers;
use App\Models\RedeSocialModel;
use App\Requests\RedeSocialRequest;

/**
 * CRUD das redes sociais exibidas no cabeçalho e no rodapé do site.
 */
class RedeSocialController extends AdminController
{
    /**
     * Lista as redes sociais não deletadas.
     *
     * @return void
     */
    public function index(): void
    {
        $this->exigirPermissao('redes_sociais_index', '/admin/dashboard');

        echo $this->template->renderizar('redes_sociais/index.html', [
            'titulo'    => 'Redes Sociais',
            'subtitulo' => 'Gerencie os links das redes sociais exibidos no site',
            'redes'     => (new RedeSocialModel())->buscarOrdenadas(),
        ]);
    }

    /**
     * Exibe o formulário de cadastro.
     *
     * @return void
     */
    public function cadastrar(): void
    {
        $this->exigirPermissao('redes_sociais_cadastrar', '/admin/redes-sociais');

        echo $this->template->renderizar('redes_sociais/formulario.html', [
            'titulo'      => 'Nova Rede Social',
            'subtitulo'   => 'Adicione um link de rede social',
            'conhecidas'  => RedeSocialModel::REDES_CONHECIDAS,
            'proximaOrdem' => (new RedeSocialModel())->proximaOrdem(),
        ]);
    }

    /**
     * Processa o cadastro de uma rede social.
     *
     * @return void
     */
    public function armazenar(RedeSocialRequest $request): void
    {
        $this->exigirPermissao('redes_sociais_cadastrar', '/admin/redes-sociais');

        $dados = $request->validados();
        $rede  = (new RedeSocialModel())->fill($dados);

        if ($rede->salvar()) {
            Auditoria::criar('redes_sociais', (int) $rede->id, [
                'nome'   => $rede->nome,
                'url'    => $rede->url,
                'status' => $rede->status,
            ]);
            $this->mensagem->sucesso('Rede social criada com sucesso.')->flash();
            Helpers::redirecionar('/admin/redes-sociais');
            return;
        }

        $this->mensagem->erro('Erro ao criar rede social.')->flash();
        Helpers::redirecionar('/admin/rede-social/cadastrar');
    }

    /**
     * Exibe o formulário de edição.
     *
     * @param int $id
     * @return void
     */
    public function editar(int $id): void
    {
        $this->exigirPermissao('redes_sociais_editar', '/admin/redes-sociais');

        $rede = (new RedeSocialModel())->buscarPorId($id);

        if (!$rede) {
            $this->mensagem->erro('Rede social não encontrada.')->flash();
            Helpers::redirecionar('/admin/redes-sociais');
            return;
        }

        echo $this->template->renderizar('redes_sociais/formulario.html', [
            'titulo'     => 'Editar Rede Social',
            'subtitulo'  => 'Atualize os dados da rede social',
            'rede'       => $rede,
            'conhecidas' => RedeSocialModel::REDES_CONHECIDAS,
        ]);
    }

    /**
     * Processa a atualização de uma rede social.
     *
     * @param int $id
     * @return void
     */
    public function atualizar(int $id, RedeSocialRequest $request): void
    {
        $this->exigirPermissao('redes_sociais_editar', '/admin/redes-sociais');

        $rede = (new RedeSocialModel())->buscarPorId($id);

        if (!$rede) {
            $this->mensagem->erro('Rede social não encontrada.')->flash();
            Helpers::redirecionar('/admin/redes-sociais');
            return;
        }

        $dados = $request->validados();
        $antes = ['nome' => $rede->nome, 'url' => $rede->url, 'status' => $rede->status];

        $rede->fill($dados);

        if ($rede->salvar()) {
            Auditoria::atualizar('redes_sociais', $id, $antes, [
                'nome'   => $rede->nome,
                'url'    => $rede->url,
                'status' => $rede->status,
            ]);
            $this->mensagem->sucesso('Rede social atualizada com sucesso.')->flash();
            Helpers::redirecionar('/admin/redes-sociais');
            return;
        }

        $this->mensagem->erro('Erro ao atualizar rede social.')->flash();
        Helpers::redirecionar('/admin/rede-social/editar/' . $id);
    }

    /**
     * Exibe os detalhes de uma rede social.
     *
     * @param int $id
     * @return void
     */
    public function detalhes(int $id): void
    {
        $this->exigirPermissao('redes_sociais_detalhes', '/admin/redes-sociais');

        $rede = (new RedeSocialModel())->buscarPorId($id);

        if (!$rede) {
            $this->mensagem->erro('Rede social não encontrada.')->flash();
            Helpers::redirecionar('/admin/redes-sociais');
            return;
        }

        echo $this->template->renderizar('redes_sociais/detalhes.html', [
            'titulo'    => 'Detalhes da Rede Social',
            'subtitulo' => 'Informações do link cadastrado',
            'rede'      => $rede,
        ]);
    }

    /**
     * Move uma rede social para a lixeira (soft delete).
     *
     * @param int $id
     * @return void
     */
    public function deletar(int $id): void
    {
        $this->exigirPermissao('redes_sociais_deletar', '/admin/redes-sociais');

        $redeModel = new RedeSocialModel();

        if (!$redeModel->buscarPorId($id)) {
            $this->mensagem->erro('Rede social não encontrada.')->flash();
            Helpers::redirecionar('/admin/redes-sociais');
            return;
        }

        if ($redeModel->moverParaLixeira($id)) {
            Auditoria::excluir('redes_sociais', $id, ['permanente' => false]);
            $this->mensagem->sucesso('Rede social movida para a lixeira.')->flash();
        } else {
            $this->mensagem->erro('Erro ao excluir rede social.')->flash();
        }

        Helpers::redirecionar('/admin/redes-sociais');
    }

    /**
     * Lista as redes sociais na lixeira.
     *
     * @return void
     */
    public function lixeira(): void
    {
        $this->exigirPermissao('redes_sociais_deletar', '/admin/redes-sociais');

        echo $this->template->renderizar('redes_sociais/lixeira.html', [
            'titulo'    => 'Lixeira de Redes Sociais',
            'subtitulo' => 'Redes sociais excluídas — restaure ou remova definitivamente',
            'redes'     => (new RedeSocialModel())->buscarDeletadas(),
        ]);
    }

    /**
     * Restaura uma rede social da lixeira.
     *
     * @param int $id
     * @return void
     */
    public function restaurar(int $id): void
    {
        $this->exigirPermissao('redes_sociais_deletar', '/admin/redes-sociais');

        if ((new RedeSocialModel())->restaurar($id)) {
            Auditoria::registrar('restore', 'redes_sociais', $id);
            $this->mensagem->sucesso('Rede social restaurada com sucesso.')->flash();
        } else {
            $this->mensagem->erro('Erro ao restaurar rede social.')->flash();
        }

        Helpers::redirecionar('/admin/rede-social/lixeira');
    }

    /**
     * Remove definitivamente uma rede social da lixeira.
     *
     * @param int $id
     * @return void
     */
    public function excluirPermanente(int $id): void
    {
        $this->exigirPermissao('redes_sociais_deletar', '/admin/redes-sociais');

        if ((new RedeSocialModel())->excluirPermanente($id)) {
            Auditoria::excluir('redes_sociais', $id, ['permanente' => true]);
            $this->mensagem->sucesso('Rede social excluída permanentemente.')->flash();
        } else {
            $this->mensagem->erro('Erro ao excluir rede social permanentemente.')->flash();
        }

        Helpers::redirecionar('/admin/rede-social/lixeira');
    }

    /**
     * Move uma rede social uma posição para cima.
     *
     * @param int $id
     * @return void
     */
    public function moverParaCima(int $id): void
    {
        $this->exigirPermissao('redes_sociais_editar', '/admin/redes-sociais');

        (new RedeSocialModel())->moverParaCima($id);

        Helpers::redirecionar('/admin/redes-sociais');
    }

    /**
     * Move uma rede social uma posição para baixo.
     *
     * @param int $id
     * @return void
     */
    public function moverParaBaixo(int $id): void
    {
        $this->exigirPermissao('redes_sociais_editar', '/admin/redes-sociais');

        (new RedeSocialModel())->moverParaBaixo($id);

        Helpers::redirecionar('/admin/redes-sociais');
    }
}
