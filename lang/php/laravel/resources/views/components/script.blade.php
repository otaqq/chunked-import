@props(['nonce' => null])
@php($nonce ??= \Illuminate\Support\Facades\Vite::cspNonce())
@once
<script type="module"@if ($nonce) nonce="{{ $nonce }}"@endif>
{!! \Otaqq\ChunkedImport\Laravel\ChunkedImportServiceProvider::script() !!}
document.querySelectorAll('[data-ci-progress]').forEach((root) => mount(root));
</script>
@endonce
