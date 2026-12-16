<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Se lanza cuando una inscripción no puede registrarse: alumno ya inscrito en el
 * ciclo, grupo de otro ciclo o grupo sin cupo. El mensaje es apto para el usuario.
 */
class InscripcionInvalidaException extends RuntimeException {}
