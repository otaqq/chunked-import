<?php

declare(strict_types=1);

namespace Otaqq\ChunkedImport;

use RuntimeException;

/**
 * Thrown by ChunkedImport::save() when rows cannot be saved, e.g. the data has changed since the check.
 */
final class ImportStopped extends RuntimeException
{
    /**
     * @param  list<string>  $errors
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct(implode("\n", $errors));
    }
}
