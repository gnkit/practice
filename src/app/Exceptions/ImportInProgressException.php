<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Another import is already parsing or committing; only one heavy import may
 * run at a time so a single worker cannot allocate the whole memory budget
 * twice (111, large imports).
 */
final class ImportInProgressException extends RuntimeException {}
