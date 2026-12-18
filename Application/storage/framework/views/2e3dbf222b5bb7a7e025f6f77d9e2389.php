<script>
    (function() {
        var storageKey = 'pscriptlab.theme';
        var theme = null;
        var stored = null;

        try {
            stored = window.localStorage ? window.localStorage.getItem(storageKey) : null;
        } catch (error) {
            stored = null;
        }

        if (stored === 'dark' || stored === 'light') {
            theme = stored;
        } else {
            var cookieMatch = document.cookie.match(/(?:^|;\s*)Theme=(dark|light)(?:;|$)/);
            theme = cookieMatch
                ? cookieMatch[1]
                : (['light', 'dark'].indexOf(document.documentElement.dataset.defaultTheme) !== -1
                    ? document.documentElement.dataset.defaultTheme
                    : (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'));
        }

        document.documentElement.dataset.theme = theme;
        document.documentElement.classList.toggle('dark', theme === 'dark');
        document.documentElement.classList.toggle('light', theme === 'light');
    })();
</script>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views/global/theme-init.blade.php ENDPATH**/ ?>