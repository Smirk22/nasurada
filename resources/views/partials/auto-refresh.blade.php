<script>
    (function () {
        'use strict';

        if (window.__sevsAutoRefresh) {
            return;
        }

        window.__sevsAutoRefresh = true;

        // The idle timeout relies on storage to survive an automatic reload.
        // If storage is unavailable, leave refreshing to the user.
        try {
            localStorage.setItem('sevs:auto_refresh_test', '1');
            localStorage.removeItem('sevs:auto_refresh_test');
            sessionStorage.setItem('sevs:auto_refresh_test', '1');
            sessionStorage.removeItem('sevs:auto_refresh_test');
        } catch (e) {
            return;
        }

        const REFRESH_INTERVAL_MS = 15000;
        const SCROLL_KEY_PREFIX = 'sevs:scroll:';
        const scrollKey = SCROLL_KEY_PREFIX + window.location.pathname + window.location.search;

        let dirty = false;
        let reloading = false;
        let hiddenAt = document.hidden ? Date.now() : null;

        function isFormControl(element) {
            return element && ['INPUT', 'SELECT', 'TEXTAREA'].includes(element.tagName);
        }

        function hasOpenOverlay() {
            const idleOverlay = document.getElementById('sevs-idle-overlay');

            return document.querySelector('.modal.show') !== null
                || document.querySelector('.fixed.inset-0:not(.hidden)') !== null
                || document.querySelector('.rfid-dropdown:not(.d-none)') !== null
                || document.querySelector('.id-type-list:not([hidden])') !== null
                || document.querySelector('.dropdown-menu.show') !== null
                || (idleOverlay !== null && !idleOverlay.hidden);
        }

        function hasPendingSelection() {
            const rfidInput = Array.from(document.querySelectorAll('input[name="rfid_tag"]'))
                .find(function (input) {
                    return input.value.trim() !== '' && input.offsetParent !== null;
                });

            if (rfidInput) {
                return true;
            }

            const selectedStudent = document.getElementById('selected_student_card');

            if (selectedStudent !== null
                && !selectedStudent.classList.contains('d-none')
                && selectedStudent.offsetParent !== null) {
                return true;
            }

            const idTypeInput = document.querySelector('input[name="id_type"]');

            return idTypeInput !== null && idTypeInput.value.trim() !== '';
        }

        function canReload() {
            return !document.hidden
                && !reloading
                && !dirty
                && !hasOpenOverlay()
                && !hasPendingSelection()
                && !isFormControl(document.activeElement);
        }

        function reloadPage() {
            if (!canReload()) {
                return;
            }

            reloading = true;

            try {
                sessionStorage.setItem('sevs:auto_refresh', String(Date.now()));
                sessionStorage.setItem(scrollKey, String(window.scrollY));
            } catch (e) {
                // Storage may be unavailable; reloading still works.
            }

            window.location.reload();
        }

        // Any interaction with a form field means the page may contain
        // unsaved input, so leave it alone until the form is submitted.
        document.addEventListener('input', function (event) {
            if (isFormControl(event.target)) {
                dirty = true;
            }
        }, true);

        document.addEventListener('change', function (event) {
            if (isFormControl(event.target)) {
                dirty = true;
            }
        }, true);

        document.addEventListener('click', function (event) {
            if (event.target.closest('[data-bs-dismiss="modal"], [onclick*="closeModal"], [onclick*="closeSaModal"]')) {
                window.setTimeout(function () {
                    dirty = false;
                }, 0);
            }
        }, true);

        document.addEventListener('submit', function (event) {
            window.setTimeout(function () {
                if (!event.defaultPrevented) {
                    dirty = false;
                }
            }, 0);
        }, true);

        document.addEventListener('reset', function () {
            dirty = false;
        }, true);

        // A closed modal is no longer being edited, so allow refreshes again.
        document.querySelectorAll('.modal').forEach(function (modal) {
            modal.addEventListener('hidden.bs.modal', function () {
                dirty = false;
            });
        });

        // Refresh as soon as the user returns to a tab that was left open.
        document.addEventListener('visibilitychange', function () {
            if (document.hidden) {
                hiddenAt = Date.now();

                return;
            }

            if (hiddenAt && Date.now() - hiddenAt > 2000) {
                reloadPage();
            }

            hiddenAt = null;
        });

        try {
            const savedScroll = sessionStorage.getItem(scrollKey);

            if (savedScroll !== null) {
                sessionStorage.removeItem(scrollKey);

                const scrollY = parseInt(savedScroll, 10);

                if (!Number.isNaN(scrollY)) {
                    window.scrollTo(0, scrollY);
                    window.addEventListener('load', function () {
                        window.scrollTo(0, scrollY);
                    }, { once: true });
                }
            }
        } catch (e) {
            // Storage may be unavailable; no scroll restoration.
        }

        window.setInterval(reloadPage, REFRESH_INTERVAL_MS);
    })();
</script>
