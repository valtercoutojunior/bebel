<?php

namespace App\Controllers\Admin;

use App\Core\Auditoria;
use App\Core\Helpers;
use App\Core\Request;
use App\Bibliotecas\Upload;
use App\Models\PostModel;
use App\Models\PostStatusModel;
use App\Models\PostTagModel;
use App\Models\TagModel;
use App\Requests\PostRequest;
use App\Services\FluxoEditorialService;
use App\Suporte\Ator;
use App\Suporte\FiltroListagem;

class PostController extends AdminController
{

    /**
     * Lista paginada dos posts no painel administrativo.
     *
     * Busca, filtros e ordenagem são aplicados no banco, então a paginação
     * trabalha sobre o conjunto completo e não apenas sobre os itens já
     * renderizados na tela.
     *
     * @return void
     */
    public function index(): void
    {
        $this->exigirPermissao('posts_index', '/admin/dashboard');

        $postModel = new PostModel();
        $filtros   = FiltroListagem::daRequisicao();
        $pagina    = FiltroListagem::pagina();
        $porPagina = FiltroListagem::porPagina(10);

        // Caminho sem BASE_URL: o helper url() já aplica o ambiente completo.
        $rota = '/admin/posts';

        $paginador = $postModel->paginarTodosPosts($filtros, $porPagina, $pagina);

        // Página acima do último índice cai na última página válida.
        if ($paginador->total() > 0 && $paginador->currentPage() > $paginador->lastPage()) {
            Helpers::redirecionar(FiltroListagem::url($rota, $filtros, $paginador->lastPage()));
            return;
        }

        echo $this->template->renderizar('posts/index.html', [
            'titulo'        => 'Posts do Painel Admin',
            'subtitulo'     => 'Gerencie os posts publicados no blog',
            'posts'         => $paginador->items(),
            'paginador'     => $paginador,
            'filtros'       => $filtros,
            'rota'          => $rota,
            'queryPaginacao' => FiltroListagem::query($filtros),
            'temFiltro'     => FiltroListagem::temFiltro($filtros),
            'categorias'    => $postModel->buscarCategorias(),
        ]);
    }

    /**
     * Exibe o formulário de cadastro de post ou processa o cadastro (POST).
     *
     * @return void
     */
    public function cadastrar(PostRequest $request): void
    {
        $this->exigirPermissao('posts_cadastrar', '/admin/posts');

        if ($request->request()->isPost()) {
            $this->armazenar($request);
            return;
        }

        $postModel = new PostModel();
        $fluxo     = new FluxoEditorialService();
        $ator      = Ator::doUsuario($this->usuario);

        echo $this->template->renderizar('posts/formulario.html', [
            'titulo'         => 'Novo Post',
            'subtitulo'      => 'Preencha os campos para cadastrar um novo post',
            'usuarios'       => $postModel->buscarUsuarios(),
            'categorias'     => $postModel->buscarCategorias(),
            'statusPosts'    => $postModel->buscarStatusPosts(),
            'statusDestinos' => $this->destinosPermitidos($fluxo, $ator, null),
            'statusAtual'    => null,
            'tags'           => (new TagModel())->buscarOrdenadas(),
        ]);
    }

    /**
     * Salva um novo post com imagem de capa.
     *
     * @return void
     */
    private function armazenar(PostRequest $request): void
    {
        $dados = $this->prepararDados($request->validados());

        $postModel = new PostModel();
        $fluxo     = new FluxoEditorialService();
        $ator      = Ator::doUsuario($this->usuario);
        $usuarioId = (int) $dados['usuario_id'];

        // O post nasce como rascunho; o status escolhido no formulário é
        // aplicado depois como TRANSIÇÃO validada pelo fluxo editorial.
        $resultado = $fluxo->criarPost($dados, $ator, false, $usuarioId);

        if ($resultado->falhou()) {
            $this->mensagem->erro($resultado->mensagem())->flash();
            Helpers::redirecionar('/admin/post/cadastrar');
            return;
        }

        $postId = (int) $resultado->postId();

        $imagemDestacada = $this->processarImagemDestacada($request->request(), $postId, $usuarioId, $postModel, null);
        if ($imagemDestacada !== null) {
            $postModel->atualizarImagemDestacada($postId, $imagemDestacada);
        }

        $this->sincronizarTagsDoPost($postId, $request->request());

        // Aplica o status escolhido (se houver) como transição do fluxo.
        $destino = trim((string) ($request->validados()['status_destino'] ?? ''));

        if ($destino !== '') {
            $transicao = $fluxo->aplicarStatus(
                $postId,
                $ator,
                $destino,
                null,
                $this->colunasDoDestino($destino, $dados)
            );

            if ($transicao->falhou()) {
                $this->mensagem->erro($transicao->mensagem())->flash();
                Helpers::redirecionar('/admin/posts');
                return;
            }
        }

        Auditoria::criar('posts', $postId, [
            'titulo'     => $dados['titulo'] ?? null,
            'categoria'  => $dados['categoria_id'] ?? null,
            'status'     => $resultado->status(),
        ]);

        $this->mensagem->sucesso('Post criado com sucesso.')->flash();
        Helpers::redirecionar('/admin/posts');
    }

    /**
     * Exibe o formulário de edição de post ou processa a atualização (POST).
     *
     * @param int $id
     * @return void
     */
    public function editar(int $id, PostRequest $request): void
    {
        $this->exigirPermissao('posts_editar', '/admin/posts');

        if ($request->request()->isPost()) {
            $this->atualizar($id, $request);
            return;
        }

        $postModel = new PostModel();
        $post = $postModel->buscarPorIdParaEdicao($id);

        if (!$post) {
            $this->mensagem->erro('Post não encontrado.')->flash();
            Helpers::redirecionar('/admin/posts');
            return;
        }

        $fluxo = new FluxoEditorialService();
        $ator  = Ator::doUsuario($this->usuario);

        echo $this->template->renderizar('posts/formulario.html', [
            'titulo'          => 'Editar Post',
            'subtitulo'       => 'Atualize os dados do post',
            'post'            => $post,
            'usuarios'        => $postModel->buscarUsuarios(),
            'categorias'      => $postModel->buscarCategorias(),
            'statusPosts'     => $postModel->buscarStatusPosts(),
            'statusDestinos'  => $this->destinosPermitidos($fluxo, $ator, $id),
            'statusAtual'     => $fluxo->statusAtual($id),
            'tags'            => (new TagModel())->buscarOrdenadas(),
            'tagsSelecionadas' => (new PostTagModel())->buscarTagsDoPost($id),
        ]);
    }

    /**
     * Colunas adicionais gravadas junto com a transição.
     *
     * No agendamento, a data informada no formulário é a data de publicação
     * programada.
     */
    private function colunasDoDestino(string $destino, array $dados): array
    {
        if ($destino !== PostStatusModel::AGENDADO) {
            return [];
        }

        $publicadoEm = trim((string) ($dados['publicado_em'] ?? ''));

        if ($publicadoEm === '') {
            return [];
        }

        return ['publicado_em' => str_replace('T', ' ', $publicadoEm)];
    }

    /**
     * Status que o ator pode aplicar a partir do status atual do post.
     *
     * No cadastro (post ainda inexistente) valem as transições a partir de
     * `rascunho`.
     *
     * @return array<int, array{slug: string, nome: string, cor: string}>
     */
    private function destinosPermitidos(FluxoEditorialService $fluxo, Ator $ator, ?int $postId): array
    {
        if (is_null($postId)) {
            $slugs = array_keys(FluxoEditorialService::TRANSICOES[PostStatusModel::RASCUNHO] ?? []);

            // No cadastro o post nasce em rascunho: só valem as transições
            // cujo destino não exige um post já existente na fila.
            return PostStatusModel::opcoesPorSlugs(array_values(array_diff($slugs, [PostStatusModel::LIXEIRA])));
        }

        return PostStatusModel::opcoesPorSlugs($fluxo->transicoesPossiveis($postId, $ator));
    }

    /**
     * Atualiza um post existente com imagem de capa.
     *
     * @param int $id
     * @return void
     */
    private function atualizar(int $id, PostRequest $request): void
    {
        $postModel = new PostModel();
        $postAtual = $postModel->buscar('id = :id', "id={$id}")->resultado();

        if (!$postAtual) {
            $this->mensagem->erro('Post não encontrado.')->flash();
            Helpers::redirecionar('/admin/posts');
            return;
        }

        $dados = $this->prepararDados($request->validados());

        $imagemAtual = $postAtual->imagem_destacada ?? null;
        $dados['imagem_destacada'] = $this->processarImagemDestacada(
            $request->request(),
            $id,
            (int) $dados['usuario_id'],
            $postModel,
            $imagemAtual
        );

        $this->sincronizarTagsDoPost($id, $request->request());

        $fluxo = new FluxoEditorialService();
        $ator  = Ator::doUsuario($this->usuario);

        // O conteúdo só é alterado pelo fluxo editorial: em posts já
        // publicados a edição vira revisão e o que está no ar não muda.
        $resultado = $fluxo->salvarEdicao($id, $ator, $dados);

        if ($resultado->falhou()) {
            $this->mensagem->erro($resultado->mensagem())->flash();
            Helpers::redirecionar('/admin/posts');
            return;
        }

        // Aplica o status escolhido (se houver) como transição do fluxo.
        $destino = trim((string) ($request->validados()['status_destino'] ?? ''));

        if ($destino !== '') {
            $transicao = $fluxo->aplicarStatus(
                $id,
                $ator,
                $destino,
                null,
                $this->colunasDoDestino($destino, $dados)
            );

            if ($transicao->falhou()) {
                $this->mensagem->erro($transicao->mensagem())->flash();
                Helpers::redirecionar('/admin/posts');
                return;
            }
        }

        Auditoria::atualizar('posts', $id, null, [
            'titulo'    => $dados['titulo'] ?? null,
            'categoria' => $dados['categoria_id'] ?? null,
            'status'    => $resultado->status(),
        ]);

        $this->mensagem->sucesso($resultado->mensagem())->flash();

        Helpers::redirecionar('/admin/posts');
    }

    /**
     * Exibe os detalhes de um post com suas mídias.
     *
     * @param int $id
     * @return void
     */
    public function detalhes(int $id): void
    {
        $this->exigirPermissao('posts_detalhes', '/admin/posts');

        $postModel = new PostModel();
        $post = $postModel->buscarPostDetalhes($id);

        if (!$post) {
            $this->mensagem->erro('Post não encontrado.')->flash();
            Helpers::redirecionar('/admin/posts');
            return;
        }

        echo $this->template->renderizar('posts/detalhes.html', [
            'titulo'    => 'Detalhes do Post',
            'subtitulo' => 'Visualize todas as informações do post',
            'post'      => $post,
            'tags'      => (new PostTagModel())->buscarTagsComDadosDoPost($id),
        ]);
    }

    /**
     * Exclui um post e sua imagem de capa (arquivo físico).
     *
     * @param int $id
     * @return void
     */
    public function deletar(int $id): void
    {
        $this->exigirPermissao('posts_deletar', '/admin/posts');

        $postModel = new PostModel();
        $post = $postModel->buscar('id = :id', "id={$id}")->resultado();

        if (!$post) {
            $this->mensagem->erro('Post não encontrado.')->flash();
            Helpers::redirecionar('/admin/posts');
            return;
        }

        // A exclusão é uma transição do fluxo editorial (vai para a lixeira),
        // o que mantém o histórico e a auditoria consistentes.
        $fluxo = new FluxoEditorialService();
        $ator  = Ator::doUsuario($this->usuario);

        $resultado = $fluxo->excluir($id, $ator);

        if ($resultado->falhou()) {
            $this->mensagem->erro($resultado->mensagem())->flash();
            Helpers::redirecionar('/admin/posts');
            return;
        }

        Auditoria::excluir('posts', $id, [
            'titulo'     => $post->titulo ?? null,
            'categoria'  => $post->categoria_id ?? null,
            'status'     => $post->status ?? null,
        ]);

        $this->mensagem->sucesso('Post enviado para a lixeira.')->flash();

        Helpers::redirecionar('/admin/posts');
    }

    /**
     * Normaliza os dados validados do formulário antes de persistir.
     *
     * @param array $dados
     * @return array
     */
    private function prepararDados(array $dados): array
    {
        $titulo = trim($dados['titulo'] ?? '');
        $slug = trim($dados['slug'] ?? '');

        if ($slug === '') {
            $slug = Helpers::slug($titulo);
        }
        $slug = $this->slugUnico($slug, (int) ($dados['post_id'] ?? 0));

        $publicadoEm = trim($dados['publicado_em'] ?? '');
        $publicadoEm = $publicadoEm === '' ? null : str_replace('T', ' ', $publicadoEm);

        return [
            'usuario_id'           => (int) ($dados['usuario_id'] ?? 0),
            'categoria_id'         => !empty($dados['categoria_id']) ? (int) $dados['categoria_id'] : null,
            'titulo'               => $titulo,
            'slug'                 => $slug,
            'resumo'               => trim($dados['resumo'] ?? ''),
            'conteudo'             => trim($dados['conteudo'] ?? ''),
            'imagem_destacada'     => null,
            'visualizacoes'        => 0,
            'permitir_comentarios' => isset($dados['permitir_comentarios']) ? (int) $dados['permitir_comentarios'] : 1,
            'destaque'             => isset($dados['destaque']) ? (int) $dados['destaque'] : 0,
            'publicado_em'         => $publicadoEm,
        ];
    }

    /**
     * Garante um slug único na tabela de posts (ignorando o próprio post na edição).
     *
     * @param string $slug
     * @param int $ignoreId
     * @return string
     */
    private function slugUnico(string $slug, int $ignoreId = 0): string
    {
        $postModel = new PostModel();
        $candidato = $slug;
        $sufixo = 1;

        $where = $ignoreId > 0 ? 'slug = :slug AND id != :id' : 'slug = :slug';
        $parametros = $ignoreId > 0 ? "slug={$candidato}&id={$ignoreId}" : "slug={$candidato}";

        while ($postModel->buscar($where, $parametros)->total() > 0) {
            $candidato = $slug . '-' . $sufixo;
            $sufixo++;
            if ($sufixo > 100) {
                break;
            }
        }

        return $candidato;
    }

    /**
     * Processa o upload da imagem destacada. Na edição, pode substituir ou
     * manter a imagem atual, ou removê-la quando solicitado.
     *
     * @param Request $request
     * @param int $postId
     * @param int $usuarioId
     * @param PostModel $postModel
     * @param string|null $imagemAtual
     * @return string|null
     */
    private function processarImagemDestacada(Request $request, int $postId, int $usuarioId, PostModel $postModel, ?string $imagemAtual): ?string
    {
        $remover = (int) ($request->input('remover_imagem_destacada') ?? 0);
        $file = $request->file('imagem_destacada');

        // Novo upload substitui o anterior
        if (is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $this->removerArquivoFisico($imagemAtual);
            return $this->salvarImagemDestacada($file, $this->pastaDoPost($postId), $postId, $usuarioId, $postModel);
        }

        // Remoção solicitada no formulário de edição
        if ($remover === 1) {
            $this->removerArquivoFisico($imagemAtual);
            return null;
        }

        // Mantém a imagem atual (edição sem novo upload)
        return $imagemAtual;
    }

    /**
     * Salva a imagem destacada no disco e registra a mídia no banco.
     *
     * @param array $file
     * @param string $pastaPost
     * @param int $postId
     * @param int $usuarioId
     * @param PostModel $postModel
     * @return string|null
     */
    private function salvarImagemDestacada(array $file, string $pastaPost, int $postId, int $usuarioId, PostModel $postModel): ?string
    {
        $upload = new Upload();

        $upload
            ->arquivo($file)
            ->diretorio($pastaPost)
            ->renomear(false)
            ->nome('capa_post_' . $postId . '_' . time())
            ->tamanhoMaximo(5)
            ->formato('webp')
            ->qualidade(85)
            ->enviar();

        if (!$upload->sucesso()) {
            $this->mensagem->erro($upload->erro() ?? 'Erro ao fazer upload da imagem destacada.')->flash();
            return null;
        }

        $caminhoRelativo = '/uploads/posts/post-' . $postId . '/' . $upload->nomeArquivo();

        $postModel->criarMidia([
            'usuario_id'        => $usuarioId,
            'nome_original'     => $upload->nomeOriginal() ?? $file['name'],
            'nome_arquivo'      => $upload->nomeArquivo(),
            'caminho'           => $caminhoRelativo,
            'extensao'          => $upload->extensao(),
            'mime_type'         => $upload->mime(),
            'tamanho'           => $upload->tamanho(),
            'largura'           => $upload->largura(),
            'altura'            => $upload->altura(),
            'legenda'           => 'Imagem destacada do post ' . $postId,
            'texto_alternativo' => 'Imagem destacada do post ' . $postId,
            'hash'              => $upload->hash(),
        ]);

        return $caminhoRelativo;
    }

    /**
     * Sincroniza as tags selecionadas no formulário com o post (post_tags).
     *
     * @param int $postId
     * @param Request $request
     * @return void
     */
    private function sincronizarTagsDoPost(int $postId, Request $request): void
    {
        $tags = (array) ($request->input('tags') ?? []);
        (new PostTagModel())->sincronizarTags($postId, $tags);
    }

    /**
     * Retorna o caminho físico da pasta exclusiva do post.
     *
     * @param int $postId
     * @return string
     */
    private function pastaDoPost(int $postId): string
    {
        $pasta = dirname(__DIR__, 3) . '/uploads/posts/post-' . $postId;

        if (!is_dir($pasta)) {
            mkdir($pasta, 0755, true);
        }

        return $pasta;
    }

    /**
     * Remove um arquivo físico a partir do caminho relativo (ex: /uploads/...).
     *
     * @param string|null $caminhoRelativo
     * @return void
     */
    private function removerArquivoFisico(?string $caminhoRelativo): void
    {
        if (empty($caminhoRelativo)) {
            return;
        }

        $arquivoFisico = dirname(__DIR__, 3) . $caminhoRelativo;

        if (file_exists($arquivoFisico)) {
            @unlink($arquivoFisico);
        }
    }
}
