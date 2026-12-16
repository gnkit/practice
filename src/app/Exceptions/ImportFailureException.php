<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * A safe, localized import rejection (invalid file, limits, stale preview).
 * Any other exception during preview/commit is an internal failure and must
 * not expose its message to the API client.
 */
final class ImportFailureException extends RuntimeException {}
