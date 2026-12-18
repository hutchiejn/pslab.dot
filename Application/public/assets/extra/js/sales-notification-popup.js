(function () {
    if (window.__salesNotificationPopupBooted) {
        return;
    }

    window.__salesNotificationPopupBooted = true;

    const defaultConfig = {
        endpoint: '/api/sales-notifications',
        initialDelayMs: null,
    };
    const popupShowTransitionMs = 220;
    const popupHideTransitionMs = 320;

    const runtimeConfig = Object.assign({}, defaultConfig, window.salesNotificationPopupConfig || {});
    const state = {
        notifications: [],
        settings: null,
        queue: [],
        container: null,
        audio: null,
        pendingSoundPlayback: false,
        hasUserInteracted: false,
        removeInteractionListeners: null,
        showTransitionTimer: null,
        hideTimer: null,
        afterHideTimer: null,
        nextShowTimer: null,
    };

    function ready(callback) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', callback, { once: true });
            return;
        }

        callback();
    }

    function shouldSkip() {
        const body = document.body;

        if (!body) {
            return true;
        }

        if (body.dataset.salesNotifications === 'off') {
            return true;
        }

        return window.location.pathname.startsWith('/admin');
    }

    function fetchNotifications() {
        return window.fetch(runtimeConfig.endpoint, {
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        }).then(function (response) {
            if (!response.ok) {
                throw new Error('Failed to load sales notifications.');
            }

            return response.json();
        });
    }

    function shuffle(items) {
        const shuffled = items.slice();

        for (let index = shuffled.length - 1; index > 0; index -= 1) {
            const swapIndex = Math.floor(Math.random() * (index + 1));
            const currentValue = shuffled[index];
            shuffled[index] = shuffled[swapIndex];
            shuffled[swapIndex] = currentValue;
        }

        return shuffled;
    }

    function buildQueue() {
        state.queue = shuffle(state.notifications);
    }

    function nextNotification() {
        return state.queue.shift() || null;
    }

    function randomBetween(minimum, maximum) {
        return Math.floor(Math.random() * (maximum - minimum + 1)) + minimum;
    }

    function escapeHtml(value) {
        return String(value).replace(/[&<>"']/g, function (character) {
            return {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;',
            }[character];
        });
    }

    function starMarkup(rating) {
        const safeRating = Math.min(5, Math.max(1, Number(rating) || 0));
        let markup = '';

        for (let index = 1; index <= 5; index += 1) {
            markup += '<span class="sales-notification-popup__star' +
                (index <= safeRating ? ' is-filled' : '') +
                '">&#9733;</span>';
        }

        return markup;
    }

    function recentSubscriptionsText(notification) {
        const recentSubscriptionsCount = Math.max(1, Number(notification.recent_subscriptions_count) || 0);
        const userLabel = recentSubscriptionsCount === 1 ? 'user' : 'users';
        const activityPastTense = notification.activity_past_tense || 'subscribed';

        return recentSubscriptionsCount + ' ' + userLabel + ' ' + activityPastTense + ' in the last 24 hours';
    }

    function buildMarkup(notification) {
        const minutesAgo = randomBetween(1, 59);
        const activityPastTense = notification.activity_past_tense || 'subscribed';
        const flagMarkup = notification.flag_image
            ? '<img class="sales-notification-popup__flag" src="' + escapeHtml(notification.flag_image) + '" alt="" loading="lazy" decoding="async">'
            : (notification.flag
                ? '<span class="sales-notification-popup__flag sales-notification-popup__flag--emoji" aria-hidden="true">' + escapeHtml(notification.flag) + '</span>'
                : '');
        const countryMarkup = flagMarkup
            ? '<span class="sales-notification-popup__country">' +
                flagMarkup +
                '<span class="sales-notification-popup__country-name">' + escapeHtml(notification.country_name) + '</span>' +
            '</span>'
            : '<span class="sales-notification-popup__country-name">' + escapeHtml(notification.country_name) + '</span>';

        return '' +
            '<div class="sales-notification-popup__avatar">' + escapeHtml(notification.avatar) + '</div>' +
            '<div class="sales-notification-popup__content">' +
                '<div class="sales-notification-popup__headline">' +
                    '<span class="sales-notification-popup__name">' + escapeHtml(notification.name) + '</span>' +
                    '<span class="sales-notification-popup__headline-copy">from</span>' +
                    countryMarkup +
                    '<span class="sales-notification-popup__headline-copy">just ' + escapeHtml(activityPastTense) + '</span>' +
                '</div>' +
                '<div class="sales-notification-popup__meta">' +
                    '<span class="sales-notification-popup__stars">' + starMarkup(notification.rating) + '</span>' +
                    (notification.price
                        ? '<span class="sales-notification-popup__price">' + escapeHtml(notification.price) + '</span>'
                        : '') +
                    '<span class="sales-notification-popup__dot">&bull;</span>' +
                    '<span class="sales-notification-popup__time">' + minutesAgo + ' mins ago</span>' +
                '</div>' +
                '<div class="sales-notification-popup__viewers">' +
                    '<span class="sales-notification-popup__viewers-indicator" aria-hidden="true"></span>' +
                    '<span>' + escapeHtml(recentSubscriptionsText(notification)) + '</span>' +
                '</div>' +
            '</div>';
    }

    function ensureContainer() {
        if (state.container) {
            return state.container;
        }

        const container = document.createElement('div');
        container.className = 'sales-notification-popup sales-notification-popup--hidden';
        container.setAttribute('aria-live', 'polite');
        container.setAttribute('aria-atomic', 'true');
        document.body.appendChild(container);
        state.container = container;

        return container;
    }

    function applyPosition() {
        if (!state.container || !state.settings) {
            return;
        }

        state.container.classList.remove(
            'sales-notification-popup--top-left',
            'sales-notification-popup--top-right',
            'sales-notification-popup--bottom-left',
            'sales-notification-popup--bottom-right'
        );

        state.container.classList.add(
            'sales-notification-popup--' + state.settings.position_vertical + '-' + state.settings.position_horizontal
        );
    }

    function csrfToken() {
        const meta = document.querySelector('meta[name="csrf-token"]');

        return meta ? meta.getAttribute('content') : '';
    }

    function visibleDelayMs() {
        return Math.max(1, Number(state.settings.display_seconds) || 3) * 1000;
    }

    function nextPopupDelayMs() {
        return Math.max(1, Number(state.settings.delay_seconds) || 8) * 1000;
    }

    function initialPopupDelayMs() {
        const rawInitialDelayMs = runtimeConfig.initialDelayMs;

        if (
            rawInitialDelayMs !== null
            && rawInitialDelayMs !== undefined
            && rawInitialDelayMs !== ''
        ) {
            const configuredInitialDelayMs = Number(rawInitialDelayMs);

            if (Number.isFinite(configuredInitialDelayMs) && configuredInitialDelayMs >= 0) {
                return configuredInitialDelayMs;
            }
        }

        return nextPopupDelayMs();
    }

    function clearPopupTimers() {
        window.clearTimeout(state.showTransitionTimer);
        window.clearTimeout(state.hideTimer);
        window.clearTimeout(state.afterHideTimer);
        window.clearTimeout(state.nextShowTimer);
    }

    function isPopupVisible() {
        return !!(state.container && state.container.classList.contains('is-visible'));
    }

    function removeSoundInteractionListeners() {
        if (typeof state.removeInteractionListeners === 'function') {
            state.removeInteractionListeners();
            state.removeInteractionListeners = null;
        }
    }

    function registerSoundInteractionListeners() {
        if (state.removeInteractionListeners || !state.audio) {
            return;
        }

        // Browsers often block autoplay until the first user gesture,
        // so retry one pending popup sound from that interaction.
        const eventNames = ['pointerdown', 'keydown', 'touchstart'];
        const handleUserInteraction = function () {
            state.hasUserInteracted = true;

            if (state.pendingSoundPlayback && isPopupVisible()) {
                playSound();
            }

            removeSoundInteractionListeners();
        };

        eventNames.forEach(function (eventName) {
            document.addEventListener(eventName, handleUserInteraction, true);
        });

        state.removeInteractionListeners = function () {
            eventNames.forEach(function (eventName) {
                document.removeEventListener(eventName, handleUserInteraction, true);
            });
        };
    }

    function stopSoundPlayback() {
        if (!state.audio) {
            return;
        }

        try {
            state.audio.pause();
        } catch (error) {
        }

        try {
            state.audio.currentTime = 0;
        } catch (error) {
        }
    }

    function destroySound() {
        stopSoundPlayback();
        state.pendingSoundPlayback = false;
        state.hasUserInteracted = false;
        removeSoundInteractionListeners();
        state.audio = null;
    }

    function configureSound() {
        destroySound();

        const soundUrl = state.settings && state.settings.sound_url
            ? String(state.settings.sound_url).trim()
            : '';

        if (!soundUrl || typeof window.Audio !== 'function') {
            return;
        }

        try {
            const audio = new Audio(soundUrl);
            audio.preload = 'auto';
            state.audio = audio;
            registerSoundInteractionListeners();
        } catch (error) {
            state.audio = null;
        }
    }

    function playSound() {
        if (!state.audio) {
            return;
        }

        state.pendingSoundPlayback = false;
        stopSoundPlayback();

        let playPromise = null;

        try {
            playPromise = state.audio.play();
        } catch (error) {
            return;
        }

        if (playPromise && typeof playPromise.catch === 'function') {
            playPromise.catch(function () {
                if (!state.hasUserInteracted && isPopupVisible()) {
                    state.pendingSoundPlayback = true;
                    registerSoundInteractionListeners();
                }

                return null;
            });
        }
    }

    function markDisplayed(notification) {
        if (!notification || !notification.display_url) {
            return Promise.resolve();
        }

        return window.fetch(notification.display_url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({
                id: notification.id,
            }),
        }).catch(function () {
            return null;
        });
    }

    function hidePopup(clearMarkup) {
        if (!state.container) {
            return;
        }

        state.pendingSoundPlayback = false;
        stopSoundPlayback();
        state.container.classList.remove('is-visible');
        state.container.classList.add('sales-notification-popup--hidden');

        if (clearMarkup) {
            state.container.innerHTML = '';
        }
    }

    function scheduleNextDisplay() {
        if (!state.queue.length) {
            if (state.settings && state.settings.limit_once_per_ip) {
                hidePopup(true);
                return;
            }

            buildQueue();

            if (!state.queue.length) {
                hidePopup(true);
                return;
            }
        }

        window.clearTimeout(state.nextShowTimer);
        state.nextShowTimer = window.setTimeout(renderCycle, nextPopupDelayMs());
    }

    function scheduleHide(notification) {
        window.clearTimeout(state.hideTimer);
        state.hideTimer = window.setTimeout(function () {
            hidePopup();
            window.clearTimeout(state.afterHideTimer);
            state.afterHideTimer = window.setTimeout(function () {
                scheduleNextDisplay();
            }, popupHideTransitionMs);
        }, visibleDelayMs());

        if (state.settings && state.settings.limit_once_per_ip) {
            markDisplayed(notification);
        }
    }

    function resetPopupState() {
        clearPopupTimers();
        state.queue = [];
        destroySound();

        if (state.container) {
            hidePopup(true);
        }
    }

    function renderCycle() {
        if (!state.notifications.length) {
            return;
        }

        const container = ensureContainer();
        const notification = nextNotification();

        clearPopupTimers();

        if (!notification) {
            hidePopup(true);
            return;
        }

        hidePopup();

        state.showTransitionTimer = window.setTimeout(function () {
            container.innerHTML = buildMarkup(notification);
            applyPosition();

            window.requestAnimationFrame(function () {
                container.classList.remove('sales-notification-popup--hidden');
                container.classList.add('is-visible');
                playSound();
                scheduleHide(notification);
            });
        }, popupShowTransitionMs);
    }

    function start(payload) {
        state.settings = payload.settings || {};
        state.notifications = Array.isArray(payload.notifications) ? payload.notifications : [];
        configureSound();

        if (!payload.enabled || payload.mode !== 'manual' || !state.notifications.length) {
            resetPopupState();
            return;
        }

        ensureContainer();
        applyPosition();
        buildQueue();

        clearPopupTimers();
        state.nextShowTimer = window.setTimeout(function () {
            renderCycle();
        }, initialPopupDelayMs());
    }

    function init() {
        if (shouldSkip()) {
            return;
        }

        fetchNotifications()
            .then(start)
            .catch(function () {
                resetPopupState();
            });
    }

    window.SalesNotificationPopup = {
        init: init,
    };

    ready(init);
}());
