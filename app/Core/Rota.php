<?php

namespace App\Core;

use BebelRouter\Request as BebelRequest;
use BebelRouter\Response;
use BebelRouter\Router;

/**
 * Ponte entre o roteador BebelRouter e os controllers da aplicação.
 *
 * Mantém a API estática usada por `rotas/web.php` (get/post/match/group/start),
 * resolvendo o namespace dos controllers e preservando os recursos que o antigo
 * pecee/simple-router oferecia:
 *
 *  - injeção automática de `App\Core\Request` (e Form Requests) nos métodos;
 *  - resolução dos parâmetros da rota (ex.: {id}, {slug}) pelo nome;
 *  - captura de auditoria antes da execução do controller;
 *  - saída dos controllers (echo) enviada sem sobrescrever status/headers.
 */
final class Rota
{
    private static ?Router $router = null;
    private static ?ClassLoaderLaravel $loader = null;

    /** Namespace padrão dos controllers (ex.: App\Controllers). */
    private static string $namespacePadrao = '';

    /** Pilha de namespaces adicionais definidos em group(). */
    /** @var array<int, string> */
    private static array $pilhaNamespace = [];

    /** Indica se o último controller executou com sucesso (produziu a resposta). */
    private static bool $executou = false;

    private static function router(): Router
    {
        if (self::$router === null) {
            $debug = defined('APP_ENV') && APP_ENV === 'development';
            self::$router = new Router(debug: $debug);
        }

        return self::$router;
    }

    private static function loader(): ClassLoaderLaravel
    {
        if (self::$loader === null) {
            self::$loader = new ClassLoaderLaravel();
        }

        return self::$loader;
    }

    public static function setDefaultNamespace(string $namespace): void
    {
        self::$namespacePadrao = trim($namespace, '\\');
    }

    public static function setCustomClassLoader(ClassLoaderLaravel $loader): void
    {
        self::$loader = $loader;
    }

    /**
     * @param array<int, string> $methods
     */
    public static function match(array $methods, string $uri, mixed $action): void
    {
        self::adicionar($methods, $uri, $action);
    }

    public static function get(string $uri, mixed $action): void
    {
        self::adicionar(['GET'], $uri, $action);
    }

    public static function post(string $uri, mixed $action): void
    {
        self::adicionar(['POST'], $uri, $action);
    }

    public static function put(string $uri, mixed $action): void
    {
        self::adicionar(['PUT'], $uri, $action);
    }

    public static function patch(string $uri, mixed $action): void
    {
        self::adicionar(['PATCH'], $uri, $action);
    }

    public static function delete(string $uri, mixed $action): void
    {
        self::adicionar(['DELETE'], $uri, $action);
    }

    /**
     * Cria um grupo de rotas. Suporta a chave `namespace`, que é aplicada aos
     * controllers em vez de ser repassada ao BebelRouter (que não tem esse
     * conceito). As demais chaves (prefix, as, middleware) são delegadas.
     *
     * @param array<string, mixed> $atributos
     */
    public static function group(array $atributos, callable $callback): void
    {
        $namespace = $atributos['namespace'] ?? null;
        unset($atributos['namespace']);

        if (is_string($namespace) && $namespace !== '') {
            self::$pilhaNamespace[] = trim($namespace, '\\');
        }

        try {
            if ($atributos === []) {
                $callback();
            } else {
                self::router()->group($atributos, static fn () => $callback());
            }
        } finally {
            if (is_string($namespace) && $namespace !== '') {
                array_pop(self::$pilhaNamespace);
            }
        }
    }

    /**
     * Executa as rotas registradas e envia a resposta.
     */
    public static function start(): void
    {
        self::registrarFallback();

        ob_start();

        try {
            $resposta = self::router()->dispatchFromGlobals();
        } catch (\Throwable $e) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }

            throw $e;
        }

        $saida = ob_get_level() > 0 ? (string) ob_get_clean() : '';

        // O controller já produziu a resposta (echo/headers/status). Não
        // chamamos Response::send() para não sobrescrever Content-Type,
        // status ou cookies definidos por ele.
        if (self::$executou) {
            echo $saida;
            return;
        }

        // Resposta gerada pelo próprio roteador (404, 405, erro de rota...).
        $resposta->send();
    }

    /**
     * @param array<int, string> $metodos
     */
    private static function adicionar(array $metodos, string $uri, mixed $action): void
    {
        $resolvido = self::resolverAcao($action);

        if ($resolvido === null) {
            self::router()->match($metodos, $uri, $action);
            return;
        }

        [$classe, $metodo] = $resolvido;
        $nomesParametros = self::nomesParametros($uri);

        $closure = static function (...$valores) use ($classe, $metodo, $nomesParametros): ?Response {
            $parametros = [];

            foreach ($nomesParametros as $indice => $nome) {
                if (array_key_exists($indice, $valores)) {
                    $parametros[$nome] = $valores[$indice];
                }
            }

            self::$executou = false;

            Auditoria::capturarAcesso(
                self::caminhoRequisicao(),
                $classe,
                $metodo,
                $parametros
            );

            $instancia = self::loader()->loadClass($classe);

            try {
                self::loader()->loadClassMethod($instancia, $metodo, $parametros);
            } catch (\Throwable $e) {
                self::$executou = false;
                throw $e;
            }

            self::$executou = true;

            return null;
        };

        self::router()->match($metodos, $uri, $closure);
    }

    /**
     * Converte 'Controller@metodo' em [FQCN, metodo] aplicando os namespaces.
     *
     * @return array{0: string, 1: string}|null
     */
    private static function resolverAcao(mixed $action): ?array
    {
        if (is_string($action) && str_contains($action, '@')) {
            [$classe, $metodo] = explode('@', $action, 2);
            $classe = self::qualificar($classe);

            return [$classe, $metodo];
        }

        if (is_array($action) && count($action) === 2) {
            [$classe, $metodo] = $action;

            if (is_string($classe) && is_string($metodo)) {
                return [self::qualificar($classe), $metodo];
            }
        }

        return null;
    }

    private static function qualificar(string $classe): string
    {
        $classe = trim($classe, '\\');

        if (str_contains($classe, '\\')) {
            return $classe;
        }

        $namespace = self::$namespacePadrao;

        if (self::$pilhaNamespace !== []) {
            $namespace = trim($namespace . '\\' . implode('\\', self::$pilhaNamespace), '\\');
        }

        return $namespace !== '' ? $namespace . '\\' . $classe : $classe;
    }

    /**
     * Extrai, na ordem, os nomes dos parâmetros dinâmicos da URI ({id}, {slug}).
     *
     * @return array<int, string>
     */
    private static function nomesParametros(string $uri): array
    {
        $nomes = [];

        if (preg_match_all('#\{([a-zA-Z_][a-zA-Z0-9_-]*)\??\}#', $uri, $matches) === false) {
            return $nomes;
        }

        return $matches[1];
    }

    private static function caminhoRequisicao(): string
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $caminho = parse_url($uri, PHP_URL_PATH);

        return is_string($caminho) && $caminho !== '' ? $caminho : '/';
    }

    private static function registrarFallback(): void
    {
        static $registrado = false;

        if ($registrado) {
            return;
        }

        $registrado = true;

        self::router()->fallback(static function (BebelRequest $request): Response {
            if (Helpers::localhost() || (defined('APP_ENV') && APP_ENV === 'development')) {
                return Response::text(
                    'Erro na rota: Rota não encontrada — ' . $request->getUri(),
                    404
                );
            }

            Helpers::redirecionar('404');

            return Response::empty(404);
        });
    }
}
