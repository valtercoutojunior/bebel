<?php

namespace App\Models;

use App\Core\Helpers;
use App\Database\Model;

/**
 * Model da tabela de redes sociais.
 *
 * Os registros ativos são exibidos no cabeçalho e no rodapé do site,
 * permitindo gerir todos os links sociais pelo painel administrativo.
 */
class RedeSocialModel extends Model
{
    /**
     * Tabela utilizada pelo model.
     */
    protected string $tabela = 'redes_sociais';

    /**
     * Chave primária da tabela.
     */
    protected string $chavePrimaria = 'id';

    /**
     * Campos que podem ser preenchidos em massa (atribuição em massa).
     */
    protected ?array $fillable = [
        'nome',
        'slug',
        'url',
        'icone',
        'ordem',
        'status',
        'deletado_em',
    ];

    /**
     * Redes sociais conhecidas, com slug, ícone e URL usada como sugestão.
     *
     * @var array<string, array{nome: string, icone: string, url: string}>
     */
    public const REDES_CONHECIDAS = [
        'facebook'  => ['nome' => 'Facebook', 'icone' => 'fab fa-facebook', 'url' => 'https://facebook.com/'],
        'instagram' => ['nome' => 'Instagram', 'icone' => 'fab fa-instagram', 'url' => 'https://instagram.com/'],
        'x'         => ['nome' => 'X (Twitter)', 'icone' => 'fab fa-x-twitter', 'url' => 'https://x.com/'],
        'twitter'   => ['nome' => 'Twitter', 'icone' => 'fab fa-twitter', 'url' => 'https://twitter.com/'],
        'linkedin'  => ['nome' => 'LinkedIn', 'icone' => 'fab fa-linkedin', 'url' => 'https://linkedin.com/in/'],
        'github'    => ['nome' => 'GitHub', 'icone' => 'fab fa-github', 'url' => 'https://github.com/'],
        'youtube'   => ['nome' => 'YouTube', 'icone' => 'fab fa-youtube', 'url' => 'https://youtube.com/@'],
        'tiktok'    => ['nome' => 'TikTok', 'icone' => 'fab fa-tiktok', 'url' => 'https://tiktok.com/@'],
        'telegram'  => ['nome' => 'Telegram', 'icone' => 'fab fa-telegram', 'url' => 'https://t.me/'],
        'whatsapp'  => ['nome' => 'WhatsApp', 'icone' => 'fab fa-whatsapp', 'url' => 'https://wa.me/'],
        'discord'   => ['nome' => 'Discord', 'icone' => 'fab fa-discord', 'url' => 'https://discord.com/'],
        'reddit'    => ['nome' => 'Reddit', 'icone' => 'fab fa-reddit', 'url' => 'https://reddit.com/u/'],
        'medium'    => ['nome' => 'Medium', 'icone' => 'fab fa-medium', 'url' => 'https://medium.com/@'],
        'devto'     => ['nome' => 'DEV.to', 'icone' => 'fab fa-dev', 'url' => 'https://dev.to/'],
        'behance'   => ['nome' => 'Behance', 'icone' => 'fab fa-behance', 'url' => 'https://behance.net/'],
        'site'      => ['nome' => 'Site', 'icone' => 'fas fa-globe', 'url' => 'https://'],
        'email'     => ['nome' => 'E-mail', 'icone' => 'fas fa-envelope', 'url' => 'mailto:'],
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
            'ordem'         => 'int',
            'cadastrado_em' => 'datetime',
            'atualizado_em' => 'datetime',
            'deletado_em'   => 'datetime',
        ];
    }

    /* ---------------------------------------------------------------------
     |  Ciclo de vida
     | -------------------------------------------------------------------- */

    /**
     * Executado antes de salvar (evento saving do Laravel).
     */
    protected function saving(): void
    {
        foreach (['nome', 'slug', 'url', 'icone'] as $campo) {
            $valor = $this->getAttribute($campo);
            if (is_string($valor)) {
                $valor = trim($valor);
                $this->setAttribute($campo, $valor === '' ? null : $valor);
            }
        }

        $this->normalizarStatus();
        $this->normalizarOrdem();
        $this->normalizarSlug();
    }

    /**
     * Normaliza o status da rede social.
     */
    private function normalizarStatus(): void
    {
        $status = (string) ($this->status ?? 'ativo');
        $this->status = in_array($status, ['ativo', 'inativo'], true) ? $status : 'ativo';
    }

    /**
     * Normaliza a ordem de exibição.
     */
    private function normalizarOrdem(): void
    {
        $this->ordem = max(0, (int) ($this->ordem ?? 0));
    }

    /**
     * Normaliza o slug da rede social.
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
     |  Consultas
     | -------------------------------------------------------------------- */

    /**
     * Retorna todas as redes sociais não deletadas, ordenadas.
     */
    public function buscarOrdenadas(): array
    {
        return $this->newQuery()
            ->whereNull('deletado_em')
            ->orderBy('ordem', 'ASC')
            ->orderBy('nome', 'ASC')
            ->get();
    }

    /**
     * Retorna apenas as redes sociais ativas (usadas no site).
     */
    public function buscarAtivas(): array
    {
        return $this->newQuery()
            ->where('status', 'ativo')
            ->whereNull('deletado_em')
            ->orderBy('ordem', 'ASC')
            ->orderBy('nome', 'ASC')
            ->get();
    }

    /**
     * Retorna as redes sociais que estão na lixeira.
     */
    public function buscarDeletadas(): array
    {
        return $this->newQuery()
            ->whereNotNull('deletado_em')
            ->orderBy('deletado_em', 'DESC')
            ->get();
    }

    /**
     * Busca uma rede social pelo ID, ignorando as deletadas.
     */
    public function buscarPorId(int $id): ?RedeSocialModel
    {
        return $this->newQuery()->where('id', $id)->whereNull('deletado_em')->first();
    }

    /**
     * Retorna a próxima ordem livre (para novos registros).
     */
    public function proximaOrdem(): int
    {
        $resultado = $this->newQuery()->orderBy('ordem', 'DESC')->first();

        return $resultado ? ((int) $resultado->ordem + 1) : 1;
    }

    /**
     * Verifica se já existe uma rede social com o slug informado.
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
     * Move a rede social para a lixeira (soft delete).
     */
    public function moverParaLixeira(int $id): bool
    {
        $rede = $this->buscarPorId($id);
        if (!$rede) {
            return false;
        }
        $rede->deletado_em = date('Y-m-d H:i:s');
        return $rede->salvar();
    }

    /**
     * Restaura uma rede social da lixeira.
     */
    public function restaurar(int $id): bool
    {
        $rede = $this->newQuery()->where('id', $id)->first();
        if (!$rede) {
            return false;
        }
        $rede->deletado_em = null;
        return $rede->salvar();
    }

    /**
     * Remove definitivamente uma rede social.
     */
    public function excluirPermanente(int $id): bool
    {
        $rede = $this->newQuery()->where('id', $id)->first();
        if (!$rede) {
            return false;
        }
        return $rede->deletar();
    }

    /**
     * Move uma rede social uma posição para cima.
     */
    public function moverParaCima(int $id): bool
    {
        return $this->mover($id, -1);
    }

    /**
     * Move uma rede social uma posição para baixo.
     */
    public function moverParaBaixo(int $id): bool
    {
        return $this->mover($id, 1);
    }

    /**
     * Troca a ordem de uma rede social com a vizinha.
     */
    private function mover(int $id, int $direcao): bool
    {
        $rede = $this->buscarPorId($id);
        if (!$rede) {
            return false;
        }

        $operador = $direcao < 0 ? '<' : '>';

        $vizinha = $this->newQuery()
            ->whereNull('deletado_em')
            ->where('ordem', $operador, (int) $rede->ordem)
            ->orderBy('ordem', $direcao < 0 ? 'DESC' : 'ASC')
            ->first();

        if (!$vizinha) {
            return false;
        }

        $ordemRede   = (int) $rede->ordem;
        $ordemVizinha = (int) $vizinha->ordem;

        $rede->ordem   = $ordemVizinha;
        $vizinha->ordem = $ordemRede;

        return $rede->salvar() && $vizinha->salvar();
    }
}
