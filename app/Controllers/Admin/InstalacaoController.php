<?php

namespace App\Controllers\Admin;

use App\Core\Auditoria;
use App\Core\Helpers;
use App\Core\Instalacao;
use App\Core\Permissoes;
use App\Models\UsuarioModel;
use App\Services\InstaladorService;
use Throwable;

/**
 * Reconfiguração pós-instalação, restrita ao super administrador.
 *
 * Permite ajustar nome/URLs/ambiente/e-mail/conta administrativa e rodar
 * migrations pendentes. Host, nome e usuário do banco são somente leitura
 * para evitar apontar o sistema para um banco vazio por acidente.
 */
class InstalacaoController extends AdminController
{
    public function __construct()
    {
        parent::__construct();

        if (!Permissoes::ehSuperAdmin()) {
            $this->mensagem->erro('Apenas o super administrador pode gerenciar a instalação.')->flash();
            Helpers::redirecionar('/admin/dashboard');
        }
    }

    public function index(): void
    {
        $lock = Instalacao::configuracao();

        $instaladoEm = '';

        if (!empty($lock['instalado_em'])) {
            $timestamp = strtotime((string) $lock['instalado_em']);
            $instaladoEm = $timestamp ? date('d/m/Y H:i', $timestamp) : (string) $lock['instalado_em'];
        }

        echo $this->template->renderizar('instalacao/index.html', [
            'titulo'      => 'Instalação',
            'subtitulo'   => 'Configurações criadas pelo assistente de instalação',
            'dados'       => $this->dadosTela(),
            'lock'        => $lock,
            'instaladoEm' => $instaladoEm,
        ]);
    }

    public function atualizar(): void
    {
        if (!$this->isPost()) {
            Helpers::redirecionar('/admin/instalacao');
        }

        $dados = $this->dadosDoPost();
        $erros = $this->validar($dados);

        if ($erros !== []) {
            $this->mensagem->erro(implode(' ', array_values($erros)))->flash();
            Helpers::redirecionar('/admin/instalacao');
        }

        $dbPass   = $dados['db_pass'] !== '' ? $dados['db_pass'] : (string) DB_PASS;
        $mailPass = $dados['mail_password'] !== '' ? $dados['mail_password'] : (string) MAIL_PASSWORD;
        $senhaSeeder = $dados['admin_senha'] !== ''
            ? $dados['admin_senha']
            : (string) env('SEEDER_ADMIN_SENHA', '123456');

        try {
            $model = new UsuarioModel();
            $admin = UsuarioModel::find((int) ($this->usuario->id ?? 0));

            if (!$admin) {
                throw new \RuntimeException('Conta de super administrador não encontrada.');
            }

            if (
                (string) $admin->email !== $dados['admin_email']
                && $model->checarEmailExiste($dados['admin_email'], (int) $admin->id)
            ) {
                throw new \RuntimeException('O e-mail informado já está em uso por outro usuário.');
            }

            $admin->nome  = $dados['admin_nome'];
            $admin->email = $dados['admin_email'];

            if (!$admin->salvar()) {
                throw new \RuntimeException('Não foi possível atualizar a conta do super administrador.');
            }

            if ($dados['admin_senha'] !== '') {
                $model->atualizarSenha((int) $admin->id, $dados['admin_senha']);
            }
        } catch (Throwable $e) {
            $this->mensagem->erro($e->getMessage())->flash();
            Helpers::redirecionar('/admin/instalacao');
        }

        Instalacao::gravarEnv($this->paraEnv($dados, $dbPass, $mailPass, $senhaSeeder));

        Instalacao::atualizarConfiguracao([
            'app_env'             => $dados['app_env'],
            'site_nome'           => $dados['site_nome'],
            'site_descricao'      => $dados['site_descricao'],
            'url_producao'        => $dados['url_producao'],
            'url_desenvolvimento' => $dados['url_desenvolvimento'],
            'base_path'           => $dados['base_path'],
            'db_host'             => (string) DB_HOST,
            'db_port'             => (string) DB_PORT,
            'db_name'             => (string) DB_NAME,
            'db_user'             => (string) DB_USER,
            'email_remetente'     => $dados['email_remetente'],
            'email_contato'       => $dados['email_contato'],
            'mail_transport'      => $dados['mail_transport'],
            'mail_host'           => $dados['mail_host'],
            'mail_port'           => $dados['mail_port'],
            'superadmin_id'       => (int) $admin->id,
            'superadmin_nome'     => (string) $admin->nome,
            'superadmin_email'    => (string) $admin->email,
        ]);

        Auditoria::registrar(
            'update',
            'instalacao',
            0,
            null,
            [
                'app_env'    => $dados['app_env'],
                'site_nome'  => $dados['site_nome'],
                'base_path'  => $dados['base_path'],
                'superadmin' => $dados['admin_email'],
            ]
        );

        $this->mensagem->sucesso('Configurações de instalação atualizadas.')->flash();

        $destino = ($dados['base_path'] === '' ? '' : $dados['base_path']) . '/admin/instalacao';

        header('Location: ' . $destino, true, 302);
        exit;
    }

    public function migracoes(): void
    {
        if (!$this->isPost()) {
            Helpers::redirecionar('/admin/instalacao');
        }

        $servico = new InstaladorService();
        $resultado = $servico->executarMigracoes(false);

        if ($resultado['ok']) {
            $this->mensagem->sucesso($resultado['mensagem'])->flash();
        } else {
            $this->mensagem->erro($resultado['mensagem'])->flash();
        }

        Auditoria::registrar(
            'migrations',
            'instalacao',
            0,
            null,
            [
                'aplicadas' => $resultado['aplicadas'] ?? [],
                'ignoradas' => $resultado['ignoradas'] ?? [],
                'ok'        => $resultado['ok'],
            ]
        );

        Helpers::redirecionar('/admin/instalacao');
    }

    /**
     * @return array<string, mixed>
     */
    private function dadosTela(): array
    {
        return [
            'site_nome'            => (string) SITE_NOME,
            'site_descricao'       => (string) SITE_DESCRICAO,
            'app_env'              => (string) APP_ENV,
            'url_producao'         => (string) URL_PRODUCAO,
            'url_desenvolvimento'  => (string) URL_DESENVOLVIMENTO,
            'base_path'            => (string) BASE_PATH,
            'db_host'              => (string) DB_HOST,
            'db_port'              => (string) DB_PORT,
            'db_name'              => (string) DB_NAME,
            'db_user'              => (string) DB_USER,
            'db_pass'              => '',
            'admin_nome'           => (string) ($this->usuario->nome ?? ''),
            'admin_email'          => (string) ($this->usuario->email ?? ''),
            'admin_senha'          => '',
            'admin_senha_confirma' => '',
            'email_remetente'      => (string) EMAIL_REMETENTE,
            'email_remetente_nome' => (string) EMAIL_REMETENTE_NOME,
            'email_contato'        => (string) EMAIL_CONTATO,
            'mail_transport'       => (string) MAIL_TRANSPORT,
            'mail_host'            => (string) MAIL_HOST,
            'mail_port'            => (string) MAIL_PORT,
            'mail_username'        => (string) MAIL_USERNAME,
            'mail_password'        => '',
            'mail_encryption'      => (string) MAIL_ENCRYPTION,
            'mail_auth'            => (bool) MAIL_AUTH,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function dadosDoPost(): array
    {
        $base = $this->campo('base_path');
        $base = $base === '' || $base === '/' ? '' : '/' . trim($base, '/');

        return [
            'site_nome'            => $this->campo('site_nome'),
            'site_descricao'       => $this->campo('site_descricao'),
            'app_env'              => $this->campo('app_env'),
            'url_producao'         => $this->campo('url_producao'),
            'url_desenvolvimento'  => $this->campo('url_desenvolvimento'),
            'base_path'            => $base,
            'db_pass'              => $this->campo('db_pass', false),
            'admin_nome'           => $this->campo('admin_nome'),
            'admin_email'          => $this->campo('admin_email'),
            'admin_senha'          => $this->campo('admin_senha', false),
            'admin_senha_confirma' => $this->campo('admin_senha_confirma', false),
            'email_remetente'      => $this->campo('email_remetente'),
            'email_remetente_nome' => $this->campo('email_remetente_nome'),
            'email_contato'        => $this->campo('email_contato'),
            'mail_transport'       => $this->campo('mail_transport'),
            'mail_host'            => $this->campo('mail_host'),
            'mail_port'            => $this->campo('mail_port'),
            'mail_username'        => $this->campo('mail_username'),
            'mail_password'        => $this->campo('mail_password', false),
            'mail_encryption'      => $this->campo('mail_encryption'),
            'mail_auth'            => !empty($_POST['mail_auth']),
        ];
    }

    /**
     * @param array<string, mixed> $dados
     * @return array<string, string>
     */
    private function validar(array $dados): array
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
            if ($dados[$campo] === '' || !$this->urlValida($dados[$campo])) {
                $erros[$campo] = "{$rotulo} inválida. Use uma URL completa (http ou https).";
            }
        }

        if ($dados['base_path'] !== '' && !preg_match('~^/[A-Za-z0-9._~/-]*$~', $dados['base_path'])) {
            $erros['base_path'] = 'O caminho base deve começar com / e conter apenas letras, números, hífen, ponto, til e barra.';
        }

        if ($dados['admin_nome'] === '') {
            $erros['admin_nome'] = 'Informe o nome do super administrador.';
        }

        if ($dados['admin_email'] === '' || !filter_var($dados['admin_email'], FILTER_VALIDATE_EMAIL)) {
            $erros['admin_email'] = 'Informe um e-mail válido para o super administrador.';
        }

        if ($dados['admin_senha'] !== '') {
            if (mb_strlen($dados['admin_senha']) < 8) {
                $erros['admin_senha'] = 'A nova senha deve ter pelo menos 8 caracteres.';
            } elseif ($dados['admin_senha'] !== $dados['admin_senha_confirma']) {
                $erros['admin_senha_confirma'] = 'A confirmação da nova senha não confere.';
            }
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

            $porta = filter_var($dados['mail_port'], FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1, 'max_range' => 65535],
            ]);

            if ($porta === false) {
                $erros['mail_port'] = 'Porta SMTP inválida.';
            }

            if (!in_array($dados['mail_encryption'], ['tls', 'ssl', 'none', ''], true)) {
                $erros['mail_encryption'] = 'Selecione uma criptografia válida.';
            }
        }

        if ($dados['db_pass'] !== '') {
            $teste = InstaladorService::testarConexao([
                'host'     => (string) DB_HOST,
                'port'     => (string) DB_PORT,
                'database' => (string) DB_NAME,
                'user'     => (string) DB_USER,
                'pass'     => $dados['db_pass'],
            ]);

            if (!$teste['ok']) {
                $erros['db_pass'] = $teste['mensagem'];
            }
        }

        return $erros;
    }

    /**
     * @param array<string, mixed> $dados
     * @return array<string, string>
     */
    private function paraEnv(array $dados, string $dbPass, string $mailPass, string $senhaSeeder): array
    {
        return [
            'APP_ENV'                   => $dados['app_env'],
            'SITE_NOME'                 => $dados['site_nome'],
            'SITE_DESCRICAO'            => $dados['site_descricao'],
            'URL_PRODUCAO'              => $dados['url_producao'],
            'URL_DESENVOLVIMENTO'       => $dados['url_desenvolvimento'],
            'BASE_PATH'                 => $dados['base_path'],
            'DB_HOST'                   => (string) DB_HOST,
            'DB_PORT'                   => (string) DB_PORT,
            'DB_NAME'                   => (string) DB_NAME,
            'DB_USER'                   => (string) DB_USER,
            'DB_PASS'                   => $dbPass,
            'EMAIL_REMETENTE'           => $dados['email_remetente'],
            'EMAIL_REMETENTE_NOME'      => $dados['email_remetente_nome'],
            'EMAIL_CONTATO'             => $dados['email_contato'],
            'MAIL_TRANSPORT'            => $dados['mail_transport'],
            'MAIL_HOST'                 => $dados['mail_host'],
            'MAIL_PORT'                 => $dados['mail_port'],
            'MAIL_USERNAME'             => $dados['mail_username'],
            'MAIL_PASSWORD'             => $mailPass,
            'MAIL_ENCRYPTION'           => $dados['mail_encryption'],
            'MAIL_AUTH'                 => $dados['mail_auth'] ? '1' : '0',
            'MAIL_DEBUG'                => '0',
            'SEEDER_ADMIN_NOME'         => $dados['admin_nome'],
            'SEEDER_ADMIN_EMAIL'        => $dados['admin_email'],
            'SEEDER_ADMIN_SENHA'        => $senhaSeeder,
            'SEEDER_ADMIN_TROCAR_SENHA' => '0',
        ];
    }

    private function campo(string $nome, bool $trim = true): string
    {
        $valor = $_POST[$nome] ?? '';

        if (!is_scalar($valor)) {
            return '';
        }

        $valor = (string) $valor;

        return $trim ? trim($valor) : $valor;
    }

    private function urlValida(string $url): bool
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $partes = parse_url($url);

        return is_array($partes)
            && in_array(strtolower((string) ($partes['scheme'] ?? '')), ['http', 'https'], true)
            && !empty($partes['host']);
    }
}
