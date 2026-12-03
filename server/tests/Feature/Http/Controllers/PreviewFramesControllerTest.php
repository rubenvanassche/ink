<?php

use App\Frame\Actions\RenderFrameAction;
use App\Frame\Rendering\RenderedFrame;

it('shows the design, the screen render and both ink previews', function () {
    fakeRenders();

    $this->get(route('preview.frames.show', '2027-02-07_1000_gewone-dag'))
        ->assertOk()
        ->assertSee(route('preview.design.show', '2027-02-07_1000_gewone-dag'), false)
        ->assertSee('2027-02-07_1000_gewone-dag/default/screen.png', false)
        ->assertSee('2027-02-07_1000_gewone-dag/default/ink.png', false)
        ->assertSee('2027-02-07_1000_gewone-dag/default/ink-adapted.png', false)
        ->assertSee('people/portrait-woman-close-smiling.jpg', false);
});

it('renders the chosen photo', function () {
    $this->mock(RenderFrameAction::class)
        ->shouldReceive('execute')
        ->withArgs(fn (string $slug, array $options = [], ?string $photo = null) => $photo === 'foto-07.jpg')
        ->once()
        ->andReturn(new RenderedFrame('2027-02-07_1000_gewone-dag/other'));

    $this->get(route('preview.frames.show', ['scenario' => '2027-02-07_1000_gewone-dag', 'photo' => 'foto-07.jpg']))->assertOk();
});

it('refuses a photo that is not a sample photo', function () {
    fakeRenders();

    $this->get(route('preview.frames.show', ['scenario' => '2027-02-07_1000_gewone-dag', 'photo' => '../../.env']))
        ->assertRedirect();
});

it('returns not found for an unknown scenario', function () {
    fakeRenders();

    $this->get(route('preview.frames.show', 'does-not-exist'))->assertNotFound();
});
