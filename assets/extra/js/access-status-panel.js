/**
 * Access Status Panel - Interaction Handler
 * 
 * Manages panel interactions, animations, focus management, and content rendering.
 * Handles open/close animations, focus trap, click-outside, and escape key.
 */

(function() {
    'use strict';

    class AccessStatusPanel {
        constructor(panelElement, manager) {
            this.panel = panelElement;
            this.manager = manager;
            this.focusableElements = [];
            this.firstFocusableElement = null;
            this.lastFocusableElement = null;
            this.previouslyFocusedElement = null;
            
            this.init();
        }

        init() {
            if (!this.panel || !this.manager) {
                console.error('AccessStatusPanel: Missing required elements or manager');
                return;
            }

            this.attachEventListeners();
            this.subscribeToManagerEvents();
        }

        attachEventListeners() {
            // Listen for panel open/close events from badge
            this.panel.addEventListener('panelOpen', () => {
                this.onPanelOpen();
            });

            this.panel.addEventListener('panelClose', () => {
                this.onPanelClose();
            });

            // Listen for authentication errors
            this.panel.addEventListener('authenticationError', (e) => {
                this.showAuthenticationError(e.detail);
            });

            // Close button handler
            const closeButton = this.panel.querySelector('.panel-close');
            if (closeButton) {
                closeButton.addEventListener('click', () => {
                    this.closePanel();
                });
            }

            // Escape key handler
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && !this.panel.hidden) {
                    this.closePanel();
                }
            });

            // Click outside to close
            document.addEventListener('click', (e) => {
                if (!this.panel.hidden && 
                    !this.panel.contains(e.target) && 
                    !e.target.closest('.access-status-badge')) {
                    this.closePanel();
                }
            });

            // Retry button handler
            const retryButton = this.panel.querySelector('.retry-button');
            if (retryButton) {
                retryButton.addEventListener('click', () => {
                    this.retryFetch();
                });
            }

            // Focus trap
            this.panel.addEventListener('keydown', (e) => {
                this.handleFocusTrap(e);
            });
        }

        subscribeToManagerEvents() {
            // Listen for status changes
            this.manager.on('statusChanged', (data) => {
                this.renderContent(data);
                this.hideLoading();
                this.hideError();
            });

            this.manager.on('cacheLoaded', (data) => {
                this.renderContent(data);
            });

            this.manager.on('error', (error) => {
                this.showError(error);
                this.hideLoading();
            });
        }

        onPanelOpen() {
            // Store previously focused element
            this.previouslyFocusedElement = document.activeElement;
            
            // Show loading state
            this.showLoading();
            
            // Fetch fresh data
            this.manager.fetchStatus().catch(error => {
                console.error('Failed to fetch status:', error);
            });
            
            // Add animation class
            this.panel.classList.add('panel-opening');
            
            // Setup focus trap
            setTimeout(() => {
                this.setupFocusTrap();
                this.panel.classList.remove('panel-opening');
                this.panel.classList.add('panel-open');
            }, 50);
        }

        onPanelClose() {
            // Add closing animation
            this.panel.classList.add('panel-closing');
            this.panel.classList.remove('panel-open');
            
            setTimeout(() => {
                this.panel.classList.remove('panel-closing');
            }, 300);
            
            // Return focus to previously focused element
            if (this.previouslyFocusedElement) {
                this.previouslyFocusedElement.focus();
            }
        }

        closePanel() {
            // Trigger close event for badge to handle
            const badge = document.querySelector('.access-status-badge');
            if (badge) {
                badge.click();
            }
        }

        setupFocusTrap() {
            // Get all focusable elements within panel
            const focusableSelectors = [
                'a[href]',
                'button:not([disabled])',
                'input:not([disabled])',
                'select:not([disabled])',
                'textarea:not([disabled])',
                '[tabindex]:not([tabindex="-1"])'
            ];

            this.focusableElements = Array.from(
                this.panel.querySelectorAll(focusableSelectors.join(','))
            );

            if (this.focusableElements.length > 0) {
                this.firstFocusableElement = this.focusableElements[0];
                this.lastFocusableElement = this.focusableElements[this.focusableElements.length - 1];
                
                // Focus first element
                this.firstFocusableElement.focus();
            }
        }

        handleFocusTrap(e) {
            if (e.key !== 'Tab') {
                return;
            }

            if (this.focusableElements.length === 0) {
                e.preventDefault();
                return;
            }

            if (e.shiftKey) {
                // Shift + Tab
                if (document.activeElement === this.firstFocusableElement) {
                    e.preventDefault();
                    this.lastFocusableElement.focus();
                }
            } else {
                // Tab
                if (document.activeElement === this.lastFocusableElement) {
                    e.preventDefault();
                    this.firstFocusableElement.focus();
                }
            }
        }

        showLoading() {
            const loadingElement = this.panel.querySelector('.panel-loading');
            const contentElement = this.panel.querySelector('.panel-content');
            
            if (loadingElement) {
                loadingElement.hidden = false;
            }
            if (contentElement) {
                contentElement.hidden = true;
            }
        }

        hideLoading() {
            const loadingElement = this.panel.querySelector('.panel-loading');
            const contentElement = this.panel.querySelector('.panel-content');
            
            if (loadingElement) {
                loadingElement.hidden = true;
            }
            if (contentElement) {
                contentElement.hidden = false;
            }
        }

        showError(error) {
            const errorElement = this.panel.querySelector('.panel-error');
            const errorMessageElement = this.panel.querySelector('.error-message');
            const contentElement = this.panel.querySelector('.panel-content');
            
            if (errorElement) {
                errorElement.hidden = false;
            }
            if (contentElement) {
                contentElement.hidden = true;
            }
            
            if (errorMessageElement) {
                let message = 'Unable to load status information. Please try again.';
                
                if (error.type === 'rate_limit') {
                    message = error.message || 'Too many requests. Please wait a moment and try again.';
                } else if (error.type === 'server_error') {
                    message = error.message || 'Server error. Please try again later.';
                } else if (error.type === 'network') {
                    message = error.message || 'Unable to connect. Please check your internet connection.';
                    if (error.usingCache) {
                        message += ' Showing last known status.';
                    }
                } else if (error.message) {
                    message = error.message;
                }
                
                errorMessageElement.textContent = message;
            }
        }

        showAuthenticationError(data) {
            const errorElement = this.panel.querySelector('.panel-error');
            const errorMessageElement = this.panel.querySelector('.error-message');
            const contentElement = this.panel.querySelector('.panel-content');
            const retryButton = this.panel.querySelector('.retry-button');
            
            if (errorElement) {
                errorElement.hidden = false;
            }
            if (contentElement) {
                contentElement.hidden = true;
            }
            
            // Hide retry button for authentication errors (redirect will happen)
            if (retryButton) {
                retryButton.style.display = 'none';
            }
            
            if (errorMessageElement) {
                errorMessageElement.textContent = data.message || 'Your session has expired. Redirecting to login...';
            }
        }

        hideError() {
            const errorElement = this.panel.querySelector('.panel-error');
            
            if (errorElement) {
                errorElement.hidden = true;
            }
        }

        retryFetch() {
            this.hideError();
            this.showLoading();
            
            this.manager.fetchStatus().catch(error => {
                console.error('Retry failed:', error);
            });
        }

        renderContent(data) {
            if (!data) {
                return;
            }

            // Render each section
            this.renderNextAction(data.next_action);
            this.renderUsernames(data.usernames);
            this.renderScripts(data.scripts, data.scripts_summary);
            
            // Announce changes to screen readers
            this.announceChanges(data);
            
            // Update focus trap after content changes
            setTimeout(() => {
                this.setupFocusTrap();
            }, 100);
        }

        renderNextAction(nextAction) {
            const container = this.panel.querySelector('.next-action-content');
            if (!container || !nextAction) {
                return;
            }

            let html = `
                <div class="next-action-card">
                    <h4 class="next-action-title">${this.escapeHtml(nextAction.title)}</h4>
                    <p class="next-action-description">${this.escapeHtml(nextAction.description)}</p>
            `;

            if (nextAction.action_url && nextAction.action_text) {
                html += `
                    <a href="${this.escapeHtml(nextAction.action_url)}" class="btn btn-primary next-action-button">
                        ${this.escapeHtml(nextAction.action_text)}
                    </a>
                `;
            }

            html += `</div>`;
            container.innerHTML = html;
        }

        renderUsernames(usernames) {
            const container = this.panel.querySelector('.usernames-list');
            if (!container) {
                return;
            }

            if (!usernames || usernames.length === 0) {
                container.innerHTML = '<p class="empty-state">No TradingView usernames submitted yet.</p>';
                return;
            }

            let html = '<ul class="usernames-list-items">';
            
            usernames.forEach(username => {
                const statusClass = `status-${username.status}`;
                html += `
                    <li class="username-item ${statusClass}">
                        <div class="username-info">
                            <span class="username-name">${this.escapeHtml(username.username)}</span>
                            <span class="username-status-badge">${this.escapeHtml(username.status_label)}</span>
                        </div>
                        <div class="username-stats">
                            <span class="stat">
                                <i class="fas fa-check-circle"></i> ${username.granted_scripts_count} granted
                            </span>
                            <span class="stat">
                                <i class="fas fa-clock"></i> ${username.pending_scripts_count} pending
                            </span>
                            ${username.declined_scripts_count > 0 ? `
                                <span class="stat">
                                    <i class="fas fa-times-circle"></i> ${username.declined_scripts_count} declined
                                </span>
                            ` : ''}
                        </div>
                    </li>
                `;
            });
            
            html += '</ul>';
            container.innerHTML = html;
        }

        renderScripts(scripts, summary) {
            const summaryContainer = this.panel.querySelector('.scripts-summary');
            const listContainer = this.panel.querySelector('.scripts-list');
            
            if (!summaryContainer || !listContainer) {
                return;
            }

            // Render summary
            if (summary) {
                summaryContainer.innerHTML = `
                    <div class="scripts-summary-stats">
                        <div class="stat-item">
                            <span class="stat-value">${summary.total}</span>
                            <span class="stat-label">Total Scripts</span>
                        </div>
                        <div class="stat-item stat-granted">
                            <span class="stat-value">${summary.granted}</span>
                            <span class="stat-label">Granted</span>
                        </div>
                        <div class="stat-item stat-pending">
                            <span class="stat-value">${summary.pending}</span>
                            <span class="stat-label">Pending</span>
                        </div>
                        ${summary.declined > 0 ? `
                            <div class="stat-item stat-declined">
                                <span class="stat-value">${summary.declined}</span>
                                <span class="stat-label">Declined</span>
                            </div>
                        ` : ''}
                    </div>
                `;
            }

            // Render scripts list
            if (!scripts || scripts.length === 0) {
                listContainer.innerHTML = '<p class="empty-state">No scripts available.</p>';
                return;
            }

            let html = '<ul class="scripts-list-items">';
            
            scripts.forEach(script => {
                const statusClass = `status-${script.status}`;
                html += `
                    <li class="script-item ${statusClass}">
                        <div class="script-info">
                            <span class="script-name">${this.escapeHtml(script.name)}</span>
                            <span class="script-status-badge">${this.escapeHtml(script.status_label)}</span>
                        </div>
                `;

                if (script.status === 'granted' && script.tradingview_script_url) {
                    html += `
                        <div class="script-actions">
                            <a href="${this.escapeHtml(script.view_url)}" class="btn btn-sm btn-secondary">
                                View Details
                            </a>
                            <a href="${this.escapeHtml(script.tradingview_script_url)}" 
                               target="_blank" 
                               rel="noopener noreferrer" 
                               class="btn btn-sm btn-primary">
                                Access in TradingView <i class="fas fa-external-link-alt"></i>
                            </a>
                        </div>
                    `;
                }

                html += `</li>`;
            });
            
            html += '</ul>';
            listContainer.innerHTML = html;
        }

        announceChanges(data) {
            // Create or update aria-live region for screen reader announcements
            let liveRegion = document.getElementById('access-status-live-region');
            
            if (!liveRegion) {
                liveRegion = document.createElement('div');
                liveRegion.id = 'access-status-live-region';
                liveRegion.setAttribute('aria-live', 'polite');
                liveRegion.setAttribute('aria-atomic', 'true');
                liveRegion.className = 'sr-only';
                document.body.appendChild(liveRegion);
            }

            const statusLabels = {
                'not-submitted': 'Not Submitted',
                'pending': 'Pending',
                'approved': 'Approved',
                'declined': 'Declined'
            };

            const announcement = `Access status updated: ${statusLabels[data.overall_status] || 'Unknown'}. ${data.scripts_summary ? data.scripts_summary.granted + ' scripts granted.' : ''}`;
            
            liveRegion.textContent = announcement;
        }

        escapeHtml(text) {
            if (!text) return '';
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

    }

    // Initialize when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initPanel);
    } else {
        initPanel();
    }

    function initPanel() {
        const panelElement = document.getElementById('access-status-panel');
        
        if (!panelElement) {
            // Panel not present on this page
            return;
        }

        // Wait for manager to be available (initialized by badge)
        const checkManager = setInterval(() => {
            if (window.accessStatusBadge && window.accessStatusBadge.manager) {
                clearInterval(checkManager);
                
                const panel = new AccessStatusPanel(
                    panelElement,
                    window.accessStatusBadge.manager
                );
                
                // Expose to global scope for debugging (optional)
                window.accessStatusPanel = panel;
            }
        }, 100);
        
        // Timeout after 5 seconds
        setTimeout(() => {
            clearInterval(checkManager);
        }, 5000);
    }

})();
