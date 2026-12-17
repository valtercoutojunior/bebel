<?php

namespace App\Controllers\Admin;

use App\Core\Auditoria;
use App\Core\Helpers;
use App\Models\CategoriaModel;
use App\Requests\CategoriaRequest;

class CategoriaController extends AdminController
{
    /**
     * Lista as categorias não deletadas.
     *
     * @return void
     */
    public function index(): void
    {
        $this->exigirPermissao('categorias_index', '/admin/dashboard');

        $categorias = (new CategoriaModel())->buscarOrdenadas();

        echo $this->template->renderizar('categorias/index.html', [
            'titulo'     => 'Categorias',
            'subtitulo'  => 'Gerencie as categorias do blog',
            'categorias' => $categorias,
        ]);
    }

    /**
     * Exibe o formulário de cadastro.
     *
     * @return void
     */
    public function cadastrar(): void
    {
        $this->exigirPermissao('categorias_cadastrar', '/admin/categorias');

        echo $this->template->renderizar('categorias/formulario.html', [
            'titulo'    => 'Nova Categoria',
            'subtitulo' => 'Cadastre uma nova categoria para o blog',
        ]);
    }

    /**
     * Processa o cadastro de uma categoria.
     *
     * @return void
     */
    public function armazenar(CategoriaRequest $request): void
    {
        $this->exigirPermissao('categorias_cadastrar', '/admin/categorias');

        $dados = $request->validados();
        $categoria = (new CategoriaModel())->fill($dados);

        if ($categoria->salvar()) {
            Auditoria::criar('categorias', (int) $categoria->id, [
                'nome'   => $categoria->nome,
                'status' => $categoria->status,
            ]);
            $this->mensagem->sucesso('Categoria criada com sucesso.')->flash();
            Helpers::redirecionar('/admin/categorias');
            return;
        }

        $this->mensagem->erro('Erro ao criar categoria.')->flash();
        Helpers::redirecionar('/admin/categoria/cadastrar');
    }

    /**
     * Exibe o formulário de edição.
     *
     * @param int $id
     * @return void
     */
    public function editar(int $id): void
    {
        $this->exigirPermissao('categorias_editar', '/admin/categorias');

        $categoria = (new CategoriaModel())->buscarPorId($id);

        if (!$categoria) {
            $this->mensagem->erro('Categoria não encontrada.')->flash();
            Helpers::redirecionar('/admin/categorias');
            return;
        }

        echo $this->template->renderizar('categorias/formulario.html', [
            'titulo'    => 'Editar Categoria',
            'subtitulo' => 'Atualize os dados da categoria',
            'categoria' => $categoria,
        ]);
    }

    /**
     * Processa a atualização de uma categoria.
     *
     * @param int $id
     * @return void
     */
    public function atualizar(int $id, CategoriaRequest $request): void
    {
        $this->exigirPermissao('categorias_editar', '/admin/categorias');

        $model     = new CategoriaModel();
        $categoria = $model->buscarPorId($id);

        if (!$categoria) {
            $this->mensagem->erro('Categoria não encontrada.')->flash();
            Helpers::redirecionar('/admin/categorias');
            return;
        }
        $dados = $request->validados();
        $categoria->fill($dados);

        if ($categoria->salvar()) {
            Auditoria::atualizar('categorias', $id, [
                'nome'   => $categoria->nome,
                'status' => $categoria->status,
            ], [
                'nome'   => $dados['nome'],
                'status' => $dados['status'],
            ]);
            $this->mensagem->sucesso('Categoria atualizada com sucesso.')->flash();
            Helpers::redirecionar('/admin/categorias');
            return;
        }

        $this->mensagem->erro('Erro ao atualizar categoria.')->flash();
        Helpers::redirecionar('/admin/categoria/editar/' . $id);
    }

    /**
     * Exibe os detalhes de uma categoria.
     *
     * @param int $id
     * @return void
     */
    public function detalhes(int $id): void
    {
        $this->exigirPermissao('categorias_detalhes', '/admin/categorias');

        $categoria = (new CategoriaModel())->buscarPorId($id);

        if (!$categoria) {
            $this->mensagem->erro('Categoria não encontrada.')->flash();
            Helpers::redirecionar('/admin/categorias');
            return;
        }

        echo $this->template->renderizar('categorias/detalhes.html', [
            'titulo'    => 'Detalhes da Categoria',
            'subtitulo' => 'Informações da categoria selecionada',
            'categoria' => $categoria,
        ]);
    }

    /**
     * Move uma categoria para a lixeira (soft delete).
     *
     * @param int $id
     * @return void
     */
    public function deletar(int $id): void
    {
        $this->exigirPermissao('categorias_deletar', '/admin/categorias');

        $model = new CategoriaModel();

        if (!$model->buscarPorId($id)) {
            $this->mensagem->erro('Categoria não encontrada.')->flash();
            Helpers::redirecionar('/admin/categorias');
            return;
        }

        if ($model->moverParaLixeira($id)) {
            $categoriaDeletada = $model->buscar('id = :id', "id={$id}")->resultado();
            Auditoria::excluir('categorias', $id, [
                'nome' => $categoriaDeletada->nome ?? null,
            ]);
            $this->mensagem->sucesso('Categoria movida para a lixeira.')->flash();
        } else {
            $this->mensagem->erro('Erro ao excluir categoria.')->flash();
        }

        Helpers::redirecionar('/admin/categorias');
    }

    /**
     * Lista as categorias na lixeira.
     *
     * @return void
     */
    public function lixeira(): void
    {
        $this->exigirPermissao('categorias_deletar', '/admin/categorias');

        $categorias = (new CategoriaModel())->buscarDeletadas();

        echo $this->template->renderizar('categorias/lixeira.html', [
            'titulo'     => 'Lixeira de Categorias',
            'subtitulo'  => 'Categorias excluídas — restaure ou remova definitivamente',
            'categorias' => $categorias,
        ]);
    }

    /**
     * Restaura uma categoria da lixeira.
     *
     * @param int $id
     * @return void
     */
    public function restaurar(int $id): void
    {
        $this->exigirPermissao('categorias_deletar', '/admin/categorias');

        if ((new CategoriaModel())->restaurar($id)) {
            Auditoria::registrar('restore', 'categorias', $id);
            $this->mensagem->sucesso('Categoria restaurada com sucesso.')->flash();
        } else {
            $this->mensagem->erro('Erro ao restaurar categoria.')->flash();
        }

        Helpers::redirecionar('/admin/categoria/lixeira');
    }

    /**
     * Remove definitivamente uma categoria da lixeira.
     *
     * @param int $id
     * @return void
     */
    public function excluirPermanente(int $id): void
    {
        $this->exigirPermissao('categorias_deletar', '/admin/categorias');

        if ((new CategoriaModel())->excluirPermanente($id)) {
            Auditoria::excluir('categorias', $id, ['permanente' => true]);
            $this->mensagem->sucesso('Categoria excluída permanentemente.')->flash();
        } else {
            $this->mensagem->erro('Erro ao excluir categoria permanentemente.')->flash();
        }

        Helpers::redirecionar('/admin/categoria/lixeira');
    }
}
