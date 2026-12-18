{{--
    Positions Explorer navigation must remain available even if the locally built
    Vite bot-show bundle is stale. This classic inline script is evaluated when
    Bot Details is rendered and intercepts tab/filter/pager events in capture
    phase before stale legacy row-only handlers or native link navigation.
    Only the authenticated, read-only positions fragment is requested.
--}}
<script>
(function () {
    'use strict';
    if (window.__pslabPositionsInlineNavigationV1) return;

    const region = document.querySelector('[data-bot-positions-fragment]');
    if (!region) return;
    window.__pslabPositionsInlineNavigationV1 = true;

    // The older bundled navigator also initializes on DOMContentLoaded.
    // Prevent two competing listeners regardless of which bundle is cached.
    region.dataset.botPositionsReady = '1';
    function markLegacyWorkspace() {
        const workspace = region.querySelector('[data-bot-position-workspace]');
        if (workspace) workspace.dataset.botPositionsReady = '1';
    }
    markLegacyWorkspace();

    const routePath = window.location.pathname;
    let pendingRequest = null;
    let sequence = 0;
    let shownUrl = window.location.href;
    let requestedUrl = shownUrl;

    function safeUrl(href) {
        try {
            const next = new URL(href, window.location.href);
            return next.origin === window.location.origin && next.pathname === routePath ? next : null;
        } catch (_) { return null; }
    }

    function removeError() {
        region.querySelector('[data-bot-positions-error]')?.remove();
    }

    function displayError() {
        removeError();
        const banner = document.createElement('div');
        banner.setAttribute('data-bot-positions-error', '');
        banner.setAttribute('role', 'alert');
        banner.className = 'alert alert-warning m-3';
        banner.textContent = 'Could not load positions. The previous results are still shown; choose a tab to try again.';
        region.prepend(banner);
    }

    async function loadPositions(rawUrl, addHistory) {
        const next = safeUrl(rawUrl);
        if (!next) return;
        requestedUrl = next.toString();
        if (pendingRequest) pendingRequest.abort();
        const controller = new AbortController();
        pendingRequest = controller;
        const requestSequence = ++sequence;
        region.setAttribute('aria-busy', 'true');
        removeError();

        try {
            const response = await fetch(next.toString(), {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store',
                signal: controller.signal,
                headers: { Accept: 'text/html', 'X-PSLab-Positions': 'fragment' }
            });
            if (!response.ok) throw new Error('Positions fragment request rejected');
            const returnedUrl = safeUrl(response.url || next.toString());
            if (!returnedUrl) throw new Error('Unexpected positions response URL');
            const html = await response.text();
            if (controller.signal.aborted || requestSequence !== sequence) return;
            const page = new DOMParser().parseFromString(html, 'text/html');
            const fragment = page.querySelector('[data-bot-positions-fragment]');
            if (!fragment) throw new Error('Positions fragment not returned');

            region.innerHTML = fragment.innerHTML;
            markLegacyWorkspace();
            shownUrl = returnedUrl.toString();
            requestedUrl = shownUrl;
            if (addHistory && shownUrl !== window.location.href) {
                window.history.pushState({ pslabPositions: true }, '', shownUrl);
            }
            document.dispatchEvent(new Event('bot:positions-updated'));
        } catch (error) {
            if (error.name !== 'AbortError' && requestSequence === sequence) {
                requestedUrl = shownUrl;
                displayError();
            }
        } finally {
            if (requestSequence === sequence) {
                pendingRequest = null;
                region.removeAttribute('aria-busy');
            }
        }
    }

    function filterUrl() {
        return safeUrl(requestedUrl) || safeUrl(window.location.href);
    }

    // Capture happens before both native anchor navigation and older Vite
    // event listeners. This fixes sites whose PHP views were updated but JS
    // bundles were not deployed or were cached by a browser/CDN.
    document.addEventListener('click', function (event) {
        if (!event.target || typeof event.target.closest !== 'function') return;
        const link = event.target.closest('a[href]');
        if (link && region.contains(link)) {
            const status = link.matches('[data-bot-positions-view]');
            const pagination = Boolean(link.closest('[data-bot-positions-pagination]'));
            if (!status && !pagination) return;
            if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || link.target === '_blank' || link.hasAttribute('download')) return;
            const next = safeUrl(link.href);
            if (!next) return;
            event.preventDefault();
            event.stopPropagation();
            if (status) next.searchParams.set('positions_page', '1');
            loadPositions(next, true);
            return;
        }

        const button = event.target.closest('[data-bot-position-detail-toggle]');
        if (!button || !region.contains(button)) return;
        const row = button.closest('tr[data-bot-position-id]');
        const details = row?.nextElementSibling;
        if (!details || details.getAttribute('data-bot-position-details') !== row.getAttribute('data-bot-position-id')) return;
        event.preventDefault();
        event.stopPropagation();
        const expanded = button.getAttribute('aria-expanded') !== 'true';
        button.setAttribute('aria-expanded', String(expanded));
        details.hidden = !expanded;
        details.classList.toggle('d-none', !expanded);
    }, true);

    document.addEventListener('change', function (event) {
        const select = event.target?.closest?.('[data-bot-positions-exchange]');
        if (!select || !region.contains(select)) return;
        event.stopPropagation();
        const next = filterUrl();
        if (!next) return;
        next.searchParams.set('position_exchange', select.value);
        next.searchParams.set('positions_page', '1');
        loadPositions(next, true);
    }, true);

    document.addEventListener('submit', function (event) {
        const form = event.target?.closest?.('.bot-position-exchange-picker');
        if (!form || !region.contains(form)) return;
        event.preventDefault();
        event.stopPropagation();
        const select = form.querySelector('[data-bot-positions-exchange]');
        const next = filterUrl();
        if (!select || !next) return;
        next.searchParams.set('position_exchange', select.value);
        next.searchParams.set('positions_page', '1');
        loadPositions(next, true);
    }, true);

    window.addEventListener('popstate', function () {
        const target = safeUrl(window.location.href);
        if (target && target.toString() !== shownUrl) loadPositions(target, false);
    });
})();
</script>
