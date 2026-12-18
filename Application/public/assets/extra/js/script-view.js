/**
 * Script View Page - JavaScript
 * Handles all interactive functionality for the script detail page
 */

// Global activation counter to invalidate stale tab activations
let tabActivationId = 0;

// Centralize per-tab lifecycle state
const tabState = {
    screenshots: {
        swiper: null,
        initialized: false
    },
    testimonials: {
        swiper: null,
        initialized: false
    },
    overview: {
        initialized: false,
        activationId: null
    },
    features: {
        initialized: false,
        activationId: null
    },
    performance: {
        initialized: false,
        activationId: null
    },
    settings: {
        initialized: false,
        activationId: null
    }
};

document.addEventListener('DOMContentLoaded', function() {
    console.log('Script view page loaded');
    
    // Bind Fancybox using data attributes and default behavior (includes hash plugin)
    initFancyboxBindings();

    // Initialize global elements (not tab-specific)
    initGlobalElements();
    
    // Setup tab lifecycle listeners
    setupTabListeners();
    
    // Initialize the first visible tab with activation token
    const firstTab = document.querySelector('.nav-link.active');
    if (firstTab) {
        const targetId = firstTab.getAttribute('data-bs-target') || firstTab.getAttribute('href');
        if (targetId) {
            const initialActivation = ++tabActivationId;
            console.log('Initializing first tab:', targetId, 'activation:', initialActivation);
            initializeTab(targetId, initialActivation);
        }
    }
});

function initFancyboxBindings() {
    if (typeof Fancybox === 'undefined' || typeof Fancybox.bind !== 'function') {
        console.log('Fancybox is not available');
        return;
    }

    // Gallery hash format will follow: #itemSlide-<index>
    Fancybox.bind('[data-fancybox="itemSlide"]');

    // Keep testimonial videos working with default Fancybox behavior
    Fancybox.bind('[data-fancybox="testimonial-video"]');
}

function setupTabListeners() {
    const tabButtons = document.querySelectorAll('[data-bs-toggle="tab"]');
    
    tabButtons.forEach(button => {
        // When tab is shown, initialize its content with activation token
        button.addEventListener('shown.bs.tab', (e) => {
            const targetId = e.target.getAttribute('data-bs-target') || e.target.getAttribute('href');
            const currentActivation = ++tabActivationId;
            
            console.log('Tab shown:', targetId, 'activation:', currentActivation);
            
            // Defer initialization until after Bootstrap transition completes
            requestAnimationFrame(() => {
                // Guard: Check if this activation is still valid
                if (currentActivation !== tabActivationId) {
                    console.log('Stale activation detected, skipping init:', targetId, currentActivation);
                    return;
                }
                
                // Guard: Verify tab is still active
                const tab = document.querySelector(targetId);
                if (!tab || !tab.classList.contains('show', 'active')) {
                    console.log('Tab no longer active, skipping init:', targetId);
                    return;
                }
                
                initializeTab(targetId, currentActivation);
            });
        });
        
        // When tab is hidden, cleanup its resources
        button.addEventListener('hidden.bs.tab', (e) => {
            const targetId = e.target.getAttribute('data-bs-target') || e.target.getAttribute('href');
            console.log('Tab hidden:', targetId);
            cleanupTab(targetId);
        });
        
        // Keyboard navigation
        button.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                this.blur();
            }
        });
    });
    
    // Arrow key navigation for tabs
    const tabList = document.getElementById('scriptTabs');
    if (tabList) {
        tabList.addEventListener('keydown', function(e) {
            const tabs = Array.from(this.querySelectorAll('.nav-link'));
            const currentIndex = tabs.findIndex(tab => tab === document.activeElement);
            
            if (e.key === 'ArrowRight' || e.key === 'ArrowDown') {
                e.preventDefault();
                const nextIndex = (currentIndex + 1) % tabs.length;
                tabs[nextIndex].focus();
            } else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') {
                e.preventDefault();
                const prevIndex = (currentIndex - 1 + tabs.length) % tabs.length;
                tabs[prevIndex].focus();
            } else if (e.key === 'Home') {
                e.preventDefault();
                tabs[0].focus();
            } else if (e.key === 'End') {
                e.preventDefault();
                tabs[tabs.length - 1].focus();
            }
        });
    }
}

function initializeTab(targetId, activationId) {
    if (!targetId) return;
    
    // Guard: Check activation is still valid
    if (activationId !== tabActivationId) {
        console.log('Activation invalidated during init:', targetId, activationId);
        return;
    }
    
    const tabId = targetId.replace('#', '');
    console.log('Initializing tab:', tabId, 'activation:', activationId);
    
    if (tabId === 'overview' || tabId.includes('overview')) {
        initOverviewTab(targetId, activationId);
    } else if (tabId === 'features' || tabId.includes('features')) {
        initFeaturesTab(targetId, activationId);
    } else if (tabId === 'performance' || tabId.includes('performance')) {
        initPerformanceTab(targetId, activationId);
    } else if (tabId === 'settings' || tabId.includes('settings')) {
        initSettingsTab(targetId, activationId);
    }
}

function cleanupTab(targetId) {
    if (!targetId) return;
    
    const tabId = targetId.replace('#', '');
    console.log('Cleaning up tab:', tabId);
    
    if (tabId === 'overview' || tabId.includes('overview')) {
        cleanupOverviewTab();
    } else if (tabId === 'features' || tabId.includes('features')) {
        cleanupFeaturesTab();
    } else if (tabId === 'performance' || tabId.includes('performance')) {
        cleanupPerformanceTab();
    } else if (tabId === 'settings' || tabId.includes('settings')) {
        cleanupSettingsTab();
    }
}

function initOverviewTab(targetId, activationId) {
    // Guard: Check activation is still valid
    if (activationId !== tabActivationId) {
        console.log('Overview init cancelled - stale activation:', activationId);
        return;
    }
    
    if (tabState.overview.initialized && tabState.overview.activationId === activationId) {
        console.log('Overview tab already initialized for this activation');
        return;
    }
    
    const tab = document.querySelector(targetId);
    if (!tab) return;
    
    // Guard: Verify tab is still active
    if (!tab.classList.contains('show')) {
        console.log('Overview tab no longer active, aborting init');
        return;
    }
    
    console.log('Initializing overview tab, activation:', activationId);
    
    // Guard before initializing gallery
    if (activationId !== tabActivationId) return;
    
    // Initialize screenshot gallery (scoped to this tab)
    initScreenshotsGallery(tab, activationId);
    
    // Guard before initializing testimonials
    if (activationId !== tabActivationId) return;
    
    // Initialize testimonials (scoped to this tab)
    initTestimonials(tab, activationId);
    
    tabState.overview.initialized = true;
    tabState.overview.activationId = activationId;
}

function cleanupOverviewTab() {
    console.log('Cleaning up overview tab');
    
    // Cleanup screenshots
    if (tabState.screenshots.swiper) {
        tabState.screenshots.swiper.destroy(true, true);
        tabState.screenshots.swiper = null;
    }
    
    // Cleanup testimonials
    if (tabState.testimonials.swiper) {
        tabState.testimonials.swiper.destroy(true, true);
        tabState.testimonials.swiper = null;
    }
    
    tabState.overview.initialized = false;
    tabState.overview.activationId = null;
    tabState.screenshots.initialized = false;
    tabState.testimonials.initialized = false;
}

function initScreenshotsGallery(tab, activationId) {
    // Guard: Check activation is still valid
    if (activationId !== tabActivationId) {
        console.log('Screenshots init cancelled - stale activation');
        return;
    }
    
    if (tabState.screenshots.initialized) return;
    
    const screenshotsSwiper = tab.querySelector('.item-swiper .swiper');
    const prevBtn = tab.querySelector('#itemSwiperPrev');
    const nextBtn = tab.querySelector('#itemSwiperNext');
    
    if (!screenshotsSwiper || !prevBtn || !nextBtn) {
        console.log('Screenshots elements not found');
        return;
    }
    
    if (typeof Swiper === 'undefined') {
        console.log('Swiper not available for screenshots gallery');
        return;
    }

    console.log('Initializing screenshots gallery');

    tabState.screenshots.swiper = new Swiper(screenshotsSwiper, {
        slidesPerView: 'auto',
        spaceBetween: 12,
        watchOverflow: true,
        navigation: {
            prevEl: prevBtn,
            nextEl: nextBtn,
        },
        breakpoints: {
            0: {
                spaceBetween: 8,
            },
            768: {
                spaceBetween: 10,
            },
            992: {
                spaceBetween: 12,
            },
        },
    });
    
    tabState.screenshots.initialized = true;
}

function initTestimonials(tab, activationId) {
    // Guard: Check activation is still valid
    if (activationId !== tabActivationId) {
        console.log('Testimonials init cancelled - stale activation');
        return;
    }
    
    if (tabState.testimonials.initialized) return;
    
    const swiperContainer = tab.querySelector('.testimonials-swiper');
    if (!swiperContainer) {
        console.log('Testimonials swiper not found');
        return;
    }
    
    console.log('Initializing testimonials');
    
    // Initialize Swiper
    if (typeof Swiper !== 'undefined') {
        // Guard before creating Swiper
        if (activationId !== tabActivationId) return;
        
        tabState.testimonials.swiper = new Swiper(swiperContainer, {
            slidesPerView: 1,
            spaceBetween: 20,
            loop: true,
            autoplay: {
                delay: 5000,
                disableOnInteraction: false,
            },
            pagination: {
                el: '.swiper-pagination',
                clickable: true,
            },
            breakpoints: {
                768: {
                    slidesPerView: 2,
                    spaceBetween: 24,
                },
                1024: {
                    slidesPerView: 3,
                    spaceBetween: 30,
                },
            },
        });
    }
    
    tabState.testimonials.initialized = true;
}

function initFeaturesTab(targetId, activationId) {
    // Guard: Check activation is still valid
    if (activationId !== tabActivationId) {
        console.log('Features init cancelled - stale activation');
        return;
    }
    
    if (tabState.features.initialized && tabState.features.activationId === activationId) return;
    
    const tab = document.querySelector(targetId);
    if (!tab) return;
    
    // Guard: Verify tab is still active
    if (!tab.classList.contains('show')) {
        console.log('Features tab no longer active, aborting init');
        return;
    }
    
    console.log('Initializing features tab, activation:', activationId);
    
    // Add any features-specific initialization here
    
    tabState.features.initialized = true;
    tabState.features.activationId = activationId;
}

function cleanupFeaturesTab() {
    console.log('Cleaning up features tab');
    tabState.features.initialized = false;
    tabState.features.activationId = null;
}

function initPerformanceTab(targetId, activationId) {
    // Guard: Check activation is still valid
    if (activationId !== tabActivationId) {
        console.log('Performance init cancelled - stale activation');
        return;
    }
    
    if (tabState.performance.initialized && tabState.performance.activationId === activationId) return;
    
    const tab = document.querySelector(targetId);
    if (!tab) return;
    
    // Guard: Verify tab is still active
    if (!tab.classList.contains('show')) {
        console.log('Performance tab no longer active, aborting init');
        return;
    }
    
    console.log('Initializing performance tab, activation:', activationId);
    
    // Performance tab initialization is handled by performance-calculator.js
    // This is just a placeholder for any additional initialization
    
    tabState.performance.initialized = true;
    tabState.performance.activationId = activationId;
}

function cleanupPerformanceTab() {
    console.log('Cleaning up performance tab');
    
    // Invalidate any ongoing performance calculations/renders
    if (typeof performanceRenderToken !== 'undefined') {
        performanceRenderToken++;
        console.log('Invalidated performance render token:', performanceRenderToken);
    }
    
    tabState.performance.initialized = false;
    tabState.performance.activationId = null;
}

function initSettingsTab(targetId, activationId) {
    // Guard: Check activation is still valid
    if (activationId !== tabActivationId) {
        console.log('Settings init cancelled - stale activation');
        return;
    }
    
    if (tabState.settings.initialized && tabState.settings.activationId === activationId) return;
    
    const tab = document.querySelector(targetId);
    if (!tab) return;
    
    // Guard: Verify tab is still active
    if (!tab.classList.contains('show')) {
        console.log('Settings tab no longer active, aborting init');
        return;
    }
    
    console.log('Initializing settings tab, activation:', activationId);
    
    // Add any settings-specific initialization here
    
    tabState.settings.initialized = true;
    tabState.settings.activationId = activationId;
}

function cleanupSettingsTab() {
    console.log('Cleaning up settings tab');
    tabState.settings.initialized = false;
    tabState.settings.activationId = null;
}

function initGlobalElements() {
    console.log('Initializing global elements');
    
    // Initialize Bootstrap tooltips (global, not tab-specific)
    const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltipTriggerList.forEach(function (tooltipTriggerEl) {
        new bootstrap.Tooltip(tooltipTriggerEl);
    });
    
    // Copy to clipboard functionality (global)
    const copyBtn = document.querySelector('.copy-link-btn');
    if (copyBtn) {
        copyBtn.addEventListener('click', function() {
            const link = this.getAttribute('data-link');
            
            // Modern clipboard API with fallback
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(link).then(function() {
                    showCopyToast();
                }).catch(function(err) {
                    console.error('Failed to copy: ', err);
                    fallbackCopyTextToClipboard(link);
                });
            } else {
                fallbackCopyTextToClipboard(link);
            }
        });
    }
}

// Show copy success toast
function showCopyToast() {
    if (typeof toastr !== 'undefined') {
        toastr.success('Link copied to clipboard!');
    } else {
        alert('Link copied to clipboard!');
    }
}

// Fallback copy function for older browsers
function fallbackCopyTextToClipboard(text) {
    const textArea = document.createElement("textarea");
    textArea.value = text;
    textArea.style.position = "fixed";
    textArea.style.top = "0";
    textArea.style.left = "0";
    textArea.style.width = "2em";
    textArea.style.height = "2em";
    textArea.style.padding = "0";
    textArea.style.border = "none";
    textArea.style.outline = "none";
    textArea.style.boxShadow = "none";
    textArea.style.background = "transparent";
    document.body.appendChild(textArea);
    textArea.focus();
    textArea.select();
    
    try {
        const successful = document.execCommand('copy');
        if (successful) {
            showCopyToast();
        }
    } catch (err) {
        console.error('Fallback: Could not copy text: ', err);
        alert('Failed to copy link. Please copy manually: ' + text);
    }
    
    document.body.removeChild(textArea);
}
