{{-- One widget's verdict: its outcome, its score with the bonus, the score on a scale of 0 to 100 against the cut, and the reason. --}}
@php($candidate = $verdict->candidate)
<div @class(['verdict', 'lost' => $candidate !== null && ! $candidate->shown]) data-outcome="{{ $verdict->outcome->value }}">
    <div class="head">
        <span>{{ $verdict->outcome->label() }}</span>
        @if($candidate !== null && ! $candidate->kind->isPinned())
            <span class="score">{{ $candidate->score }}@if($candidate->bonus) <small>+ {{ $candidate->bonus }} bonus</small>@endif</span>
        @endif
    </div>
    @if($candidate !== null && ! $candidate->kind->isPinned())
        <div class="meter" role="img" aria-label="Total {{ $candidate->total() }} of 100{{ $cut !== null ? ", the band starts at {$cut}" : '' }}">
            <span class="points" style="width: {{ min(100, $candidate->score) }}%"></span>
            @if($candidate->bonus)
                <span class="bonus" style="left: {{ min(100, $candidate->score) }}%; width: {{ min(100 - $candidate->score, $candidate->bonus) }}%"></span>
            @endif
            @if($cut !== null)
                <span class="cut" style="left: {{ $cut }}%"></span>
            @endif
        </div>
    @endif
    <p>{{ $verdict->reason }}</p>
</div>
