<?php

namespace App\Models;

use App\Core\Helpers;
use App\Database\Model;
use App\Database\Relacao;
use App\Database\Traits\NormalizaTexto;

/**
 * Model da tabela de usuarios.
 *
 * Padrão Laravel: relações retornam Relacao, buscas são scopes,
 * normalização no saving(), cache por instância (não estático).
 */
class UsuarioModel extends Model
{
    use NormalizaTexto;

    protected string $tabela = 'usuarios';
    protected string $chavePrimaria = 'id';

    protected ?array $fillable = [
        'nome',
        'email',
        'telefone',
        'cpf',
        'celular',
        'biografia',
        'cep',
        'endereco',
        'numero',
        'bairro',
        'cidade',
        'uf',
        'complemento',
        'observacao',
        'senha',
        'data_nascimento',
        'genero',
        'status',
        'avatar',
        'token_validacao',
        'email_verificado_em',
        'precisa_trocar_senha',
        'token_recuperacao',
        'token_recuperacao_expira_em',
        'ultimo_login',
        'deletado_em',
    ];

    /** @var array<int, NivelAcessoModel>|null */
    private ?array $niveisMemoizados = null;

    /** @var array<string, object>|null */
    private ?array $permissoesMemoizadas = null;

    public function casts(): array
    {
        return [
            'id'                          => 'int',
            'data_nascimento'             => 'date',
            'email_verificado_em'         => 'datetime',
            'precisa_trocar_senha'        => 'bool',
            'token_recuperacao_expira_em' => 'datetime',
            'ultimo_login'                => 'datetime',
            'cadastrado_em'               => 'datetime',
            'atualizado_em'               => 'datetime',
            'deletado_em'                 => 'datetime',
        ];
    }

    /* =====================================================================
     |  RELAÇÕES  [padrão Laravel: retornam Relacao]
     | ================================================================== */

    public function niveis(): Relacao
    {
        return $this->belongsToMany(
            NivelAcessoModel::class,
            'usuario_niveis',
            'usuario_id',
            'nivel_id'
        );
    }

    public function posts(): Relacao
    {
        return $this->hasMany(PostModel::class, 'usuario_id');
    }

    /* =====================================================================
     |  CICLO DE VIDA
     | ================================================================== */

    protected function saving(): void
    {
        $this->trimTexto('nome', 'email', 'telefone', 'cpf', 'celular', 'cep', 'uf');
        $this->vazioVirouNull('telefone', 'cpf', 'celular', 'biografia', 'complemento', 'observacao');

        if (!empty($this->email)) {
            $this->email = mb_strtolower((string) $this->email);
        }
    }

    /* =====================================================================
     |  SCOPES
     | ================================================================== */

    public function scopeAtivos($query)
    {
        return $query->whereNull('deletado_em');
    }

    public function scopeDeletados($query)
    {
        return $query->whereNotNull('deletado_em');
    }

    public function scopePorEmail($query, string $email)
    {
        return $query->where('email', $email);
    }

    public function scopeOrdenados($query)
    {
        return $query->orderBy('nome', 'ASC');
    }

    public function scopeBusca($query, string $termo)
    {
        $termo = '%' . $termo . '%';

        return $query->whereRaw('(nome LIKE ? OR email LIKE ?)', [$termo, $termo]);
    }

    /* =====================================================================
     |  BUSCAS (substituindo as versões antigas por scopes)
     | ================================================================== */

    public static function buscarPorEmail(string $email): ?self
    {
        return static::porEmail($email)->ativos()->first();
    }

    public function buscarPorTokenValidacao(string $token): ?self
    {
        return $this->newQuery()
            ->where('token_validacao', $token)
            ->ativos()
            ->first();
    }

    public function checarEmailExiste(string $email, ?int $excludeId = null): bool
    {
        $query = $this->newQuery()->where('email', $email)->whereNull('deletado_em');

        if (!is_null($excludeId)) {
            $query->where('id', '!=', $excludeId);
        }

        return $query->existe();
    }

    public function checarCpfExiste(string $cpf, ?int $excludeId = null): bool
    {
        $query = $this->newQuery()->where('cpf', $cpf)->whereNull('deletado_em');

        if (!is_null($excludeId)) {
            $query->where('id', '!=', $excludeId);
        }

        return $query->existe();
    }

    public function buscarParaDatatable(
        string $busca,
        string $colunaOrdenar,
        string $direcao,
        int $inicio,
        int $limite
    ): array {
        $colunasPermitidas = ['nome', 'email', 'status', 'ultimo_login'];

        if (!in_array($colunaOrdenar, $colunasPermitidas, true)) {
            $colunaOrdenar = 'nome';
        }

        $direcao = strtoupper($direcao) === 'DESC' ? 'DESC' : 'ASC';

        $total = static::ativos()->count();

        $base = static::ativos();

        if ($busca !== '') {
            $base->busca($busca);
        }

        $filtrados = (clone $base)->count();

        $dados = $base
            ->orderBy($colunaOrdenar, $direcao)
            ->limit($limite)
            ->offset($inicio)
            ->get();

        return [
            'total'     => $total,
            'filtrados' => $filtrados,
            'dados'     => $dados,
        ];
    }

    /**
     * Usuários ativos, do nome para o Z. Usado para popular filtros.
     *
     * @return array<int, UsuarioModel>
     */
    public function buscarAtivos(): array
    {
        return $this->newQuery()
            ->where('status', 'ativo')
            ->whereNull('deletado_em')
            ->orderBy('nome', 'ASC')
            ->get();
    }

    /**
     * Retorna os usuários que estão na lixeira (soft-deletados),
     * do mais recente para o mais antigo.
     *
     * @return array<int, UsuarioModel>
     */
    public function buscarDeletados(): array
    {
        return $this->newQuery()
            ->whereNotNull('deletado_em')
            ->orderBy('deletado_em', 'DESC')
            ->get();
    }

    /* =====================================================================
     |  NÍVEIS E PERMISSÕES (memoização por instância)
     | ================================================================== */

    /**
     * Níveis do usuário (com memoização por instância — não estática).
     *
     * @return array<int, NivelAcessoModel>
     */
    public function niveisCarregados(): array
    {
        if (is_null($this->niveisMemoizados)) {
            $this->niveisMemoizados = $this->niveis()->all();
        }

        return $this->niveisMemoizados;
    }

    public function temNivel(int|string $slugOuId): bool
    {
        foreach ($this->niveisCarregados() as $nivel) {
            if (is_int($slugOuId) && (int) $nivel->id === $slugOuId) {
                return true;
            }

            if (is_string($slugOuId)) {
                if (($nivel->slug ?? null) === $slugOuId) {
                    return true;
                }

                if (($nivel->nome ?? null) === $slugOuId) {
                    return true;
                }
            }
        }

        return false;
    }

    public function isSuperAdmin(): bool
    {
        foreach ($this->niveisCarregados() as $nivel) {
            if (($nivel->slug ?? null) === 'super_administrador') {
                return true;
            }

            if (mb_strtolower((string) ($nivel->nome ?? '')) === 'super_administrador') {
                return true;
            }
        }

        return false;
    }

    /**
     * Permissões agregadas do usuário (via níveis), sem SQL cru.
     *
     * @return array<string, PermissaoModel|object>
     */
    public function permissoesAgregadas(): array
    {
        if (!is_null($this->permissoesMemoizadas)) {
            return $this->permissoesMemoizadas;
        }

        $permissoes = [];

        foreach ($this->niveisCarregados() as $nivel) {
            foreach ($nivel->permissoes()->all() as $permissao) {
                $permissoes[(string) $permissao->slug] = $permissao;
            }
        }

        return $this->permissoesMemoizadas = $permissoes;
    }

    public function temPermissao(string $permissaoSlug): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        return isset($this->permissoesAgregadas()[$permissaoSlug]);
    }

    /**
     * @return int[]
     */
    public function niveisIds(): array
    {
        return array_map(fn($n) => (int) $n->id, $this->niveisCarregados());
    }

    /**
     * Sincroniza os níveis do usuário com os IDs fornecidos.
     * Remove níveis não incluídos e adiciona novos.
     *
     * @param int[] $nivelIds
     * @return bool
     */
    public function sincronizarNiveis(array $nivelIds): bool
    {
        $nivelIds = array_values(array_unique(array_filter(
            array_map('intval', $nivelIds),
            fn($id) => $id > 0
        )));

        $resultado = $this->niveis()->sincronizar($nivelIds);

        if ($resultado) {
            $this->niveisMemoizados   = null;
            $this->permissoesMemoizadas = null;
        }

        return $resultado;
    }

    /* =====================================================================
     |  AÇÕES
     | ================================================================== */

    public function moverParaLixeira(int $id): bool
    {
        $usuario = static::find($id);

        if (!$usuario) {
            return false;
        }

        $usuario->deletado_em = date('Y-m-d H:i:s');

        return $usuario->salvar();
    }

    public function restaurar(int $id): bool
    {
        $usuario = $this->newQuery()->find($id);

        if (!$usuario) {
            return false;
        }

        $usuario->deletado_em = null;

        return $usuario->salvar();
    }

    public function excluirPermanente(int $id): bool
    {
        $usuario = $this->newQuery()->find($id);

        if (!$usuario) {
            return false;
        }

        return (bool) $usuario->deletar();
    }

    /**
     * Atualiza o caminho do avatar do usuário.
     *
     * @param int $id
     * @param string|null $caminhoAvatar
     * @return bool
     */
    public function atualizarAvatar(int $id, ?string $caminhoAvatar): bool
    {
        $usuario = static::find($id);

        if (!$usuario) {
            return false;
        }

        $usuario->avatar = $caminhoAvatar;

        return $usuario->salvar();
    }


    /**
     * Atualiza a senha do usuário e marca que não precisa mais trocar.
     *
     * @param int $id
     * @param string $senhaPlana
     * @return bool
     */
    public function atualizarSenha(int $id, string $senhaPlana): bool
    {
        $usuario = static::find($id);

        if (!$usuario) {
            return false;
        }

        $usuario->senha                = Helpers::gerarSenha($senhaPlana);
        $usuario->precisa_trocar_senha = 0;

        return $usuario->salvar();
    }


    /**
     * Marca que o usuário precisa trocar a senha no próximo login.
     *
     * @param int $id
     * @return bool
     */
    public function marcarPrecisaTrocarSenha(int $id): bool
    {
        $usuario = static::find($id);

        if (!$usuario) {
            return false;
        }

        $usuario->precisa_trocar_senha = 1;

        return $usuario->salvar();
    }

    /**
     * Registra um novo usuário com status inativo e token de validação.
     * Retorna o próprio objeto (não sobrescreve $this).
     */
    public static function registrarValidacao(array $dados, string $token): ?self
    {
        $usuario = new self();

        $usuario->fill([
            'nome'            => $dados['nome'],
            'email'           => $dados['email'],
            'senha'           => Helpers::gerarSenha($dados['senha']),
            'status'          => 'inativo',
            'token_validacao' => $token,
        ]);

        return $usuario->salvar() ? $usuario : null;
    }

    /**
     * Confirma o e-mail do usuário com base no token de validação.
     * Retorna true se a confirmação foi bem-sucedida, false caso contrário.
     */
    public function confirmarEmail(string $token): bool
    {
        $usuario = $this->buscarPorTokenValidacao($token);

        if (!$usuario) {
            return false;
        }

        $usuario->email_verificado_em = date('Y-m-d H:i:s');
        $usuario->status              = 'ativo';
        $usuario->token_validacao     = null;

        return $usuario->salvar();
    }
}
