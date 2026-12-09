<?php

namespace App\Http\Controllers;

use App\Models\HiddenPhoto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/*
 * The "never show this photo" button of the photo page and its undo. The flag hides a photo
 * from the frame; it stays in the album and on the photo page.
 */
class HiddenPhotosController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $key = $request->validate(['key' => ['required', 'string', 'max:255']])['key'];

        HiddenPhoto::query()->firstOrCreate(['key' => $key], ['hidden_at' => now()]);

        return redirect()->to(route('preview.photos.index').'#'.$this->anchor($key));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $key = $request->validate(['key' => ['required', 'string', 'max:255']])['key'];

        HiddenPhoto::query()->where('key', $key)->delete();

        return redirect()->to(route('preview.photos.index').'#'.$this->anchor($key));
    }

    private function anchor(string $key): string
    {
        return 'photo-'.substr(md5($key), 0, 12);
    }
}
