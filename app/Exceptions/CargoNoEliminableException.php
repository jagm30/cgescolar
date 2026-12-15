<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Se lanza cuando un cargo no puede eliminarse porque tiene pagos vigentes.
 */
class CargoNoEliminableException extends RuntimeException {}
