<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Se lanza cuando un ciclo no puede activarse, p. ej. porque tiene alumnos
 * inscritos sin grupo asignado. El mensaje es apto para el usuario.
 */
class CicloNoActivableException extends RuntimeException {}
