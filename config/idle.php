<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Idle Timeout
    |--------------------------------------------------------------------------
    |
    | Minutes without any real user interaction (mouse, keyboard, touch) before
    | the inactivity warning appears. Background polling (dashboards, live
    | feeds, kiosk polls) does not count as activity.
    |
    */

    'timeout_minutes' => (int) env('IDLE_TIMEOUT_MINUTES', 15),

    /*
    |--------------------------------------------------------------------------
    | Warning Countdown
    |--------------------------------------------------------------------------
    |
    | Seconds the user has to respond to the warning before the account is
    | signed out. The client shows a live countdown; the server uses
    | timeout_minutes + this value as a backstop.
    |
    */

    'warning_seconds' => (int) env('IDLE_WARNING_SECONDS', 60),

    /*
    |--------------------------------------------------------------------------
    | Exempt Routes
    |--------------------------------------------------------------------------
    |
    | Routes that must stay reachable while unattended. The kiosk display is
    | used to verify students all day, so it is never signed out by the idle
    | timer. Leaving the kiosk still hits the normal server-side check.
    |
    */

    'exempt_routes' => [
        'guard.kiosk',
        'guard.kiosk.latest',
    ],

];
