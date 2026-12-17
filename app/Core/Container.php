<?php

namespace App\Core;

use Closure;
use ReflectionClass;
use ReflectionException;
use ReflectionParameter;
use RuntimeException;

class Container
{
    private array $bindings = [];
    private array $instances = [];

    /**
     * Registra uma dependência no container.
     *
     * @param string $abstract
     * @param callable|string|null $concrete
     * @param bool $shared
     * @return void
     */
    public function bind(string $abstract, callable|string|null $concrete = null, bool $shared = false): void
    {
        $concrete = $concrete ?? $abstract;

        $this->bindings[$abstract] = [
            'concrete' => $concrete,
            'shared' => $shared,
        ];
    }

    /**
     * Registra uma dependência singleton.
     *
     * @param string $abstract
     * @param callable|string|null $concrete
     * @return void
     */
    public function singleton(string $abstract, callable|string|null $concrete = null): void
    {
        $this->bind($abstract, $concrete, true);
    }

    /**
     * Registra uma instância já construída.
     *
     * @param string $abstract
     * @param mixed $instance
     * @return void
     */
    public function instance(string $abstract, mixed $instance): void
    {
        $this->instances[$abstract] = $instance;
    }

    /**
     * Verifica se o container tem uma dependência registrada.
     *
     * @param string $abstract
     * @return bool
     */
    public function has(string $abstract): bool
    {
        return isset($this->instances[$abstract]) || isset($this->bindings[$abstract]);
    }

    /**
     * Resolva uma dependência do container.
     *
     * @param string $abstract
     * @param array $parameters
     * @return mixed
     * @throws ReflectionException
     */
    public function make(string $abstract, array $parameters = []): mixed
    {
        if (isset($this->instances[$abstract])) {
            return $this->instances[$abstract];
        }

        if (!isset($this->bindings[$abstract])) {
            return $this->build($abstract, $parameters);
        }

        $binding = $this->bindings[$abstract];
        $concrete = $binding['concrete'];

        if ($concrete instanceof Closure) {
            $object = $concrete($this, $parameters);
        } else {
            $object = $this->build($concrete, $parameters);
        }

        if ($binding['shared']) {
            $this->instances[$abstract] = $object;
        }

        return $object;
    }

    /**
     * Chama uma função ou método resolvendo as dependências automaticamente.
     *
     * @param callable $callable
     * @param array $parameters
     * @return mixed
     * @throws ReflectionException
     */
    public function call(callable $callable, array $parameters = []): mixed
    {
        $reflection = is_array($callable)
            ? new \ReflectionMethod($callable[0], $callable[1])
            : new \ReflectionFunction($callable);

        $args = $this->resolveParameters($reflection->getParameters(), $parameters);

        return $callable(...$args);
    }

    /**
     * Constrói uma classe, resolvendo automaticamente as dependências do construtor.
     *
     * @param string $concrete
     * @param array $parameters
     * @return mixed
     * @throws ReflectionException
     */
    private function build(string $concrete, array $parameters = []): mixed
    {
        if ($concrete instanceof Closure) {
            return $concrete($this, $parameters);
        }

        if (!class_exists($concrete)) {
            throw new RuntimeException("Classe {$concrete} não encontrada.");
        }

        $reflection = new ReflectionClass($concrete);

        if (!$reflection->isInstantiable()) {
            throw new RuntimeException("Classe {$concrete} não pode ser instanciada.");
        }

        $constructor = $reflection->getConstructor();

        if ($constructor === null) {
            return new $concrete();
        }

        $dependencies = $this->resolveParameters($constructor->getParameters(), $parameters);

        return $reflection->newInstanceArgs($dependencies);
    }

    /**
     * Resolve parâmetros usando as dependências registradas no container.
     *
     * @param ReflectionParameter[] $parameters
     * @param array $provided
     * @return array
     * @throws ReflectionException
     */
    private function resolveParameters(array $parameters, array $provided): array
    {
        $results = [];

        foreach ($parameters as $parameter) {
            $name = $parameter->getName();
            $type = $parameter->getType();
            $providedKey = array_key_exists($name, $provided) ? $name : null;

            if ($providedKey !== null) {
                $results[] = $provided[$providedKey];
                continue;
            }

            if ($type !== null && !$type->isBuiltin()) {
                $dependencyClass = $type->getName();
                $results[] = $this->make($dependencyClass);
                continue;
            }

            if ($parameter->isDefaultValueAvailable()) {
                $results[] = $parameter->getDefaultValue();
                continue;
            }

            throw new RuntimeException("Não foi possível resolver o parâmetro {${name}}.");
        }

        return $results;
    }
}
