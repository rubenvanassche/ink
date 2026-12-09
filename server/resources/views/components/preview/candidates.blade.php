@props(['candidates', 'weather' => null, 'groceries' => null, 'garbage' => null])
<table class="scores">
    <tr><th>Widget</th><th>Score</th><th>Bonus</th><th>Total</th><th>Column</th><th>Shows</th></tr>
    @foreach($candidates as $candidate)
        <tr @class(['shown' => $candidate->shown])>
            <td>{{ $candidate->widget->title }}</td>
            <td class="number">{{ $candidate->kind->isPinned() ? 'pinned' : $candidate->score }}</td>
            <td class="number">{{ $candidate->bonus ?: '' }}</td>
            <td class="number">{{ $candidate->kind->isPinned() ? '' : $candidate->total() }}</td>
            <td>{{ $candidate->shown ? 'yes' : 'no' }}</td>
            <td>{{ $candidate->widget->value ?? implode(', ', $candidate->widget->lines ?? []) }}@if($candidate->widget->sub) · {{ $candidate->widget->sub }}@endif</td>
        </tr>
    @endforeach
    @if($candidates === [])
        <tr><td colspan="6">This frame has no scores: it was rendered before milestone 6.</td></tr>
    @endif
</table>
@if($weather)
    <p class="muted">Weather fetched {{ $weather->fetchedAt->setTimezone(config('frame.schedule.timezone'))->format('j M Y H:i') }}.@foreach($weather->problems as $problem) {{ $problem }}@endforeach</p>
@endif
@if($groceries)
    <p class="muted">Shopping list fetched {{ $groceries->fetchedAt->setTimezone(config('frame.schedule.timezone'))->format('j M Y H:i') }}: {{ count($groceries->items) }} open items.</p>
@endif
@if($garbage)
    <p class="muted">Garbage collections fetched {{ $garbage->fetchedAt->setTimezone(config('frame.schedule.timezone'))->format('j M Y H:i') }}: {{ collect($garbage->collections)->map(fn ($collection) => "{$collection->date} {$collection->type}")->implode(', ') ?: 'none in the next two weeks' }}.</p>
@endif
