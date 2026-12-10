<?php

namespace App\Http\Controllers;

use App\Services\ClickTracker;
use Illuminate\Http\Request;

class TrackController extends Controller
{
    public function __invoke(string $code, Request $request, ClickTracker $tracker)
    {
        $target = $tracker->hit($code, $request);
        abort_unless($target, 404);
        return redirect()->away($target, 302)->header('Cache-Control', 'no-store');
    }
}
