<?php

use App\Groceries\GroceryList;
use App\HomeAssistant\HomeAssistantException;
use App\HomeAssistant\StoredAnswer;

beforeEach(function () {
    $this->travelTo(brussels('2027-03-16 15:00'));

    $this->stored = new StoredAnswer('home-assistant:groceries:todo.thuis', GroceryList::class, pauseMinutes: 5, keepMinutes: 90);
    $this->asked = 0;

    $this->ask = function (array $items) {
        return function () use ($items) {
            $this->asked++;

            return new GroceryList(now()->toImmutable(), $items);
        };
    };
});

it('asks and keeps the answer', function () {
    expect($this->stored->fresh(($this->ask)(['Melk']))->items)->toBe(['Melk'])
        ->and($this->stored->last()->items)->toBe(['Melk'])
        ->and($this->stored->lastError())->toBeNull();
});

it('asks at most once per pause', function () {
    $this->stored->fresh(($this->ask)(['Melk']));

    $this->travel(4)->minutes();

    expect($this->stored->fresh(($this->ask)(['Brood']))->items)->toBe(['Melk']);

    $this->travel(2)->minutes();

    expect($this->stored->fresh(($this->ask)(['Brood']))->items)->toBe(['Brood'])
        ->and($this->asked)->toBe(2);
});

it('keeps the last answer with the error while Home Assistant fails, until it is too old', function () {
    $this->stored->fresh(($this->ask)(['Melk']));

    $this->travel(30)->minutes();

    $fail = fn () => throw new HomeAssistantException('Home Assistant is down.');

    expect($this->stored->fresh($fail)->items)->toBe(['Melk'])
        ->and($this->stored->lastError()['message'])->toBe('Home Assistant is down.');

    $this->travel(61)->minutes();

    expect($this->stored->fresh($fail))->toBeNull();

    $this->stored->fresh(($this->ask)(['Brood']));

    expect($this->stored->lastError())->toBeNull();
});
