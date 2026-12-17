<?php

namespace App\Models;

use App\Core\Helpers;
use App\Database\Model;
use App\Database\Relacao;

/**
 * Model da tabela de páginas.
 *
 * Uma página é um conteúdo institucional publicado no site (Sobre,
 * Contato, Termos de Uso, Política de Privacidade, etc.). O campo
 * `template` define qual layout o site usa para renderizá-la e o
 * `slug` é a URL pública da página.
 */
class PaginaModel extends Model
{
    /**
     * Tabela utilizada pelo model.
     */
    protected string $tabela = 'paginas';

    /**
     * Chave primária da tabela.
     */
    protected string $chavePrimaria = 'id';

    /**
     * Campos que podem ser preenchidos em massa (atribuição em massa).
     */
    protected ?array $fillable = [
        'usuario_id',
        'titulo',
        'slug',
        'resumo',
        'conteudo',
        'template',
        'ordem',
        'status',
        'deletado_em',
    ];

    /**
     * Layouts disponíveis para as páginas.
     *
     * @var array<int, string>
     */
    public const TEMPLATES = [
        'default'    => 'Página padrão (conteúdo + barra lateral)',
        'sobre'      => 'Sobre (conteúdo largo + dados de contato)',
        'contato'    => 'Contato (conteúdo + formulário + dados de contato)',
        'livre'      => 'Livre (somente o conteúdo, sem barra lateral)',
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
            'id'            => 'int',
            'usuario_id'    => 'int',
            'ordem'         => 'int',
            'cadastrado_em' => 'datetime',
            'atualizado_em' => 'datetime',
        ];
    }

    /* ---------------------------------------------------------------------
     |  Relações
     | -------------------------------------------------------------------- */

    /**
     * Autor da página.
     */
    public function autor(): Relacao
    {
        return $this->belongsTo(UsuarioModel::class, 'usuario_id');
    }

    /* ---------------------------------------------------------------------
     |  Ciclo de vida
     | -------------------------------------------------------------------- */

    /**
     * Executado antes de salvar (evento saving do Laravel).
     */
    protected function saving(): void
    {
        foreach (['titulo', 'slug', 'resumo', 'conteudo', 'template'] as $campo) {
            $valor = $this->getAttribute($campo);
            if (is_string($valor)) {
                $valor = trim($valor);
                $this->setAttribute($campo, $valor === '' ? null : $valor);
            }
        }

        $this->normalizarStatus();
        $this->normalizarTemplate();
        $this->normalizarOrdem();
        $this->normalizarSlug();
    }

    /**
     * Normaliza o status da página.
     */
    private function normalizarStatus(): void
    {
        $status = (string) ($this->status ?? 'rascunho');
        $this->status = in_array($status, ['rascunho', 'publicado'], true) ? $status : 'rascunho';
    }

    /**
     * Normaliza o template, garantindo que exista na lista de layouts.
     */
    private function normalizarTemplate(): void
    {
        $template    = (string) ($this->template ?? 'default');
        $this->template = array_key_exists($template, self::TEMPLATES) ? $template : 'default';
    }

    /**
     * Normaliza a ordem de exibição.
     */
    private function normalizarOrdem(): void
    {
        $this->ordem = max(0, (int) ($this->ordem ?? 0));
    }

    /**
     * Normaliza o slug da página, gerando um automaticamente a partir do título.
     */
    private function normalizarSlug(): void
    {
        $slug = trim((string) ($this->slug ?? ''));
        if ($slug === '') {
            $slug = (string) ($this->titulo ?? '');
        }
        $this->slug = $this->gerarSlugUnico($slug, $this->id ?? null);
    }

    /* ---------------------------------------------------------------------
     |  Consultas
     | -------------------------------------------------------------------- */

    /**
     * Retorna todas as páginas não deletadas, ordenadas.
     */
    public function buscarOrdenadas(): array
    {
        return $this->newQuery()
            ->whereNull('deletado_em')
            ->orderBy('ordem', 'ASC')
            ->orderBy('titulo', 'ASC')
            ->get();
    }

    /**
     * Retorna apenas as páginas publicadas.
     */
    public function buscarPublicadas(): array
    {
        return $this->newQuery()
            ->where('status', 'publicado')
            ->whereNull('deletado_em')
            ->orderBy('ordem', 'ASC')
            ->orderBy('titulo', 'ASC')
            ->get();
    }

    /**
     * Retorna as páginas que estão na lixeira (soft-deletadas).
     */
    public function buscarDeletadas(): array
    {
        return $this->newQuery()
            ->whereNotNull('deletado_em')
            ->orderBy('deletado_em', 'DESC')
            ->get();
    }

    /**
     * Busca uma página pelo ID, ignorando as deletadas.
     */
    public function buscarPorId(int $id): ?PaginaModel
    {
        return $this->newQuery()->where('id', $id)->whereNull('deletado_em')->first();
    }

    /**
     * Busca uma página pelo slug. Por padrão só retorna páginas publicadas.
     */
    public function buscarPorSlug(string $slug, bool $apenasPublicadas = true): ?PaginaModel
    {
        $query = $this->newQuery()->where('slug', $slug)->whereNull('deletado_em');

        if ($apenasPublicadas) {
            $query->where('status', 'publicado');
        }

        return $query->first();
    }

    /**
     * Retorna a página de um determinado template (ex.: a página "Sobre").
     */
    public function buscarPorTemplate(string $template): ?PaginaModel
    {
        return $this->newQuery()
            ->where('template', $template)
            ->where('status', 'publicado')
            ->whereNull('deletado_em')
            ->orderBy('ordem', 'ASC')
            ->first();
    }

    /**
     * Verifica se já existe uma página com o slug informado.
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
     * Gera um slug único a partir da base informada.
     */
    public function gerarSlugUnico(string $base, ?int $excludeId = null): string
    {
        $slug      = Helpers::slug($base);
        $candidato = $slug;
        $sufixo    = 0;

        while ($this->checarSlugExiste($candidato, $excludeId)) {
            $sufixo++;
            $candidato = $slug . '-' . $sufixo;
            if ($sufixo > 1000) break;
        }

        return $candidato;
    }

    /* ---------------------------------------------------------------------
     |  Ciclo de vida do registro
     | -------------------------------------------------------------------- */

    /**
     * Move a página para a lixeira (soft delete).
     */
    public function moverParaLixeira(int $id): bool
    {
        $pagina = $this->buscarPorId($id);
        if (!$pagina) {
            return false;
        }
        $pagina->deletado_em = date('Y-m-d H:i:s');
        return $pagina->salvar();
    }

    /**
     * Restaura uma página da lixeira.
     */
    public function restaurar(int $id): bool
    {
        $pagina = $this->newQuery()->where('id', $id)->first();
        if (!$pagina) {
            return false;
        }
        $pagina->deletado_em = null;
        return $pagina->salvar();
    }

    /**
     * Remove definitivamente uma página.
     */
    public function excluirPermanente(int $id): bool
    {
        $pagina = $this->newQuery()->where('id', $id)->first();
        if (!$pagina) {
            return false;
        }
        return $pagina->deletar();
    }
}
