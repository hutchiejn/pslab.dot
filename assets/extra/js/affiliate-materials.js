(() => {
    const form = document.querySelector('[data-material-search]');
    form?.addEventListener('submit', () => {
        form.setAttribute('aria-busy', 'true');
        form.querySelector('[data-library-loading]').hidden = false;
    });
    window.addEventListener('pageshow', () => {
        form?.removeAttribute('aria-busy');
        const loading = form?.querySelector('[data-library-loading]');
        if (loading) loading.hidden = true;
    });
    document.querySelectorAll('[data-material-image]').forEach(image => {
        const unavailable = () => {
            image.hidden = true;
            image.nextElementSibling.hidden = false;
        };
        image.addEventListener('error', unavailable);
        if (image.complete && image.naturalWidth === 0) unavailable();
    });
})();
