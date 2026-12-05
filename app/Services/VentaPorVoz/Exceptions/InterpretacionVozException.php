<?php

namespace App\Services\VentaPorVoz\Exceptions;

/**
 * Cualquier motivo por el que no se pudo interpretar una frase dicha por
 * voz — falla de red/HTTP, o respuesta sin el schema esperado. El mensaje
 * ya viene listo para mostrarle al usuario tal cual.
 */
class InterpretacionVozException extends \RuntimeException {}
