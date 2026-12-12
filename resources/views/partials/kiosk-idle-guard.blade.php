{{--
    Kiosk idle guard.

    The kiosk is a verification display and polls continuously, so it must
    never sign itself out. It still records real interaction (clicks/keys) so
    a guard who just used it can leave normally. Once it has been untouched
    for the idle timeout, any attempt to leave the kiosk (back button, link,
    Escape) signs the account out and lands on the login page. The kiosk is
    meant to run fullscreen, so those are the ways a user can leave it.
--}}

<form id="sevs-kiosk-logout-form" action="{{ route('logout') }}" method="POST" hidden>
    @csrf
</form>

<script>
    (function () {
        'use strict';

        if (window.__sevsKioskGuard) {
            return;
        }
        window.__sevsKioskGuard = true;

        var IDLE_TIMEOUT_MS = {{ max(1, (int) config('idle.timeout_minutes', 15)) * 60 * 1000 }};
        var PING_INTERVAL_MS = 30 * 1000;
        var KIOSK_HEARTBEAT_MS = 5 * 1000;

        var KIOSK_HEARTBEAT_KEY = 'sevs_kiosk_active_at';

        var PING_URL = @json(route('activity.ping'));
        var LOGIN_URL = @json(route('login'));
        var CSRF_TOKEN = @json(csrf_token());
        var logoutForm = document.getElementById('sevs-kiosk-logout-form');

        var lastActivityAt = Date.now();
        var lastPingAt = Date.now();
        var locked = false;
        var loggingOut = false;

        function postJson(url) {
            return fetch(url, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': CSRF_TOKEN,
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                credentials: 'same-origin',
                keepalive: true
            });
        }

        // Tells the other tabs in this browser that the kiosk is open, so
        // their idle timers leave the session alone while it verifies
        // students. Closing the tab stops the heartbeat; the value goes stale
        // after a few seconds and the other timers resume.
        function kioskHeartbeat() {
            try {
                window.localStorage.setItem(KIOSK_HEARTBEAT_KEY, String(Date.now()));
            } catch (e) {
                // Storage disabled; the server-side kiosk marker still works.
            }
        }

        function pingServer() {
            if (loggingOut) {
                return;
            }

            var now = Date.now();

            if (now - lastPingAt < PING_INTERVAL_MS) {
                return;
            }

            lastPingAt = now;

            postJson(PING_URL).catch(function () {
                // The kiosk keeps working; the server timestamp is a backstop.
            });
        }

        // The kiosk itself never signs out; it only locks itself so that any
        // attempt to leave after the timeout goes to the login page.
        function markLockedIfIdle() {
            if (!locked && Date.now() - lastActivityAt >= IDLE_TIMEOUT_MS) {
                locked = true;
            }

            return locked;
        }

        function recordKioskActivity() {
            // Once the kiosk has been idle for the full timeout it stays
            // locked for the rest of this page's life. Lock before recording
            // so the first click/keystroke after the timeout cannot silently
            // reset the clock and resurrect the session.
            if (loggingOut) {
                return;
            }

            if (markLockedIfIdle()) {
                return;
            }

            lastActivityAt = Date.now();
            pingServer();
        }

        function logout() {
            if (loggingOut) {
                return;
            }

            loggingOut = true;

            if (logoutForm) {
                logoutForm.submit();
            } else {
                window.location.href = LOGIN_URL;
            }
        }

        // Only deliberate interaction counts on the kiosk; pointer movement
        // across an unattended display should not keep the account alive.
        ['mousedown', 'keydown', 'touchstart', 'click'].forEach(function (eventName) {
            document.addEventListener(eventName, recordKioskActivity, { capture: true, passive: true });
        });

        kioskHeartbeat();
        window.setInterval(kioskHeartbeat, KIOSK_HEARTBEAT_MS);
        window.setInterval(markLockedIfIdle, 1000);

        // Escape is normally used to leave fullscreen. Once the kiosk has
        // been idle for too long, treat it as an attempt to leave.
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && markLockedIfIdle()) {
                event.preventDefault();
                logout();
            }
        }, true);

        // Leaving through a link while locked: sign out instead.
        document.addEventListener('click', function (event) {
            var link = event.target && event.target.closest ? event.target.closest('a[href], area[href]') : null;

            if (!link) {
                return;
            }

            if (markLockedIfIdle()) {
                event.preventDefault();
                event.stopPropagation();
                logout();
            }
        }, true);

        // Browser back/forward while locked: sign out instead of restoring
        // the previous page.
        window.addEventListener('popstate', function () {
            if (markLockedIfIdle()) {
                logout();
            }
        });
    })();
</script>
