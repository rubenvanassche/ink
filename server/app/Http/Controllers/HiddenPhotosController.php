<?php

namespace App\Http\Controllers;

use App\Models\Photo;
use Illuminate\Http\RedirectResponse;

/*
 * The "never show this photo" button of the photo page and its undo. A hidden photo stays in
 * the album and on the photo page.
 */
class HiddenPhotosController extends Controller
{
    public function store(Photo $photo): RedirectResponse
    {
        $photo->update(['hidden' => true]);

        return redirect()->to(route('preview.photos.index')."#photo-{$photo->id}");
    }

    public function destroy(Photo $photo): RedirectResponse
    {
        $photo->update(['hidden' => false]);

        return redirect()->to(route('preview.photos.index')."#photo-{$photo->id}");
    }
}
