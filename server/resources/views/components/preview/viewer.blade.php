@props(['id', 'images', 'width', 'height', 'heights' => [], 'selected' => null])
@php
    /*
     * Every picture is `$width` by `$height`, unless `$heights` gives a picture its own height
     * (a page that grew longer than the design, for example). The stage fits the tallest one.
     */
    $images = array_filter($images);
    $selected ??= array_key_first($images);
    $heights = collect($images)->map(fn (string $url, string $label) => $heights[$label] ?? $height)->all();
    $stageHeight = max($heights);
@endphp
<div class="viewer" id="{{ $id }}">
    <style>
        @foreach(array_keys($images) as $index => $label)
            #{{ $id }}-{{ $index }}:checked ~ .stage > [data-viewer-index="{{ $index }}"] { display: block; }
        @endforeach
    </style>
    @foreach(array_keys($images) as $index => $label)
        <input type="radio" name="{{ $id }}" id="{{ $id }}-{{ $index }}" @checked($label === $selected)>
        <label for="{{ $id }}-{{ $index }}">{{ $label }}</label>
    @endforeach
    <div class="stage" style="width: {{ $width }}px; height: {{ $stageHeight }}px;" data-panel-scale="{{ $width }} {{ $stageHeight }}">
        @foreach($images as $label => $url)
            <img
                src="{{ $url }}"
                width="{{ $width }}"
                height="{{ $heights[$label] }}"
                alt="{{ $label }}"
                data-viewer-index="{{ $loop->index }}"
                @if(str_starts_with($label, 'Ink')) data-panel-pixels @else data-panel-scale="{{ $width }} {{ $heights[$label] }}" @endif
            >
        @endforeach
    </div>
</div>
