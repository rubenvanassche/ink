<?php

use App\HomeAssistant\HomeAssistantException;
use App\HomeAssistant\HomeAssistantGroceries;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/*
 * The answer has the shape Home Assistant 2026.12.1 gave for a Bring! list; the items are
 * invented.
 */
beforeEach(function () {
    Http::preventStrayRequests();

    config([
        'services.home_assistant' => ['url' => 'http://ha.test:8123/', 'token' => 'secret-token', 'timeout' => 5],
        'frame.groceries.entity' => 'todo.boodschappen',
    ]);
});

it('reads the open items of the list in their order', function () {
    Http::fake(['*' => ['changed_states' => [], 'service_response' => ['todo.boodschappen' => ['items' => [
        ['uid' => '1', 'summary' => 'Kokosmelk', 'status' => 'needs_action', 'description' => ''],
        ['uid' => '2', 'summary' => ' Koriander ', 'status' => 'needs_action', 'description' => '2 bosjes'],
        ['uid' => '3', 'summary' => '', 'status' => 'needs_action'],
    ]]]]]);

    expect(app(HomeAssistantGroceries::class)->fresh()->items)->toBe(['Kokosmelk', 'Koriander']);

    Http::assertSent(fn (Request $request) => $request->url() === 'http://ha.test:8123/api/services/todo/get_items?return_response'
        && $request->hasHeader('Authorization', 'Bearer secret-token')
        && $request->data() === ['entity_id' => 'todo.boodschappen', 'status' => ['needs_action']]);
});

it('keeps the error of a failed request, without the token', function () {
    Http::fake(['*' => Http::response('', 401)]);

    $groceries = app(HomeAssistantGroceries::class);

    expect($groceries->fresh())->toBeNull()
        ->and($groceries->stored()->lastError()['message'])->toContain('401')
        ->and($groceries->stored()->lastError()['message'])->not->toContain('secret-token');

    Http::assertSentCount(1);
});

it('says what is missing without an entity or without Home Assistant', function () {
    config(['frame.groceries.entity' => null]);

    expect(fn () => app(HomeAssistantGroceries::class)->list(now()->toImmutable()))
        ->toThrow(HomeAssistantException::class, 'groceries.entity is not set in config.yaml, so Boodschappen does not appear.');

    config(['frame.groceries.entity' => 'todo.boodschappen', 'services.home_assistant.token' => null]);

    expect(fn () => app(HomeAssistantGroceries::class)->list(now()->toImmutable()))
        ->toThrow(HomeAssistantException::class, 'HOME_ASSISTANT_URL and HOME_ASSISTANT_TOKEN must be set');
});
