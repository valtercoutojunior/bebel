<?php

  //Inicializa o sistema usando o composer
  // (carrega o autoload PSR-4 e o app/configuracoes.php com as constantes do .env)
  require __DIR__ . '/vendor/autoload.php';

  use App\Core\ErroHandler;
  use App\Core\Instalacao;
  use App\Core\Instalador;
  use App\Core\Helpers;

  //==============================================================================
  // Ambiente, exibição de erros e handler global
  //==============================================================================
  $debug = defined('APP_ENV') && APP_ENV === 'development';

  error_reporting(E_ALL);
  ini_set('display_errors', $debug ? '1' : '0');
  ini_set('display_startup_errors', $debug ? '1' : '0');
  ini_set('log_errors', '1');
  ini_set('error_log', __DIR__ . '/storage/logs/erros.log');

  ErroHandler::registrar();

  //==============================================================================
  // Headers de segurança básicos
  //==============================================================================
  header('X-Content-Type-Options: nosniff');
  header('X-Frame-Options: SAMEORIGIN');
  header('Referrer-Policy: strict-origin-when-cross-origin');
  header('Permissions-Policy: geolocation=(), microphone=(), camera=()');

  //Redirect para HTTPS em produção (exceto em servidor local)
  if (defined('APP_ENV') && APP_ENV === 'production' && !Helpers::localhost() && !empty($_SERVER['HTTP_HOST']) && empty($_SERVER['HTTPS'])) {
      header('HTTP/1.1 301 Moved Permanently');
      header('Location: https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI']);
      exit;
  }

  //==============================================================================
  // Assistente de primeira execução
  // (enquanto não houver .env + storage/instalacao.json)
  //==============================================================================
  if (Instalador::deveExecutar()) {
      Instalador::executar();
      exit;
  }

  //Se o sistema já está instalado, /setup volta para o login do painel
  $caminhoAtual = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
  $caminhoSetup = rtrim(Instalacao::urlBase() . '/setup', '/');

  if ($caminhoAtual !== '' && rtrim($caminhoAtual, '/') === $caminhoSetup) {
      header('Location: ' . Instalacao::urlAdminLogin(), true, 302);
      exit;
  }

  //Rotas
  require __DIR__ . '/rotas/web.php';