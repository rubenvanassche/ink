<?php

it('shows every named mix with its best level', function () {
    $this->artisan('ink-mixes')
        ->expectsOutputToContain('red/yellow 4/16')
        ->expectsOutputToContain('Every configured level is the best level for its pair.')
        ->assertSuccessful();
});

it('warns when a configured level is no longer the best', function () {
    config(['inks.mixes.orange.level' => 12]);

    $this->artisan('ink-mixes')
        ->expectsOutputToContain('1 configured levels differ from the best level.')
        ->assertSuccessful();
});
