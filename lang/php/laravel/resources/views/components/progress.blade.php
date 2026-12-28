{{--
    Drives an import and shows its progress.
    $import: Otaqq\ChunkedImport\State / $step: URL to POST, responds with $import->progress()
    $next: page to open when a phase ends (confirmation, errors) or the import is gone / $complete: URL the form is submitted to when every row is saved
    $token: name of the form field with the import ID / $labels: texts to replace, phase => text / $nonce: CSP nonce of the script
    A published copy can change everything except the data-ci-* attributes, which the script looks for
--}}
@props(['import', 'step', 'next', 'complete', 'token' => 'token', 'labels' => [], 'nonce' => null])
<div {{ $attributes }} data-ci-progress="{{ json_encode([
    'step' => $step,
    'next' => $next,
    'csrf' => csrf_token(),
    'state' => $import->progress(),
    'labels' => [...__('chunked-import::progress.phases'), ...$labels],
    'count' => __('chunked-import::progress.count'),
]) }}">
    <p role="status"><strong data-ci-label></strong> <span data-ci-count></span></p>
    <progress data-ci-bar value="{{ $import->position }}" max="{{ max(1, $import->total) }}" aria-label="{{ __('chunked-import::progress.title') }}"></progress>
    <p data-ci-running>{{ __('chunked-import::progress.keep_open') }}</p>
    <p data-ci-interrupted role="alert" hidden>
        {{ __('chunked-import::progress.interrupted') }}
        <button type="button" data-ci-resume>{{ __('chunked-import::progress.resume') }}</button>
    </p>
    <form method="POST" action="{{ $complete }}" data-ci-complete hidden>
        @csrf
        <input type="hidden" name="{{ $token }}" value="{{ $import->id }}">
    </form>
</div>
<x-chunked-import::script :nonce="$nonce" />
