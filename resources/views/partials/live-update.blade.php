<script>
    (function () {
        'use strict';

        if (window.__sevsLiveUpdate) {
            return;
        }

        window.__sevsLiveUpdate = true;

        const REFRESH_INTERVAL_MS = 3000;
        let inFlight = false;

        function isRegionBusy(region) {
            if (region.querySelector('.modal.show')) {
                return true;
            }

            const active = document.activeElement;

            return !!(active && active !== document.body && region.contains(active));
        }

        async function refreshLiveRegions() {
            if (document.hidden || inFlight) {
                return;
            }

            if (!document.querySelector('[data-live-region]')) {
                return;
            }

            inFlight = true;

            try {
                const response = await fetch(window.location.href, {
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'text/html'
                    },
                    cache: 'no-store',
                    credentials: 'same-origin'
                });

                if (response.redirected) {
                    window.location.reload();
                    return;
                }

                if (!response.ok) {
                    return;
                }

                const html = await response.text();
                const freshDocument = new DOMParser().parseFromString(html, 'text/html');
                const freshRegions = new Map();

                freshDocument.querySelectorAll('[data-live-region]').forEach(function (element) {
                    freshRegions.set(element.getAttribute('data-live-region'), element);
                });

                document.querySelectorAll('[data-live-region]').forEach(function (current) {
                    if (isRegionBusy(current)) {
                        return;
                    }

                    const key = current.getAttribute('data-live-region');
                    const fresh = freshRegions.get(key);

                    if (!fresh) {
                        return;
                    }

                    if (current.innerHTML !== fresh.innerHTML) {
                        const scrollPositions = [];
                        current.querySelectorAll('*').forEach(function (element, index) {
                            if (element.scrollTop > 0 || element.scrollLeft > 0) {
                                scrollPositions.push({
                                    index: index,
                                    top: element.scrollTop,
                                    left: element.scrollLeft
                                });
                            }
                        });

                        const regionScrollTop = current.scrollTop;
                        const regionScrollLeft = current.scrollLeft;

                        current.innerHTML = fresh.innerHTML;

                        current.scrollTop = regionScrollTop;
                        current.scrollLeft = regionScrollLeft;

                        const updatedElements = current.querySelectorAll('*');
                        scrollPositions.forEach(function (position) {
                            const element = updatedElements[position.index];
                            if (element) {
                                element.scrollTop = position.top;
                                element.scrollLeft = position.left;
                            }
                        });
                    }
                });

                if (window.__sevsCharts) {
                    document.querySelectorAll('canvas[data-live-chart]').forEach(function (canvas) {
                        const chartKey = canvas.getAttribute('data-live-chart');
                        const freshCanvas = freshDocument.querySelector('canvas[data-live-chart="' + chartKey + '"]');
                        const chart = window.__sevsCharts[chartKey];

                        if (!freshCanvas || !chart) {
                            return;
                        }

                        try {
                            const labels = JSON.parse(freshCanvas.getAttribute('data-chart-labels') || 'null');
                            const data = JSON.parse(freshCanvas.getAttribute('data-chart-data') || 'null');
                            let changed = false;

                            if (Array.isArray(labels) && JSON.stringify(chart.data.labels) !== JSON.stringify(labels)) {
                                chart.data.labels = labels;
                                changed = true;
                            }

                            if (Array.isArray(data)
                                && chart.data.datasets
                                && chart.data.datasets[0]
                                && JSON.stringify(chart.data.datasets[0].data) !== JSON.stringify(data)) {
                                chart.data.datasets[0].data = data;
                                changed = true;
                            }

                            if (changed) {
                                chart.update();
                            }
                        } catch (error) {
                            // Ignore malformed chart data.
                        }
                    });
                }
            } catch (error) {
                // Network hiccup; the next tick retries.
            } finally {
                inFlight = false;
            }
        }

        window.setInterval(refreshLiveRegions, REFRESH_INTERVAL_MS);

        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) {
                refreshLiveRegions();
            }
        });
    })();
</script>
