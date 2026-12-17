<?php

namespace App\Models;

use App\Database\Attribute;
use App\Database\Model;
use App\Database\Relacao;
use App\Database\Traits\NormalizaTexto;
use App\Database\Traits\TemSlug;

class NivelAcessoModel extends Model
{
    use TemSlug, NormalizaTexto;

    protected string $tabela = 'niveis_acesso';
    protected string $chavePrimaria = 'id';

    protected ?array $fillable = ['nome', 'slug', 'descricao'];

    public function casts(): array
    {
        return [
            'id'            => 'int',
            'cadastrado_em' => 'datetime',
            'atualizado_em' => 'datetime',
            'deletado_em'   => 'datetime',
        ];
    }

    /* ------------------------------------------------------------------
     |  Mutators  [LARAVEL] — substitui normalizarTextos/normalizarSlug
     | --------------------------------------------------------------- */

    protected function nome(): Attribute
    {
        return Attribute::make(
            set: fn($valor) => trim((string) $valor),
        );
    }

    protected function descricao(): Attribute
    {
        return Attribute::make(
            set: fn($valor) => trim((string) $valor) ?: null,
        );
    }

    /* ------------------------------------------------------------------
     |  Evento — gera slug antes de salvar
     | --------------------------------------------------------------- */

    protected function saving(): void
    {
        $this->gerarSlugDe('nome');
    }

    /* ------------------------------------------------------------------
     |  Relações
     | --------------------------------------------------------------- */

    public function permissoes(): Relacao
    {
        return $this->belongsToMany(
            PermissaoModel::class,
            'nivel_permissoes',
            'nivel_id',
            'permissao_id'
        );
    }

    /* ------------------------------------------------------------------
     |  Scopes  [LARAVEL]
     | --------------------------------------------------------------- */

    public function scopeOrdenados($query)
    {
        return $query->orderBy('nome', 'ASC');
    }

    public function scopePorSlug($query, string $slug)
    {
        return $query->where('slug', $slug);
    }

    /* ------------------------------------------------------------------
     |  Domínio
     | --------------------------------------------------------------- */

    public function permissoesIds(): array
    {
        return array_map('intval', $this->permissoes()->pluck('id'));
    }

    /**
     * Agrupa todas as permissões por módulo para exibição na tela.
     *
     * Retorna um array associativo no formato [modulo => permissões[], ...],
     * com os módulos ordenados alfabeticamente e cada permissão marcada como
     * ativa ou inativa conforme o vínculo deste nível.
     */
    public function permissoesPorModulo(): array
    {
        $permissaoModel = new PermissaoModel();
        $idsAtuais = array_flip($this->permissoesIds());

        $grupos = [];
        foreach ($permissaoModel->buscarOrdenadas() as $permissao) {
            $modulo = trim((string) ($permissao->modulo ?? '')) ?: 'Geral';
            $id = (int) $permissao->id;

            $grupos[$modulo][] = [
                'id'        => $id,
                'nome'      => $permissao->nome,
                'slug'      => $permissao->slug,
                'descricao' => $permissao->descricao,
                'ativa'     => isset($idsAtuais[$id]),
            ];
        }

        return $grupos;
    }

    public function sincronizarPermissoes(array $permissaoIds): bool
    {
        $permissaoIds = array_values(array_unique(array_filter(
            array_map('intval', $permissaoIds),
            fn($id) => $id > 0
        )));

        return $this->permissoes()->sincronizar($permissaoIds);
    }
}
