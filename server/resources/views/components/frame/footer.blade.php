@props(['frame'])
<div class="ft2">
    <span class="lg">
        @foreach($frame->legend as $item)
            <span><span class="sw {{ $item->color->value }}"></span>{{ $item->name }}</span>
        @endforeach
    </span>
    <span>{{ $frame->updatedLabel() }}</span>
</div>
