@props(['settings', 'name', 'type'])
<dt data-key="{{ $name }}"><code>{{ $name }}</code></dt>
<dd>
    <span class="muted">{{ $type }}@isset($settings[$name]). Default <code>{{ $settings[$name]['default'] }}</code>@endisset.</span>
    {{ $slot }}
</dd>
