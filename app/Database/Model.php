<?php

namespace App\Database;

use App\Core\Mensagem;
use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use Exception;
use InvalidArgumentException;
use PDO;
use PDOException;
use ReflectionException;
use ReflectionMethod;
use RuntimeException;
use stdClass;
use Throwable;

/**
 * Classe base Active Record — API o mais próxima possível do Eloquent.
 *
 * Recursos do Laravel implementados aqui:
 *   - Scopes ................ scopeXxx() resolvidos via __call()
 *   - Estáticos ............. Model::find(), create(), query(), findOrFail()
 *   - Timestamps ............ cadastrado_em / atualizado_em automáticos
 *   - Eventos ............... saving, saved, creating, created, updating,
 *                             updated, deleting, deleted
 *   - Attribute::make() ..... mutators/accessors por método
 *   - $hidden/$visible ....... toArray() respeitando
 *   - $appends .............. atributos virtuais no toArray()
 *   - Paginador ............. paginate() retorna objeto (não array)
 *   - Trait hooks ........... boot{Trait}() chamados automaticamente
 *   - with() com callback ... restrição por closure (eager loading)
 */
abstract class Model
{
    /* ---------------------------------------------------------------------
     |  Identificação
     | -------------------------------------------------------------------- */

    protected string $tabela = '';
    protected string $chavePrimaria = 'id';

    /* ---------------------------------------------------------------------
     |  Atribuição em massa
     | -------------------------------------------------------------------- */

    protected ?array $fillable = null;
    protected array $guarded = [];

    /* ---------------------------------------------------------------------
     |  Casts
     | -------------------------------------------------------------------- */

    protected array $casts = [];
    protected string $formatoData = 'Y-m-d H:i:s';

    /* ---------------------------------------------------------------------
     |  Timestamps  [LARAVEL]
     | -------------------------------------------------------------------- */

    public bool $timestamps = true;
    public string $colunaCriadoEm = 'cadastrado_em';
    public string $colunaAtualizadoEm = 'atualizado_em';

    /* ---------------------------------------------------------------------
     |  Serialização  [LARAVEL]
     | -------------------------------------------------------------------- */

    /** @var array<int, string> */
    protected array $hidden = [];

    /** @var array<int, string> */
    protected array $visible = [];

    /** @var array<int, string> */
    protected array $appends = [];

    /* ---------------------------------------------------------------------
     |  Estado do registro
     | -------------------------------------------------------------------- */

    protected ?stdClass $dados = null;
    protected bool $existe = false;

    /** @var array<string, mixed> */
    protected array $relacionamentosCarregados = [];

    /* ---------------------------------------------------------------------
     |  Estado da consulta
     | -------------------------------------------------------------------- */

    protected ?string $query = null;
    protected string $colunas = '*';
    protected ?string $origem = null;
    protected string $termos = '';
    protected string $join = '';
    protected string $ordemQuery = '';
    protected string $limite = '';
    protected string $offset = '';

    /** @var array<int, array{booleano: string, sql: string, parametros: array}> */
    protected array $wheres = [];

    protected array $parametros = [];

    /** @var array<string, array<int, array{partes: array, callback: ?Closure}>> */
    protected array $relacionamentos = [];

    private int $contadorParametros = 0;

    protected ?string $erro = null;
    protected Mensagem $feedback;

    /**
     * Cache de Attribute::make() por campo.
     *
     * @var array<string, Attribute|false>|null
     */
    private ?array $cacheAtributos = null;

    /**
     * Traits já inicializadas (evita boot duplo).
     *
     * @var array<string, bool>
     */
    private static array $bootedTraits = [];

    /* =====================================================================
     |  CONSTRUTOR / BOOT
     | ================================================================== */

    public function __construct(?string $tabela = null)
    {
        $tabela = $tabela ?? $this->tabela;

        if ($tabela === '') {
            throw new InvalidArgumentException(
                sprintf('A tabela não foi definida para o model %s.', static::class)
            );
        }

        $this->tabela   = $tabela;
        $this->feedback = new Mensagem();

        static::bootTraits();
    }

    /**
     * Chama boot{NomeDaTrait}() e initialize{NomeDaTrait}() para cada trait.
     */
    protected static function bootTraits(): void
    {
        $classe = static::class;

        if (isset(self::$bootedTraits[$classe])) {
            return;
        }

        foreach (class_uses_recursive($classe) as $trait) {
            $boot = 'boot' . class_basename($trait);

            if (method_exists($classe, $boot)) {
                $classe::$boot();
            }

            $init = 'initialize' . class_basename($trait);

            if (method_exists($classe, $init)) {
                $classe::$init();
            }
        }

        self::$bootedTraits[$classe] = true;
    }

    /* =====================================================================
     |  ATRIBUTOS
     | ================================================================== */

    public function __set($nome, $valor)
    {
        if (is_null($this->dados)) {
            $this->dados = new stdClass();
        }

        $atributo = $this->atributoCustomizado($nome);

        if ($atributo && $atributo->hasSet()) {
            $valor = ($atributo->set)($valor, $this->dados);
        }

        $this->dados->$nome = $this->valorBruto($nome, $valor);

        return $this;
    }

    public function __get($nome)
    {
        if (array_key_exists($nome, $this->relacionamentosCarregados)) {
            return $this->relacionamentosCarregados[$nome];
        }

        if (!is_null($this->dados) && property_exists($this->dados, $nome)) {
            $valor    = $this->castAttribute($nome, $this->dados->$nome);
            $atributo = $this->atributoCustomizado($nome);

            if ($atributo && $atributo->hasGet()) {
                return ($atributo->get)($valor, $this->dados);
            }

            return $valor;
        }

        return $this->valorDaRelacao($nome);
    }

    public function __isset($nome)
    {
        if (array_key_exists($nome, $this->relacionamentosCarregados)) {
            return $this->relacionamentosCarregados[$nome] !== null;
        }

        return isset($this->dados->$nome);
    }

    public function __unset($nome)
    {
        unset($this->dados->$nome, $this->relacionamentosCarregados[$nome]);
    }

    public function dados(): ?stdClass
    {
        return $this->dados;
    }

    public function getAttribute(string $chave): mixed
    {
        if (array_key_exists($chave, $this->relacionamentosCarregados)) {
            return $this->relacionamentosCarregados[$chave];
        }

        if (is_null($this->dados) || !property_exists($this->dados, $chave)) {
            return $this->valorDaRelacao($chave);
        }

        $valor    = $this->castAttribute($chave, $this->dados->$chave);
        $atributo = $this->atributoCustomizado($chave);

        if ($atributo && $atributo->hasGet()) {
            $valor = ($atributo->get)($valor, $this->dados);
        }

        return $valor;
    }

    public function setAttribute(string $chave, mixed $valor): static
    {
        $this->__set($chave, $valor);
        return $this;
    }

    public function getAttributes(): array
    {
        return is_null($this->dados) ? [] : (array) $this->dados;
    }

    public function setRawAttributes(array $atributos, bool $existe = true): static
    {
        $this->dados  = (object) $atributos;
        $this->existe = $existe;
        return $this;
    }

    public function getRawOriginal(?string $chave = null): mixed
    {
        if (is_null($chave)) {
            return $this->getAttributes();
        }

        $bruto = (array) ($this->dados ?? new stdClass());

        return $bruto[$chave] ?? null;
    }

    public function removerAtributo(string $chave): static
    {
        if (!is_null($this->dados)) {
            unset($this->dados->{$chave});
        }

        return $this;
    }

    public function temAtributo(string $chave): bool
    {
        return !is_null($this->dados) && property_exists($this->dados, $chave);
    }

    /* =====================================================================
     |  SERIALIZAÇÃO
     | ================================================================== */

    public function toArray(): array
    {
        $itens = [];

        foreach (array_keys($this->getAttributes()) as $chave) {
            $itens[$chave] = $this->getAttribute($chave);
        }

        foreach ($this->relacionamentosCarregados as $nome => $relacionados) {
            $itens[$nome] = is_array($relacionados)
                ? array_map(fn($i) => $i instanceof self ? $i->toArray() : $i, $relacionados)
                : ($relacionados instanceof self ? $relacionados->toArray() : $relacionados);
        }

        foreach ($this->appends as $atributo) {
            if (!array_key_exists($atributo, $itens)) {
                $valor = $this->{$atributo};

                $itens[$atributo] = $valor instanceof self
                    ? $valor->toArray()
                    : (is_array($valor)
                        ? array_map(fn($i) => $i instanceof self ? $i->toArray() : $i, $valor)
                        : $valor);
            }
        }

        if (!empty($this->visible)) {
            $itens = array_intersect_key($itens, array_flip($this->visible));
        }

        if (!empty($this->hidden)) {
            $itens = array_diff_key($itens, array_flip($this->hidden));
        }

        return $itens;
    }

    public function toJson(int $opcoes = 0): string
    {
        return (string) json_encode($this->toArray(), $opcoes);
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /* =====================================================================
     |  ATRIBUIÇÃO EM MASSA
     | ================================================================== */

    public function fill(array $dados): static
    {
        foreach ($dados as $chave => $valor) {
            if (!$this->isFillable($chave)) {
                throw new MassAssignmentException(
                    sprintf(
                        'O campo [%s] não é preenchível em %s. Adicione-o em $fillable ou use forceFill().',
                        $chave,
                        static::class
                    )
                );
            }

            $this->setAttribute($chave, $valor);
        }

        return $this;
    }

    public function preencher(array $dados): static
    {
        foreach ($dados as $chave => $valor) {
            if ($this->isFillable($chave)) {
                $this->setAttribute($chave, $valor);
            }
        }

        return $this;
    }

    public function forceFill(array $dados): static
    {
        foreach ($dados as $chave => $valor) {
            $this->setAttribute($chave, $valor);
        }

        return $this;
    }

    public function isFillable(string $chave): bool
    {
        if ($chave === '') {
            return false;
        }

        if (!is_null($this->fillable)) {
            return in_array($chave, $this->fillable, true);
        }

        return !in_array('*', $this->guarded, true) && !in_array($chave, $this->guarded, true);
    }

    public function getFillable(): array
    {
        return $this->fillable ?? [];
    }

    public function getGuarded(): array
    {
        return $this->guarded;
    }

    /* =====================================================================
     |  CASTS
     | ================================================================== */

    public function casts(): array
    {
        return $this->casts;
    }

    public function getCasts(): array
    {
        return array_merge($this->casts, $this->casts());
    }

    public function hasCast(string $chave): bool
    {
        return array_key_exists($chave, $this->getCasts());
    }

    public function getCastType(string $chave): ?string
    {
        if (!$this->hasCast($chave)) {
            return null;
        }

        $cast = strtolower(trim(explode(':', (string) $this->getCasts()[$chave])[0]));

        return match ($cast) {
            ''                   => null,
            'timestamp'          => 'datetime',
            'immutable_date'     => 'date',
            'immutable_datetime' => 'datetime',
            default              => $cast,
        };
    }

    public function getCastFormat(string $chave): ?string
    {
        if (!$this->hasCast($chave)) {
            return null;
        }

        $partes = explode(':', (string) $this->getCasts()[$chave]);

        return $partes[1] ?? null;
    }

    public function isDateCastable(string $chave): bool
    {
        return in_array($this->getCastType($chave), ['date', 'datetime'], true);
    }

    public function getDateFormat(): string
    {
        return $this->formatoData;
    }

    public function castAttribute(string $chave, mixed $valor): mixed
    {
        if (is_null($valor) || !$this->hasCast($chave)) {
            return $valor;
        }

        return match ($this->getCastType($chave)) {
            'int', 'integer'              => (int) $valor,
            'real', 'float', 'double'     => (float) $valor,
            'bool', 'boolean'             => $this->paraBool($valor),
            'string'                      => (string) $valor,
            'array', 'json', 'collection' => $this->paraArray($valor),
            'object'                      => $this->paraObjeto($valor),
            'date', 'datetime'            => $this->asDateTime($valor, $this->getCastFormat($chave)),
            default                       => $valor,
        };
    }

    public function asDateTime(mixed $valor, ?string $formato = null): ?DateTimeImmutable
    {
        if (is_null($valor) || $valor === '' || $valor === '0000-00-00' || $valor === '0000-00-00 00:00:00') {
            return null;
        }

        if ($valor instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($valor);
        }

        if (is_numeric($valor)) {
            return (new DateTimeImmutable())->setTimestamp((int) $valor);
        }

        $valor = (string) $valor;

        if (!is_null($formato)) {
            $data = DateTimeImmutable::createFromFormat($formato, $valor);

            if ($data !== false) {
                return $data;
            }
        }

        try {
            return new DateTimeImmutable($valor);
        } catch (Exception) {
            return null;
        }
    }

    public function fromDateTime(mixed $valor, ?string $formato = null): ?string
    {
        if (is_null($valor)) {
            return null;
        }

        if ($valor instanceof DateTimeInterface) {
            return $valor->format($this->formatoData);
        }

        if ($valor === '') {
            return null;
        }

        $data = $this->asDateTime($valor, $formato);

        return $data ? $data->format($this->formatoData) : (string) $valor;
    }

    private function valorBruto(string $chave, mixed $valor): mixed
    {
        if ($valor instanceof DateTimeInterface) {
            return $valor->format($this->formatoData);
        }

        if ($this->isDateCastable($chave)) {
            return $this->fromDateTime($valor, $this->getCastFormat($chave));
        }

        return $valor;
    }

    private function paraBool(mixed $valor): bool
    {
        if (is_string($valor)) {
            return in_array(strtolower(trim($valor)), ['1', 'true', 't', 'yes', 'y', 'on', 'ativo', 'ativa'], true);
        }

        return (bool) $valor;
    }

    private function paraArray(mixed $valor): array
    {
        if (is_array($valor)) {
            return $valor;
        }

        if (is_null($valor) || $valor === '') {
            return [];
        }

        $decodificado = json_decode((string) $valor, true);

        return is_array($decodificado) ? $decodificado : [];
    }

    private function paraObjeto(mixed $valor): mixed
    {
        if (is_object($valor)) {
            return $valor;
        }

        if (is_null($valor) || $valor === '') {
            return null;
        }

        return json_decode((string) $valor);
    }

    /* =====================================================================
     |  ATTRIBUTE::MAKE()
     | ================================================================== */

    /**
     * Retorna a definição de Attribute para um campo, se a model filha
     * declarou um método com o nome da coluna e retorno Attribute.
     *
     * @example protected function nome(): Attribute { ... }
     */
    protected function atributoCustomizado(string $chave): ?Attribute
    {
        if ($this->cacheAtributos === null) {
            $this->cacheAtributos = [];

            foreach (get_class_methods($this) as $metodo) {
                try {
                    $reflexao = new ReflectionMethod($this, $metodo);
                } catch (ReflectionException) {
                    continue;
                }

                if ($reflexao->getNumberOfRequiredParameters() > 0) {
                    continue;
                }

                if (!$reflexao->hasReturnType()) {
                    continue;
                }

                $tipo = $reflexao->getReturnType();

                if (!$tipo instanceof \ReflectionNamedType || $tipo->getName() !== Attribute::class) {
                    continue;
                }

                $resultado = $this->{$metodo}();

                if ($resultado instanceof Attribute) {
                    $this->cacheAtributos[$metodo] = $resultado;
                }
            }
        }

        $atributo = $this->cacheAtributos[$chave] ?? null;

        return $atributo instanceof Attribute ? $atributo : null;
    }

    /* =====================================================================
     |  IDENTIFICAÇÃO
     | ================================================================== */

    public function getTable(): string
    {
        return $this->tabela;
    }

    public function getKeyName(): string
    {
        return $this->chavePrimaria;
    }

    public function getKey(): mixed
    {
        return $this->getAttribute($this->chavePrimaria);
    }

    public function existeNoBanco(): bool
    {
        return $this->existe;
    }

    public function setExiste(bool $existe = true): static
    {
        $this->existe = $existe;
        return $this;
    }

    /* =====================================================================
     |  ERROS E MENSAGENS
     | ================================================================== */

    public function erro(): ?string
    {
        return $this->erro;
    }

    public function mensagem(): Mensagem
    {
        return $this->feedback;
    }

    /* =====================================================================
     |  CONSTRUÇÃO DE CONSULTAS
     | ================================================================== */

    public function ordenar(string $ordenacao): static
    {
        $this->ordemQuery = " ORDER BY {$ordenacao}";
        return $this;
    }

    public function limite(int|string $limite): static
    {
        $this->limite = ' LIMIT ' . (int) $limite;
        return $this;
    }

    public function offset(int|string $offset): static
    {
        $this->offset = ' OFFSET ' . (int) $offset;
        return $this;
    }

    public function limit(int|string $limite): static
    {
        return $this->limite($limite);
    }

    public function buscar(?string $termos = null, ?string $parametros = null, string $colunas = '*', ?string $tabela = null): static
    {
        $this->limparConsulta();

        $this->colunas = $colunas;
        $this->origem  = $tabela ?? $this->tabela;
        $this->termos  = $termos ?? '';

        if (!is_null($parametros) && $parametros !== '') {
            parse_str($parametros, $this->parametros);
        }

        $this->query = "SELECT {$colunas} FROM {$this->origem}"
            . ($this->termos !== '' ? " WHERE {$this->termos}" : '');

        return $this;
    }

    public function limparConsulta(): static
    {
        $this->query           = null;
        $this->colunas         = '*';
        $this->origem          = null;
        $this->termos          = '';
        $this->join            = '';
        $this->ordemQuery      = '';
        $this->limite          = '';
        $this->offset          = '';
        $this->wheres          = [];
        $this->parametros      = [];
        $this->relacionamentos = [];

        return $this;
    }

    private function montarConsulta(bool $contagem = false): array
    {
        $origem  = $this->origem ?? $this->tabela;
        $colunas = $contagem ? 'COUNT(*) AS total' : $this->colunas;

        $sql = "SELECT {$colunas} FROM {$origem}";

        if ($this->join !== '') {
            $sql .= $this->join;
        }

        $parametros = $this->parametros;
        $condicoes  = [];

        if (trim($this->termos) !== '') {
            $condicoes[] = $this->termos;
        }

        foreach ($this->wheres as $indice => $where) {
            $booleano    = $indice === 0 ? '' : $where['booleano'];
            $condicoes[] = ($booleano === '' ? '' : "{$booleano} ") . $where['sql'];
            $parametros  = array_merge($parametros, $where['parametros']);
        }

        if (!empty($condicoes)) {
            $sql .= ' WHERE ' . implode(' ', $condicoes);
        }

        if (!$contagem) {
            $sql .= $this->ordemQuery . $this->limite . $this->offset;
        }

        return [$sql, $parametros];
    }

    /* =====================================================================
     |  EXECUÇÃO DE CONSULTAS
     | ================================================================== */

    public function resultado(bool $todos = false)
    {
        try {
            [$sql, $parametros] = $this->montarConsulta();

            $stmt = Conexao::getInstancia()->prepare($sql);
            $stmt->execute($parametros);

            if (!$stmt->rowCount()) {
                return null;
            }

            if ($todos) {
                $modelos = [];

                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $linha) {
                    $modelos[] = $this->hidratar($linha);
                }

                $this->carregarRelacionamentos($modelos);

                return $modelos;
            }

            $linha = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$linha) {
                return null;
            }

            $modelo = $this->hidratar($linha);
            $this->carregarRelacionamentos([$modelo]);

            return $modelo;
        } catch (PDOException $pdoEx) {
            $this->erro = $pdoEx->getMessage();
            return null;
        }
    }

    private function hidratar(array $linha): static
    {
        $modelo = new static();
        $modelo->setRawAttributes($linha);

        return $modelo;
    }

    public function queryRaw(string $sql, ?array $parametros = null, bool $todos = true)
    {
        try {
            $stmt = Conexao::getInstancia()->prepare($sql);
            $stmt->execute($parametros ?? []);

            if (!$stmt->rowCount()) {
                return null;
            }

            return $todos
                ? $stmt->fetchAll(PDO::FETCH_OBJ)
                : ($stmt->fetch(PDO::FETCH_OBJ) ?: null);
        } catch (PDOException $pdoEx) {
            $this->erro = $pdoEx->getMessage();
            return null;
        }
    }

    public function total(): int
    {
        try {
            [$sql, $parametros] = $this->montarConsulta(true);

            $stmt = Conexao::getInstancia()->prepare($sql);
            $stmt->execute($parametros);

            $linha = $stmt->fetch(PDO::FETCH_OBJ);

            return (int) ($linha->total ?? 0);
        } catch (PDOException $pdoEx) {
            $this->erro = $pdoEx->getMessage();
            return 0;
        }
    }

    /* =====================================================================
     |  ESCRITA
     | ================================================================== */

    protected function cadastrar(array $dados): ?int
    {
        try {
            $dados   = $this->prepararParaBanco($dados);
            $colunas = implode(', ', array_keys($dados));
            $valores = ':' . implode(', :', array_keys($dados));
            $query   = "INSERT INTO {$this->tabela} ({$colunas}) VALUES ({$valores})";

            $stmt = Conexao::getInstancia()->prepare($query);
            $stmt->execute($dados);

            return (int) Conexao::getInstancia()->lastInsertId();
        } catch (PDOException $pdoEx) {
            $this->erro = $pdoEx->getMessage();
            return null;
        }
    }

    protected function atualizar(array $dados, string $termos): ?int
    {
        try {
            $dados = $this->prepararParaBanco($dados);
            $set   = [];

            foreach ($dados as $chave => $valor) {
                $set[] = "{$chave} = :{$chave}";
            }

            $query = "UPDATE {$this->tabela} SET " . implode(', ', $set) . " WHERE {$termos}";

            $stmt = Conexao::getInstancia()->prepare($query);
            $stmt->execute($dados);

            return $stmt->rowCount();
        } catch (PDOException $pdoEx) {
            $this->erro = $pdoEx->getMessage();
            return null;
        }
    }

    public function apagar(string $termos)
    {
        try {
            $query = "DELETE FROM {$this->tabela} WHERE {$termos}";

            $stmt = Conexao::getInstancia()->prepare($query);
            $stmt->execute();

            return true;
        } catch (PDOException $pdoEx) {
            $this->erro = $pdoEx->getMessage();
            return null;
        }
    }

    public function deletar()
    {
        $chave = $this->chavePrimaria;
        $id    = $this->getRawOriginal($chave);

        if (is_null($id) || $id === '') {
            return false;
        }

        $this->deleting();

        $resultado = $this->apagar("{$chave} = " . $this->literalParaSql($id));

        if ($resultado) {
            $this->deleted();
        }

        return $resultado;
    }

    public function delete()
    {
        return $this->deletar();
    }

    private function prepararParaBanco(array $dados): array
    {
        $preparados = [];

        foreach ($dados as $chave => $valor) {
            if ($this->hasCast($chave)) {
                $tipo = $this->getCastType($chave);

                $preparados[$chave] = match ($tipo) {
                    'array', 'json', 'collection', 'object' => is_null($valor) ? null : json_encode($valor, JSON_UNESCAPED_UNICODE),
                    'bool', 'boolean'                        => is_null($valor) ? null : (int) (bool) $this->paraBool($valor),
                    'int', 'integer'                         => is_null($valor) ? null : (int) $valor,
                    'real', 'float', 'double'                => is_null($valor) ? null : (float) $valor,
                    'string'                                 => is_null($valor) ? null : (string) $valor,
                    default                                  => $this->valorBruto($chave, $valor),
                };

                continue;
            }

            $preparados[$chave] = (is_null($valor) || $valor instanceof DateTimeInterface)
                ? $this->valorBruto($chave, $valor)
                : filter_var($valor, FILTER_DEFAULT);
        }

        return $preparados;
    }

    private function literalParaSql(mixed $valor): string
    {
        if (is_int($valor) || is_float($valor)) {
            return (string) $valor;
        }

        if (is_bool($valor)) {
            return $valor ? '1' : '0';
        }

        return "'" . addslashes((string) $valor) . "'";
    }

    protected function armazenar(): array
    {
        return (array) $this->dados;
    }

    /* =====================================================================
     |  QUERY BUILDER
     | ================================================================== */

    public function newQuery(): static
    {
        return new static();
    }

    public static function query(): static
    {
        return new static();
    }

    public function select(string|array $colunas = '*'): static
    {
        if (is_array($colunas)) {
            $colunas = implode(', ', $colunas);
        }

        $this->colunas = $colunas === '*' ? '*' : $this->validarIdentificador($colunas, 'colunas');

        return $this;
    }

    private function selecionarColunas(string $colunas): static
    {
        $this->colunas = $colunas;
        return $this;
    }

    public function where(string|array $coluna, mixed $operador = null, mixed $valor = null): static
    {
        if (is_array($coluna)) {
            foreach ($coluna as $chave => $item) {
                $this->where((string) $chave, $item);
            }

            return $this;
        }

        $coluna = $this->validarIdentificador($coluna, 'coluna');

        if (func_num_args() === 2) {
            $valor    = $operador;
            $operador = '=';
        }

        if ($valor === null) {
            return $this->whereNull($coluna);
        }

        $operador = strtoupper(trim((string) $operador));

        if (!in_array($operador, $this->operadoresPermitidos(), true)) {
            throw new InvalidArgumentException("Operador SQL inválido: {$operador}");
        }

        $parametro      = $this->novoParametro();
        $this->wheres[] = [
            'booleano'   => 'AND',
            'sql'        => "{$coluna} {$operador} :{$parametro}",
            'parametros' => [$parametro => $valor],
        ];

        return $this;
    }

    public function orWhere(string|array $coluna, mixed $operador = null, mixed $valor = null): static
    {
        $quantidadeAntes = count($this->wheres);

        if (is_array($coluna)) {
            foreach ($coluna as $chave => $item) {
                $this->orWhere((string) $chave, $item);
            }

            return $this;
        }

        if (func_num_args() === 2) {
            $this->where($coluna, '=', $operador);
        } else {
            $this->where($coluna, $operador, $valor);
        }

        for ($indice = count($this->wheres) - 1; $indice >= $quantidadeAntes; $indice--) {
            $this->wheres[$indice]['booleano'] = 'OR';
        }

        return $this;
    }

    public function whereIn(string $coluna, array $valores): static
    {
        $coluna  = $this->validarIdentificador($coluna, 'coluna');
        $valores = array_values($valores);

        if (empty($valores)) {
            $this->wheres[] = ['booleano' => 'AND', 'sql' => '1 = 0', 'parametros' => []];

            return $this;
        }

        $marcadores = [];
        $parametros = [];

        foreach ($valores as $valor) {
            $parametro              = $this->novoParametro();
            $marcadores[]           = ":{$parametro}";
            $parametros[$parametro] = $valor;
        }

        $this->wheres[] = [
            'booleano'   => 'AND',
            'sql'        => "{$coluna} IN (" . implode(', ', $marcadores) . ')',
            'parametros' => $parametros,
        ];

        return $this;
    }

    public function whereNotIn(string $coluna, array $valores): static
    {
        $coluna  = $this->validarIdentificador($coluna, 'coluna');
        $valores = array_values($valores);

        if (empty($valores)) {
            $this->wheres[] = ['booleano' => 'AND', 'sql' => '1 = 1', 'parametros' => []];

            return $this;
        }

        $marcadores = [];
        $parametros = [];

        foreach ($valores as $valor) {
            $parametro              = $this->novoParametro();
            $marcadores[]           = ":{$parametro}";
            $parametros[$parametro] = $valor;
        }

        $this->wheres[] = [
            'booleano'   => 'AND',
            'sql'        => "{$coluna} NOT IN (" . implode(', ', $marcadores) . ')',
            'parametros' => $parametros,
        ];

        return $this;
    }

    public function whereNull(string $coluna): static
    {
        $this->wheres[] = [
            'booleano'   => 'AND',
            'sql'        => $this->validarIdentificador($coluna, 'coluna') . ' IS NULL',
            'parametros' => [],
        ];

        return $this;
    }

    public function whereNotNull(string $coluna): static
    {
        $this->wheres[] = [
            'booleano'   => 'AND',
            'sql'        => $this->validarIdentificador($coluna, 'coluna') . ' IS NOT NULL',
            'parametros' => [],
        ];

        return $this;
    }

    public function whereBetween(string $coluna, mixed $inicio, mixed $fim = null): static
    {
        if (is_array($inicio)) {
            $valores = array_values($inicio);
            $inicio  = $valores[0] ?? null;
            $fim     = $valores[1] ?? null;
        }

        $coluna    = $this->validarIdentificador($coluna, 'coluna');
        $parametro = $this->novoParametro();
        $outro     = $this->novoParametro();

        $this->wheres[] = [
            'booleano'   => 'AND',
            'sql'        => "{$coluna} BETWEEN :{$parametro} AND :{$outro}",
            'parametros' => [$parametro => $inicio, $outro => $fim],
        ];

        return $this;
    }

    public function whereLike(string $coluna, string $valor): static
    {
        return $this->where($coluna, 'LIKE', $valor);
    }

    public function whereRaw(string $sql, array $parametros = [], string $booleano = 'AND'): static
    {
        $this->wheres[] = [
            'booleano'   => strtoupper($booleano) === 'OR' ? 'OR' : 'AND',
            'sql'        => trim($sql),
            'parametros' => $parametros,
        ];

        return $this;
    }

    public function orWhereRaw(string $sql, array $parametros = []): static
    {
        return $this->whereRaw($sql, $parametros, 'OR');
    }

    public function orderBy(string $coluna, string $direcao = 'ASC'): static
    {
        $coluna    = $this->validarIdentificador($coluna, 'coluna');
        $pedaco    = "{$coluna} " . $this->validarDirecao($direcao);
        $separador = $this->ordemQuery === '' ? ' ORDER BY ' : ', ';

        $this->ordemQuery .= $separador . $pedaco;

        return $this;
    }

    public function join(string $tipo, string $tabela, string $condicao): static
    {
        $tipo = strtoupper(trim($tipo));

        if (!in_array($tipo, ['INNER', 'LEFT', 'RIGHT'], true)) {
            $tipo = 'INNER';
        }

        $this->join .= " {$tipo} JOIN {$tabela} ON {$condicao} ";
        return $this;
    }

    public function innerJoin(string $tabela, string $condicao): static
    {
        return $this->join('INNER', $tabela, $condicao);
    }

    public function leftJoin(string $tabela, string $condicao): static
    {
        return $this->join('LEFT', $tabela, $condicao);
    }

    public function rightJoin(string $tabela, string $condicao): static
    {
        return $this->join('RIGHT', $tabela, $condicao);
    }

    /* =====================================================================
     |  LEITURA
     | ================================================================== */

    public function get(): array
    {
        return $this->resultado(true) ?? [];
    }

    public function first(): ?static
    {
        $resultado = $this->resultado();

        return $resultado instanceof static ? $resultado : null;
    }

    public function find(int|string $id): ?static
    {
        return $this->where($this->chavePrimaria, $id)->first();
    }

    public function findMany(array $ids): array
    {
        return $this->whereIn($this->chavePrimaria, $ids)->get();
    }

    public static function all(): array
    {
        return (new static())->get();
    }

    public static function findOrFail(int|string $id): static
    {
        $modelo = (new static())->find($id);

        if (!$modelo) {
            throw new RuntimeException(
                sprintf('%s com chave [%s] não encontrado.', static::class, $id)
            );
        }

        return $modelo;
    }

    public static function firstOrFail(array $where = []): static
    {
        $query = (new static())->newQuery();

        if (!empty($where)) {
            $query->where($where);
        }

        $modelo = $query->first();

        if (!$modelo) {
            throw new RuntimeException('Registro não encontrado em ' . static::class);
        }

        return $modelo;
    }

    public function buscarPorId(int $id)
    {
        return $this->find($id);
    }

    public function count(): int
    {
        return $this->total();
    }

    public function existe(): bool
    {
        return $this->total() > 0;
    }

    public function pluck(string $coluna): array
    {
        $coluna = $this->validarIdentificador($coluna, 'coluna');

        return array_map(
            fn($modelo) => $modelo->getAttribute($coluna),
            $this->get()
        );
    }

    public function paginate(int $porPagina = 15, ?int $pagina = null): Paginador
    {
        $porPagina = $porPagina > 0 ? $porPagina : 15;
        $pagina    = max(1, $pagina ?? 1);
        $total     = $this->total();

        $dados = $this
            ->limite($porPagina)
            ->offset(($pagina - 1) * $porPagina)
            ->get();

        return new Paginador($dados, $total, $porPagina, $pagina);
    }

    /* =====================================================================
     |  GRAVAÇÃO
     | ================================================================== */

    public static function criar(array $dados): static
    {
        $modelo = new static();
        $modelo->fill($dados);

        if (!$modelo->salvar()) {
            throw new RuntimeException(
                sprintf('Não foi possível criar o registro em %s: %s', static::class, (string) $modelo->erro())
            );
        }

        return $modelo;
    }

    public static function create(array $dados): static
    {
        return static::criar($dados);
    }

    public static function firstOrCreate(array $busca, array $valores = []): static
    {
        $modelo = (new static())->newQuery()->where($busca)->first();

        if ($modelo instanceof static) {
            return $modelo;
        }

        $modelo = new static();
        $modelo->fill(array_merge($busca, $valores));
        $modelo->salvar();

        return $modelo;
    }

    public static function updateOrCreate(array $busca, array $valores = []): static
    {
        $modelo = (new static())->newQuery()->where($busca)->first();

        if (!$modelo instanceof static) {
            $modelo = new static();
            $modelo->fill(array_merge($busca, $valores));
            $modelo->salvar();

            return $modelo;
        }

        $modelo->fill($valores);
        $modelo->salvar();

        return $modelo;
    }

    /* =====================================================================
     |  EVENTOS DE CICLO DE VIDA
     | ================================================================== */

    protected function saving(): void {}
    protected function saved(): void {}
    protected function creating(): void {}
    protected function created(): void {}
    protected function updating(): void {}
    protected function updated(): void {}
    protected function deleting(): void {}
    protected function deleted(): void {}

    /* =====================================================================
     |  TIMESTAMPS
     | ================================================================== */

    protected function atualizarTimestamps(bool $criando): void
    {
        if (!$this->timestamps) {
            return;
        }

        $agora = date($this->formatoData);

        if ($criando && !$this->temAtributo($this->colunaCriadoEm)) {
            $this->{$this->colunaCriadoEm} = $agora;
        }

        if ($this->colunaAtualizadoEm !== '') {
            $this->{$this->colunaAtualizadoEm} = $agora;
        }
    }

    /* =====================================================================
     |  PERSISTÊNCIA
     | ================================================================== */

    public function salvar(): bool
    {
        $this->saving();

        $chave   = $this->chavePrimaria;
        $id      = $this->getRawOriginal($chave);
        $criando = !$this->existe && (is_null($id) || $id === '');

        $criando ? $this->creating() : $this->updating();

        $this->atualizarTimestamps($criando);

        if ($criando) {
            $novoId = $this->cadastrar($this->armazenar());

            if ($this->erro || !$novoId) {
                $this->feedback->erro('Erro ao tentar cadastrar os dados informados.');
                return false;
            }

            $id           = $novoId;
            $this->existe = true;
            $this->__set($chave, $novoId);
        } else {
            $this->atualizar($this->armazenar(), "{$chave} = " . $this->literalParaSql($id));

            if ($this->erro) {
                $this->feedback->erro('Erro ao tentar atualizar os dados informados.');
                return false;
            }

            $this->existe = true;
        }

        $registro = $this->buscar("{$chave} = " . $this->literalParaSql($id))->resultado();

        if ($registro instanceof self) {
            $this->dados  = $registro->dados();
            $this->existe = true;
        }

        $criando ? $this->created() : $this->updated();
        $this->saved();

        return true;
    }

    public function save(): bool
    {
        return $this->salvar();
    }

    public function refresh(): static
    {
        $id = $this->getRawOriginal($this->chavePrimaria);

        if (is_null($id) || $id === '') {
            return $this;
        }

        $registro = $this->buscar("{$this->chavePrimaria} = " . $this->literalParaSql($id))->resultado();

        if ($registro instanceof self) {
            $this->dados  = $registro->dados();
            $this->existe = true;
        }

        return $this;
    }

    protected function slug(): void
    {
        if (!$this->temAtributo('slug')) {
            return;
        }

        $baseSlug = (string) $this->slug;
        $sufixo   = 1;

        while ($this->existeOutroRegistroComSlug((string) $this->slug)) {
            $this->slug = "{$baseSlug}-{$sufixo}";
            $sufixo++;
        }
    }

    private function existeOutroRegistroComSlug(string $slug): bool
    {
        $id = (int) $this->getRawOriginal($this->chavePrimaria);

        return $this->newQuery()
            ->where('slug', $slug)
            ->where($this->chavePrimaria, '!=', $id)
            ->existe();
    }

    public function salvarVisitas(): void
    {
        $this->visitas          = ($this->getAttribute('visitas') ?? 0) + 1;
        $this->ultima_visita_em = date($this->formatoData);
        $this->salvar();
    }

    /* =====================================================================
     |  RELAÇÕES
     | ================================================================== */

    public function hasOne(string $classe, string $chaveEstrangeira, ?string $chaveLocal = null): Relacao
    {
        return new Relacao(
            modelo: $this,
            tipo: Relacao::HAS_ONE,
            classe: $classe,
            chaveEstrangeira: $chaveEstrangeira,
            chaveLocal: $chaveLocal ?? $this->chavePrimaria
        );
    }

    public function hasMany(string $classe, string $chaveEstrangeira, ?string $chaveLocal = null): Relacao
    {
        return new Relacao(
            modelo: $this,
            tipo: Relacao::HAS_MANY,
            classe: $classe,
            chaveEstrangeira: $chaveEstrangeira,
            chaveLocal: $chaveLocal ?? $this->chavePrimaria
        );
    }

    public function belongsTo(string $classe, string $chaveEstrangeira, ?string $chaveRelacionada = null): Relacao
    {
        return new Relacao(
            modelo: $this,
            tipo: Relacao::BELONGS_TO,
            classe: $classe,
            chaveEstrangeira: $chaveEstrangeira,
            chaveLocal: $chaveEstrangeira,
            chaveRelacionada: $chaveRelacionada
        );
    }

    public function belongsToMany(
        string $classe,
        ?string $tabelaPivo = null,
        ?string $chavePivoLocal = null,
        ?string $chavePivoRelacionada = null,
        ?string $chaveLocal = null,
        ?string $chaveRelacionada = null
    ): Relacao {
        return new Relacao(
            modelo: $this,
            tipo: Relacao::BELONGS_TO_MANY,
            classe: $classe,
            chaveLocal: $chaveLocal ?? $this->chavePrimaria,
            chaveRelacionada: $chaveRelacionada,
            tabelaPivo: $tabelaPivo,
            chavePivoLocal: $chavePivoLocal,
            chavePivoRelacionada: $chavePivoRelacionada
        );
    }

    public function resultadosDaRelacao(Relacao $relacao, ?array $chavesPai = null): array
    {
        $consulta = $this->montarConsultaDaRelacao($relacao, $chavesPai);

        return $consulta === null ? [] : $consulta->get();
    }

    public function contarRegistrosDaRelacao(Relacao $relacao, ?array $chavesPai = null): int
    {
        $consulta = $this->montarConsultaDaRelacao($relacao, $chavesPai);

        return $consulta === null ? 0 : $consulta->total();
    }

    public function pluckDaRelacao(Relacao $relacao, string $coluna): array
    {
        $consulta = $this->montarConsultaDaRelacao($relacao);

        return $consulta === null ? [] : $consulta->pluck($coluna);
    }

    private function chavesResolvidas(Relacao $relacao): array
    {
        $relacionado = new $relacao->classe();

        return [
            'pai' => $relacao->tipo === Relacao::BELONGS_TO
                ? (string) ($relacao->chaveEstrangeira ?? $this->chavePrimaria)
                : (string) ($relacao->chaveLocal ?? $this->chavePrimaria),

            'relacionada' => (string) ($relacao->chaveRelacionada ?? $relacionado->getKeyName()),

            'estrangeira' => (string) $relacao->chaveEstrangeira,

            'pivo' => (string) ($relacao->tabelaPivo ?? $this->inferirTabelaPivo($relacao->classe)),

            'pivoLocal'       => (string) ($relacao->chavePivoLocal ?? $this->inferirChavePivo(static::class, true)),
            'pivoRelacionada' => (string) ($relacao->chavePivoRelacionada ?? $this->inferirChavePivo($relacao->classe)),
        ];
    }

    private function montarConsultaDaRelacao(Relacao $relacao, ?array $chavesPai = null)
    {
        $relacionado = new $relacao->classe();
        $relacionado->limparConsulta();

        $chaves = $this->chavesResolvidas($relacao);

        $chavesPai = $chavesPai ?? [$this->getAttribute($chaves['pai'])];
        $chavesPai = array_values(array_unique(array_filter(
            $chavesPai,
            static fn($valor) => !is_null($valor) && $valor !== ''
        )));

        if (empty($chavesPai)) {
            return null;
        }

        $tabelaRelacionada = $relacionado->getTable();

        if ($relacao->tipo === Relacao::BELONGS_TO_MANY) {
            $tabelaPivo = $chaves['pivo'];
            $colunas    = "{$tabelaRelacionada}.*, "
                . "{$tabelaPivo}.{$chaves['pivoLocal']} AS " . $this->aliasPivo($chaves['pivoLocal']) . ', '
                . "{$tabelaPivo}.{$chaves['pivoRelacionada']} AS " . $this->aliasPivo($chaves['pivoRelacionada']);

            $relacionado
                ->selecionarColunas($colunas)
                ->join(
                    'INNER',
                    $tabelaPivo,
                    "{$tabelaRelacionada}.{$chaves['relacionada']} = {$tabelaPivo}.{$chaves['pivoRelacionada']}"
                )
                ->whereIn("{$tabelaPivo}.{$chaves['pivoLocal']}", $chavesPai);

            return $relacionado;
        }

        if ($relacao->tipo === Relacao::BELONGS_TO) {
            $relacionado->whereIn($chaves['relacionada'], $chavesPai);

            return $relacionado;
        }

        $relacionado->whereIn($chaves['estrangeira'], $chavesPai);

        return $relacionado;
    }

    private function aliasPivo(string $chave): string
    {
        return '__pivot_' . $chave;
    }

    public function semAtributosDeVinculo(Relacao $relacao, array $modelos): array
    {
        if ($relacao->tipo !== Relacao::BELONGS_TO_MANY) {
            return $modelos;
        }

        $chaves = $this->chavesResolvidas($relacao);

        foreach ($modelos as $modelo) {
            if ($modelo instanceof self) {
                $modelo->removerAtributo($this->aliasPivo($chaves['pivoLocal']));
                $modelo->removerAtributo($this->aliasPivo($chaves['pivoRelacionada']));
            }
        }

        return $modelos;
    }

    public function vincularNaRelacao(Relacao $relacao, int|array $ids, array $extra = []): bool
    {
        if ($relacao->tipo !== Relacao::BELONGS_TO_MANY) {
            $this->erro = 'Vínculos exigem um relacionamento belongsToMany.';
            return false;
        }

        return $this->executarEmTransacao(function () use ($relacao, $ids, $extra): bool {
            $chaves = $this->chavesResolvidas($relacao);
            $idPai  = $this->getAttribute($chaves['pai']);

            $ids = array_values(array_unique(array_filter(
                array_map('intval', (array) $ids),
                static fn($id) => $id > 0
            )));

            if (is_null($idPai) || empty($ids)) {
                return true;
            }

            $extra   = array_diff_key($extra, array_flip([$chaves['pivoLocal'], $chaves['pivoRelacionada']]));
            $colunas = array_merge([$chaves['pivoLocal'], $chaves['pivoRelacionada']], array_keys($extra));

            $marcadores = implode(', ', array_map(static fn($coluna) => ":{$coluna}", $colunas));

            $sql = "INSERT IGNORE INTO {$chaves['pivo']} (" . implode(', ', $colunas) . ") VALUES ({$marcadores})";

            $base = [$chaves['pivoLocal'] => $idPai];

            foreach ($extra as $coluna => $valor) {
                $base[$coluna] = $valor;
            }

            foreach ($ids as $id) {
                $stmt = Conexao::getInstancia()->prepare($sql);
                $stmt->execute(array_merge($base, [$chaves['pivoRelacionada'] => $id]));
            }

            $this->esquecerRelacao($relacao);

            return true;
        });
    }

    public function sincronizarNaRelacao(Relacao $relacao, array $ids): bool
    {
        if ($relacao->tipo !== Relacao::BELONGS_TO_MANY) {
            $this->erro = 'Sincronização exige um relacionamento belongsToMany.';
            return false;
        }

        $chaves = $this->chavesResolvidas($relacao);
        $idPai  = $this->getAttribute($chaves['pai']);

        $ids = array_values(array_unique(array_filter(
            array_map('intval', $ids),
            static fn($id) => $id > 0
        )));

        if (is_null($idPai)) {
            return false;
        }

        $pdo = Conexao::getInstancia();

        return $this->executarEmTransacao(function () use ($pdo, $relacao, $chaves, $idPai, $ids): bool {
            $delete = $pdo->prepare("DELETE FROM {$chaves['pivo']} WHERE {$chaves['pivoLocal']} = :{$chaves['pivoLocal']}");
            $delete->execute([$chaves['pivoLocal'] => $idPai]);

            if (empty($ids)) {
                $this->esquecerRelacao($relacao);

                return true;
            }

            $marcadores = [];
            $parametros = [$chaves['pivoLocal'] => $idPai];

            foreach (array_values($ids) as $indice => $id) {
                $marcadores[]                   = "(:{$chaves['pivoLocal']}, :vinculo{$indice})";
                $parametros["vinculo{$indice}"] = $id;
            }

            $insert = $pdo->prepare(
                "INSERT IGNORE INTO {$chaves['pivo']} ({$chaves['pivoLocal']}, {$chaves['pivoRelacionada']}) "
                    . 'VALUES ' . implode(', ', $marcadores)
            );

            $insert->execute($parametros);

            $this->esquecerRelacao($relacao);

            return true;
        });
    }

    public function desvincularDaRelacao(Relacao $relacao, ?array $ids = null): bool
    {
        if ($relacao->tipo !== Relacao::BELONGS_TO_MANY) {
            $this->erro = 'Desvinculação exige um relacionamento belongsToMany.';
            return false;
        }

        $chaves = $this->chavesResolvidas($relacao);
        $idPai  = $this->getAttribute($chaves['pai']);

        if (is_null($idPai)) {
            return false;
        }

        $ids = is_null($ids)
            ? []
            : array_values(array_filter(array_map('intval', $ids), static fn($id) => $id > 0));

        $sql    = "DELETE FROM {$chaves['pivo']} WHERE {$chaves['pivoLocal']} = :{$chaves['pivoLocal']}";
        $params = [$chaves['pivoLocal'] => $idPai];

        if (!empty($ids)) {
            $marcadores = [];

            foreach ($ids as $indice => $id) {
                $marcadores[]          = ":id{$indice}";
                $params["id{$indice}"] = $id;
            }

            $sql .= " AND {$chaves['pivoRelacionada']} IN (" . implode(', ', $marcadores) . ')';
        }

        try {
            $stmt = Conexao::getInstancia()->prepare($sql);
            $stmt->execute($params);

            $this->esquecerRelacao($relacao);

            return true;
        } catch (PDOException $pdoEx) {
            $this->erro = $pdoEx->getMessage();
            return false;
        }
    }

    private function nomeDaRelacao(Relacao $relacao): ?string
    {
        foreach (get_class_methods($this) as $metodo) {
            try {
                $reflexao = new ReflectionMethod($this, $metodo);
            } catch (ReflectionException) {
                continue;
            }

            if (!$reflexao->isPublic() || $reflexao->isStatic() || $reflexao->getNumberOfRequiredParameters() > 0) {
                continue;
            }

            if (!$reflexao->hasReturnType()) {
                continue;
            }

            $tipo = $reflexao->getReturnType();

            if (!$tipo instanceof \ReflectionNamedType || $tipo->getName() !== Relacao::class) {
                continue;
            }

            $resultado = $this->{$metodo}();

            if (!$resultado instanceof Relacao) {
                continue;
            }

            if (
                $resultado->tipo === $relacao->tipo
                && $resultado->classe === $relacao->classe
                && $resultado->chaveEstrangeira === $relacao->chaveEstrangeira
                && $resultado->chaveLocal === $relacao->chaveLocal
                && $resultado->chaveRelacionada === $relacao->chaveRelacionada
                && $resultado->tabelaPivo === $relacao->tabelaPivo
                && $resultado->chavePivoLocal === $relacao->chavePivoLocal
                && $resultado->chavePivoRelacionada === $relacao->chavePivoRelacionada
            ) {
                return $metodo;
            }
        }

        return null;
    }

    private function esquecerRelacao(Relacao $relacao): void
    {
        $nome = $this->nomeDaRelacao($relacao);

        if (!is_null($nome)) {
            $this->unsetRelation($nome);
        }
    }

    private function executarEmTransacao(callable $operacao): bool
    {
        $pdo         = Conexao::getInstancia();
        $emTransacao = $pdo->inTransaction();

        if (!$emTransacao) {
            $pdo->beginTransaction();
        }

        try {
            $resultado = $operacao();

            if (!$emTransacao && $pdo->inTransaction()) {
                $pdo->commit();
            }

            return (bool) $resultado;
        } catch (Throwable $erro) {
            if (!$emTransacao && $pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $this->erro = $erro->getMessage();

            return false;
        }
    }

    /* =====================================================================
     |  WITH / EAGER LOADING
     | ================================================================== */

    public function with(string|array $relacoes): static
    {
        $this->relacionamentos = array_merge_recursive(
            $this->relacionamentos,
            $this->normalizarRelacoes((array) $relacoes)
        );

        return $this;
    }

    public function load(string|array $relacoes): static
    {
        $this->with($relacoes);
        $this->carregarRelacionamentos([$this]);

        return $this;
    }

    public function relationLoaded(string $nome): bool
    {
        return array_key_exists($nome, $this->relacionamentosCarregados);
    }

    public function setRelation(string $nome, mixed $valor): static
    {
        $this->relacionamentosCarregados[$nome] = $valor;
        return $this;
    }

    public function getRelation(string $nome): mixed
    {
        return $this->relacionamentosCarregados[$nome] ?? null;
    }

    public function unsetRelation(string $nome): static
    {
        unset($this->relacionamentosCarregados[$nome]);

        return $this;
    }

    /**
     * @return array<string, array<int, array{partes: array, callback: ?Closure}>>
     */
    private function normalizarRelacoes(array $relacoes): array
    {
        $normalizadas = [];

        foreach ($relacoes as $chave => $valor) {
            if (is_int($chave) && is_string($valor)) {
                $normalizadas[$valor][] = ['partes' => [], 'callback' => null];
                continue;
            }

            if (is_int($chave) && is_array($valor)) {
                foreach ($valor as $item) {
                    if (is_string($item)) {
                        $partes = explode('.', $item);

                        $normalizadas[array_shift($partes)][] = [
                            'partes'   => $partes,
                            'callback' => null,
                        ];
                    }
                }
                continue;
            }

            if (is_string($chave) && $valor instanceof Closure) {
                $normalizadas[$chave][] = ['partes' => [], 'callback' => $valor];
                continue;
            }

            if (is_string($chave) && is_string($valor)) {
                $partes   = explode('.', $valor);
                $primeira = array_shift($partes);

                $normalizadas[$chave][] = [
                    'partes'   => $partes,
                    'callback' => null,
                ];

                if ($primeira !== '') {
                    $normalizadas[$chave][count($normalizadas[$chave]) - 1]['partes'][] = $primeira;
                }
                continue;
            }

            if (is_string($chave) && is_array($valor)) {
                foreach ($valor as $sub) {
                    if (is_string($sub)) {
                        $partes = explode('.', $sub);
                        $normalizadas[$chave][] = ['partes' => $partes, 'callback' => null];
                    } elseif ($sub instanceof Closure) {
                        $normalizadas[$chave][] = ['partes' => [], 'callback' => $sub];
                    }
                }
                continue;
            }
        }

        return $normalizadas;
    }

    private function carregarRelacionamentos(array $modelos): void
    {
        if (empty($this->relacionamentos) || empty($modelos)) {
            return;
        }

        foreach ($this->relacionamentos as $nome => $entradas) {
            $callback = $this->extrairCallback($entradas);

            $this->carregarRelacaoEmLote($nome, $modelos, $callback);

            $filhos = $this->coletarFilhos($modelos, $nome);

            if (empty($filhos)) {
                continue;
            }

            foreach ($entradas as $entrada) {
                if (!empty($entrada['partes'])) {
                    $this->carregarRelacionamentosEm(
                        $filhos,
                        $this->normalizarRelacoes([implode('.', $entrada['partes'])])
                    );
                }
            }
        }
    }

    private function carregarRelacionamentosEm(array $modelos, array $relacionamentos): void
    {
        if (empty($modelos) || empty($relacionamentos)) {
            return;
        }

        foreach ($relacionamentos as $nome => $entradas) {
            $callback = $this->extrairCallback($entradas);

            $this->carregarRelacaoEmLote($nome, $modelos, $callback);

            $filhos = $this->coletarFilhos($modelos, $nome);

            if (empty($filhos)) {
                continue;
            }

            foreach ($entradas as $entrada) {
                if (!empty($entrada['partes'])) {
                    $this->carregarRelacionamentosEm(
                        $filhos,
                        $this->normalizarRelacoes([implode('.', $entrada['partes'])])
                    );
                }
            }
        }
    }

    /**
     * @param array<int, array{partes: array, callback: ?Closure}> $entradas
     */
    private function extrairCallback(array $entradas): ?Closure
    {
        foreach ($entradas as $entrada) {
            if (!empty($entrada['callback'])) {
                return $entrada['callback'];
            }
        }

        return null;
    }

    /**
     * @return array<int, Model>
     */
    private function coletarFilhos(array $modelos, string $nome): array
    {
        $filhos = [];

        foreach ($modelos as $modelo) {
            $relacionados = $modelo->getRelation($nome);

            if ($relacionados instanceof self) {
                $filhos[] = $relacionados;
            } elseif (is_array($relacionados)) {
                foreach ($relacionados as $relacionado) {
                    if ($relacionado instanceof self) {
                        $filhos[] = $relacionado;
                    }
                }
            }
        }

        return $filhos;
    }

    private function carregarRelacaoEmLote(string $nome, array $modelos, ?Closure $callback = null): void
    {
        if (empty($modelos)) {
            return;
        }

        $relacao = $this->resolverRelacao($modelos[0], $nome);

        if (!$relacao instanceof Relacao) {
            return;
        }

        $chaves = $this->chavesResolvidas($relacao);

        $chavesPai = [];

        foreach ($modelos as $modelo) {
            $chavesPai[] = $modelo->getAttribute($chaves['pai']);
        }

        $relacionados = $this->resultadosDaRelacaoComCallback($relacao, $chavesPai, $callback);

        $colunaVinculo = match ($relacao->tipo) {
            Relacao::BELONGS_TO_MANY => $this->aliasPivo($chaves['pivoLocal']),
            Relacao::BELONGS_TO      => $chaves['relacionada'],
            default                  => $chaves['estrangeira'],
        };

        $grupos = [];

        foreach ($relacionados as $relacionado) {
            $vinculo = $relacionado instanceof self ? $relacionado->getAttribute($colunaVinculo) : null;

            if (is_null($vinculo)) {
                continue;
            }

            $grupos[(string) $vinculo][] = $relacionado;
        }

        $this->semAtributosDeVinculo($relacao, $relacionados);

        foreach ($modelos as $modelo) {
            $chave = $modelo->getAttribute($chaves['pai']);
            $grupo = is_null($chave) ? [] : ($grupos[(string) $chave] ?? []);

            if ($relacao->tipo === Relacao::BELONGS_TO) {
                $relacionado = $grupo[0] ?? null;

                $modelo->setRelation($nome, $relacionado);

                if ($relacionado instanceof self) {
                    $modelo->setAttribute($chaves['estrangeira'], $relacionado->getAttribute($chaves['relacionada']));
                }

                continue;
            }

            $modelo->setRelation($nome, $relacao->tipo === Relacao::HAS_ONE ? ($grupo[0] ?? null) : $grupo);
        }
    }

    private function resultadosDaRelacaoComCallback(Relacao $relacao, ?array $chavesPai, ?Closure $callback): array
    {
        $consulta = $this->montarConsultaDaRelacao($relacao, $chavesPai);

        if ($consulta === null) {
            return [];
        }

        if ($callback) {
            $callback($consulta);
        }

        return $consulta->get();
    }

    private function resolverRelacao(Model $modelo, string $nome): ?Relacao
    {
        if (!method_exists($modelo, $nome)) {
            return null;
        }

        $relacao = $modelo->{$nome}();

        return $relacao instanceof Relacao ? $relacao : null;
    }

    private function valorDaRelacao(string $nome): mixed
    {
        $relacao = $this->resolverRelacao($this, $nome);

        if (!$relacao instanceof Relacao) {
            return null;
        }

        $resultados = $this->semAtributosDeVinculo($relacao, $this->resultadosDaRelacao($relacao));

        if ($relacao->tipo === Relacao::BELONGS_TO || $relacao->tipo === Relacao::HAS_ONE) {
            $resultados = $resultados[0] ?? null;
        }

        $this->setRelation($nome, $resultados);

        return $resultados;
    }

    private function inferirTabelaPivo(string $classe): string
    {
        return $this->snake($this->nomeCurto($classe)) . 's';
    }

    private function inferirChavePivo(string $classe, bool $doDono = false): string
    {
        $base = $doDono ? static::class : $classe;

        return $this->snake($this->nomeCurto($base)) . '_id';
    }

    private function nomeCurto(string $classe): string
    {
        $posicao = strrpos($classe, '\\');
        $nome    = $posicao === false ? $classe : substr($classe, $posicao + 1);

        return preg_replace('/Model$/', '', $nome) ?? $nome;
    }

    private function snake(string $valor): string
    {
        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $valor));
    }

    /* =====================================================================
     |  LEGADO
     | ================================================================== */

    public function buscarHasMany(string $classe, string $chaveEstrangeira, string $chaveLocal = 'id'): ?array
    {
        if (is_null($this->$chaveLocal)) {
            return [];
        }

        $relacionado = new $classe;

        return $relacionado
            ->buscar("{$chaveEstrangeira} = :chave", "chave={$this->$chaveLocal}")
            ->resultado(true);
    }

    public function buscarBelongsToMany(
        string $classe,
        string $tabelaPivo,
        string $chaveLocalPivo,
        string $chaveRelacionadaPivo
    ): ?array {
        if (is_null($this->id)) {
            return [];
        }

        $relacionado = new $classe;

        $sql = "SELECT r.*
                FROM {$relacionado->tabela} AS r
                INNER JOIN {$tabelaPivo} AS p
                ON r.id = p.{$chaveRelacionadaPivo}
                WHERE p.{$chaveLocalPivo} = :id";

        return $relacionado->queryRaw($sql, ['id' => $this->id], true);
    }

    public function buscarManyToMany(
        string $classe,
        string $tabelaPivo,
        string $chaveLocalPivo,
        string $chaveRelacionadaPivo
    ): ?array {
        return $this->buscarBelongsToMany($classe, $tabelaPivo, $chaveLocalPivo, $chaveRelacionadaPivo);
    }

    /* =====================================================================
     |  SCOPES + __call
     | ================================================================== */

    public function __call(string $metodo, array $argumentos)
    {
        $scope = 'scope' . ucfirst($metodo);

        if (method_exists($this, $scope)) {
            $resultado = $this->{$scope}($this, ...$argumentos);

            return $resultado instanceof static ? $resultado : $this;
        }

        throw new \BadMethodCallException(
            sprintf('Método [%s] não existe em %s.', $metodo, static::class)
        );
    }

    public static function __callStatic(string $metodo, array $argumentos)
    {
        return (new static())->{$metodo}(...$argumentos);
    }

    /* =====================================================================
     |  INTERNOS
     | ================================================================== */

    private function operadoresPermitidos(): array
    {
        return ['=', '!=', '<>', '<', '<=', '>', '>=', 'LIKE', 'NOT LIKE'];
    }

    private function novoParametro(): string
    {
        return 'p' . (++$this->contadorParametros);
    }

    private function validarIdentificador(string $identificador, string $rotulo): string
    {
        $identificador = trim($identificador);

        if (!preg_match('/^[A-Za-z0-9_]+(\.\*|\.[A-Za-z0-9_]+)*(\s*,\s*[A-Za-z0-9_]+(\.\*|\.[A-Za-z0-9_]+)*)*$/', $identificador)) {
            throw new InvalidArgumentException("Identificador SQL inválido em {$rotulo}: {$identificador}");
        }

        return $identificador;
    }

    private function validarDirecao(string $direcao): string
    {
        $direcao = strtoupper(trim($direcao));

        if (!in_array($direcao, ['ASC', 'DESC'], true)) {
            throw new InvalidArgumentException("Direção de ordenação inválida: {$direcao}");
        }

        return $direcao;
    }
}

/* =========================================================================
 |  Helpers globais
 | ====================================================================== */

if (!function_exists('class_uses_recursive')) {
    function class_uses_recursive(string $classe): array
    {
        $traits = class_uses($classe) ?: [];

        foreach ($traits as $trait) {
            $traits += class_uses_recursive($trait);
        }

        return $traits;
    }
}

if (!function_exists('class_basename')) {
    function class_basename(string $classe): string
    {
        $posicao = strrpos($classe, '\\');

        return $posicao === false ? $classe : substr($classe, $posicao + 1);
    }
}
