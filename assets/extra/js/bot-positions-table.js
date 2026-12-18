/*
 * Positions explorer — AJAX panel updates, not a whole-page reload.
 * The server filters by status and exchange BEFORE 20-row pagination.
 * The same Blade partial is used for initial load and AJAX results.
 * No trading endpoints or mutating requests are used here.
 */
(function () {
    'use strict';

    function ready(callback) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', callback, { once: true });
        } else {
            callback();
        }
    }

    function init(region, environment) {
        if (!region || region.dataset.botPositionsReady === '1') return null;
        region.dataset.botPositionsReady = '1';
        const win = environment || window;
        const basePath = new URL(win.location.href).pathname;
        let inFlight = null;
        let generation = 0;
        let renderedUrl = win.location.href;

        function acceptUrl(raw) {
            const next = new URL(raw, win.location.href);
            const current = new URL(win.location.href);
            // Do not turn foreign or cross-route hyperlinks into AJAX requests.
            return next.origin === current.origin && next.pathname === basePath ? next : null;
        }

        function removeError() {
            const old = region.querySelector('[data-bot-positions-error]');
            if (old) old.remove();
        }

        function showError() {
            removeError();
            const error = document.createElement('div');
            error.setAttribute('data-bot-positions-error', '');
            error.setAttribute('role', 'alert');
            error.className = 'alert alert-warning m-3';
            error.textContent = 'Unable to load positions. Your current results are unchanged. Please try again.';
            region.prepend(error);
        }

        async function load(url, addHistory = true) {
            const next = acceptUrl(url);
            if (!next) return false;
            if (inFlight) inFlight.abort();
            const controller = new AbortController();
            inFlight = controller;
            const thisGeneration = ++generation;
            removeError();
            region.setAttribute('aria-busy', 'true');
            try {
                const response = await win.fetch(next.toString(), {
                    method: 'GET', credentials: 'same-origin', cache: 'no-store',
                    signal: controller.signal,
                    headers: { 'Accept': 'text/html', 'X-PSLab-Positions': 'fragment' },
                });
                if (!response.ok) throw new Error('Positions request failed');
                const markup = await response.text();
                if (thisGeneration !== generation || controller.signal.aborted) return false;
                const parsed = new DOMParser().parseFromString(markup, 'text/html');
                const updated = parsed.querySelector('[data-bot-positions-fragment]');
                if (!updated) throw new Error('Positions fragment missing');
                // The surrounding Bot Details tabs, charts, WebSocket/P&L monitor,
                // header, and modals stay mounted and do not reinitialize.
                region.innerHTML = updated.innerHTML;
                // Filtered pagination can redirect an outdated page number to 1.
                const actualUrl = response.url ? acceptUrl(response.url) : null;
                renderedUrl = (actualUrl || next).toString();
                if (addHistory && win.location.href !== renderedUrl) {
                    win.history.pushState({ pslabPositions: true }, '', renderedUrl);
                }
                // Notify the existing read-only per-position P&L refresh to
                // use the newly rendered rows rather than the old table node.
                document.dispatchEvent(new Event('bot:positions-updated'));
                return true;
            } catch (error) {
                if (error.name !== 'AbortError' && thisGeneration === generation) showError();
                return false;
            } finally {
                if (thisGeneration === generation) {
                    region.removeAttribute('aria-busy');
                    inFlight = null;
                }
            }
        }

        function pageOneUrl() {
            const next = new URL(win.location.href);
            next.searchParams.set('positions_page', '1');
            return next;
        }

        region.addEventListener('click', function (event) {
            const detailButton = event.target.closest('[data-bot-position-detail-toggle]');
            if (detailButton && region.contains(detailButton)) {
                const row = detailButton.closest('tr[data-bot-position-id]');
                const details = row && row.nextElementSibling;
                if (!details || details.getAttribute('data-bot-position-details') !== row.getAttribute('data-bot-position-id')) return;
                const expanded = detailButton.getAttribute('aria-expanded') !== 'true';
                detailButton.setAttribute('aria-expanded', String(expanded));
                details.hidden = !expanded;
                details.classList.toggle('d-none', !expanded);
                return;
            }
            const link = event.target.closest('a[href]');
            if (!link || !region.contains(link) || event.defaultPrevented || event.button !== 0 ||
                event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || link.target === '_blank') return;
            const statusLink = link.matches('[data-bot-positions-view]');
            const paginationLink = Boolean(link.closest('[data-bot-positions-pagination]'));
            if (!statusLink && !paginationLink) return;
            const url = acceptUrl(link.href);
            if (!url) return;
            event.preventDefault();
            if (statusLink) url.searchParams.set('positions_page', '1');
            load(url);
        });

        region.addEventListener('change', function (event) {
            const exchange = event.target.closest('[data-bot-positions-exchange]');
            if (!exchange || !region.contains(exchange)) return;
            const url = pageOneUrl();
            url.searchParams.set('position_exchange', exchange.value);
            load(url);
        });

        region.addEventListener('submit', function (event) {
            const form = event.target.closest('.bot-position-exchange-picker');
            if (!form || !region.contains(form)) return;
            event.preventDefault();
            const select = form.querySelector('[data-bot-positions-exchange]');
            if (!select) return;
            const url = pageOneUrl();
            url.searchParams.set('position_exchange', select.value);
            load(url);
        });

        win.addEventListener('popstate', function () {
            const next = acceptUrl(win.location.href);
            if (next && next.toString() !== renderedUrl) load(next, false);
        });

        return { load, getState: () => ({
            view: new URL(win.location.href).searchParams.get('position_view') || 'open',
            exchange: region.querySelector('[data-bot-positions-exchange]')?.value || 'all',
        }) };
    }

    ready(function () {
        init(document.querySelector('[data-bot-positions-fragment]'));
    });

    if (typeof globalThis !== 'undefined') globalThis.__pslabPositionsUi = { init };
})();
