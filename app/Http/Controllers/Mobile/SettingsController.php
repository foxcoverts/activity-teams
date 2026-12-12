<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function __invoke(Request $request): View
    {
        return view('mobile.settings', [
            'title' => __('Settings'),
            'tab' => 'more',
            'backUrl' => route('mobile.more'),
        ]);
    }
}
