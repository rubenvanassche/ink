<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class PreviewBandsController extends Controller
{
    public function index(): View
    {
        return view('preview.bands');
    }
}
