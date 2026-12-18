/**
 * Access Status Badge - Interaction Handler
 * 
 * Manages badge interactions, visual state updates, and polling lifecycle.
 * Handles click/keyboard events to toggle the status panel.
 */

(function() {
    'use strict';

    class AccessStatusBadge {
        constructor(badgeElement, panelElement, manager) {
            this.badge = badgeElement;
            this.panel = panelElement;
            this.manager = manager;
            this.isOpen = false;
            
            this.init();
        }

        init() {
            if (!this.badge || !this.panel || !this.manager) {
                console.error('AccessStatusBadge: Missing required elements or manager');
                return;
            }

            this.attachEventListeners();
            this.subscribeToManagerEvents();
            
            // Load initial status from cache or fetch
            this.manager.init().catch(error => {
                console.error('Failed to initialize status manager:', error);
            });
        }

        attachEventListeners() {
            // Handle badge wrapper click
            if (this.badge) {
                this.badge.addEventListener('click', (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    this.togglePanel();
                });

                this.badge.addEventListener('keydown', (e) => {
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        e.stopPropagation();
                        this.togglePanel();
                    }
                });
            }
            
            // Handle "View Details" button in dropdown
            const viewDetailsBtn = document.querySelector('.access-status-view-details');
            if (viewDetailsBtn) {
                viewDetailsBtn.addEventListener('click', (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    this.togglePanel();
                });
            }
        }

        subscribeToManagerEvents() {
            // Listen for status changes from manager
            this.manager.on('statusChanged', (data) => {
                this.updateBadgeVisualState(data);
            });

            this.manager.on('cacheLoaded', (data) => {
                this.updateBadgeVisualState(data);
            });

            this.manager.on('error', (error) => {
                console.error('Status manager error:', error);
                // Panel will handle displaying error to user
            });

            // Handle authentication failures
            this.manager.on('authenticationFailed', (data) => {
                console.log('Authentication failed, user will be redirected to login');
                // Show authentication error in panel if open
                if (this.isOpen) {
                    const event = new CustomEvent('authenticationError', { detail: data });
                    this.panel.dispatchEvent(event);
                }
            });
        }

        togglePanel() {
            if (this.isOpen) {
                this.closePanel();
            } else {
                this.openPanel();
            }
        }

        openPanel() {
            this.isOpen = true;
            this.panel.hidden = false;
            this.badge.setAttribute('aria-expanded', 'true');
            
            // Trigger panel open event
            const event = new CustomEvent('panelOpen');
            this.panel.dispatchEvent(event);
            
            // Switch to fast polling when panel is open
            this.manager.startPolling(true);
        }

        closePanel() {
            this.isOpen = false;
            this.panel.hidden = true;
            this.badge.setAttribute('aria-expanded', 'false');
            
            // Trigger panel close event
            const event = new CustomEvent('panelClose');
            this.panel.dispatchEvent(event);
            
            // Return focus to badge
            this.badge.focus();
            
            // Switch to normal polling when panel is closed
            this.manager.startPolling(false);
        }

        updateBadgeVisualState(data) {
            if (!data || !data.overall_status) {
                return;
            }

            const status = data.overall_status;
            
            // Update status dot on badge icon
            const statusDot = document.querySelector('.access-status-dot');
            if (statusDot) {
                statusDot.classList.remove(
                    'status-not-submitted',
                    'status-pending',
                    'status-approved',
                    'status-declined'
                );
                statusDot.classList.add(`status-${status}`);
            }
            
            // Update badge pill in dropdown
            const badgePill = document.querySelector('.access-status-badge-pill');
            if (badgePill) {
                badgePill.classList.remove(
                    'status-not-submitted',
                    'status-pending',
                    'status-approved',
                    'status-declined'
                );
                badgePill.classList.add(`status-${status}`);
                
                const statusLabels = {
                    'not-submitted': 'Not Submitted',
                    'pending': 'Pending',
                    'approved': 'Approved',
                    'declined': 'Declined'
                };
                badgePill.textContent = statusLabels[status] || 'Unknown';
            }
            
            // Update description text
            const description = document.getElementById('access-status-description');
            if (description) {
                const descriptions = {
                    'not-submitted': 'Submit your TradingView username to access premium scripts.',
                    'pending': 'Your username is pending approval. You\'ll be notified once approved.',
                    'approved': 'Your username is approved. Access your premium scripts now.',
                    'declined': 'Your username was declined. Please contact support.'
                };
                description.textContent = descriptions[status] || '';
            }
            
            // Update ARIA labels
            if (this.badge) {
                const statusLabels = {
                    'not-submitted': 'Not Submitted',
                    'pending': 'Pending',
                    'approved': 'Approved',
                    'declined': 'Declined'
                };
                this.badge.setAttribute('aria-label', `Access status: ${statusLabels[status] || 'Unknown'}. Click to view details.`);
                this.badge.setAttribute('title', statusLabels[status] || 'Unknown');
            }
            
            const viewDetailsBtn = document.querySelector('.access-status-view-details');
            if (viewDetailsBtn) {
                viewDetailsBtn.setAttribute('aria-label', `View detailed access status. Current status: ${statusLabels[status] || 'Unknown'}`);
            }
            
            // Update ARIA label
            const statusLabels = {
                'not-submitted': 'Not Submitted',
                'pending': 'Pending',
                'approved': 'Approved',
                'declined': 'Declined'
            };
            this.badge.setAttribute('aria-label', `Access status: ${statusLabels[status] || 'Unknown'}`);
            
            // Update icon
            this.updateBadgeIcon(status);
        }

        updateBadgeIcon(status) {
            const iconElement = this.badge.querySelector('.status-icon i');
            if (!iconElement) {
                return;
            }

            // Remove all icon classes
            iconElement.className = '';
            
            // Add appropriate icon based on status
            const iconClasses = {
                'not-submitted': 'fas fa-circle',
                'pending': 'fas fa-clock',
                'approved': 'fas fa-check-circle',
                'declined': 'fas fa-times-circle'
            };
            
            iconElement.className = iconClasses[status] || 'fas fa-circle';
        }

        // Public method to get current open state
        isPanelOpen() {
            return this.isOpen;
        }
    }

    // Initialize when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initBadge);
    } else {
        initBadge();
    }

    function initBadge() {
        const badgeElement = document.querySelector('.access-status-badge');
        const panelElement = document.getElementById('access-status-panel');
        
        if (!badgeElement || !panelElement) {
            // Components not present on this page
            return;
        }

        // Get user ID from badge data attribute
        const userId = badgeElement.dataset.userId;
        if (!userId) {
            console.error('AccessStatusBadge: User ID not found');
            return;
        }

        // Initialize AccessStatusManager
        const manager = new AccessStatusManager({
            apiEndpoint: '/api/access-status',
            userId: userId,
            pollingInterval: 30000, // 30 seconds default
            fastPollingInterval: 10000 // 10 seconds when panel open
        });

        // Create badge instance
        const badge = new AccessStatusBadge(badgeElement, panelElement, manager);
        
        // Expose to global scope for debugging (optional)
        window.accessStatusBadge = badge;
    }

})();
