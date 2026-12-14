<?php

use App\DataDisk\Actions\ApplyConfigFileAction;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

it('is linked from every preview page', function () {
    $this->get(route('preview.index'))->assertSee(route('preview.configFile.show'), false);
});

it('shows the file, its state and the value in effect of every key', function () {
    writeConfigFile(<<<'YAML'
# Our frame
schedule:
  first_hour: 6
calendars:
  - entity: calendar.home
    label: Home
    colour: blue
YAML);

    $this->get(route('preview.configFile.show'))
        ->assertOk()
        ->assertSeeInOrder(['File', 'config.yaml', config('frame.data_path')])
        ->assertSeeInOrder(['State', 'Valid'])
        ->assertSeeInOrder(['Ignored keys', 'None'])
        ->assertSee('# Our frame')
        ->assertSeeInOrder(['schedule.first_hour', '6', 'config.yaml'])
        ->assertSeeInOrder(['schedule.last_hour', '23', 'default'])
        ->assertSeeTextInOrder(['calendars', '[{ entity: calendar.home, label: Home, colour: blue }]', 'config.yaml'])
        ->assertSeeTextInOrder(['garbage.ignore', '[]', 'default']);
});

it('shows the values of the last valid version while the file has errors', function () {
    writeConfigFile("schedule:\n  first_hour: 6\n");
    writeConfigFile("schedule:\n  first_hour: 30\n");

    $this->get(route('preview.configFile.show'))
        ->assertSee('Not valid, the last valid version applies.')
        ->assertSee('schedule.first_hour')
        ->assertSee('The file has errors, so these values come from the last valid version.')
        ->assertSeeInOrder(['schedule.first_hour', '6', 'last valid version'])
        ->assertSeeText('first_hour: 30');
});

it('lists the ignored keys in full on this page and links to it from the others', function () {
    writeConfigFile("battery:\n  cutoff_mv: 3300\nstorage:\n  keep_weeks: 4\n");

    $this->get(route('preview.configFile.show'))
        ->assertSeeInOrder(['Ignored keys', '2 keys the server does not know', 'battery.cutoff_mv is not a key', 'storage.keep_weeks is not a key'])
        ->assertDontSee('config.yaml has 2 keys the server ignores.');

    $this->get(route('preview.index'))
        ->assertSee('config.yaml has 2 keys the server ignores.')
        ->assertDontSee('battery.cutoff_mv');
});

it('says how to create a missing config.yaml', function () {
    File::deleteDirectory(config('frame.data_path'));

    $this->get(route('preview.configFile.show'))
        ->assertOk()
        ->assertSee('There is no config.yaml.');
});

it('never shows the code of an album link', function (string $yaml) {
    writeConfigFile($yaml);

    foreach ([route('preview.configFile.show'), route('preview.index')] as $page) {
        $this->get($page)
            ->assertOk()
            ->assertDontSee('AbCdEfGhIjKlMnOp')
            ->assertDontSee('QrStUvWxYz012345')
            ->assertDontSee('B0aBcDeFgHiJkL');
    }

    $this->get(route('preview.configFile.show'))->assertSeeText('https://photos.icloud.com/shared/album/…');
})->with([
    'valid, with a link in a comment' => "photos:\n  albums:\n    - https://photos.icloud.com/shared/album/AbCdEfGhIjKlMnOp\n    - 'https://photos.icloud.com/shared/album/QrStUvWxYz012345/'\n    # - https://photos.icloud.com/shared/album/QrStUvWxYz012345\n",
    'a link of the older form' => "photos:\n  albums:\n    - https://www.icloud.com/sharedalbum/#B0aBcDeFgHiJkL\n    - https://photos.icloud.com/shared/album/AbCdEfGhIjKlMnOp\n",
    'broken YAML next to the link' => "photos:\n  albums:\n    - https://photos.icloud.com/shared/album/AbCdEfGhIjKlMnOp\n   - [https://photos.icloud.com/shared/album/QrStUvWxYz012345\n",
]);

it('shows the number of albums in effect', function () {
    configureAlbums('AbCdEfGhIjKlMnOp', 'QrStUvWxYz012345');

    $this->get(route('preview.configFile.show'))
        ->assertSeeText("['https://photos.icloud.com/shared/album/…', 'https://photos.icloud.com/shared/album/…']  # 2 albums");
});

it('shows HTML in the file and in the values as text', function () {
    writeConfigFile(<<<'YAML'
# <script>alert('comment')</script>
calendars:
  - entity: calendar.home
    label: <b>Home</b>
    colour: blue
YAML);

    $this->get(route('preview.configFile.show'))
        ->assertOk()
        ->assertDontSee('<script>alert', false)
        ->assertDontSee('<b>Home</b>', false)
        ->assertSee("&lt;script&gt;alert('comment')&lt;/script&gt;", false)
        ->assertSee('&lt;b&gt;Home&lt;/b&gt;', false)
        ->assertDontSee('&amp;lt;', false);
});

it('documents every key config.yaml accepts and no other key', function () {
    writeConfigFile('');

    preg_match_all('/data-key="([^"]+)"/', $this->get(route('preview.configFile.show'))->getContent(), $matches);

    $keys = collect(app(ApplyConfigFileAction::class)->rules())
        ->keys()
        ->reject(fn (string $key) => Str::endsWith($key, '.*'))
        ->sort()
        ->values()
        ->all();

    expect(collect($matches[1])->sort()->values()->all())->toBe($keys);
});
