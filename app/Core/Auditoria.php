<?php

namespace App\Core;

use App\Controllers\UsuarioController;
use App\Models\AuditoriaModel;

/**
 * Auditoria — registra automaticamente as ações do usuário logado.
 *
 * Uso:
 *   Auditoria::registrar('create', 'posts', 10, null, $depois);
 *   Auditoria::registrar('update', 'usuarios', 5, $antes, $depois);
 *   Auditoria::registrar('delete', 'categorias', 3, $antes, null);
 *   Auditoria::login();  /  Auditoria::logout();
 */
class Auditoria
{
    /**
     * Flag por requisição: true quando algum controller já registrou auditoria
     * manualmente nesta requisição. O hook global (EVENT_LOAD) consulta essa flag
     * para não gerar registro duplicado.
     */
    public static bool $jaRegistrouNestaRequisicao = false;

    /**
     * Rotas (início do caminho admin) que NÃO devem ser auditadas automaticamente.
     * Evita ruído e loops (ex.: ver a própria auditoria não gera auditoria).
     */
    private const ROTAS_IGNORADAS = [
        '/auditoria',
        '/logout',
        '/login',
        '/cadastrar',
        '/verificar-email',
        '/esqueci-senha',
        '/redefinir-senha',
        '/dashboard',
    ];

    /**
     * Mapa controller → tabela para nomear o recurso auditado.
     */
    private const TABELAS = [
        'TagController'          => 'tags',
        'PostTagController'      => 'post_tags',
        'CategoriaController'    => 'categorias',
        'AgendaController'       => 'agendas',
        'UsuarioController'      => 'usuarios',
        'PostController'         => 'posts',
        'CarouselController'     => 'carousels',
        'MenuController'         => 'menus',
        'ContatoController'      => 'contatos',
        'NotificacaoController'  => 'notificacoes',
        'NivelAcessoController'  => 'niveis_acesso',
        'PermissaoController'    => 'permissoes',
        'PerfilController'       => 'usuarios',
        'LoginController'        => 'usuarios',
        'RegistroController'     => 'usuarios',
        'RecuperarSenhaController' => 'usuarios',
    ];

    /** Captura o IP real do cliente (inclusive atrás de proxy). */
    public static function ip(): string
    {
        $fontes = [
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_REAL_IP',
            'HTTP_CF_CONNECTING_IP',
            'REMOTE_ADDR',
        ];

        foreach ($fontes as $chave) {
            $ip = filter_input(INPUT_SERVER, $chave, FILTER_VALIDATE_IP);
            if ($ip) {
                // X-Forwarded-For pode trazer uma lista; usa o primeiro
                return explode(',', $ip)[0];
            }
        }

        return '0.0.0.0';
    }

    /**
     * Registra um evento de auditoria com o usuário logado e IP atuais.
     * O registro é protegido por try/catch para que uma falha na auditoria
     * jamais interrompa a ação principal do usuário.
     *
     * @param string $evento
     * @param string $tabela
     * @param int $registroId
     * @param array|null $antes
     * @param array|null $depois
     * @return bool
     */
    public static function registrar(string $evento, string $tabela, int $registroId, ?array $antes = null, ?array $depois = null): bool
    {
        try {
            $usuario = UsuarioController::usuario();
            $ok = (new AuditoriaModel())->registrar(
                $usuario->id ?? null,
                $evento,
                $tabela,
                $registroId,
                self::ip(),
                $antes,
                $depois
            );

            if ($ok) {
                self::$jaRegistrouNestaRequisicao = true;
            }

            return $ok;
        } catch (\Throwable $e) {
            error_log('[Auditoria] Falha ao registrar ação: ' . $e->getMessage());
            return false;
        }
    }

    



    /** Registra um evento de criação (INSERT). */
    public static function criar(string $tabela, int $registroId, array $depois): bool
    {
        return self::registrar('create', $tabela, $registroId, null, $depois);
    }

    /**
     * Registra um evento de atualização (UPDATE).
     *
     * A ordem ($antes, $depois) é mantida por compatibilidade com as
     * chamadas existentes; ambos são opcionais para não gerar o aviso
     * de "parâmetro opcional antes de obrigatório" do PHP 8.4.
     *
     * @param string $tabela
     * @param int $registroId
     * @param array|null $antes
     * @param array|null $depois
     * @return bool
     */
    public static function atualizar(string $tabela, int $registroId, ?array $antes = null, ?array $depois = null): bool
    {
        return self::registrar('update', $tabela, $registroId, $antes, $depois);
    }

    /** Registra um evento de exclusão (DELETE). */
    public static function excluir(string $tabela, int $registroId, array $antes): bool
    {
        return self::registrar('delete', $tabela, $registroId, $antes, null);
    }

    /** Registra um login de usuário. */
    public static function login(int $usuarioId): bool
    {
        try {
            $ok = (new AuditoriaModel())->registrar(
                $usuarioId,
                'login',
                'usuarios',
                $usuarioId,
                self::ip(),
                null,
                ['resultado' => 'sucesso']
            );

            if ($ok) {
                self::$jaRegistrouNestaRequisicao = true;
            }

            return $ok;
        } catch (\Throwable $e) {
            error_log('[Auditoria] Falha ao registrar login: ' . $e->getMessage());
            return false;
        }
    }

    /** Registra um logout de usuário. */
    public static function logout(int $usuarioId): bool
    {
        try {
            $ok = (new AuditoriaModel())->registrar(
                $usuarioId,
                'logout',
                'usuarios',
                $usuarioId,
                self::ip(),
                null,
                ['resultado' => 'sucesso']
            );

            if ($ok) {
                self::$jaRegistrouNestaRequisicao = true;
            }

            return $ok;
        } catch (\Throwable $e) {
            error_log('[Auditoria] Falha ao registrar logout: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Registra o hook global de rastreabilidade.
     *
     * Toda rota do admin renderizada por um usuário logado gera um registro
     * automático de auditoria (evento 'view' para GET, 'action' para POST).
     * Se o controller já chamou Auditoria manualmente na mesma requisição
     * (flag $jaRegistrouNestaRequisicao), o hook pula para não duplicar.
     *
     * A rota é capturada pelo adaptador App\Core\Rota antes de o controller
     * executar, e a gravação ocorre num shutdown function — assim funciona
     * mesmo quando o controller redireciona (Helpers::redirecionar() usa
     * exit()) ou quando nada é logado manualmente.
     *
     * Chamar no bootstrap do roteador, antes de Rota::start().
     */
    public static function registrarHook(): void
    {
        static $registrado = false;

        if ($registrado) {
            return;
        }

        $registrado = true;

        register_shutdown_function(static function (): void {
            self::gravarAcessoPendente();
        });
    }

    /** Dados da rota pendente para gravar no fim da requisição. */
    private static ?array $pendente = null;

    /**
     * Captura os dados da rota prestes a ser executada (chamado por
     * App\Core\Rota antes de instanciar o controller).
     *
     * @param string $url        Caminho da requisição (sem query string)
     * @param string $controller FQCN do controller
     * @param string $metodo     Método que será executado
     * @param array<string, string> $parametros Parâmetros da rota
     */
    public static function capturarAcesso(string $url, string $controller, string $metodo, array $parametros = []): void
    {
        // Apenas rotas do painel admin
        if (strpos($url, BASE_URL_ADMIN) !== 0) {
            return;
        }

        $rota = substr($url, strlen(BASE_URL_ADMIN));

        foreach (self::ROTAS_IGNORADAS as $ignorada) {
            if ($rota === $ignorada || str_starts_with($rota, $ignorada . '/')) {
                return;
            }
        }

        if ($controller === '' || $metodo === '') {
            return;
        }

        $nomeClasse = basename(str_replace('\\', '/', $controller));

        $tabela = self::TABELAS[$nomeClasse] ?? strtolower(str_replace('Controller', '', $nomeClasse));

        $registroId = (int) ($parametros['id'] ?? 0);

        $metodoHttp = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

        self::$pendente = [
            'url'        => $url,
            'rota'       => $rota,
            'evento'     => $metodoHttp === 'POST' ? 'action' : 'view',
            'tabela'     => $tabela ?: $rota,
            'registro_id' => $registroId,
            'metodo'     => $metodoHttp,
            'controller' => $controller . '@' . $metodo,
        ];
    }

    /**
     * Grava a rota pendente no fim da requisição, se nenhuma auditoria manual
     * tiver sido feita. Executa também após exit() de redirecionamentos.
     */
    private static function gravarAcessoPendente(): void
    {
        if (self::$jaRegistrouNestaRequisicao || self::$pendente === null) {
            return;
        }

        $usuario = UsuarioController::usuario();
        if (!$usuario) {
            return;
        }

        $pendente = self::$pendente;
        self::$pendente = null;

        self::registrar($pendente['evento'], $pendente['tabela'], $pendente['registro_id'], null, [
            'metodo'     => $pendente['metodo'],
            'controller' => $pendente['controller'],
            'rota'       => $pendente['rota'],
        ]);
    }
}