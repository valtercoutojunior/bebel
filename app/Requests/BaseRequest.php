<?php

namespace App\Requests;

use App\Controllers\UsuarioController;
use App\Core\Request;
use App\Models\UsuarioModel;

abstract class BaseRequest
{
    protected Request $request;
    protected array $errors = [];
    protected array $validated = [];
    protected array $routeParams = [];

    /**
     * Métodos HTTP que disparam a validação automática.
     *
     * Em métodos usados em rotas match(['get','post']) (ex.: PostController@cadastrar),
     * o GET apenas renderiza o formulário e não deve validar. Por padrão, apenas
     * requisições POST/PUT/PATCH/DELETE acionam a validação.
     *
     * @var string[]
     */
    protected array $metodosPermitidos = ['POST'];

    public function __construct(Request $request)
    {
        $this->request = $request;
    }

    public function request(): Request
    {
        return $this->request;
    }

    public function usuario(): ?UsuarioModel
    {
        return UsuarioController::usuario();
    }

    public function setRouteParams(array $routeParams): self
    {
        $this->routeParams = $routeParams;
        return $this;
    }

    public function route(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->routeParams;
        }

        return $this->routeParams[$key] ?? $default;
    }

    public function autorizar(): bool
    {
        return true;
    }

    public function authorize(): bool
    {
        return $this->autorizar();
    }

    abstract public function regras(): array;

    public function rules(): array
    {
        return $this->regras();
    }

    public function mensagens(): array
    {
        return [];
    }

    public function messages(): array
    {
        return $this->mensagens();
    }

    /**
     * Métodos HTTP que disparam a validação automática no carregador de rotas.
     * Retorne [] para validar em qualquer método.
     *
     * @return string[]
     */
    public function metodosPermitidos(): array
    {
        return $this->metodosPermitidos;
    }

    /**
     * Define os métodos HTTP que disparam a validação automática.
     *
     * @param string[] $metodos
     * @return self
     */
    public function setMetodosPermitidos(array $metodos): self
    {
        $this->metodosPermitidos = array_map('strtoupper', $metodos);
        return $this;
    }

    /**
     * Indica se o Form Request deve validar automaticamente antes de o
     * controller ser executado (padrão Laravel).
     *
     * @return bool
     */
    public function validarAutomaticamente(): bool
    {
        return true;
    }

    /**
     * Destino específico para voltar quando a validação falhar.
     * Sobrescreva nos Form Requests para apontar para o formulário correto.
     *
     * @return string|null
     */
    protected function redirecionarPara(): ?string
    {
        return null;
    }

    /**
     * Resolve o destino de redirecionamento em caso de falha de validação:
     * prioriza o destino declarado, senão usa o HTTP_REFERER.
     *
     * @return string
     */
    public function destinoErro(): string
    {
        $destino = $this->redirecionarPara();

        if ($destino !== null && $destino !== '') {
            return $destino;
        }

        return $this->request->header('referer') ?: '/';
    }

    /**
     * Hook executado quando a validação automática falha, antes do
     * redirecionamento. Útil para efeitos colaterais (ex.: throttle).
     *
     * @return void
     */
    public function quandoFalhar(): void
    {
    }

    public function prepararParaValidacao(): void
    {
        // Override to modify data before validation.
    }

    public function prepareForValidation(): void
    {
        $this->prepararParaValidacao();
    }

    public function validar(): bool
    {
        if (!$this->autorizar()) {
            $this->errors = ['authorization' => 'A ação não está autorizada.'];
            return false;
        }

        $this->prepararParaValidacao();
        $valid = $this->request->validar($this->regras(), $this->mensagens());
        $this->errors = $this->request->erros();

        if ($valid) {
            $this->validated = $this->request->only(array_keys($this->regras()));
        }

        return $valid;
    }

    public function validate(): bool
    {
        return $this->validar();
    }

    public function validados(): array
    {
        return $this->validated;
    }

    public function validated(): array
    {
        return $this->validados();
    }

    /**
     * Retorna os dados validados como objeto, permitindo acesso por
     * propriedade (ex.: $dados->nome).
     *
     * @return object
     */
    public function dados(): object
    {
        return (object) $this->validated;
    }

    public function erros(): array
    {
        return $this->errors;
    }

    public function errors(): array
    {
        return $this->erros();
    }

    public function __get(string $key): mixed
    {
        return $this->request->input($key);
    }

    public function __isset(string $key): bool
    {
        return $this->request->has($key);
    }

    public function __call(string $metodo, array $argumentos): mixed
    {
        return $this->request->{$metodo}(...$argumentos);
    }
}
