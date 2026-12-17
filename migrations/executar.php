<?php

/**
 * Executor de migrations.
 *
 * Uso:
 *   php migrations/executar.php [--criar]
 *
 * Comportamento:
 *   - Garante a tabela `migrations` (controle de arquivos já aplicados);
 *   - Aplica, em ordem alfabética, os arquivos .sql de migrations/arquivos/
 *     que ainda não foram executados;
 *   - A flag --criar executa antes a DatabaseSetup (baseline inicial) e registra
 *     essa base como migration 0000.
 *
 * O baseline inicial (tabelas) é gerado pela classe DatabaseSetup. Para mudanças
 * futuras de estrutura, crie um novo arquivo: migrations/arquivos/0002_exemplo.sql
 */

require __DIR__ . '/../vendor/autoload.php';

use App\Database\DatabaseSetup;
use App\Core\ErroHandler;

ErroHandler::registrar();

$criar = in_array('--criar', $argv, true);

echo "== Migrations do meu-blog ==" . PHP_EOL;

$initCommand = PHP_VERSION_ID >= 80500
    ? \Pdo\Mysql::ATTR_INIT_COMMAND
    : PDO::MYSQL_ATTR_INIT_COMMAND;

$opcoesPdo = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    $initCommand      => "SET NAMES utf8mb4",
];

$baselineCriado = false;

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME,
        DB_USER,
        DB_PASS,
        $opcoesPdo
    );
} catch (PDOException $e) {
    // Com --criar, o banco pode ainda não existir (reset do zero). Nesse caso
    // conecta ao servidor, cria o banco/tabelas pelo baseline e seleciona o banco.
    if ($criar && str_contains($e->getMessage(), '1049')) {
        try {
            $pdo = new PDO(
                'mysql:host=' . DB_HOST . ';port=' . DB_PORT,
                DB_USER,
                DB_PASS,
                $opcoesPdo
            );

            $setup = new DatabaseSetup();
            $setup->criarBancoDados();
            $baselineCriado = true;

            $pdo->exec('USE `' . str_replace('`', '``', DB_NAME) . '`');
        } catch (Throwable $t) {
            echo "Erro ao criar o banco: " . $t->getMessage() . PHP_EOL;
            exit(1);
        }
    } else {
        echo "Erro ao conectar: {$e->getMessage()}" . PHP_EOL;
        exit(1);
    }
}

// Garante a tabela de controle de migrations
$pdo->exec("CREATE TABLE IF NOT EXISTS migrations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    arquivo VARCHAR(255) NOT NULL UNIQUE,
    aplicado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

// Baseline inicial: cria o banco/tabelas caso solicitado
if ($criar) {
    if (!$baselineCriado) {
        echo "-> Criando baseline inicial (DatabaseSetup)... " . PHP_EOL;
        $setup = new DatabaseSetup();
        $setup->criarBancoDados();
    }

    $stmt = $pdo->prepare("INSERT IGNORE INTO migrations (arquivo) VALUES (?)");
    $stmt->execute(['0000_baseline_database_setup']);

    // O baseline atual (DatabaseSetup) já incorpora o esquema final destas
    // migrations antigas. Registrá-las como aplicadas evita falhas em
    // instalações novas (ex.: ALTER TABLE banners, que não existe no baseline).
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
        $stmt->execute([$migracao]);
    }

    echo "-> Baseline registrado." . PHP_EOL;
}

$jaAplicadas = $pdo->query("SELECT arquivo FROM migrations")->fetchAll(PDO::FETCH_COLUMN);

$dir = __DIR__ . '/arquivos';
if (!is_dir($dir)) {
    @mkdir($dir, 0775, true);
}

$arquivos = glob($dir . '/*.sql');
sort($arquivos);

if (empty($arquivos)) {
    echo "Nenhum arquivo .sql pendente em migrations/arquivos/." . PHP_EOL;
} else {
    $stmt = $pdo->prepare("INSERT INTO migrations (arquivo) VALUES (?)");

    foreach ($arquivos as $arquivo) {
        $nome = basename($arquivo);

        if (in_array($nome, $jaAplicadas, true)) {
            echo ".. pulando (já aplicada): {$nome}" . PHP_EOL;
            continue;
        }

        echo "-> aplicando: {$nome} ... ";
        $sql = file_get_contents($arquivo);

        try {
            $pdo->exec($sql);
            $stmt->execute([$nome]);
            echo "OK" . PHP_EOL;
        } catch (PDOException $e) {
            echo "FALHA: {$e->getMessage()}" . PHP_EOL;
            exit(1);
        }
    }
}

echo "== Migrations concluídas. ==" . PHP_EOL;