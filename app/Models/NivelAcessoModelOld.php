<?php

namespace App\Models;

use App\Core\Helpers;
use App\Database\Conexao;
use App\Database\Model;
use App\Database\Relacao;
use PDOException;

/**
 * Model da tabela de niveis_acesso.
 *
 * Segue o padrão Laravel: declara propriedades, casts e relações.
 */
class NivelAcessoModelOld extends Model
{
    /**
     * Tabela utilizada pelo model.
     */
    protected string $tabela = 'niveis_acesso';

    /**
     * Chave primária da tabela.
     */
    protected string $chavePrimaria = 'id';

    /**
     * Campos que podem ser preenchidos em massa.
     */
    protected ?array $fillable = [
        'nome',
        'slug',
        'descricao',
    ];

    /**
     * Conversão automática dos tipos das colunas.
     */
    public function casts(): array
    {
        return [
            'id'            => 'int',
            'cadastrado_em' => 'datetime',
            'atualizado_em' => 'datetime',
            'deletado_em'   => 'datetime',
        ];
    }

    /* ---------------------------------------------------------------------
     |  Relações
     | -------------------------------------------------------------------- */

    /**
     * Permissões associadas a este nível.
     */
    public function permissoes(): Relacao
    {
        return $this->belongsToMany(PermissaoModel::class, 'nivel_permissoes', 'nivel_id', 'permissao_id');
    }

    /* ---------------------------------------------------------------------
     |  Ciclo de vida
     | -------------------------------------------------------------------- */

    /**
     * Executado antes de salvar.
     */
    protected function saving(): void
    {
        $this->normalizarTextos();
        $this->normalizarSlug();
    }

    /**
     * Normaliza os textos removendo espaços extras.
     */
    private function normalizarTextos(): void
    {
        $nome = trim((string) ($this->nome ?? ''));
        if ($nome !== '') {
            $this->nome = $nome;
        }

        $descricao = trim((string) ($this->descricao ?? ''));
        $this->descricao = $descricao === '' ? null : $descricao;
    }

    /**
     * Normaliza o slug, garantindo que seja único.
     */
    private function normalizarSlug(): void
    {
        $slug = trim((string) ($this->slug ?? ''));
        if ($slug === '') {
            $slug = (string) ($this->nome ?? '');
        }
        $this->slug = $this->gerarSlugUnico($slug, $this->id ?? null);
    }

    /* ---------------------------------------------------------------------
     |  Consultas e Lógica
     | -------------------------------------------------------------------- */

    /**
     * Verifica se um slug já existe.
     */
    public function checarSlugExiste(string $slug, ?int $excludeId = null): bool
    {
        $query = $this->newQuery()->where('slug', $slug);
        if (!is_null($excludeId)) {
            $query->where('id', '!=', $excludeId);
        }
        return $query->existe();
    }

    /**
     * Gera um slug único a partir do baseSlug.
     */
    public function gerarSlugUnico(string $baseSlug, ?int $excludeId = null): string
    {
        $slug = Helpers::slug($baseSlug);
        $sufixo = 0;
        $candidato = $slug;

        while ($this->checarSlugExiste($candidato, $excludeId)) {
            $sufixo++;
            $candidato = $slug . '_' . $sufixo;
            
            if ($sufixo > 1000) {
                break;
            }
        }

        return $candidato;
    }

    /**
     * Retorna todos os níveis de acesso ordenados por nome.
     *
     * @return array<int, NivelAcessoModel>
     */
    public function buscarOrdenados(): array
    {
        return $this->newQuery()->orderBy('nome', 'ASC')->get();
    }

    /**
     * Busca um nível pelo slug.
     */
    public function buscarPorSlug(string $slug): ?NivelAcessoModel
    {
        return $this->newQuery()->where('slug', $slug)->first();
    }

    /**
     * Retorna todos os IDs de permissões deste nível.
     *
     * @return int[]
     */
    public function permissoesIds(): array
    {
        // Usa a relação declarada
        $permissoes = $this->permissoes()->get();
        return array_map(fn($p) => (int) $p->id, $permissoes);
    }

    /**
     * Agrupa as permissões por módulo para exibição na tela.
     */
    public function permissoesPorModulo(): array
    {
        $todasPermissoes = (new PermissaoModel())->buscarOrdenadas();
        $permissoesAtuaisIds = $this->permissoesIds();

        $grupos = [];
        foreach ($todasPermissoes as $permissao) {
            $modulo = $permissao->modulo ?: 'Geral';
            $grupos[$modulo][] = [
                'id' => $permissao->id,
                'nome' => $permissao->nome,
                'slug' => $permissao->slug,
                'descricao' => $permissao->descricao,
                'ativa' => in_array($permissao->id, $permissoesAtuaisIds, true),
            ];
        }

        return $grupos;
    }

    /**
     * Sincroniza as permissões do nível, substituindo as atuais.
     */
    public function sincronizarPermissoes(array $permissaoIds): bool
    {
        $permissaoIds = array_unique(array_filter(array_map('intval', $permissaoIds), fn($id) => $id > 0));

        try {
            $db = Conexao::getInstancia();
            $db->beginTransaction();

            $delete = $db->prepare('DELETE FROM nivel_permissoes WHERE nivel_id = :nivel_id');
            $delete->execute(['nivel_id' => $this->id]);

            if (!empty($permissaoIds)) {
                $insert = $db->prepare('INSERT INTO nivel_permissoes (nivel_id, permissao_id) VALUES (:nivel_id, :permissao_id)');
                foreach ($permissaoIds as $permissaoId) {
                    $insert->execute(['nivel_id' => $this->id, 'permissao_id' => $permissaoId]);
                }
            }

            $db->commit();
            return true;
        } catch (PDOException $exception) {
            $db->rollBack();
            $this->erro = $exception->getMessage();
            return false;
        }
    }
}
