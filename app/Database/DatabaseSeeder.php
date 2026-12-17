<?php

namespace App\Database;

use PDO;
use Exception;
use DateTime;

class DatabaseSeeder
{
    use ProgressoInterface;

    private PDO $db;

    /**
     * Quando true, gera imagens de demonstração (capas de posts, carousels e
     * avatares) durante a população do banco.
     */
    private bool $gerarImagens = false;

    public function __construct($host = null, $db = null, $user = null, $pass = null, $port = null)
    {
        $host = $host ?? (defined('DB_HOST') ? DB_HOST : 'localhost');
        $db = $db ?? (defined('DB_NAME') ? DB_NAME : 'database_meu_blog');
        $user = $user ?? (defined('DB_USER') ? DB_USER : 'root');
        $pass = $pass ?? (defined('DB_PASS') ? DB_PASS : '');
        $port = $port ?? (defined('DB_PORT') ? DB_PORT : '3306');

        $this->db = new PDO("mysql:host=$host;port=$port;dbname=$db;charset=utf8mb4", $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
    }


    /**
     * Ponto de entrada do seeder.
     *
     * @param bool $producao     true = cria apenas o administrador e os dados
     *                           essenciais; false = popula todos os dados de
     *                           demonstração (teste).
     * @param bool $gerarImagens true = cria arquivos de imagem para posts,
     *                           carousels e avatares.
     */
    public function preencherBancoDados(bool $producao = false, bool $gerarImagens = false): void
    {
        $this->gerarImagens = $gerarImagens;

        $this->iniciarInterface('Populando o banco de dados', 'Configurando o ambiente do blog, aguarde um momento...');

        $this->mensagem("🚀 Iniciando população do banco de dados...", "info");

        try {
            $this->db->exec("SET FOREIGN_KEY_CHECKS = 0");

            $tables = [
                'usuario_niveis',
                'nivel_permissoes',
                'permissoes',
                'niveis_acesso',
                'comentarios',
                'favoritos',
                'anexos',
                'historico_posts',
                'post_categoria',
                'post_tags',
                'post_midias',
                'seo',
                'logs_atividade',
                'auditoria',
                'posts',
                'categorias',
                'posts_status',
                'tags',
                'midias',
                'menus_itens',
                'menus',
                'carousels',
                'redes_sociais',
                'newsletter',
                'contatos',
                'paginas',
                'configuracoes',
                'usuarios'
            ];

            foreach ($tables as $table) {
                $this->db->exec("TRUNCATE TABLE {$table}");
            }

            $this->db->exec("SET FOREIGN_KEY_CHECKS = 1");
            $this->mensagem("🧹 Banco de dados limpo com sucesso!", "success");

            // Seeders individuais
            // Estrutura essencial (RBAC, status, menus) — sempre executados
            $this->seedNiveisAcesso();
            $this->seedPermissoes();
            $this->seedNivelPermissoes();
            $this->seedPostsStatus();
            $this->seedMenusEMenusItens();

            if ($producao) {
                // Modo produção: cria somente o usuário administrador e seus vínculos,
                // sem nenhum dado fake (posts, comentários, newsletter, etc.).
                $this->seedUsuarioProducao();
                $this->seedRedesSociais();
                $this->seedPaginasEConfigs();
            } else {
                // Modo desenvolvimento: popula com dados de demonstração completos.
                $this->seedUsuarios();
                $this->seedUsuarioNiveis();
                $this->seedPaginasEConfigs();
                $this->seedCategorias();
                $this->seedPosts();
                $this->seedTags();
                $this->seedPostCategoriasETags();
                $this->seedMidias();
                $this->seedPostMidias();
                $this->seedComentarios();
                $this->seedCarousels();
                $this->seedRedesSociais();
                $this->seedNewsletter();
                $this->seedContatos();
                $this->seedNotificacoes();
                $this->seedSeo();
                $this->seedFavoritos();
                $this->seedAnexos();
                $this->seedHistoricoPosts();
                $this->seedLogsEAuditoria();
            }

            if ($this->gerarImagens) {
                $this->seedImagens();
            }

            $this->mensagem("✨ População do banco finalizada com sucesso total!", "success");
            $this->sucesso = true;
            $this->mensagemSucesso = $producao
                ? 'Parabéns o banco de dados foi preparado e pronto para uso'
                : 'Parabéns o banco de dados foi populado e pronto para uso';
        } catch (Exception $e) {
            $this->mensagem("❌ Erro ao popular banco de dados: " . $e->getMessage(), "error");
        }

        $this->finalizarInterface();
    }

    /**
     * Gera apenas as imagens de demonstração, sem apagar nem repopular os
     * demais dados. Atualiza os caminhos de capa dos posts, imagens dos
     * carousels e avatares já existentes no banco.
     */
    public function gerarImagensDemonstracao(): void
    {
        $this->gerarImagens = true;

        $this->iniciarInterface('Gerando imagens de demonstração', 'Criando capas de posts, carousels e avatares...');

        try {
            $this->seedImagens();
            $this->sucesso = true;
            $this->mensagemSucesso = 'Imagens de demonstração geradas com sucesso.';
        } catch (Exception $e) {
            $this->mensagem('❌ Erro ao gerar imagens: ' . $e->getMessage(), 'error');
        }

        $this->finalizarInterface();
    }

    /**
     * Gera os arquivos de imagem de demonstração e atualiza os caminhos no
     * banco: capa dos posts, imagens dos carousels e avatar dos usuários.
     *
     * Recomendado apenas em ambiente de desenvolvimento/teste.
     */
    private function seedImagens(): void
    {
        if (!function_exists('imagecreatetruecolor')) {
            $this->mensagem("⚠️ A extensão GD não está disponível; imagens não foram geradas.", "error");

            return;
        }

        $this->mensagem("🖼️ Gerando imagens de demonstração (posts, carousels e avatares)...", "info");

        $paletas = [
            ['#4f46e5', '#9333ea'],
            ['#0ea5e9', '#2563eb'],
            ['#f97316', '#db2777'],
            ['#10b981', '#0d9488'],
            ['#ef4444', '#f59e0b'],
            ['#6366f1', '#ec4899'],
            ['#14b8a6', '#3b82f6'],
        ];

        $geradas = 0;

        // Avatares dos usuários
        $usuarios = $this->db->query("SELECT id FROM usuarios")->fetchAll(PDO::FETCH_ASSOC);
        $atualizarAvatar = $this->db->prepare("UPDATE usuarios SET avatar = ? WHERE id = ?");

        foreach ($usuarios as $usuario) {
            $id = (int) $usuario['id'];
            $caminho = '/uploads/avatares/avatar-' . $id . '.jpg';
            $paleta = $paletas[$id % count($paletas)];

            if ($this->criarImagemDemo($caminho, 256, 256, 'Avatar ' . $id, $paleta[0], $paleta[1])) {
                $atualizarAvatar->execute([$caminho, $id]);
                $geradas++;
            }
        }

        // Capa (imagem destacada) dos posts
        $posts = $this->db->query("SELECT id FROM posts")->fetchAll(PDO::FETCH_ASSOC);
        $atualizarPost = $this->db->prepare("UPDATE posts SET imagem_destacada = ? WHERE id = ?");

        foreach ($posts as $post) {
            $id = (int) $post['id'];
            $caminho = '/uploads/posts/post-' . $id . '/capa_post_' . $id . '_' . time() . '.jpg';
            $paleta = $paletas[$id % count($paletas)];

            if ($this->criarImagemDemo($caminho, 1280, 720, 'Post ' . $id, $paleta[0], $paleta[1])) {
                $atualizarPost->execute([$caminho, $id]);
                $geradas++;
            }
        }

        // Imagens dos carousels
        $carousels = $this->db->query("SELECT id FROM carousels")->fetchAll(PDO::FETCH_ASSOC);
        $atualizarCarousel = $this->db->prepare("UPDATE carousels SET imagem = ? WHERE id = ?");

        foreach ($carousels as $carousel) {
            $id = (int) $carousel['id'];
            $caminho = '/uploads/carousels/carousel-' . $id . '.jpg';
            $paleta = $paletas[$id % count($paletas)];

            if ($this->criarImagemDemo($caminho, 1920, 900, 'Carousel ' . $id, $paleta[0], $paleta[1])) {
                $atualizarCarousel->execute([$caminho, $id]);
                $geradas++;
            }
        }

        // Arquivos da biblioteca de mídias (usados nos posts)
        $midias = $this->db->query("SELECT id, caminho, largura, altura FROM midias")->fetchAll(PDO::FETCH_ASSOC);

        foreach ($midias as $midia) {
            $id = (int) $midia['id'];
            $caminho = (string) $midia['caminho'];

            if ($caminho === '') {
                continue;
            }

            $largura = (int) ($midia['largura'] ?: 1280);
            $altura = (int) ($midia['altura'] ?: 720);
            $paleta = $paletas[$id % count($paletas)];

            if ($this->criarImagemDemo($caminho, $largura, $altura, 'Midia ' . $id, $paleta[0], $paleta[1])) {
                $geradas++;
            }
        }

        $this->mensagem("✅ {$geradas} imagem(ns) de demonstração gerada(s)!", "success");
    }

    /**
     * Cria uma imagem JPEG/PNG com degradê e um rótulo central.
     *
     * @param string $caminhoRelativo Caminho iniciado em / (ex.: /uploads/...).
     * @return bool true quando o arquivo é gravado com sucesso.
     */
    private function criarImagemDemo(string $caminhoRelativo, int $largura, int $altura, string $texto, string $corInicio, string $corFim): bool
    {
        if (!function_exists('imagecreatetruecolor')) {
            return false;
        }

        $largura = max(1, min($largura, 1920));
        $altura = max(1, min($altura, 1080));

        $absoluto = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR
            . ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $caminhoRelativo), DIRECTORY_SEPARATOR);
        $diretorio = dirname($absoluto);

        if (!is_dir($diretorio) && !@mkdir($diretorio, 0775, true) && !is_dir($diretorio)) {
            return false;
        }

        $imagem = imagecreatetruecolor($largura, $altura);

        if ($imagem === false) {
            return false;
        }

        [$r1, $g1, $b1] = $this->corHex($corInicio);
        [$r2, $g2, $b2] = $this->corHex($corFim);

        for ($y = 0; $y < $altura; $y++) {
            $t = $altura > 1 ? $y / ($altura - 1) : 0;
            $cor = imagecolorallocate(
                $imagem,
                (int) round($r1 + ($r2 - $r1) * $t),
                (int) round($g1 + ($g2 - $g1) * $t),
                (int) round($b1 + ($b2 - $b1) * $t)
            );
            imageline($imagem, 0, $y, $largura, $y, $cor);
        }

        $this->desenharRotulo($imagem, $largura, $altura, $texto);

        $extensao = strtolower(pathinfo($absoluto, PATHINFO_EXTENSION));
        $gravou = false;

        if ($extensao === 'png') {
            $gravou = imagepng($imagem, $absoluto);
        } elseif ($extensao === 'webp' && function_exists('imagewebp')) {
            $gravou = imagewebp($imagem, $absoluto, 85);
        } else {
            $gravou = imagejpeg($imagem, $absoluto, 85);
        }

        return $gravou && is_file($absoluto);
    }

    /**
     * Desenha o rótulo centralizado na imagem.
     *
     * Usa uma fonte TrueType quando disponível (texto maior e mais legível) e
     * cai para a fonte nativa do GD caso nenhuma seja encontrada.
     *
     * @param \GdImage|resource $imagem
     */
    private function desenharRotulo($imagem, int $largura, int $altura, string $texto): void
    {
        $texto = trim($this->textoAscii($texto));

        if ($texto === '') {
            return;
        }

        $branco = imagecolorallocate($imagem, 255, 255, 255);

        if ($branco === false) {
            return;
        }

        $fonte = $this->localizarFonte();

        if ($fonte !== null && function_exists('imagettftext')) {
            $tamanho = max(10, (int) round(min($largura, $altura) * 0.09));
            $caixa = @imagettfbbox($tamanho, 0, $fonte, $texto);

            if (is_array($caixa)) {
                $textoLargura = abs($caixa[2] - $caixa[0]);
                $textoAltura = abs($caixa[7] - $caixa[1]);
                $x = (int) (($largura - $textoLargura) / 2);
                $y = (int) (($altura - $textoAltura) / 2 + $textoAltura);

                @imagettftext($imagem, $tamanho, 0, $x, $y, $branco, $fonte, $texto);

                return;
            }
        }

        $fonteNativa = 5;
        $textoLargura = imagefontwidth($fonteNativa) * strlen($texto);
        $textoAltura = imagefontheight($fonteNativa);
        $x = (int) (($largura - $textoLargura) / 2);
        $y = (int) (($altura - $textoAltura) / 2);

        imagestring($imagem, $fonteNativa, $x, $y, $texto, $branco);
    }

    /**
     * Localiza uma fonte TrueType disponível no sistema.
     */
    private function localizarFonte(): ?string
    {
        $candidatos = [
            'C:/Windows/Fonts/arialbd.ttf',
            'C:/Windows/Fonts/arial.ttf',
            '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
            '/Library/Fonts/Arial.ttf',
            '/System/Library/Fonts/Supplemental/Arial.ttf',
        ];

        foreach ($candidatos as $candidato) {
            if (is_file($candidato)) {
                return $candidato;
            }
        }

        return null;
    }

    /**
     * Converte uma cor hexadecimal (#rgb ou #rrggbb) em componentes RGB.
     *
     * @return array{0:int,1:int,2:int}
     */
    private function corHex(string $hex): array
    {
        $hex = ltrim(trim($hex), '#');

        if (strlen($hex) === 3) {
            $hex = preg_replace('/(.)/', '$1$1', $hex);
        }

        if (!is_string($hex) || strlen($hex) !== 6 || !ctype_xdigit($hex)) {
            return [99, 102, 241];
        }

        return [
            (int) hexdec(substr($hex, 0, 2)),
            (int) hexdec(substr($hex, 2, 2)),
            (int) hexdec(substr($hex, 4, 2)),
        ];
    }

    /**
     * Remove acentos para que o rótulo seja desenhado sem caracteres quebrados.
     */
    private function textoAscii(string $texto): string
    {
        $convertido = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texto);

        if (is_string($convertido)) {
            return $convertido;
        }

        return (string) preg_replace('/[^\x20-\x7E]/', '', $texto);
    }

    // ==========================================
    // Seeders de RBAC (Níveis, Permissões, Usuários)
    // ==========================================

    private function seedNiveisAcesso(): void
    {
        $this->mensagem("🔐 Criando níveis de acesso...", "info");
        $niveis = [
            [
                'nome' => 'SuperAdministrador',
                'slug' => 'super_administrador',
                'descricao' => 'Acesso total a todas as funcionalidades do sistema.'
            ],
            [
                'nome' => 'Administrador',
                'slug' => 'administrador',
                'descricao' => 'Acessa 90% das funcionalidades do sistema.'
            ],
            ['nome' => 'Editor', 'slug' => 'editor', 'descricao' => 'Pode gerenciar conteúdos, categorias, tags e moderar comentários.'],
            ['nome' => 'Autor', 'slug' => 'autor', 'descricao' => 'Pode escrever e publicar seus próprios posts.'],
            ['nome' => 'Colaborador', 'slug' => 'colaborador', 'descricao' => 'Pode escrever posts, mas necessita de aprovação para publicação.'],
            ['nome' => 'Assinante', 'slug' => 'assinante', 'descricao' => 'Leitor cadastrado que pode comentar e favoritar posts.']
        ];

        $stmt = $this->db->prepare("INSERT INTO niveis_acesso (nome, slug, descricao) VALUES (?, ?, ?)");
        foreach ($niveis as $nivel) {
            $stmt->execute([$nivel['nome'], $nivel['slug'], $nivel['descricao']]);
        }
        $this->mensagem("✅ Níveis de acesso criados!", "success");
    }

    private function seedPermissoes(): void
    {
        $this->mensagem("🔑 Criando permissões...", "info");
        $permissoes = [
            // Módulo Dashboard - index
            [
                'nome' => 'Acessar Painel Admin',
                'slug' => 'dashboard_index',
                'label_slug' => 'Dashboard Index',
                'modulo' => 'dashboard',
                'descricao' => 'Permite o usuário acessar o painel de administração'
            ],

            // Módulo Dashboard - Graficos
            [
                'nome' => 'Pode ver todos os graficos no painel',
                'slug' => 'dashboard_graficos',
                'label_slug' => 'Dashboard graficos',
                'modulo' => 'dashboard',
                'descricao' => 'Permite o usuário acessar o painel de administração'
            ],
            // Módulo Dashboard - Graficos Usuarios
            [
                'nome' => 'Pode ver todos os graficos no painel',
                'slug' => 'dashboard_grafico_usuarios',
                'label_slug' => 'Dashboard graficos usuarios',
                'modulo' => 'dashboard',
                'descricao' => 'Permite o usuário acessar o painel de administração'
            ],
            // Módulo Dashboard - Graficos Posts
            [
                'nome' => 'Pode ver todos os graficos no painel',
                'slug' => 'dashboard_grafico_posts',
                'label_slug' => 'Dashboard graficos usuarios',
                'modulo' => 'dashboard',
                'descricao' => 'Permite o usuário acessar o painel de administração'
            ],
            // Módulo Dashboard - Graficos Acesso
            [
                'nome' => 'Pode ver todos os graficos no painel',
                'slug' => 'dashboard_grafico_acesso',
                'label_slug' => 'Dashboard graficos acesso',
                'modulo' => 'dashboard',
                'descricao' => 'Permite o usuário acessar o painel de administração'
            ],

            //-------------------------------------------------------------------
            // Módulo Usuários
            [
                'nome' => 'Listagem de Usuários',
                'slug' => 'usuarios_index',
                'label_slug' => 'Usuários Index',
                'modulo' => 'usuarios',
                'descricao' => 'Permite o usuário acessar a listagem de usuários'
            ],

            [
                'nome' => 'Cadastrar Novo Usuário',
                'slug' => 'usuarios_cadastrar',
                'label_slug' => 'Usuários Cadastrar',
                'modulo' => 'usuarios',
                'descricao' => 'Permite o usuário cadastrar um novo usuário'
            ],

            [
                'nome' => 'Salvar no banco os dados do usuário',
                'slug' => 'usuarios_armazenar',
                'label_slug' => 'Usuários Armazenar',
                'modulo' => 'usuarios',
                'descricao' => 'Permite o usuário enviar os dados do usuário para o banco'
            ],

            [
                'nome' => 'Editar Usuário',
                'slug' => 'usuarios_editar',
                'label_slug' => 'Usuários Editar',
                'modulo' => 'usuarios',
                'descricao' => 'Permite o usuário editar um usuário'
            ],

            [
                'nome' => 'Editar Usuário',
                'slug' => 'usuarios_atualizar',
                'label_slug' => 'Usuários Atualizar',
                'modulo' => 'usuarios',
                'descricao' => 'Permite o usuário enviar os dados do usuário para o banco'
            ],

            [
                'nome' => 'Editar Usuário',
                'slug' => 'usuarios_detalhes',
                'label_slug' => 'Usuários Detalhes',
                'modulo' => 'usuarios',
                'descricao' => 'Permite o usuário ver os detalhes de um usuário'
            ],

            [
                'nome' => 'Excluir Usuário',
                'slug' => 'usuarios_deletar',
                'label_slug' => 'Usuários Deletar',
                'modulo' => 'usuarios',
                'descricao' => 'Permite o usuário deletar um usuário'
            ],


            //-------------------------------------------------------------------
            // Módulo Niveis de Acesso
            [
                'nome' => 'Listagem de Níveis de Acesso',
                'slug' => 'niveis_acesso_index',
                'label_slug' => 'Niveis Acesso Index',
                'modulo' => 'niveis_acesso',
                'descricao' => 'Permite o usuário acessar a listagem de níveis de acesso'
            ],

            [
                'nome' => 'Cadastrar Novo Nível de Acesso',
                'slug' => 'niveis_acesso_cadastrar',
                'label_slug' => 'Niveis Acesso Cadastrar',
                'modulo' => 'niveis_acesso',
                'descricao' => 'Permite o usuário cadastrar um novo nível de acesso'
            ],

            [
                'nome' => 'Salvar no banco os dados do nível de acesso',
                'slug' => 'niveis_acesso_armazenar',
                'label_slug' => 'Niveis Acesso Armazenar',
                'modulo' => 'niveis_acesso',
                'descricao' => 'Permite o usuário enviar os dados do nível de acesso para o banco'
            ],

            [
                'nome' => 'Editar Nível de Acesso',
                'slug' => 'niveis_acesso_editar',
                'label_slug' => 'Niveis Acesso Editar',
                'modulo' => 'niveis_acesso',
                'descricao' => 'Permite o usuário editar um nível de acesso'
            ],

            [
                'nome' => 'Editar Nível de Acesso',
                'slug' => 'niveis_acesso_atualizar',
                'label_slug' => 'Niveis Acesso Atualizar',
                'modulo' => 'niveis_acesso',
                'descricao' => 'Permite o usuário enviar os dados do nível de acesso para o banco'
            ],

            [
                'nome' => 'Editar Nível de Acesso',
                'slug' => 'niveis_acesso_detalhes',
                'label_slug' => 'Niveis Acesso Detalhes',
                'modulo' => 'niveis_acesso',
                'descricao' => 'Permite o usuário ver os detalhes de um nível de acesso'
            ],

            [
                'nome' => 'Excluir Nível de Acesso',
                'slug' => 'niveis_acesso_deletar',
                'label_slug' => 'Niveis Acesso Deletar',
                'modulo' => 'niveis_acesso',
                'descricao' => 'Permite o usuário deletar um nível de acesso'
            ],


            //-------------------------------------------------------------------
            // Módulo Permissões
            [
                'nome' => 'Listagem de Permissões',
                'slug' => 'permissoes_index',
                'label_slug' => 'Permissões Index',
                'modulo' => 'permissoes',
                'descricao' => 'Permite o usuário acessar a listagem de permissões'
            ],

            [
                'nome' => 'Cadastrar Nova Permissões',
                'slug' => 'permissoes_cadastrar',
                'label_slug' => 'Permissões Cadastrar',
                'modulo' => 'permissoes',
                'descricao' => 'Permite o usuário cadastrar uma nova permissão'
            ],

            [
                'nome' => 'Salvar no banco os dados da permissão',
                'slug' => 'permissoes_armazenar',
                'label_slug' => 'Permissões Visualizar',
                'modulo' => 'permissoes',
                'descricao' => 'Permite o usuário enviar os dados da permissão para o banco'
            ],

            [
                'nome' => 'Editar Permissão',
                'slug' => 'permissoes_editar',
                'label_slug' => 'Permissões Editar',
                'modulo' => 'permissoes',
                'descricao' => 'Permite o usuário editar uma permissão'
            ],

            [
                'nome' => 'Editar Permissão',
                'slug' => 'permissoes_atualizar',
                'label_slug' => 'Permissões Atualizar',
                'modulo' => 'permissoes',
                'descricao' => 'Permite o usuário enviar os dados da permissão para o banco'
            ],

            [
                'nome' => 'Editar Permissão',
                'slug' => 'permissoes_detalhes',
                'label_slug' => 'Permissões Detalhes',
                'modulo' => 'permissoes',
                'descricao' => 'Permite o usuário ver os detalhes de uma permissão'
            ],

            [
                'nome' => 'Excluir Permissão',
                'slug' => 'permissoes_deletar',
                'label_slug' => 'Permissões Deletar',
                'modulo' => 'permissoes',
                'descricao' => 'Permite o usuário deletar uma permissão'
            ],

            //-------------------------------------------------------------------
            // Módulo Posts
            [
                'nome' => 'Listagem de Posts',
                'slug' => 'posts_index',
                'label_slug' => 'Posts Index',
                'modulo' => 'posts',
                'descricao' => 'Permite o usuário acessar a listagem de posts'
            ],

            [
                'nome' => 'Cadastrar Novo Post',
                'slug' => 'posts_cadastrar',
                'label_slug' => 'Posts Cadastrar',
                'modulo' => 'posts',
                'descricao' => 'Permite o usuário cadastrar um novo post'
            ],

            [
                'nome' => 'Salvar no banco os dados do post',
                'slug' => 'posts_armazenar',
                'label_slug' => 'Posts Armazenar',
                'modulo' => 'posts',
                'descricao' => 'Permite o usuário enviar os dados do post para o banco'
            ],

            [
                'nome' => 'Editar Post',
                'slug' => 'posts_editar',
                'label_slug' => 'Posts Editar',
                'modulo' => 'posts',
                'descricao' => 'Permite o usuário editar um post'
            ],

            [
                'nome' => 'Editar Post',
                'slug' => 'posts_atualizar',
                'label_slug' => 'Posts Atualizar',
                'modulo' => 'posts',
                'descricao' => 'Permite o usuário enviar os dados do post para o banco'
            ],

            [
                'nome' => 'Editar Post',
                'slug' => 'posts_detalhes',
                'label_slug' => 'Posts Detalhes',
                'modulo' => 'posts',
                'descricao' => 'Permite o usuário ver os detalhes de um post'
            ],

            [
                'nome' => 'Excluir Post',
                'slug' => 'posts_deletar',
                'label_slug' => 'Posts Deletar',
                'modulo' => 'posts',
                'descricao' => 'Permite o usuário deletar um post'
            ],

            //-------------------------------------------------------------------
            // Módulo Posts — Fluxo Editorial
            //-------------------------------------------------------------------
            [
                'nome' => 'Visualizar Posts',
                'slug' => 'posts_visualizar',
                'label_slug' => 'Posts Visualizar',
                'modulo' => 'posts',
                'descricao' => 'Permite listar e abrir os posts'
            ],

            [
                'nome' => 'Criar Posts',
                'slug' => 'posts_criar',
                'label_slug' => 'Posts Criar',
                'modulo' => 'posts',
                'descricao' => 'Permite criar posts e rascunhos'
            ],

            [
                'nome' => 'Editar os próprios Posts',
                'slug' => 'posts_editar_proprio',
                'label_slug' => 'Posts Editar Proprio',
                'modulo' => 'posts',
                'descricao' => 'Permite editar os posts de própria autoria'
            ],

            [
                'nome' => 'Editar qualquer Post',
                'slug' => 'posts_editar_todos',
                'label_slug' => 'Posts Editar Todos',
                'modulo' => 'posts',
                'descricao' => 'Permite editar posts de qualquer autor'
            ],

            [
                'nome' => 'Excluir os próprios Posts',
                'slug' => 'posts_excluir_proprio',
                'label_slug' => 'Posts Excluir Proprio',
                'modulo' => 'posts',
                'descricao' => 'Permite excluir os posts de própria autoria'
            ],

            [
                'nome' => 'Excluir qualquer Post',
                'slug' => 'posts_excluir_todos',
                'label_slug' => 'Posts Excluir Todos',
                'modulo' => 'posts',
                'descricao' => 'Permite excluir posts de qualquer autor'
            ],

            [
                'nome' => 'Enviar Post para Revisão',
                'slug' => 'posts_enviar_revisao',
                'label_slug' => 'Posts Enviar Revisao',
                'modulo' => 'posts',
                'descricao' => 'Permite enviar um post para revisão editorial'
            ],

            [
                'nome' => 'Acessar fila de Revisão',
                'slug' => 'posts_revisar',
                'label_slug' => 'Posts Revisar',
                'modulo' => 'posts',
                'descricao' => 'Permite acessar a fila de posts pendentes'
            ],

            [
                'nome' => 'Aprovar Posts',
                'slug' => 'posts_aprovar',
                'label_slug' => 'Posts Aprovar',
                'modulo' => 'posts',
                'descricao' => 'Permite aprovar posts e torná-los públicos'
            ],

            [
                'nome' => 'Rejeitar Posts',
                'slug' => 'posts_rejeitar',
                'label_slug' => 'Posts Rejeitar',
                'modulo' => 'posts',
                'descricao' => 'Permite rejeitar posts com justificativa'
            ],

            [
                'nome' => 'Publicar Posts',
                'slug' => 'posts_publicar',
                'label_slug' => 'Posts Publicar',
                'modulo' => 'posts',
                'descricao' => 'Permite publicar posts aprovados'
            ],

            [
                'nome' => 'Arquivar Posts',
                'slug' => 'posts_arquivar',
                'label_slug' => 'Posts Arquivar',
                'modulo' => 'posts',
                'descricao' => 'Permite retirar posts publicados do ar'
            ],

            [
                'nome' => 'Ver Histórico de Posts',
                'slug' => 'posts_historico_visualizar',
                'label_slug' => 'Posts Historico Visualizar',
                'modulo' => 'posts',
                'descricao' => 'Permite consultar o histórico editorial dos posts'
            ],

            //-------------------------------------------------------------------
            // Módulo Auditoria — log geral do sistema
            //-------------------------------------------------------------------
            [
                'nome' => 'Visualizar Auditoria',
                'slug' => 'auditoria_visualizar',
                'label_slug' => 'Auditoria Visualizar',
                'modulo' => 'auditoria',
                'descricao' => 'Permite consultar o log de auditoria geral do sistema'
            ],

            [
                'nome' => 'Exportar Auditoria',
                'slug' => 'auditoria_exportar',
                'label_slug' => 'Auditoria Exportar',
                'modulo' => 'auditoria',
                'descricao' => 'Permite exportar o log de auditoria'
            ],

            //-------------------------------------------------------------------
            // Módulo Categorias
            [
                'nome' => 'Listagem de Categorias',
                'slug' => 'categorias_index',
                'label_slug' => 'Categorias Index',
                'modulo' => 'categorias',
                'descricao' => 'Permite o usuário acessar a listagem de categorias'
            ],

            [
                'nome' => 'Cadastrar Nova Categoria',
                'slug' => 'categorias_cadastrar',
                'label_slug' => 'Categorias Cadastrar',
                'modulo' => 'categorias',
                'descricao' => 'Permite o usuário cadastrar uma nova categoria'
            ],

            [
                'nome' => 'Salvar no banco os dados da categoria',
                'slug' => 'categorias_armazenar',
                'label_slug' => 'Categorias Armazenar',
                'modulo' => 'categorias',
                'descricao' => 'Permite o usuário enviar os dados da categoria para o banco'
            ],

            [
                'nome' => 'Editar Categoria',
                'slug' => 'categorias_editar',
                'label_slug' => 'Categorias Editar',
                'modulo' => 'categorias',
                'descricao' => 'Permite o usuário editar uma categoria'
            ],

            [
                'nome' => 'Editar Categoria',
                'slug' => 'categorias_atualizar',
                'label_slug' => 'Categorias Atualizar',
                'modulo' => 'categorias',
                'descricao' => 'Permite o usuário enviar os dados da categoria para o banco'
            ],

            [
                'nome' => 'Editar Categoria',
                'slug' => 'categorias_detalhes',
                'label_slug' => 'Categorias Detalhes',
                'modulo' => 'categorias',
                'descricao' => 'Permite o usuário ver os detalhes de uma categoria'
            ],

            [
                'nome' => 'Excluir Categoria',
                'slug' => 'categorias_deletar',
                'label_slug' => 'Categorias Deletar',
                'modulo' => 'categorias',
                'descricao' => 'Permite o usuário deletar uma categoria'
            ],

            //-------------------------------------------------------------------
            // Módulo Tags
            [
                'nome' => 'Listagem de Tags',
                'slug' => 'tags_index',
                'label_slug' => 'Tags Index',
                'modulo' => 'tags',
                'descricao' => 'Permite o usuário acessar a listagem de tags'
            ],

            [
                'nome' => 'Cadastrar Nova Tag',
                'slug' => 'tags_cadastrar',
                'label_slug' => 'Tags Cadastrar',
                'modulo' => 'tags',
                'descricao' => 'Permite o usuário cadastrar uma nova tag'
            ],

            [
                'nome' => 'Salvar no banco os dados da tag',
                'slug' => 'tags_armazenar',
                'label_slug' => 'Tags Armazenar',
                'modulo' => 'tags',
                'descricao' => 'Permite o usuário enviar os dados da tag para o banco'
            ],

            [
                'nome' => 'Editar Tag',
                'slug' => 'tags_editar',
                'label_slug' => 'Tags Editar',
                'modulo' => 'tags',
                'descricao' => 'Permite o usuário editar uma tag'
            ],

            [
                'nome' => 'Editar Tag',
                'slug' => 'tags_atualizar',
                'label_slug' => 'Tags Atualizar',
                'modulo' => 'tags',
                'descricao' => 'Permite o usuário enviar os dados da tag para o banco'
            ],

            [
                'nome' => 'Editar Tag',
                'slug' => 'tags_detalhes',
                'label_slug' => 'Tags Detalhes',
                'modulo' => 'tags',
                'descricao' => 'Permite o usuário ver os detalhes de uma tag'
            ],

            [
                'nome' => 'Excluir Tag',
                'slug' => 'tags_deletar',
                'label_slug' => 'Tags Deletar',
                'modulo' => 'tags',
                'descricao' => 'Permite o usuário deletar uma tag'
            ],

            //-------------------------------------------------------------------
            // Módulo Post Tags (vinculação entre posts e tags)
            [
                'nome' => 'Listagem de Vinculações Post/Tag',
                'slug' => 'post_tags_index',
                'label_slug' => 'Post Tags Index',
                'modulo' => 'post_tags',
                'descricao' => 'Permite o usuário acessar a listagem de tags vinculadas aos posts'
            ],

            [
                'nome' => 'Cadastrar Vinculação Post/Tag',
                'slug' => 'post_tags_cadastrar',
                'label_slug' => 'Post Tags Cadastrar',
                'modulo' => 'post_tags',
                'descricao' => 'Permite o usuário vincular uma tag a um post'
            ],

            [
                'nome' => 'Salvar Vinculação Post/Tag',
                'slug' => 'post_tags_armazenar',
                'label_slug' => 'Post Tags Armazenar',
                'modulo' => 'post_tags',
                'descricao' => 'Permite o usuário enviar os dados da vinculação para o banco'
            ],

            [
                'nome' => 'Editar Vinculação Post/Tag',
                'slug' => 'post_tags_editar',
                'label_slug' => 'Post Tags Editar',
                'modulo' => 'post_tags',
                'descricao' => 'Permite o usuário editar uma vinculação entre post e tag'
            ],

            [
                'nome' => 'Atualizar Vinculação Post/Tag',
                'slug' => 'post_tags_atualizar',
                'label_slug' => 'Post Tags Atualizar',
                'modulo' => 'post_tags',
                'descricao' => 'Permite o usuário enviar os dados da vinculação para o banco'
            ],

            [
                'nome' => 'Detalhes da Vinculação Post/Tag',
                'slug' => 'post_tags_detalhes',
                'label_slug' => 'Post Tags Detalhes',
                'modulo' => 'post_tags',
                'descricao' => 'Permite o usuário ver os detalhes de uma vinculação entre post e tag'
            ],

            [
                'nome' => 'Excluir Vinculação Post/Tag',
                'slug' => 'post_tags_deletar',
                'label_slug' => 'Post Tags Deletar',
                'modulo' => 'post_tags',
                'descricao' => 'Permite o usuário excluir uma vinculação entre post e tag'
            ],

            //-------------------------------------------------------------------
            // Módulo Carousels
            [
                'nome' => 'Listagem de Carousels',
                'slug' => 'carousels_index',
                'label_slug' => 'Carousels Index',
                'modulo' => 'carousels',
                'descricao' => 'Permite o usuário acessar a listagem de carousels'
            ],

            [
                'nome' => 'Cadastrar Novo Carousel',
                'slug' => 'carousels_cadastrar',
                'label_slug' => 'Carousels Cadastrar',
                'modulo' => 'carousels',
                'descricao' => 'Permite o usuário cadastrar um novo carousel'
            ],

            [
                'nome' => 'Salvar no banco os dados do carousel',
                'slug' => 'carousels_armazenar',
                'label_slug' => 'Carousels Armazenar',
                'modulo' => 'carousels',
                'descricao' => 'Permite o usuário enviar os dados do carousel para o banco'
            ],

            [
                'nome' => 'Editar Carousel',
                'slug' => 'carousels_editar',
                'label_slug' => 'Carousels Editar',
                'modulo' => 'carousels',
                'descricao' => 'Permite o usuário editar um carousel'
            ],

            [
                'nome' => 'Editar Carousel',
                'slug' => 'carousels_atualizar',
                'label_slug' => 'Carousels Atualizar',
                'modulo' => 'carousels',
                'descricao' => 'Permite o usuário enviar os dados do carousel para o banco'
            ],

            [
                'nome' => 'Editar Carousel',
                'slug' => 'carousels_detalhes',
                'label_slug' => 'Carousels Detalhes',
                'modulo' => 'carousels',
                'descricao' => 'Permite o usuário ver os detalhes de um carousel'
            ],

            [
                'nome' => 'Excluir Carousel',
                'slug' => 'carousels_move_cima',
                'label_slug' => 'Carousels Excluir',
                'modulo' => 'carousels',
                'descricao' => 'Permite o usuário Mudar a posição de um carousel para cima'
            ],

            [
                'nome' => 'Excluir Carousel',
                'slug' => 'carousels_move_baixo',
                'label_slug' => 'Carousels Move Baixo',
                'modulo' => 'carousels',
                'descricao' => 'Permite o usuário Mudar a posição de um carousel para baixo'
            ],

            [
                'nome' => 'Excluir Carousel',
                'slug' => 'carousels_deletar',
                'label_slug' => 'Carousels Deletar',
                'modulo' => 'carousels',
                'descricao' => 'Permite o usuário deletar um carousel'
            ],

            //-------------------------------------------------------------------
            // Módulo Menus
            [
                'nome' => 'Listagem de Menus',
                'slug' => 'menus_index',
                'label_slug' => 'Menus Index',
                'modulo' => 'menus',
                'descricao' => 'Permite o usuário acessar a listagem de menus'
            ],

            [
                'nome' => 'Cadastrar Novo Menu',
                'slug' => 'menus_cadastrar',
                'label_slug' => 'Menus Cadastrar',
                'modulo' => 'menus',
                'descricao' => 'Permite o usuário cadastrar um novo menu'
            ],

            [
                'nome' => 'Salvar no banco os dados do menu',
                'slug' => 'menus_armazenar',
                'label_slug' => 'Menus Armazenar',
                'modulo' => 'menus',
                'descricao' => 'Permite o usuário enviar os dados do menu para o banco'
            ],

            [
                'nome' => 'Editar Menu',
                'slug' => 'menus_editar',
                'label_slug' => 'Menus Editar',
                'modulo' => 'menus',
                'descricao' => 'Permite o usuário editar um menu'
            ],

            [
                'nome' => 'Salvar no banco os dados do menu',
                'slug' => 'menus_atualizar',
                'label_slug' => 'Menus Atualizar',
                'modulo' => 'menus',
                'descricao' => 'Permite o usuário enviar os dados do menu para o banco'
            ],

            [
                'nome' => 'Detalhes do Menu',
                'slug' => 'menus_detalhes',
                'label_slug' => 'Menus Detalhes',
                'modulo' => 'menus',
                'descricao' => 'Permite o usuário ver os detalhes de um menu'
            ],

            [
                'nome' => 'Excluir Menu',
                'slug' => 'menus_deletar',
                'label_slug' => 'Menus Deletar',
                'modulo' => 'menus',
                'descricao' => 'Permite o usuário mover um menu para a lixeira'
            ],

            //-------------------------------------------------------------------
            // Módulo Páginas
            [
                'nome' => 'Acessar Páginas',
                'slug' => 'paginas_index',
                'label_slug' => 'Páginas Index',
                'modulo' => 'paginas',
                'descricao' => 'Permite o usuário acessar a listagem de páginas'
            ],

            [
                'nome' => 'Cadastrar Páginas',
                'slug' => 'paginas_cadastrar',
                'label_slug' => 'Páginas Cadastrar',
                'modulo' => 'paginas',
                'descricao' => 'Permite o usuário cadastrar uma nova página'
            ],

            [
                'nome' => 'Editar Páginas',
                'slug' => 'paginas_editar',
                'label_slug' => 'Páginas Editar',
                'modulo' => 'paginas',
                'descricao' => 'Permite o usuário editar uma página'
            ],

            [
                'nome' => 'Ver Detalhes de Páginas',
                'slug' => 'paginas_detalhes',
                'label_slug' => 'Páginas Detalhes',
                'modulo' => 'paginas',
                'descricao' => 'Permite o usuário ver os detalhes de uma página'
            ],

            [
                'nome' => 'Excluir Páginas',
                'slug' => 'paginas_deletar',
                'label_slug' => 'Páginas Deletar',
                'modulo' => 'paginas',
                'descricao' => 'Permite o usuário mover uma página para a lixeira'
            ],

            //-------------------------------------------------------------------
            // Módulo Redes Sociais
            [
                'nome' => 'Acessar Redes Sociais',
                'slug' => 'redes_sociais_index',
                'label_slug' => 'Redes Sociais Index',
                'modulo' => 'redes_sociais',
                'descricao' => 'Permite o usuário acessar a listagem de redes sociais'
            ],

            [
                'nome' => 'Cadastrar Redes Sociais',
                'slug' => 'redes_sociais_cadastrar',
                'label_slug' => 'Redes Sociais Cadastrar',
                'modulo' => 'redes_sociais',
                'descricao' => 'Permite o usuário cadastrar uma nova rede social'
            ],

            [
                'nome' => 'Editar Redes Sociais',
                'slug' => 'redes_sociais_editar',
                'label_slug' => 'Redes Sociais Editar',
                'modulo' => 'redes_sociais',
                'descricao' => 'Permite o usuário editar uma rede social'
            ],

            [
                'nome' => 'Ver Detalhes de Redes Sociais',
                'slug' => 'redes_sociais_detalhes',
                'label_slug' => 'Redes Sociais Detalhes',
                'modulo' => 'redes_sociais',
                'descricao' => 'Permite o usuário ver os detalhes de uma rede social'
            ],

            [
                'nome' => 'Excluir Redes Sociais',
                'slug' => 'redes_sociais_deletar',
                'label_slug' => 'Redes Sociais Deletar',
                'modulo' => 'redes_sociais',
                'descricao' => 'Permite o usuário mover uma rede social para a lixeira'
            ],

            //-------------------------------------------------------------------
            // Módulo Configurações
            [
                'nome' => 'Acessar Configurações',
                'slug' => 'configuracoes_index',
                'label_slug' => 'Configurações Index',
                'modulo' => 'configuracoes',
                'descricao' => 'Permite o usuário acessar as configurações do site'
            ],

            [
                'nome' => 'Cadastrar Configurações',
                'slug' => 'configuracoes_cadastrar',
                'label_slug' => 'Configurações Cadastrar',
                'modulo' => 'configuracoes',
                'descricao' => 'Permite o usuário cadastrar uma nova configuração'
            ],

            [
                'nome' => 'Editar Configurações',
                'slug' => 'configuracoes_editar',
                'label_slug' => 'Configurações Editar',
                'modulo' => 'configuracoes',
                'descricao' => 'Permite o usuário editar as configurações do site'
            ],

            [
                'nome' => 'Excluir Configurações',
                'slug' => 'configuracoes_deletar',
                'label_slug' => 'Configurações Deletar',
                'modulo' => 'configuracoes',
                'descricao' => 'Permite o usuário excluir uma configuração'
            ],

            //-------------------------------------------------------------------
            // Módulo Auditoria
            [
                'nome' => 'Listagem de Auditoria',
                'slug' => 'auditoria_index',
                'label_slug' => 'Auditoria Index',
                'modulo' => 'auditoria',
                'descricao' => 'Permite o usuário acessar a listagem de auditoria'
            ],

            [
                'nome' => 'Detalhes de Auditoria',
                'slug' => 'auditoria_detalhes',
                'label_slug' => 'Auditoria Detalhes',
                'modulo' => 'auditoria',
                'descricao' => 'Permite o usuário ver a timeline das ações de um usuário'
            ],

            [
                'nome' => 'Auditoria do Usuário',
                'slug' => 'auditoria_usuario',
                'label_slug' => 'Auditoria Usuario',
                'modulo' => 'auditoria',
                'descricao' => 'Permite o usuário ver a auditoria de um usuário na tela de detalhes'
            ],

            //-------------------------------------------------------------------
            // Módulo Contatos (mensagens recebidas pelo site)
            [
                'nome' => 'Listagem de Contatos',
                'slug' => 'contatos_index',
                'label_slug' => 'Contatos Index',
                'modulo' => 'contatos',
                'descricao' => 'Permite o usuário acessar a listagem de mensagens de contato'
            ],

            [
                'nome' => 'Detalhes de Contato',
                'slug' => 'contatos_detalhes',
                'label_slug' => 'Contatos Detalhes',
                'modulo' => 'contatos',
                'descricao' => 'Permite o usuário visualizar uma mensagem de contato'
            ],

            [
                'nome' => 'Excluir Contato',
                'slug' => 'contatos_deletar',
                'label_slug' => 'Contatos Deletar',
                'modulo' => 'contatos',
                'descricao' => 'Permite o usuário excluir uma mensagem de contato'
            ],

            [
                'nome' => 'Listagem de Notificações',
                'slug' => 'notificacoes_index',
                'label_slug' => 'Notificacoes Index',
                'modulo' => 'notificacoes',
                'descricao' => 'Permite o usuário acessar a listagem de notificações'
            ],
            [
                'nome' => 'Cadastrar Notificação',
                'slug' => 'notificacoes_cadastrar',
                'label_slug' => 'Notificacoes Cadastrar',
                'modulo' => 'notificacoes',
                'descricao' => 'Permite o usuário cadastrar uma nova notificação'
            ],
            [
                'nome' => 'Editar Notificação',
                'slug' => 'notificacoes_editar',
                'label_slug' => 'Notificacoes Editar',
                'modulo' => 'notificacoes',
                'descricao' => 'Permite o usuário editar uma notificação existente'
            ],
            [
                'nome' => 'Detalhes da Notificação',
                'slug' => 'notificacoes_detalhes',
                'label_slug' => 'Notificacoes Detalhes',
                'modulo' => 'notificacoes',
                'descricao' => 'Permite o usuário visualizar os detalhes de uma notificação'
            ],
            [
                'nome' => 'Excluir Notificação',
                'slug' => 'notificacoes_deletar',
                'label_slug' => 'Notificacoes Deletar',
                'modulo' => 'notificacoes',
                'descricao' => 'Permite o usuário excluir uma notificação'
            ],
        ];

        $stmt = $this->db->prepare("INSERT INTO permissoes (nome, slug, label_slug, modulo, descricao) VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE nome = VALUES(nome), label_slug = VALUES(label_slug), modulo = VALUES(modulo), descricao = VALUES(descricao)");
        foreach ($permissoes as $permissao) {
            $stmt->execute([
                $permissao['nome'],
                $permissao['slug'],
                $permissao['label_slug'] ?? '',
                $permissao['modulo'],
                $permissao['descricao'] ?? ''
            ]);
        }
        $this->mensagem("✅ Permissões criadas!", "success");
    }

    private function seedNivelPermissoes(): void
    {
        $this->mensagem("🔗 Vinculando permissões aos níveis de acesso...", "info");

        // Administrador ganha tudo
        $permissaoIds = $this->db->query("SELECT id FROM permissoes")->fetchAll(PDO::FETCH_COLUMN);
        $adminId = $this->db->query("SELECT id FROM niveis_acesso WHERE slug = 'super_administrador'")->fetchColumn();
        $stmt = $this->db->prepare("INSERT IGNORE INTO nivel_permissoes (nivel_id, permissao_id) VALUES (?, ?)");
        foreach ($permissaoIds as $pId) {
            $stmt->execute([$adminId, $pId]);
        }

        // Administrador ganha tudo
        $permissaoIds = $this->db->query("SELECT id FROM permissoes")->fetchAll(PDO::FETCH_COLUMN);
        $adminId = $this->db->query("SELECT id FROM niveis_acesso WHERE slug = 'administrador'")->fetchColumn();
        $stmt = $this->db->prepare("INSERT IGNORE INTO nivel_permissoes (nivel_id, permissao_id) VALUES (?, ?)");
        foreach ($permissaoIds as $pId) {
            $stmt->execute([$adminId, $pId]);
        }

        // Editor ganha posts, categorias, tags e comentários
        $editorId = $this->db->query("SELECT id FROM niveis_acesso WHERE slug = 'editor'")->fetchColumn();
        $editorPerms = $this->db->query("SELECT id FROM permissoes WHERE modulo IN ('posts', 'categorias', 'tags', 'post_tags', 'comentarios')")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($editorPerms as $pId) {
            $stmt->execute([$editorId, $pId]);
        }

        // Autor cria, edita e envia os próprios posts para revisão.
        // Antes usava slugs inexistentes ('posts.index', 'posts.create',
        // 'posts.update'), o que deixava o nível sem nenhuma permissão.
        $autorId = $this->db->query("SELECT id FROM niveis_acesso WHERE slug = 'autor'")->fetchColumn();
        $autorPerms = $this->db->query("SELECT id FROM permissoes WHERE slug IN (
            'posts_visualizar', 'posts_criar', 'posts_editar_proprio',
            'posts_excluir_proprio', 'posts_enviar_revisao', 'posts_historico_visualizar'
        )")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($autorPerms as $pId) {
            $stmt->execute([$autorId, $pId]);
        }

        // Colaborador escreve e envia para revisão, mas não exclui nem revisa.
        $colaboradorId = $this->db->query("SELECT id FROM niveis_acesso WHERE slug = 'colaborador'")->fetchColumn();
        $colaboradorPerms = $this->db->query("SELECT id FROM permissoes WHERE slug IN (
            'posts_visualizar', 'posts_criar', 'posts_editar_proprio',
            'posts_enviar_revisao', 'posts_historico_visualizar'
        )")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($colaboradorPerms as $pId) {
            $stmt->execute([$colaboradorId, $pId]);
        }

        $this->mensagem("✅ Permissões vinculadas!", "success");
    }

    /**
     * Cria somente o usuário administrador (modo produção), vinculado ao nível
     * super_administrador e marcado para trocar a senha padrão no primeiro login.
     *
     * @return void
     */
    private function seedUsuarioProducao(): void
    {
        $this->mensagem("👤 Criando usuário administrador...", "info");

        $nome = trim((string) env('SEEDER_ADMIN_NOME', 'Administrador')) ?: 'Administrador';
        $email = trim((string) env('SEEDER_ADMIN_EMAIL', 'admin@seu-dominio.com.br'));
        $senhaPlana = (string) env('SEEDER_ADMIN_SENHA', 'troque-esta-senha');
        $trocarSenha = (string) env('SEEDER_ADMIN_TROCAR_SENHA', '1') === '0' ? 0 : 1;

        $senha = password_hash($senhaPlana, PASSWORD_DEFAULT);

        $stmt = $this->db->prepare(
            "INSERT INTO usuarios (nome, email, senha, telefone, cpf, avatar, biografia, status, email_verificado_em, precisa_trocar_senha)
             VALUES (?, ?, ?, NULL, NULL, NULL, ?, 'ativo', NOW(), ?)"
        );
        $stmt->execute([
            $nome,
            $email,
            $senha,
            'Administrador do sistema criado pelo assistente de instalação.',
            $trocarSenha,
        ]);

        $usuarioId = (int) $this->db->lastInsertId();

        $superAdministradorId = $this->db->query("SELECT id FROM niveis_acesso WHERE slug = 'super_administrador'")->fetchColumn();

        if ($superAdministradorId) {
            $vinculo = $this->db->prepare("INSERT INTO usuario_niveis (usuario_id, nivel_id) VALUES (?, ?)");
            $vinculo->execute([$usuarioId, (int) $superAdministradorId]);
        }

        $this->mensagem(
            $trocarSenha === 1
                ? "✅ Usuário administrador criado! Troque a senha no primeiro login."
                : "✅ Usuário administrador criado com a senha definida na instalação.",
            "success"
        );
    }

    private function seedUsuarios(): void
    {
        $this->mensagem("👤 Cadastrando usuários realistas...", "info");
        $nomes = [
            'Administrador',
            'Ana Clara Souza',
            'Mariana Silva',
            'Lucas Oliveira',
            'Carlos Eduardo Santos',
            'Juliana Costa',
            'Rodrigo Lima',
            'Fernanda Rocha',
            'Gabriel Almeida',
            'Beatriz Alves',
            'Thiago Martins',
            'Amanda Ribeiro',
            'Pedro Henrique Costa',
            'Camila Gomes',
            'Bruno Dias',
            'Larissa Carvalho',
            'Felipe Nascimento',
            'Patrícia Melo',
            'Daniel Costa',
            'Sofia Santana'
        ];

        $emails = [
            'admin@exemplo.com',
            'usuario2@exemplo.com',
            'usuario3@exemplo.com',
            'usuario4@exemplo.com',
            'usuario5@exemplo.com',
            'usuario6@exemplo.com',
            'usuario7@exemplo.com',
            'usuario8@exemplo.com',
            'usuario9@exemplo.com',
            'usuario10@exemplo.com',
            'usuario11@exemplo.com',
            'usuario12@exemplo.com',
            'usuario13@exemplo.com',
            'usuario14@exemplo.com',
            'usuario15@exemplo.com',
            'usuario16@exemplo.com',
            'usuario17@exemplo.com',
            'usuario18@exemplo.com',
            'usuario19@exemplo.com',
            'usuario20@exemplo.com'
        ];

        $telefones = [
            '(11) 98765-4321',
            '(21) 97654-3210',
            '(31) 96543-2109',
            '(51) 95432-1098',
            '(11) 94321-0987',
            '(19) 93210-9876',
            '(41) 92109-8765',
            '(81) 91098-7654',
            '(61) 90987-6543',
            '(85) 99876-5432',
            '(71) 98876-5432',
            '(11) 97876-5432',
            '(11) 96876-5432',
            '(21) 95876-5432',
            '(31) 94876-5432',
            '(51) 93876-5432',
            '(19) 92876-5432',
            '(41) 91876-5432',
            '(81) 90876-5432',
            '(11) 99999-8888'
        ];

        $biografias = [
            'Desenvolvedor Full Stack, criador deste blog e fã de boas práticas de programação.',
            'Jornalista profissional e editora-chefe apaixonada por design e tecnologia.',
            'Redatora freelancer com foco em marketing de conteúdo e SEO.',
            'Designer UI/UX focada em criar experiências de usuário incríveis e intuitivas.',
            'Engenheiro de Software apaixonado por banco de dados e arquitetura de sistemas.',
            'Entusiasta de inovação, empreendedora e palestrante sobre negócios digitais.',
            'Criador de conteúdo técnico especialista em PHP e ecossistema web moderno.',
            'Analista de Marketing apaixonada por dados, Growth Hacking e redes sociais.',
            'Estudante de Ciência da Computação focado em Inteligência Artificial e Python.',
            'Profissional de comunicação corporativa com foco em assessoria de imprensa.',
            'Leitor ávido e fã de tutoriais de tecnologia.',
            'Entusiasta de produtividade e desenvolvimento pessoal.',
            'Desenvolvedor Front-end curioso sobre novas tecnologias de CSS e JS.',
            'Empreendedora com foco em e-commerce e startups de serviços.',
            'Fotógrafo amador e revisor de artigos sobre mídias e artes.',
            'Engenheira de DevOps que adora automatizar processos com Docker e CI/CD.',
            'Designer gráfico focado em branding e identidade visual de empresas.',
            'Product Manager com experiência em liderança de times ágeis.',
            'Desenvolvedor Backend especialista em PHP, MySQL e APIs REST.',
            'Redatora e revisora acadêmica apaixonada por inteligência artificial.'
        ];

        $pass = password_hash(defined('SEEDER_ADMIN_SENHA') ? SEEDER_ADMIN_SENHA : '123456', PASSWORD_DEFAULT);

        $stmt = $this->db->prepare("INSERT INTO usuarios (nome, email, senha, telefone, cpf, avatar, biografia, status, email_verificado_em, precisa_trocar_senha) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

        $cpfsUsados = [];

        for ($i = 0; $i < count($nomes); $i++) {
            $status = ($i === 17) ? 'inativo' : (($i === 18) ? 'bloqueado' : 'ativo');
            $avatar = '/uploads/avatares/avatar-' . ($i + 1) . '.jpg';
            $verificado = date('Y-m-d H:i:s', strtotime('-' . rand(5, 50) . ' days'));

            $cpf = $this->gerarCpf();
            while (in_array($cpf, $cpfsUsados, true)) {
                $cpf = $this->gerarCpf();
            }
            $cpfsUsados[] = $cpf;

            $stmt->execute([
                $nomes[$i],
                $emails[$i],
                $pass,
                $telefones[$i],
                $cpf,
                $avatar,
                $biografias[$i],
                $status,
                $verificado,
                1
            ]);
        }
        $this->mensagem("✅ Usuários cadastrados!", "success");
    }

    /**
     * Gera um CPF válido, somente com dígitos.
     *
     * O CPF é gravado sem máscara em toda a aplicação (é o que o UsuarioRequest,
     * PerfilRequest e PerfilPainelRequest gravam e o que a regra unique
     * compara). A exibição formatada é feita por Helpers::formatarCpf().
     *
     * @return string
     */
    private function gerarCpf(): string
    {
        $digitos = [];
        for ($i = 0; $i < 9; $i++) {
            $digitos[] = random_int(0, 9);
        }

        for ($t = 9; $t < 11; $t++) {
            $soma = 0;
            for ($c = 0; $c < $t; $c++) {
                $soma += $digitos[$c] * (($t + 1) - $c);
            }
            $digitos[$t] = (($soma % 11) < 2) ? 0 : 11 - ($soma % 11);
        }

        return implode('', $digitos);
    }

    private function seedUsuarioNiveis(): void
    {
        $this->mensagem("🔗 Associando níveis de acesso aos usuários...", "info");

        $usuarioIds = $this->db->query("SELECT id FROM usuarios ORDER BY id ASC")->fetchAll(PDO::FETCH_COLUMN);

        $superAdministradorId = $this->db->query("SELECT id FROM niveis_acesso WHERE slug = 'super_administrador'")->fetchColumn();
        $adminId = $this->db->query("SELECT id FROM niveis_acesso WHERE slug = 'administrador'")->fetchColumn();
        $editorId = $this->db->query("SELECT id FROM niveis_acesso WHERE slug = 'editor'")->fetchColumn();
        $autorId = $this->db->query("SELECT id FROM niveis_acesso WHERE slug = 'autor'")->fetchColumn();
        $colaboradorId = $this->db->query("SELECT id FROM niveis_acesso WHERE slug = 'colaborador'")->fetchColumn();
        $assinanteId = $this->db->query("SELECT id FROM niveis_acesso WHERE slug = 'assinante'")->fetchColumn();

        $stmt = $this->db->prepare("INSERT INTO usuario_niveis (usuario_id, nivel_id) VALUES (?, ?)");

        // 1 super administrador
        $stmt->execute([$usuarioIds[0], $superAdministradorId]);

        // 2 Administrador        
        $stmt->execute([$usuarioIds[1], $adminId]);

        // 3 e 4 Editores
        $stmt->execute([$usuarioIds[2], $editorId]);
        $stmt->execute([$usuarioIds[3], $editorId]);

        // 5, 6 e 7 Autores
        $stmt->execute([$usuarioIds[4], $autorId]);
        $stmt->execute([$usuarioIds[5], $autorId]);
        $stmt->execute([$usuarioIds[6], $autorId]);

        // 8, 9 e 10 Colaboradores
        $stmt->execute([$usuarioIds[7], $colaboradorId]);
        $stmt->execute([$usuarioIds[8], $colaboradorId]);
        $stmt->execute([$usuarioIds[9], $colaboradorId]);

        // O restante (11 a 20) Assinantes
        for ($i = 10; $i < count($usuarioIds); $i++) {
            $stmt->execute([$usuarioIds[$i], $assinanteId]);
        }

        $this->mensagem("✅ Níveis de acesso vinculados!", "success");
    }

    // ==========================================
    // Categorias e Tags
    // ==========================================

    private function seedCategorias(): void
    {
        $this->mensagem("📂 Criando categorias em pt-BR...", "info");

        $categorias = [
            ['nome' => 'Tecnologia', 'slug' => 'tecnologia', 'descricao' => 'Novidades e tutoriais sobre o mundo da tecnologia.', 'icone' => 'fas fa-laptop-code'],
            ['nome' => 'Design', 'slug' => 'design', 'descricao' => 'Conceitos de design gráfico, UI/UX e identidade visual.', 'icone' => 'fas fa-palette'],
            ['nome' => 'Negócios', 'slug' => 'negocios', 'descricao' => 'Marketing digital, startups e empreendedorismo.', 'icone' => 'fas fa-briefcase'],
            ['nome' => 'Produtividade', 'slug' => 'produtividade', 'descricao' => 'Dicas de organização pessoal, ferramentas e carreira.', 'icone' => 'fas fa-tasks'],
            ['nome' => 'Desenvolvimento Web', 'slug' => 'desenvolvimento-web', 'descricao' => 'Tutoriais de HTML, CSS, JavaScript, PHP e frameworks.', 'icone' => 'fab fa-html5'],
            ['nome' => 'Inteligência Artificial', 'slug' => 'inteligencia-artificial', 'descricao' => 'Machine learning, processamento de linguagem natural e ferramentas de IA.', 'icone' => 'fas fa-brain'],
            ['nome' => 'Banco de Dados', 'slug' => 'banco-de-dados', 'descricao' => 'Tudo sobre MySQL, PostgreSQL, consultas e otimização.', 'icone' => 'fas fa-database'],
            ['nome' => 'Interface do Usuário (UI)', 'slug' => 'ui-design', 'descricao' => 'Layouts, protótipos, cores e tipografia digital.', 'icone' => 'fas fa-desktop'],
            ['nome' => 'Experiência do Usuário (UX)', 'slug' => 'ux-design', 'descricao' => 'Pesquisas com usuários, usabilidade e fluxos de navegação.', 'icone' => 'fas fa-users-cog'],
            ['nome' => 'Marketing Digital', 'slug' => 'marketing-digital', 'descricao' => 'SEO, tráfego pago, mídias sociais e inbound marketing.', 'icone' => 'fas fa-bullhorn'],
            ['nome' => 'Startups & Finanças', 'slug' => 'startups-e-financas', 'descricao' => 'Modelos de negócios inovadores, captação de recursos e gestão.', 'icone' => 'fas fa-chart-line']
        ];

        $stmt = $this->db->prepare("INSERT INTO categorias (nome, slug, descricao, icone, status) VALUES (?, ?, ?, ?, 'ativa')");

        foreach ($categorias as $cat) {
            $stmt->execute([$cat['nome'], $cat['slug'], $cat['descricao'], $cat['icone']]);
        }

        $this->mensagem("✅ Categorias criadas!", "success");
    }

    private function seedPostsStatus(): void
    {
        $this->mensagem("🚦 Definindo status de posts...", "info");
        $statuses = [
            ['nome' => 'Rascunho', 'slug' => 'rascunho', 'descricao' => 'Post ainda em edição, não visível ao público.', 'cor' => '#6c757d', 'icone' => 'fas fa-file-alt', 'ordem' => 1, 'editorial' => 1],
            ['nome' => 'Pendente', 'slug' => 'pendente', 'descricao' => 'Post enviado para revisão, aguardando aprovação de um revisor.', 'cor' => '#fd7e14', 'icone' => 'fas fa-hourglass-half', 'ordem' => 2, 'editorial' => 1],
            ['nome' => 'Em Revisão', 'slug' => 'em-revisao', 'descricao' => 'Post retirado da fila por um revisor, em análise.', 'cor' => '#ffc107', 'icone' => 'fas fa-clock', 'ordem' => 3, 'editorial' => 1],
            ['nome' => 'Rejeitado', 'slug' => 'rejeitado', 'descricao' => 'Post reprovado na revisão. O autor pode corrigir e reenviar.', 'cor' => '#dc3545', 'icone' => 'fas fa-times-circle', 'ordem' => 4, 'editorial' => 1],
            ['nome' => 'Aprovado', 'slug' => 'aprovado', 'descricao' => 'Post aprovado na revisão, aguardando publicação.', 'cor' => '#20c997', 'icone' => 'fas fa-check-double', 'ordem' => 5, 'editorial' => 1],
            ['nome' => 'Agendado', 'slug' => 'agendado', 'descricao' => 'Post agendado para publicação automática futura.', 'cor' => '#17a2b8', 'icone' => 'fas fa-calendar-alt', 'ordem' => 6, 'editorial' => 0],
            ['nome' => 'Publicado', 'slug' => 'publicado', 'descricao' => 'Post visível para todos os leitores do blog.', 'cor' => '#28a745', 'icone' => 'fas fa-check-circle', 'ordem' => 7, 'editorial' => 1],
            ['nome' => 'Arquivado', 'slug' => 'arquivado', 'descricao' => 'Post antigo guardado no acervo histórico.', 'cor' => '#343a40', 'icone' => 'fas fa-archive', 'ordem' => 8, 'editorial' => 1],
            ['nome' => 'Lixeira', 'slug' => 'lixeira', 'descricao' => 'Post enviado para descarte temporário.', 'cor' => '#dc3545', 'icone' => 'fas fa-trash', 'ordem' => 9, 'editorial' => 0]
        ];

        $stmt = $this->db->prepare("INSERT INTO posts_status (nome, slug, descricao, cor, icone, ordem, editorial) VALUES (?, ?, ?, ?, ?, ?, ?)");
        foreach ($statuses as $status) {
            $stmt->execute([$status['nome'], $status['slug'], $status['descricao'], $status['cor'], $status['icone'], $status['ordem'], $status['editorial']]);
        }
        $this->mensagem("✅ Status de posts criados!", "success");
    }

    // ==========================================
    // Posts e Conteúdos realistas em pt-BR
    // ==========================================

    private function seedPosts(): void
    {
        $this->mensagem("📝 Criando posts realistas em pt-BR (5 por status)...", "info");

        $postsData = [
            // ===== RASCUNHO (status_id = 1) =====
            [
                'titulo' => 'Rascunho: Guia avançado de Laravel 11',
                'resumo' => 'Em desenvolvimento...',
                'conteudo' => '<p>Conteúdo em criação. Este post abordará as novidades do Laravel 11.</p>',
                'categoria_slug' => 'desenvolvimento-web',
                'status_slug' => 'rascunho',
                'destaque' => 0,
                'publicado_dias_atras' => 0
            ],
            [
                'titulo' => 'Rascunho: Microservices com PHP',
                'resumo' => 'Aguardando revisão do conteúdo.',
                'conteudo' => '<p>Primeira versão do artigo sobre microsserviços.</p>',
                'categoria_slug' => 'desenvolvimento-web',
                'status_slug' => 'rascunho',
                'destaque' => 0,
                'publicado_dias_atras' => 0
            ],
            [
                'titulo' => 'Rascunho: Cache avançado com Redis',
                'resumo' => 'Primeira versão do artigo.',
                'conteudo' => '<p>Conteúdo inicial sobre Redis e caching.</p>',
                'categoria_slug' => 'banco-de-dados',
                'status_slug' => 'rascunho',
                'destaque' => 0,
                'publicado_dias_atras' => 0
            ],
            [
                'titulo' => 'Rascunho: Autenticação OAuth2',
                'resumo' => 'Conteúdo em criação.',
                'conteudo' => '<p>Artigo sobre implementação de OAuth2.</p>',
                'categoria_slug' => 'desenvolvimento-web',
                'status_slug' => 'rascunho',
                'destaque' => 0,
                'publicado_dias_atras' => 0
            ],
            [
                'titulo' => 'Rascunho: Deploy com Kubernetes',
                'resumo' => 'Rascunho inicial do post.',
                'conteudo' => '<p>Introdução ao Kubernetes para deploy.</p>',
                'categoria_slug' => 'devops',
                'status_slug' => 'rascunho',
                'destaque' => 0,
                'publicado_dias_atras' => 0
            ],
            // ===== EM REVISAO (status_id = 2) =====
            [
                'titulo' => 'Em Revisão: Boas práticas de API REST',
                'resumo' => 'Aguardando aprovação do editor.',
                'conteudo' => '<p>Artigo revisado sobre APIs RESTful.</p>',
                'categoria_slug' => 'desenvolvimento-web',
                'status_slug' => 'em-revisao',
                'destaque' => 0,
                'publicado_dias_atras' => 1
            ],
            [
                'titulo' => 'Em Revisão: Testes com PHPUnit 11',
                'resumo' => 'Revisão pendente de conteúdo.',
                'conteudo' => '<p>Guia de testes com PHPUnit.</p>',
                'categoria_slug' => 'desenvolvimento-web',
                'status_slug' => 'em-revisao',
                'destaque' => 0,
                'publicado_dias_atras' => 2
            ],
            [
                'titulo' => 'Em Revisão: Design Patterns em PHP',
                'resumo' => 'Sendo revisado pela equipe.',
                'conteudo' => '<p>Padrões de projeto aplicados ao PHP.</p>',
                'categoria_slug' => 'desenvolvimento-web',
                'status_slug' => 'em-revisao',
                'destaque' => 0,
                'publicado_dias_atras' => 1
            ],
            [
                'titulo' => 'Em Revisão: WebSocket em tempo real',
                'resumo' => 'Aguardando validação técnica.',
                'conteudo' => '<p>Implementação de WebSockets.</p>',
                'categoria_slug' => 'desenvolvimento-web',
                'status_slug' => 'em-revisao',
                'destaque' => 0,
                'publicado_dias_atras' => 3
            ],
            [
                'titulo' => 'Em Revisão: CI/CD com GitHub Actions',
                'resumo' => 'Em fase final de revisão.',
                'conteudo' => '<p>Configuração de pipelines CI/CD.</p>',
                'categoria_slug' => 'devops',
                'status_slug' => 'em-revisao',
                'destaque' => 0,
                'publicado_dias_atras' => 2
            ],
            // ===== AGENDADO (status_id = 3) =====
            [
                'titulo' => 'Agendado: PHP 8.4 novidades',
                'resumo' => 'Publicação automática agendada.',
                'conteudo' => '<p>Novidades do PHP 8.4 que chegarão em breve.</p>',
                'categoria_slug' => 'desenvolvimento-web',
                'status_slug' => 'agendado',
                'destaque' => 0,
                'publicado_dias_atras' => 2
            ],
            [
                'titulo' => 'Agendado: Docker Compose v3',
                'resumo' => 'Agendado para próxima semana.',
                'conteudo' => '<p>Guia completo do Docker Compose.</p>',
                'categoria_slug' => 'devops',
                'status_slug' => 'agendado',
                'destaque' => 0,
                'publicado_dias_atras' => 3
            ],
            [
                'titulo' => 'Agendado: TailwindCSS v4',
                'resumo' => 'Publicação futura programada.',
                'conteudo' => '<p>O que há de novo no TailwindCSS v4.</p>',
                'categoria_slug' => 'ui-design',
                'status_slug' => 'agendado',
                'destaque' => 0,
                'publicado_dias_atras' => 5
            ],
            [
                'titulo' => 'Agendado: MySQL 9 features',
                'resumo' => 'Agendado para publicação.',
                'conteudo' => '<p>Novas funcionalidades do MySQL 9.</p>',
                'categoria_slug' => 'banco-de-dados',
                'status_slug' => 'agendado',
                'destaque' => 0,
                'publicado_dias_atras' => 7
            ],
            [
                'titulo' => 'Agendado: Git avançado workflows',
                'resumo' => 'Conteúdo pronto, aguardando data.',
                'conteudo' => '<p>Fluxos avançados de trabalho com Git.</p>',
                'categoria_slug' => 'devops',
                'status_slug' => 'agendado',
                'destaque' => 0,
                'publicado_dias_atras' => 10
            ],
            // ===== PUBLICADO (status_id = 4) =====
            [
                'titulo' => 'Como começar no desenvolvimento Web em 2026',
                'resumo' => 'O mercado de desenvolvimento web mudou muito. Descubra quais tecnologias estudar.',
                'conteudo' => '<p>Se você quer ingressar no desenvolvimento web em 2026, o cenário é fascinante. Tecnologias modernas tornaram-se o novo normal.</p>',
                'categoria_slug' => 'desenvolvimento-web',
                'status_slug' => 'publicado',
                'destaque' => 1,
                'publicado_dias_atras' => 10
            ],
            [
                'titulo' => 'O impacto da IA Generativa nas empresas',
                'resumo' => 'A adoção de IAs generativas promete revolucionar a produtividade.',
                'conteudo' => '<p>A inteligência artificial deixou de ser ficção científica para se tornar um catalisador de produtividade.</p>',
                'categoria_slug' => 'inteligencia-artificial',
                'status_slug' => 'publicado',
                'destaque' => 1,
                'publicado_dias_atras' => 5
            ],
            [
                'titulo' => 'Guia definitivo de otimização SQL no MySQL',
                'resumo' => 'Aprenda a analisar índices e reescrever queries lentas.',
                'conteudo' => '<p>Muitos gargalos de desempenho estão no banco de dados. Consultas mal elaboradas podem travar sua aplicação.</p>',
                'categoria_slug' => 'banco-de-dados',
                'status_slug' => 'publicado',
                'destaque' => 0,
                'publicado_dias_atras' => 20
            ],
            [
                'titulo' => 'Tendências de UI/UX Design 2026',
                'resumo' => 'Minimalismo interativo e acessibilidade digital.',
                'conteudo' => '<p>A experiência do usuário tornou-se o principal diferencial competitivo.</p>',
                'categoria_slug' => 'ui-design',
                'status_slug' => 'publicado',
                'destaque' => 0,
                'publicado_dias_atras' => 12
            ],
            [
                'titulo' => '5 hábitos de produtividade para devs',
                'resumo' => 'Técnicas comprovadas para manter a atenção e evitar burnout.',
                'conteudo' => '<p>No trabalho remoto, a facilidade de dispersão são vilões constantes. Manter o foco exige disciplina inteligente.</p>',
                'categoria_slug' => 'produtividade',
                'status_slug' => 'publicado',
                'destaque' => 0,
                'publicado_dias_atras' => 8
            ],
            // ===== ARQUIVADO (status_id = 5) =====
            [
                'titulo' => 'Arquivado: jQuery na prática',
                'resumo' => 'Post antigo guardado no acervo.',
                'conteudo' => '<p>Conteúdo antigo sobre jQuery. Tecnologia descontinuada.</p>',
                'categoria_slug' => 'desenvolvimento-web',
                'status_slug' => 'arquivado',
                'destaque' => 0,
                'publicado_dias_atras' => 60
            ],
            [
                'titulo' => 'Arquivado: Flash no desenvolvimento',
                'resumo' => 'Tecnologia descontinuada.',
                'conteudo' => '<p>Post sobre Flash Player. Tecnologia obsoleta.</p>',
                'categoria_slug' => 'tecnologia',
                'status_slug' => 'arquivado',
                'destaque' => 0,
                'publicado_dias_atras' => 90
            ],
            [
                'titulo' => 'Arquivado: PHP 5.6 para iniciantes',
                'resumo' => 'Conteúdo desatualizado arquivado.',
                'conteudo' => '<p>Guia antigo do PHP 5.6. Conteúdo desatualizado.</p>',
                'categoria_slug' => 'desenvolvimento-web',
                'status_slug' => 'arquivado',
                'destaque' => 0,
                'publicado_dias_atras' => 120
            ],
            [
                'titulo' => 'Arquivado: Apache vs Nginx antigo',
                'resumo' => 'Comparativo antigo arquivado.',
                'conteudo' => '<p>Comparativo desatualizado de servidores web.</p>',
                'categoria_slug' => 'devops',
                'status_slug' => 'arquivado',
                'destaque' => 0,
                'publicado_dias_atras' => 100
            ],
            [
                'titulo' => 'Arquivado: SOAP web services',
                'resumo' => 'Post obsoleto no acervo.',
                'conteudo' => '<p>Introdução a SOAP. Tecnologia substituída por REST.</p>',
                'categoria_slug' => 'desenvolvimento-web',
                'status_slug' => 'arquivado',
                'destaque' => 0,
                'publicado_dias_atras' => 150
            ],
            // ===== LIXEIRA (status_id = 6) =====
            [
                'titulo' => 'Lixeira: Post duplicado removido',
                'resumo' => 'Conteúdo duplicado descartado.',
                'conteudo' => '<p>Post duplicado que foi descartado.</p>',
                'categoria_slug' => 'tecnologia',
                'status_slug' => 'lixeira',
                'destaque' => 0,
                'publicado_dias_atras' => 30
            ],
            [
                'titulo' => 'Lixeira: Post com erros graves',
                'resumo' => 'Removido por problemas de qualidade.',
                'conteudo' => '<p>Post com erros técnicos graves.</p>',
                'categoria_slug' => 'tecnologia',
                'status_slug' => 'lixeira',
                'destaque' => 0,
                'publicado_dias_atras' => 25
            ],
            [
                'titulo' => 'Lixeira: Conteúdo inadequado',
                'resumo' => 'Não atendeu aos padrões do blog.',
                'conteudo' => '<p>Conteúdo que não atendeu aos padrões.</p>',
                'categoria_slug' => 'tecnologia',
                'status_slug' => 'lixeira',
                'destaque' => 0,
                'publicado_dias_atras' => 20
            ],
            [
                'titulo' => 'Lixeira: Teste de publicação',
                'resumo' => 'Post de teste enviado para lixeira.',
                'conteudo' => '<p>Post de teste que foi descartado.</p>',
                'categoria_slug' => 'tecnologia',
                'status_slug' => 'lixeira',
                'destaque' => 0,
                'publicado_dias_atras' => 15
            ],
            [
                'titulo' => 'Lixeira: Post cancelado',
                'resumo' => 'Publicação cancelada pelo autor.',
                'conteudo' => '<p>Post que foi cancelado antes de ser publicado.</p>',
                'categoria_slug' => 'tecnologia',
                'status_slug' => 'lixeira',
                'destaque' => 0,
                'publicado_dias_atras' => 10
            ],
        ];

        // Vamos buscar os IDs das categorias e dos status cadastrados no banco
        $catMap = $this->db->query("SELECT slug, id FROM categorias")->fetchAll(PDO::FETCH_KEY_PAIR);
        $statusMap = $this->db->query("SELECT slug, id FROM posts_status")->fetchAll(PDO::FETCH_KEY_PAIR);
        $usuarioIds = $this->db->query("SELECT id FROM usuarios WHERE status = 'ativo'")->fetchAll(PDO::FETCH_COLUMN);

        $stmt = $this->db->prepare("
            INSERT INTO posts (usuario_id, categoria_id, status_id, titulo, slug, resumo, conteudo, visualizacoes, permitir_comentarios, destaque, publicado_em, arquivar_em, cadastrado_em) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        foreach ($postsData as $p) {
            $uId = $usuarioIds[array_rand($usuarioIds)];
            $cId = $catMap[$p['categoria_slug']] ?? null;
            $sId = $statusMap[$p['status_slug']];
            $slug = $this->gerarSlug($p['titulo']);

            $views = ($p['status_slug'] === 'publicado') ? rand(50, 2500) : 0;
            $comentarios = ($p['status_slug'] === 'lixeira') ? 0 : 1;

            $criadoData = new DateTime();
            $criadoData->modify('-' . ($p['publicado_dias_atras'] + 2) . ' days');

            $pubData = null;
            $arquivarData = null;

            if ($p['status_slug'] === 'publicado') {
                $pub = new DateTime();
                $pub->modify('-' . $p['publicado_dias_atras'] . ' days');
                $pubData = $pub->format('Y-m-d H:i:s');
            } elseif ($p['status_slug'] === 'agendado') {
                $pub = new DateTime();
                $pub->modify('+' . abs($p['publicado_dias_atras']) . ' days');
                $pubData = $pub->format('Y-m-d H:i:s');
                $arquivar = new DateTime();
                $arquivar->modify('+' . (abs($p['publicado_dias_atras']) + 30) . ' days');
                $arquivarData = $arquivar->format('Y-m-d H:i:s');
            } elseif ($p['status_slug'] === 'arquivado') {
                $arquivar = new DateTime();
                $arquivar->modify('-5 days');
                $arquivarData = $arquivar->format('Y-m-d H:i:s');
            }

            $stmt->execute([
                $uId,
                $cId,
                $sId,
                $p['titulo'],
                $slug,
                $p['resumo'],
                $p['conteudo'],
                $views,
                $comentarios,
                $p['destaque'],
                $pubData,
                $arquivarData,
                $criadoData->format('Y-m-d H:i:s')
            ]);
        }

        $this->mensagem("✅ Posts criados! (5 de cada status = 30 posts)", "success");
    }

    private function seedTags(): void
    {
        $this->mensagem("🏷️ Cadastrando tags relevantes...", "info");


        $tags = [
            ['nome' => 'PHP', 'slug' => 'php'],
            ['nome' => 'JavaScript', 'slug' => 'javascript'],
            ['nome' => 'MySQL', 'slug' => 'mysql'],
            ['nome' => 'CSS', 'slug' => 'css'],
            ['nome' => 'HTML5', 'slug' => 'html5'],
            ['nome' => 'Docker', 'slug' => 'docker'],
            ['nome' => 'SEO', 'slug' => 'seo'],
            ['nome' => 'Marketing', 'slug' => 'marketing'],
            ['nome' => 'UI/UX', 'slug' => 'ui-ux'],
            ['nome' => 'Carreira', 'slug' => 'carreira'],
            ['nome' => 'Segurança', 'slug' => 'seguranca'],
            ['nome' => 'Git', 'slug' => 'git'],
            ['nome' => 'Produtividade', 'slug' => 'produtividade'],
            ['nome' => 'Inovação', 'slug' => 'inovacao'],
            ['nome' => 'API', 'slug' => 'api'],
            ['nome' => 'Clean Code', 'slug' => 'clean-code'],
            ['nome' => 'SOLID', 'slug' => 'solid'],
            ['nome' => 'Testes', 'slug' => 'testes'],
            ['nome' => 'Startups', 'slug' => 'startups'],
            ['nome' => 'Home Office', 'slug' => 'home-office']
        ];

        $stmt = $this->db->prepare("INSERT INTO tags (nome, slug) VALUES (?, ?)");
        foreach ($tags as $tag) {
            $stmt->execute([$tag['nome'], $tag['slug']]);
        }
        $this->mensagem("✅ Tags criadas!", "success");
    }

    private function seedPostCategoriasETags(): void
    {
        $this->mensagem("🔗 Vinculando posts a categorias extras e tags...", "info");
        $posts = $this->db->query("SELECT id FROM posts")->fetchAll(PDO::FETCH_COLUMN);
        $tags = $this->db->query("SELECT id FROM tags")->fetchAll(PDO::FETCH_COLUMN);
        $categorias = $this->db->query("SELECT id FROM categorias")->fetchAll(PDO::FETCH_COLUMN);

        $stmtPostTag = $this->db->prepare("INSERT IGNORE INTO post_tags (post_id, tag_id) VALUES (?, ?)");
        $stmtPostCat = $this->db->prepare("INSERT IGNORE INTO post_categoria (post_id, categoria_id) VALUES (?, ?)");

        foreach ($posts as $postId) {
            // Associa de 1 a 3 tags para cada post
            $tagsSorteadas = (array) array_rand(array_flip($tags), rand(1, 3));
            foreach ((array) $tagsSorteadas as $tId) {
                $stmtPostTag->execute([$postId, $tId]);
            }

            // Associa de 1 a 2 categorias no pivô para fins de teste
            $catsSorteadas = (array) array_rand(array_flip($categorias), rand(1, 2));
            foreach ((array) $catsSorteadas as $cId) {
                $stmtPostCat->execute([$postId, $cId]);
            }
        }
        $this->mensagem("✅ Posts vinculados às tags e categorias secundárias!", "success");
    }

    // ==========================================
    // Biblioteca de Mídias e Anexos
    // ==========================================

    private function seedMidias(): void
    {
        $this->mensagem("🖼️ Alimentando biblioteca de mídias...", "info");

        $usuarioIds = $this->db->query("SELECT id FROM usuarios")->fetchAll(PDO::FETCH_COLUMN);

        $arquivos = [
            ['nome' => 'hero-carousel-tecnologia.jpg', 'mime' => 'image/jpeg', 'ext' => 'jpg', 'texto' => 'Carousel principal sobre tecnologia'],
            ['nome' => 'logo-blog.png', 'mime' => 'image/png', 'ext' => 'png', 'texto' => 'Logo do blog'],
            ['nome' => 'infraestrutura-docker.jpg', 'mime' => 'image/jpeg', 'ext' => 'jpg', 'texto' => 'Esquema de contêineres Docker'],
            ['nome' => 'mockup-iphone-design.jpg', 'mime' => 'image/jpeg', 'ext' => 'jpg', 'texto' => 'Mockup de interface de aplicativo mobile'],
            ['nome' => 'equipe-reuniao-startups.jpg', 'mime' => 'image/jpeg', 'ext' => 'jpg', 'texto' => 'Foto de equipe em reunião de planejamento'],
            ['nome' => 'infografico-seo.png', 'mime' => 'image/png', 'ext' => 'png', 'texto' => 'Infográfico com dicas de SEO e métricas web'],
            ['nome' => 'estacao-trabalho-homeoffice.jpg', 'mime' => 'image/jpeg', 'ext' => 'jpg', 'texto' => 'Estação de trabalho organizada e ergonômica'],
            ['nome' => 'codigo-fonte-solid-php.jpg', 'mime' => 'image/jpeg', 'ext' => 'jpg', 'texto' => 'Trecho de código PHP orientado a objetos clean'],
            ['nome' => 'estatisticas-graficos.png', 'mime' => 'image/png', 'ext' => 'png', 'texto' => 'Gráficos estatísticos de crescimento de marketing'],
            ['nome' => 'livros-produtividade.jpg', 'mime' => 'image/jpeg', 'ext' => 'jpg', 'texto' => 'Livros e agenda sobre organização pessoal']
        ];

        $stmt = $this->db->prepare("
            INSERT INTO midias (usuario_id, nome_original, nome_arquivo, caminho, extensao, mime_type, tamanho, largura, altura, legenda, texto_alternativo, hash) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        foreach ($arquivos as $key => $arq) {
            $uId = $usuarioIds[array_rand($usuarioIds)];
            $nomeOriginal = $arq['nome'];
            $nomeArquivo = 'midia_' . ($key + 1) . '_' . time() . '.' . $arq['ext'];
            $caminho = '/uploads/midias/' . $nomeArquivo;
            $tamanho = rand(50000, 2000000); // 50kb a 2mb
            $largura = str_starts_with($arq['mime'], 'image/') ? rand(800, 1920) : null;
            $altura = str_starts_with($arq['mime'], 'image/') ? rand(600, 1080) : null;
            $hash = hash('sha256', $nomeArquivo);

            $stmt->execute([
                $uId,
                $nomeOriginal,
                $nomeArquivo,
                $caminho,
                $arq['ext'],
                $arq['mime'],
                $tamanho,
                $largura,
                $altura,
                $arq['texto'],
                $arq['texto'],
                $hash
            ]);
        }
        $this->mensagem("✅ Biblioteca de mídias alimentada!", "success");
    }

    private function seedPostMidias(): void
    {
        $this->mensagem("🔗 Vinculando mídias aos posts...", "info");

        $posts = $this->db->query("SELECT id FROM posts")->fetchAll(PDO::FETCH_COLUMN);
        $midias = $this->db->query("SELECT id FROM midias")->fetchAll(PDO::FETCH_COLUMN);

        $stmt = $this->db->prepare("INSERT IGNORE INTO post_midias (post_id, midia_id, ordem) VALUES (?, ?, ?)");

        foreach ($posts as $postId) {
            // Associa de 1 a 2 mídias por post
            $midiasSorteadas = (array) array_rand(array_flip($midias), rand(1, 2));
            foreach ((array) $midiasSorteadas as $ordem => $midiaId) {
                $stmt->execute([$postId, $midiaId, $ordem + 1]);
            }
        }
        $this->mensagem("✅ Mídias vinculadas com sucesso!", "success");
    }

    // ==========================================
    // Comentários, Favoritos e Outras Relações
    // ==========================================

    private function seedComentarios(): void
    {
        $this->mensagem("💬 Injetando comentários realistas e discussões...", "info");
        $posts = $this->db->query("SELECT id FROM posts WHERE permitir_comentarios = 1")->fetchAll(PDO::FETCH_COLUMN);
        $usuarios = $this->db->query("SELECT id, nome, email FROM usuarios WHERE status = 'ativo'")->fetchAll(PDO::FETCH_ASSOC);

        $comentariosTextos = [
            'Artigo excelente! Ficou muito claro e bem estruturado.',
            'Ótimo post! Há algum tempo eu vinha quebrando a cabeça para entender este assunto.',
            'Tenho uma dúvida: qual o impacto de usar este método em um servidor de produção compartilhado?',
            'Excelente explicação. Seria ótimo se você escrevesse sobre Laravel ou Lumen num próximo post.',
            'Parabéns pela qualidade técnica e pela clareza do texto. Muito didático.',
            'Achei muito interessante, mas sinto que em sistemas grandes isso pode causar um pouco de concorrência.',
            'Muito obrigado por compartilhar seus conhecimentos com a comunidade brasileira!',
            'Muito bom! Já marquei este artigo nos meus favoritos para consultar mais tarde.',
            'Ótimo conteúdo, super relevante!'
        ];

        $respostasTextos = [
            'Concordo plenamente com seu ponto. Também tive essa mesma percepção.',
            'Obrigado pelo feedback positivo! Fico feliz em ajudar de alguma forma.',
            'Sobre a sua dúvida: em servidores compartilhados, o ideal é monitorar o consumo de CPU usando cache.',
            'Boa sugestão! Já anotei o tema de Laravel para o planejamento dos próximos posts do blog.',
            'De fato, em grandes sistemas a arquitetura exige filas e processamento assíncrono para contornar isso.'
        ];

        $stmt = $this->db->prepare("
            INSERT INTO comentarios (post_id, usuario_id, nome, email, comentario, ip, status, aprovado, cadastrado_em, comentario_pai_id) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $ips = ['192.168.1.50', '200.150.43.12', '189.34.220.101', '177.89.54.34'];

        foreach ($posts as $postId) {
            // De 1 a 3 comentários principais
            $qtdComentarios = rand(1, 3);
            for ($k = 0; $k < $qtdComentarios; $k++) {
                $ehUsuario = (rand(0, 5) > 1); // 66% chance de ser usuário cadastrado

                $uId = null;
                $nome = 'Leitor Anônimo';
                $email = 'anonimo@leitor.com';

                if ($ehUsuario) {
                    $u = $usuarios[array_rand($usuarios)];
                    $uId = $u['id'];
                    $nome = $u['nome'];
                    $email = $u['email'];
                }

                $texto = $comentariosTextos[array_rand($comentariosTextos)];
                $ip = $ips[array_rand($ips)];

                // Status do comentário
                $status = 'aprovado';
                $aprovado = 1;
                if ($k === 2 && rand(0, 3) === 0) { // alguns pendentes ou spam
                    $status = (rand(0, 1) === 0) ? 'pendente' : 'spam';
                    $aprovado = 0;
                    if ($status === 'spam') {
                        $texto = "Aumente as visitas do seu site com nossa ferramenta hacker! Acesse www.spambot.com";
                    }
                }

                $dataComentario = date('Y-m-d H:i:s', strtotime('-' . rand(1, 10) . ' days'));

                $stmt->execute([
                    $postId,
                    $uId,
                    $nome,
                    $email,
                    $texto,
                    $ip,
                    $status,
                    $aprovado,
                    $dataComentario,
                    null
                ]);

                // Se foi aprovado, tem chance de ter uma resposta (comentário aninhado)
                if ($status === 'aprovado' && rand(0, 1) === 1) {
                    $comentarioPaiId = $this->db->lastInsertId();

                    // Resposta do autor/admin
                    $adminUser = $usuarios[0]; // O administrador é o primeiro usuário
                    $textoResposta = $respostasTextos[array_rand($respostasTextos)];
                    $dataResposta = date('Y-m-d H:i:s', strtotime($dataComentario . ' + ' . rand(10, 120) . ' minutes'));

                    $stmt->execute([
                        $postId,
                        $adminUser['id'],
                        $adminUser['nome'],
                        $adminUser['email'],
                        $textoResposta,
                        '127.0.0.1',
                        'aprovado',
                        1,
                        $dataResposta,
                        $comentarioPaiId
                    ]);
                }
            }
        }
        $this->mensagem("✅ Comentários e discussões criados com sucesso!", "success");
    }

    private function seedMenusEMenusItens(): void
    {
        $this->mensagem("🍔 Estruturando menus e submenus...", "info");

        // Menu Principal
        $this->db->exec("INSERT INTO menus (nome, slug, descricao, localizacao, icone, status) VALUES ('Menu Principal', 'menu-principal', 'Menu de navegação do cabeçalho', 'header', 'fa-solid fa-bars', 'ativo')");
        $headerMenuId = $this->db->lastInsertId();

        // Menu Rodapé
        $this->db->exec("INSERT INTO menus (nome, slug, descricao, localizacao, icone, status) VALUES ('Menu Rodapé', 'menu-rodape', 'Links institucionais do rodapé', 'footer', 'fa-solid fa-square-caret-down', 'ativo')");
        $footerMenuId = $this->db->lastInsertId();

        // Itens do Menu Principal
        $stmtItem = $this->db->prepare("INSERT INTO menus_itens (menu_id, parent_id, titulo, url, target, classe_css, icone, ordem) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");

        $stmtItem->execute([$headerMenuId, null, 'Início', '/', '_self', null, 'fa-solid fa-house', 1]);
        $stmtItem->execute([$headerMenuId, null, 'Artigos', '/posts', '_self', null, 'fa-solid fa-newspaper', 2]);

        // Categoria dropdown
        $stmtItem->execute([$headerMenuId, null, 'Categorias', '/categorias', '_self', null, 'fa-solid fa-folder-tree', 3]);
        $categoriasMenuId = $this->db->lastInsertId();

        // Subitens de Categorias (as URLs públicas usam o slug da categoria)
        $stmtItem->execute([$headerMenuId, $categoriasMenuId, 'Tecnologia', '/categoria/tecnologia', '_self', null, 'fa-solid fa-laptop-code', 1]);
        $stmtItem->execute([$headerMenuId, $categoriasMenuId, 'Design', '/categoria/design', '_self', null, 'fa-solid fa-palette', 2]);
        $stmtItem->execute([$headerMenuId, $categoriasMenuId, 'Negócios', '/categoria/negocios', '_self', null, 'fa-solid fa-briefcase', 3]);

        // Páginas institucionais: /sobre-nos e /contato são rotas canônicas
        $stmtItem->execute([$headerMenuId, null, 'Sobre Mim', '/sobre-nos', '_self', null, 'fa-solid fa-user', 4]);
        $stmtItem->execute([$headerMenuId, null, 'Fale Conosco', '/contato', '_self', null, 'fa-solid fa-envelope', 5]);

        // Itens do Menu Rodapé (páginas genéricas usam /pagina/{slug})
        $stmtItem->execute([$footerMenuId, null, 'Termos de Uso', '/pagina/termos-de-uso', '_self', null, 'fa-solid fa-file-contract', 1]);
        $stmtItem->execute([$footerMenuId, null, 'Política de Privacidade', '/pagina/politica-privacidade', '_self', null, 'fa-solid fa-shield-halved', 2]);

        $this->mensagem("✅ Estrutura de menus finalizada!", "success");
    }

    private function seedCarousels(): void
    {
        $this->mensagem("🚩 Inserindo carousels publicitários e institucionais...", "info");
        $stmt = $this->db->prepare("INSERT INTO carousels (titulo, mostrar_titulo, titulo_cor, titulo_posicao, subtitulo, mostrar_subtitulo, subtitulo_cor, subtitulo_posicao, descricao, imagem, url, ordem, status, botao, mostrar_botao, botao_cor, botao_posicao) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

        $stmt->execute([
            'Novidades do PHP 8.4 no Ar!',
            1,
            'text-white',
            'text-center',
            'Conheça as novas propriedades e otimizações do motor Zend Engine.',
            1,
            'text-light',
            'text-center',
            'Artigo completo mostrando as melhorias de performance e sintaxe da última versão do PHP.',
            '/uploads/carousels/carousel-php.jpg',
            '/post/o-futuro-do-php',
            1,
            'ativo',
            'Ler artigo',
            1,
            'btn-primary',
            'text-center'
        ]);

        $stmt->execute([
            'Aprenda UI/UX Design do Zero',
            1,
            'text-white',
            'text-center',
            'Curso online completo para desenvolvedores web.',
            1,
            'text-light',
            'text-center',
            'Aprenda a criar designs fantásticos no Figma e implementá-los usando TailwindCSS.',
            '/uploads/carousels/carousel-uiux.jpg',
            'https://example.com/curso-uiux',
            2,
            'ativo',
            'Conhecer o curso',
            1,
            'btn-success',
            'text-center'
        ]);

        $stmt->execute([
            'Anuncie Conosco',
            1,
            'text-white',
            'text-center',
            'Sua marca vista por milhares de desenvolvedores no Brasil.',
            1,
            'text-light',
            'text-center',
            'Formatos de anúncios na barra lateral ou no conteúdo dos posts.',
            '/uploads/carousels/anuncie.png',
            '/contato',
            3,
            'ativo',
            'Fale conosco',
            1,
            'btn-warning',
            'text-center'
        ]);

        $this->mensagem("✅ Carousels criados!", "success");
    }

    private function seedRedesSociais(): void
    {
        $this->mensagem("📱 Cadastrando perfis de redes sociais...", "info");
        $redes = [
            ['nome' => 'LinkedIn', 'slug' => 'linkedin', 'url' => 'https://example.com/linkedin', 'icone' => 'fab fa-linkedin', 'ordem' => 1],
            ['nome' => 'GitHub', 'slug' => 'github', 'url' => 'https://example.com/github', 'icone' => 'fab fa-github', 'ordem' => 2],
            ['nome' => 'YouTube', 'slug' => 'youtube', 'url' => 'https://example.com/youtube', 'icone' => 'fab fa-youtube', 'ordem' => 3],
            ['nome' => 'Instagram', 'slug' => 'instagram', 'url' => 'https://example.com/instagram', 'icone' => 'fab fa-instagram', 'ordem' => 4],
            ['nome' => 'Twitter/X', 'slug' => 'twitter', 'url' => 'https://example.com/x', 'icone' => 'fab fa-twitter', 'ordem' => 5]
        ];

        $stmt = $this->db->prepare("INSERT INTO redes_sociais (nome, slug, url, icone, ordem, status) VALUES (?, ?, ?, ?, ?, 'ativo')");
        foreach ($redes as $r) {
            $stmt->execute([$r['nome'], $r['slug'], $r['url'], $r['icone'], $r['ordem']]);
        }
        $this->mensagem("✅ Redes sociais cadastradas!", "success");
    }

    private function seedNewsletter(): void
    {
        $this->mensagem("✉️ Criando inscritos na newsletter...", "info");

        $inscritos = [
            ['nome' => 'Assinante Demo 1', 'email' => 'assinante1@exemplo.com', 'status' => 'ativo'],
            ['nome' => 'Assinante Demo 2', 'email' => 'assinante2@exemplo.com', 'status' => 'ativo'],
            ['nome' => 'Assinante Demo 3', 'email' => 'assinante3@exemplo.com', 'status' => 'ativo'],
            ['nome' => 'Assinante Demo 4', 'email' => 'assinante4@exemplo.com', 'status' => 'ativo'],
            ['nome' => 'Assinante Demo 5', 'email' => 'assinante5@exemplo.com', 'status' => 'cancelado'],
            ['nome' => 'Assinante Demo 6', 'email' => 'assinante6@exemplo.com', 'status' => 'ativo'],
            ['nome' => 'Assinante Demo 7', 'email' => 'assinante7@exemplo.com', 'status' => 'ativo'],
            ['nome' => 'Assinante Demo 8', 'email' => 'assinante8@exemplo.com', 'status' => 'inativo'],
            ['nome' => 'Assinante Demo 9', 'email' => 'assinante9@exemplo.com', 'status' => 'ativo'],
            ['nome' => 'Assinante Demo 10', 'email' => 'assinante10@exemplo.com', 'status' => 'ativo']
        ];

        $stmt = $this->db->prepare("INSERT INTO newsletter (nome, email, status, token_cancelamento) VALUES (?, ?, ?, ?)");
        foreach ($inscritos as $ins) {
            $token = bin2hex(random_bytes(16));
            $stmt->execute([$ins['nome'], $ins['email'], $ins['status'], $token]);
        }
        $this->mensagem("✅ Lista de newsletter preenchida!", "success");
    }

    private function seedContatos(): void
    {
        $this->mensagem("📬 Injetando formulários de contatos recebidos...", "info");
        $contatos = [
            [
                'nome' => 'Contato Demo 1',
                'email' => 'contato1@exemplo.com',
                'telefone' => '(00) 00000-0001',
                'assunto' => 'Orçamento de Blog Customizado',
                'mensagem' => 'Olá, acompanho seus posts de desenvolvimento web e gostaria de fazer um orçamento para criar um blog semelhante para minha assessoria de imprensa. Aguardo contato.',
                'lido' => 1
            ],
            [
                'nome' => 'Contato Demo 2',
                'email' => 'contato2@exemplo.com',
                'telefone' => '(00) 00000-0002',
                'assunto' => 'Sugestão de pauta: Docker Compose',
                'mensagem' => 'Parabéns pelos conteúdos sobre backend! Seria muito legal ver um tutorial sobre orquestração de múltiplos bancos no Docker Compose. Abraços!',
                'lido' => 0
            ],
            [
                'nome' => 'Contato Demo 3',
                'email' => 'contato3@exemplo.com',
                'telefone' => '(00) 00000-0003',
                'assunto' => 'Parceria comercial',
                'mensagem' => 'Olá, somos uma empresa de hospedagem cloud no Brasil e gostaríamos de patrocinar alguns posts técnicos no seu blog. Como funciona a sua política de parcerias?',
                'lido' => 0
            ]
        ];

        $stmt = $this->db->prepare("INSERT INTO contatos (nome, email, telefone, assunto, mensagem, lido, cadastrado_em) VALUES (?, ?, ?, ?, ?, ?, ?)");
        foreach ($contatos as $c) {
            $data = date('Y-m-d H:i:s', strtotime('-' . rand(1, 10) . ' days'));
            $stmt->execute([$c['nome'], $c['email'], $c['telefone'], $c['assunto'], $c['mensagem'], $c['lido'], $data]);
        }
        $this->mensagem("✅ Contatos inseridos!", "success");
    }

    private function seedPaginasEConfigs(): void
    {
        $this->mensagem("⚙️ Configurando páginas institucionais e propriedades globais...", "info");

        // Páginas
        $siteNome = trim((string) env('SITE_NOME', 'Meu Blog')) ?: 'Meu Blog';
        $siteDescricao = trim((string) env('SITE_DESCRICAO', 'Blog de desenvolvimento e tecnologia'))
            ?: 'Blog de desenvolvimento e tecnologia';
        $emailContato = trim((string) env('EMAIL_CONTATO', (string) env('EMAIL_REMETENTE', 'contato@seu-dominio.com.br')));
        $emailContato = $emailContato !== '' ? $emailContato : 'contato@seu-dominio.com.br';

        $usuarioId = $this->db->query("SELECT id FROM usuarios WHERE status = 'ativo' LIMIT 1")->fetchColumn();
        $stmtPagina = $this->db->prepare("INSERT INTO paginas (usuario_id, titulo, slug, resumo, conteudo, template, ordem, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");

        $stmtPagina->execute([
            $usuarioId,
            'Sobre Mim',
            'sobre-mim',
            'Conheça a história do desenvolvedor por trás do blog.',
            '<p>Olá! Este é o espaço reservado para a sua história. Use o painel administrativo para editar esta página e apresentar quem você é, o que faz e por que criou o ' . $siteNome . '.</p><p>Enquanto isso, este texto serve como ponto de partida para a página inicial do projeto.</p>',
            'sobre',
            1,
            'publicado'
        ]);

        $stmtPagina->execute([
            $usuarioId,
            'Fale Conosco',
            'contato',
            'Dúvidas, sugestões ou parcerias? Envie uma mensagem.',
            '<p>Se você tem dúvidas sobre algum tutorial, sugestões de novos artigos ou interesse em fechar uma parceria comercial para anunciar no blog, preencha o formulário abaixo ou envie um e-mail direto para <strong>' . $emailContato . '</strong>.</p><p>Costumo responder a todas as mensagens em até 48 horas úteis.</p>',
            'contato',
            2,
            'publicado'
        ]);

        $stmtPagina->execute([
            $usuarioId,
            'Termos de Uso',
            'termos-de-uso',
            'Regras básicas de utilização e conduta no blog.',
            '<p>Estes Termos de Uso regem a sua navegação no ' . $siteNome . '. Todo o conteúdo técnico publicado aqui é gratuito e fornecido "como está", sem garantias implícitas de funcionamento.</p><p>Você é livre para usar os códigos e exemplos em seus projetos pessoais ou comerciais, desde que não revenda o conteúdo textual ou se passe pelo autor original.</p>',
            'default',
            3,
            'publicado'
        ]);

        $stmtPagina->execute([
            $usuarioId,
            'Política de Privacidade',
            'politica-privacidade',
            'Como tratamos seus dados pessoais de cadastro e comentários.',
            '<p>Sua privacidade é muito importante para nós. Coletamos apenas dados essenciais para o funcionamento dos serviços, como e-mail no caso de assinatura de newsletter ou formulários de comentários.</p><p>Não compartilhamos ou vendemos suas informações para terceiros. Cookies de rastreamento do Google Analytics são usados exclusivamente para mensuração de tráfego orgânico.</p>',
            'default',
            4,
            'publicado'
        ]);

        // Configurações
        // Os grupos `rodape` e `contato` alimentam o cabeçalho, o rodapé e a
        // página de contato do site (ver SiteController::carregarDadosComuns).
        $configuracoes = [
            ['grupo' => 'geral', 'chave' => 'site_name', 'valor' => $siteNome, 'tipo' => 'text', 'descricao' => 'Título do site exibido nas páginas.'],
            ['grupo' => 'geral', 'chave' => 'site_description', 'valor' => $siteDescricao, 'tipo' => 'textarea', 'descricao' => 'Descrição do site para buscadores.'],
            ['grupo' => 'geral', 'chave' => 'email_contato', 'valor' => $emailContato, 'tipo' => 'text', 'descricao' => 'E-mail para recebimento de formulários de contato.'],

            ['grupo' => 'rodape', 'chave' => 'rodape_titulo', 'valor' => $siteNome, 'tipo' => 'text', 'descricao' => 'Título exibido no rodapé do site.'],
            ['grupo' => 'rodape', 'chave' => 'rodape_descricao', 'valor' => $siteDescricao, 'tipo' => 'textarea', 'descricao' => 'Texto de apresentação exibido no rodapé.'],
            ['grupo' => 'rodape', 'chave' => 'rodape_copyright', 'valor' => 'Todos os direitos reservados.', 'tipo' => 'text', 'descricao' => 'Texto exibido ao lado do ano no rodapé.'],
            ['grupo' => 'rodape', 'chave' => 'rodape_endereco', 'valor' => '', 'tipo' => 'textarea', 'descricao' => 'Endereço exibido no rodapé (opcional).'],
            ['grupo' => 'rodape', 'chave' => 'rodape_telefone', 'valor' => '', 'tipo' => 'text', 'descricao' => 'Telefone exibido no rodapé (opcional).'],
            ['grupo' => 'rodape', 'chave' => 'rodape_email', 'valor' => $emailContato, 'tipo' => 'email', 'descricao' => 'E-mail exibido no rodapé (opcional).'],
            ['grupo' => 'rodape', 'chave' => 'rodape_titulo_links', 'valor' => 'Links', 'tipo' => 'text', 'descricao' => 'Título da coluna de links do rodapé.'],
            ['grupo' => 'rodape', 'chave' => 'rodape_titulo_categorias', 'valor' => 'Categorias', 'tipo' => 'text', 'descricao' => 'Título da coluna de categorias do rodapé.'],
            ['grupo' => 'rodape', 'chave' => 'rodape_titulo_contato', 'valor' => 'Contato', 'tipo' => 'text', 'descricao' => 'Título da coluna de contato do rodapé.'],
            ['grupo' => 'rodape', 'chave' => 'rodape_mostrar_categorias', 'valor' => '1', 'tipo' => 'boolean', 'descricao' => 'Exibe a coluna de categorias no rodapé.'],
            ['grupo' => 'rodape', 'chave' => 'rodape_mostrar_contato', 'valor' => '1', 'tipo' => 'boolean', 'descricao' => 'Exibe a coluna de contato no rodapé.'],
            ['grupo' => 'rodape', 'chave' => 'rodape_mostrar_redes', 'valor' => '1', 'tipo' => 'boolean', 'descricao' => 'Exibe as redes sociais no rodapé.'],
            ['grupo' => 'rodape', 'chave' => 'rodape_texto_categorias', 'valor' => 'Navegue pelos nossos assuntos', 'tipo' => 'text', 'descricao' => 'Chamada acima da lista de categorias do rodapé.'],

            ['grupo' => 'contato', 'chave' => 'contato_titulo', 'valor' => 'Fale conosco', 'tipo' => 'text', 'descricao' => 'Título da página de contato.'],
            ['grupo' => 'contato', 'chave' => 'contato_subtitulo', 'valor' => 'Preencha o formulário e retornaremos assim que possível.', 'tipo' => 'textarea', 'descricao' => 'Texto de apoio da página de contato.'],
            ['grupo' => 'contato', 'chave' => 'contato_email', 'valor' => $emailContato, 'tipo' => 'email', 'descricao' => 'E-mail de contato exibido na página e no rodapé.'],
            ['grupo' => 'contato', 'chave' => 'contato_telefone', 'valor' => '', 'tipo' => 'text', 'descricao' => 'Telefone exibido na página de contato.'],
            ['grupo' => 'contato', 'chave' => 'contato_whatsapp', 'valor' => '', 'tipo' => 'text', 'descricao' => 'Número de WhatsApp (somente dígitos, com DDD).'],
            ['grupo' => 'contato', 'chave' => 'contato_endereco', 'valor' => '', 'tipo' => 'textarea', 'descricao' => 'Endereço exibido na página de contato.'],
            ['grupo' => 'contato', 'chave' => 'contato_horario', 'valor' => 'Segunda a sexta, das 9h às 18h.', 'tipo' => 'text', 'descricao' => 'Horário de atendimento.'],

            ['grupo' => 'sistema', 'chave' => 'posts_por_pagina', 'valor' => '10', 'tipo' => 'number', 'descricao' => 'Quantidade de posts exibidos por listagem.'],
            ['grupo' => 'sistema', 'chave' => 'permitir_cadastro_usuarios', 'valor' => '1', 'tipo' => 'boolean', 'descricao' => 'Define se novos leitores podem se registrar.'],
            ['grupo' => 'sistema', 'chave' => 'moderacao_comentarios', 'valor' => '1', 'tipo' => 'boolean', 'descricao' => 'Se ativo, comentários precisarão de aprovação manual.'],
            ['grupo' => 'seo', 'chave' => 'meta_keywords', 'valor' => 'php, mysql, docker, design, uiux, marketing, programacao, frontend, backend', 'tipo' => 'text', 'descricao' => 'Palavras-chave globais do blog.']
        ];

        $stmtConfig = $this->db->prepare("INSERT INTO configuracoes (grupo, chave, valor, tipo, descricao) VALUES (?, ?, ?, ?, ?)");
        foreach ($configuracoes as $conf) {
            $stmtConfig->execute([$conf['grupo'], $conf['chave'], $conf['valor'], $conf['tipo'], $conf['descricao']]);
        }

        $this->mensagem("✅ Páginas e configurações populadas!", "success");
    }

    private function seedNotificacoes(): void
    {
        $this->mensagem("🔔 Injetando notificações de demonstração...", "info");
        $notificacoes = [
            [
                'titulo' => 'Novo usuário registrado',
                'mensagem' => 'Um novo usuário concluiu o cadastro no site.',
                'tipo' => 'success',
                'icone' => 'bi bi-person-plus-fill',
                'url' => '/admin/usuarios',
                'lido' => 1
            ],
            [
                'titulo' => 'Posts aguardando revisão',
                'mensagem' => 'Existem posts na fila editorial aguardando sua análise.',
                'tipo' => 'warning',
                'icone' => 'bi bi-exclamation-triangle-fill',
                'url' => '/admin/revisoes',
                'lido' => 0
            ]
        ];

        $stmt = $this->db->prepare("INSERT INTO notificacoes (usuario_id, titulo, mensagem, tipo, icone, url, lido) VALUES (NULL, ?, ?, ?, ?, ?, ?)");
        foreach ($notificacoes as $n) {
            $existe = $this->db->prepare("SELECT COUNT(*) FROM notificacoes WHERE titulo = ?");
            $existe->execute([$n['titulo']]);
            if ($existe->fetchColumn() > 0) {
                continue;
            }
            $stmt->execute([$n['titulo'], $n['mensagem'], $n['tipo'], $n['icone'], $n['url'], $n['lido']]);
        }
        $this->mensagem("✅ Notificações inseridas!", "success");
    }

    private function seedSeo(): void
    {
        $this->mensagem("🔍 Adicionando registros de SEO otimizados...", "info");
        $posts = $this->db->query("SELECT id, titulo, resumo, slug FROM posts WHERE status_id = (SELECT id FROM posts_status WHERE slug = 'publicado')")->fetchAll(PDO::FETCH_ASSOC);

        $stmt = $this->db->prepare("
            INSERT INTO seo (entidade, entidade_id, meta_title, meta_description, keywords, canonical, robots, og_title, og_description, og_image) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $siteNome = trim((string) env('SITE_NOME', 'Meu Blog')) ?: 'Meu Blog';
        $urlProducao = rtrim(trim((string) env('URL_PRODUCAO', 'https://www.seu-dominio.com.br')), '/');

        foreach ($posts as $post) {
            $metaTitle = $post['titulo'] . ' | ' . $siteNome;
            $metaDescription = mb_strimwidth($post['resumo'], 0, 160, '...');
            $canonical = $urlProducao . '/post/' . $post['slug'];
            $keywords = 'tecnologia, desenvolvimento, php, web, ' . str_replace('-', ', ', $post['slug']);

            $stmt->execute([
                'post',
                $post['id'],
                $metaTitle,
                $metaDescription,
                $keywords,
                $canonical,
                'index, follow',
                $post['titulo'],
                $post['resumo'],
                '/uploads/midias/seo-share.jpg'
            ]);
        }
        $this->mensagem("✅ SEO de posts criado com sucesso!", "success");
    }

    private function seedFavoritos(): void
    {
        $this->mensagem("❤️ Simulando favoritos marcados pelos leitores...", "info");
        $posts = $this->db->query("SELECT id FROM posts WHERE status_id = (SELECT id FROM posts_status WHERE slug = 'publicado') LIMIT 15")->fetchAll(PDO::FETCH_COLUMN);
        $usuarios = $this->db->query("SELECT id FROM usuarios WHERE status = 'ativo'")->fetchAll(PDO::FETCH_COLUMN);

        $stmt = $this->db->prepare("INSERT IGNORE INTO favoritos (usuario_id, post_id) VALUES (?, ?)");

        foreach ($usuarios as $uId) {
            // Cada usuário favorita de 1 a 3 posts
            $postsFavoritos = (array) array_rand(array_flip($posts), rand(1, 3));
            foreach ((array) $postsFavoritos as $pId) {
                $stmt->execute([$uId, $pId]);
            }
        }
        $this->mensagem("✅ Favoritos vinculados!", "success");
    }

    private function seedAnexos(): void
    {
        $this->mensagem("📎 Criando anexos para download nos posts...", "info");
        $posts = $this->db->query("SELECT id FROM posts LIMIT 5")->fetchAll(PDO::FETCH_COLUMN);
        $usuarioId = $this->db->query("SELECT id FROM usuarios WHERE status = 'ativo' LIMIT 1")->fetchColumn();

        $anexos = [
            ['nome' => 'Guia-Atalhos-Docker.pdf', 'ext' => 'pdf', 'mime' => 'application/pdf'],
            ['nome' => 'Cheat-Sheet-SQL-Completo.pdf', 'ext' => 'pdf', 'mime' => 'application/pdf'],
            ['nome' => 'Template-Personas-UX.zip', 'ext' => 'zip', 'mime' => 'application/zip'],
            ['nome' => 'Codigo-Fonte-SOLID.zip', 'ext' => 'zip', 'mime' => 'application/zip'],
            ['nome' => 'Tutorial-API-REST.pdf', 'ext' => 'pdf', 'mime' => 'application/pdf']
        ];

        $stmt = $this->db->prepare("
            INSERT INTO anexos (post_id, usuario_id, nome_original, nome_arquivo, caminho, extensao, mime_type, tamanho, downloads) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        foreach ($posts as $key => $postId) {
            $anexo = $anexos[$key % count($anexos)];
            $nomeOriginal = $anexo['nome'];
            $nomeArquivo = 'anexo_' . ($key + 1) . '_' . time() . '.' . $anexo['ext'];
            $caminho = '/uploads/anexos/' . $nomeArquivo;
            $tamanho = rand(1024 * 50, 1024 * 5000); // 50kb a 5mb
            $downloads = rand(5, 120);

            $stmt->execute([
                $postId,
                $usuarioId,
                $nomeOriginal,
                $nomeArquivo,
                $caminho,
                $anexo['ext'],
                $anexo['mime'],
                $tamanho,
                $downloads
            ]);
        }
        $this->mensagem("✅ Anexos criados com downloads registrados!", "success");
    }

    private function seedHistoricoPosts(): void
    {
        $this->mensagem("🕰️ Criando histórico de revisões dos posts...", "info");
        $posts = $this->db->query("SELECT id, usuario_id, titulo, resumo, conteudo FROM posts LIMIT 3")->fetchAll(PDO::FETCH_ASSOC);

        $stmt = $this->db->prepare("
            INSERT INTO historico_posts (post_id, usuario_id, titulo, resumo, conteudo, versao, cadastrado_em) 
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");

        foreach ($posts as $p) {
            // Cria versão 1 (mais antiga)
            $dataV1 = date('Y-m-d H:i:s', strtotime('-15 days'));
            $stmt->execute([
                $p['id'],
                $p['usuario_id'],
                $p['titulo'] . ' (Versão Inicial Rascunho)',
                'Este é o primeiro resumo provisório da postagem.',
                '<p>Primeira versão do artigo inicial contendo notas rascunhadas sobre o tema.</p>',
                1,
                $dataV1
            ]);

            // Cria versão 2 (intermediária)
            $dataV2 = date('Y-m-d H:i:s', strtotime('-10 days'));
            $stmt->execute([
                $p['id'],
                $p['usuario_id'],
                $p['titulo'] . ' (Segunda Revisão)',
                $p['resumo'],
                '<p>Texto revisado intermediário com formatação aprimorada pelo revisor do blog.</p>' . $p['conteudo'],
                2,
                $dataV2
            ]);
        }
        $this->mensagem("✅ Histórico de revisões de posts criado!", "success");
    }

    private function seedLogsEAuditoria(): void
    {
        $this->mensagem("🛡️ Injetando logs de atividades e registros de auditoria...", "info");
        $usuarios = $this->db->query("SELECT id FROM usuarios")->fetchAll(PDO::FETCH_COLUMN);
        $posts = $this->db->query("SELECT id, titulo FROM posts LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);

        // Logs de Atividades
        $stmtLog = $this->db->prepare("
            INSERT INTO logs_atividade (usuario_id, ip, navegador, modulo, acao, entidade, entidade_id, detalhes, resultado) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        // Auditoria
        $stmtAudit = $this->db->prepare("
            INSERT INTO auditoria (usuario_id, ip, evento, tabela, registro_id, antes, depois) 
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");

        $ips = ['127.0.0.1', '200.180.45.22', '189.12.3.4'];
        $browsers = [
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Safari/605.1.15',
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:109.0) Gecko/20100101 Firefox/119.0'
        ];

        foreach ($usuarios as $uId) {
            $ip = $ips[array_rand($ips)];
            $browser = $browsers[array_rand($browsers)];

            // Log de Login
            $stmtLog->execute([
                $uId,
                $ip,
                $browser,
                'autenticacao',
                'login',
                'usuarios',
                $uId,
                json_encode(['resultado' => 'sucesso', 'metodo' => 'formulario']),
                'sucesso'
            ]);

            // Log de Criação de Post (apenas para alguns)
            if ($uId <= 5) {
                $post = $posts[$uId - 1];

                $stmtLog->execute([
                    $uId,
                    $ip,
                    $browser,
                    'posts',
                    'post_criado',
                    'posts',
                    $post['id'],
                    json_encode(['titulo' => $post['titulo']]),
                    'sucesso'
                ]);

                // Registro de Auditoria
                $antes = null;
                $depois = [
                    'titulo' => $post['titulo'],
                    'status' => 'publicado',
                    'usuario_id' => $uId
                ];

                $stmtAudit->execute([
                    $uId,
                    $ip,
                    'create',
                    'posts',
                    $post['id'],
                    $antes ? json_encode($antes) : null,
                    json_encode($depois)
                ]);
            }
        }
        $this->mensagem("✅ Logs de atividades e auditoria salvos!", "success");
    }

    // ==========================================
    // Funções Auxiliares
    // ==========================================

    private function gerarSlug(string $texto): string
    {
        $texto = mb_strtolower($texto);
        $texto = preg_replace('/[áàãâä]/u', 'a', $texto);
        $texto = preg_replace('/[éèêë]/u', 'e', $texto);
        $texto = preg_replace('/[íìîï]/u', 'i', $texto);
        $texto = preg_replace('/[óòõôö]/u', 'o', $texto);
        $texto = preg_replace('/[úùûü]/u', 'u', $texto);
        $texto = preg_replace('/ç/u', 'c', $texto);
        $texto = preg_replace('/[^a-z0-9]+/u', '-', $texto);
        $texto = trim($texto, '-');

        // Adiciona um identificador curto e único para evitar colisões
        return $texto . '-' . substr(uniqid(), -5);
    }
}

