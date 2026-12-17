<?php

namespace App\Core;

use App\Suporte\Template;

/**
 * Controller base — fornece acesso a template, mensagens e helpers HTTP.
 *
 * As subclasses herdam:
 *   - $this->template          Renderização de views
 *   - $this->mensagem          Mensagens flash de sucesso/erro
 *   - $this->isPost()/isGet()  Verificação de método HTTP
 *   - $this->entrada()/entradas()/apenas()  Leitura de input
 *   - $this->redirecionar()/json()/abortar()  Saídas
 */

class Controller
{
    protected Template $template;
    protected Mensagem $mensagem;

    public function __construct(?string $diretorio)
    {
        $this->template = new Template($diretorio);
        $this->mensagem = new Mensagem();
    }


       /* =====================================================================
     |  REQUISIÇÃO HTTP
     | ================================================================== */

    /**
     * Método HTTP da requisição (GET, POST, PUT, DELETE...).
     */
    protected function metodoHttp(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    protected function isPost(): bool
    {
        return $this->metodoHttp() === 'POST';
    }

    protected function isGet(): bool
    {
        return $this->metodoHttp() === 'GET';
    }

    protected function isAjax(): bool
    {
        return strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
    }

    /**
     * Lê um valor do POST ou GET (POST prevalece), com valor padrão.
     */
    protected function entrada(string $chave, mixed $padrao = null): mixed
    {
        return $_POST[$chave] ?? $_GET[$chave] ?? $padrao;
    }

    /**
     * Todas as entradas, com POST prevalecendo sobre GET.
     *
     * @return array<string, mixed>
     */
    protected function entradas(): array
    {
        $post = filter_input_array(INPUT_POST, FILTER_UNSAFE_RAW) ?: [];
        $get  = filter_input_array(INPUT_GET, FILTER_UNSAFE_RAW) ?: [];

        return array_merge($get, $post);
    }

    /**
     * Só os campos informados. Útil para alimentar um Model sem correr risco
     * de MassAssignmentException ou receber campos indesejados.
     *
     * @param array<int, string> $chaves
     *
     * @return array<string, mixed>
     */
    protected function apenas(array $chaves): array
    {
        $entradas = $this->entradas();
        $filtrado = [];

        foreach ($chaves as $chave) {
            if (array_key_exists($chave, $entradas)) {
                $filtrado[$chave] = $entradas[$chave];
            }
        }

        return $filtrado;
    }

    /* =====================================================================
     |  SAÍDA
     | ================================================================== */

    /**
     * Redireciona e encerra a execução.
     */
    protected function redirecionar(string $url): never
    {
        Helpers::redirecionar($url);
        exit;
    }

    /**
     * Redireciona de volta para a URL de origem (referer) ou para o fallback.
     */
    protected function voltar(string $fallback = '/'): never
    {
        $url = $_SERVER['HTTP_REFERER'] ?? $fallback;
        $this->redirecionar($url);
    }

    /**
     * Responde em JSON e encerra a execução.
     */
    protected function json(mixed $dados, int $status = 200, int $flags = 0): never
    {
        if (ob_get_level() > 0) {
            ob_clean();
        }

        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');

        $json = json_encode($dados, $flags);
        if ($json === false) {
            http_response_code(500);
            echo json_encode(['erro' => 'Falha ao codificar JSON' . json_last_error_msg()]);
            exit;
        }
        echo $json;
        exit;
    }

    /**
     * Interrompe a execução com um código HTTP.
     */
    protected function abortar(int $status = 404, string $mensagem = ''): never
    {
        http_response_code($status);
        echo $mensagem !== '' ? $mensagem : 'HTTP ' . $status;
        exit;
    }

    protected function naoEncontrado(string $mensagem = 'Registro não encontrado'): never
    {
        $this->abortar(404, $mensagem);
    }

    protected function proibido(string $mensagem = 'Acesso negado'): never
    {
        $this->abortar(403, $mensagem);
    }
}
