<?php

namespace App\Core;

use App\Database\Conexao;
use DateTime;
use PDO;
use PDOException;

/**
 * Manipula dados de requisição HTTP.
 *
 * A API principal é em inglês para maior familiaridade com padrões comuns,
 * mas aliases em português permanecem para compatibilidade com código legado.
 */
class Request
{
    private array $query;
    private array $post;
    private array $files;
    private array $server;
    private array $errors = [];

    /**
     * Campos que foram declarados nas regras da última validação executada.
     * Usado por validated() para não vazar campos não declarados.
     *
     * @var string[]
     */
    private array $camposValidados = [];

    public function __construct(
        array $query = [], 
        array $post = [], 
        array $files = [], 
        array $server = [])
    {
        // Trim automático em todos os campos de texto (query/post), preservando uploads intactos
        $this->query = self::trimRecursivo($query);
        $this->post  = self::trimRecursivo($post);
        $this->files = $files;
        $this->server = $server;
    }

    /**
     * Aplica trim recursivamente em todos os valores string de um array,
     * preservando arrays de upload de arquivo intactos.
     *
     * @param array $dados
     * @return array
     */
    private static function trimRecursivo(array $dados): array
    {
        $resultado = [];

        foreach ($dados as $chave => $valor) {
            if (is_array($valor)) {
                $resultado[$chave] = self::pareceArquivo($valor)
                    ? $valor
                    : self::trimRecursivo($valor);
                continue;
            }

            $resultado[$chave] = is_string($valor) ? trim($valor) : $valor;
        }

        return $resultado;
    }

    /**
     * Verifica se um array tem a estrutura de um upload de arquivo ($_FILES),
     * para que o trim não seja aplicado nele.
     *
     * @param array $valor
     * @return bool
     */
    private static function pareceArquivo(array $valor): bool
    {
        return array_key_exists('tmp_name', $valor)
            && array_key_exists('error', $valor)
            && array_key_exists('name', $valor);
    }

    /**
     * Captura os dados da requisição atual (GET, POST, JSON e arquivos).
     *
     * @return self
     */
    public static function capture(): self
    {
        $query = filter_input_array(INPUT_GET, FILTER_UNSAFE_RAW) ?: [];
        $post = filter_input_array(INPUT_POST, FILTER_UNSAFE_RAW) ?: [];

        if (str_contains(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
            $json = json_decode(file_get_contents('php://input'), true);
            if (is_array($json)) {
                $post = array_merge($post, $json);
            }
        }

        return new self($query, $post, $_FILES ?? [], $_SERVER ?? []);
    }

    /**
     * Alias em pt-br para capture().
     *
     * @return self
     */
    public static function capturar(): self
    {
        return self::capture();
    }

    /**
     * Retorna todos os dados da requisição (query, post e arquivos).
     *
     * @return array
     */
    public function all(): array
    {
        return array_merge($this->query, $this->post, $this->files);
    }

    /**
     * Alias em pt-br para all().
     *
     * @return array
     */
    public function todas(): array
    {
        return $this->all();
    }

    /**
     * Retorna os parâmetros da query string.
     *
     * @return array
     */
    public function query(): array
    {
        return $this->query;
    }

    /**
     * Retorna os dados enviados via POST.
     *
     * @return array
     */
    public function post(): array
    {
        return $this->post;
    }

    /**
     * Retorna um valor de entrada da requisição.
     *
     * @param string $key
     * @param mixed $default
     * @return mixed
     */
    public function input(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->post)) {
            return $this->post[$key];
        }

        if (array_key_exists($key, $this->query)) {
            return $this->query[$key];
        }

        if (array_key_exists($key, $this->files)) {
            return $this->files[$key];
        }

        return $default;
    }

    /**
     * Alias em pt-br para input().
     *
     * @param string $key
     * @param mixed $default
     * @return mixed
     */
    public function entrada(string $key, mixed $default = null): mixed
    {
        return $this->input($key, $default);
    }

    /**
     * Substitui o valor de um campo do POST (ou da query, se o campo não
     * existir no POST). Usado pelos Form Requests em prepararParaValidacao()
     * para normalizar a entrada antes das regras.
     *
     * @param string $key
     * @param mixed $value
     * @return void
     */
    public function replace(string $key, mixed $value): void
    {
        if (array_key_exists($key, $this->post)) {
            $this->post[$key] = $value;
            return;
        }

        if (array_key_exists($key, $this->query)) {
            $this->query[$key] = $value;
        }
    }

    /**
     * Alias em pt-br para replace().
     *
     * @param string $key
     * @param mixed $value
     * @return void
     */
    public function substituir(string $key, mixed $value): void
    {
        $this->replace($key, $value);
    }

    /**
     * Retorna apenas os campos informados.
     *
     * @param array $keys
     * @return array
     */
    public function only(array $keys): array
    {
        return array_filter($this->all(), fn($value, $key) => in_array($key, $keys, true), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Alias em pt-br para only().
     *
     * @param array $keys
     * @return array
     */
    public function apenas(array $keys): array
    {
        return $this->only($keys);
    }

    /**
     * Retorna todos os dados exceto os campos informados.
     *
     * @param array $keys
     * @return array
     */
    public function except(array $keys): array
    {
        return array_filter($this->all(), fn($value, $key) => !in_array($key, $keys, true), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Alias em pt-br para except().
     *
     * @param array $keys
     * @return array
     */
    public function exceto(array $keys): array
    {
        return $this->except($keys);
    }

    /**
     * Verifica se o campo existe na requisição.
     *
     * @param string $key
     * @return bool
     */
    public function has(string $key): bool
    {
        return array_key_exists($key, $this->post)
            || array_key_exists($key, $this->query)
            || array_key_exists($key, $this->files);
    }

    /**
     * Alias em pt-br para has().
     *
     * @param string $key
     * @return bool
     */
    public function tem(string $key): bool
    {
        return $this->has($key);
    }

    /**
     * Verifica se o campo foi preenchido.
     *
     * @param string $key
     * @return bool
     */
    public function filled(string $key): bool
    {
        if ($this->hasFile($key)) {
            return true;
        }

        $value = $this->input($key);
        return $value !== null && $value !== '';
    }

    /**
     * Alias em pt-br para filled().
     *
     * @param string $key
     * @return bool
     */
    public function preenchido(string $key): bool
    {
        return $this->filled($key);
    }

    /**
     * Retorna o método HTTP da requisição.
     *
     * @return string
     */
    public function method(): string
    {
        return strtoupper($this->server['REQUEST_METHOD'] ?? 'GET');
    }

    /**
     * Alias em pt-br para method().
     *
     * @return string
     */
    public function metodo(): string
    {
        return $this->method();
    }

    /**
     * Compara o método HTTP atual com o informado.
     *
     * @param string $method
     * @return bool
     */
    public function isMethod(string $method): bool
    {
        return $this->method() === strtoupper($method);
    }

    /**
     * Alias em pt-br para isMethod().
     *
     * @param string $method
     * @return bool
     */
    public function eMetodo(string $method): bool
    {
        return $this->isMethod($method);
    }

    /**
     * Verifica se o método HTTP é GET.
     *
     * @return bool
     */
    public function isGet(): bool
    {
        return $this->isMethod('GET');
    }

    /**
     * Alias em pt-br para isGet().
     *
     * @return bool
     */
    public function eGet(): bool
    {
        return $this->isGet();
    }

    /**
     * Verifica se o método HTTP é POST.
     *
     * @return bool
     */
    public function isPost(): bool
    {
        return $this->isMethod('POST');
    }

    /**
     * Alias em pt-br para isPost().
     *
     * @return bool
     */
    public function ePost(): bool
    {
        return $this->isPost();
    }

    public function files(): array
    {
        return $this->files;
    }

    public function arquivos(): array
    {
        return $this->files();
    }

    public function file(string $key, mixed $default = null): mixed
    {
        return $this->files[$key] ?? $default;
    }

    public function arquivo(string $key, mixed $default = null): mixed
    {
        return $this->file($key, $default);
    }

    public function hasFile(string $key): bool
    {
        $file = $this->files[$key] ?? null;
        return $this->isFileValue($file) && $file['error'] !== UPLOAD_ERR_NO_FILE;
    }

    public function temArquivo(string $key): bool
    {
        return $this->hasFile($key);
    }

    private function isFileValue(mixed $value): bool
    {
        return is_array($value)
            && array_key_exists('name', $value)
            && array_key_exists('type', $value)
            && array_key_exists('tmp_name', $value)
            && array_key_exists('error', $value)
            && array_key_exists('size', $value);
    }

    private function isEmptyValue(mixed $value): bool
    {
        if ($this->isFileValue($value)) {
            return $value['error'] === UPLOAD_ERR_NO_FILE
                || $value['tmp_name'] === ''
                || $value['name'] === '';
        }

        return $value === null || $value === '';
    }

    private function getValidationValue(string $field): mixed
    {
        if (array_key_exists($field, $this->files)) {
            return $this->files[$field];
        }

        return $this->input($field);
    }

    public function server(): array
    {
        return $this->server;
    }

    public function servidor(): array
    {
        return $this->server();
    }

    public function serverValue(string $key, mixed $default = null): mixed
    {
        return $this->server[$key] ?? $default;
    }

    public function valorServidor(string $key, mixed $default = null): mixed
    {
        return $this->serverValue($key, $default);
    }

    public function header(string $key, mixed $default = null): mixed
    {
        $headerKey = 'HTTP_' . strtoupper(str_replace('-', '_', $key));
        return $this->server[$headerKey] ?? $this->server[$key] ?? $default;
    }

    public function cabecalho(string $key, mixed $default = null): mixed
    {
        return $this->header($key, $default);
    }

    public function json(): array
    {
        $contentType = strtolower($this->header('Content-Type', ''));
        if (str_contains($contentType, 'application/json')) {
            $data = json_decode(file_get_contents('php://input'), true);
            return is_array($data) ? $data : [];
        }

        return [];
    }

    public function jsonData(): array
    {
        return $this->json();
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function erros(): array
    {
        return $this->errors();
    }

    /**
     * Retorna apenas os campos declarados nas regras da última validação,
     * já com trim aplicado. Evita vazar campos não previstos (mass assignment).
     *
     * @return array
     */
    public function validated(): array
    {
        if (!empty($this->errors)) {
            return [];
        }

        return $this->only($this->camposValidados);
    }

    public function validados(): array
    {
        return $this->validated();
    }

    public function validate(array $rules, array $messages = []): bool
    {
        $this->errors = [];
        $this->camposValidados = array_keys($rules);

        foreach ($rules as $field => $ruleLine) {
            $value = $this->getValidationValue($field);
            $fieldRules = explode('|', $ruleLine);

            foreach ($fieldRules as $rule) {
                $rule = trim($rule);
                if ($rule === '') {
                    continue;
                }

                [$ruleName, $parameter] = array_pad(explode(':', $rule, 2), 2, null);

                if ($ruleName === 'nullable' && $this->isEmptyValue($value)) {
                    break;
                }

                if (!$this->validateRule($field, $value, $ruleName, $parameter, $messages)) {
                    break;
                }
            }
        }

        return empty($this->errors);
    }

    public function validar(array $rules, array $messages = []): bool
    {
        return $this->validate($rules, $messages);
    }

    private function validateRule(string $field, mixed $value, string $ruleName, ?string $parameter, array $messages = []): bool
    {
        $message = $this->resolveMessage($field, $ruleName, $parameter, $messages);

        if ($ruleName === 'required') {
            if ($this->isEmptyValue($value)) {
                $this->errors[$field] = $message ?? "O campo {$field} é obrigatório.";
                return false;
            }
            return true;
        }

        if ($ruleName === 'present') {
            if (!$this->has($field)) {
                $this->errors[$field] = $message ?? "O campo {$field} precisa estar presente.";
                return false;
            }
            return true;
        }

        if ($ruleName === 'required_if') {
            return $this->validateRequiredIf($field, $value, $parameter);
        }

        if ($ruleName === 'required_unless') {
            return $this->validateRequiredUnless($field, $value, $parameter);
        }

        if ($ruleName === 'required_with') {
            return $this->validateRequiredWith($field, $value, $parameter);
        }

        if ($ruleName === 'required_with_all') {
            return $this->validateRequiredWithAll($field, $value, $parameter);
        }

        if ($ruleName === 'required_without') {
            return $this->validateRequiredWithout($field, $value, $parameter);
        }

        if ($ruleName === 'required_without_all') {
            return $this->validateRequiredWithoutAll($field, $value, $parameter);
        }

        if ($ruleName === 'nullable' && $this->isEmptyValue($value)) {
            return true;
        }

        if ($this->isEmptyValue($value)) {
            return true;
        }

        switch ($ruleName) {
            case 'string':
                if (!is_string($value)) {
                    $this->errors[$field] = "O campo {$field} deve ser texto.";
                    return false;
                }
                return true;
            case 'email':
                if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $this->errors[$field] = "O campo {$field} deve conter um e-mail válido.";
                    return false;
                }
                return true;
            case 'url':
                if (!filter_var($value, FILTER_VALIDATE_URL)) {
                    $this->errors[$field] = "O campo {$field} deve conter uma URL válida.";
                    return false;
                }
                return true;
            case 'ip':
                if (!filter_var($value, FILTER_VALIDATE_IP)) {
                    $this->errors[$field] = "O campo {$field} deve conter um IP válido.";
                    return false;
                }
                return true;
            case 'ipv4':
                if (!filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                    $this->errors[$field] = "O campo {$field} deve conter um IPv4 válido.";
                    return false;
                }
                return true;
            case 'ipv6':
                if (!filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                    $this->errors[$field] = "O campo {$field} deve conter um IPv6 válido.";
                    return false;
                }
                return true;
            case 'numeric':
                if (!is_numeric($value)) {
                    $this->errors[$field] = "O campo {$field} deve ser numérico.";
                    return false;
                }
                return true;
            case 'integer':
                if (filter_var($value, FILTER_VALIDATE_INT) === false) {
                    $this->errors[$field] = "O campo {$field} deve ser um número inteiro.";
                    return false;
                }
                return true;
            case 'boolean':
                if (!in_array($value, [true, false, 0, 1, '0', '1', 'true', 'false'], true)) {
                    $this->errors[$field] = "O campo {$field} deve ser verdadeiro ou falso.";
                    return false;
                }
                return true;
            case 'array':
                if (!is_array($value)) {
                    $this->errors[$field] = "O campo {$field} deve ser um array.";
                    return false;
                }
                return true;
            case 'alpha':
                if (!preg_match('/^[\p{L}]+$/u', (string)$value)) {
                    $this->errors[$field] = "O campo {$field} deve conter apenas letras.";
                    return false;
                }
                return true;
            case 'alpha_num':
                if (!preg_match('/^[\p{L}0-9]+$/u', (string)$value)) {
                    $this->errors[$field] = "O campo {$field} deve conter apenas letras e números.";
                    return false;
                }
                return true;
            case 'alpha_dash':
                if (!preg_match('/^[\p{L}0-9_\-]+$/u', (string)$value)) {
                    $this->errors[$field] = "O campo {$field} deve conter apenas letras, números, hífen e underscore.";
                    return false;
                }
                return true;
            case 'accepted':
                if (!in_array($value, ['yes', 'on', '1', 1, true, 'true'], true)) {
                    $this->errors[$field] = "O campo {$field} deve ser aceito.";
                    return false;
                }
                return true;
            case 'declined':
                if (!in_array($value, ['no', 'off', '0', 0, false, 'false'], true)) {
                    $this->errors[$field] = "O campo {$field} deve ser recusado.";
                    return false;
                }
                return true;
            case 'min':
                return $this->validateMin($field, $value, $parameter);
            case 'max':
                return $this->validateMax($field, $value, $parameter);
            case 'between':
                return $this->validateBetween($field, $value, $parameter);
            case 'size':
                return $this->validateSize($field, $value, $parameter);
            case 'in':
                return $this->validateIn($field, $value, $parameter);
            case 'not_in':
                return $this->validateNotIn($field, $value, $parameter);
            case 'same':
                return $this->validateSame($field, $value, $parameter);
            case 'different':
                return $this->validateDifferent($field, $value, $parameter);
            case 'regex':
                return $this->validateRegex($field, $value, $parameter);
            case 'cpf':
                return $this->validateCpf($field, $value);
            case 'date':
                return $this->validateDate($field, $value);
            case 'date_format':
                return $this->validateDateFormat($field, $value, $parameter);
            case 'after':
                return $this->validateDateComparison($field, $value, $parameter, 'after');
            case 'before':
                return $this->validateDateComparison($field, $value, $parameter, 'before');
            case 'after_or_equal':
                return $this->validateDateComparison($field, $value, $parameter, 'after_or_equal');
            case 'before_or_equal':
                return $this->validateDateComparison($field, $value, $parameter, 'before_or_equal');
            case 'confirmed':
                return $this->validateConfirmed($field, $value);
            case 'file':
                return $this->validateFile($field, $value);
            case 'image':
                return $this->validateImage($field, $value);
            case 'mimes':
                return $this->validateMimes($field, $value, $parameter);
            case 'mimetypes':
                return $this->validateMimetypes($field, $value, $parameter);
            case 'unique':
                return $this->validateUnique($field, $value, $parameter);
            case 'exists':
                return $this->validateExists($field, $value, $parameter);
            default:
                return true;
        }
    }

    private function validateRequiredIf(string $field, mixed $value, ?string $parameter): bool
    {
        [$other, $expected] = array_pad(explode(',', $parameter ?? ''), 2, null);

        if ($other === null || $expected === null) {
            return true;
        }

        if ($this->input($other) === $expected && $this->isEmptyValue($value)) {
            $this->errors[$field] = "O campo {$field} é obrigatório quando {$other} for {$expected}.";
            return false;
        }

        return true;
    }

    private function validateRequiredUnless(string $field, mixed $value, ?string $parameter): bool
    {
        [$other, $expected] = array_pad(explode(',', $parameter ?? ''), 2, null);

        if ($other === null || $expected === null) {
            return true;
        }

        if ($this->input($other) !== $expected && $this->isEmptyValue($value)) {
            $this->errors[$field] = "O campo {$field} é obrigatório a menos que {$other} seja {$expected}.";
            return false;
        }

        return true;
    }

    private function validateRequiredWith(string $field, mixed $value, ?string $parameter): bool
    {
        $fields = array_filter(explode(',', $parameter ?? ''));
        foreach ($fields as $other) {
            if ($this->filled(trim($other)) && $this->isEmptyValue($value)) {
                $this->errors[$field] = "O campo {$field} é obrigatório quando {$other} estiver presente.";
                return false;
            }
        }

        return true;
    }

    private function validateRequiredWithAll(string $field, mixed $value, ?string $parameter): bool
    {
        $fields = array_filter(explode(',', $parameter ?? ''));
        $allFilled = true;

        foreach ($fields as $other) {
            if (!$this->filled(trim($other))) {
                $allFilled = false;
                break;
            }
        }

        if ($allFilled && $this->isEmptyValue($value)) {
            $this->errors[$field] = "O campo {$field} é obrigatório quando todos os campos relacionados estiverem presentes.";
            return false;
        }

        return true;
    }

    private function validateRequiredWithout(string $field, mixed $value, ?string $parameter): bool
    {
        $fields = array_filter(explode(',', $parameter ?? ''));
        foreach ($fields as $other) {
            if (!$this->filled(trim($other)) && $this->isEmptyValue($value)) {
                $this->errors[$field] = "O campo {$field} é obrigatório quando {$other} não estiver presente.";
                return false;
            }
        }

        return true;
    }

    private function validateRequiredWithoutAll(string $field, mixed $value, ?string $parameter): bool
    {
        $fields = array_filter(explode(',', $parameter ?? ''));
        $allEmpty = true;

        foreach ($fields as $other) {
            if ($this->filled(trim($other))) {
                $allEmpty = false;
                break;
            }
        }

        if ($allEmpty && $this->isEmptyValue($value)) {
            $this->errors[$field] = "O campo {$field} é obrigatório quando nenhum dos campos relacionados estiver presente.";
            return false;
        }

        return true;
    }

    private function validateMin(string $field, mixed $value, ?string $parameter): bool
    {
        $min = intval($parameter);

        if ($this->isFileValue($value)) {
            if ($value['size'] < $min * 1024) {
                $this->errors[$field] = "O campo {$field} deve ter no mínimo {$min} kilobytes.";
                return false;
            }
            return true;
        }

        if (is_array($value)) {
            if (count($value) < $min) {
                $this->errors[$field] = "O campo {$field} deve conter pelo menos {$min} itens.";
                return false;
            }
            return true;
        }

        if (mb_strlen((string)$value) < $min) {
            $this->errors[$field] = "O campo {$field} deve ter no mínimo {$min} caracteres.";
            return false;
        }

        return true;
    }

    private function validateMax(string $field, mixed $value, ?string $parameter): bool
    {
        $max = intval($parameter);

        if ($this->isFileValue($value)) {
            if ($value['size'] > $max * 1024) {
                $this->errors[$field] = "O campo {$field} deve ter no máximo {$max} kilobytes.";
                return false;
            }
            return true;
        }

        if (is_array($value)) {
            if (count($value) > $max) {
                $this->errors[$field] = "O campo {$field} deve conter no máximo {$max} itens.";
                return false;
            }
            return true;
        }

        if (mb_strlen((string)$value) > $max) {
            $this->errors[$field] = "O campo {$field} deve ter no máximo {$max} caracteres.";
            return false;
        }

        return true;
    }

    private function validateBetween(string $field, mixed $value, ?string $parameter): bool
    {
        [$min, $max] = array_map('intval', explode(',', $parameter ?? '0,0'));

        if (is_array($value)) {
            $size = count($value);
            if ($size < $min || $size > $max) {
                $this->errors[$field] = "O campo {$field} deve ter entre {$min} e {$max} itens.";
                return false;
            }
            return true;
        }

        $length = mb_strlen((string)$value);
        if ($length < $min || $length > $max) {
            $this->errors[$field] = "O campo {$field} deve ter entre {$min} e {$max} caracteres.";
            return false;
        }

        return true;
    }

    private function validateSize(string $field, mixed $value, ?string $parameter): bool
    {
        $size = intval($parameter);

        if (is_array($value)) {
            if (count($value) !== $size) {
                $this->errors[$field] = "O campo {$field} deve conter exatamente {$size} itens.";
                return false;
            }
            return true;
        }

        if (mb_strlen((string)$value) !== $size) {
            $this->errors[$field] = "O campo {$field} deve ter exatamente {$size} caracteres.";
            return false;
        }

        return true;
    }

    private function validateIn(string $field, mixed $value, ?string $parameter): bool
    {
        $options = explode(',', $parameter ?? '');
        if (!in_array($value, $options, true)) {
            $this->errors[$field] = "O campo {$field} deve ser um dos valores permitidos.";
            return false;
        }
        return true;
    }

    private function validateNotIn(string $field, mixed $value, ?string $parameter): bool
    {
        $options = explode(',', $parameter ?? '');
        if (in_array($value, $options, true)) {
            $this->errors[$field] = "O campo {$field} contém um valor não permitido.";
            return false;
        }
        return true;
    }

    private function validateSame(string $field, mixed $value, ?string $parameter): bool
    {
        if ($this->input($parameter) !== $value) {
            $this->errors[$field] = "O campo {$field} deve ser igual ao campo {$parameter}.";
            return false;
        }
        return true;
    }

    private function validateDifferent(string $field, mixed $value, ?string $parameter): bool
    {
        if ($this->input($parameter) === $value) {
            $this->errors[$field] = "O campo {$field} deve ser diferente do campo {$parameter}.";
            return false;
        }
        return true;
    }

    private function validateRegex(string $field, mixed $value, ?string $parameter): bool
    {
        if ($parameter === null || @preg_match($parameter, (string)$value) !== 1) {
            $this->errors[$field] = "O campo {$field} não corresponde ao formato esperado.";
            return false;
        }
        return true;
    }

    /**
     * Valida um CPF conferindo os dígitos verificadores pela classe Helpers.
     *
     * A mensagem de erro específica (quantidade de dígitos x dígitos inválidos)
     * vem do próprio Helpers; a chave "{$field}.cpf" em mensagens() sobrescreve
     * esse texto quando o Form Request quiser uma mensagem própria.
     *
     * Campos opcionais devem declarar 'nullable' antes desta regra, o que faz
     * o valor vazio ser ignorado.
     */
    private function validateCpf(string $field, mixed $value): bool
    {
        $erro = Helpers::erroCpf((string) $value);

        if ($erro !== null) {
            $this->errors[$field] = $erro;
            return false;
        }

        return true;
    }

    private function validateDate(string $field, mixed $value): bool
    {
        if (strtotime((string)$value) === false) {
            $this->errors[$field] = "O campo {$field} deve ser uma data válida.";
            return false;
        }
        return true;
    }

    private function validateDateFormat(string $field, mixed $value, ?string $parameter): bool
    {
        if ($parameter === null) {
            return true;
        }

        $date = DateTime::createFromFormat($parameter, (string)$value);
        if (!$date || $date->format($parameter) !== (string)$value) {
            $this->errors[$field] = "O campo {$field} deve ser uma data no formato {$parameter}.";
            return false;
        }
        return true;
    }

    private function validateDateComparison(string $field, mixed $value, ?string $parameter, string $comparison): bool
    {
        if ($parameter === null) {
            return true;
        }

        $compareValue = $this->has($parameter) ? $this->input($parameter) : $parameter;
        $dateValue = strtotime((string)$value);
        $compareDate = strtotime((string)$compareValue);

        if ($dateValue === false || $compareDate === false) {
            $this->errors[$field] = "O campo {$field} deve ser uma data válida.";
            return false;
        }

        $ok = match ($comparison) {
            'after' => $dateValue > $compareDate,
            'before' => $dateValue < $compareDate,
            'after_or_equal' => $dateValue >= $compareDate,
            'before_or_equal' => $dateValue <= $compareDate,
            default => true,
        };

        if (!$ok) {
            $this->errors[$field] = "O campo {$field} deve ser {$comparison} {$parameter}.";
            return false;
        }

        return true;
    }

    private function validateConfirmed(string $field, mixed $value): bool
    {
        $confirmation = $this->input("{$field}_confirmation");
        if ($confirmation !== $value) {
            $this->errors[$field] = "A confirmação de {$field} não confere.";
            return false;
        }
        return true;
    }

    private function resolveMessage(string $field, string $ruleName, ?string $parameter, array $messages): ?string
    {
        $fieldRuleKey = "{$field}.{$ruleName}";
        if (array_key_exists($fieldRuleKey, $messages)) {
            return $messages[$fieldRuleKey];
        }

        $fieldKey = "{$field}";
        if (array_key_exists($fieldKey, $messages)) {
            return $messages[$fieldKey];
        }

        $wildcardKey = "{$ruleName}";
        if (array_key_exists($wildcardKey, $messages)) {
            return $messages[$wildcardKey];
        }

        return null;
    }

    private function validateUnique(string $field, mixed $value, ?string $parameter): bool
    {
        if ($parameter === null) {
            return true;
        }

        [$table, $column, $except, $idColumn] = array_pad(explode(',', $parameter), 4, null);
        $column = $column ?: $field;
        $idColumn = $idColumn ?: 'id';

        try {
            $pdo = Conexao::getInstancia();
            $sql = "SELECT COUNT(*) AS total FROM `{$table}` WHERE `{$column}` = :value";
            $params = ['value' => $value];

            if ($except !== null && $except !== '') {
                $sql .= " AND `{$idColumn}` <> :except";
                $params['except'] = $except;
            }

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $total = $stmt->fetch(PDO::FETCH_OBJ)->total ?? 0;

            if ($total > 0) {
                $this->errors[$field] = "O campo {$field} deve ser único.";
                return false;
            }
        } catch (PDOException $ex) {
            $this->errors[$field] = "Erro ao validar unicidade de {$field}.";
            return false;
        }

        return true;
    }

    private function validateExists(string $field, mixed $value, ?string $parameter): bool
    {
        if ($parameter === null) {
            return true;
        }

        [$table, $column] = array_pad(explode(',', $parameter), 2, null);
        $column = $column ?: $field;

        try {
            $pdo = Conexao::getInstancia();
            $sql = "SELECT COUNT(*) AS total FROM `{$table}` WHERE `{$column}` = :value";
            $stmt = $pdo->prepare($sql);
            $stmt->execute(['value' => $value]);
            $total = $stmt->fetch(PDO::FETCH_OBJ)->total ?? 0;

            if ($total === 0) {
                $this->errors[$field] = "O valor informado para {$field} não existe.";
                return false;
            }
        } catch (PDOException $ex) {
            $this->errors[$field] = "Erro ao validar existência de {$field}.";
            return false;
        }

        return true;
    }

    private function validateFile(string $field, mixed $value): bool
    {
        if (!$this->hasFile($field)) {
            $this->errors[$field] = "O campo {$field} deve conter um arquivo válido.";
            return false;
        }

        return true;
    }

    private function validateImage(string $field, mixed $value): bool
    {
        if (!$this->hasFile($field)) {
            $this->errors[$field] = "O campo {$field} deve conter uma imagem válida.";
            return false;
        }

        $tmpName = $value['tmp_name'] ?? '';
        if ($tmpName === '' || !is_file($tmpName)) {
            $this->errors[$field] = "O campo {$field} deve conter uma imagem válida.";
            return false;
        }

        // Nunca confia no header 'type' enviado pelo cliente — sempre valida o conteúdo real
        $mimeType = @mime_content_type($tmpName);

        $mimesImagem = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
        if (!in_array($mimeType, $mimesImagem, true)) {
            $this->errors[$field] = "O campo {$field} deve ser uma imagem válida.";
            return false;
        }

        return true;
    }

    private function validateMimes(string $field, mixed $value, ?string $parameter): bool
    {
        if (!$this->hasFile($field) || $parameter === null) {
            return true;
        }

        $allowed = array_map('trim', explode(',', $parameter));
        $extension = strtolower(pathinfo($value['name'] ?? '', PATHINFO_EXTENSION));

        if ($extension === '' || !in_array($extension, $allowed, true)) {
            $this->errors[$field] = "O campo {$field} deve ser um arquivo do tipo: {$parameter}.";
            return false;
        }

        return true;
    }

    private function validateMimetypes(string $field, mixed $value, ?string $parameter): bool
    {
        if (!$this->hasFile($field) || $parameter === null) {
            return true;
        }

        $allowed = array_map('trim', explode(',', $parameter));
        $type = strtolower($value['type'] ?? '');

        if ($type === '' || !in_array($type, $allowed, true)) {
            $this->errors[$field] = "O campo {$field} deve ser um arquivo com um tipo MIME válido: {$parameter}.";
            return false;
        }

        return true;
    }

    public function __get(string $key): mixed
    {
        return $this->input($key);
    }

    public function __isset(string $key): bool
    {
        return $this->has($key);
    }
}