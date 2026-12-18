import { resetRichSelectMenuPlacement, positionRichSelectMenu, positionOpenRichSelectMenus } from './rich-select-portal.js';

function onReady(callback) {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', callback, { once: true });
        return;
    }

    callback();
}

function initExchangeAccountSubmitState() {
    if (window.pslExchangeAccountSubmitStateReady) {
        return;
    }

    const forms = Array.from(document.querySelectorAll('[data-exchange-account-form="true"]'));

    if (forms.length === 0) {
        return;
    }

    window.pslExchangeAccountSubmitStateReady = true;

    forms.forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (form.dataset.isSubmitting === 'true') {
                event.preventDefault();
                return;
            }

            form.dataset.isSubmitting = 'true';
        });
    });
}

function initExchangeAccountDeleteSubmitState() {
    if (window.pslExchangeAccountDeleteSubmitStateReady) {
        return;
    }

    const forms = Array.from(document.querySelectorAll('[data-exchange-account-delete-form="true"]'));

    if (forms.length === 0) {
        return;
    }

    window.pslExchangeAccountDeleteSubmitStateReady = true;

    forms.forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (form.dataset.isSubmitting === 'true') {
                event.preventDefault();
                return;
            }

            form.dataset.isSubmitting = 'true';
        });
    });
}

function initExchangeAccountSymbolPreview() {
    const selects = Array.from(document.querySelectorAll('[data-symbol-multiselect="true"]'));

    if (selects.length === 0) {
        return;
    }

    selects.forEach(function (select) {
        const target = select.parentElement?.querySelector('[data-symbol-chip-target="true"]');

        if (!target) {
            return;
        }

        const render = function () {
            const selectedOptions = Array.from(select.selectedOptions).map(function (option) {
                return option.text.trim();
            }).filter(Boolean);
            const fallbackLabel = select.getAttribute('data-any-label') || 'Any admin-enabled symbol';

            target.innerHTML = '';

            if (selectedOptions.length === 0) {
                const chip = document.createElement('span');
                chip.className = 'bot-symbol-chip is-empty';
                chip.textContent = fallbackLabel;
                target.appendChild(chip);
                return;
            }

            selectedOptions.forEach(function (symbol, index) {
                const chip = document.createElement('span');
                chip.className = 'bot-symbol-chip';
                chip.textContent = symbol + (index < selectedOptions.length - 1 ? ', ' : '');
                target.appendChild(chip);
            });
        };

        select.addEventListener('change', render);
        render();
    });
}

function initExchangeAccountSymbolSearch() {
    const selects = Array.from(document.querySelectorAll('[data-symbol-multiselect="true"]'));

    if (selects.length === 0) {
        return;
    }

    selects.forEach(function (select) {
        if (select.dataset.symbolRichMultiselect === 'true') {
            return;
        }

        if (select.dataset.symbolSearchReady === 'true') {
            return;
        }

        select.dataset.symbolSearchReady = 'true';

        const parent = select.parentElement;
        if (!parent) {
            return;
        }

        const searchWrap = document.createElement('div');
        searchWrap.className = 'bot-symbol-search-wrap mb-2';

        const searchInput = document.createElement('input');
        searchInput.type = 'text';
        searchInput.className = 'form-control bot-symbol-search-input';
        searchInput.placeholder = 'Search symbols...';
        searchInput.setAttribute('aria-label', 'Search allowed symbols');

        const empty = document.createElement('div');
        empty.className = 'form-text text-warning mt-2 d-none';
        empty.textContent = 'No matching symbols.';

        parent.insertBefore(searchWrap, select);
        searchWrap.appendChild(searchInput);
        parent.insertBefore(empty, select.nextSibling);

        const options = Array.from(select.options);

        const applyFilter = function () {
            const query = String(searchInput.value || '').trim().toUpperCase();
            let visibleCount = 0;

            options.forEach(function (option) {
                const match = query === ''
                    || String(option.value || '').toUpperCase().includes(query)
                    || String(option.text || '').toUpperCase().includes(query);

                const keepVisible = match || option.selected;
                option.hidden = !keepVisible;

                if (keepVisible) {
                    visibleCount += 1;
                }
            });

            empty.classList.toggle('d-none', visibleCount > 0);
        };

        searchInput.addEventListener('input', applyFilter);
        applyFilter();
    });
}

function exchangeSymbolInitial(option) {
    const label = (option?.dataset.name || option?.text || option?.value || '?').trim();

    return label.charAt(0).toUpperCase() || '?';
}

function exchangeSymbolOptionHtml(option) {
    const logoUrl = option.dataset.logoUrl || '';
    const ranking = option.dataset.ranking || '';
    const symbol = (option.value || option.text || '').trim();
    const name = option.dataset.name && option.dataset.name !== symbol ? option.dataset.name : '';
    const logo = logoUrl
        ? `<img src="${logoUrl}" alt="" class="exchange-symbol-logo">`
        : `<span class="exchange-symbol-logo exchange-symbol-logo-fallback">${exchangeSymbolInitial(option)}</span>`;
    const meta = name || (ranking ? `Rank #${ranking}` : '');

    return `
        <span class="exchange-symbol-option">
            ${logo}
            <span class="exchange-symbol-copy">
                <strong>${symbol}</strong>
                ${meta ? `<small>${meta}</small>` : ''}
            </span>
            <span class="exchange-symbol-check"><i class="fas fa-check"></i></span>
        </span>
    `;
}

function initExchangeAccountSymbolRichMultiselects() {
    const selects = Array.from(document.querySelectorAll('[data-symbol-rich-multiselect="true"]'));

    if (selects.length === 0) {
        return;
    }

    selects.forEach(function (select) {
        if (select.dataset.symbolRichReady === 'true') {
            return;
        }

        select.dataset.symbolRichReady = 'true';
        select.classList.add('exchange-symbol-native-select');

        const wrapper = document.createElement('div');
        wrapper.className = 'exchange-symbol-picker';

        const searchInput = document.createElement('input');
        searchInput.type = 'text';
        searchInput.className = 'form-control exchange-symbol-search';
        searchInput.placeholder = 'Search symbols...';
        searchInput.setAttribute('aria-label', 'Search allowed symbols');

        const list = document.createElement('div');
        list.className = 'exchange-symbol-list';

        const empty = document.createElement('div');
        empty.className = 'exchange-symbol-empty d-none';
        empty.textContent = 'No matching symbols.';

        wrapper.appendChild(searchInput);
        wrapper.appendChild(list);
        wrapper.appendChild(empty);
        select.parentNode.insertBefore(wrapper, select.nextSibling);

        const render = function () {
            const query = String(searchInput.value || '').trim().toLowerCase();
            const options = Array.from(select.options).filter(function (option) {
                if (option.hidden && !option.selected) {
                    return false;
                }

                if (query === '') {
                    return true;
                }

                return [
                    option.value,
                    option.text,
                    option.dataset.name || '',
                    option.dataset.ranking || '',
                ].join(' ').toLowerCase().includes(query);
            });

            list.innerHTML = '';
            empty.classList.toggle('d-none', options.length > 0);

            options.forEach(function (option) {
                const item = document.createElement('button');
                item.type = 'button';
                item.className = 'exchange-symbol-item';
                item.classList.toggle('selected', option.selected);
                item.innerHTML = exchangeSymbolOptionHtml(option);
                item.addEventListener('click', function () {
                    option.selected = !option.selected;
                    select.dispatchEvent(new Event('change', { bubbles: true }));
                    render();
                });
                list.appendChild(item);
            });
        };

        searchInput.addEventListener('input', render);
        select.addEventListener('change', render);
        select.addEventListener('exchange-symbol-options-filtered', render);
        render();
    });
}

function initExchangeAccountSymbolExchangeFilters() {
    const forms = Array.from(document.querySelectorAll('[data-exchange-account-fields="true"]'));

    forms.forEach(function (form) {
        const exchangeSelect = form.querySelector('[data-exchange-select="true"]');
        const symbolSelect = form.querySelector('[data-symbol-rich-multiselect="true"]');

        if (!exchangeSelect || !symbolSelect || symbolSelect.dataset.exchangeFilterReady === 'true') {
            return;
        }

        symbolSelect.dataset.exchangeFilterReady = 'true';
        let isInitialFilter = true;

        const applyFilter = function () {
            const exchangeId = String(exchangeSelect.value || '');

            Array.from(symbolSelect.options).forEach(function (option) {
                const optionExchangeId = String(option.dataset.exchangeId || '');
                const optionExchangeIds = String(option.dataset.exchangeIds || '')
                    .split(',')
                    .map(function (id) { return String(id || '').trim(); })
                    .filter(Boolean);
                const hasExchangeMatch = optionExchangeIds.length > 0
                    ? optionExchangeIds.includes(exchangeId)
                    : (optionExchangeId === '' || optionExchangeId === exchangeId);
                const preserveSelected = isInitialFilter && option.selected;
                const isVisible = exchangeId === '' || hasExchangeMatch || preserveSelected;

                option.hidden = !isVisible;

                if (!isVisible) {
                    option.selected = false;
                }
            });

            isInitialFilter = false;
            symbolSelect.dispatchEvent(new Event('change', { bubbles: true }));
            symbolSelect.dispatchEvent(new CustomEvent('exchange-symbol-options-filtered'));
        };

        exchangeSelect.addEventListener('change', applyFilter);
        applyFilter();
    });
}

function normalizeRichSelectSearch(value) {
    return String(value || '').trim().toLowerCase();
}

function richSelectInitial(option) {
    const label = (option?.dataset.name || option?.text || option?.value || '?').trim();
    return label.charAt(0).toUpperCase() || '?';
}

function richSelectOptionHtml(option, isSelected = false) {
    if (!option) {
        return '';
    }

    const logoUrl = option.dataset.logoUrl || '';
    const market = option.dataset.marketLabel || '';
    const title = (option.text || option.value || '').trim();
    const sub = !isSelected && option.dataset.name && option.dataset.name !== option.value && option.dataset.name !== title
        ? option.dataset.name
        : '';
    const logo = logoUrl
        ? `<img src="${logoUrl}" alt="" class="bot-select-logo">`
        : `<span class="bot-select-logo bot-select-logo-fallback">${richSelectInitial(option)}</span>`;
    const status = market && !isSelected && option.value
        ? `<span class="bot-select-rank">${market}</span>`
        : '';

    return `
        <span class="bot-select-option">
            ${logo}
            <span class="bot-select-copy">
                <strong>${title}</strong>
                ${sub ? `<small>${sub}</small>` : ''}
            </span>
            ${status}
        </span>
    `;
}

function selectedRichSelectHtml(select) {
    const option = select?.selectedOptions?.[0];
    return option ? richSelectOptionHtml(option, true) : '<span class="bot-select-placeholder">Select option</span>';
}

function initExchangeAccountRichSelects() {
    const selects = Array.from(document.querySelectorAll('.bot-rich-select'));

    if (selects.length === 0) {
        return;
    }

    const states = [];

    const closeAll = function (except = null) {
        states.forEach(function (state) {
            if (state.wrapper === except) {
                return;
            }

            state.wrapper.classList.remove('open');
            state.button.setAttribute('aria-expanded', 'false');
            resetRichSelectMenuPlacement(state);
            if (state.searchInput) {
                state.searchInput.value = '';
            }
            state.query = '';
            render(state);
        });
    };

    const render = function (state) {
        const select = state.select;
        state.button.disabled = select.disabled;
        state.wrapper.classList.toggle('disabled', select.disabled);
        state.button.innerHTML = selectedRichSelectHtml(select);
        state.items.innerHTML = '';

        const query = state.hasSearch ? normalizeRichSelectSearch(state.query) : '';
        const options = Array.from(select.options).filter(function (option) {
            if (option.disabled && !option.value) {
                return false;
            }

            if (query === '') {
                return true;
            }

            return [
                option.value,
                option.text,
                option.dataset.name || '',
                option.dataset.marketLabel || '',
            ].join(' ').toLowerCase().includes(query);
        });

        state.empty.classList.toggle('d-none', options.length > 0);

        options.forEach(function (option) {
            const item = document.createElement('button');
            item.type = 'button';
            item.className = 'bot-select-menu-item';
            if (option.dataset.comingSoon === 'true') {
                item.classList.add('bot-select-menu-item-coming-soon');
            }
            item.dataset.value = option.value;
            item.innerHTML = richSelectOptionHtml(option);
            item.classList.toggle('selected', option.selected);
            item.addEventListener('click', function () {
                select.value = option.value;
                select.dispatchEvent(new Event('change', { bubbles: true }));
                state.wrapper.classList.remove('open');
                state.button.setAttribute('aria-expanded', 'false');
                resetRichSelectMenuPlacement(state);
                if (state.searchInput) {
                    state.searchInput.value = '';
                }
                state.query = '';
            });
            state.items.appendChild(item);
        });

        positionRichSelectMenu(state);
    };

    selects.forEach(function (select) {
        if (select.dataset.richSelectReady === 'true') {
            return;
        }

        select.dataset.richSelectReady = 'true';
        select.classList.add('bot-native-rich-select');

        const hasSearch = select.dataset.richSelectSearch !== 'false';
        const wrapper = document.createElement('div');
        wrapper.className = 'bot-ui bot-rich-select-ui';
        wrapper.classList.toggle('bot-rich-select-ui-no-search', !hasSearch);

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'bot-rich-select-button';
        button.setAttribute('aria-haspopup', 'listbox');
        button.setAttribute('aria-expanded', 'false');
        button.disabled = select.disabled;

        const list = document.createElement('div');
        list.className = 'bot-rich-select-menu';

        let searchInput = null;

        const items = document.createElement('div');
        items.className = 'bot-rich-select-items';

        const empty = document.createElement('div');
        empty.className = 'bot-select-empty d-none';
        empty.textContent = select.dataset.richSelectEmptyText
            || (select.matches('[data-exchange-select="true"]') ? 'No matching exchanges' : 'No matching options');

        if (hasSearch) {
            const searchWrap = document.createElement('div');
            searchWrap.className = 'bot-rich-select-search-wrap';

            searchInput = document.createElement('input');
            searchInput.type = 'text';
            searchInput.className = 'form-control bot-rich-select-search-input';
            searchInput.placeholder = select.dataset.richSelectSearchPlaceholder || 'Search...';
            searchInput.setAttribute('aria-label', select.dataset.richSelectSearchLabel || 'Search options');

            searchWrap.appendChild(searchInput);
            list.appendChild(searchWrap);
        }

        list.appendChild(items);
        list.appendChild(empty);
        select.parentNode.insertBefore(wrapper, select.nextSibling);
        wrapper.appendChild(button);
        wrapper.appendChild(list);

        const state = { select, wrapper, button, list, searchInput, items, empty, query: '', hasSearch };
        states.push(state);
        render(state);

        button.addEventListener('click', function () {
            if (button.disabled || select.disabled) {
                return;
            }

            const willOpen = !wrapper.classList.contains('open');
            closeAll(wrapper);
            wrapper.classList.toggle('open', willOpen);
            button.setAttribute('aria-expanded', willOpen ? 'true' : 'false');

            if (willOpen) {
                positionRichSelectMenu(state);
            } else {
                resetRichSelectMenuPlacement(state);
            }

            if (willOpen && searchInput) {
                window.setTimeout(function () {
                    searchInput.focus();
                    positionRichSelectMenu(state);
                }, 0);
            }
        });

        select.addEventListener('change', function () {
            render(state);
        });

        if (searchInput) {
            searchInput.addEventListener('input', function () {
                state.query = searchInput.value || '';
                render(state);
            });

            searchInput.addEventListener('keydown', function (event) {
                event.stopPropagation();

                if (event.key === 'Escape') {
                    wrapper.classList.remove('open');
                    button.setAttribute('aria-expanded', 'false');
                    resetRichSelectMenuPlacement(state);
                    searchInput.value = '';
                    state.query = '';
                    render(state);
                    button.focus();
                }
            });
        }
    });

    document.addEventListener('click', function (event) {
        if (!event.target.closest('.bot-rich-select-ui') && !event.target.closest('.bot-rich-select-menu')) {
            closeAll();
        }
    });

    window.addEventListener('resize', function () { positionOpenRichSelectMenus(states); });
    window.addEventListener('scroll', function () { positionOpenRichSelectMenus(states); }, true);
}

function exchangeAccountModeDescription(value) {
    return value === 'live'
        ? 'Real exchange endpoint'
        : 'Sandbox exchange endpoint';
}

function initExchangeAccountModeOptions() {
    const containers = Array.from(document.querySelectorAll('[data-exchange-mode-options]'));

    if (containers.length === 0) {
        return;
    }

    containers.forEach(function (container) {
        const exchangeSelect = container.querySelector('[data-exchange-select="true"]');
        const modeSelect = container.querySelector('[data-mode-select="true"]');
        const modeHelpText = container.querySelector('[data-mode-help-text="true"]');
        const submitButton = container.closest('form')?.querySelector('[data-processing-submit]');

        if (!exchangeSelect || !modeSelect) {
            return;
        }

        let modeOptionsMap = {};

        try {
            modeOptionsMap = JSON.parse(container.getAttribute('data-exchange-mode-options') || '{}');
        } catch (error) {
            modeOptionsMap = {};
        }

        const renderModes = function () {
            const exchangeId = exchangeSelect.value || '';
            const nextOptions = Array.isArray(modeOptionsMap[exchangeId]) ? modeOptionsMap[exchangeId] : [];
            const selectedValue = modeSelect.value;

            modeSelect.innerHTML = '';

            if (nextOptions.length === 0) {
                const placeholder = document.createElement('option');
                placeholder.value = '';
                placeholder.disabled = true;
                placeholder.selected = true;
                placeholder.textContent = exchangeId === '' ? 'Select Exchange Type First' : 'Coming soon / under development';
                modeSelect.appendChild(placeholder);
                modeSelect.disabled = true;
                modeSelect.dispatchEvent(new Event('change', { bubbles: true }));

                if (submitButton) {
                    submitButton.disabled = true;
                    submitButton.setAttribute('aria-disabled', 'true');
                }

                if (modeHelpText) {
                    modeHelpText.textContent = exchangeId === ''
                        ? 'Only modes enabled by admin are available for the selected exchange.'
                        : 'This exchange is currently under development. Mode selection and account creation are coming soon.';
                }

                return;
            }

            nextOptions.forEach(function (option, index) {
                const optionElement = document.createElement('option');
                optionElement.value = option.value;
                optionElement.textContent = option.label;
                optionElement.dataset.name = exchangeAccountModeDescription(option.value);
                optionElement.selected = selectedValue === option.value || (selectedValue === '' && index === 0);
                modeSelect.appendChild(optionElement);
            });

            if (!nextOptions.some(function (option) { return option.value === selectedValue; })) {
                modeSelect.value = nextOptions[0].value;
            }

            modeSelect.disabled = false;
            modeSelect.dispatchEvent(new Event('change', { bubbles: true }));

            if (submitButton) {
                submitButton.disabled = false;
                submitButton.removeAttribute('aria-disabled');
            }

            if (modeHelpText) {
                modeHelpText.textContent = 'Only modes enabled by admin are available for the selected exchange.';
            }
        };

        exchangeSelect.addEventListener('change', renderModes);
        renderModes();
    });
}

function initExchangeAccountPassphraseVisibility() {
    const forms = Array.from(document.querySelectorAll('[data-exchange-account-fields="true"]'));

    if (forms.length === 0) {
        return;
    }

    forms.forEach(function (form) {
        if (form.dataset.passphraseVisibilityReady === 'true') {
            return;
        }

        const passphraseField = form.querySelector('[data-passphrase-field="true"]');
        const passphraseInput = form.querySelector('[data-passphrase-input="true"]');

        if (!passphraseField || !passphraseInput) {
            return;
        }

        form.dataset.passphraseVisibilityReady = 'true';

        let requiredExchangeIds = [];

        try {
            const parsed = JSON.parse(form.getAttribute('data-passphrase-required-exchange-ids') || '[]');
            requiredExchangeIds = Array.isArray(parsed)
                ? parsed.map(function (id) { return String(id); })
                : [];
        } catch (error) {
            requiredExchangeIds = [];
        }

        const exchangeSelect = form.querySelector('[data-exchange-select="true"]');
        const exchangeHiddenInput = form.querySelector('input[name="exchange_id"]');

        const selectedExchangeId = function () {
            if (exchangeSelect) {
                return String(exchangeSelect.value || '').trim();
            }

            if (exchangeHiddenInput) {
                return String(exchangeHiddenInput.value || '').trim();
            }

            return '';
        };

        const render = function () {
            const exchangeId = selectedExchangeId();
            const requiresPassphrase = exchangeId !== '' && requiredExchangeIds.includes(exchangeId);

            passphraseField.classList.toggle('d-none', !requiresPassphrase);
            passphraseInput.disabled = !requiresPassphrase;

            if (!requiresPassphrase) {
                passphraseInput.value = '';
            }
        };

        if (exchangeSelect) {
            exchangeSelect.addEventListener('change', render);
        }

        render();
    });
}

function copyFromSourceElement(sourceElement) {
    if (!sourceElement || typeof sourceElement.select !== 'function') {
        return false;
    }

    sourceElement.focus();
    sourceElement.select();

    if (typeof sourceElement.setSelectionRange === 'function') {
        sourceElement.setSelectionRange(0, sourceElement.value.length);
    }

    try {
        return document.execCommand('copy');
    } catch (error) {
        return false;
    }
}

function copyFromTemporaryElement(value) {
    const input = document.createElement('textarea');
    input.value = value;
    input.setAttribute('readonly', 'readonly');
    input.style.position = 'fixed';
    input.style.opacity = '0';
    input.style.pointerEvents = 'none';
    input.style.left = '-9999px';
    input.style.top = '0';
    document.body.appendChild(input);
    input.focus();
    input.select();
    input.setSelectionRange(0, input.value.length);

    let successful = false;

    try {
        successful = document.execCommand('copy');
    } catch (error) {
        successful = false;
    }

    document.body.removeChild(input);

    return successful;
}

function copyTextToClipboard(value, sourceElement = null) {
    if (copyFromSourceElement(sourceElement)) {
        return Promise.resolve();
    }

    if (navigator.clipboard && window.isSecureContext) {
        return navigator.clipboard.writeText(value);
    }

    return copyFromTemporaryElement(value)
        ? Promise.resolve()
        : Promise.reject(new Error('Copy command failed'));
}

function initExchangeApiWhitelistCopyButtons() {
    const buttons = Array.from(document.querySelectorAll('[data-exchange-api-whitelist-copy="true"]'));

    if (buttons.length === 0) {
        return;
    }

    buttons.forEach(function (button) {
        if (button.dataset.copyReady === 'true') {
            return;
        }

        button.dataset.copyReady = 'true';
        const originalTitle = button.getAttribute('title') || 'Copy IP Address to Whitelist';
        const originalAriaLabel = button.getAttribute('aria-label') || originalTitle;
        const icon = button.querySelector('i');
        const originalIconClass = icon ? icon.className : '';
        let resetTimer = null;

        const resetButton = function () {
            button.setAttribute('title', originalTitle);
            button.setAttribute('aria-label', originalAriaLabel);
            button.classList.remove('is-copied', 'is-copy-failed');

            if (icon) {
                icon.className = originalIconClass;
            }
        };

        button.addEventListener('click', function (event) {
            event.preventDefault();
            event.stopPropagation();

            const target = document.getElementById(button.getAttribute('data-copy-target') || '');

            if (!target || !target.value) {
                return;
            }

            copyTextToClipboard(target.value, target).then(function () {
                button.setAttribute('title', 'Copied');
                button.setAttribute('aria-label', 'IP address copied');
                button.classList.remove('is-copy-failed');
                button.classList.add('is-copied');

                if (icon) {
                    icon.className = 'fas fa-check';
                }

                if (typeof toastr !== 'undefined') {
                    toastr.success('IP address copied to clipboard.');
                }
            }).catch(function () {
                button.setAttribute('title', 'Copy failed');
                button.setAttribute('aria-label', 'Copy failed');
                button.classList.remove('is-copied');
                button.classList.add('is-copy-failed');

                if (icon) {
                    icon.className = 'fas fa-triangle-exclamation';
                }

                if (typeof toastr !== 'undefined') {
                    toastr.error('Copy failed. Select the IP address and copy it manually.');
                }
            }).finally(function () {
                window.clearTimeout(resetTimer);
                resetTimer = window.setTimeout(function () {
                    resetButton();
                }, 1500);
            });
        });
    });
}

onReady(function () {
    initExchangeAccountSubmitState();
    initExchangeAccountDeleteSubmitState();
    initExchangeAccountRichSelects();
    initExchangeAccountSymbolRichMultiselects();
    initExchangeAccountSymbolExchangeFilters();
    initExchangeAccountSymbolSearch();
    initExchangeAccountSymbolPreview();
    initExchangeAccountModeOptions();
    initExchangeAccountPassphraseVisibility();
    initExchangeApiWhitelistCopyButtons();
});
