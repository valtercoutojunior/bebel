<?php

namespace App\Controllers\Admin;

use App\Core\Auditoria;
use App\Core\Helpers;
use App\Models\TagModel;
use App\Requests\TagRequest;

/**
 * Controller das tags.
 *
 * Repare que não existe nenhuma query SQL aqui: apenas a API do model,
 * igual acontece no Laravel (o controller não conhece o banco).
 */
class TagController extends AdminController
{
    /**
     * lista todas a tags
     *
     * @return void
     */
    public function index(): void
    {
        //Verifica se o usuário tem permissão para listar tags
        $this->exigirPermissao('tags_index', '/admin/dashboard');

        //with('posts') carrega os posts de todas as tags em uma única consulta
        $tags = (new TagModel())->buscarComQuantidadeDePosts();

        echo $this->template->renderizar('tags/index.html', [
            'titulo'    => 'Tags do Blog' . env('APP_NAME', ''),
            'subtitulo' => 'Gerenciar tags do blog',
            'tags'      => $tags,
        ]);
    }

    /**
     * Função que apresenta o formulário para cadastrar uma nova tag
     *
     * @return void
     */
    public function cadastrar(): void
    {
        $this->exigirPermissao('tags_cadastrar', '/admin/tags');
        echo $this->template->renderizar('tags/formulario.html', [
            'titulo'    => 'Nova Tag',
            'subtitulo' => 'Nova tag do blog',
        ]);
    }

    /**
     * Função para armazenar uma nova tag
     *
     * @return void
     */
    public function armazenar(TagRequest $request): void
    {
        $this->exigirPermissao('tags_armazenar', '/admin/tags');

        $dados = $request->dados();

        //O model controla o que pode ser preenchido ($fillable) e gera o slug
        $tag = (new TagModel())->fill([
            'nome'      => trim($dados->nome ?? ''),
            'slug'      => trim($dados->slug ?? ''),
            'descricao' => trim($dados->descricao ?? ''),
        ]);

        if ($tag->save()) {

            Auditoria::criar('tags', (int) $tag->id, [
                'nome' => $tag->nome,
                'slug' => $tag->slug,
            ]);

            $this->mensagem->sucesso('Tag criada com sucesso.')->mensagemJS('top right')->flash();
            Helpers::redirecionar('/admin/tags');
            return;
        }

        $this->mensagem->erro('Erro ao criar tag.')->mensagemJS('top right')->flash();
        Helpers::redirecionar('/admin/tag/cadastrar');
    }

    public function editar(int $id): void
    {
        $this->exigirPermissao('tags_editar', '/admin/tags');

        $tag = (new TagModel())->find($id);

        if (!$tag) {
            $this->mensagem->erro('Tag não encontrada.')->flash();
            Helpers::redirecionar('/admin/tags');
            return;
        }

        echo $this->template->renderizar('tags/formulario.html', [
            'titulo'    => 'Editar Tag',
            'subtitulo' => 'Atualize os dados da tag',
            'tag'       => $tag,
        ]);
    }

    public function atualizar(int $id, TagRequest $request): void
    {
        //valida se o usuario tem permissão para atualizar
        $this->exigirPermissao('tags_atualizar', '/admin/tags');

        $tag = (new TagModel())->find($id);

        if (!$tag) {
            $this->mensagem->erro('Tag não encontrada.')->mensagemJS('top right')->flash();
            Helpers::redirecionar('/admin/tags');
            return;
        }

        $tagAnterior = [
            'nome'      => $tag->nome,
            'slug'      => $tag->slug,
            'descricao' => $tag->descricao,
        ];

        $dados = $request->dados();

        $tag->fill([
            'nome'      => trim($dados->nome ?? ''),
            'slug'      => trim($dados->slug ?? ''),
            'descricao' => trim($dados->descricao ?? ''),
        ]);

        if ($tag->save()) {
            Auditoria::atualizar('tags', $id, $tagAnterior, [
                'nome'      => $tag->nome,
                'slug'      => $tag->slug,
                'descricao' => $tag->descricao,
            ]);

            $this->mensagem->sucesso('Tag atualizada com sucesso.')->mensagemJS('top right')->flash();
            Helpers::redirecionar('/admin/tags');
            return;
        }

        $this->mensagem->erro('Erro ao atualizar tag.')->flash();
        Helpers::redirecionar('/admin/tag/editar/' . $id);
    }

    public function detalhes(int $id): void
    {
        $this->exigirPermissao('tags_detalhes', '/admin/tags');

        $tag = (new TagModel())->buscarComRelacoes($id);

        if (!$tag) {
            $this->mensagem->erro('Tag não encontrada.')->flash();
            Helpers::redirecionar('/admin/tags');
            return;
        }

        echo $this->template->renderizar('tags/detalhes.html', [
            'titulo'    => 'Detalhes da Tag',
            'subtitulo' => 'Informações da tag selecionada',
            'tag'       => $tag,
        ]);
    }

    public function deletar(int $id): void
    {
        $this->exigirPermissao('tags_deletar', '/admin/tags');

        $tag = (new TagModel())->find($id);

        if (!$tag) {
            $this->mensagem->erro('Tag nao encontrada.')->flash();
            Helpers::redirecionar('/admin/tags');
            return;
        }

        if ($tag->delete()) {
            Auditoria::excluir('tags', $id, [
                'nome'      => $tag->nome,
                'slug'      => $tag->slug,
                'descricao' => $tag->descricao,
            ]);
            $this->mensagem->sucesso('Tag excluida com sucesso.')->mensagemJS('top right')->flash();
        } else {
            $this->mensagem->erro('Erro ao excluir tag.')->mensagemJS('top right')->flash();
        }

        Helpers::redirecionar('/admin/tags');
    }
}
