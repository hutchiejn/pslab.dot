/**
 * Homepage JavaScript functionality
 * Handles smooth scrolling, lazy loading, and testimonials carousel
 */

// Global variables for script loading
let currentPage = 1;
let hasMorePages = false;
let isLoading = false;

$(document).ready(function() {
    // Initialize page variables from data attributes
    const scriptsData = $('#scripts-section').data();
    if (scriptsData) {
        currentPage = scriptsData.currentPage || 1;
        hasMorePages = scriptsData.hasMorePages || false;
    }

    // Smooth scroll to scripts section
    $('.scroll-to-scripts').on('click', function(e) {
        e.preventDefault();
        
        const target = $('#scripts-section');
        if (target.length) {
            // Add a subtle bounce effect to the button
            $(this).addClass('btn-clicked');
            setTimeout(() => {
                $(this).removeClass('btn-clicked');
            }, 200);
            
            // Smooth scroll with offset for better positioning
            $('html, body').animate({
                scrollTop: target.offset().top - 80 // 80px offset from top
            }, 1200, 'easeInOutCubic', function() {
                // Add a subtle highlight effect to the scripts section
                target.addClass('section-highlighted');
                setTimeout(() => {
                    target.removeClass('section-highlighted');
                }, 2000);
            });
        }
    });

    // Hide initial loading overlay after page loads
    setTimeout(function() {
        $('#initial-loading-overlay').fadeOut(500);
    }, 1000);

    // Initially hide the loading indicator
    $('#loading-indicator').hide();

    // Intersection Observer for lazy loading
    if (hasMorePages) {
        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting && !isLoading && hasMorePages) {
                    loadMoreScripts();
                }
            });
        }, {
            rootMargin: '100px' // Start loading 100px before the trigger comes into view
        });

        const trigger = document.getElementById('load-more-trigger');
        if (trigger) {
            observer.observe(trigger);
        }
    }

    // Add easing function for smooth scroll
    $.easing.easeInOutCubic = function (x, t, b, c, d) {
        if ((t/=d/2) < 1) return c/2*t*t*t + b;
        return c/2*((t-=2)*t*t + 2) + b;
    };

    // Initialize Swiper for testimonials carousel
    if (typeof Swiper !== 'undefined') {
        const testimonialsSwiper = new Swiper('.testimonials-swiper', {
            slidesPerView: 1,
            spaceBetween: 30,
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
                },
                1024: {
                    slidesPerView: 3,
                }
            }
        });
    }
});

/**
 * Load more scripts via AJAX
 */
function loadMoreScripts() {
    if (isLoading || !hasMorePages) return;
    
    isLoading = true;
    
    // Show loading indicator with animation
    $('#loading-indicator').fadeIn(300);
    
    // Get the load more URL from data attribute or construct it
    const loadMoreUrl = $('#scripts-section').data('load-more-url') || '/home/load-more-scripts';
    
    $.ajax({
        url: loadMoreUrl,
        method: 'GET',
        data: {
            page: currentPage + 1
        },
        success: function(response) {
            if (response.html) {
                // Add new scripts with fade-in effect
                const newContent = $(response.html).hide();
                $('#scripts-grid').append(newContent);
                newContent.fadeIn(600);
                
                currentPage = response.nextPage - 1;
                hasMorePages = response.hasMore;
                
                // Initialize AOS for new elements
                if (typeof AOS !== 'undefined') {
                    AOS.refresh();
                }
                
                if (!hasMorePages) {
                    $('#load-more-trigger').remove();
                    
                    // Show "All strategies loaded" message
                    setTimeout(function() {
                        $('#loading-indicator').html(`
                            <div class="text-center">
                                <i class="fas fa-check-circle text-success" style="font-size: 2rem;"></i>
                                <p class="mt-2 text-success font-weight-bold">All strategies loaded!</p>
                            </div>
                        `);
                        
                        setTimeout(function() {
                            $('#loading-indicator').fadeOut(500);
                        }, 2000);
                    }, 500);
                }
            }
        },
        error: function(xhr, status, error) {
            console.error('Error loading more scripts:', error);
            
            // Show error message
            $('#loading-indicator').html(`
                <div class="text-center">
                    <i class="fas fa-exclamation-triangle text-warning" style="font-size: 2rem;"></i>
                    <p class="mt-2 text-warning">Failed to load more strategies. Please try again.</p>
                    <button class="btn btn-sm btn-outline-primary" onclick="location.reload()">
                        <i class="fas fa-redo"></i> Retry
                    </button>
                </div>
            `);
        },
        complete: function() {
            isLoading = false;
            
            if (hasMorePages) {
                // Hide loading indicator after a short delay if there are more pages
                setTimeout(function() {
                    $('#loading-indicator').fadeOut(300);
                }, 1000);
            }
        }
    });
}

/**
 * Initialize page data for script loading
 * @param {number} page - Current page number
 * @param {boolean} hasMore - Whether there are more pages
 * @param {string} loadMoreUrl - URL for loading more scripts
 */
function initializeScriptLoading(page, hasMore, loadMoreUrl) {
    currentPage = page;
    hasMorePages = hasMore;
    
    // Store data in DOM for reference
    $('#scripts-section').data({
        'current-page': page,
        'has-more-pages': hasMore,
        'load-more-url': loadMoreUrl
    });
}