<?php

namespace App\Core;

/**
 * Estado da instalação do sistema.
 *
 * O arquivo `storage/instalacao.json` funciona como o "wp-config" do
 * WordPress: enquanto ele não existir (ou o `.env` estiver ausente), o
 * sistema considera que ainda não foi instalado e direciona o visitante
 * para o assistente de instalação.
 *
 * Também concentra a leitura/gravação do `.env`, o token de uso único do
 * assistente e o cálculo do caminho base da aplicação.
 */
final class Instalacao
{
    public const VERSAO = 1;

    private const ARQUIVO_LOCK = 'storage/instalacao.json';
    private const ARQUIVO_TOKEN = 'storage/instalacao.token';
    private const VALIDADE_TOKEN = 7200;

    public static function raiz(): string
    {
        return dirname(__DIR__, 2);
    }

    public static function caminhoEnv(): string
    {
        return self::raiz() . '/.env';
    }

    public static function caminhoLock(): string
    {
        return self::raiz() . '/' . self::ARQUIVO_LOCK;
    }

    public static function caminhoToken(): string
    {
        return self::raiz() . '/' . self::ARQUIVO_TOKEN;
    }

    /**
     * O sistema só é considerado instalado quando o `.env` e o arquivo de
     * controle existem. Assim, apagar o `.env` força uma nova instalação.
     */
    public static function instalada(): bool
    {
        if (!is_file(self::caminhoEnv())) {
            return false;
        }

        $configuracao = self::configuracao();

        return $configuracao !== [] && !empty($configuracao['instalado_em']);
    }

    /**
     * Conteúdo do arquivo de controle (sem segredos).
     *
     * @return array<string, mixed>
     */
    public static function configuracao(): array
    {
        $arquivo = self::caminhoLock();

        if (!is_file($arquivo)) {
            return [];
        }

        $conteudo = json_decode((string) file_get_contents($arquivo), true);

        return is_array($conteudo) ? $conteudo : [];
    }

    /**
     * Grava/atualiza o arquivo de controle da instalação.
     *
     * @param array<string, mixed> $dados
     */
    public static function marcarInstalada(array $dados): void
    {
        self::garantirStorage();

        $dados['versao']      = $dados['versao'] ?? self::VERSAO;
        $dados['instalado_em'] = $dados['instalado_em'] ?? date('c');

        file_put_contents(
            self::caminhoLock(),
            json_encode($dados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL,
            LOCK_EX
        );

        @chmod(self::caminhoLock(), 0600);
    }

    /**
     * Atualiza apenas as chaves informadas no arquivo de controle.
     *
     * @param array<string, mixed> $dados
     */
    public static function atualizarConfiguracao(array $dados): void
    {
        self::marcarInstalada(array_merge(self::configuracao(), $dados));
    }

    /**
     * Cria um token de uso único para o assistente e devolve o valor bruto.
     * Apenas o hash é gravado em disco.
     */
    public static function criarToken(): string
    {
        self::garantirStorage();

        $token = bin2hex(random_bytes(32));

        file_put_contents(
            self::caminhoToken(),
            json_encode([
                'hash'      => hash('sha256', $token),
                'criado_em' => time(),
            ]) . PHP_EOL,
            LOCK_EX
        );

        @chmod(self::caminhoToken(), 0600);

        return $token;
    }

    public static function tokenValido(?string $token): bool
    {
        if (!is_string($token) || $token === '' || !is_file(self::caminhoToken())) {
            return false;
        }

        $dados = json_decode((string) file_get_contents(self::caminhoToken()), true);

        if (!is_array($dados) || empty($dados['hash']) || empty($dados['criado_em'])) {
            return false;
        }

        if ((time() - (int) $dados['criado_em']) > self::VALIDADE_TOKEN) {
            return false;
        }

        return hash_equals((string) $dados['hash'], hash('sha256', $token));
    }

    public static function consumirToken(): void
    {
        @unlink(self::caminhoToken());
    }

    /**
     * Reaproveita o token da requisição ou cria um novo para o formulário.
     */
    public static function tokenParaFormulario(?string $recebido = null): string
    {
        if (self::tokenValido($recebido)) {
            return (string) $recebido;
        }

        return self::criarToken();
    }

    /**
     * Atualiza (ou cria) o `.env` preservando comentários e chaves existentes.
     *
     * @param array<string, scalar|null> $valores
     */
    public static function gravarEnv(array $valores): void
    {
        $arquivo = self::caminhoEnv();
        $linhas  = [];

        if (is_file($arquivo)) {
            $linhas = preg_split('/\r\n|\r|\n/', (string) file_get_contents($arquivo)) ?: [];
            self::backupEnv($arquivo);
        }

        $pendentes = [];

        foreach ($valores as $chave => $valor) {
            $pendentes[$chave] = self::normalizarValor($valor);
        }

        $encontrados = [];
        $saida       = [];

        foreach ($linhas as $linha) {
            if (preg_match('/^\s*([A-Za-z_][A-Za-z0-9_]*)\s*=/', $linha, $m)) {
                $chave = $m[1];

                if (array_key_exists($chave, $pendentes)) {
                    $saida[]             = $chave . '=' . $pendentes[$chave];
                    $encontrados[$chave] = true;
                    continue;
                }
            }

            $saida[] = rtrim($linha, "\r\n");
        }

        $novas = array_diff_key($pendentes, $encontrados);

        if ($novas !== []) {
            if ($saida !== [] && end($saida) !== '') {
                $saida[] = '';
            }

            $saida[] = '# ================= Configurações da instalação =================';

            foreach ($novas as $chave => $valor) {
                $saida[] = $chave . '=' . $valor;
            }
        }

        file_put_contents($arquivo, implode(PHP_EOL, $saida) . PHP_EOL, LOCK_EX);
        @chmod($arquivo, 0600);
    }

    /**
     * Valor seguro para uma linha do .env (sem quebras de linha nem nulos).
     */
    public static function normalizarValor(mixed $valor): string
    {
        return trim(str_replace(["\r", "\n", "\0"], '', (string) $valor));
    }

    /**
     * Caminho base da aplicação, ex.: "" na raiz ou "/meu-blog" em subpasta.
     */
    public static function urlBase(): string
    {
        $script   = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
        $script   = str_replace('\\', '/', $script);
        $scriptDir = rtrim(dirname($script), '/');

        if ($scriptDir === '.' || $scriptDir === '/') {
            $scriptDir = '';
        }

        $uri     = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $baseUrl = defined('BASE_URL_SITE') ? (string) BASE_URL_SITE : '';

        if ($scriptDir !== '' && ($uri === $scriptDir || str_starts_with($uri, $scriptDir . '/'))) {
            return $scriptDir;
        }

        if ($baseUrl !== '') {
            return rtrim($baseUrl, '/');
        }

        return $scriptDir;
    }

    /**
     * @param array<string, string> $query
     */
    public static function urlSetup(array $query = []): string
    {
        $url = self::urlBase() . '/setup';

        return $query === [] ? $url : $url . '?' . http_build_query($query);
    }

    public static function urlAdmin(): string
    {
        return self::urlBase() . '/admin';
    }

    public static function urlAdminLogin(): string
    {
        return self::urlAdmin() . '/login';
    }

    public static function urlSite(): string
    {
        $base = self::urlBase();

        return $base === '' ? '/' : $base . '/';
    }

    private static function garantirStorage(): void
    {
        $storage = self::raiz() . '/storage';

        if (!is_dir($storage)) {
            @mkdir($storage, 0775, true);
        }
    }

    private static function backupEnv(string $arquivo): void
    {
        $diretorio = self::raiz() . '/storage/backups';

        if (!is_dir($diretorio)) {
            @mkdir($diretorio, 0775, true);
        }

        @copy($arquivo, $diretorio . '/env-' . date('Ymd-His') . '.bak');
    }
}
