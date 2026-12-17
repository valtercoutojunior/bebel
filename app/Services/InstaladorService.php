<?php

namespace App\Services;

use App\Core\Instalacao;
use App\Database\DatabaseSeeder;
use App\Database\DatabaseSetup;
use PDO;
use PDOException;
use Throwable;

/**
 * Executa as etapas físicas da instalação: criação do schema, migrations,
 * carga inicial e teste de conexão. Não conhece HTTP nem templates.
 */
final class InstaladorService
{
    private string $host;
    private string $port;
    private string $database;
    private string $user;
    private string $pass;

    /**
     * @param array<string, mixed> $conexao Valores opcionais; usa as constantes
     *                                      do .env quando não informados.
     */
    public function __construct(array $conexao = [])
    {
        $this->host     = (string) ($conexao['host'] ?? (defined('DB_HOST') ? DB_HOST : 'localhost'));
        $this->port     = (string) ($conexao['port'] ?? (defined('DB_PORT') ? DB_PORT : '3306'));
        $this->database = (string) ($conexao['database'] ?? (defined('DB_NAME') ? DB_NAME : 'database_meu_blog'));
        $this->user     = (string) ($conexao['user'] ?? (defined('DB_USER') ? DB_USER : 'root'));
        $this->pass     = (string) ($conexao['pass'] ?? (defined('DB_PASS') ? DB_PASS : ''));
    }

    /**
     * Testa as credenciais e informa se o banco já possui estrutura/dados.
     *
     * @param array<string, mixed> $dados chaves: host, port, database, user, pass
     * @return array{ok: bool, mensagem: string, banco_existe: bool, tem_dados: bool, tabelas: array<int, string>}
     */
    public static function testarConexao(array $dados): array
    {
        $host     = trim((string) ($dados['host'] ?? 'localhost'));
        $port     = (string) ($dados['port'] ?? '3306');
        $database = trim((string) ($dados['database'] ?? ''));
        $user     = (string) ($dados['user'] ?? '');
        $pass     = (string) ($dados['pass'] ?? '');

        $resultado = [
            'ok'          => false,
            'mensagem'    => '',
            'banco_existe' => false,
            'tem_dados'   => false,
            'tabelas'     => [],
        ];

        try {
            $pdo = new PDO(
                "mysql:host={$host};port={$port}",
                $user,
                $pass,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_TIMEOUT => 5,
                ]
            );
            $pdo->query('SELECT 1');
        } catch (PDOException $e) {
            $resultado['mensagem'] = 'Não foi possível conectar ao MySQL: ' . $e->getMessage();
            return $resultado;
        }

        $resultado['ok'] = true;

        if ($database === '') {
            $resultado['mensagem'] = 'Conexão com o servidor MySQL realizada com sucesso.';

            return $resultado;
        }

        try {
            $stmt = $pdo->prepare('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?');
            $stmt->execute([$database]);
            $resultado['banco_existe'] = $stmt->fetchColumn() !== false;

            if ($resultado['banco_existe']) {
                $stmt = $pdo->prepare('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?');
                $stmt->execute([$database]);
                $tabelas = $stmt->fetchAll(PDO::FETCH_COLUMN);

                $resultado['tabelas'] = array_values($tabelas);
                $resultado['tem_dados'] = array_intersect(
                    $tabelas,
                    ['usuarios', 'posts', 'configuracoes', 'niveis_acesso', 'migrations']
                ) !== [];

                $pdo->exec('USE ' . self::identificador($database));
            }
        } catch (PDOException $e) {
            $resultado['ok'] = false;
            $resultado['mensagem'] = 'Conectou ao servidor, mas não foi possível acessar o banco informado: ' . $e->getMessage();
            return $resultado;
        }

        $resultado['mensagem'] = $resultado['banco_existe']
            ? 'Conexão realizada com sucesso. O banco já existe.'
            : 'Conexão realizada com sucesso. O banco será criado na instalação.';

        return $resultado;
    }

    /**
     * Cria o banco e as tabelas base (baseline).
     *
     * @return array{ok: bool, mensagem: string}
     */
    public function executarSchema(): array
    {
        try {
            $setup = new DatabaseSetup($this->host, $this->database, $this->user, $this->pass, $this->port);
            $setup->silenciar();
            $setup->criarBancoDados();

            return [
                'ok'       => $setup->sucesso(),
                'mensagem' => $setup->mensagemFinal(),
            ];
        } catch (Throwable $e) {
            return [
                'ok'       => false,
                'mensagem' => 'Falha ao criar o banco/tabelas: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Aplica as migrations pendentes de migrations/arquivos.
     *
     * @return array{ok: bool, mensagem: string, aplicadas: array<int, string>, ignoradas: array<int, string>}
     */
    public function executarMigracoes(bool $registrarBaseline = false): array
    {
        $aplicadas = [];
        $ignoradas = [];

        try {
            $pdo = $this->pdo();

            $pdo->exec("CREATE TABLE IF NOT EXISTS migrations (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                arquivo VARCHAR(255) NOT NULL UNIQUE,
                aplicado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            if ($registrarBaseline) {
                $baseline = $pdo->prepare('INSERT IGNORE INTO migrations (arquivo) VALUES (?)');
                $baseline->execute(['0000_baseline_database_setup']);

                // O baseline atual (DatabaseSetup) já incorpora o esquema final
                // destas migrations antigas. Registrá-las como aplicadas evita
                // falhas em instalações novas (ex.: ALTER TABLE banners, que não
                // existe no baseline).
                $migracoesDoBaseline = [
                    '0001_banners_carousel_campos.sql',
                    '0002_banners_para_carousels.sql',
                    '0003_remover_target_tipo_carousels.sql',
                    '0004_adicionar_visibilidade_carousels.sql',
                    '0005_criar_tabelas_menus.sql',
                    '0006_adicionar_campos_endereco_usuarios.sql',
                    '0007_adicionar_arquivar_em_posts.sql',
                ];
                foreach ($migracoesDoBaseline as $migracao) {
                    $baseline->execute([$migracao]);
                }
            }

            $stmt = $pdo->prepare('SELECT arquivo FROM migrations');
            $stmt->execute();
            $jaAplicadas = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];

            $diretorio = Instalacao::raiz() . '/migrations/arquivos';
            $arquivos  = is_dir($diretorio) ? (glob($diretorio . '/*.sql') ?: []) : [];
            sort($arquivos);

            $registrar = $pdo->prepare('INSERT INTO migrations (arquivo) VALUES (?)');

            foreach ($arquivos as $arquivo) {
                $nome = basename($arquivo);

                if (in_array($nome, $jaAplicadas, true)) {
                    $ignoradas[] = $nome;
                    continue;
                }

                $sql = (string) file_get_contents($arquivo);

                try {
                    $pdo->exec($sql);
                    $registrar->execute([$nome]);
                    $aplicadas[] = $nome;
                } catch (PDOException $e) {
                    return [
                        'ok'        => false,
                        'mensagem'  => "Falha ao aplicar a migration {$nome}: " . $e->getMessage(),
                        'aplicadas' => $aplicadas,
                        'ignoradas' => $ignoradas,
                    ];
                }
            }

            return [
                'ok'        => true,
                'mensagem'  => $aplicadas === []
                    ? 'Nenhuma migration pendente.'
                    : count($aplicadas) . ' migration(s) aplicada(s).',
                'aplicadas' => $aplicadas,
                'ignoradas' => $ignoradas,
            ];
        } catch (Throwable $e) {
            return [
                'ok'        => false,
                'mensagem'  => 'Falha ao executar migrations: ' . $e->getMessage(),
                'aplicadas' => $aplicadas,
                'ignoradas' => $ignoradas,
            ];
        }
    }

    /**
     * Popula o banco.
     *
     * @param bool $producao     true = apenas administrador e dados essenciais;
     *                           false = dados completos de demonstração.
     * @param bool $gerarImagens true = cria imagens para posts, carousels e
     *                           avatares.
     * @return array{ok: bool, mensagem: string}
     */
    public function executarSemente(bool $producao = true, bool $gerarImagens = false): array
    {
        try {
            $seeder = new DatabaseSeeder($this->host, $this->database, $this->user, $this->pass, $this->port);
            $seeder->silenciar();
            $seeder->preencherBancoDados($producao, $gerarImagens);

            return [
                'ok'       => $seeder->sucesso(),
                'mensagem' => $seeder->mensagemFinal(),
            ];
        } catch (Throwable $e) {
            return [
                'ok'       => false,
                'mensagem' => 'Falha ao popular o banco: ' . $e->getMessage(),
            ];
        }
    }

    private function pdo(): PDO
    {
        return new PDO(
            "mysql:host={$this->host};port={$this->port};dbname={$this->database};charset=utf8mb4",
            $this->user,
            $this->pass,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]
        );
    }

    /**
     * Escapa um nome de banco para uso em `USE` (já validado por regex).
     */
    private static function identificador(string $nome): string
    {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $nome)) {
            throw new PDOException('Nome de banco inválido.');
        }

        return '`' . $nome . '`';
    }
}
