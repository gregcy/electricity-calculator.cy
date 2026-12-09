<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when EAC's fuel adjustment page can't be trusted as a whole:
 * the table is missing, has no months, or its months are out of order.
 */
class EacPageException extends RuntimeException {}
