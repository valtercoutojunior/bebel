<?php

namespace App\Core;

use App\Models\UsuarioModel;
use App\Services\InstaladorService;
use App\Suporte\Template;
use Throwable;

/**
 * Assistente de primeira execução.
 *
 * É executado antes do roteador (ver index.php) enquanto o sistema não
 * estiver instalado. Também atende os endpoints usados pela própria tela
 * para criar o banco, rodar migrations e popular os dados iniciais.
 */
final class Instalador
{
    public static function deveExecutar(): bool
    {
        $token = isset($_GET['token']) && is_string($_GET['token']) ? $_GET['token'] : null;

        if (Instalacao::tokenValido($token)) {
            return true;
        }

        return !Instalacao::instalada();
    }

    public static function executar(): void
    {
        @set_time_limit(0);

        header('Content-Type: text/html; charset=utf-8');
        header('X-Robots-Tag: noindex, nofollow', true);
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

        $etapa = isset($_GET['etapa']) && is_string($_GET['etapa']) ? $_GET['etapa'] : '';

        try {
            match ($etapa) {
                '', 'formulario'     => self::formulario(),
                'salvar'            => self::salvar(),
                'instalar'          => self::telaInstalacao(),
                'testar-banco'      => self::endpointTestarBanco(),
                'executar-banco'    => self::endpointExecutar('banco'),
                'executar-migracoes' => self::endpointExecutar('migracoes'),
                'executar-semente'  => self::endpointExecutar('semente'),
                'concluir'          => self::endpointConcluir(),
                default             => self::naoEncontrado(),
            };
        } catch (Throwable $e) {
            self::logar($e);
            self::renderizarFalha(
                'Não foi possível concluir esta etapa.',
                APP_ENV === 'development' ? $e->getMessage() : null
            );
        }

        exit;
    }

    private static function formulario(array $dados = [], array $erros = [], ?string $token = null, array $contexto = []): void
    {
        $token = Instalacao::tokenParaFormulario($token ?? (isset($_GET['token']) ? (string) $_GET['token'] : null));

        if ($dados === []) {
            $dados = self::dadosIniciais();
        }

        self::renderizar('formulario', [
            'dados'         => $dados,
            'erros'         => $erros,
            'contexto'      => $contexto,
            'token'         => $token,
            'urlSalvar'     => Instalacao::urlSetup(['etapa' => 'salvar']),
            'urlTestar'     => Instalacao::urlSetup(['etapa' => 'testar-banco', 'token' => $token]),
            'urlSetup'      => Instalacao::urlSetup(),
            'urlAdminLogin' => Instalacao::urlAdminLogin(),
        ]);
    }

    private static function salvar(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            header('Location: ' . Instalacao::urlSetup());
            exit;
        }

        $token = isset($_POST['token']) && is_string($_POST['token']) ? $_POST['token'] : '';

        if (!Instalacao::tokenValido($token)) {
            self::formulario(self::dadosDoPost(), [
                'geral' => 'A sessão de instalação expirou. Revise os dados e envie novamente.',
            ]);

            return;
        }

        $dados     = self::dadosDoPost();
        $contexto  = [];
        $erros     = self::validar($dados, $contexto);

        if ($erros !== []) {
            self::formulario($dados, $erros, $token, $contexto);

            return;
        }

        Instalacao::gravarEnv(self::paraEnv($dados));
        Instalacao::consumirToken();

        $novoToken = Instalacao::criarToken();

        header('Location: ' . Instalacao::urlSetup(['etapa' => 'instalar', 'token' => $novoToken]));
        exit;
    }

    private static function telaInstalacao(): void
    {
        $token = isset($_GET['token']) && is_string($_GET['token']) ? $_GET['token'] : '';

        if (!Instalacao::tokenValido($token)) {
            header('Location: ' . Instalacao::urlSetup());
            exit;
        }

        self::renderizar('instalacao', [
            'token'         => $token,
            'siteNome'      => SITE_NOME,
            'adminEmail'    => (string) env('SEEDER_ADMIN_EMAIL', ''),
            'appEnv'        => (string) APP_ENV,
            'urlBanco'      => Instalacao::urlSetup(['etapa' => 'executar-banco', 'token' => $token]),
            'urlMigracoes'  => Instalacao::urlSetup(['etapa' => 'executar-migracoes', 'token' => $token]),
            'urlSemente'    => Instalacao::urlSetup(['etapa' => 'executar-semente', 'token' => $token]),
            'urlConcluir'   => Instalacao::urlSetup(['etapa' => 'concluir', 'token' => $token]),
            'urlAdminLogin' => Instalacao::urlAdminLogin(),
            'urlSite'       => Instalacao::urlSite(),
        ]);
    }

    private static function endpointTestarBanco(): void
    {
        self::exigirToken();

        $dados = self::dadosDoPost();

        $resultado = InstaladorService::testarConexao([
            'host'     => $dados['db_host'],
            'port'     => $dados['db_port'],
            'database' => $dados['db_name'],
            'user'     => $dados['db_user'],
            'pass'     => $dados['db_pass'],
        ]);

        self::json($resultado, $resultado['ok'] ? 200 : 422);
    }

    private static function endpointExecutar(string $tipo): void
    {
        self::exigirToken();

        $servico = new InstaladorService();

        $resultado = match ($tipo) {
            'banco'     => $servico->executarSchema(),
            'migracoes' => $servico->executarMigracoes(true),
            'semente'   => $servico->executarSemente(
                !self::flagAtiva('dados_teste'),
                self::flagAtiva('criar_imagens')
            ),
            default     => ['ok' => false, 'mensagem' => 'Etapa inválida.'],
        };

        self::json($resultado, $resultado['ok'] ? 200 : 500);
    }

    private static function endpointConcluir(): void
    {
        self::exigirToken();

        $admin = null;

        try {
            $email = trim((string) env('SEEDER_ADMIN_EMAIL', ''));

            if ($email !== '') {
                $admin = (new UsuarioModel())->buscarPorEmail($email);
            }
        } catch (Throwable $e) {
            self::logar($e);
        }

        Instalacao::marcarInstalada([
            'instalado_em'    => date('c'),
            'app_env'         => (string) APP_ENV,
            'site_nome'        => (string) SITE_NOME,
            'site_descricao'   => (string) SITE_DESCRICAO,
            'url_producao'     => (string) URL_PRODUCAO,
            'url_desenvolvimento' => (string) URL_DESENVOLVIMENTO,
            'base_path'        => (string) BASE_PATH,
            'db_host'          => (string) DB_HOST,
            'db_port'          => (string) DB_PORT,
            'db_name'          => (string) DB_NAME,
            'db_user'          => (string) DB_USER,
            'email_remetente'  => (string) EMAIL_REMETENTE,
            'email_contato'    => (string) EMAIL_CONTATO,
            'mail_transport'   => (string) MAIL_TRANSPORT,
            'mail_host'        => (string) MAIL_HOST,
            'mail_port'        => (string) MAIL_PORT,
            'superadmin_id'    => $admin?->id,
            'superadmin_nome'  => $admin?->nome ?? (string) env('SEEDER_ADMIN_NOME', 'Administrador'),
            'superadmin_email' => $admin?->email ?? (string) env('SEEDER_ADMIN_EMAIL', ''),
        ]);

        Instalacao::consumirToken();

        self::json([
            'ok'       => true,
            'mensagem' => 'Instalação concluída com sucesso!',
            'redirect' => Instalacao::urlAdminLogin(),
            'site'     => Instalacao::urlSite(),
        ]);
    }

    /**
     * Lê uma opção booleana (checkbox) enviada por GET ou POST.
     */
    private static function flagAtiva(string $nome): bool
    {
        $valor = $_GET[$nome] ?? $_POST[$nome] ?? '0';

        return is_scalar($valor) && in_array((string) $valor, ['1', 'on', 'true'], true);
    }

    private static function exigirToken(): void
    {
        $token = '';

        if (isset($_GET['token']) && is_string($_GET['token'])) {
            $token = $_GET['token'];
        } elseif (isset($_POST['token']) && is_string($_POST['token'])) {
            $token = $_POST['token'];
        }

        if (!Instalacao::tokenValido($token)) {
            self::json([
                'ok'       => false,
                'mensagem' => 'Token de instalação inválido ou expirado. Recarregue a página.',
            ], 403);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function dadosIniciais(): array
    {
        $urlAtual = self::urlAtual();

        if (is_file(Instalacao::caminhoEnv())) {
            $ambiente = (string) APP_ENV;
        } elseif ($urlAtual !== '') {
            $ambiente = (str_contains($urlAtual, 'localhost') || str_contains($urlAtual, '127.0.0.1'))
                ? 'development'
                : 'production';
        } else {
            $ambiente = (string) APP_ENV;
        }

        return [
            'site_nome'           => (string) SITE_NOME,
            'site_descricao'      => (string) SITE_DESCRICAO,
            'app_env'             => $ambiente,
            'url_producao'        => (string) URL_PRODUCAO,
            'url_desenvolvimento' => (string) env('URL_DESENVOLVIMENTO', $urlAtual),
            'base_path'           => Instalacao::urlBase(),
            'db_host'             => (string) DB_HOST,
            'db_port'             => (string) DB_PORT,
            'db_name'             => (string) DB_NAME,
            'db_user'             => (string) DB_USER,
            'db_pass'             => (string) DB_PASS,
            'admin_nome'          => (string) env('SEEDER_ADMIN_NOME', 'Administrador'),
            'admin_email'         => (string) env('SEEDER_ADMIN_EMAIL', ''),
            'admin_senha'         => '',
            'admin_senha_confirma' => '',
            'email_remetente'     => (string) EMAIL_REMETENTE,
            'email_remetente_nome' => (string) EMAIL_REMETENTE_NOME,
            'email_contato'       => (string) EMAIL_CONTATO,
            'mail_transport'      => (string) MAIL_TRANSPORT,
            'mail_host'           => (string) MAIL_HOST,
            'mail_port'           => (string) MAIL_PORT,
            'mail_username'       => (string) MAIL_USERNAME,
            'mail_password'       => (string) MAIL_PASSWORD,
            'mail_encryption'     => (string) MAIL_ENCRYPTION,
            'mail_auth'           => (bool) MAIL_AUTH,
            'confirmar_limpeza'   => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function dadosDoPost(): array
    {
        $base = self::campo('base_path');

        if ($base !== '' && $base !== '/') {
            $base = '/' . trim($base, '/');
        }

        return [
            'site_nome'           => self::campo('site_nome'),
            'site_descricao'      => self::campo('site_descricao'),
            'app_env'             => self::campo('app_env'),
            'url_producao'        => self::campo('url_producao'),
            'url_desenvolvimento' => self::campo('url_desenvolvimento'),
            'base_path'           => $base === '/' ? '' : $base,
            'db_host'             => self::campo('db_host'),
            'db_port'             => self::campo('db_port'),
            'db_name'             => self::campo('db_name'),
            'db_user'             => self::campo('db_user'),
            'db_pass'             => self::campo('db_pass', false),
            'admin_nome'          => self::campo('admin_nome'),
            'admin_email'         => self::campo('admin_email'),
            'admin_senha'         => self::campo('admin_senha', false),
            'admin_senha_confirma' => self::campo('admin_senha_confirma', false),
            'email_remetente'     => self::campo('email_remetente'),
            'email_remetente_nome' => self::campo('email_remetente_nome'),
            'email_contato'       => self::campo('email_contato'),
            'mail_transport'      => self::campo('mail_transport'),
            'mail_host'           => self::campo('mail_host'),
            'mail_port'           => self::campo('mail_port'),
            'mail_username'       => self::campo('mail_username'),
            'mail_password'       => self::campo('mail_password', false),
            'mail_encryption'     => self::campo('mail_encryption'),
            'mail_auth'           => !empty($_POST['mail_auth']),
            'confirmar_limpeza'   => !empty($_POST['confirmar_limpeza']),
        ];
    }

    /**
     * @param array<string, mixed> $dados
     * @param array<string, mixed> $contexto
     * @return array<string, string>
     */
    private static function validar(array $dados, array &$contexto = []): array
    {
        $erros = [];

        if ($dados['site_nome'] === '') {
            $erros['site_nome'] = 'Informe o nome do projeto/site.';
        } elseif (mb_strlen($dados['site_nome']) > 150) {
            $erros['site_nome'] = 'O nome deve ter no máximo 150 caracteres.';
        }

        if (mb_strlen($dados['site_descricao']) > 255) {
            $erros['site_descricao'] = 'A descrição deve ter no máximo 255 caracteres.';
        }

        if (!in_array($dados['app_env'], ['development', 'production', 'testing'], true)) {
            $erros['app_env'] = 'Selecione um ambiente válido.';
        }

        foreach (['url_producao' => 'URL de produção', 'url_desenvolvimento' => 'URL de desenvolvimento'] as $campo => $rotulo) {
            if ($dados[$campo] === '') {
                $erros[$campo] = "Informe a {$rotulo}.";
                continue;
            }

            if (!self::urlValida($dados[$campo])) {
                $erros[$campo] = "{$rotulo} inválida. Use uma URL completa (http ou https).";
            }
        }

        if ($dados['base_path'] !== '' && !preg_match('~^/[A-Za-z0-9._~/-]*$~', $dados['base_path'])) {
            $erros['base_path'] = 'O caminho base deve começar com / e conter apenas letras, números, hífen, ponto, til e barra.';
        }

        if ($dados['db_host'] === '') {
            $erros['db_host'] = 'Informe o host do banco.';
        }

        $porta = filter_var($dados['db_port'], FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 65535],
        ]);

        if ($porta === false) {
            $erros['db_port'] = 'Porta do banco inválida.';
        }

        if (!preg_match('/^[A-Za-z0-9_]+$/', $dados['db_name'])) {
            $erros['db_name'] = 'O nome do banco deve conter apenas letras, números e sublinhado.';
        } elseif (strlen($dados['db_name']) > 64) {
            $erros['db_name'] = 'O nome do banco deve ter no máximo 64 caracteres.';
        }

        if ($dados['db_user'] === '') {
            $erros['db_user'] = 'Informe o usuário do banco.';
        }

        if ($dados['admin_nome'] === '') {
            $erros['admin_nome'] = 'Informe o nome do super administrador.';
        } elseif (mb_strlen($dados['admin_nome']) > 150) {
            $erros['admin_nome'] = 'O nome deve ter no máximo 150 caracteres.';
        }

        if ($dados['admin_email'] === '') {
            $erros['admin_email'] = 'Informe o e-mail do super administrador.';
        } elseif (!filter_var($dados['admin_email'], FILTER_VALIDATE_EMAIL)) {
            $erros['admin_email'] = 'Informe um e-mail válido.';
        }

        if (mb_strlen($dados['admin_senha']) < 8) {
            $erros['admin_senha'] = 'A senha deve ter pelo menos 8 caracteres.';
        } elseif ($dados['admin_senha'] !== $dados['admin_senha_confirma']) {
            $erros['admin_senha_confirma'] = 'A confirmação não confere com a senha.';
        }

        if ($dados['email_remetente'] === '' || !filter_var($dados['email_remetente'], FILTER_VALIDATE_EMAIL)) {
            $erros['email_remetente'] = 'Informe um e-mail de remetente válido.';
        }

        if ($dados['email_remetente_nome'] === '') {
            $erros['email_remetente_nome'] = 'Informe o nome do remetente.';
        }

        if ($dados['email_contato'] === '' || !filter_var($dados['email_contato'], FILTER_VALIDATE_EMAIL)) {
            $erros['email_contato'] = 'Informe um e-mail de contato válido.';
        }

        if (!in_array($dados['mail_transport'], ['smtp', 'mail'], true)) {
            $erros['mail_transport'] = 'Selecione um transporte de e-mail válido.';
        }

        if ($dados['mail_transport'] === 'smtp') {
            if ($dados['mail_host'] === '') {
                $erros['mail_host'] = 'Informe o servidor SMTP.';
            }

            $portaMail = filter_var($dados['mail_port'], FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1, 'max_range' => 65535],
            ]);

            if ($portaMail === false) {
                $erros['mail_port'] = 'Porta SMTP inválida.';
            }

            if (!in_array($dados['mail_encryption'], ['tls', 'ssl', 'none', ''], true)) {
                $erros['mail_encryption'] = 'Selecione uma criptografia válida.';
            }
        }

        if ($erros === []) {
            $teste = InstaladorService::testarConexao([
                'host'     => $dados['db_host'],
                'port'     => $dados['db_port'],
                'database' => $dados['db_name'],
                'user'     => $dados['db_user'],
                'pass'     => $dados['db_pass'],
            ]);

            $contexto['banco_tem_dados'] = $teste['tem_dados'];

            if (!$teste['ok']) {
                $erros['db'] = $teste['mensagem'];
            } elseif ($teste['tem_dados'] && empty($dados['confirmar_limpeza'])) {
                $erros['confirmar_limpeza'] = 'O banco informado já contém tabelas do sistema. Marque a confirmação para substituir os dados.';
            }
        }

        return $erros;
    }

    /**
     * @param array<string, mixed> $dados
     * @return array<string, string>
     */
    private static function paraEnv(array $dados): array
    {
        return [
            'APP_ENV'                  => $dados['app_env'],
            'SITE_NOME'                => $dados['site_nome'],
            'SITE_DESCRICAO'           => $dados['site_descricao'],
            'URL_PRODUCAO'             => $dados['url_producao'],
            'URL_DESENVOLVIMENTO'      => $dados['url_desenvolvimento'],
            'BASE_PATH'                => $dados['base_path'],
            'DB_HOST'                  => $dados['db_host'],
            'DB_PORT'                  => $dados['db_port'],
            'DB_NAME'                  => $dados['db_name'],
            'DB_USER'                  => $dados['db_user'],
            'DB_PASS'                  => $dados['db_pass'],
            'EMAIL_REMETENTE'          => $dados['email_remetente'],
            'EMAIL_REMETENTE_NOME'     => $dados['email_remetente_nome'],
            'EMAIL_CONTATO'            => $dados['email_contato'],
            'MAIL_TRANSPORT'           => $dados['mail_transport'],
            'MAIL_HOST'                => $dados['mail_host'],
            'MAIL_PORT'                => $dados['mail_port'],
            'MAIL_USERNAME'            => $dados['mail_username'],
            'MAIL_PASSWORD'            => $dados['mail_password'],
            'MAIL_ENCRYPTION'          => $dados['mail_encryption'],
            'MAIL_AUTH'                => $dados['mail_auth'] ? '1' : '0',
            'MAIL_DEBUG'               => '0',
            'SEEDER_ADMIN_NOME'        => $dados['admin_nome'],
            'SEEDER_ADMIN_EMAIL'       => $dados['admin_email'],
            'SEEDER_ADMIN_SENHA'       => $dados['admin_senha'],
            'SEEDER_ADMIN_TROCAR_SENHA' => '0',
        ];
    }

    private static function campo(string $nome, bool $trim = true): string
    {
        $valor = $_POST[$nome] ?? '';

        if (!is_scalar($valor)) {
            return '';
        }

        $valor = (string) $valor;

        return $trim ? trim($valor) : $valor;
    }

    private static function urlValida(string $url): bool
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $partes = parse_url($url);

        return is_array($partes)
            && in_array(strtolower((string) ($partes['scheme'] ?? '')), ['http', 'https'], true)
            && !empty($partes['host']);
    }

    private static function urlAtual(): string
    {
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');

        if ($host === '') {
            return '';
        }

        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        $base  = Instalacao::urlBase();

        return ($https ? 'https' : 'http') . '://' . $host . ($base === '' ? '' : $base);
    }

    private static function renderizar(string $modo, array $dados): void
    {
        $template = new Template(Instalacao::raiz() . '/templates/setup');
        $html     = $template->renderizar('instalador.html', array_merge($dados, ['modo' => $modo]));

        echo $html;
    }

    private static function renderizarFalha(string $mensagem, ?string $detalhe = null): void
    {
        try {
            self::renderizar('falha', [
                'mensagem'      => $mensagem,
                'detalhe'       => $detalhe,
                'urlSetup'      => Instalacao::urlSetup(),
                'urlAdminLogin' => Instalacao::urlAdminLogin(),
            ]);
        } catch (Throwable $e) {
            self::logar($e);
            http_response_code(500);
            echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><title>Erro na instalação</title></head>'
                . '<body><h1>Erro na instalação</h1><p>' . htmlspecialchars($mensagem, ENT_QUOTES, 'UTF-8') . '</p>'
                . ($detalhe !== null ? '<pre>' . htmlspecialchars($detalhe, ENT_QUOTES, 'UTF-8') . '</pre>' : '')
                . '</body></html>';
        }
    }

    private static function naoEncontrado(): void
    {
        http_response_code(404);
        self::renderizarFalha('Etapa de instalação não encontrada.');
    }

    /**
     * @param array<string, mixed> $dados
     */
    private static function json(array $dados, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, max-age=0');
        echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    private static function logar(Throwable $e): void
    {
        $arquivo = ErroHandler::diretorioLogs() . '/instalacao.log';
        $linha   = '[' . date('Y-m-d H:i:s') . '] ' . $e->getMessage()
            . ' em ' . $e->getFile() . ':' . $e->getLine() . PHP_EOL;

        @file_put_contents($arquivo, $linha, FILE_APPEND | LOCK_EX);
    }
}
