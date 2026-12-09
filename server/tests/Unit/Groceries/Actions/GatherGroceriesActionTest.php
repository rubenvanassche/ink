<?php

use App\Groceries\Actions\GatherGroceriesAction;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/*
 * The answers have the shape Home Assistant 2026.12.1 gave for a Bring! list; the items and the
 * entity name are invented.
 */
beforeEach(function () {
    Http::preventStrayRequests();

    config([
        'services.home_assistant' => ['url' => 'http://ha.test:8123', 'token' => 'secret-token', 'timeout' => 5],
        'frame.groceries.entity' => 'todo.boodschappen',
    ]);

    $this->travelTo(brussels('2027-03-16 14:55'));
});

/** @param array<int, array<string, string>> $items */
function todoAnswer(array $items, string $entity = 'todo.boodschappen'): array
{
    return ['changed_states' => [], 'service_response' => [$entity => ['items' => $items]]];
}

function fakeBringList(bool $thenFail = false): void
{
    $sequence = Http::fakeSequence('*')->push(todoAnswer([
        ['uid' => '0b6c1f5e-1111-4c6a-9d1e-6a2f0d1e0001', 'summary' => 'Kokosmelk', 'status' => 'needs_action', 'description' => ''],
        ['uid' => '0b6c1f5e-1111-4c6a-9d1e-6a2f0d1e0002', 'summary' => ' Koriander ', 'status' => 'needs_action', 'description' => '2 bosjes'],
        ['uid' => '0b6c1f5e-1111-4c6a-9d1e-6a2f0d1e0003', 'summary' => 'Bakpapier', 'status' => 'completed', 'description' => ''],
        ['uid' => '0b6c1f5e-1111-4c6a-9d1e-6a2f0d1e0004', 'summary' => '', 'status' => 'needs_action'],
    ]));

    $thenFail ? $sequence->push('', 500) : $sequence->dontFailWhenEmpty();
}

it('reads the open items of the list in their order and keeps them', function () {
    fakeBringList();

    $list = app(GatherGroceriesAction::class)->execute(brussels('2027-03-16 15:00'), refresh: true);

    expect($list->items)->toBe(['Kokosmelk', 'Koriander'])
        ->and($list->entity)->toBe('todo.boodschappen')
        ->and(app(GatherGroceriesAction::class)->stored()->items)->toBe(['Kokosmelk', 'Koriander'])
        ->and(app(GatherGroceriesAction::class)->lastError())->toBeNull();

    Http::assertSent(fn (Request $request) => $request->url() === 'http://ha.test:8123/api/services/todo/get_items?return_response'
        && $request->method() === 'POST'
        && $request->data() === ['entity_id' => 'todo.boodschappen', 'status' => ['needs_action']]);
});

it('asks at most once in five minutes', function () {
    fakeBringList();

    app(GatherGroceriesAction::class)->execute(brussels('2027-03-16 15:00'), refresh: true);

    $this->travel(4)->minutes();
    app(GatherGroceriesAction::class)->execute(brussels('2027-03-16 15:00'), refresh: true);

    Http::assertSentCount(1);

    $this->travel(2)->minutes();
    app(GatherGroceriesAction::class)->execute(brussels('2027-03-16 16:00'), refresh: true);

    Http::assertSentCount(2);
});

it('keeps the last list for 90 minutes when Home Assistant fails, and says why', function () {
    fakeBringList(thenFail: true);

    app(GatherGroceriesAction::class)->execute(brussels('2027-03-16 15:00'), refresh: true);

    $this->travelTo(brussels('2027-03-16 15:55'));

    expect(app(GatherGroceriesAction::class)->execute(brussels('2027-03-16 16:00'), refresh: true)->items)->toBe(['Kokosmelk', 'Koriander'])
        ->and(app(GatherGroceriesAction::class)->lastError()['message'])->toBe('Home Assistant answered HTTP 500 for /api/services/todo/get_items?return_response.')
        ->and(app(GatherGroceriesAction::class)->execute(brussels('2027-03-16 16:26')))->toBeNull();
});

it('has no list for another entity than config.yaml names', function () {
    fakeBringList();

    app(GatherGroceriesAction::class)->execute(brussels('2027-03-16 15:00'), refresh: true);

    config(['frame.groceries.entity' => 'todo.andere_lijst']);

    expect(app(GatherGroceriesAction::class)->execute(brussels('2027-03-16 15:00')))->toBeNull();
});

it('says what is missing without an entity or with an unexpected answer', function () {
    config(['frame.groceries.entity' => null]);

    expect(app(GatherGroceriesAction::class)->execute(brussels('2027-03-16 15:00'), refresh: true))->toBeNull()
        ->and(app(GatherGroceriesAction::class)->lastError()['message'])->toBe('groceries.entity is not set in config.yaml, so Boodschappen does not appear.');

    Http::assertNothingSent();

    config(['frame.groceries.entity' => 'todo.boodschappen']);
    Http::fake(['*' => Http::response(todoAnswer([], 'todo.iets_anders'))]);

    expect(app(GatherGroceriesAction::class)->execute(brussels('2027-03-16 15:00'), refresh: true))->toBeNull()
        ->and(app(GatherGroceriesAction::class)->lastError()['message'])->toBe('Home Assistant gave an unexpected answer for /api/services/todo/get_items: expected the items of todo.boodschappen.');
});
