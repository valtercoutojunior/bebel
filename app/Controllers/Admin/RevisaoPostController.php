<?php

namespace App\Controllers\Admin;

use App\Core\Helpers;
use App\Core\Request;
use App\Models\HistoricoPostModel;
use App\Models\PostModel;
use App\Models\PostRevisaoModel;
use App\Models\PostStatusModel;
use App\Services\FluxoEditorialService;
use App\Suporte\Ator;
use App\Suporte\FiltroListagem;

/**
 * Fila editorial do painel administrativo.
 *
 * Reúne duas filas:
 *  - posts aguardando aprovação (`pendente` / `em-revisao`);
 *  - revisões de conteúdo de posts já publicados.
 *
 * Todas as decisões são delegate ao FluxoEditorialService, que valida
 * permissões, segregação de funções e grava histórico + auditoria.
 */
class RevisaoPostController extends AdminController
{
    /**
     * Listagem da fila editorial.
     */
    public function index(): void
    {
        $this->exigirPermissao('posts_revisar', '/admin/posts');

        $postModel = new PostModel();
        $filtros   = FiltroListagem::daRequisicao();
        $pagina    = FiltroListagem::pagina();
        $porPagina = FiltroListagem::porPagina(10);

        $rota = '/admin/revisoes';

        $paginador = $postModel->paginarFilaEditorial($filtros, $porPagina, $pagina);

        if ($paginador->total() > 0 && $paginador->currentPage() > $paginador->lastPage()) {
            Helpers::redirecionar(FiltroListagem::url($rota, $filtros, $paginador->lastPage()));
            return;
        }

        echo $this->template->renderizar('revisoes/index.html', [
            'titulo'         => 'Fila Editorial',
            'subtitulo'      => 'Posts aguardando aprovação e revisões de conteúdo',
            'posts'          => $paginador->items(),
            'paginador'      => $paginador,
            'filtros'        => $filtros,
            'rota'           => $rota,
            'queryPaginacao' => FiltroListagem::query($filtros),
            'temFiltro'      => FiltroListagem::temFiltro($filtros),
            'categorias'     => $postModel->buscarCategorias(),
            'revisoes'       => PostRevisaoModel::listarPendentes(50),
            'totalRevisoes'  => PostRevisaoModel::contarPendentes(),
        ]);
    }

    /**
     * Detalhe de um post com o histórico editorial e as revisões.
     */
    public function detalhes(int $id): void
    {
        $this->exigirPermissao('posts_detalhes', '/admin/posts');

        $postModel = new PostModel();
        $post      = $postModel->buscarPostDetalhes($id);

        if (!$post) {
            $this->mensagem->erro('Post não encontrado.')->flash();
            Helpers::redirecionar('/admin/revisoes');
            return;
        }

        echo $this->template->renderizar('revisoes/detalhes.html', [
            'titulo'    => 'Histórico do Post',
            'subtitulo' => 'Acompanhe o fluxo editorial deste post',
            'post'      => $post,
            'eventos'   => HistoricoPostModel::listarPorPost($id, 100),
            'revisoes'  => PostRevisaoModel::listarPorPost($id, 50),
        ]);
    }

    /**
     * Envia um rascunho para a fila de revisão.
     */
    public function enviar(int $id): void
    {
        $this->exigirPermissao('posts_enviar_revisao', '/admin/revisoes');

        $fluxo = new FluxoEditorialService();
        $ator  = Ator::doUsuario($this->usuario);

        $resultado = $fluxo->enviarParaRevisao($id, $ator);

        $this->responder($resultado->ok(), $resultado->mensagem(), '/admin/posts');
    }

    /**
     * O revisor assume o post da fila (pendente → em revisão).
     */
    public function iniciar(int $id): void
    {
        $this->exigirPermissao('posts_revisar', '/admin/revisoes');

        $fluxo = new FluxoEditorialService();
        $ator  = Ator::doUsuario($this->usuario);

        $resultado = $fluxo->iniciarRevisao($id, $ator);

        $this->responder($resultado->ok(), $resultado->mensagem(), '/admin/revisoes');
    }

    /**
     * Aprova o post da fila (pendente/em-revisao → aprovado).
     */
    public function aprovar(int $id, Request $request): void
    {
        $this->exigirPermissao('posts_aprovar', '/admin/revisoes');

        $fluxo = new FluxoEditorialService();
        $ator  = Ator::doUsuario($this->usuario);

        $resultado = $fluxo->aprovar($id, $ator, $this->observacao($request));

        $this->responder($resultado->ok(), $resultado->mensagem(), '/admin/revisoes');
    }

    /**
     * Rejeita o post da fila, registrando o motivo.
     */
    public function rejeitar(int $id, Request $request): void
    {
        $this->exigirPermissao('posts_rejeitar', '/admin/revisoes');

        $motivo = trim((string) $request->input('motivo', ''));

        if ($motivo === '') {
            $this->mensagem->erro('Informe o motivo da rejeição.')->flash();
            Helpers::redirecionar('/admin/revisoes');
            return;
        }

        $fluxo = new FluxoEditorialService();
        $ator  = Ator::doUsuario($this->usuario);

        $resultado = $fluxo->rejeitar($id, $ator, $motivo);

        $this->responder($resultado->ok(), $resultado->mensagem(), '/admin/revisoes');
    }

    /**
     * Aprova uma revisão de conteúdo de post publicado.
     */
    public function aprovarRevisao(int $id, Request $request): void
    {
        $this->exigirPermissao('posts_aprovar', '/admin/revisoes');

        $fluxo = new FluxoEditorialService();
        $ator  = Ator::doUsuario($this->usuario);

        $resultado = $fluxo->aprovarRevisao($id, $ator, $this->observacao($request));

        $this->responder($resultado->ok(), $resultado->mensagem(), '/admin/revisoes');
    }

    /**
     * Rejeita uma revisão de conteúdo de post publicado.
     */
    public function rejeitarRevisao(int $id, Request $request): void
    {
        $this->exigirPermissao('posts_rejeitar', '/admin/revisoes');

        $motivo = trim((string) $request->input('motivo', ''));

        if ($motivo === '') {
            $this->mensagem->erro('Informe o motivo da rejeição da revisão.')->flash();
            Helpers::redirecionar('/admin/revisoes');
            return;
        }

        $fluxo = new FluxoEditorialService();
        $ator  = Ator::doUsuario($this->usuario);

        $resultado = $fluxo->rejeitarRevisao($id, $ator, $motivo);

        $this->responder($resultado->ok(), $resultado->mensagem(), '/admin/revisoes');
    }

    /**
     * Publica um post já aprovado.
     */
    public function publicar(int $id): void
    {
        $this->exigirPermissao('posts_publicar', '/admin/revisoes');

        $fluxo = new FluxoEditorialService();
        $ator  = Ator::doUsuario($this->usuario);

        $resultado = $fluxo->publicar($id, $ator);

        $this->responder($resultado->ok(), $resultado->mensagem(), '/admin/revisoes');
    }

    /**
     * Devolve o post da fila para rascunho.
     */
    public function devolver(int $id): void
    {
        $this->exigirPermissao('posts_revisar', '/admin/revisoes');

        $fluxo = new FluxoEditorialService();
        $ator  = Ator::doUsuario($this->usuario);

        $resultado = $fluxo->devolverParaRascunho($id, $ator);

        $this->responder($resultado->ok(), $resultado->mensagem(), '/admin/revisoes');
    }

    /**
     * Observação opcional enviada pelo formulário.
     */
    private function observacao(Request $request): ?string
    {
        $observacao = trim((string) $request->input('observacao', ''));

        return $observacao === '' ? null : $observacao;
    }

    /**
     * Mostra o resultado da ação e volta para a fila editorial.
     */
    private function responder(bool $sucesso, string $mensagem, string $redirecionarPara): void
    {
        if ($sucesso) {
            $this->mensagem->sucesso($mensagem)->flash();
        } else {
            $this->mensagem->erro($mensagem)->flash();
        }

        Helpers::redirecionar($redirecionarPara);
    }
}
