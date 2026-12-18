(function() {
    'use strict';

    var storageKey = 'pscriptlab.theme';
    var validThemes = ['dark', 'light'];
    var systemQuery = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;

    function isValidTheme(theme) {
        return validThemes.indexOf(theme) !== -1;
    }

    function getStoredTheme() {
        try {
            var stored = window.localStorage ? window.localStorage.getItem(storageKey) : null;
            return isValidTheme(stored) ? stored : null;
        } catch (error) {
            return null;
        }
    }

    function setStoredTheme(theme) {
        try {
            if (window.localStorage && isValidTheme(theme)) {
                window.localStorage.setItem(storageKey, theme);
            }
        } catch (error) {
        }
    }

    function getLegacyCookieTheme() {
        var match = document.cookie.match(/(?:^|;\s*)Theme=(dark|light)(?:;|$)/);
        return match ? match[1] : null;
    }

    function setLegacyCookieTheme(theme) {
        document.cookie = 'Theme=' + theme + '; expires=31 Dec 2080 12:00:00 GMT; path=/; SameSite=Lax';
    }

    function getDefaultTheme() {
        var pageDefault = document.documentElement.dataset.defaultTheme;
        return isValidTheme(pageDefault) ? pageDefault : (systemQuery && systemQuery.matches ? 'dark' : 'light');
    }

    function getPreferredTheme() {
        var stored = getStoredTheme();
        var legacy = getLegacyCookieTheme();

        if (stored) {
            return stored;
        }

        if (legacy) {
            setStoredTheme(legacy);
            return legacy;
        }

        return getDefaultTheme();
    }

    function updateCaptchaTheme(theme) {
        if (!window.jQuery) {
            return;
        }

        var captchaTheme = theme === 'dark' ? 'dark' : 'light';
        var grecaptcha = window.jQuery('.g-recaptcha');
        var cfturnstile = window.jQuery('.cf-turnstile');
        var hcaptcha = window.jQuery('.h-captcha');

        if (grecaptcha.length) {
            grecaptcha.attr('data-theme', captchaTheme);
        }

        if (cfturnstile.length) {
            cfturnstile.attr('data-theme', captchaTheme);
        }

        if (hcaptcha.length) {
            hcaptcha.attr('data-theme', captchaTheme);
        }
    }

    function updateToggles(theme) {
        document.querySelectorAll('[data-theme-toggle]').forEach(function(toggle) {
            var label = toggle.querySelector('[data-theme-toggle-label]');
            var isDark = theme === 'dark';

            toggle.setAttribute('aria-pressed', isDark ? 'true' : 'false');
            toggle.setAttribute('aria-label', isDark ? 'Switch to Light Mode' : 'Switch to Dark Mode');
            toggle.dataset.themeCurrent = theme;

            if (label) {
                label.textContent = isDark ? 'Dark' : 'Light';
            }
        });
    }

    function applyTheme(theme, persist) {
        theme = isValidTheme(theme) ? theme : getPreferredTheme();

        document.documentElement.dataset.theme = theme;
        document.documentElement.classList.toggle('dark', theme === 'dark');
        document.documentElement.classList.toggle('light', theme === 'light');

        if (document.body) {
            document.body.classList.toggle('dark', theme === 'dark');
            document.body.classList.toggle('light', theme === 'light');
        }

        if (persist || getLegacyCookieTheme()) {
            setLegacyCookieTheme(theme);
        }

        if (persist) {
            setStoredTheme(theme);
        }

        updateCaptchaTheme(theme);
        updateToggles(theme);
        window.dispatchEvent(new CustomEvent('pscriptlab:themechange', { detail: { theme: theme } }));

        return theme;
    }

    function toggleTheme() {
        var current = document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light';
        return applyTheme(current === 'dark' ? 'light' : 'dark', true);
    }

    window.PinescriptLabTheme = {
        storageKey: storageKey,
        get: function() {
            return document.documentElement.dataset.theme || getPreferredTheme();
        },
        set: function(theme) {
            return applyTheme(theme, true);
        },
        toggle: toggleTheme
    };

    applyTheme(getPreferredTheme(), false);

    document.addEventListener('DOMContentLoaded', function() {
        applyTheme(document.documentElement.dataset.theme || getPreferredTheme(), false);

        document.querySelectorAll('[data-theme-toggle]').forEach(function(toggle) {
            toggle.addEventListener('click', function() {
                toggleTheme();
            });
        });
    });

    if (systemQuery) {
        var onSystemThemeChange = function() {
            if (!getStoredTheme() && !getLegacyCookieTheme()) {
                applyTheme(getDefaultTheme(), false);
            }
        };

        if (systemQuery.addEventListener) {
            systemQuery.addEventListener('change', onSystemThemeChange);
        } else if (systemQuery.addListener) {
            systemQuery.addListener(onSystemThemeChange);
        }
    }
})();
