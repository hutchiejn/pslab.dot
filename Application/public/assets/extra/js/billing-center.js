const initBillingCenter = () => {
    const editor = document.querySelector('[data-billing-card-editor]');

    if (!editor || typeof window.Stripe === 'undefined') {
        return;
    }

    const openButton = document.querySelector('[data-billing-card-open]');
    const closeButton = editor.querySelector('[data-billing-card-close]');
    const errorBox = editor.querySelector('[data-billing-card-error]');
    const form = editor.querySelector('[data-billing-card-form]');
    const hiddenSetupIntentInput = editor.querySelector('[data-billing-setup-intent]');
    const submitButton = editor.querySelector('[data-billing-card-submit]');
    const elementContainer = editor.querySelector('[data-billing-card-element]');
    const {
        publishableKey,
        setupIntentUrl,
        returnUrl,
        billingName,
        billingEmail,
        csrfToken,
    } = editor.dataset;

    if (!form || !hiddenSetupIntentInput || !submitButton || !elementContainer || !publishableKey || !setupIntentUrl || !returnUrl || !csrfToken) {
        return;
    }

    const stripe = window.Stripe(publishableKey);
    const returnSetupIntentStorageKey = 'billing-return-setup-intent';

    const getCurrentTheme = () => window.PinescriptLabTheme
        ? window.PinescriptLabTheme.get()
        : (document.documentElement.dataset.theme || (document.cookie.indexOf('Theme=dark') !== -1 ? 'dark' : 'light'));

    const getStripeAppearance = (theme) => {
        const isDarkMode = theme === 'dark';

        return {
            theme: isDarkMode ? 'night' : 'stripe',
            labels: 'floating',
            variables: {
                colorPrimary: isDarkMode ? '#b69cff' : '#5b4fd9',
                accessibleColorOnColorPrimary: isDarkMode ? '#111827' : '#ffffff',
                colorBackground: isDarkMode ? '#21183a' : '#fdfcf9',
                colorText: isDarkMode ? '#f4f7ff' : '#111827',
                colorTextSecondary: isDarkMode ? '#d6d9e4' : '#293548',
                colorTextPlaceholder: isDarkMode ? '#c3cad9' : '#46515f',
                colorDanger: isDarkMode ? '#ff8b98' : '#b8323a',
                iconColor: isDarkMode ? '#c3cad9' : '#374151',
                fontFamily: 'Poppins, sans-serif',
                borderRadius: '14px',
            },
        };
    };

    let clientSecret = null;
    let elements = null;
    let paymentElement = null;
    let mounted = false;
    let loadingIntent = false;

    const mountPaymentElement = () => {
        if (mounted || !clientSecret) {
            return;
        }

        elements = stripe.elements({
            clientSecret,
            appearance: getStripeAppearance(getCurrentTheme()),
        });

        paymentElement = elements.create('payment', {
            layout: 'tabs',
        });
        paymentElement.mount(elementContainer);
        mounted = true;
    };

    window.addEventListener('pscriptlab:themechange', (event) => {
        if (!elements) {
            return;
        }

        const theme = event.detail && event.detail.theme ? event.detail.theme : getCurrentTheme();
        elements.update({ appearance: getStripeAppearance(theme) });
    });

    const showError = (message) => {
        if (!errorBox) {
            return;
        }

        errorBox.textContent = message;
        errorBox.classList.remove('d-none');
    };

    const clearError = () => {
        if (!errorBox) {
            return;
        }

        errorBox.classList.add('d-none');
        errorBox.textContent = '';
    };

    const showEditor = async () => {
        editor.classList.remove('d-none');
        clearError();

        if (!clientSecret && !loadingIntent) {
            loadingIntent = true;
            submitButton.setAttribute('disabled', 'disabled');

            try {
                const response = await fetch(setupIntentUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        Accept: 'application/json',
                    },
                    body: JSON.stringify({}),
                });
                const payload = await response.json();

                if (!response.ok) {
                    throw new Error(payload.message || 'Unable to prepare the billing form.');
                }

                clientSecret = payload.clientSecret;
                mountPaymentElement();
            } catch (error) {
                showError(error.message || 'Unable to prepare the billing form.');
            } finally {
                loadingIntent = false;
                submitButton.removeAttribute('disabled');
            }
        }
    };

    const clearReturnedSetupIntentParams = () => {
        const url = new URL(window.location.href);

        url.searchParams.delete('setup_intent');
        url.searchParams.delete('setup_intent_client_secret');
        url.searchParams.delete('redirect_status');

        window.history.replaceState({}, document.title, url.toString());
    };

    const submitReturnedSetupIntent = (setupIntentId) => {
        if (!setupIntentId) {
            return;
        }

        hiddenSetupIntentInput.value = setupIntentId;
        sessionStorage.setItem(returnSetupIntentStorageKey, setupIntentId);
        form.submit();
    };

    // Handle redirect-based completion flows like Link and 3DS before re-rendering the form.
    const returnedSetupIntentId = new URLSearchParams(window.location.search).get('setup_intent');
    const returnedSetupIntentSecret = new URLSearchParams(window.location.search).get('setup_intent_client_secret');

    if (!returnedSetupIntentId) {
        sessionStorage.removeItem(returnSetupIntentStorageKey);
    } else if (returnedSetupIntentSecret && sessionStorage.getItem(returnSetupIntentStorageKey) !== returnedSetupIntentId) {
        submitReturnedSetupIntent(returnedSetupIntentId);
        return;
    } else if (sessionStorage.getItem(returnSetupIntentStorageKey) === returnedSetupIntentId) {
        clearReturnedSetupIntentParams();
    }

    if (openButton) {
        openButton.addEventListener('click', showEditor);
    }

    if (closeButton) {
        closeButton.addEventListener('click', () => {
            editor.classList.add('d-none');
            clearError();
        });
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearError();
        hiddenSetupIntentInput.value = '';

        if (!clientSecret) {
            await showEditor();
            if (!clientSecret) {
                return;
            }
        }

        if (!mounted) {
            mountPaymentElement();
        }

        submitButton.setAttribute('disabled', 'disabled');

        const result = await stripe.confirmSetup({
            elements,
            confirmParams: {
                return_url: returnUrl,
                payment_method_data: {
                    billing_details: {
                        name: billingName || '',
                        email: billingEmail || '',
                    },
                },
            },
            redirect: 'if_required',
        });

        if (result.error) {
            showError(result.error.message || 'Unable to update your payment method.');
            submitButton.removeAttribute('disabled');
            return;
        }

        if (!result.setupIntent || !result.setupIntent.id) {
            showError('Stripe did not finish saving the payment method. Please try again.');
            submitButton.removeAttribute('disabled');
            return;
        }

        hiddenSetupIntentInput.value = result.setupIntent.id;
        sessionStorage.setItem(returnSetupIntentStorageKey, result.setupIntent.id);
        form.submit();
    });
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initBillingCenter, { once: true });
} else {
    initBillingCenter();
}
