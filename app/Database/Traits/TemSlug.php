<?php

namespace App\Database\Traits;

use App\Core\Helpers;

trait TemSlug
{
    protected string $slugColuna = 'slug';
    protected string $slugFonte  = 'nome';

    /**
     * Boot automático — chamado pelo Model::bootTraits().
     */
    public static function bootTemSlug(): void
    {
        // nada por padrão; os models podem sobrescrever
    }

    protected function gerarSlugDe(?string $fonte = null, ?string $coluna = null): void
    {
        $fonte  = $fonte  ?? $this->slugFonte;
        $coluna = $coluna ?? $this->slugColuna;

        $slug = trim((string) ($this->{$coluna} ?? ''));

        if ($slug === '') {
            $slug = (string) ($this->{$fonte} ?? '');
        }

        $this->{$coluna} = $this->gerarSlugUnico(
            $slug,
            (int) ($this->getRawOriginal($this->chavePrimaria) ?? 0) ?: null
        );
    }

    public function gerarSlugUnico(string $base, ?int $excludeId = null): string
    {
        $slug      = Helpers::slug($base);
        $candidato = $slug;
        $sufixo    = 0;

        while ($this->slugJaExiste($candidato, $excludeId)) {
            $sufixo++;
            $candidato = $slug . '_' . $sufixo;
            if ($sufixo > 1000) break;
        }

        return $candidato;
    }

    public function slugJaExiste(string $slug, ?int $excludeId = null): bool
    {
        $query = (new static())->newQuery()->where($this->slugColuna, $slug);

        if (!is_null($excludeId)) {
            $query->where($this->chavePrimaria, '!=', $excludeId);
        }

        return $query->existe();
    }
}
