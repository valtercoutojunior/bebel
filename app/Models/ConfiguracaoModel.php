<?php

namespace App\Models;

use App\Database\Model;

/**
 * Model da tabela de configurações.
 *
 * Cada linha é uma configuração `chave`/`valor` agrupada por `grupo`.
 * O grupo `rodape` guarda todo o conteúdo do rodapé do site, o grupo
 * `geral` os dados do blog e o grupo `contato` os dados exibidos na
 * página de contato.
 *
 * Os valores ficam em cache durante a requisição para não repetir
 * consultas a cada acesso.
 */
class ConfiguracaoModel extends Model
{
    /**
     * Tabela utilizada pelo model.
     */
    protected string $tabela = 'configuracoes';

    /**
     * Chave primária da tabela.
     */
    protected string $chavePrimaria = 'id';

    /**
     * Campos que podem ser preenchidos em massa (atribuição em massa).
     */
    protected ?array $fillable = [
        'grupo',
        'chave',
        'valor',
        'tipo',
        'descricao',
        'autoload',
    ];

    /**
     * Cache das configurações carregadas na requisição.
     *
     * @var array<string, mixed>|null
     */
    private static ?array $cache = null;

    /**
     * Grupos de configurações reconhecidos, com rótulo e descrição.
     *
     * @var array<string, array{rotulo: string, descricao: string}>
     */
    public const GRUPOS = [
        'geral' => [
            'rotulo'     => 'Geral',
            'descricao'  => 'Nome, descrição e dados principais do blog.',
        ],
        'rodape' => [
            'rotulo'     => 'Rodapé',
            'descricao'  => 'Todo o conteúdo exibido no rodapé do site.',
        ],
        'contato' => [
            'rotulo'     => 'Contato',
            'descricao'  => 'Dados exibidos na página de contato do site.',
        ],
        'sistema' => [
            'rotulo'     => 'Sistema',
            'descricao'  => 'Comportamento do sistema (paginação, cadastros, moderação).',
        ],
        'seo' => [
            'rotulo'     => 'SEO',
            'descricao'  => 'Metatags e palavras-chave padrão do site.',
        ],
    ];

    /* ---------------------------------------------------------------------
     |  Casts
     | -------------------------------------------------------------------- */

    /**
     * Conversão automática dos tipos das colunas.
     *
     * @return array<string, string>
     */
    public function casts(): array
    {
        return [
            'id'       => 'int',
            'autoload' => 'int',
        ];
    }

    /* ---------------------------------------------------------------------
     |  Consultas
     | -------------------------------------------------------------------- */

    /**
     * Retorna todas as configurações de um grupo.
     */
    public function buscarPorGrupo(string $grupo): array
    {
        return $this->newQuery()
            ->where('grupo', $grupo)
            ->orderBy('id', 'ASC')
            ->get();
    }

    /**
     * Retorna todos os grupos existentes, com a contagem de configurações.
     *
     * @return array<int, object>
     */
    public function buscarGrupos(): array
    {
        $sql = "SELECT grupo, COUNT(*) AS total
                FROM configuracoes
                WHERE grupo IS NOT NULL AND grupo <> ''
                GROUP BY grupo
                ORDER BY FIELD(grupo, 'geral', 'rodape', 'contato', 'sistema', 'seo'), grupo";

        return $this->queryRaw($sql, [], true) ?? [];
    }

    /**
     * Busca uma configuração pela chave.
     */
    public function buscarPorChave(string $chave): ?ConfiguracaoModel
    {
        return $this->newQuery()->where('chave', $chave)->first();
    }

    /**
     * Retorna o valor de uma configuração convertendo conforme o tipo.
     */
    public function valor(string $chave, mixed $padrao = null): mixed
    {
        $configuracao = $this->buscarPorChave($chave);

        if (!$configuracao) {
            return $padrao;
        }

        return $this->converter((string) $configuracao->valor, (string) ($configuracao->tipo ?? 'text'), $padrao);
    }

    /**
     * Retorna um grupo inteiro de configurações no formato chave => valor.
     *
     * @return array<string, mixed>
     */
    public function grupo(string $grupo): array
    {
        $valores = [];

        foreach ($this->buscarPorGrupo($grupo) as $configuracao) {
            $valores[(string) $configuracao->chave] = $this->converter(
                (string) $configuracao->valor,
                (string) ($configuracao->tipo ?? 'text'),
                null
            );
        }

        return $valores;
    }

    /**
     * Retorna todas as configurações com `autoload` ativo como chave => valor.
     *
     * O resultado fica em cache durante a requisição.
     *
     * @return array<string, mixed>
     */
    public static function todas(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $model   = new self();
        $config  = [];
        $sql     = "SELECT chave, valor, tipo FROM configuracoes WHERE autoload = 1";

        foreach (($model->queryRaw($sql, [], true) ?? []) as $linha) {
            $config[(string) $linha->chave] = $model->converter(
                (string) $linha->valor,
                (string) ($linha->tipo ?? 'text'),
                null
            );
        }

        return self::$cache = $config;
    }

    /**
     * Obtém uma configuração usando o cache da requisição.
     */
    public static function obter(string $chave, mixed $padrao = null): mixed
    {
        $todas = self::todas();

        return $todas[$chave] ?? $padrao;
    }

    /**
     * Limpa o cache das configurações (usar após salvar/excluir).
     */
    public static function limparCache(): void
    {
        self::$cache = null;
    }

    /**
     * Converte o valor bruto do banco conforme o tipo da configuração.
     */
    public function converter(?string $valor, string $tipo = 'text', mixed $padrao = null): mixed
    {
        if ($valor === null || $valor === '') {
            return $padrao;
        }

        return match ($tipo) {
            'boolean', 'bool' => in_array(strtolower($valor), ['1', 'true', 'sim', 'on', 'yes'], true),
            'number', 'int', 'integer' => is_numeric($valor) ? (int) $valor : $padrao,
            'float', 'double'          => is_numeric($valor) ? (float) $valor : $padrao,
            'json', 'array'            => json_decode($valor, true) ?? $padrao,
            default                    => $valor,
        };
    }

    /* ---------------------------------------------------------------------
     |  Escrita
     | -------------------------------------------------------------------- */

    /**
     * Cria uma configuração que ainda não existe.
     *
     * @return bool
     */
    public function criarSeNaoExistir(string $grupo, string $chave, ?string $valor, string $tipo = 'text', ?string $descricao = null): bool
    {
        if ($this->buscarPorChave($chave)) {
            return false;
        }

        $configuracao = $this->fill([
            'grupo'     => $grupo,
            'chave'     => $chave,
            'valor'     => $valor,
            'tipo'      => $tipo,
            'descricao' => $descricao,
            'autoload'  => 1,
        ]);

        $salvo = $configuracao->salvar();

        self::limparCache();

        return $salvo;
    }

    /**
     * Atualiza o valor de uma configuração existente.
     *
     * @return bool
     */
    public function salvarValor(string $chave, ?string $valor): bool
    {
        $configuracao = $this->buscarPorChave($chave);

        if (!$configuracao) {
            return false;
        }

        $configuracao->valor = $valor;
        $salvo = $configuracao->salvar();

        self::limparCache();

        return $salvo;
    }
}
