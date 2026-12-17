<?php

//==============================================================================
// ================== Define as constantes do sistema ==========================
//==============================================================================

//==============================================================================
// Carregador de variáveis de ambiente (.env) ==================================
//==============================================================================
if (!function_exists('env')) {
    /**
     * Lê uma variável de ambiente do arquivo .env, de getenv() ou $_ENV.
     * Retorna o padrão caso a variável não exista ou esteja vazia.
     *
     * @param string $chave
     * @param mixed $padrao
     * @return mixed
     */
    function env(string $chave, mixed $padrao = null): mixed
    {
        static $valores = null;

        if ($valores === null) {
            $valores = [];
            $arquivo = dirname(__DIR__) . '/.env';

            if (is_file($arquivo)) {
                $linhas = file($arquivo, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
                foreach ($linhas as $linha) {
                    $linha = trim($linha);

                    if ($linha === '' || str_starts_with($linha, '#') || !str_contains($linha, '=')) {
                        continue;
                    }

                    [$chaveArquivo, $valor] = explode('=', $linha, 2);
                    $valores[trim($chaveArquivo)] = trim($valor);
                }
            }
        }

        $valor = $valores[$chave] ?? getenv($chave);
        if ($valor === false) {
            $valor = $_ENV[$chave] ?? null;
        }

        return ($valor !== null && $valor !== '') ? $valor : $padrao;
    }
}

//==============================================================================
// Define o fuso horário brasileiro ============================================
//==============================================================================
date_default_timezone_set('America/Sao_Paulo');

//==============================================================================
// Informações do site =========================================================
//==============================================================================
define('SITE_NOME', (string) env('SITE_NOME', 'Meu Blog'));
define('SITE_DESCRICAO', (string) env('SITE_DESCRICAO', 'Blog de desenvolvimento e tecnologia'));

//==============================================================================
//Definições de Url's ==========================================================
//==============================================================================
define('URL_PRODUCAO', (string) env('URL_PRODUCAO', 'https://www.seu-dominio.com.br'));
define('URL_DESENVOLVIMENTO', (string) env('URL_DESENVOLVIMENTO', 'http://localhost/meu-blog'));

//==============================================================================
// Caminho base da aplicação (subdiretório na URL), ex.: /meu-blog =============
// BASE_PATH definido no .env tem prioridade. Se vazio, o caminho é extraído
// automaticamente do path da URL do ambiente atual (URL_DESENVOLVIMENTO quando
// o servidor é localhost, URL_PRODUCAO caso contrário). Em produção na raiz do
// domínio, BASE_PATH fica vazio (""), gerando rotas como / e /admin.
//==============================================================================
define('BASE_PATH', (string) env('BASE_PATH', ''));

$caminhoBase = trim(BASE_PATH, '/');

if ($caminhoBase === '') {
    $servidorAtual = (string) ($_SERVER['SERVER_NAME'] ?? '');
    $urlAmbiente = $servidorAtual === 'localhost' ? URL_DESENVOLVIMENTO : URL_PRODUCAO;
    $caminhoBase = trim((string) parse_url($urlAmbiente, PHP_URL_PATH), '/');
}

$baseUrlSite = $caminhoBase === '' ? '' : '/' . $caminhoBase;

define('BASE_URL_SITE', $baseUrlSite);
define('BASE_URL_ADMIN', $baseUrlSite . '/admin');

//==============================================================================
// Ambiente da aplicação ========================================================
// development | production | testing
//==============================================================================
define('APP_ENV', (string) env('APP_ENV', 'production'));

//==============================================================================
// Configurações de e-mail ======================================================
//==============================================================================
define('EMAIL_REMETENTE', (string) env('EMAIL_REMETENTE', 'no-reply@seu-dominio.com.br'));
define('EMAIL_REMETENTE_NOME', (string) env('EMAIL_REMETENTE_NOME', SITE_NOME));

// Destinatário padrão das mensagens enviadas pelo formulário de contato do site
define('EMAIL_CONTATO', (string) env('EMAIL_CONTATO', 'contato@seu-dominio.com.br'));

// Transporte: 'mail' (mail() nativo) ou 'smtp'
define('MAIL_TRANSPORT', (string) env('MAIL_TRANSPORT', 'smtp'));
define('MAIL_HOST', (string) env('MAIL_HOST', 'smtp.seu-provedor.com.br'));
define('MAIL_PORT', (int) env('MAIL_PORT', 2525));
define('MAIL_USERNAME', (string) env('MAIL_USERNAME', ''));
define('MAIL_PASSWORD', (string) env('MAIL_PASSWORD', ''));
define('MAIL_ENCRYPTION', (string) env('MAIL_ENCRYPTION', 'tls')); // 'tls', 'ssl' ou 'none'
define('MAIL_AUTH', (bool) env('MAIL_AUTH', true));
define('MAIL_DEBUG', (int) env('MAIL_DEBUG', 0)); // 0 = desativado, 1 = cliente, 2 = servidor

//==============================================================================
// Definições do banco de dados =================================================
//==============================================================================
define('DB_HOST', (string) env('DB_HOST', 'localhost'));
define('DB_NAME', (string) env('DB_NAME', 'database_meu_blog'));
define('DB_USER', (string) env('DB_USER', 'root'));
define('DB_PASS', (string) env('DB_PASS', ''));
define('DB_PORT', (int) env('DB_PORT', 3306));

//==============================================================================
// Senha dos usuários demo criados pelo seeder ==================================
//==============================================================================
define('SEEDER_ADMIN_SENHA', (string) env('SEEDER_ADMIN_SENHA', 'troque-esta-senha'));

//==============================================================================
// Fluxo editorial ==============================================================
//==============================================================================

/**
 * Exceção de segregação de funções.
 *
 * Por padrão o autor NÃO pode aprovar nem rejeitar o próprio post. Quando
 * esta constante está habilitada, o super administrador pode fazê-lo — e a
 * ação é SEMPRE gravada na auditoria com o marcador de exceção
 * administrativa, para que o desvio da regra fique explícito.
 */
define('POSTS_APROVACAO_PROPRIO_SUPERADMIN', (bool) env('POSTS_APROVACAO_PROPRIO_SUPERADMIN', true));

/**
 * Quando verdadeiro, o post não pode ser editado pelo autor enquanto estiver
 * na fila de revisão (`pendente` ou `em-revisao`). O autor precisa retirá-lo
 * para rascunho antes de alterar o conteúdo.
 */
define('POSTS_BLOQUEIO_EDICAO_NA_FILA', (bool) env('POSTS_BLOQUEIO_EDICAO_NA_FILA', true));