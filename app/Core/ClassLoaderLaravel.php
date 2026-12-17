<?php

namespace App\Core;

use App\Requests\BaseRequest;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * Dispatcher de controllers que injeta automaticamente o Request nos métodos
 * (padrão Laravel) e resolve os parâmetros da rota pelo nome.
 *
 * Exemplo:
 *   public function contato(Request $request): void
 *   {
 *       if ($request->ePost()) { ... }
 *   }
 *
 * É usado pelo adaptador App\Core\Rota sobre o BebelRouter.
 */
class ClassLoaderLaravel
{
    /**
     * Carrega a classe do controller (sem injeção de dependência no construtor).
     *
     * @param string $class
     * @return object
     */
    public function loadClass(string $class)
    {
        if (class_exists($class) === false) {
            throw new \RuntimeException(sprintf('Controller "%s" não existe.', $class));
        }

        return new $class();
    }

    /**
     * Executa o método do controller resolvendo automaticamente o parâmetro
     * `Request $request` e os parâmetros da rota.
     *
     * @param object $class
     * @param string $method
     * @param array $parameters
     * @return mixed
     */
    public function loadClassMethod($class, string $method, array $parameters)
    {
        $reflection = new ReflectionMethod($class, $method);
        $args = [];

        foreach ($reflection->getParameters() as $parametro) {
            $nome = $parametro->getName();
            $tipo = $parametro->getType();

            // Injeta o Request automaticamente (estilo Laravel)
            if ($tipo instanceof ReflectionNamedType && !$tipo->isBuiltin()) {
                $classeRequisitada = $tipo->getName();

                if ($classeRequisitada === Request::class || is_subclass_of($classeRequisitada, Request::class)) {
                    $args[] = Request::capturar();
                    continue;
                }

                // Injeta Form Requests (subclasses de BaseRequest) no estilo Laravel
                if ($classeRequisitada === BaseRequest::class || is_subclass_of($classeRequisitada, BaseRequest::class)) {
                    $formRequest = $this->resolverFormRequest($classeRequisitada, $parameters);

                    // Valida automaticamente; se falhar, redireciona e aborta o método
                    if (!$this->validarFormRequest($formRequest)) {
                        return null;
                    }

                    $args[] = $formRequest;
                    continue;
                }
            }

            // Resolve o valor vindo da rota (ex.: {id}, {slug}) pelo nome
            if (array_key_exists($nome, $parameters)) {
                $args[] = $parameters[$nome];
                continue;
            }

            // Usa o valor padrão declarado no método, se existir
            if ($parametro->isDefaultValueAvailable()) {
                $args[] = $parametro->getDefaultValue();
                continue;
            }

            // Parâmetro anulável sem valor: passa null
            if ($tipo !== null && $tipo->allowsNull()) {
                $args[] = null;
                continue;
            }

            $classeAlvo = is_object($class) ? get_class($class) : (string) $class;

            throw new \InvalidArgumentException(
                sprintf('Não foi possível resolver o parâmetro "$%s" de %s::%s().', $nome, $classeAlvo, $method)
            );
        }

        return call_user_func_array([$class, $method], $args);
    }

    /**
     * Instancia um Form Request (subclasse de BaseRequest), injetando o Request
     * e disponibilizando os parâmetros da rota (ex.: {id}) para o método route().
     *
     * @param string $classe
     * @param array $parameters
     * @return BaseRequest
     */
    private function resolverFormRequest(string $classe, array $parameters): BaseRequest
    {
        $reflection = new ReflectionClass($classe);
        $formRequest = $reflection->newInstance(Request::capturar());
        $formRequest->setRouteParams($parameters);

        return $formRequest;
    }

    /**
     * Identifica o tipo de requisição e valida o Form Request automaticamente.
     *
     * - Só valida quando o método HTTP atual está entre os métodos permitidos
     *   do Form Request (padrão: POST). Em GET que apenas renderiza um
     *   formulário (rotas match), o método do controller é executado normal.
     * - Se a validação falhar, grava erros/old na sessão e redireciona para o
     *   destino do Form Request, sem executar o controller.
     *
     * @param BaseRequest $formRequest
     * @return bool
     */
    private function validarFormRequest(BaseRequest $formRequest): bool
    {
        if (!$formRequest->validarAutomaticamente()) {
            return true;
        }

        $metodo = $formRequest->request()->method();
        $permitidos = $formRequest->metodosPermitidos();

        if ($permitidos !== [] && !in_array($metodo, $permitidos, true)) {
            return true;
        }

        if (!$formRequest->validar()) {
            $formRequest->quandoFalhar();
            FormErros::guardar($formRequest->erros(), $formRequest->request()->todas());
            Helpers::redirecionar($formRequest->destinoErro());
            return false;
        }

        return true;
    }

    /**
     * Executa um closure (mantém o comportamento padrão do router).
     *
     * @param callable $closure
     * @param array $parameters
     * @return mixed
     */
    public function loadClosure(callable $closure, array $parameters)
    {
        return call_user_func_array($closure, array_values($parameters));
    }
}
