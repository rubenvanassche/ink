<?php

it('shows the year in a frame, the choices and every rule', function () {
    $this->get(route('preview.year.show', ['year' => 2027, 'weather' => 'snow', 'day' => '2027-01-14']))
        ->assertOk()
        ->assertSee('Date cards of 2027')
        ->assertSee(route('dateCardYear', ['year' => 2027, 'weather' => 'snow', 'theme' => 'ink']))
        ->assertSee(route('dateCardYear', ['year' => 2027, 'weather' => 'snow', 'day' => '2027-01-14', 'theme' => 'ink']))
        ->assertSee('Thursday 14 January 2027 with each weather')
        ->assertSee('Easter Sunday')
        ->assertSee('first Sunday of April')
        ->assertSee('<option value="snow" selected>', false);
});

it('links to itself from the navigation', function () {
    $this->get(route('preview.year.show'))
        ->assertOk()
        ->assertSee('<a href="'.route('preview.year.show').'">Year</a>', false);
});
