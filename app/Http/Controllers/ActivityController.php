<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ActivityController extends Controller
{
    /**
     * Refresh the server-side idle timestamp after a real user interaction.
     *
     * The client calls this only for mouse/keyboard/touch input, never for
     * background polling, so an unattended browser still times out.
     */
    public function ping(Request $request): Response
    {
        $request->session()->put('last_real_activity_at', time());

        return response()->noContent();
    }
}
