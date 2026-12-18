(function($) {
    "use strict";

    document.querySelectorAll('[data-year]').forEach(function(el) {
        el.textContent = new Date().getFullYear();
    });

    let inputNumeric = document.querySelectorAll('.input-numeric');
    if (inputNumeric) {
        inputNumeric.forEach((el) => {
            el.oninput = () => {
                el.value = el.value.replace(/[^0-9]/g, '').substr(0, 6);
            };
        });
    }

    let clipboardBtn = document.querySelectorAll(".btn-copy");
    if (clipboardBtn) {
        clipboardBtn.forEach((el) => {
            let clipboard = new ClipboardJS(el);
            clipboard.on("success", () => {
                toastr.success(getConfig.copiedToClipboardSuccess);
            });
        });
    }

    const trackMetaPixelAction = (element) => {
        const eventName = element.getAttribute('data-meta-pixel-event');
        const payload = element.getAttribute('data-meta-pixel-payload');

        if (!eventName || typeof window.trackMetaPixelEvent !== 'function') {
            return;
        }

        try {
            window.trackMetaPixelEvent(eventName, payload ? JSON.parse(payload) : {});
        } catch (error) {
            window.trackMetaPixelEvent(eventName, {});
        }
    };

    let actionConfirm = $('.action-confirm');
    if (actionConfirm.length) {
        actionConfirm.off('click');
        actionConfirm.on('click.actionConfirm', function(e) {
            if (!confirm(getConfig.actionConfirm)) {
                e.preventDefault();
                return;
            }

            trackMetaPixelAction(this);
        });
    }

    let actionConfirmModal = $('.action-confirm-modal');
    if (actionConfirmModal.length) {
        actionConfirmModal.off('click');
        actionConfirmModal.on('click.actionConfirmModal', function(e) {
            e.preventDefault();

            const trigger = this;
            const form = trigger.closest('form');
            if (!form) {
                return;
            }

            const confirmTitle = trigger.getAttribute('data-confirm-title') || 'Please confirm';
            const confirmText = trigger.getAttribute('data-confirm-text') || '';
            const confirmButtonText = trigger.getAttribute('data-confirm-button') || 'Continue';
            const cancelButtonText = trigger.getAttribute('data-cancel-button') || 'Close';

            const submitForm = () => {
                trackMetaPixelAction(trigger);
                HTMLFormElement.prototype.submit.call(form);
            };

            if (typeof Swal !== 'undefined' && typeof Swal.fire === 'function') {
                Swal.fire({
                    title: confirmTitle,
                    text: confirmText,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: confirmButtonText,
                    cancelButtonText: cancelButtonText,
                    confirmButtonColor: '#7f52ff',
                    cancelButtonColor: '#3a3454',
                    reverseButtons: true,
                }).then((result) => {
                    if (result.isConfirmed) {
                        submitForm();
                    }
                });

                return;
            }

            if (confirm(confirmText || confirmTitle)) {
                submitForm();
            }
        });
    }

    if ($('[data-aos]').length > 0) {
        AOS.init({ once: true, disable: 'mobile' });
    }

    const dropdowns = Array.from(document.querySelectorAll('[data-dropdown]'));
    if (dropdowns.length) {
        const getDropdownButton = (dropdownEl) => {
            return dropdownEl.querySelector('.drop-down-btn, .auth-dropdown-btn');
        };

        const getDropdownMenu = (dropdownEl) => {
            return dropdownEl.querySelector('.drop-down-menu, .auth-dropdown-menu');
        };

        // Pass 026F: keep closed modern menus out of the keyboard/accessibility tree.
        const modernDropdown = dropdownEl => !!dropdownEl.closest('[data-nav-mobile="026d"]');
        const desktopDropdown = dropdownEl => modernDropdown(dropdownEl) && window.matchMedia('(min-width: 1200px)').matches;
        const setDropdownExpanded = (dropdownEl, expanded) => {
            const menu = getDropdownMenu(dropdownEl);
            if (menu && modernDropdown(dropdownEl)) {
                menu.inert = !expanded;
                if (!expanded) menu.style.removeProperty('translate');
            }
            const trigger = getDropdownButton(dropdownEl);
            if (trigger?.hasAttribute('aria-expanded')) {
                trigger.setAttribute('aria-expanded', String(expanded));
            }
        };

        const closeDropdown = (dropdownEl) => {
            dropdownEl.classList.remove('active');
            dropdownEl.classList.remove('animated');
            setDropdownExpanded(dropdownEl, false);
        };

        const closeAllDropdowns = (exceptEl = null) => {
            dropdowns.forEach((dropdownEl) => {
                if (dropdownEl !== exceptEl) {
                    closeDropdown(dropdownEl);
                }
            });
        };

        const updateDropdownPosition = (dropdownEl) => {
            const dropdownButton = getDropdownButton(dropdownEl);
            const dropdownMenu = getDropdownMenu(dropdownEl);

            if (!dropdownButton || !dropdownMenu) {
                return;
            }

            if (modernDropdown(dropdownEl)) {
                dropdownMenu.style.removeProperty('translate');
            }
            const shouldOpenUpward =
                dropdownEl.getAttribute('data-dropdown-position') !== 'top' &&
                dropdownEl.getBoundingClientRect().top + dropdownMenu.offsetHeight > window.innerHeight - 60;

            if (shouldOpenUpward) {
                dropdownMenu.style.top = 'auto';
                dropdownMenu.style.bottom = `${dropdownButton.offsetHeight || 40}px`;
            } else {
                dropdownMenu.style.top = `${dropdownButton.offsetHeight || 40}px`;
                dropdownMenu.style.bottom = 'auto';
            }
            if (desktopDropdown(dropdownEl)) {
                // Measure the unshifted panel, then keep it within the viewport.
                const bounds = dropdownMenu.getBoundingClientRect();
                const edge = 12;
                const shift = Math.max(edge - bounds.left, Math.min(0, document.documentElement.clientWidth - edge - bounds.right));
                if (shift !== 0) dropdownMenu.style.translate = `${shift}px 0`;
            }
        };

        dropdowns.forEach((dropdownEl) => {
            const dropdownButton = getDropdownButton(dropdownEl);
            const dropdownMenu = getDropdownMenu(dropdownEl);

            if (!dropdownButton || !dropdownMenu) {
                return;
            }

            if (modernDropdown(dropdownEl)) setDropdownExpanded(dropdownEl, dropdownEl.classList.contains('active'));
            const toggleDropdown = () => {
                const isActive = dropdownEl.classList.contains('active');

                closeAllDropdowns(dropdownEl);

                if (isActive) {
                    closeDropdown(dropdownEl);
                    return;
                }

                dropdownEl.classList.add('active');
                setDropdownExpanded(dropdownEl, true);
                updateDropdownPosition(dropdownEl);

                requestAnimationFrame(() => {
                    if (dropdownEl.classList.contains('active')) dropdownEl.classList.add('animated');
                });
            };

            dropdownButton.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                toggleDropdown();
            });

            if (dropdownButton.hasAttribute('aria-expanded')) {
                dropdownEl.addEventListener('keydown', function(e) {
                    const boundary = modernDropdown(dropdownEl) && dropdownEl.classList.contains('active') && ['Home', 'End'].includes(e.key);
                    if (!boundary && e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
                    const direction = e.key === 'ArrowDown' ? 1 : -1;

                    const links = [...dropdownMenu.querySelectorAll('a[href]')];
                    if (!links.length) return;

                    e.preventDefault();
                    if (!dropdownEl.classList.contains('active')) {
                        toggleDropdown();
                    }

                    const index = links.indexOf(document.activeElement);
                    const next = boundary ? links[e.key === 'Home' ? 0 : links.length - 1] : index === -1
                        ? links[direction === 1 ? 0 : links.length - 1]
                        : links[(index + direction + links.length) % links.length];
                    const origin = document.activeElement;
                    const focusLink = () => {
                        if (dropdownEl.classList.contains('active') && document.activeElement === origin) {
                            next.getBoundingClientRect();
                            next.focus();
                        }
                    };
                    requestAnimationFrame(focusLink);
                    if (modernDropdown(dropdownEl)) setTimeout(focusLink, 100);
                });
            }

            if (modernDropdown(dropdownEl)) {
                dropdownEl.addEventListener('focusout', event => {
                    if (desktopDropdown(dropdownEl) && event.relatedTarget && !dropdownEl.contains(event.relatedTarget)) closeDropdown(dropdownEl);
                });
            }
            dropdownMenu.addEventListener('click', function(e) {
                e.stopPropagation();
            });

            window.addEventListener('resize', function() {
                if (dropdownEl.classList.contains('active')) {
                    updateDropdownPosition(dropdownEl);
                }
            });

            window.addEventListener('scroll', function() {
                if (dropdownEl.classList.contains('active')) {
                    updateDropdownPosition(dropdownEl);
                }
            });
        });

        document.addEventListener('click', function(e) {
            if (!e.target.closest('[data-dropdown]')) {
                closeAllDropdowns();
            }
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                const focusedDropdown = document.activeElement?.closest('[data-dropdown].active');
                const trigger = focusedDropdown && getDropdownButton(focusedDropdown);
                if (trigger instanceof HTMLButtonElement) {
                    trigger.focus();
                }
                closeAllDropdowns();
            }
        });
    }

    let navbar = document.querySelector(".nav-bar");
    if (navbar) {
        let navbarOp = () => {
            if (window.scrollY > 0) {
                navbar.classList.add("scrolling");
            } else {
                navbar.classList.remove("scrolling");
            }
        };
        window.addEventListener("scroll", navbarOp);
        window.addEventListener("load", navbarOp);
    }

    let navbarMenu = document.querySelector(".nav-bar-menu"),
        navbarMenuBtn = document.querySelector(".nav-bar-menu-btn");
    // Pass 026D: modern mobile drawer; keep the existing legacy/Tester's handler below.
    const modernDrawer = navbar?.matches('[data-nav-mobile="026d"]');
    if (modernDrawer && navbarMenu && navbarMenuBtn) {
        const panel = navbarMenu.querySelector('.nav-bar-links');
        const closeButton = panel.querySelector('.nav-bar-menu-close');
        const overlay = navbarMenu.querySelector('.overlay');
        const mobile = window.matchMedia('(max-width: 1199.98px)');
        const account = navbar.querySelector('.nav-bar-actions > .user-menu');
        const slot = panel.querySelector('[data-nav-account-slot]');
        const anchor = account && document.createComment('desktop account position');
        if (anchor) account.before(anchor);
        let previousFocus = null;
        let lockedBody = false;
        let inerted = [];
        const opened = () => navbarMenu.classList.contains('show');
        const resetGroup = (group) => {
            group.classList.remove('active', 'animated');
            group.querySelector('.drop-down-btn')?.setAttribute('aria-expanded', 'false');
            const menu = group.querySelector('.drop-down-menu');
            if (menu) {
                menu.inert = true;
                menu.style.removeProperty('translate');
            }
        };
        const resetGroups = () => panel.querySelectorAll('[data-dropdown]').forEach(resetGroup);
        const focusables = () => Array.from(panel.querySelectorAll('a[href], button, input, select, textarea, [tabindex]'))
            .filter(el => !el.disabled && el.tabIndex >= 0 && el.getClientRects().length && getComputedStyle(el).visibility === 'visible' && !el.closest('[inert]') && !el.closest('[data-dropdown]:not(.active) .drop-down-menu'));
        const isolate = () => {
            // Inert the background without disabling the overlay or the drawer itself.
            for (let node = panel; node && node !== document.body; node = node.parentElement) {
                for (const sibling of node.parentElement.children) {
                    if (sibling === node || sibling === overlay || sibling.inert || /^(SCRIPT|STYLE|LINK|TEMPLATE)$/.test(sibling.tagName)) continue;
                    sibling.inert = true;
                    inerted.push(sibling);
                }
            }
        };
        const restoreBackground = () => {
            inerted.forEach(el => { el.inert = false; });
            inerted = [];
        };
        const closeDrawer = (restoreFocus = true) => {
            if (!opened()) return;
            resetGroups();
            navbarMenu.classList.remove('show');
            navbar.classList.remove('menu-open');
            navbarMenuBtn.setAttribute('aria-expanded', 'false');
            panel.removeAttribute('aria-modal');
            panel.removeAttribute('role');
            panel.removeAttribute('aria-label');
            restoreBackground();
            if (lockedBody) document.body.classList.remove('overflow-hidden');
            lockedBody = false;
            if (restoreFocus && mobile.matches) {
                const target = previousFocus?.isConnected && previousFocus.getClientRects().length ? previousFocus : navbarMenuBtn;
                target.getBoundingClientRect();
                target.focus({preventScroll: true});
                const ensureFocus = () => { if (!opened() && mobile.matches && (document.activeElement === document.body || panel.contains(document.activeElement))) target.focus({preventScroll: true}); };
                requestAnimationFrame(ensureFocus);
                setTimeout(ensureFocus, 100);
                setTimeout(ensureFocus, 350);
            }
            if (panel.contains(document.activeElement)) document.activeElement.blur();
            panel.inert = mobile.matches;
            previousFocus = null;
        };
        const syncViewport = () => {
            const wasOpen = opened();
            if (!mobile.matches) closeDrawer(false);
            if (account && slot && anchor) {
                resetGroup(account);
                if (mobile.matches) slot.append(account);
                else anchor.after(account);
            }
            panel.inert = mobile.matches && !opened();
            if (!mobile.matches && wasOpen) navbar.querySelector('.nav-bar-primary > a, .nav-bar-primary > .drop-down > button')?.focus({preventScroll: true});
        };
        const openDrawer = () => {
            if (!mobile.matches || opened()) return;
            previousFocus = document.activeElement;
            resetGroups();
            panel.inert = false;
            panel.scrollTop = 0;
            navbarMenu.classList.add('show');
            navbar.classList.add('menu-open');
            navbarMenuBtn.setAttribute('aria-expanded', 'true');
            panel.setAttribute('role', 'dialog');
            panel.setAttribute('aria-modal', 'true');
            panel.setAttribute('aria-label', panel.querySelector('.nav-mobile-heading')?.textContent.trim() || 'Navigation');
            lockedBody = !document.body.classList.contains('overflow-hidden');
            if (lockedBody) document.body.classList.add('overflow-hidden');
            isolate();
            // Flush visibility before moving focus from the now-inert trigger.
            closeButton.getBoundingClientRect();
            closeButton.focus({preventScroll: true});
            const ensureFocus = () => { if (opened() && !panel.contains(document.activeElement)) closeButton.focus({preventScroll: true}); };
            requestAnimationFrame(ensureFocus);
            setTimeout(ensureFocus, 100);
            setTimeout(ensureFocus, 350);
        };
        navbarMenuBtn.addEventListener('click', openDrawer);
        closeButton.addEventListener('click', () => closeDrawer());
        overlay?.addEventListener('click', () => closeDrawer());
        panel.addEventListener('click', event => {
            if (event.target.closest('a[href], [data-upload-btn]') && opened()) closeDrawer();
        }, true);
        document.addEventListener('keydown', event => {
            if (!opened() || !mobile.matches) return;
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopImmediatePropagation();
                const group = panel.querySelector('[data-dropdown].active');
                if (group) {
                    resetGroup(group);
                    group.querySelector('.drop-down-btn')?.focus();
                } else closeDrawer();
            } else if (event.key === 'Tab') {
                const items = focusables();
                const first = items[0], last = items[items.length - 1];
                if (!first) { event.preventDefault(); closeButton.focus(); return; }
                if (!items.includes(document.activeElement) || (event.shiftKey && document.activeElement === first) || (!event.shiftKey && document.activeElement === last)) {
                    event.preventDefault();
                    (event.shiftKey ? last : first).focus();
                }
            }
        }, true);
        mobile.addEventListener('change', syncViewport);
        syncViewport();
    } else
    if (navbarMenu && navbarMenuBtn) {
        let navbarMenuClose = navbarMenu.querySelector(".nav-bar-menu-close"),
            navbarMenuOverlay = navbarMenu.querySelector(".overlay"),
            navUploadBtn = document.querySelector(".nav-bar-menu [data-upload-btn]"),
            lastFocusedElement = null;
        
        navbarMenuBtn.onclick = () => {
            lastFocusedElement = document.activeElement;
            navbarMenu.classList.add("show");
            navbar?.classList.add("menu-open");
            navbarMenuBtn.setAttribute("aria-expanded", "true");
            document.body.classList.add("overflow-hidden");

            window.requestAnimationFrame(() => {
                if (navbarMenu.classList.contains("show")) {
                    navbarMenuClose?.focus();
                }
            });
        };

        const closeMenu = () => {
            navbarMenu.classList.remove("show");
            navbar?.classList.remove("menu-open");
            navbarMenuBtn.setAttribute("aria-expanded", "false");
            document.body.classList.remove("overflow-hidden");

            const focusTarget = lastFocusedElement instanceof HTMLElement && document.contains(lastFocusedElement)
                ? lastFocusedElement
                : navbarMenuBtn;

            window.requestAnimationFrame(() => focusTarget.focus());
            lastFocusedElement = null;
        };

        if (navbarMenuClose) {
            navbarMenuClose.onclick = closeMenu;
        }
        if (navbarMenuOverlay) {
            navbarMenuOverlay.onclick = closeMenu;
        }
        if (navUploadBtn) {
            navUploadBtn.addEventListener("click", closeMenu);
        }

        navbarMenu.querySelectorAll(".nav-bar-primary a, .nav-bar-auth a").forEach((link) => {
            link.addEventListener("click", () => {
                if (window.innerWidth < 1200) {
                    closeMenu();
                }
            });
        });
        
        // Close menu on Escape key
        document.addEventListener("keydown", (e) => {
            if (e.key === "Escape" && navbarMenu.classList.contains("show")) {
                closeMenu();
            }
        });

        window.addEventListener("resize", () => {
            if (window.innerWidth >= 1200 && navbarMenu.classList.contains("show")) {
                closeMenu();
            }
        });
    }

    let plans = document.querySelectorAll(".plans .plans-item"),
        planSwitcher = document.querySelector(".plan-switcher");
    if (planSwitcher) {
        planSwitcher.querySelectorAll(".plan-switcher-item").forEach((el, id) => {
            el.onclick = () => {
                planSwitcher.querySelectorAll(".plan-switcher-item").forEach((ele) => {
                    ele.classList.remove("active");
                });
                el.classList.add("active");
                plans.forEach((el) => {
                    el.classList.remove("active");
                });
                plans[id].classList.add("active");
            };
        });
    }

    let lazyLoad = () => {
        let lazy = $('.lazy');
        if (lazy.length) {
            lazy.Lazy({
                afterLoad: function(element) {
                    element.addClass('loaded');
                },
            });
        }
    }

    lazyLoad();

    let avatarInput = $('#change_avatar'),
        targetedImagePreview = $('#avatar_preview');
    if (avatarInput.length) {
        avatarInput.on('change', function() {
            var file = true,
                readLogoURL;
            if (file) {
                readLogoURL = function(input_file) {
                    if (input_file.files && input_file.files[0]) {
                        var reader = new FileReader();
                        reader.onload = function(e) {
                            targetedImagePreview.attr('src', e.target.result);
                        }
                        reader.readAsDataURL(input_file.files[0]);
                    }
                }
            }
            readLogoURL(this);
        });
    }

    let generatorOptionsBtn = $('#generator-options-btn'),
        generatorOptions = $('.generator-options');

    generatorOptionsBtn.on('click', function() {
        if (generatorOptions.hasClass('d-none')) {
            generatorOptions.removeClass('d-none');
        } else {
            generatorOptions.addClass('d-none');
        }
    });

    let modelEngine = $('#modelEngine'),
        negativePrompt = $('#negativePrompt'),
        sizes = $('#sizes'),
        sizesSelect = sizes.find('.form-select'),
        artStyles = $('#artStyles'),
        artStylesSelect = artStyles.find('.form-select'),
        lightningStyles = $('#lightningStyles'),
        lightningStylesSelect = lightningStyles.find('.form-select'),
        moods = $('#moods'),
        moodsSelect = moods.find('.form-select'),
        samples = $('#samples'),
        samplesSelect = samples.find('.form-select');

    function loadOptions() {
        let selectedOption = modelEngine.find('option:selected');
        if (selectedOption.data('np') == 1) {
            negativePrompt.removeClass('d-none');
        } else {
            negativePrompt.addClass('d-none');
        }

        if (selectedOption.data('sz')) {
            sizesSelect.empty();
            $.each(selectedOption.data('sz'), function(index, value) {
                sizesSelect.append($('<option>', { value: value, text: value }));
            });
            sizes.removeClass('d-none');
        } else {
            sizes.addClass('d-none');
        }

        if (selectedOption.data('as')) {
            artStylesSelect.empty();
            artStylesSelect.append($('<option>', { value: '', text: '--' }));
            $.each(selectedOption.data('as'), function(index, value) {
                artStylesSelect.append($('<option>', { value: value, text: value }));
            });
            artStyles.removeClass('d-none');
        } else {
            artStyles.addClass('d-none');
        }

        if (selectedOption.data('ls')) {
            lightningStylesSelect.empty();
            lightningStylesSelect.append($('<option>', { value: '', text: '--' }));
            $.each(selectedOption.data('ls'), function(index, value) {
                lightningStylesSelect.append($('<option>', { value: value, text: value }));
            });
            lightningStyles.removeClass('d-none');
        } else {
            lightningStyles.addClass('d-none');
        }

        if (selectedOption.data('moods')) {
            moodsSelect.empty();
            moodsSelect.append($('<option>', { value: '', text: '--' }));
            $.each(selectedOption.data('moods'), function(index, value) {
                moodsSelect.append($('<option>', { value: value, text: value }));
            });
            moods.removeClass('d-none');
        } else {
            moods.addClass('d-none');
        }

        if (selectedOption.data('samples')) {
            samplesSelect.empty();
            $.each(selectedOption.data('samples'), function(index, value) {
                samplesSelect.append($('<option>', { value: value, text: value }));
            });

            if (selectedOption.data('samples').length > 1) {
                samples.removeClass('d-none');
            } else {
                samples.addClass('d-none');
            }
        } else {
            samples.addClass('d-none');
        }
    }

    loadOptions();

    modelEngine.on('change', function() {
        loadOptions()
    });

    let generatorForm = $('#generator');

    generatorForm.on('submit', function(e) {

        var reportValidity = generatorForm[0].reportValidity();

        if (reportValidity) {

            e.preventDefault();

            let action = $(this).attr('action'),
                formData = generatorForm.serializeArray(),
                generatorPromptInput = $('#generator input'),
                generatorSamples = $('#generator select[name=samples]'),
                generatorImagesSize = $('#generator select[name=size]'),
                generatorBtn = $('#generator button'),
                generatorProcessing = $('.processing');

            let defaultImages = $('#default-images'),
                generatedImages = $('#generated-images'),
                viewAllImagesButton = $('#viewAllImagesButton'),
                faqs = $('#faqs'),
                blogArticles = $('#blogArticles');

            if (generatorPromptInput.val() === '') {
                toastr.error(getConfig.generatorPromptError);
            } else if (generatorSamples.val() === null) {
                toastr.error(getConfig.generatorSamplesError);
            } else if (generatorImagesSize.val() === null) {
                toastr.error(getConfig.generatorSizeError);
            } else {
                $.ajax({
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    url: action,
                    type: "POST",
                    data: formData,
                    dataType: 'json',
                    beforeSend: function() {
                        onAjaxStart();
                    },
                    success: function(response) {
                        onAjaxStop();
                        if ($.isEmptyObject(response.error)) {
                            $.each(response.images, function(index, item) {
                                generatedImages.prepend('<div class="col"> <div class="ai-image"> <img class="lazy" data-src="' + item.src + '" alt="' + item.prompt + '" /> <div class="spinner-border"></div> <div class="ai-image-hover"> <p class="mb-0">' + item.prompt + '</p> <div class="row g-2 alig-items-center"> <div class="col"> <a href="' + item.link + '" target="_blank" class="btn btn-primary btn-md w-100">' + getConfig.translates.viewImage + '</a> </div> <div class="col-auto"> <a href="' + item.download_link + '" class="btn btn-light btn-md px-3"><i class="fas fa-download"></i></a> </div> </div> </div> </div> </div>');
                                generatedImages.removeClass('d-none');
                                lazyLoad();
                            });
                        } else {
                            onAjaxStop();
                            generatedImages.addClass('d-none');
                            defaultImages.removeClass('d-none');
                            viewAllImagesButton.removeClass('d-none');
                            toastr.error(response.error);
                        }
                    },
                    error: function(jqXHR, textStatus, errorThrown) {
                        onAjaxStop();
                        generatedImages.addClass('d-none');
                        defaultImages.removeClass('d-none');
                        viewAllImagesButton.removeClass('d-none');
                        toastr.error(errorThrown);
                    }
                })
            }

            function onAjaxStart() {
                generatorBtn.prop('disabled', true);
                generatorForm.addClass('d-none');
                defaultImages.addClass('d-none');
                viewAllImagesButton.addClass('d-none');
                blogArticles.addClass('d-none');
                generatorProcessing.removeClass('d-none');
            }

            function onAjaxStop() {
                generatorBtn.prop('disabled', false);
                generatorProcessing.addClass('d-none');
                generatorForm.removeClass('d-none');
                viewAllImagesButton.removeClass('d-none');
                blogArticles.removeClass('d-none');
            }
        }
    });

    let editImage = $('.edit-image'),
        editImageModal = $('#editImageModal'),
        editImageModalForm = $('#editImageModal form'),
        editImageModalImg = $('#editImageModal img'),
        editModalVisibility = document.querySelector("#editImageModal select[name=visibility]");

    editImage.on('click', function(e) {
        e.preventDefault();
        let details = $(this).data('details');
        editImageModalForm.attr('action', details.action);
        editImageModalImg.attr('src', details.image);
        let visibility = editModalVisibility.querySelector(`option[value="${details.visibility}"]`);
        visibility.selected = true;
        editImageModal.modal('show');
    });

    function changeCaptchaTheme(theme) {
        let grecaptcha = $('.g-recaptcha'),
            cfturnstile = $('.cf-turnstile'),
            hcaptcha = $('.h-captcha');

        if (grecaptcha.length) {
            grecaptcha.attr("data-theme", theme);
        } else if (cfturnstile.length) {
            cfturnstile.attr("data-theme", theme);
        } else if (hcaptcha.length) {
            hcaptcha.attr("data-theme", theme);
        }
    }

    let themeBtn = document.querySelector(".btn-theme"),
        logoDark = document.querySelector(".logo-dark"),
        logoLight = document.querySelector(".logo-light");
    const syncLegacyThemeLogos = (theme) => {
        logoDark?.classList.toggle("d-none", theme === "dark");
        logoLight?.classList.toggle("d-none", theme !== "dark");
    };
    if (themeBtn) {
        themeBtn.onclick = () => {
            document.body.classList.toggle("dark");
            if (document.body.classList.contains("dark")) {
                document.cookie = "Theme=dark; expires=31 Dec 2080 12:00:00 GMT; path=/";
                syncLegacyThemeLogos("dark");
                changeCaptchaTheme('dark');
            } else {
                document.cookie = "Theme=light; expires=31 Dec 2080 12:00:00 GMT; path=/";
                syncLegacyThemeLogos("light");
                changeCaptchaTheme('light');
            }
        };
    }

    if (document.cookie.indexOf("Theme=dark") != -1) {
        document.body.classList.add("dark");
        syncLegacyThemeLogos("dark");
        changeCaptchaTheme('dark');
    } else if (document.cookie.indexOf("Theme=light") != -1) {
        document.body.classList.remove("dark");
        syncLegacyThemeLogos("light");
        changeCaptchaTheme('light');
    } else {
        // Default to dark mode when no cookie is set
        if (config.themeMode == "auto") {
            // Always default to dark mode, even if browser prefers light
            document.body.classList.add("dark");
            syncLegacyThemeLogos("dark");
            changeCaptchaTheme('dark');
            
            // Commented out: Original code that checked browser preference
            // if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
            //     document.body.classList.add("dark");
            //     logoDark.classList.add("d-none");
            //     logoLight.classList.remove("d-none");
            //     changeCaptchaTheme('dark');
            // } else {
            //     document.body.classList.remove("dark");
            //     logoLight.classList.add("d-none");
            //     logoDark.classList.remove("d-none");
            //     changeCaptchaTheme('light');
            // }
        } else if (config.themeMode == "dark") {
            document.body.classList.add("dark");
            syncLegacyThemeLogos("dark");
            changeCaptchaTheme('dark');
        } else {
            // Light mode fallback - only used if explicitly set in config
            document.body.classList.remove("dark");
            syncLegacyThemeLogos("light");
            changeCaptchaTheme('light');
        }
    }
})(jQuery);
