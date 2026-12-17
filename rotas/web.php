<?php

use App\Core\Rota;
use App\Core\Auditoria;
use App\Core\ClassLoaderLaravel;
use App\Core\Csrf;
use App\Core\Helpers;
use App\Core\Mensagem;
use App\Core\Sessao;

try {

    Rota::setDefaultNamespace('App\Controllers');

    // Class loader que injeta automaticamente `Request $request` nos métodos
    // dos controllers (padrão Laravel)
    Rota::setCustomClassLoader(new ClassLoaderLaravel());

    //==============================================================================
    // ===== Proteção CSRF global ==================================================
    // Toda requisição que altera estado (POST/PUT/PATCH/DELETE) precisa enviar
    // o token válido. Formulários usam {{ csrf_field() }}; AJAX usa o header
    // X-CSRF-TOKEN.
    //==============================================================================
    $metodo = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if (!in_array($metodo, ['GET', 'HEAD', 'OPTIONS'], true)) {
        new Sessao();
        if (!Csrf::validar()) {
            (new Mensagem())->erro('Sua sessão expirou ou o formulário é inválido. Tente novamente.')->flash();
            Helpers::redirecionar(Helpers::localhost() ? '/admin/login' : '/');
        }
    }

    //==============================================================================
    // ===== Rotas do site =========================================================
    //==============================================================================

    Rota::get(BASE_URL_SITE === '' ? '/' : BASE_URL_SITE, 'SiteController@index');

    Rota::get(BASE_URL_SITE . '/categorias', 'SiteController@categorias');
    // A categoria é resolvida pelo slug (ex.: /categoria/tecnologia)
    Rota::get(BASE_URL_SITE . '/categoria/{slug}', 'SiteController@categoria');
    Rota::get(BASE_URL_SITE . '/posts', 'SiteController@posts');
    Rota::get(BASE_URL_SITE . '/sobre-nos', 'SiteController@sobre');
    Rota::get(BASE_URL_SITE . '/post/{slug}', 'SiteController@post');
    Rota::match(['get', 'post'], BASE_URL_SITE . '/contato', 'SiteController@contato');
    Rota::post(BASE_URL_SITE . '/pesquisar', 'SiteController@pesquisar');

    // Páginas institucionais geridas no admin (Termos de Uso, Privacidade, etc.)
    Rota::get(BASE_URL_SITE . '/pagina/{slug}', 'SiteController@pagina');

    Rota::get(BASE_URL_SITE . '/404', 'SiteController@erro404');
    Rota::get(BASE_URL_SITE . '/robots.txt', 'SiteController@robots');
    Rota::get(BASE_URL_SITE . '/sitemap.xml', 'SiteController@sitemap');

    // ===== Painel do usuário (área pública/site) ==========================
    // Dashboard destinado aos níveis que não têm acesso ao painel admin
    Rota::get(BASE_URL_SITE . '/painel', 'PainelController@index');
    Rota::get(BASE_URL_SITE . '/painel/sair', 'PainelController@sair');
    Rota::get(BASE_URL_SITE . '/painel/perfil', 'PainelController@perfil');
    Rota::post(BASE_URL_SITE . '/painel/perfil', 'PainelController@atualizarPerfil');
    Rota::post(BASE_URL_SITE . '/painel/perfil/endereco', 'PainelController@atualizarEndereco');
    Rota::post(BASE_URL_SITE . '/painel/perfil/senha', 'PainelController@senha');
    Rota::post(BASE_URL_SITE . '/painel/perfil/avatar', 'PainelController@avatar');
    Rota::get(BASE_URL_SITE . '/painel/perfil/cep/{cep}', 'PainelController@buscarCep');

    // Posts do usuário no painel público
    Rota::get(BASE_URL_SITE . '/painel/posts', 'PainelController@posts');
    Rota::get(BASE_URL_SITE . '/painel/posts/lixeira', 'PainelController@lixeira');
    Rota::match(['get', 'post'], BASE_URL_SITE . '/painel/post/cadastrar', 'PainelController@cadastrar');
    Rota::match(['get', 'post'], BASE_URL_SITE . '/painel/post/editar/{id}', 'PainelController@editar');
    Rota::get(BASE_URL_SITE . '/painel/post/detalhes/{id}', 'PainelController@detalhes');
    Rota::post(BASE_URL_SITE . '/painel/post/enviar-revisao/{id}', 'PainelController@enviarParaRevisao');
    Rota::post(BASE_URL_SITE . '/painel/post/deletar/{id}', 'PainelController@deletar');
    Rota::post(BASE_URL_SITE . '/painel/post/restaurar/{id}', 'PainelController@Restaurar');
    Rota::post(BASE_URL_SITE . '/painel/post/excluir-definitivo/{id}', 'PainelController@excluirDefinitivo');
    Rota::get(BASE_URL_SITE . '/painel/post/{id}/visualizar', 'PainelController@postVisualizar');

    // Agenda do usuário no painel (CRUD + eventos do FullCalendar)
    Rota::get(BASE_URL_SITE . '/painel/agenda', 'AgendaController@index');
    Rota::get(BASE_URL_SITE . '/painel/agenda/eventos', 'AgendaController@eventos');
    Rota::get(BASE_URL_SITE . '/painel/agenda/cadastrar', 'AgendaController@cadastrar');
    Rota::post(BASE_URL_SITE . '/painel/agenda/armazenar', 'AgendaController@armazenar');
    Rota::get(BASE_URL_SITE . '/painel/agenda/lixeira', 'AgendaController@lixeira');
    Rota::get(BASE_URL_SITE . '/painel/agenda/editar/{id}', 'AgendaController@editar');
    Rota::post(BASE_URL_SITE . '/painel/agenda/atualizar/{id}', 'AgendaController@atualizar');
    Rota::post(BASE_URL_SITE . '/painel/agenda/atualizar-datas/{id}', 'AgendaController@atualizarDatas');
    Rota::get(BASE_URL_SITE . '/painel/agenda/detalhes/{id}', 'AgendaController@detalhes');
    Rota::post(BASE_URL_SITE . '/painel/agenda/deletar/{id}', 'AgendaController@deletar');
    Rota::post(BASE_URL_SITE . '/painel/agenda/restaurar/{id}', 'AgendaController@restaurar');
    Rota::post(BASE_URL_SITE . '/painel/agenda/excluir-permanente/{id}', 'AgendaController@excluirPermanente');

    //==============================================================================
    // ===== Rotas do admin ========================================================
    //==============================================================================
    Rota::group(['namespace' => 'Admin'], function () {

        //Rotas de Login
        Rota::match(['get', 'post'], BASE_URL_ADMIN . '/', 'LoginController@login');
        Rota::match(['get', 'post'], BASE_URL_ADMIN . '/login', 'LoginController@login');
        Rota::get(BASE_URL_ADMIN . '/logout', 'LoginController@logout');
        Rota::match(['get', 'post'], BASE_URL_ADMIN . '/cadastrar', 'RegistroController@cadastrar');
        Rota::get(BASE_URL_ADMIN . '/verificar-email/{token}', 'RegistroController@verificarEmail');
        Rota::match(['get', 'post'], BASE_URL_ADMIN . '/esqueci-senha', 'RecuperarSenhaController@esqueci');
        Rota::match(['get', 'post'], BASE_URL_ADMIN . '/redefinir-senha/{token}', 'RecuperarSenhaController@redefinir');

        //Rotas de Perfil
        Rota::get(BASE_URL_ADMIN . '/perfil', 'PerfilController@index');
        Rota::post(BASE_URL_ADMIN . '/perfil/atualizar', 'PerfilController@atualizar');
        Rota::post(BASE_URL_ADMIN . '/perfil/avatar', 'PerfilController@avatar');
        Rota::post(BASE_URL_ADMIN . '/perfil/avatar/remover', 'PerfilController@removerAvatar');
        Rota::post(BASE_URL_ADMIN . '/perfil/senha', 'PerfilController@senha');

        //Rotas de dashboard
        Rota::get(BASE_URL_ADMIN . '/dashboard', 'DashboardController@index'); // Dashboard inicial
        Rota::get(BASE_URL_ADMIN . '/dashboard/index', 'DashboardController@index');

        //Rotas de níveis de acesso
        Rota::get(BASE_URL_ADMIN . '/permissoes', 'PermissaoController@index'); // Listagem de níveis de acesso
        Rota::get(BASE_URL_ADMIN . '/permissoes/datatable', 'PermissaoController@datatable');
        Rota::get(BASE_URL_ADMIN . '/permissao/cadastrar', 'PermissaoController@cadastrar'); // Mostrar o formulário de cadastro de nível de acesso
        Rota::post(BASE_URL_ADMIN . '/permissao/armazenar', 'PermissaoController@armazenar'); // Processar o formulário de cadastro de nível de acesso
        Rota::get(BASE_URL_ADMIN . '/permissao/editar/{id}', 'PermissaoController@editar'); // Mostrar o formulário de edição de nível de acesso
        Rota::post(BASE_URL_ADMIN . '/permissao/atualizar/{id}', 'PermissaoController@atualizar'); // Processar o formulário de edição de nível de acesso
        Rota::get(BASE_URL_ADMIN . '/permissao/detalhes/{id}', 'PermissaoController@detalhes'); // Mostrar os detalhes de um nível de acesso
        //Rota::get(BASE_URL_ADMIN . '/permissao/permissoes/{id}', 'PermissaoController@permissoes'); // Mostrar as permissões de um nível de acesso
        Rota::post(BASE_URL_ADMIN . '/permissao/deletar/{id}', 'PermissaoController@deletar'); // Deletar um nível de acesso

        //Rotas de níveis de acesso
        Rota::get(BASE_URL_ADMIN . '/niveis-acesso', 'NivelAcessoController@index'); // Listagem de níveis de acesso
        Rota::get(BASE_URL_ADMIN . '/niveis-acesso/cadastrar', 'NivelAcessoController@cadastrar'); // Mostrar o formulário de cadastro de nível de acesso
        Rota::post(BASE_URL_ADMIN . '/niveis-acesso/armazenar', 'NivelAcessoController@armazenar'); // Processar o formulário de cadastro de nível de acesso
        Rota::get(BASE_URL_ADMIN . '/niveis-acesso/editar/{id}', 'NivelAcessoController@editar'); // Mostrar o formulário de edição de nível de acesso
        Rota::post(BASE_URL_ADMIN . '/niveis-acesso/atualizar/{id}', 'NivelAcessoController@atualizar'); // Processar o formulário de edição de nível de acesso
        Rota::get(BASE_URL_ADMIN . '/niveis-acesso/detalhes/{id}', 'NivelAcessoController@detalhes'); // Mostrar os detalhes de um nível de acesso
        Rota::get(BASE_URL_ADMIN . '/niveis-acesso/permissoes/{id}', 'NivelAcessoController@permissoes'); // Mostrar as permissões de um nível de acesso
        Rota::post(BASE_URL_ADMIN . '/niveis-acesso/atualizar-permissoes/{id}', 'NivelAcessoController@atualizarPermissoes'); // Atualizar permissões de um nível de acesso
        Rota::post(BASE_URL_ADMIN . '/niveis-acesso/deletar/{id}', 'NivelAcessoController@deletar'); // Deletar um nível de acesso

        //Rotas de auditoria
        Rota::get(BASE_URL_ADMIN . '/auditoria', 'AuditoriaController@index'); // Listagem de usuários com auditoria
        Rota::get(BASE_URL_ADMIN . '/auditoria/usuario/{id}', 'AuditoriaController@usuario'); // Timeline das ações de um usuário
        Rota::get(BASE_URL_ADMIN . '/auditoria/exportar', 'AuditoriaController@exportar'); // Exportar auditoria em CSV

        //Rotas do log de atividade (logs_atividade)
        Rota::get(BASE_URL_ADMIN . '/atividade', 'AtividadeController@index'); // Listagem do log de atividade
        Rota::get(BASE_URL_ADMIN . '/atividade/index', 'AtividadeController@index');
        Rota::get(BASE_URL_ADMIN . '/atividade/exportar', 'AtividadeController@exportar'); // Exportar o log em CSV

        //Rotas de usuarios
        Rota::get(BASE_URL_ADMIN . '/usuarios', 'UsuarioController@index'); // Listagem de usuários
        Rota::get(BASE_URL_ADMIN . '/usuarios/datatable', 'UsuarioController@datatable');
        Rota::get(BASE_URL_ADMIN . '/usuario/cadastrar', 'UsuarioController@cadastrar'); // Mostrar o formulário de cadastro de usuário
        Rota::post(BASE_URL_ADMIN . '/usuario/armazenar', 'UsuarioController@armazenar'); // Processar o formulário de cadastro de usuário
        Rota::get(BASE_URL_ADMIN . '/usuario/editar/{id}', 'UsuarioController@editar'); // Mostrar o formulário de edição de usuário
        Rota::post(BASE_URL_ADMIN . '/usuario/atualizar/{id}', 'UsuarioController@atualizar'); // Processar o formulário de edição de usuário
        Rota::get(BASE_URL_ADMIN . '/usuario/detalhes/{id}', 'UsuarioController@detalhes'); // Mostrar os detalhes de um usuário
        Rota::get(BASE_URL_ADMIN . '/usuario/lixeira', 'UsuarioController@lixeira'); // Mostrar os usuários na lixeira
        Rota::post(BASE_URL_ADMIN . '/usuario/restaurar/{id}', 'UsuarioController@restaurar'); // Restaurar um usuário da lixeira
        Rota::post(BASE_URL_ADMIN . '/usuario/excluir-permanente/{id}', 'UsuarioController@excluirPermanente'); // Remover definitivamente um usuário
        Rota::post(BASE_URL_ADMIN . '/usuario/deletar/{id}', 'UsuarioController@deletar'); // Deletar um usuário

        //Rotas de categorias
        Rota::get(BASE_URL_ADMIN . '/categorias', 'CategoriaController@index');  //Mostra a listagem de  categoria
        Rota::get(BASE_URL_ADMIN . '/categorias/index', 'CategoriaController@index'); //Mostra a listagem de  categoria
        Rota::get(BASE_URL_ADMIN . '/categoria/detalhes/{id}',  'CategoriaController@detalhes'); //Mostra os detalhes de uma categoria
        Rota::get(BASE_URL_ADMIN . '/categoria/cadastrar', 'CategoriaController@cadastrar'); //Mostra o formulário de cadastro de categoria
        Rota::post(BASE_URL_ADMIN . '/categoria/armazenar', 'CategoriaController@armazenar'); //Processa o formulário de cadastro de categoria
        Rota::get(BASE_URL_ADMIN . '/categoria/editar/{id}', 'CategoriaController@editar'); //Mostra o formulário de edição de categoria
        Rota::post(BASE_URL_ADMIN . '/categoria/atualizar/{id}', 'CategoriaController@atualizar'); //Processa o formulário de edição de categoria
        Rota::get(BASE_URL_ADMIN . '/categoria/lixeira', 'CategoriaController@lixeira'); //Mostra as categorias excluídas
        Rota::post(BASE_URL_ADMIN . '/categoria/restaurar/{id}', 'CategoriaController@restaurar'); //Restaura uma categoria da lixeira
        Rota::post(BASE_URL_ADMIN . '/categoria/excluir-permanente/{id}', 'CategoriaController@excluirPermanente'); //Remove definitivamente uma categoria
        Rota::post(BASE_URL_ADMIN . '/categoria/deletar/{id}', 'CategoriaController@deletar'); //Deleta uma categoria

        //Rotas da agenda administrativa
        Rota::get(BASE_URL_ADMIN . '/agendas', 'AgendaController@index'); // Listagem da agenda
        Rota::get(BASE_URL_ADMIN . '/agendas/index', 'AgendaController@index'); // Listagem da agenda
        Rota::get(BASE_URL_ADMIN . '/agenda/eventos', 'AgendaController@eventos'); // Eventos do FullCalendar
        Rota::get(BASE_URL_ADMIN . '/agenda/cadastrar', 'AgendaController@cadastrar'); // Formulário de cadastro
        Rota::post(BASE_URL_ADMIN . '/agenda/armazenar', 'AgendaController@armazenar'); // Processa o cadastro
        Rota::get(BASE_URL_ADMIN . '/agenda/editar/{id}', 'AgendaController@editar'); // Formulário de edição
        Rota::post(BASE_URL_ADMIN . '/agenda/atualizar/{id}', 'AgendaController@atualizar'); // Processa a edição
        Rota::post(BASE_URL_ADMIN . '/agenda/atualizar-datas/{id}', 'AgendaController@atualizarDatas'); // Move/redimensiona no calendário
        Rota::get(BASE_URL_ADMIN . '/agenda/detalhes/{id}', 'AgendaController@detalhes'); // Detalhes do compromisso
        Rota::get(BASE_URL_ADMIN . '/agenda/lixeira', 'AgendaController@lixeira'); // Lixeira da agenda
        Rota::post(BASE_URL_ADMIN . '/agenda/deletar/{id}', 'AgendaController@deletar'); // Move para a lixeira
        Rota::post(BASE_URL_ADMIN . '/agenda/restaurar/{id}', 'AgendaController@restaurar'); // Restaura da lixeira
        Rota::post(BASE_URL_ADMIN . '/agenda/excluir-permanente/{id}', 'AgendaController@excluirPermanente'); // Exclui definitivamente

        //Rotas de carousels
        Rota::get(BASE_URL_ADMIN . '/carousels', 'CarouselController@index'); // Mostra a listagem de carousels
        Rota::get(BASE_URL_ADMIN . '/carousels/index', 'CarouselController@index'); // Mostra a listagem de carousels
        Rota::get(BASE_URL_ADMIN . '/carousel/detalhes/{id}', 'CarouselController@detalhes'); // Mostra os detalhes de um carousel
        Rota::get(BASE_URL_ADMIN . '/carousel/cadastrar', 'CarouselController@cadastrar'); // Mostra o formulário de cadastro de carousel
        Rota::post(BASE_URL_ADMIN . '/carousel/armazenar', 'CarouselController@armazenar'); // Processa o formulário de cadastro de carousel
        Rota::get(BASE_URL_ADMIN . '/carousel/editar/{id}', 'CarouselController@editar'); // Mostra o formulário de edição de carousel
        Rota::post(BASE_URL_ADMIN . '/carousel/atualizar/{id}', 'CarouselController@atualizar'); // Processa o formulário de edição de carousel
        Rota::post(BASE_URL_ADMIN . '/carousel/deletar/{id}', 'CarouselController@deletar'); // Deleta um carousel
        Rota::post(BASE_URL_ADMIN . '/carousel/mover-acima/{id}', 'CarouselController@moverAcima'); // Move um carousel para cima
        Rota::post(BASE_URL_ADMIN . '/carousel/mover-abaixo/{id}', 'CarouselController@moverAbaixo'); // Move um carousel para baixo

        //Rotas de menus
        Rota::get(BASE_URL_ADMIN . '/menus', 'MenuController@index'); // Mostra a listagem de menus
        Rota::get(BASE_URL_ADMIN . '/menus/index', 'MenuController@index'); // Mostra a listagem de menus
        Rota::get(BASE_URL_ADMIN . '/menu/detalhes/{id}', 'MenuController@detalhes'); // Mostra os itens de um menu
        Rota::get(BASE_URL_ADMIN . '/menu/cadastrar', 'MenuController@cadastrar'); // Mostra o formulário de cadastro de menu
        Rota::post(BASE_URL_ADMIN . '/menu/armazenar', 'MenuController@armazenar'); // Processa o formulário de cadastro de menu
        Rota::get(BASE_URL_ADMIN . '/menu/editar/{id}', 'MenuController@editar'); // Mostra o formulário de edição de menu
        Rota::post(BASE_URL_ADMIN . '/menu/atualizar/{id}', 'MenuController@atualizar'); // Processa o formulário de edição de menu
        Rota::get(BASE_URL_ADMIN . '/menu/lixeira', 'MenuController@lixeira'); // Mostra os menus excluídos
        Rota::post(BASE_URL_ADMIN . '/menu/restaurar/{id}', 'MenuController@restaurar'); // Restaura um menu da lixeira
        Rota::post(BASE_URL_ADMIN . '/menu/excluir-permanente/{id}', 'MenuController@excluirPermanente'); // Remove definitivamente um menu
        Rota::post(BASE_URL_ADMIN . '/menu/deletar/{id}', 'MenuController@deletar'); // Deleta um menu

        //Rotas dos itens de menus
        Rota::get(BASE_URL_ADMIN . '/menu/item/cadastrar/{menuId}', 'MenuController@cadastrarItem'); // Formulário de novo item
        Rota::post(BASE_URL_ADMIN . '/menu/item/armazenar/{menuId}', 'MenuController@armazenarItem'); // Processa o novo item
        Rota::get(BASE_URL_ADMIN . '/menu/item/editar/{id}', 'MenuController@editarItem'); // Formulário de edição do item
        Rota::post(BASE_URL_ADMIN . '/menu/item/atualizar/{id}', 'MenuController@atualizarItem'); // Processa a edição do item
        Rota::post(BASE_URL_ADMIN . '/menu/item/deletar/{id}', 'MenuController@deletarItem'); // Remove o item do menu
        Rota::post(BASE_URL_ADMIN . '/menu/item/mover-cima/{id}', 'MenuController@moverItemParaCima'); // Sobe a ordem do item
        Rota::post(BASE_URL_ADMIN . '/menu/item/mover-abaixo/{id}', 'MenuController@moverItemParaBaixo'); // Desce a ordem do item

        //Rotas de páginas (conteúdos institucionais do site)
        Rota::get(BASE_URL_ADMIN . '/paginas', 'PaginaController@index'); // Listagem de páginas
        Rota::get(BASE_URL_ADMIN . '/paginas/index', 'PaginaController@index'); // Listagem de páginas
        Rota::get(BASE_URL_ADMIN . '/pagina/detalhes/{id}', 'PaginaController@detalhes'); // Detalhes de uma página
        Rota::get(BASE_URL_ADMIN . '/pagina/cadastrar', 'PaginaController@cadastrar'); // Formulário de cadastro
        Rota::post(BASE_URL_ADMIN . '/pagina/armazenar', 'PaginaController@armazenar'); // Processa o cadastro
        Rota::get(BASE_URL_ADMIN . '/pagina/editar/{id}', 'PaginaController@editar'); // Formulário de edição
        Rota::post(BASE_URL_ADMIN . '/pagina/atualizar/{id}', 'PaginaController@atualizar'); // Processa a edição
        Rota::get(BASE_URL_ADMIN . '/pagina/lixeira', 'PaginaController@lixeira'); // Páginas excluídas
        Rota::post(BASE_URL_ADMIN . '/pagina/restaurar/{id}', 'PaginaController@restaurar'); // Restaura uma página
        Rota::post(BASE_URL_ADMIN . '/pagina/excluir-permanente/{id}', 'PaginaController@excluirPermanente'); // Remove definitivamente
        Rota::post(BASE_URL_ADMIN . '/pagina/deletar/{id}', 'PaginaController@deletar'); // Deleta uma página

        //Rotas de redes sociais (links exibidos no cabeçalho e rodapé)
        Rota::get(BASE_URL_ADMIN . '/redes-sociais', 'RedeSocialController@index'); // Listagem de redes sociais
        Rota::get(BASE_URL_ADMIN . '/redes-sociais/index', 'RedeSocialController@index'); // Listagem de redes sociais
        Rota::get(BASE_URL_ADMIN . '/rede-social/detalhes/{id}', 'RedeSocialController@detalhes'); // Detalhes
        Rota::get(BASE_URL_ADMIN . '/rede-social/cadastrar', 'RedeSocialController@cadastrar'); // Formulário de cadastro
        Rota::post(BASE_URL_ADMIN . '/rede-social/armazenar', 'RedeSocialController@armazenar'); // Processa o cadastro
        Rota::get(BASE_URL_ADMIN . '/rede-social/editar/{id}', 'RedeSocialController@editar'); // Formulário de edição
        Rota::post(BASE_URL_ADMIN . '/rede-social/atualizar/{id}', 'RedeSocialController@atualizar'); // Processa a edição
        Rota::get(BASE_URL_ADMIN . '/rede-social/lixeira', 'RedeSocialController@lixeira'); // Redes sociais excluídas
        Rota::post(BASE_URL_ADMIN . '/rede-social/restaurar/{id}', 'RedeSocialController@restaurar'); // Restaura
        Rota::post(BASE_URL_ADMIN . '/rede-social/excluir-permanente/{id}', 'RedeSocialController@excluirPermanente'); // Remove definitivamente
        Rota::post(BASE_URL_ADMIN . '/rede-social/deletar/{id}', 'RedeSocialController@deletar'); // Deleta
        Rota::post(BASE_URL_ADMIN . '/rede-social/mover-cima/{id}', 'RedeSocialController@moverParaCima'); // Sobe a ordem
        Rota::post(BASE_URL_ADMIN . '/rede-social/mover-abaixo/{id}', 'RedeSocialController@moverParaBaixo'); // Desce a ordem

        //Rotas de configurações (inclui todo o conteúdo do rodapé)
        Rota::get(BASE_URL_ADMIN . '/configuracoes', 'ConfiguracaoController@index'); // Lista os grupos
        Rota::get(BASE_URL_ADMIN . '/configuracoes/index', 'ConfiguracaoController@index'); // Lista os grupos
        Rota::get(BASE_URL_ADMIN . '/configuracoes/cadastrar', 'ConfiguracaoController@cadastrar'); // Nova configuração
        Rota::post(BASE_URL_ADMIN . '/configuracoes/armazenar', 'ConfiguracaoController@armazenar'); // Processa nova configuração
        Rota::get(BASE_URL_ADMIN . '/configuracoes/{grupo}', 'ConfiguracaoController@grupo'); // Formulário de um grupo
        Rota::post(BASE_URL_ADMIN . '/configuracoes/{grupo}/atualizar', 'ConfiguracaoController@atualizarGrupo'); // Salva o grupo
        Rota::post(BASE_URL_ADMIN . '/configuracao/deletar/{id}', 'ConfiguracaoController@deletar'); // Exclui uma configuração

        //Rotas de contatos (mensagens recebidas pelo site)
        Rota::get(BASE_URL_ADMIN . '/contatos', 'ContatoController@index'); // Listagem de mensagens de contato
        Rota::get(BASE_URL_ADMIN . '/contatos/index', 'ContatoController@index'); // Listagem de mensagens de contato
        Rota::get(BASE_URL_ADMIN . '/contato/detalhes/{id}', 'ContatoController@detalhes'); // Detalhes de uma mensagem
        Rota::post(BASE_URL_ADMIN . '/contato/deletar/{id}', 'ContatoController@deletar'); // Exclui uma mensagem
        Rota::get(BASE_URL_ADMIN . '/contatos/topbar', 'ContatoController@topbar'); // JSON da topbar
        Rota::post(BASE_URL_ADMIN . '/contato/marcar-lida/{id}', 'ContatoController@marcarLida'); // Marca uma mensagem como lida
        Rota::post(BASE_URL_ADMIN . '/contato/marcar-todas', 'ContatoController@marcarTodas'); // Marca todas como lidas

        //Rotas de notificações
        Rota::get(BASE_URL_ADMIN . '/notificacoes', 'NotificacaoController@index');
        Rota::get(BASE_URL_ADMIN . '/notificacoes/index', 'NotificacaoController@index');
        Rota::get(BASE_URL_ADMIN . '/notificacoes/topbar', 'NotificacaoController@topbar'); // JSON da topbar
        Rota::get(BASE_URL_ADMIN . '/notificacao/cadastrar', 'NotificacaoController@cadastrar');
        Rota::post(BASE_URL_ADMIN . '/notificacao/armazenar', 'NotificacaoController@armazenar');
        Rota::get(BASE_URL_ADMIN . '/notificacao/editar/{id}', 'NotificacaoController@editar');
        Rota::post(BASE_URL_ADMIN . '/notificacao/atualizar/{id}', 'NotificacaoController@atualizar');
        Rota::get(BASE_URL_ADMIN . '/notificacao/detalhes/{id}', 'NotificacaoController@detalhes');
        Rota::post(BASE_URL_ADMIN . '/notificacao/deletar/{id}', 'NotificacaoController@deletar');
        Rota::post(BASE_URL_ADMIN . '/notificacao/marcar-lida/{id}', 'NotificacaoController@marcarLida');
        Rota::post(BASE_URL_ADMIN . '/notificacao/marcar-todas', 'NotificacaoController@marcarTodas');

        //Rotas de posts
        Rota::get(BASE_URL_ADMIN . '/posts', 'PostController@index'); // Listagem de posts
        Rota::get(BASE_URL_ADMIN . '/posts/index', 'PostController@index'); // Listagem de posts
        Rota::get(BASE_URL_ADMIN . '/post/detalhes/{id}',  'PostController@detalhes');
        Rota::match(['get', 'post'], BASE_URL_ADMIN . '/post/cadastrar', 'PostController@cadastrar');
        Rota::match(['get', 'post'], BASE_URL_ADMIN . '/post/editar/{id}', 'PostController@editar');
        Rota::post(BASE_URL_ADMIN . '/post/deletar/{id}', 'PostController@deletar');

        //Rotas da fila editorial (aprovar, rejeitar, revisar e publicar)
        Rota::get(BASE_URL_ADMIN . '/revisoes', 'RevisaoPostController@index'); // Listagem da fila editorial
        Rota::get(BASE_URL_ADMIN . '/revisoes/index', 'RevisaoPostController@index');
        Rota::get(BASE_URL_ADMIN . '/revisao/detalhes/{id}', 'RevisaoPostController@detalhes'); // Histórico do post
        Rota::post(BASE_URL_ADMIN . '/revisao/iniciar/{id}', 'RevisaoPostController@iniciar'); // Retira o post da fila
        Rota::post(BASE_URL_ADMIN . '/revisao/enviar/{id}', 'RevisaoPostController@enviar'); // Envia o rascunho para a fila
        Rota::post(BASE_URL_ADMIN . '/revisao/aprovar/{id}', 'RevisaoPostController@aprovar');
        Rota::post(BASE_URL_ADMIN . '/revisao/rejeitar/{id}', 'RevisaoPostController@rejeitar');
        Rota::post(BASE_URL_ADMIN . '/revisao/devolver/{id}', 'RevisaoPostController@devolver');
        Rota::post(BASE_URL_ADMIN . '/revisao/publicar/{id}', 'RevisaoPostController@publicar');
        Rota::post(BASE_URL_ADMIN . '/revisao/aprovar-revisao/{id}', 'RevisaoPostController@aprovarRevisao');
        Rota::post(BASE_URL_ADMIN . '/revisao/rejeitar-revisao/{id}', 'RevisaoPostController@rejeitarRevisao');

        //Rotas de tags
        Rota::get(BASE_URL_ADMIN . '/tags', 'TagController@index');  //Mostra a listagem de tags
        Rota::get(BASE_URL_ADMIN . '/tags/index', 'TagController@index'); //Mostra a listagem de tags
        Rota::get(BASE_URL_ADMIN . '/tag/detalhes/{id}',  'TagController@detalhes'); //Mostra os detalhes de uma tag
        Rota::get(BASE_URL_ADMIN . '/tag/cadastrar', 'TagController@cadastrar'); //Mostra o formulário de cadastro de tag
        Rota::post(BASE_URL_ADMIN . '/tag/armazenar', 'TagController@armazenar'); //Processa o formulário de cadastro de tag
        Rota::get(BASE_URL_ADMIN . '/tag/editar/{id}', 'TagController@editar'); //Mostra o formulário de edição de tag
        Rota::post(BASE_URL_ADMIN . '/tag/atualizar/{id}', 'TagController@atualizar'); //Processa o formulário de edição de tag
        Rota::post(BASE_URL_ADMIN . '/tag/deletar/{id}', 'TagController@deletar'); //Deleta uma tag

        //Rotas de Post Tags
        Rota::get(BASE_URL_ADMIN . '/post-tags', 'PostTagController@index');  //Mostra a listagem de tags relacionadas a um post
        Rota::get(BASE_URL_ADMIN . '/post-tags/index', 'PostTagController@index'); //Mostra a listagem de tags relacionadas a um post
        Rota::get(BASE_URL_ADMIN . '/post-tag/detalhes/{id}',  'PostTagController@detalhes'); //Mostra os detalhes de uma tag
        Rota::get(BASE_URL_ADMIN . '/post-tag/cadastrar', 'PostTagController@cadastrar'); //Mostra o formulário de cadastro de tag
        Rota::post(BASE_URL_ADMIN . '/post-tag/armazenar', 'PostTagController@armazenar'); //Processa o formulário de cadastro de tag
        Rota::get(BASE_URL_ADMIN . '/post-tag/editar/{id}', 'PostTagController@editar'); //Mostra o formulário de edição de tag
        Rota::post(BASE_URL_ADMIN . '/post-tag/atualizar/{id}', 'PostTagController@atualizar'); //Processa o formulário de edição de tag
        Rota::post(BASE_URL_ADMIN . '/post-tag/deletar/{id}', 'PostTagController@deletar'); //Deleta uma tag

        //Rotas de Limpeza de Logs
        Rota::get(BASE_URL_ADMIN . '/limpeza-logs', 'LimpezaLogsController@index');
        Rota::post(BASE_URL_ADMIN . '/limpeza-logs/limpar', 'LimpezaLogsController@limpar');

        //Rotas do assistente de instalação (somente super administrador)
        Rota::get(BASE_URL_ADMIN . '/instalacao', 'InstalacaoController@index');
        Rota::post(BASE_URL_ADMIN . '/instalacao/atualizar', 'InstalacaoController@atualizar');
        Rota::post(BASE_URL_ADMIN . '/instalacao/migracoes', 'InstalacaoController@migracoes');



    });

    // Rastreabilidade automática de todas as rotas do admin
    Auditoria::registrarHook();

    Rota::start();
} catch (\Throwable $exception) {

    if (Helpers::localhost() || (defined('APP_ENV') && APP_ENV === 'development')) {
        echo "Erro na rota: " . $exception;
        die;
    } else {
        Helpers::redirecionar('404');
    }
}
