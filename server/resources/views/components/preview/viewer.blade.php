@props(['id', 'images', 'width', 'height', 'selected' => null])
@php
    $images = array_filter($images);
    $selected ??= array_key_first($images);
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
    <div class="stage" style="width: {{ $width }}px; height: {{ $height }}px;" data-panel-scale="{{ $width }} {{ $height }}">
        @foreach($images as $label => $url)
            <img
                src="{{ $url }}"
                width="{{ $width }}"
                height="{{ $height }}"
                alt="{{ $label }}"
                data-viewer-index="{{ $loop->index }}"
                @if(str_starts_with($label, 'Ink')) data-panel-pixels @else data-panel-scale="{{ $width }} {{ $height }}" @endif
            >
        @endforeach
    </div>
</div>
