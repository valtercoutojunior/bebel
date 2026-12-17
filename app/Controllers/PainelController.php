<?php

namespace App\Controllers;

use App\Bibliotecas\Upload;
use App\Bibliotecas\ViaCep;
use App\Core\Auditoria;
use App\Core\Controller;
use App\Core\ErroHandler;
use App\Core\Helpers;
use App\Core\Permissoes;
use App\Core\Request;
use App\Core\Sessao;
use App\Models\PostModel;
use App\Models\PostStatusModel;
use App\Models\PostTagModel;
use App\Models\TagModel;
use App\Models\UsuarioModel;
use App\Requests\EnderecoPainelRequest;
use App\Requests\PerfilPainelRequest;
use App\Requests\PostPainelRequest;
use App\Requests\SenhaPainelRequest;
use App\Services\FluxoEditorialService;
use App\Suporte\Ator;
use App\Suporte\FiltroListagem;
use Exception;

class PainelController extends Controller
{
    /**
     * Diretório relativo onde os avatares ficam salvos.
     */
    private const DIRETORIO_AVATARES = '/uploads/avatares';

    public function __construct()
    {
        parent::__construct('templates/site/views/');
    }

    /**
     * Dashboard do usuário na área pública/site, destinado aos níveis de
     * acesso que não possuem acesso ao painel administrativo
     * (editor, autor, colaborador, assinante, etc.).
     *
     * @return void
     */
    public function index(): void
    {
        $usuario = $this->usuarioDoPainel();

        $postModel = new PostModel();

        echo $this->template->renderizar('painel/index.html', [
            'titulo'             => 'Meu painel',
            'subtitulo'          => 'Área do usuário',
            'usuario'            => $usuario,
            'niveis'             => $usuario->niveis() ?? [],
            'posts'              => $postModel->buscarPostsDoUsuario((int) $usuario->id),
            'estatisticas'       => $postModel->estatisticasDoUsuario((int) $usuario->id),
            'postsTop'           => $postModel->postsTopVisualizadosDoUsuario((int) $usuario->id),
            'graficoMes'         => $postModel->postsPorMesDoUsuario((int) $usuario->id),
            'graficoCategoria'   => $postModel->postsPorCategoriaDoUsuario((int) $usuario->id),
            'graficoStatus'      => $postModel->postsPorStatusDoUsuario((int) $usuario->id),
        ]);
    }

    /**
     * Lista paginada dos posts do usuário logado no painel público.
     *
     * @return void
     */
    public function posts(): void
    {
        $usuario = $this->usuarioDoPainel();

        $postModel = new PostModel();
        $usuarioId = (int) $usuario->id;
        $filtros   = FiltroListagem::daRequisicao();
        $pagina    = FiltroListagem::pagina();
        $porPagina = FiltroListagem::porPagina(12, 60);

        // Caminho sem BASE_URL: o helper url() já aplica o ambiente completo.
        $rota = '/painel/posts';

        $paginador = $postModel->paginarPostsDoUsuario($usuarioId, $filtros, $porPagina, $pagina);

        if ($paginador->total() > 0 && $paginador->currentPage() > $paginador->lastPage()) {
            Helpers::redirecionar(FiltroListagem::url($rota, $filtros, $paginador->lastPage()));
            return;
        }

        echo $this->template->renderizar('painel/posts.html', [
            'titulo'         => 'Meus posts',
            'subtitulo'      => 'Gerencie os seus posts',
            'usuario'        => $usuario,
            'posts'          => $paginador->items(),
            'paginador'      => $paginador,
            'filtros'        => $filtros,
            'rota'           => $rota,
            'queryPaginacao' => FiltroListagem::query($filtros),
            'temFiltro'      => FiltroListagem::temFiltro($filtros),
            'categorias'     => $postModel->buscarCategorias(),
            'statusPosts'    => $postModel->buscarStatusPosts(),
            'totalLixeira'   => $postModel->contarPostsExcluidosDoUsuario($usuarioId),
        ]);
    }

    /**
     * Usuário do painel público (área do site).
     *
     * Exige login e redireciona administradores para o painel admin.
     * O retorno null existe apenas para tipagem: quem não tem acesso ao painel
     * nunca chega ao restante do método, pois o redirecionamento encerra a
     * requisição.
     *
     * @return object|null
     */
    private function usuarioDoPainel(): ?object
    {
        $usuario = UsuarioController::usuario();

        if (!$usuario) {
            $this->mensagem->aviso('Faça login para acessar o seu painel.')->mensagemJS('top right')->mensagemJS()->flash();
            Helpers::redirecionar('/admin/login');
            return null;
        }

        // Administradores usam o painel admin
        if (Permissoes::ehAdministrador()) {
            Helpers::redirecionar('/admin/dashboard');
            return null;
        }

        return $usuario;
    }

    /**
     * Exibe o formulário de cadastro de post (GET) ou processa o cadastro (POST).
     *
     * @param PostPainelRequest $request
     * @return void
     */
    public function cadastrar(PostPainelRequest $request): void
    {
        $usuario = $this->usuarioDoPainel();

        $postModel = new PostModel();
        $fluxo     = new FluxoEditorialService();
        $ator      = Ator::doUsuario($usuario);

        if ($request->request()->isPost()) {
            $dados = $this->prepararDadosPost($request->validados(), (int) $usuario->id);

            // O autor declara a INTENÇÃO; o status é definido pelo fluxo.
            $enviarParaRevisao = !empty($request->validados()['enviar_revisao']);

            $resultado = $fluxo->criarPost($dados, $ator, $enviarParaRevisao);

            if ($resultado->falhou()) {
                $this->mensagem->erro($resultado->mensagem())->mensagemJS()->flash();
                Helpers::redirecionar('/painel/post/cadastrar');
                return;
            }

            $postId = (int) $resultado->postId();

            $this->processarImagemDestacada($request->request(), $postId, (int) $usuario->id, $postModel, null);

            $this->sincronizarTagsDoPost($postId, $request->request());

            Auditoria::criar('posts', $postId, ['titulo' => $dados['titulo']]);
            $this->mensagem->sucesso($resultado->mensagem())->mensagemJS()->flash();
            Helpers::redirecionar('/painel/posts');
            return;
        }

        echo $this->template->renderizar('painel/post_formulario.html', [
            'titulo'      => 'Novo post',
            'subtitulo'   => 'Cadastre um novo post',
            'usuario'     => $usuario,
            'categorias'  => $postModel->buscarCategorias(),
            'statusPosts' => PostStatusModel::listar(),
            'tags'        => (new TagModel())->buscarOrdenadas(),
            'tagsSelecionadas' => [],
            'podeEnviarRevisao' => true,
        ]);
    }

    /**
     * Exibe o formulário de edição de post (GET) ou processa a atualização (POST).
     *
     * O post só é carregado quando pertence ao usuário logado, garantindo que
     * ninguém edite conteúdo de outra pessoa.
     *
     * @param int $id
     * @param PostPainelRequest $request
     * @return void
     */
    public function editar(int $id, PostPainelRequest $request): void
    {
        $usuario = $this->usuarioDoPainel();

        $postModel = new PostModel();
        $post = $postModel->buscarPostDoUsuario((int) $usuario->id, (int) $id);

        if (!$post) {
            $this->mensagem->erro('Post não encontrado. Você só pode editar os seus próprios posts.')->mensagemJS()->flash();
            Helpers::redirecionar('/painel/posts');
            return;
        }

        if ($request->request()->isPost()) {
            $dados = $this->prepararDadosPost($request->validados(), (int) $usuario->id, $id);
            $dados['imagem_destacada'] = $this->processarImagemDestacada(
                $request->request(),
                $id,
                (int) $usuario->id,
                $postModel,
                $post->imagem_destacada ?? null
            );

            $fluxo = new FluxoEditorialService();
            $ator  = Ator::doUsuario($usuario);

            $resultado = $fluxo->salvarEdicao((int) $id, $ator, $dados);

            if ($resultado->falhou()) {
                $this->mensagem->erro($resultado->mensagem())->mensagemJS()->flash();
                Helpers::redirecionar('/painel/post/editar/' . $id);
                return;
            }

            $this->sincronizarTagsDoPost((int) $id, $request->request());

            Auditoria::atualizar('posts', $id, null, ['titulo' => $dados['titulo']]);
            $this->mensagem->sucesso($resultado->mensagem())->mensagemJS()->flash();

            // Intenção declarada no formulário: enviar o post para a fila.
            if (!empty($request->validados()['enviar_revisao'])) {
                $envio = $fluxo->enviarParaRevisao((int) $id, $ator);

                if ($envio->ok()) {
                    $this->mensagem->sucesso($envio->mensagem())->mensagemJS()->flash();
                } else {
                    $this->mensagem->erro($envio->mensagem())->mensagemJS()->flash();
                }
            }

            Helpers::redirecionar('/painel/posts');
            return;
        }

        echo $this->template->renderizar('painel/post_formulario.html', [
            'titulo'      => 'Editar post',
            'subtitulo'   => 'Atualize os dados do post',
            'usuario'     => $usuario,
            'post'        => $post,
            'categorias'  => $postModel->buscarCategorias(),
            'statusPosts' => PostStatusModel::listar(),
            'tags'        => (new TagModel())->buscarOrdenadas(),
            'tagsSelecionadas' => (new PostTagModel())->buscarTagsDoPost((int) $id),
            'podeEnviarRevisao' => in_array((string) ($post->status_slug ?? ''), ['rascunho', 'rejeitado'], true),
        ]);
    }

    /**
     * Sincroniza as tags marcadas no formulário com o post (tabela post_tags).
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
     * Retorna o conteúdo de um post do usuário logado em HTML parcial,
     * usado pelo modal de visualização do painel.
     *
     * @param int $id
     * @return void
     */
    public function postVisualizar(int $id): void
    {
        $usuario = UsuarioController::usuario();

        if (!$usuario) {
            http_response_code(401);
            echo 'Faça login para acessar o seu painel.';
            exit;
        }

        $postModel = new PostModel();
        $post = $postModel->buscarPostDoUsuario((int) $usuario->id, (int) $id);

        if (!$post) {
            http_response_code(404);
            echo 'Post não encontrado.';
            exit;
        }

        echo $this->template->renderizar('painel/_conteudo_post.html', [
            'post' => $post,
            'tags' => (new PostTagModel())->buscarTagsComDadosDoPost((int) $id),
        ]);
        exit;
    }

    /**
     * Exibe a tela de detalhes de um post pertencente ao usuário logado.
     *
     * @param int $id
     * @return void
     */
    public function detalhes(int $id): void
    {
        $usuario = $this->usuarioDoPainel();

        $postModel = new PostModel();
        $post = $postModel->buscarPostDoUsuario((int) $usuario->id, (int) $id);

        if (!$post) {
            $this->mensagem->erro('Post não encontrado. Você só pode ver os seus próprios posts.')->mensagemJS()->flash();
            Helpers::redirecionar('/painel/posts');
            return;
        }

        echo $this->template->renderizar('painel/detalhes.html', [
            'titulo'    => 'Detalhes do post',
            'subtitulo' => $post->titulo,
            'usuario'   => $usuario,
            'post'      => $post,
            'tags'      => (new PostTagModel())->buscarTagsComDadosDoPost((int) $id),
        ]);
    }

    /**
     * Envia um post do autor para a fila de revisão.
     *
     * A ação é validada pelo FluxoEditorialService, que verifica a
     * permissão, o status atual e registra o evento no histórico editorial.
     *
     * @param int $id
     * @return void
     */
    public function enviarParaRevisao(int $id): void
    {
        $usuario = $this->usuarioDoPainel();

        $fluxo = new FluxoEditorialService();
        $ator  = Ator::doUsuario($usuario);

        $resultado = $fluxo->enviarParaRevisao((int) $id, $ator);

        if ($resultado->falhou()) {
            $this->mensagem->erro($resultado->mensagem())->mensagemJS()->flash();
        } else {
            Auditoria::atualizar('posts', $id, ['status' => $resultado->status()]);
            $this->mensagem->sucesso($resultado->mensagem())->mensagemJS()->flash();
        }

        Helpers::redirecionar('/painel/posts');
    }

    /**
     * Exclui (soft delete) um post do usuário logado.
     *
     * A imagem de capa é removida do disco e o registro continua na lixeira,
     * permitindo restauração posterior.
     *
     * @param int $id
     * @return void
     */
    public function deletar(int $id): void
    {
        $usuario = $this->usuarioDoPainel();

        $postModel = new PostModel();
        $post = $postModel->buscarPostDoUsuario((int) $usuario->id, (int) $id);

        if (!$post) {
            $this->mensagem->erro('Post não encontrado. Você só pode excluir os seus próprios posts.')->mensagemJS()->flash();
            Helpers::redirecionar('/painel/posts');
            return;
        }

        $fluxo = new FluxoEditorialService();
        $ator  = Ator::doUsuario($usuario);

        $resultado = $fluxo->excluir((int) $id, $ator);

        if ($resultado->ok()) {
            $this->removerArquivoFisico($post->imagem_destacada ?? null);

            Auditoria::excluir('posts', $id, [
                'titulo'    => $post->titulo ?? null,
                'categoria' => $post->categoria_id ?? null,
            ]);

            $this->mensagem->sucesso('Post excluído. Você pode restaurá-lo na lixeira.')->mensagemJS()->flash();
        } else {
            $this->mensagem->erro($resultado->mensagem())->mensagemJS()->flash();
        }

        Helpers::redirecionar('/painel/posts');
    }

    /**
     * Lista paginada dos posts excluídos (soft delete) do usuário logado.
     *
     * @return void
     */
    public function lixeira(): void
    {
        $usuario = $this->usuarioDoPainel();

        $postModel = new PostModel();
        $usuarioId = (int) $usuario->id;
        $filtros   = FiltroListagem::daRequisicao();
        $pagina    = FiltroListagem::pagina();

        // Caminho sem BASE_URL: o helper url() já aplica o ambiente completo.
        $rota = '/painel/posts/lixeira';

        $paginador = $postModel->paginarLixeiraDoUsuario($usuarioId, $filtros, FiltroListagem::porPagina(9, 60), $pagina);

        if ($paginador->total() > 0 && $paginador->currentPage() > $paginador->lastPage()) {
            Helpers::redirecionar(FiltroListagem::url($rota, $filtros, $paginador->lastPage()));
            return;
        }

        echo $this->template->renderizar('painel/lixeira.html', [
            'titulo'         => 'Lixeira',
            'subtitulo'      => 'Posts excluídos que podem ser restaurados',
            'usuario'        => $usuario,
            'posts'          => $paginador->items(),
            'paginador'      => $paginador,
            'filtros'        => $filtros,
            'rota'           => $rota,
            'queryPaginacao' => FiltroListagem::query($filtros),
            'temFiltro'      => FiltroListagem::temFiltro($filtros),
        ]);
    }

    /**
     * Restaura um post da lixeira do usuário logado.
     *
     * @param int $id
     * @return void
     */
    public function restaurar(int $id): void
    {
        $usuario = $this->usuarioDoPainel();

        $fluxo = new FluxoEditorialService();
        $ator  = Ator::doUsuario($usuario);

        $resultado = $fluxo->restaurar((int) $id, $ator);

        if ($resultado->ok()) {
            Auditoria::atualizar('posts', $id, ['restaurado' => true]);

            $this->mensagem->sucesso($resultado->mensagem())->mensagemJS()->flash();
        } else {
            $this->mensagem->erro($resultado->mensagem())->mensagemJS()->flash();
        }

        Helpers::redirecionar('/painel/posts/lixeira');
    }

    /**
     * Remove definitivamente um post da lixeira do usuário logado.
     *
     * @param int $id
     * @return void
     */
    public function excluirDefinitivo(int $id): void
    {
        $usuario = $this->usuarioDoPainel();

        $postModel = new PostModel();
        $post = $postModel->buscarPostDoUsuario((int) $usuario->id, (int) $id);

        if (!$post) {
            $this->mensagem->erro('Post não encontrado na lixeira.')->mensagemJS()->flash();
            Helpers::redirecionar('/painel/posts/lixeira');
            return;
        }

        $this->removerArquivoFisico($post->imagem_destacada ?? null);

        if ($postModel->excluirPostDoUsuario((int) $usuario->id, (int) $id)) {
            Auditoria::excluir('posts', $id, ['titulo' => $post->titulo ?? null, 'definitivo' => true]);

            $this->mensagem->sucesso('Post excluído definitivamente.')->mensagemJS()->flash();
        } else {
            $this->mensagem->erro('Erro ao excluir o post. Tente novamente.')->mensagemJS()->flash();
        }

        Helpers::redirecionar('/painel/posts/lixeira');
    }

    /**
     * Normaliza os dados do formulário do post antes de persistir.
     *
     * O autor ($usuarioId) é sempre o usuário logado, então o post não pode
     * ser transferido para outra conta pela edição.
     *
     * @param array $dados
     * @param int $usuarioId
     * @param int $ignoreId ID do post sendo editado (para slug único).
     * @return array
     */
    private function prepararDadosPost(array $dados, int $usuarioId, int $ignoreId = 0): array
    {
        $titulo = trim((string) ($dados['titulo'] ?? ''));
        $slug   = trim((string) ($dados['slug'] ?? ''));

        if ($slug === '') {
            $slug = Helpers::slug($titulo);
        }
        $slug = $this->slugUnicoPost($slug, $ignoreId);

        $publicadoEm = trim((string) ($dados['publicado_em'] ?? ''));
        $publicadoEm = $publicadoEm === '' ? null : str_replace('T', ' ', $publicadoEm);

        $arquivarEm = trim((string) ($dados['arquivar_em'] ?? ''));
        $arquivarEm = $arquivarEm === '' ? null : str_replace('T', ' ', $arquivarEm);

        $preparado = [
            'usuario_id'           => $usuarioId,
            'categoria_id'         => !empty($dados['categoria_id']) ? (int) $dados['categoria_id'] : null,
            'titulo'               => $titulo,
            'slug'                 => $slug,
            'resumo'               => trim((string) ($dados['resumo'] ?? '')),
            'conteudo'             => trim((string) ($dados['conteudo'] ?? '')),
            'imagem_destacada'     => null,
            'permitir_comentarios' => isset($dados['permitir_comentarios']) ? (int) $dados['permitir_comentarios'] : 1,
            'destaque'             => isset($dados['destaque']) ? (int) $dados['destaque'] : 0,
            'publicado_em'         => $publicadoEm,
            'arquivar_em'          => $arquivarEm,
        ];

        // O contador de visualizações só existe na criação; na edição o valor
        // atual do post é preservado.
        if ($ignoreId === 0) {
            $preparado['visualizacoes'] = 0;
        }

        return $preparado;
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
        $file    = $request->file('imagem_destacada');

        // Novo upload substitui o anterior
        if (is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $this->removerArquivoFisico($imagemAtual);
            $novoCaminho = $this->salvarImagemDestacada($file, $this->pastaDoPost($postId), $postId, $usuarioId, $postModel);

            if ($novoCaminho) {
                $postModel->atualizarImagemDestacada($postId, $novoCaminho);
            }

            return $novoCaminho;
        }

        // Remoção solicitada no formulário de edição
        if ($remover === 1) {
            $this->removerArquivoFisico($imagemAtual);
            $postModel->atualizarImagemDestacada($postId, null);
            return null;
        }

        // Mantém a imagem atual (edição sem novo upload)
        return $imagemAtual;
    }

    /**
     * Salva a imagem destacada no disco usando a classe Upload e registra a mídia.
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
            $this->mensagem->erro($upload->erro() ?? 'Erro ao fazer upload da imagem de capa.')->mensagemJS()->flash();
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
            'legenda'           => 'Imagem de capa do post ' . $postId,
            'texto_alternativo' => 'Imagem de capa do post ' . $postId,
            'hash'              => $upload->hash(),
        ]);

        return $caminhoRelativo;
    }

    /**
     * Retorna o caminho físico da pasta exclusiva do post.
     *
     * @param int $postId
     * @return string
     */
    private function pastaDoPost(int $postId): string
    {
        $pasta = dirname(__DIR__, 2) . '/uploads/posts/post-' . $postId;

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

        $arquivoFisico = dirname(__DIR__, 2) . $caminhoRelativo;

        if (file_exists($arquivoFisico)) {
            @unlink($arquivoFisico);
        }
    }

    /**
     * Garante um slug único na tabela de posts, ignorando o próprio post na edição.
     *
     * @param string $slug
     * @param int $ignoreId
     * @return string
     */
    private function slugUnicoPost(string $slug, int $ignoreId = 0): string
    {
        $postModel = new PostModel();
        $candidato = $slug;
        $sufixo    = 1;

        $where = $ignoreId > 0 ? 'slug = :slug AND id != :id' : 'slug = :slug';

        // Os parâmetros são refeitos a cada tentativa, senão o loop testaria
        // sempre o mesmo slug e devolveria um sufixo inválido.
        while ($sufixo <= 100) {
            $parametros = $ignoreId > 0 ? "slug={$candidato}&id={$ignoreId}" : "slug={$candidato}";

            if ($postModel->buscar($where, $parametros)->total() === 0) {
                break;
            }

            $candidato = $slug . '-' . $sufixo;
            $sufixo++;
        }

        return $candidato;
    }

    /**
     * Encerra a sessão do usuário vindo da área pública.
     *
     * @return void
     */
    public function sair(): void
    {
        $usuario = UsuarioController::usuario();
        if ($usuario) {
            Auditoria::logout((int) $usuario->id);
        }

        (new Sessao())->limpar('usuarioId');
        $this->mensagem->sucesso('Logout realizado com sucesso')->mensagemJS('bottom right')->mensagemJS()->flash();
        Helpers::redirecionar('/');
    }

    /**
     * Exibe o formulário de edição dos dados do usuário na área pública.
     *
     * @return void
     */
    public function perfil(): void
    {
        $usuario = UsuarioController::usuario();

        if (!$usuario) {
            $this->mensagem->aviso('Faça login para acessar o seu painel.')->mensagemJS()->flash();
            Helpers::redirecionar('/admin/login');
        }

        // Administradores editam o perfil pelo painel admin
        if (Permissoes::ehAdministrador()) {
            Helpers::redirecionar('/admin/perfil');
        }

        $usuario = (new UsuarioModel())->buscarPorId((int) $usuario->id);

        echo $this->template->renderizar('painel/perfil.html', [
            'titulo'    => 'Meu perfil',
            'subtitulo' => 'Edite os seus dados de cadastro',
            'usuario'   => $usuario,
        ]);
    }

    /**
     * Processa a atualização dos dados pessoais do usuário na área pública.
     *
     * @return void
     */
    public function atualizarPerfil(PerfilPainelRequest $request): void
    {
        try {

            $dados  = $request->validados();
            $model  = new UsuarioModel();
            $logado = UsuarioController::usuario();

            if (!$logado) {
                $this->mensagem->aviso('Faça login para acessar o seu perfil.')->mensagemJS('bottom right')->flash();
                Helpers::redirecionar('/admin/login');
                return;
            }

            $usuario = $model->buscarPorId((int) $logado->id);

            if (!$usuario) {
                $this->mensagem->erro('Usuário não encontrado.')->mensagemJS('bottom right')->flash();
                Helpers::redirecionar('/painel/perfil');
                return;
            }

            $usuario->nome      = $dados['nome'];
            $usuario->email     = $dados['email'];
            $usuario->cpf       = $this->valorOuNull($dados['cpf'] ?? null);
            $usuario->telefone  = $dados['telefone'] ?? '';
            $usuario->biografia = $dados['biografia'] ?? '';

            if ($usuario->salvar()) {
                Auditoria::atualizar('usuarios', (int) $usuario->id, null, [
                    'nome'  => $usuario->nome,
                    'email' => $usuario->email,
                ]);
                $this->mensagem->sucesso('Dados pessoais atualizados com sucesso.')->mensagemJS('top right')->flash();
            } else {
                $this->mensagem->erro('Erro ao atualizar os seus dados.')->mensagemJS()->flash();
            }

            Helpers::redirecionar('/painel/perfil');
        } catch (Exception $exception) {
            // O detalhe vai para o log; o usuário recebe apenas uma mensagem genérica
            // para não expor SQL, caminhos de arquivos ou mensagens internas.
            ErroHandler::registrarExcecao($exception);
            $this->mensagem->erro('Ocorreu um erro ao atualizar os dados pessoais. Tente novamente.')->mensagemJS('bottom right')->flash();
            Helpers::redirecionar('/painel/perfil');
        }
    }

    /**
     * Processa a atualização do endereço do usuário na área pública.
     *
     * @return void
     */
    public function atualizarEndereco(EnderecoPainelRequest $request): void
    {
        $dados  = $request->validados();
        $model  = new UsuarioModel();
        $logado = UsuarioController::usuario();

        if (!$logado) {
            $this->mensagem->erro('Faça login para editar o seu endereço.')->mensagemJS()->flash();
            Helpers::redirecionar('/admin/login');
            return;
        }

        $usuario = $model->buscarPorId((int) $logado->id);

        if (!$usuario) {
            $this->mensagem->erro('Usuário não encontrado.')->mensagemJS()->flash();
            Helpers::redirecionar('/painel/perfil');
            return;
        }

        $usuario->cep         = $this->valorOuNull($dados['cep'] ?? null);
        $usuario->endereco    = $this->valorOuNull($dados['endereco'] ?? null);
        $usuario->numero      = $this->valorOuNull($dados['numero'] ?? null);
        $usuario->bairro      = $this->valorOuNull($dados['bairro'] ?? null);
        $usuario->cidade      = $this->valorOuNull($dados['cidade'] ?? null);
        $usuario->uf          = $this->valorOuNull($dados['uf'] ?? null);
        $usuario->complemento = $this->valorOuNull($dados['complemento'] ?? null);
        $usuario->observacao  = $this->valorOuNull($dados['observacao'] ?? null);

        if ($usuario->salvar()) {
            Auditoria::atualizar('usuarios', (int) $usuario->id, null, [
                'cep'      => $usuario->cep,
                'endereco' => $usuario->endereco,
                'cidade'   => $usuario->cidade,
                'uf'       => $usuario->uf,
            ]);
            $this->mensagem->sucesso('Endereço atualizado com sucesso.')->mensagemJS()->flash();
        } else {
            $this->mensagem->erro('Erro ao atualizar o seu endereço.')->mensagemJS()->flash();
        }

        Helpers::redirecionar('/painel/perfil');
    }

    /**
     * Processa a troca de senha do usuário logado na área pública.
     *
     * @return void
     */
    public function senha(SenhaPainelRequest $request): void
    {
        $dados   = $request->validados();
        $model   = new UsuarioModel();
        $logado  = UsuarioController::usuario();

        if (!$logado) {
            $this->mensagem->erro('Faça login para alterar a sua senha.')->mensagemJS()->flash();
            Helpers::redirecionar('/admin/login');
            return;
        }

        $usuario = $model->buscarPorId((int) $logado->id);

        if (!$usuario) {
            $this->mensagem->erro('Usuário não encontrado.')->mensagemJS()->flash();
            Helpers::redirecionar('/painel/perfil');
            return;
        }

        if (!Helpers::verificarSenha($dados['senha_atual'], $usuario->senha)) {
            $this->mensagem->erro('A senha atual informada está incorreta.')->mensagemJS()->flash();
            Helpers::redirecionar('/painel/perfil');
            return;
        }

        if ($model->atualizarSenha((int) $usuario->id, $dados['senha_nova'])) {
            Auditoria::atualizar('usuarios', (int) $usuario->id, null, ['senha_alterada' => true]);
            $this->mensagem->sucesso('Senha alterada com sucesso.')->mensagemJS()->flash();
        } else {
            $this->mensagem->erro('Erro ao alterar a senha.')->mensagemJS()->flash();
        }

        Helpers::redirecionar('/painel/perfil');
    }

    /**
     * Processa a atualização do avatar do usuário logado na área pública.
     *
     * @return void
     */
    public function avatar(Request $request): void
    {
        $logado = UsuarioController::usuario();

        if (!$logado) {
            $this->mensagem->aviso('Faça login para acessar o seu painel.')->mensagemJS()->flash();
            Helpers::redirecionar('/admin/login');
            return;
        }

        if (!$request->hasFile('avatar')) {
            $this->mensagem->erro('Selecione uma imagem para o avatar.')->mensagemJS()->flash();
            Helpers::redirecionar('/painel/perfil');
            return;
        }

        $model   = new UsuarioModel();
        $usuario = $model->buscarPorId((int) $logado->id);

        if (!$usuario) {
            $this->mensagem->erro('Usuário não encontrado.')->mensagemJS()->flash();
            Helpers::redirecionar('/painel/perfil');
            return;
        }

        $novoCaminho = $this->processarUploadAvatar($request->file('avatar'));

        if (!$novoCaminho) {
            Helpers::redirecionar('/painel/perfil');
            return;
        }

        $this->removerAvatarFisico($usuario->avatar);

        if ($model->atualizarAvatar($usuario->id, $novoCaminho)) {
            Auditoria::atualizar('usuarios', (int) $usuario->id, null, ['avatar' => $novoCaminho]);
            $this->mensagem->sucesso('Avatar atualizado com sucesso.')->mensagemJS()->flash();
        } else {
            $this->mensagem->erro('Erro ao atualizar o avatar.')->mensagemJS()->flash();
        }

        Helpers::redirecionar('/painel/perfil');
    }

    /**
     * Consulta o endereço de um CEP na API ViaCEP e devolve em JSON.
     *
     * @param string $cep
     * @return void
     */
    public function buscarCep(string $cep): void
    {
        header('Content-Type: application/json; charset=utf-8');

        $endereco = (new ViaCep())->buscar($cep);

        if ($endereco === null) {
            echo json_encode([
                'sucesso' => false,
                'mensagem' => 'Não foi possível localizar o endereço para este CEP.',
            ]);
            exit;
        }

        echo json_encode([
            'sucesso'   => true,
            'cep'       => $endereco['cep'] ?? null,
            'logradouro' => $endereco['logradouro'] ?? null,
            'bairro'    => $endereco['bairro'] ?? null,
            'cidade'    => $endereco['localidade'] ?? null,
            'uf'        => $endereco['uf'] ?? null,
        ]);
        exit;
    }

    /**
     * Converte um valor vazio em null (campos de endereço são opcionais).
     *
     * @param mixed $valor
     * @return string|null
     */
    private function valorOuNull(mixed $valor): ?string
    {
        $valor = trim((string) $valor);
        return $valor === '' ? null : $valor;
    }

    /**
     * Processa o upload da imagem de avatar usando a classe Upload.
     * Converte para WebP e recorta em formato quadrado, ideal para avatares.
     *
     * @param array|null $file
     * @return string|null
     */
    private function processarUploadAvatar(?array $file): ?string
    {
        if (empty($file)) {
            $this->mensagem->erro('Nenhuma imagem foi enviada.')->mensagemJS()->flash();
            return null;
        }

        $upload = new Upload();

        $upload
            ->arquivo($file)
            ->diretorio(dirname(__DIR__, 2) . '/uploads')
            ->subDiretorio('avatares')
            ->tamanhoMaximo(3)      // 3MB
            ->formato('webp')
            ->qualidade(85)
            ->cortar(320, 320)      // recorte quadrado, ideal para avatar
            ->enviar();

        if (!$upload->sucesso()) {
            $this->mensagem->erro($upload->erro() ?? 'Erro ao fazer upload do avatar.')->mensagemJS()->flash();
            return null;
        }

        return self::DIRETORIO_AVATARES . '/' . $upload->nomeArquivo();
    }

    /**
     * Remove fisicamente o arquivo de avatar anterior, se existir.
     *
     * @param string|null $caminhoRelativo
     * @return void
     */
    private function removerAvatarFisico(?string $caminhoRelativo): void
    {
        if (empty($caminhoRelativo)) {
            return;
        }

        $caminhoFisico = dirname(__DIR__, 2) . $caminhoRelativo;

        if (file_exists($caminhoFisico) && is_file($caminhoFisico)) {
            unlink($caminhoFisico);
        }
    }
}
