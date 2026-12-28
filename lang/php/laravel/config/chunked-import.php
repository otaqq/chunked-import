<?php

declare(strict_types=1);

return [
    // Cache store that keeps the progress. Its driver must be "database", on the connection the imported rows are saved with
    'store' => env('CHUNKED_IMPORT_STORE', 'database'),

    // Rows per request
    'chunk' => (int) env('CHUNKED_IMPORT_CHUNK', 100),

    // Hours to keep an import after its last chunk
    'lifetime_hours' => (int) env('CHUNKED_IMPORT_LIFETIME_HOURS', 24),
];
