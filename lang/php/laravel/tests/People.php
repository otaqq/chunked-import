<?php

declare(strict_types=1);

namespace Otaqq\ChunkedImport\Laravel\Tests;

use Illuminate\Support\Facades\DB;
use Otaqq\ChunkedImport\ChunkedImport;
use Otaqq\ChunkedImport\ImportStopped;
use RuntimeException;

/**
 * Inserts names. "stop" throws ImportStopped and "crash" another exception, after the names before it are inserted.
 */
final class People implements ChunkedImport
{
    /**
     * @param  list<string>  $names
     */
    public function __construct(private readonly array $names) {}

    public function check(int $offset, int $limit): array
    {
        return [];
    }

    public function save(int $offset, int $limit): array
    {
        $names = array_slice($this->names, $offset, $limit);
        foreach ($names as $name) {
            match ($name) {
                'stop' => throw new ImportStopped(['stopped']),
                'crash' => throw new RuntimeException('crashed'),
                default => DB::table('people')->insert(['name' => $name]),
            };
        }

        return ['create' => count($names)];
    }
}
