<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs out users who have been inactive for too long.
 *
 * The browser timer (partials/idle-logout.blade.php) handles the warning and
 * countdown, while this middleware is the server-side backstop. Activity is
 * measured from "real" interactions only: background polling requests are
 * XHR/JSON and therefore do not refresh the timestamp.
 *
 * The kiosk display is special:
 *  - it polls continuously, so those requests refresh a short-lived
 *    "kiosk is open" marker instead of the real activity timestamp;
 *  - while that marker is fresh, no tab is signed out (otherwise leaving a
 *    dashboard tab open in the background would kill the kiosk session);
 *  - the kiosk itself never signs out. Its own script signs out when the
 *    user tries to leave it after being idle.
 */
class EnforceIdleTimeout
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            return $next($request);
        }

        $session = $request->session();

        if ($request->routeIs(...config('idle.exempt_routes', []))) {
            // Keep the kiosk display itself from being auto-signed out, but do
            // not treat its polling as real user interaction.
            $session->put('kiosk_active_until', time() + 30);

            return $next($request);
        }

        if ($request->routeIs('logout', 'activity.ping')) {
            return $next($request);
        }

        $limit = ((int) config('idle.timeout_minutes', 15) * 60)
            + (int) config('idle.warning_seconds', 60);
        $lastActivity = $session->get('last_real_activity_at');

        if (is_numeric($lastActivity) && (time() - (int) $lastActivity) >= $limit) {
            return $this->signOut($session);
        }

        // A full page load or a traditional form submission means the user is
        // present. Polling endpoints use XHR/JSON, so they must not extend the
        // session while somebody is away from the desk.
        if (! $request->ajax() && ! $request->expectsJson()) {
            $session->put('last_real_activity_at', time());
        }

        return $next($request);
    }

    private function signOut($session): Response
    {
        Auth::logout();
        $session->invalidate();
        $session->regenerateToken();

        return redirect()
            ->route('login')
            ->with('success', 'You were signed out because this account was inactive.');
    }
}
