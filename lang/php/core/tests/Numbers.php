<?php

declare(strict_types=1);

namespace Otaqq\ChunkedImport\Tests;

use Otaqq\ChunkedImport\ChunkedImport;
use Otaqq\ChunkedImport\ImportStopped;

/**
 * Imports the numbers 0 to total - 1, which can be made invalid.
 */
final class Numbers implements ChunkedImport
{
    /** @var list<int> */
    public array $saved = [];

    /**
     * @param  list<int>  $invalid
     */
    public function __construct(private readonly int $total, public array $invalid = []) {}

    public function check(int $offset, int $limit): array
    {
        return array_map(fn (int $n) => "invalid: {$n}", array_values(array_intersect($this->range($offset, $limit), $this->invalid)));
    }

    public function save(int $offset, int $limit): array
    {
        if ($errors = $this->check($offset, $limit)) {
            throw new ImportStopped($errors);
        }
        $rows = $this->range($offset, $limit);
        array_push($this->saved, ...$rows);

        return ['create' => count($rows)];
    }

    /**
     * @return list<int>
     */
    private function range(int $offset, int $limit): array
    {
        $end = min($this->total, $offset + $limit);

        return $offset < $end ? range($offset, $end - 1) : [];
    }
}
