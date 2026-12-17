<?php

namespace App\Core;

use Throwable;

/**
 * Tratamento global de erros e exceções.
 *
 * Em desenvolvimento: exibe o erro com detalhes (stack trace).
 * Em produção: registra em arquivo de log e mostra uma página 500 amigável,
 * sem vazar informações internas.
 */
class ErroHandler
{
    /**
     * Registra os handlers de erro, exceção e shutdown.
     *
     * @return void
     */
    public static function registrar(): void
    {
        set_exception_handler([self::class, 'excecao']);
        set_error_handler([self::class, 'erro']);
        register_shutdown_function([self::class, 'shutdown']);
    }

    /**
     * Diretório de logs (criado automaticamente se necessário).
     *
     * @return string
     */
    public static function diretorioLogs(): string
    {
        $dir = dirname(__DIR__, 2) . '/storage/logs';

        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return $dir;
    }

    /**
     * Retorna se estamos em ambiente de desenvolvimento.
     *
     * @return bool
     */
    public static function emDesenvolvimento(): bool
    {
        return defined('APP_ENV') && APP_ENV === 'development';
    }

    /**
     * Exceção não capturada.
     *
     * @param Throwable $e
     * @return void
     */
    public static function excecao(Throwable $e): void
    {
        self::logar('EXCEÇÃO', $e->getMessage(), $e->getFile(), $e->getLine(), $e->getTraceAsString());

        if (self::emDesenvolvimento()) {
            http_response_code(500);
            echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><title>Erro interno</title></head><body>'
                . '<h1>Erro interno do servidor</h1>'
                . '<pre>' . htmlspecialchars($e->getMessage() . "\n\n" . $e->getTraceAsString(), ENT_QUOTES, 'UTF-8') . '</pre>'
                . '</body></html>';
            return;
        }

        self::pagina500();
    }

    /**
     * Erros do PHP (E_WARNING, E_NOTICE etc.).
     *
     * @param int $nivel
     * @param string $mensagem
     * @param string $arquivo
     * @param int $linha
     * @return bool
     */
    public static function erro(int $nivel, string $mensagem, string $arquivo, int $linha): bool
    {
        if (!(error_reporting() & $nivel)) {
            return false;
        }

        self::logar('ERRO', $mensagem, $arquivo, $linha);

        if (self::emDesenvolvimento()) {
            return false;
        }

        // Em produção, warnings/notices são silenciados mas logados.
        return true;
    }

    /**
     * Erros fatais no final da execução.
     *
     * @return void
     */
    public static function shutdown(): void
    {
        $erro = error_get_last();

        if ($erro === null) {
            return;
        }

        $fatais = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR];

        if (!in_array($erro['type'], $fatais, true)) {
            return;
        }

        self::logar('FATAL', $erro['message'], $erro['file'], $erro['line']);

        if (!self::emDesenvolvimento()) {
            // Evita ecoar o erro fatal (display_errors) — em produção fica off.
            if (ob_get_level() > 0) {
                ob_end_clean();
            }
            self::pagina500();
        }
    }

    /**
     * Registra uma exceção tratada pelo próprio código (sem encerrar a
     * requisição). Use quando o fluxo é recuperado e o usuário só deve ver
     * uma mensagem genérica, evitando vazar detalhes internos em produção.
     *
     * @param Throwable $e
     * @return void
     */
    public static function registrarExcecao(Throwable $e): void
    {
        self::logar('EXCEÇÃO', $e->getMessage(), $e->getFile(), $e->getLine(), $e->getTraceAsString());
    }

    /**
     * Grava o erro no arquivo de log.
     *
     * @param string $tipo
     * @param string $mensagem
     * @param string|null $arquivo
     * @param int|null $linha
     * @param string $detalhe
     * @return void
     */
    private static function logar(string $tipo, string $mensagem, ?string $arquivo = null, ?int $linha = null, string $detalhe = ''): void
    {
        $linhaLog = '[' . date('Y-m-d H:i:s') . "] {$tipo}: {$mensagem}"
            . ($arquivo ? " em {$arquivo}" : '')
            . ($linha ? " na linha {$linha}" : '')
            . ($detalhe !== '' ? "\n" . $detalhe : '')
            . PHP_EOL;

        @error_log($linhaLog, 3, self::diretorioLogs() . '/erros.log');
    }

    /**
     * Exibe uma página 500 amigável.
     *
     * @return void
     */
    private static function pagina500(): void
    {
        http_response_code(500);
        $css = 'body{font-family:Segoe UI,system-ui,Arial,sans-serif;background:#f5f6fa;color:#1f2937;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0}'
            . '.caixa{text-align:center;padding:40px;background:#fff;border-radius:16px;box-shadow:0 10px 30px rgba(0,0,0,.08)}'
            . 'h1{font-size:3rem;margin:0 0 8px;color:#dc2626}'
            . 'p{color:#6b7280;margin:0 0 24px}'
            . 'a{color:#4f46e5;font-weight:600;text-decoration:none}';

        echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><title>Erro 500</title><style>' . $css . '</style></head>'
            . '<body><div class="caixa"><h1>500</h1>'
            . '<p>Ocorreu um erro interno no servidor. Tente novamente em instantes.</p>'
            . '<a href="' . htmlspecialchars(Helpers::url(), ENT_QUOTES, 'UTF-8') . '">Voltar para o início</a>'
            . '</div></body></html>';
        exit;
    }
}