{{--
    Idle session warning.

    Included on every authenticated page except the kiosk display. After
    `idle.timeout_minutes` without real user input, a modal shows a live
    countdown (idle.warning_seconds); when it reaches zero the account is
    signed out. Background polling does not count as input.
--}}

<style>
    #sevs-idle-overlay[hidden] {
        display: none !important;
    }

    #sevs-idle-overlay {
        position: fixed;
        inset: 0;
        z-index: 2147483647;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 16px;
        background: rgba(15, 23, 42, 0.6);
        font-family: system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif;
    }

    #sevs-idle-dialog {
        width: min(420px, 100%);
        padding: 28px;
        border-radius: 14px;
        background: #ffffff;
        color: #0f172a;
        box-shadow: 0 24px 60px rgba(0, 0, 0, 0.35);
        text-align: center;
    }

    #sevs-idle-title {
        margin: 0 0 10px;
        font-size: 1.25rem;
        font-weight: 700;
        color: #b91c1c;
    }

    #sevs-idle-message {
        margin: 0;
        font-size: 1rem;
        line-height: 1.5;
    }

    #sevs-idle-countdown {
        font-variant-numeric: tabular-nums;
        font-size: 1.15em;
        color: #b91c1c;
    }

    #sevs-idle-hint {
        margin: 10px 0 22px;
        font-size: 0.85rem;
        color: #64748b;
    }

    #sevs-idle-dialog .sevs-idle-actions {
        display: flex;
        gap: 10px;
        justify-content: center;
        flex-wrap: wrap;
    }

    #sevs-idle-dialog button {
        min-width: 130px;
        padding: 10px 18px;
        border-radius: 8px;
        border: 0;
        font-size: 0.95rem;
        font-weight: 600;
        cursor: pointer;
    }

    #sevs-idle-stay {
        background: #15803d;
        color: #ffffff;
    }

    #sevs-idle-stay:hover {
        background: #166534;
    }

    #sevs-idle-logout {
        background: #e2e8f0;
        color: #0f172a;
    }

    #sevs-idle-logout:hover {
        background: #cbd5e1;
    }

    html.dark #sevs-idle-dialog {
        background: #1e293b;
        color: #f1f5f9;
    }

    html.dark #sevs-idle-hint {
        color: #94a3b8;
    }

    html.dark #sevs-idle-logout {
        background: #334155;
        color: #f1f5f9;
    }
</style>

<div id="sevs-idle-overlay" hidden>
    <div id="sevs-idle-dialog" role="alertdialog" aria-modal="true"
         aria-labelledby="sevs-idle-title" aria-describedby="sevs-idle-message">
        <h2 id="sevs-idle-title">User is inactive</h2>
        <p id="sevs-idle-message">
            This account will automatically log out in
            <strong id="sevs-idle-countdown">1:00</strong>.
        </p>
        <p id="sevs-idle-hint">Move the mouse, scroll, or press any key to stay signed in.</p>
        <div class="sevs-idle-actions">
            <button type="button" id="sevs-idle-stay">Stay signed in</button>
            <button type="button" id="sevs-idle-logout">Log out now</button>
        </div>
    </div>
</div>

<form id="sevs-idle-logout-form" action="{{ route('logout') }}" method="POST" hidden>
    @csrf
</form>

<script>
    (function () {
        'use strict';

        if (window.__sevsIdleTimer) {
            return;
        }
        window.__sevsIdleTimer = true;

        var IDLE_TIMEOUT_MS = {{ max(1, (int) config('idle.timeout_minutes', 15)) * 60 * 1000 }};
        var WARNING_MS = {{ max(0, (int) config('idle.warning_seconds', 60)) * 1000 }};
        var PING_INTERVAL_MS = 30 * 1000;
        var KIOSK_FRESH_MS = 15 * 1000;

        var KIOSK_HEARTBEAT_KEY = 'sevs_kiosk_active_at';
        var ACTIVITY_KEY = 'sevs_last_activity_at';

        var PING_URL = @json(route('activity.ping'));
        var LOGIN_URL = @json(route('login'));
        var CSRF_TOKEN = @json(csrf_token());

        var overlay = document.getElementById('sevs-idle-overlay');
        var countdownEl = document.getElementById('sevs-idle-countdown');
        var stayButton = document.getElementById('sevs-idle-stay');
        var logoutButton = document.getElementById('sevs-idle-logout');
        var logoutForm = document.getElementById('sevs-idle-logout-form');

        if (!overlay || !countdownEl || !logoutForm) {
            return;
        }

        var lastActivityAt = Date.now();
        var lastPingAt = Date.now();
        var lastBroadcastAt = 0;
        var warningVisible = false;
        var loggingOut = false;

        // An automatic page refresh must not reset the idle countdown.
        var autoRefreshReload = false;

        try {
            var autoRefreshMarker = parseInt(window.sessionStorage.getItem('sevs:auto_refresh') || '0', 10);
            autoRefreshReload = autoRefreshMarker > 0 && (Date.now() - autoRefreshMarker) < 10000;
            window.sessionStorage.removeItem('sevs:auto_refresh');
        } catch (e) {
            // Storage may be unavailable; treat it as a normal page load.
        }

        if (autoRefreshReload) {
            lastActivityAt = sharedActivityAt() || lastActivityAt;
        }

        function readStorage(key) {
            try {
                return window.localStorage.getItem(key);
            } catch (e) {
                return null;
            }
        }

        function writeStorage(key, value) {
            try {
                window.localStorage.setItem(key, value);
            } catch (e) {
                // Private mode / storage disabled; timers still work per tab.
            }
        }

        function kioskIsOpen() {
            var raw = readStorage(KIOSK_HEARTBEAT_KEY);
            var at = raw ? (parseInt(raw, 10) || 0) : 0;

            return at > 0 && (Date.now() - at) < KIOSK_FRESH_MS;
        }

        function sharedActivityAt() {
            var raw = readStorage(ACTIVITY_KEY);
            var at = raw ? (parseInt(raw, 10) || 0) : 0;

            return at > 0 && at <= Date.now() ? at : 0;
        }

        function broadcastActivity(now) {
            // Storage writes are synchronous; one per second is plenty for
            // keeping sibling tabs in sync.
            if (now - lastBroadcastAt < 1000) {
                return;
            }

            lastBroadcastAt = now;
            writeStorage(ACTIVITY_KEY, String(now));
        }

        function formatCountdown(seconds) {
            var total = Math.max(0, seconds);
            var minutes = Math.floor(total / 60);
            var secs = total % 60;

            return minutes + ':' + (secs < 10 ? '0' + secs : secs);
        }

        function renderCountdown(seconds) {
            countdownEl.textContent = formatCountdown(seconds);
        }

        function showWarning(remainingMs) {
            if (!warningVisible) {
                warningVisible = true;
                overlay.hidden = false;
            }

            renderCountdown(Math.ceil(Math.max(0, remainingMs) / 1000));
        }

        function hideWarning() {
            if (warningVisible) {
                warningVisible = false;
                overlay.hidden = true;
            }
        }

        function logout() {
            if (loggingOut) {
                return;
            }

            loggingOut = true;
            hideWarning();

            if (logoutForm) {
                logoutForm.submit();
            } else {
                window.location.href = LOGIN_URL;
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

            fetch(PING_URL, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': CSRF_TOKEN,
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                credentials: 'same-origin',
                keepalive: true
            }).catch(function () {
                // Network hiccup; the server-side timestamp is only a backstop.
            });
        }

        function recordActivity(event) {
            if (loggingOut) {
                return;
            }

            var now = Date.now();

            // The tab may have been throttled or restored from cache, so the
            // browser timer may not have fired. If the full idle window has
            // already passed, sign out instead of silently extending it.
            if (now - lastActivityAt >= IDLE_TIMEOUT_MS + WARNING_MS) {
                if (event && event.cancelable) {
                    event.preventDefault();
                    event.stopPropagation();
                }

                logout();
                return;
            }

            lastActivityAt = now;
            broadcastActivity(now);
            hideWarning();
            pingServer();
        }

        function tick() {
            if (loggingOut) {
                return;
            }

            var sharedActivity = sharedActivityAt();

            if (sharedActivity > lastActivityAt) {
                lastActivityAt = sharedActivity;
                hideWarning();
            }

            var idleFor = Date.now() - lastActivityAt;

            if (idleFor < IDLE_TIMEOUT_MS) {
                hideWarning();
                return;
            }

            var remainingMs = (IDLE_TIMEOUT_MS + WARNING_MS) - idleFor;

            if (remainingMs <= 0) {
                logout();
                return;
            }

            showWarning(remainingMs);
        }

        var activityEvents = ['mousemove', 'mousedown', 'keydown', 'wheel', 'scroll', 'touchstart', 'pointerdown', 'click'];

        activityEvents.forEach(function (eventName) {
            // Keep the high-frequency movement/scroll listeners passive, but
            // allow clicks/keys to be cancelled if the timeout already ran.
            var passive = eventName === 'mousemove' || eventName === 'wheel' || eventName === 'scroll';

            document.addEventListener(eventName, recordActivity, { capture: true, passive: passive });
        });

        stayButton.addEventListener('click', function () {
            lastActivityAt = Date.now();
            lastPingAt = 0;
            pingServer();
            hideWarning();
        });

        logoutButton.addEventListener('click', logout);

        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) {
                tick();
            }
        });

        window.addEventListener('focus', tick);
        window.addEventListener('pageshow', tick);

        window.setInterval(tick, 1000);
    })();
</script>
