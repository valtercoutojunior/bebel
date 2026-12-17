<?php

namespace App\Database;

use ArrayIterator;
use IteratorAggregate;
use JsonSerializable;
use Traversable;

/**
 * Equivalente ao Illuminate\Pagination\LengthAwarePaginator.
 *  [LARAVEL]
 */
class Paginador implements IteratorAggregate, JsonSerializable
{
    public function __construct(
        public readonly array $items,
        public readonly int $total,
        public readonly int $porPagina,
        public readonly int $paginaAtual,
    ) {}

    public function items(): array
    {
        return $this->items;
    }
    public function total(): int
    {
        return $this->total;
    }
    public function perPage(): int
    {
        return $this->porPagina;
    }
    public function currentPage(): int
    {
        return $this->paginaAtual;
    }
    public function lastPage(): int
    {
        return max(1, (int) ceil($this->total / $this->porPagina));
    }
    public function hasMorePages(): bool
    {
        return $this->paginaAtual < $this->lastPage();
    }
    public function onFirstPage(): bool
    {
        return $this->paginaAtual <= 1;
    }
    public function isEmpty(): bool
    {
        return empty($this->items);
    }
    public function isNotEmpty(): bool
    {
        return !empty($this->items);
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->items);
    }

    public function toArray(): array
    {
        return [
            'data'         => array_map(fn($m) => $m instanceof Model ? $m->toArray() : $m, $this->items),
            'total'        => $this->total,
            'per_page'     => $this->porPagina,
            'current_page' => $this->paginaAtual,
            'last_page'    => $this->lastPage(),
            'from'         => $this->isEmpty() ? null : (($this->paginaAtual - 1) * $this->porPagina) + 1,
            'to'           => $this->isEmpty() ? null : (($this->paginaAtual - 1) * $this->porPagina) + count($this->items),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
