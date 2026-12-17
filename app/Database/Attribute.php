<?php

namespace App\Database;

/**
 * Equivalente ao Illuminate\Database\Eloquent\Casts\Attribute.
 *  [LARAVEL]
 */
class Attribute
{
    public function __construct(
        public readonly ?\Closure $get = null,
        public readonly ?\Closure $set = null,
    ) {}

    public static function make(?\Closure $get = null, ?\Closure $set = null): static
    {
        return new static($get, $set);
    }

    public function hasGet(): bool
    {
        return $this->get !== null;
    }
    public function hasSet(): bool
    {
        return $this->set !== null;
    }
}
