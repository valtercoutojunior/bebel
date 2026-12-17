<?php

require __DIR__ . '/../vendor/autoload.php';

use App\Database\DatabaseSeeder;

$producao = in_array('--producao', $argv, true);
$gerarImagens = in_array('--imagens', $argv, true);
$somenteImagens = in_array('--somente-imagens', $argv, true);

echo "Iniciando o seeder do banco de dados..." . PHP_EOL;

try {
    $seeder = new DatabaseSeeder();

    if ($somenteImagens) {
        echo "Gerando somente as imagens (sem repopular dados)..." . PHP_EOL;
        $seeder->gerarImagensDemonstracao();
        echo $seeder->mensagemFinal() . PHP_EOL;
        exit($seeder->sucesso() ? 0 : 1);
    }

    echo $producao
        ? "Modo: produção (somente administrador e dados essenciais)" . PHP_EOL
        : "Modo: desenvolvimento (dados de teste em todas as tabelas)" . PHP_EOL;

    if ($gerarImagens) {
        echo "Imagens de demonstração: ativado" . PHP_EOL;
    }

    $seeder->preencherBancoDados($producao, $gerarImagens);
    echo "Seeder executado com sucesso!" . PHP_EOL;
} catch (Exception $e) {
    echo "Erro ao executar o seeder: " . $e->getMessage() . PHP_EOL;
    exit(1);
}
