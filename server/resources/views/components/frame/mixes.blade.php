@use('App\Frame\Inks\InkMix')
@php
    $mixes = collect(config('inks.mixes'))->mapWithKeys(fn (array $config, string $name) => [str_replace('_', '-', $name) => [InkMix::fromConfig($config), $config['target']]]);
@endphp
{{-- Named mixed colours. `--mix-<name>` is a CSS background, `--mix-<name>-fill` an SVG fill. The screen theme shows the target colour. --}}
<style>
    :root {
@foreach($mixes as $name => [$mix, $target])
        --mix-{{ $name }}: {{ $target }}; --mix-{{ $name }}-fill: {{ $target }};
@endforeach
    }
    [data-theme=ink] {
@foreach($mixes as $name => [$mix, $target])
        --mix-{{ $name }}: {!! $mix->cssBackground() !!}; --mix-{{ $name }}-fill: url(#mix-{{ $name }});
@endforeach
    }
</style>
<svg width="0" height="0" style="position: absolute" aria-hidden="true">
@foreach($mixes as $name => [$mix, $target])
    {!! $mix->svgPattern("mix-{$name}") !!}
@endforeach
</svg>
