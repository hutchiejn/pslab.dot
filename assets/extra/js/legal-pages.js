/**
 * Legal Pages - Enhanced Navigation and UX
 * Implements sticky TOC with active state tracking and smooth scrolling
 */

(function() {
    'use strict';

    // Initialize when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initLegalPages);
    } else {
        initLegalPages();
    }

    function initLegalPages() {
        const toc = document.querySelector('.legal-toc');
        const tocLinks = document.querySelectorAll('.legal-toc-link');
        const sections = document.querySelectorAll('.legal-section');

        if (!toc || tocLinks.length === 0 || sections.length === 0) {
            return;
        }

        // Smooth scroll to section when TOC link is clicked
        tocLinks.forEach(link => {
            link.addEventListener('click', function(e) {
                e.preventDefault();
                const targetId = this.getAttribute('href');
                const targetSection = document.querySelector(targetId);

                if (targetSection) {
                    const offset = 80; // Account for fixed header
                    const targetPosition = targetSection.getBoundingClientRect().top + window.pageYOffset - offset;

                    window.scrollTo({
                        top: targetPosition,
                        behavior: 'smooth'
                    });

                    // Update active state immediately
                    updateActiveLink(this);
                }
            });
        });

        // Track scroll position and update active TOC link
        let ticking = false;

        window.addEventListener('scroll', function() {
            if (!ticking) {
                window.requestAnimationFrame(function() {
                    updateActiveLinkOnScroll();
                    ticking = false;
                });
                ticking = true;
            }
        });

        function updateActiveLinkOnScroll() {
            let currentSection = null;
            const scrollPosition = window.pageYOffset + 150; // Offset for better UX

            // Find the current section
            sections.forEach(section => {
                const sectionTop = section.offsetTop;
                const sectionHeight = section.offsetHeight;

                if (scrollPosition >= sectionTop && scrollPosition < sectionTop + sectionHeight) {
                    currentSection = section;
                }
            });

            // Update active link
            if (currentSection) {
                const currentId = currentSection.getAttribute('id');
                const activeLink = document.querySelector(`.legal-toc-link[href="#${currentId}"]`);

                if (activeLink) {
                    updateActiveLink(activeLink);
                }
            }
        }

        function updateActiveLink(activeLink) {
            // Remove active class from all links
            tocLinks.forEach(link => link.classList.remove('active'));

            // Add active class to current link
            activeLink.classList.add('active');
        }

        // Set initial active state
        if (tocLinks.length > 0) {
            tocLinks[0].classList.add('active');
        }

        // Handle hash navigation on page load
        if (window.location.hash) {
            setTimeout(() => {
                const targetSection = document.querySelector(window.location.hash);
                if (targetSection) {
                    const offset = 80;
                    const targetPosition = targetSection.getBoundingClientRect().top + window.pageYOffset - offset;

                    window.scrollTo({
                        top: targetPosition,
                        behavior: 'smooth'
                    });

                    const activeLink = document.querySelector(`.legal-toc-link[href="${window.location.hash}"]`);
                    if (activeLink) {
                        updateActiveLink(activeLink);
                    }
                }
            }, 100);
        }
    }

    // Add print functionality
    const printButton = document.querySelector('.legal-print-btn');
    if (printButton) {
        printButton.addEventListener('click', function(e) {
            e.preventDefault();
            window.print();
        });
    }

    // Add copy link functionality for sections
    const sectionTitles = document.querySelectorAll('.legal-section-title');
    sectionTitles.forEach(title => {
        const section = title.closest('.legal-section');
        if (section && section.id) {
            title.style.cursor = 'pointer';
            title.setAttribute('title', 'Click to copy link to this section');

            title.addEventListener('click', function() {
                const sectionId = section.id;
                const url = `${window.location.origin}${window.location.pathname}#${sectionId}`;

                // Copy to clipboard
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(url).then(() => {
                        showCopyNotification(title);
                    }).catch(err => {
                        console.error('Failed to copy:', err);
                    });
                } else {
                    // Fallback for older browsers
                    const textArea = document.createElement('textarea');
                    textArea.value = url;
                    textArea.style.position = 'fixed';
                    textArea.style.left = '-999999px';
                    document.body.appendChild(textArea);
                    textArea.select();
                    try {
                        document.execCommand('copy');
                        showCopyNotification(title);
                    } catch (err) {
                        console.error('Failed to copy:', err);
                    }
                    document.body.removeChild(textArea);
                }
            });
        }
    });

    function showCopyNotification(element) {
        const notification = document.createElement('span');
        notification.textContent = 'Link copied!';
        notification.style.cssText = `
            position: absolute;
            background: #8b5cf6;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 6px;
            font-size: 0.875rem;
            font-weight: 500;
            z-index: 1000;
            pointer-events: none;
            opacity: 0;
            transition: opacity 0.3s ease;
            box-shadow: 0 4px 12px rgba(139, 92, 246, 0.3);
        `;

        const rect = element.getBoundingClientRect();
        notification.style.top = `${rect.top + window.pageYOffset - 50}px`;
        notification.style.left = `${rect.left + window.pageXOffset}px`;

        document.body.appendChild(notification);

        // Fade in
        setTimeout(() => {
            notification.style.opacity = '1';
        }, 10);

        // Fade out and remove
        setTimeout(() => {
            notification.style.opacity = '0';
            setTimeout(() => {
                document.body.removeChild(notification);
            }, 300);
        }, 2000);
    }

    // Add keyboard navigation for TOC
    const tocList = document.querySelector('.legal-toc-list');
    if (tocList) {
        tocList.addEventListener('keydown', function(e) {
            const focusedLink = document.activeElement;
            if (!focusedLink.classList.contains('legal-toc-link')) return;

            const links = Array.from(document.querySelectorAll('.legal-toc-link'));
            const currentIndex = links.indexOf(focusedLink);

            if (e.key === 'ArrowDown' || e.key === 'ArrowRight') {
                e.preventDefault();
                const nextIndex = (currentIndex + 1) % links.length;
                links[nextIndex].focus();
            } else if (e.key === 'ArrowUp' || e.key === 'ArrowLeft') {
                e.preventDefault();
                const prevIndex = (currentIndex - 1 + links.length) % links.length;
                links[prevIndex].focus();
            } else if (e.key === 'Home') {
                e.preventDefault();
                links[0].focus();
            } else if (e.key === 'End') {
                e.preventDefault();
                links[links.length - 1].focus();
            }
        });
    }

    // Add reading progress indicator
    const progressBar = createProgressBar();
    if (progressBar) {
        window.addEventListener('scroll', updateProgressBar);
    }

    function createProgressBar() {
        const bar = document.createElement('div');
        bar.className = 'legal-reading-progress';
        bar.style.cssText = `
            position: fixed;
            top: 0;
            left: 0;
            width: 0%;
            height: 3px;
            background: linear-gradient(90deg, #8b5cf6 0%, #a78bfa 100%);
            z-index: 9999;
            transition: width 0.1s ease;
        `;

        const mainContent = document.querySelector('#main-content');
        if (mainContent) {
            document.body.appendChild(bar);
            return bar;
        }
        return null;
    }

    function updateProgressBar() {
        const progressBar = document.querySelector('.legal-reading-progress');
        if (!progressBar) return;

        const windowHeight = window.innerHeight;
        const documentHeight = document.documentElement.scrollHeight - windowHeight;
        const scrolled = window.pageYOffset;
        const progress = (scrolled / documentHeight) * 100;

        progressBar.style.width = `${Math.min(progress, 100)}%`;
    }

})();
