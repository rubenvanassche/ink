@props(['code' => null, 'inline' => false])
@php($html = app(\Tempest\Highlight\Highlighter::class)->parse($code ?? (string) $slot, 'yaml'))
@if($inline)
    <code class="yaml">{!! $html !!}</code>
@else
    <pre class="yaml">{!! $html !!}</pre>
@endif
