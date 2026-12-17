<?php

namespace App\Database;

use RuntimeException;

/**
 * Exceção lançada quando um atributo que não está em $fillable é atribuído
 * através do método fill() (atribuição em massa).
 *
 * Igual ao Laravel, para permitir o preenchimento de qualquer campo use
 * o método forceFill() ou torne o campo preenchível em $fillable.
 */
class MassAssignmentException extends RuntimeException
{
}
