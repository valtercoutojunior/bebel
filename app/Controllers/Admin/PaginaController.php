<?php

namespace App\Controllers\Admin;

use App\Core\Auditoria;
use App\Core\Helpers;
use App\Models\PaginaModel;
use App\Requests\PaginaRequest;

/**
 * CRUD das páginas institucionais do site (Sobre, Contato, Termos de
 * Uso, Política de Privacidade, etc.).
 *
 * O conteúdo cadastrado aqui é exibido nas páginas públicas do site.
 */
class PaginaController extends AdminController
{
    /**
     * Lista as páginas não deletadas.
     *
     * @return void
     */
    public function index(): void
    {
        $this->exigirPermissao('paginas_index', '/admin/dashboard');

        echo $this->template->renderizar('paginas/index.html', [
            'titulo'    => 'Páginas',
            'subtitulo' => 'Gerencie os conteúdos institucionais do site',
            'paginas'   => (new PaginaModel())->buscarOrdenadas(),
            'templates' => PaginaModel::TEMPLATES,
        ]);
    }

    /**
     * Exibe o formulário de cadastro.
     *
     * @return void
     */
    public function cadastrar(): void
    {
        $this->exigirPermissao('paginas_cadastrar', '/admin/paginas');

        echo $this->template->renderizar('paginas/formulario.html', [
            'titulo'    => 'Nova Página',
            'subtitulo' => 'Cadastre um novo conteúdo institucional',
            'templates' => PaginaModel::TEMPLATES,
            'proximaOrdem' => $this->proximaOrdem(),
        ]);
    }

    /**
     * Processa o cadastro de uma página.
     *
     * @return void
     */
    public function armazenar(PaginaRequest $request): void
    {
        $this->exigirPermissao('paginas_cadastrar', '/admin/paginas');

        $dados  = $request->validados();
        $pagina = (new PaginaModel())->fill($dados);

        if ($pagina->salvar()) {
            Auditoria::criar('paginas', (int) $pagina->id, [
                'titulo' => $pagina->titulo,
                'slug'   => $pagina->slug,
                'status' => $pagina->status,
            ]);
            $this->mensagem->sucesso('Página criada com sucesso.')->flash();
            Helpers::redirecionar('/admin/paginas');
            return;
        }

        $this->mensagem->erro('Erro ao criar página.')->flash();
        Helpers::redirecionar('/admin/pagina/cadastrar');
    }

    /**
     * Exibe o formulário de edição.
     *
     * @param int $id
     * @return void
     */
    public function editar(int $id): void
    {
        $this->exigirPermissao('paginas_editar', '/admin/paginas');

        $pagina = (new PaginaModel())->buscarPorId($id);

        if (!$pagina) {
            $this->mensagem->erro('Página não encontrada.')->flash();
            Helpers::redirecionar('/admin/paginas');
            return;
        }

        echo $this->template->renderizar('paginas/formulario.html', [
            'titulo'    => 'Editar Página',
            'subtitulo' => 'Atualize o conteúdo da página',
            'pagina'    => $pagina,
            'templates' => PaginaModel::TEMPLATES,
        ]);
    }

    /**
     * Processa a atualização de uma página.
     *
     * @param int $id
     * @return void
     */
    public function atualizar(int $id, PaginaRequest $request): void
    {
        $this->exigirPermissao('paginas_editar', '/admin/paginas');

        $pagina = (new PaginaModel())->buscarPorId($id);

        if (!$pagina) {
            $this->mensagem->erro('Página não encontrada.')->flash();
            Helpers::redirecionar('/admin/paginas');
            return;
        }

        $dados = $request->validados();
        $antes = ['titulo' => $pagina->titulo, 'slug' => $pagina->slug, 'status' => $pagina->status];

        $pagina->fill($dados);

        if ($pagina->salvar()) {
            Auditoria::atualizar('paginas', $id, $antes, [
                'titulo' => $pagina->titulo,
                'slug'   => $pagina->slug,
                'status' => $pagina->status,
            ]);
            $this->mensagem->sucesso('Página atualizada com sucesso.')->flash();
            Helpers::redirecionar('/admin/paginas');
            return;
        }

        $this->mensagem->erro('Erro ao atualizar página.')->flash();
        Helpers::redirecionar('/admin/pagina/editar/' . $id);
    }

    /**
     * Exibe os detalhes (prévia) de uma página.
     *
     * @param int $id
     * @return void
     */
    public function detalhes(int $id): void
    {
        $this->exigirPermissao('paginas_detalhes', '/admin/paginas');

        $pagina = (new PaginaModel())->buscarPorId($id);

        if (!$pagina) {
            $this->mensagem->erro('Página não encontrada.')->flash();
            Helpers::redirecionar('/admin/paginas');
            return;
        }

        echo $this->template->renderizar('paginas/detalhes.html', [
            'titulo'    => 'Detalhes da Página',
            'subtitulo' => 'Conteúdo publicado no site',
            'pagina'    => $pagina,
            'templates' => PaginaModel::TEMPLATES,
        ]);
    }

    /**
     * Move uma página para a lixeira (soft delete).
     *
     * @param int $id
     * @return void
     */
    public function deletar(int $id): void
    {
        $this->exigirPermissao('paginas_deletar', '/admin/paginas');

        $paginaModel = new PaginaModel();

        if (!$paginaModel->buscarPorId($id)) {
            $this->mensagem->erro('Página não encontrada.')->flash();
            Helpers::redirecionar('/admin/paginas');
            return;
        }

        if ($paginaModel->moverParaLixeira($id)) {
            Auditoria::excluir('paginas', $id, ['permanente' => false]);
            $this->mensagem->sucesso('Página movida para a lixeira.')->flash();
        } else {
            $this->mensagem->erro('Erro ao excluir página.')->flash();
        }

        Helpers::redirecionar('/admin/paginas');
    }

    /**
     * Lista as páginas na lixeira.
     *
     * @return void
     */
    public function lixeira(): void
    {
        $this->exigirPermissao('paginas_deletar', '/admin/paginas');

        echo $this->template->renderizar('paginas/lixeira.html', [
            'titulo'    => 'Lixeira de Páginas',
            'subtitulo' => 'Páginas excluídas — restaure ou remova definitivamente',
            'paginas'   => (new PaginaModel())->buscarDeletadas(),
        ]);
    }

    /**
     * Restaura uma página da lixeira.
     *
     * @param int $id
     * @return void
     */
    public function restaurar(int $id): void
    {
        $this->exigirPermissao('paginas_deletar', '/admin/paginas');

        if ((new PaginaModel())->restaurar($id)) {
            Auditoria::registrar('restore', 'paginas', $id);
            $this->mensagem->sucesso('Página restaurada com sucesso.')->flash();
        } else {
            $this->mensagem->erro('Erro ao restaurar página.')->flash();
        }

        Helpers::redirecionar('/admin/pagina/lixeira');
    }

    /**
     * Remove definitivamente uma página da lixeira.
     *
     * @param int $id
     * @return void
     */
    public function excluirPermanente(int $id): void
    {
        $this->exigirPermissao('paginas_deletar', '/admin/paginas');

        if ((new PaginaModel())->excluirPermanente($id)) {
            Auditoria::excluir('paginas', $id, ['permanente' => true]);
            $this->mensagem->sucesso('Página excluída permanentemente.')->flash();
        } else {
            $this->mensagem->erro('Erro ao excluir página permanentemente.')->flash();
        }

        Helpers::redirecionar('/admin/pagina/lixeira');
    }

    /**
     * Retorna a próxima ordem livre para uma nova página.
     */
    private function proximaOrdem(): int
    {
        $paginas = (new PaginaModel())->buscarOrdenadas();

        if (empty($paginas)) {
            return 1;
        }

        $ultima = end($paginas);

        return ((int) $ultima->ordem) + 1;
    }
}
