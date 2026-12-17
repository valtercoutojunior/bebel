<?php

namespace App\Database\Traits;

trait NormalizaTexto
{
    public static function bootNormalizaTexto(): void
    {
        // nada por padrão
    }

    protected function trimTexto(string ...$colunas): void
    {
        foreach ($colunas as $coluna) {
            $valor = $this->{$coluna} ?? null;

            if (is_string($valor)) {
                $this->{$coluna} = trim($valor);
            }
        }
    }

    protected function vazioVirouNull(string ...$colunas): void
    {
        foreach ($colunas as $coluna) {
            if ($this->{$coluna} === '') {
                $this->{$coluna} = null;
            }
        }
    }

    protected function minusculo(string ...$colunas): void
    {
        foreach ($colunas as $coluna) {
            $valor = $this->{$coluna} ?? null;

            if (is_string($valor)) {
                $this->{$coluna} = mb_strtolower($valor);
            }
        }
    }
}
