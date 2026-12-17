<?php

namespace App\Controllers\Admin;

use App\Core\Helpers;
use App\Models\PostModel;
use App\Models\PostTagModel;
use App\Models\TagModel;
use App\Requests\PostTagRequest;

class PostTagController extends AdminController
{
    /**
     * Lista as tags vinculadas aos posts.
     *
     * @return void
     */
    public function index(): void
    {
        $this->exigirPermissao('post_tags_index', '/admin/dashboard');

        echo $this->template->renderizar('post_tags/index.html', [
            'titulo'    => 'Vinculação de Tags aos Posts',
            'subtitulo' => 'Gerencie quais tags estão associadas a cada post',
            'postTags'  => (new PostTagModel())->buscarTodasComRelacoes(),
        ]);
    }

    /**
     * Exibe o formulário para vincular uma tag a um post.
     *
     * @return void
     */
    public function cadastrar(): void
    {
        $this->exigirPermissao('post_tags_cadastrar', '/admin/post-tags');

        echo $this->template->renderizar('post_tags/formulario.html', [
            'titulo'    => 'Nova Vinculação de Tag',
            'subtitulo' => 'Associe uma tag a um post',
            'posts'     => (new PostModel())->buscarTodosPosts(),
            'tags'      => (new TagModel())->buscar()->resultado(true) ?? [],
        ]);
    }

    /**
     * Armazena uma nova vinculação post-tag.
     *
     * @return void
     */
    public function armazenar(PostTagRequest $request): void
    {
        $this->exigirPermissao('post_tags_armazenar', '/admin/post-tags');

        $dados = $request->validados();
        $postId = (int) $dados['post_id'];
        $tagId = (int) $dados['tag_id'];

        $model = new PostTagModel();

        // Evita duplicidade (post_id, tag_id)
        if ($model->buscar("post_id = :post_id AND tag_id = :tag_id", "post_id={$postId}&tag_id={$tagId}")->total() > 0) {
            $this->mensagem->erro('Essa tag já está vinculada a este post.')->flash();
            Helpers::redirecionar('/admin/post-tag/cadastrar');
            return;
        }

        $vinculo = new PostTagModel();
        $vinculo->post_id = $postId;
        $vinculo->tag_id = $tagId;

        if ($vinculo->salvar()) {
            $this->mensagem->sucesso('Tag vinculada ao post com sucesso.')->flash();
            Helpers::redirecionar('/admin/post-tags');
            return;
        }

        $this->mensagem->erro('Erro ao vincular a tag ao post.')->flash();
        Helpers::redirecionar('/admin/post-tag/cadastrar');
    }

    /**
     * Exibe o formulário de edição de uma vinculação post-tag.
     *
     * @param int $id
     * @return void
     */
    public function editar(int $id): void
    {
        $this->exigirPermissao('post_tags_editar', '/admin/post-tags');

        $vinculo = (new PostTagModel())->buscarPorId($id);

        if (!$vinculo) {
            $this->mensagem->erro('Vinculação não encontrada.')->flash();
            Helpers::redirecionar('/admin/post-tags');
            return;
        }

        echo $this->template->renderizar('post_tags/formulario.html', [
            'titulo'    => 'Editar Vinculação de Tag',
            'subtitulo' => 'Atualize a associação entre post e tag',
            'vinculo'   => $vinculo,
            'posts'     => (new PostModel())->buscarTodosPosts(),
            'tags'      => (new TagModel())->buscar()->resultado(true) ?? [],
        ]);
    }

    /**
     * Atualiza uma vinculação post-tag existente.
     *
     * @param int $id
     * @return void
     */
    public function atualizar(int $id, PostTagRequest $request): void
    {
        $this->exigirPermissao('post_tags_atualizar', '/admin/post-tags');

        $model = new PostTagModel();
        $vinculo = $model->buscarPorId($id);

        if (!$vinculo) {
            $this->mensagem->erro('Vinculação não encontrada.')->flash();
            Helpers::redirecionar('/admin/post-tags');
            return;
        }

        $dados = $request->validados();
        $postId = (int) $dados['post_id'];
        $tagId = (int) $dados['tag_id'];

        // Evita duplicidade (post_id, tag_id) excluindo o próprio registro
        $duplicado = $model->buscar(
            "post_id = :post_id AND tag_id = :tag_id AND id != :id",
            "post_id={$postId}&tag_id={$tagId}&id={$id}"
        )->total() > 0;

        if ($duplicado) {
            $this->mensagem->erro('Essa tag já está vinculada a este post.')->flash();
            Helpers::redirecionar('/admin/post-tag/editar/' . $id);
            return;
        }

        $vinculo->id = $id;
        $vinculo->post_id = $postId;
        $vinculo->tag_id = $tagId;

        if ($vinculo->salvar()) {
            $this->mensagem->sucesso('Vinculação atualizada com sucesso.')->flash();
        } else {
            $this->mensagem->erro('Erro ao atualizar a vinculação.')->flash();
        }

        Helpers::redirecionar('/admin/post-tags');
    }

    /**
     * Exibe os detalhes de uma vinculação post-tag.
     *
     * @param int $id
     * @return void
     */
    public function detalhes(int $id): void
    {
        $this->exigirPermissao('post_tags_detalhes', '/admin/post-tags');

        $vinculo = (new PostTagModel())->buscarDetalhes($id);

        if (!$vinculo) {
            $this->mensagem->erro('Vinculação não encontrada.')->flash();
            Helpers::redirecionar('/admin/post-tags');
            return;
        }

        echo $this->template->renderizar('post_tags/detalhes.html', [
            'titulo'    => 'Detalhes da Vinculação',
            'subtitulo' => 'Informações da associação entre post e tag',
            'vinculo'   => $vinculo,
        ]);
    }

    /**
     * Exclui uma vinculação post-tag.
     *
     * @param int $id
     * @return void
     */
    public function deletar(int $id): void
    {
        $this->exigirPermissao('post_tags_deletar', '/admin/post-tags');

        $model = new PostTagModel();
        $vinculo = $model->buscarPorId($id);

        if (!$vinculo) {
            $this->mensagem->erro('Vinculação não encontrada.')->flash();
            Helpers::redirecionar('/admin/post-tags');
            return;
        }

        if ($vinculo->deletar()) {
            $this->mensagem->sucesso('Vinculação excluída com sucesso.')->flash();
        } else {
            $this->mensagem->erro('Erro ao excluir a vinculação.')->flash();
        }

        Helpers::redirecionar('/admin/post-tags');
    }
}