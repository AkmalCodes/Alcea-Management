<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class HomeController extends Controller
{
    /** Public landing page. Login and register open from here as pop-ups. */
    public function view(): View
    {
        return view('home');
    }
}
