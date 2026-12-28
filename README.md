# chunked-import

**Long imports without a queue worker.** The browser asks for one chunk at a time, so every request stays short, and the user
sees the progress.

An import that works with 50 rows times out with 1,000: the web server or the proxy in front of it cuts the request. The usual
answer is a queue, but that needs a worker that is always running, which shared hosting does not allow and a small app may not
want. chunked-import needs neither a worker nor a new table:

- **Short requests.** Each request handles one chunk (100 rows by default).
- **No chunk is saved twice.** The position is committed in the same transaction as the rows. A request that is retried, sent
  twice or killed halfway changes nothing by itself.
- **Resume.** A lost connection is retried, and then offered as a "Resume" button. Opening the page again also continues.
- **Check first, then save.** Every row is checked before anything is saved, so all errors can be shown at once.

It does not read files. Where the rows come from (CSV, Excel, JSON, an API) is up to your code.

> **Status:** v0.1, PHP 8.3–8.5 and Laravel 12–13, tested on SQLite, MySQL and PostgreSQL. See [docs/roadmap.md](docs/roadmap.md).

## When to use something else

- The import must go on after the user closes the page: use a queue.
- All rows must be saved or none: chunks are committed one by one, so an import that stops halfway keeps the earlier chunks.

## Layout

| Path | What | Package |
|---|---|---|
| [spec](spec) | What every implementation does | — |
| `lang/php/core` | Framework-independent PHP: `ChunkedImport`, `Runner`, `State`, `Store` | Composer `otaqq/chunked-import` |
| `lang/php/laravel` | Laravel integration: the store in the cache table, the progress component | Composer `otaqq/chunked-import` |
| `lang/js` | The browser part, no dependencies | in the Composer package |

## Laravel

```sh
composer require otaqq/chunked-import
```

The progress is kept in Laravel's `cache` table through a cache store with the `database` driver. The app's default cache store
can be anything.

### 1. Write the import

```php
use Otaqq\ChunkedImport\ChunkedImport;
use Otaqq\ChunkedImport\ImportStopped;

final class PeopleImport implements ChunkedImport
{
    /** @param list<array{name: string, email: string}> $rows */
    public function __construct(private readonly array $rows) {}

    public function check(int $offset, int $limit): array
    {
        $errors = [];
        foreach (array_slice($this->rows, $offset, $limit) as $i => $row) {
            if (! filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Row '.($offset + $i + 1).': the email address is not valid.';
            }
        }

        return $errors;
    }

    public function save(int $offset, int $limit): array
    {
        // The data may have changed since the check
        if ($errors = $this->check($offset, $limit)) {
            throw new ImportStopped($errors);
        }
        $rows = array_slice($this->rows, $offset, $limit);
        foreach ($rows as $row) {
            Person::create($row);
        }

        return ['create' => count($rows)];
    }
}
```

### 2. Write the controller

```php
use Otaqq\ChunkedImport\Phase;
use Otaqq\ChunkedImport\Runner;
use Otaqq\ChunkedImport\State;
use Otaqq\ChunkedImport\Store;

final class PeopleImportController
{
    public function __construct(private readonly Store $imports, private readonly Runner $runner) {}

    public function store(Request $request)
    {
        $path = $request->file('file')->store('imports');
        $import = $this->imports->create($request->user()->id, count(People::read($path)), ['path' => $path]);

        return to_route('people.import.progress', $import->id);
    }

    public function progress(Request $request, string $id)
    {
        $import = $this->find($request, $id);

        return match ($import->phase) {
            Phase::Checked => view('people.import-confirm', ['import' => $import]),
            Phase::Failed => view('people.import-errors', ['import' => $import]),
            default => view('people.import-progress', ['import' => $import]),
        };
    }

    public function step(Request $request, string $id)
    {
        $import = $this->find($request, $id);
        $import = $this->runner->step($import, new PeopleImport(People::read($import->meta['path'])));
        abort_if($import === null, 410);

        return response()->json($import->progress());
    }

    public function start(Request $request, string $id)
    {
        $this->runner->start($this->find($request, $id));

        return to_route('people.import.progress', $id);
    }

    public function complete(Request $request, string $id)
    {
        $import = $this->find($request, $id);
        if ($import->phase !== Phase::Saved) {
            return to_route('people.import.progress', $id);
        }
        Storage::delete($import->meta['path']);
        $this->imports->delete($import);

        return to_route('people.index')->with('success', "{$import->savedRows()} people were imported.");
    }

    private function find(Request $request, string $id): State
    {
        return $this->imports->find($id, $request->user()->id) ?? abort(410);
    }
}
```

`progress` is a GET route, the others are POST. An import can only be found with its owner, so another user's ID is of no use.

For an import without a confirmation page, call `start()` in `progress()` when the phase is `Checked`, and show the progress
page again.

### 3. Show the progress

```blade
<x-chunked-import::progress
    :import="$import"
    :step="route('people.import.step', $import->id)"
    :next="route('people.import.progress', $import->id)"
    :complete="route('people.import.complete', $import->id)"
/>
```

| Attribute | |
|---|---|
| `step` | Called repeatedly with POST |
| `next` | Opened when the rows are checked, when the import has failed, or when it is gone |
| `complete` | Receives a form when every row is saved, with the import ID in the field `token` |
| `token` | Another name for that field |
| `labels` | Texts to replace, e.g. `['saving' => 'Adding people']` |
| `nonce` | CSP nonce of the inline script. `Vite::cspNonce()` is used if it is set |

Other attributes, such as `class`, go to the outer element. To change the markup, publish the view and keep the `data-ci-*`
attributes, which the script looks for:

```sh
php artisan vendor:publish --tag=chunked-import-views    # also: chunked-import-lang, chunked-import-config
```

The texts come in English and Japanese.

### Rules to follow

- **Save rows on the connection of the cache store.** Only then are the rows and the position committed together. If the rows go
  to another connection than the default one, add a cache store with the `database` driver for it and name it in
  `chunked-import.store`.
- **Do not call `Runner` or `Store::locked()` inside a transaction of your own.** The lock would be held until that transaction
  ends, and on MySQL it could read an old position.
- **Send mails and call other services after the import**, in `complete`. A chunk can be rolled back and run again.
- **`php artisan cache:clear` ends running imports** if it clears this store. If deployments do that, use a cache store with a
  table of its own.
- **Keep the source as it is until the import ends.** The offsets refer to the rows as they were counted at the start.

### Settings

`config/chunked-import.php`:

| Key | Default | |
|---|---|---|
| `store` | `database` | Cache store that keeps the progress; the driver must be `database` |
| `chunk` | `100` | Rows per request. Choose it so that one request takes a few seconds at most |
| `lifetime_hours` | `24` | Hours to keep an import after its last chunk. Expired imports are removed when the next one is created |

### Cleaning up

`Store::of($owner)` returns the owner's imports, oldest first. Use it to offer an import that was left halfway, or to delete
abandoned ones with their files. Skip those with `isUnfinished()`, which have saved rows already.

## Development

PHP and Node run in containers, so the host needs only Docker and [mise](https://mise.jdx.dev/).

```sh
mise run setup      # composer install
mise run test       # JS, and PHP on SQLite, MySQL and PostgreSQL
```

## License

MIT. See [LICENSE](LICENSE).
