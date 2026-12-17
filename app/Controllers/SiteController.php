<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Email;
use App\Core\FormErros;
use App\Core\Helpers;
use App\Core\Request;
use App\Core\Throttle;
use App\Models\CarouselModel;
use App\Models\CategoriaModel;
use App\Models\ConfiguracaoModel;
use App\Models\ContatoModel;
use App\Models\MenuModel;
use App\Models\NotificacaoModel;
use App\Models\PaginaModel;
use App\Models\PostModel;
use App\Models\RedeSocialModel;

class SiteController extends Controller
{
    /**
     * Quantidade de posts por página usada quando a configuração não existe
     * ou está inválida.
     */
    private const POSTS_POR_PAGINA_PADRAO = 12;

    public function __construct()
    {
        parent::__construct('templates/site/views/');
    }


    /**
     * Home do site: posts publicados paginados.
     *
     * @return void
     */
    public function index(): void
    {
        $porPagina = $this->postsPorPagina();
        $pagina    = max(1, (int) $this->entrada('pagina', 1));
        $paginador = (new PostModel())->paginarPublicados($porPagina, $pagina);

        if ($paginador->total() > 0 && $paginador->currentPage() > $paginador->lastPage()) {
            $this->redirecionar($this->urlPagina('/', $paginador->lastPage()));
        }

        $dados = $this->carregarDadosComuns();
        $dados['posts']          = $paginador->items();
        $dados['paginador']      = $paginador;
        $dados['queryPaginacao'] = $this->queryPaginacao();
        $dados['carousels']      = (new CarouselModel())->buscarCarousel();

        echo $this->template->renderizar('index.html', array_merge([
            'titulo'    => 'Bem-vindo ao blog',
            'subtitulo' => 'Últimos artigos publicados',
        ], $dados));
    }

    /**
     * Processa a pesquisa assíncrona de posts (chamada via AJAX).
     *
     * @return void
     */
    public function pesquisar(Request $request): void
    {
        if (!$request->isPost()) {
            http_response_code(405);
            return;
        }

        $termo = trim((string) $request->input('termo', ''));

        if ($termo === '') {
            return;
        }

        $resultados = (new PostModel())->pesquisarTermo($termo);

        echo $this->template->renderizar('_fragmentos/pesquisa-resultados.html', [
            'posts' => $resultados,
        ]);
    }



    /**
     * Lista os posts publicados, paginados conforme a configuração do sistema.
     *
     * @return void
     */
    public function posts(): void
    {
        $porPagina = $this->postsPorPagina();
        $pagina    = max(1, (int) $this->entrada('pagina', 1));
        $paginador = (new PostModel())->paginarPublicados($porPagina, $pagina);

        if ($paginador->total() > 0 && $paginador->currentPage() > $paginador->lastPage()) {
            $this->redirecionar($this->urlPagina('/posts', $paginador->lastPage()));
        }

        $dados = $this->carregarDadosComuns();
        $dados['posts']     = $paginador->items();
        $dados['paginador'] = $paginador;
        $dados['queryPaginacao'] = $this->queryPaginacao();

        echo $this->template->renderizar('posts/index.html', array_merge([
            'titulo'    => 'Todos os posts',
            'subtitulo' => 'Confira todo o nosso conteúdo publicado',
        ], $dados));
    }

    /**
     * Monta a URL de uma página da listagem, preservando os parâmetros
     * de paginação relevantes da requisição.
     *
     * @param string $rota
     * @param int $pagina
     * @return string
     */
    private function urlPagina(string $rota, int $pagina): string
    {
        $rota  = '/' . trim($rota, '/');
        $query = $this->queryPaginacao();

        return $rota . ($query === '' ? '?' : "?{$query}&") . "pagina={$pagina}";
    }

    /**
     * Quantidade de posts por página definida em configuracoes (grupo sistema).
     *
     * @return int
     */
    private function postsPorPagina(): int
    {
        $padrao = self::POSTS_POR_PAGINA_PADRAO;
        $valor  = ConfiguracaoModel::obter('posts_por_pagina', $padrao);
        $valor  = is_numeric($valor) ? (int) $valor : $padrao;

        $padrao = $valor > 0 ? min($valor, 50) : self::POSTS_POR_PAGINA_PADRAO;

        // Permite ?por_pagina= para ajustar a listagem, sempre limitado ao teto.
        $porPagina = (int) $this->entrada('por_pagina', 0);

        return $porPagina > 0 ? min($porPagina, 50) : $padrao;
    }

    /**
     * Query string da requisição sem o parâmetro de paginação, mantendo
     * apenas o que a listagem realmente usa.
     *
     * Espelhar `$_GET` inteiro faria os links carregarem parâmetros
     * aleatórios; a lista pública só respeita `por_pagina`.
     *
     * @return string
     */
    private function queryPaginacao(): string
    {
        $porPagina = (int) ($_GET['por_pagina'] ?? 0);

        if ($porPagina <= 0 || $porPagina > 50) {
            return '';
        }

        return http_build_query(['por_pagina' => $porPagina]);
    }


    /**
     * Exibe um post pelo slug.
     *
     * @param string $slug
     * @return void
     */
    public function post(string $slug): void
    {
        $postModel = new PostModel();
        $post      = $postModel->buscarPorSlug($slug);

        if (!$post) {
            $this->erro404();
            return;
        }

        $dados  = $this->carregarDadosComuns();
        $dados['posts'] = (new PostModel())->buscarTudo();

        echo $this->template->renderizar('posts/detalhes.html', array_merge([
            'titulo'    => "Detalhes do Post: {$post->titulo}",
            'subtitulo' => 'Subtítulo da página de detalhes do post',
            'post'      => $post,
        ], $dados));
    }

    /**
     * Lista todas as categorias ativas do blog.
     *
     * @return void
     */
    public function categorias(): void
    {
        $dados = $this->carregarDadosComuns();
        $dados['categorias'] = (new CategoriaModel())->buscarTudo();

        echo $this->template->renderizar('categorias/index.html', array_merge([
            'titulo'    => 'Categorias',
            'subtitulo' => 'Explore o conteúdo por categoria',
        ], $dados));
    }


    /**
     * Exibe uma categoria e seus posts publicados.
     *
     * A categoria é resolvida pelo slug: `/categoria/tecnologia`.
     *
     * @param string $slug
     * @return void
     */
    public function categoria(string $slug): void
    {
        $categoriaModel = new CategoriaModel();
        $categoria      = $categoriaModel->buscarPorSlug($slug);

        if (!$categoria) {
            $this->erro404();
            return;
        }

        $dados = $this->carregarDadosComuns();
        $dados['posts']     = (new PostModel())->buscarPorCategoria((int) $categoria->id);
        $dados['categoria'] = $categoria;

        echo $this->template->renderizar('categorias/detalhes.html', array_merge([
            'titulo'    => "Categoria: {$categoria->nome}",
            'subtitulo' => 'Posts publicados nesta categoria',
        ], $dados));
    }

    /**
     * Página institucional "Sobre", montada a partir do conteúdo gerido no admin.
     *
     * Usa a página com o layout `sobre`; se não houver nenhuma, cai para a
     * página de slug `sobre-mim`.
     *
     * @return void
     */
    public function sobre(): void
    {
        $paginaModel = new PaginaModel();
        $pagina      = $paginaModel->buscarPorTemplate('sobre')
            ?? $paginaModel->buscarPorSlug('sobre-mim');

        $dados = $this->carregarDadosComuns();
        $dados['pagina'] = $pagina;

        echo $this->template->renderizar('sobre.html', array_merge([
            'titulo'    => $pagina?->titulo ?? 'Sobre',
            'subtitulo' => 'Conheça um pouco mais sobre o nosso blog',
        ], $dados));
    }

    /**
     * Exibe uma página institucional pela URL `/pagina/{slug}`.
     *
     * O layout usado depende do campo `template` da página.
     *
     * @param string $slug
     * @return void
     */
    public function pagina(string $slug): void
    {
        $pagina = (new PaginaModel())->buscarPorSlug($slug);

        if (!$pagina) {
            $this->erro404();
            return;
        }

        $template = match ($pagina->template) {
            'sobre'   => 'sobre.html',
            'contato' => 'contato.html',
            'livre'   => 'pagina_livre.html',
            default   => 'pagina.html',
        };

        $dados = $this->carregarDadosComuns();
        $dados['pagina'] = $pagina;

        echo $this->template->renderizar($template, array_merge([
            'titulo'    => $pagina->titulo,
            'subtitulo' => (string) ($pagina->resumo ?? ''),
        ], $dados));
    }

    /**
     * Exibe o formulário de contato e processa o envio (POST).
     *
     * @param Request $request
     * @return void
     */
    public function contato(Request $request): void
    {
        if ($request->isPost()) {
            if (!Throttle::permitido('contato')) {
                $this->mensagem->erro('Muitas tentativas de envio. Aguarde alguns minutos e tente novamente.')->flash();
                Helpers::redirecionar('/contato');
                return;
            }

            $valido = $request->validar([
                'nome'     => 'required|string|max:150',
                'email'    => 'required|email|max:150',
                'telefone' => 'nullable|max:30',
                'assunto'  => 'required|string|max:255',
                'mensagem' => 'required|string|min:10|max:5000',
            ]);

            if (!$valido) {
                FormErros::guardar($request->erros(), $request->todas());
                $this->mensagem->erro('Verifique os campos do formulário de contato.')->flash();
                Helpers::redirecionar('/contato');
                return;
            }

            $dados = $request->validados();

            $contato = new ContatoModel();
            $contato->fill([
                'nome'     => $dados['nome'],
                'email'    => $dados['email'],
                'telefone' => $dados['telefone'] ?? null,
                'assunto'  => $dados['assunto'],
                'mensagem' => $dados['mensagem'],
                'lido'     => 0,
            ]);

            if ($contato->salvar()) {
                try {
                    NotificacaoModel::criarNotificacao(
                        'Novo contato recebido',
                        $dados['nome'] . ' enviou uma mensagem: ' . $dados['assunto'],
                        'primary',
                        '/admin/contato/detalhes/' . $contato->id
                    );
                } catch (\Throwable $e) {
                    error_log('[Notificacao] Falha ao registrar novo contato: ' . $e->getMessage());
                }

                $email = (new Email())
                    ->para(EMAIL_CONTATO)
                    ->responderPara($dados['email'], $dados['nome'])
                    ->assunto('Novo contato pelo site: ' . $dados['assunto'])
                    ->renderizar('email_templates/contato.html', $dados);

                if (!$email->enviar()) {
                    error_log('[Email] Falha no envio do contato: ' . $email->erro());
                }

                Throttle::registrar('contato');
                $this->mensagem->sucesso('Mensagem enviada com sucesso! Entraremos em contato em breve.')->flash();
            } else {
                $this->mensagem->erro('Erro ao enviar a mensagem. Tente novamente.')->flash();
            }

            Helpers::redirecionar('/contato');
            return;
        }

        $paginaModel = new PaginaModel();
        $pagina      = $paginaModel->buscarPorTemplate('contato')
            ?? $paginaModel->buscarPorSlug('contato');

        $dados = $this->carregarDadosComuns();
        $dados['pagina'] = $pagina;

        echo $this->template->renderizar('contato.html', array_merge([
            'titulo'    => $pagina?->titulo ?? 'Contato',
            'subtitulo' => 'Fale conosco',
        ], $dados));
    }

    /**
     * Retorna a página 404.
     *
     * @return void
     */
    public function erro404(): void
    {
        http_response_code(404);

        echo $this->template->renderizar('erro404.html', array_merge([
            'titulo' => 'Página não encontrada',
        ], $this->carregarDadosComuns()));
    }

    /**
     * Retorna o robots.txt dinâmico com a URL do sitemap.
     *
     * @return void
     */
    public function robots(): void
    {
        header('Content-Type: text/plain; charset=UTF-8');

        $base = Helpers::url();

        echo "User-agent: *" . PHP_EOL;
        echo "Allow: /" . PHP_EOL;
        echo "Disallow: /admin" . PHP_EOL;
        echo "" . PHP_EOL;
        echo "Sitemap: {$base}/sitemap.xml" . PHP_EOL;
    }

    /**
     * Gera o sitemap.xml com as páginas estáticas, posts publicados,
     * categorias e páginas institucionais.
     *
     * @return void
     */
    public function sitemap(): void
    {
        header('Content-Type: application/xml; charset=UTF-8');

        $base       = Helpers::url();
        $posts      = (new PostModel())->buscarParaSitemap();
        $categorias = (new CategoriaModel())->buscarAtivas();
        $paginas    = (new PaginaModel())->buscarPublicadas();

        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . PHP_EOL;
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . PHP_EOL;

        $estaticas = [
            ''          => '0.9',
            'posts'     => '0.8',
            'categorias' => '0.7',
            'sobre-nos' => '0.6',
            'contato'   => '0.5',
        ];

        foreach ($estaticas as $rota => $prioridade) {
            $url = $rota === '' ? $base : $base . '/' . $rota;
            $xml .= '  <url>' . PHP_EOL;
            $xml .= '    <loc>' . htmlspecialchars($url, ENT_XML1, 'UTF-8') . '</loc>' . PHP_EOL;
            $xml .= '    <priority>' . $prioridade . '</priority>' . PHP_EOL;
            $xml .= '  </url>' . PHP_EOL;
        }

        foreach ($categorias as $categoria) {
            $xml .= '  <url>' . PHP_EOL;
            $xml .= '    <loc>' . htmlspecialchars("{$base}/categoria/{$categoria->slug}", ENT_XML1, 'UTF-8') . '</loc>' . PHP_EOL;
            $xml .= '    <priority>0.7</priority>' . PHP_EOL;
            $xml .= '  </url>' . PHP_EOL;
        }

        foreach ($paginas as $pagina) {
            // Páginas "Sobre" e "Contato" já possuem URL própria (/sobre-nos e /contato)
            if (in_array($pagina->template, ['sobre', 'contato'], true)) {
                continue;
            }

            $xml .= '  <url>' . PHP_EOL;
            $xml .= '    <loc>' . htmlspecialchars("{$base}/pagina/{$pagina->slug}", ENT_XML1, 'UTF-8') . '</loc>' . PHP_EOL;
            $xml .= '    <priority>0.5</priority>' . PHP_EOL;
            $xml .= '  </url>' . PHP_EOL;
        }

        foreach ($posts as $post) {
            $lastmod = $post->publicado_em ? date('c', strtotime($post->publicado_em)) : date('c');
            $xml .= '  <url>' . PHP_EOL;
            $xml .= '    <loc>' . htmlspecialchars("{$base}/post/{$post->slug}", ENT_XML1, 'UTF-8') . '</loc>' . PHP_EOL;
            $xml .= '    <lastmod>' . $lastmod . '</lastmod>' . PHP_EOL;
            $xml .= '    <priority>0.8</priority>' . PHP_EOL;
            $xml .= '  </url>' . PHP_EOL;
        }

        $xml .= '</urlset>';

        echo $xml;
    }

    /**
     * Dados comuns exibidos em todas as páginas do site.
     *
     * Tudo o que aparece no cabeçalho, na sidebar e no rodapé é gerido no
     * painel administrativo: menus (header/footer), redes sociais e o grupo
     * de configurações do rodapé.
     *
     * @return array
     */
    private function carregarDadosComuns(): array
    {
        $menuModel  = new MenuModel();
        $menuTopo   = $menuModel->buscarAtivoPorLocalizacao('header');
        $menuRodape = $menuModel->buscarAtivoPorLocalizacao('footer');

        $configModel = new ConfiguracaoModel();
        $config      = array_merge(
            $configModel->grupo('geral'),
            $configModel->grupo('rodape'),
            $configModel->grupo('contato')
        );

        return [
            'categoriasAside' => (new CategoriaModel())->buscarCategoriasParaSidebar(),
            'postsAside'      => (new PostModel())->buscarPostsParaSidebar(),
            'categoriasLista' => (new CategoriaModel())->buscarTudo(),
            'redesSociais'    => (new RedeSocialModel())->buscarAtivas(),
            'menuTopo'        => $menuTopo ? $menuModel->arvoreDeItens((int) $menuTopo->id) : [],
            'menuRodape'      => $menuRodape ? $menuModel->arvoreDeItens((int) $menuRodape->id) : [],
            'config'          => $config,
        ];
    }
}
