<?php

declare(strict_types=1);

namespace Otaqq\ChunkedImport;

/**
 * An import whose rows can be checked and saved range by range. Offsets count rows from 0; the last range may be shorter than the limit.
 */
interface ChunkedImport
{
    /**
     * Check a range of rows without saving anything.
     *
     * @return list<string> Error messages
     */
    public function check(int $offset, int $limit): array;

    /**
     * Save a range of rows. Runs inside the store's transaction.
     *
     * @return array<string, int> Number of rows per action, e.g. ['create' => 3, 'update' => 97]
     *
     * @throws ImportStopped to save nothing of this range and end the import
     */
    public function save(int $offset, int $limit): array;
}
