/**
 * Tool Usage Handler
 * Integrates fingerprint tracking with tool AJAX requests
 */

class ToolUsageHandler {
    constructor() {
        this.usageInfo = null;
        this.testerApp = document.getElementById('tradingviewTesterApp');
    }

    /**
     * Make an AJAX request with fingerprint tracking
     */
    async makeRequest(url, options = {}) {
        try {
            // Get fingerprint
            const fingerprint = await window.fingerprintTracker.getHash();
            
            // Prepare request config
            const config = {
                method: options.method || 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Fingerprint': fingerprint,
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
                    ...options.headers
                },
                ...options
            };

            // Make request
            const response = await fetch(url, config);
            const data = await response.json();

            // Handle usage limit errors
            if (!response.ok) {
                if (data.error === 'usage_limit_exceeded') {
                    this.showUsageLimitModal(data);
                    return { success: false, error: data };
                }
                if (data.error === 'access_blocked') {
                    this.showBlockedModal(data);
                    return { success: false, error: data };
                }
            }

            // Store usage info
            if (data.usage_info) {
                this.usageInfo = data.usage_info;
                this.updateUsageDisplay();
            }

            return data;
        } catch (error) {
            console.error('Request failed:', error);
            throw error;
        }
    }

    /**
     * Show usage limit modal
     */
    showUsageLimitModal(data) {
        console.log('Showing usage limit modal with data:', data);
        
        // Hide any existing error messages on the page
        const errorDiv = document.getElementById('performanceError');
        if (errorDiv) {
            errorDiv.classList.add('d-none');
        }
        
        const modal = document.createElement('div');
        modal.className = 'ldp-modal';
        
        const resetTime = new Date(data.limit_info.reset_time);
        const hoursUntilReset = Math.ceil((resetTime - new Date()) / (1000 * 60 * 60));
        
        modal.innerHTML = `
            <div class="ldp-modal-backdrop"></div>
            <div class="ldp-modal-content ldp-glass" style="max-width: 500px;">
                <button type="button" class="ldp-modal-close" onclick="this.closest('.ldp-modal').remove()">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="18" y1="6" x2="6" y2="18"></line>
                        <line x1="6" y1="6" x2="18" y2="18"></line>
                    </svg>
                </button>
                
                <div class="ldp-modal-header text-center">
                    <div class="mb-3">
                        <i class="fas fa-hourglass-half fa-3x text-warning"></i>
                    </div>
                    <h2 class="h4 fw-semibold mb-3">Daily Limit Reached</h2>
                    <p class="text-muted mb-3">${(() => {
                        const isAuthenticated = document.querySelector('meta[name="user-authenticated"]');
                        const hasPlan = document.querySelector('meta[name="user-has-plan"]')?.content === 'true';
                        
                        if (!isAuthenticated) {
                            return data.message;
                        } else if (!hasPlan) {
                            return 'You have reached your daily limit of ' + data.limit_info.limit + ' uses. Upgrade to a subscription for unlimited access. Limit resets at midnight.';
                        } else {
                            return data.message;
                        }
                    })()}</p>
                </div>
                
                <div class="ldp-modal-body">
                    <div class="ldp-soft p-3 mb-3">
                        <div class="row text-center">
                            <div class="col-4">
                                <div class="ldp-tiny text-muted">Used</div>
                                <div class="h5 mb-0">${data.limit_info.used}</div>
                            </div>
                            <div class="col-4">
                                <div class="ldp-tiny text-muted">Limit</div>
                                <div class="h5 mb-0">${data.limit_info.limit}</div>
                            </div>
                            <div class="col-4">
                                <div class="ldp-tiny text-muted">Resets In</div>
                                <div class="h5 mb-0">${hoursUntilReset}h</div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="d-grid gap-2">
                        ${(() => {
                            const isAuthenticated = document.querySelector('meta[name="user-authenticated"]');
                            const hasPlan = document.querySelector('meta[name="user-has-plan"]')?.content === 'true';
                            const loginUrl = this.testerApp?.dataset.mainLoginUrl || '/login';
                            const registerUrl = this.testerApp?.dataset.mainRegisterUrl || '/register';
                            
                            if (!isAuthenticated) {
                                // Guest user - show signup and login
                                return `
                                    <a href="${registerUrl}" class="btn ldp-btn-gradient btn-lg">
                                        <i class="fas fa-user-plus me-2"></i>Sign Up to Continue
                                    </a>
                                    <a href="${loginUrl}" class="btn btn-outline-primary btn-lg">
                                        <i class="fas fa-sign-in-alt me-2"></i>Log In
                                    </a>
                                `;
                            } else {
                                // Registered user with no plan - show subscription options
                                return `
                                    <a href="/pricing" class="btn ldp-btn-gradient btn-lg">
                                        <i class="fas fa-crown me-2"></i>Subscribe for Unlimited Access
                                    </a>
                                    <a href="/pricing" class="btn btn-outline-primary btn-lg">
                                        <i class="fas fa-eye me-2"></i>View Plans
                                    </a>
                                `;
                            }
                        })()}
                    </div>
                </div>
            </div>
        `;
        
        document.body.appendChild(modal);
        
        // Add show class after a brief delay to trigger CSS transition
        setTimeout(() => {
            modal.classList.add('show');
        }, 10);
    }

    /**
     * Show blocked access modal
     */
    showBlockedModal(data) {
        console.log('Showing blocked modal with data:', data);
        
        // Hide any existing error messages on the page
        const errorDiv = document.getElementById('performanceError');
        if (errorDiv) {
            errorDiv.classList.add('d-none');
        }
        
        const modal = document.createElement('div');
        modal.className = 'ldp-modal';
        
        modal.innerHTML = `
            <div class="ldp-modal-backdrop"></div>
            <div class="ldp-modal-content ldp-glass" style="max-width: 550px; border: 2px solid #dc3545;">
                <div class="ldp-modal-header text-center">
                    <div class="mb-3">
                        <div style="width: 80px; height: 80px; margin: 0 auto; background: linear-gradient(135deg, #dc3545 0%, #c82333 100%); border-radius: 50%; display: flex; align-items: center; justify-content: center; box-shadow: 0 4px 15px rgba(220, 53, 69, 0.3);">
                            <i class="fas fa-shield-alt fa-3x text-white"></i>
                        </div>
                    </div>
                    <h2 class="h3 fw-bold mb-2 text-danger">Access Blocked</h2>
                    <p class="text-muted mb-0">Your access to this tool has been restricted</p>
                </div>
                
                <div class="ldp-modal-body">
                    <div class="alert alert-danger mb-3" style="background: rgba(220, 53, 69, 0.1); border: 1px solid rgba(220, 53, 69, 0.3);">
                        <div class="d-flex align-items-start">
                            <i class="fas fa-exclamation-triangle me-3 mt-1" style="font-size: 1.2rem;"></i>
                            <div>
                                <strong>Security Notice</strong>
                                <p class="mb-0 mt-1">${data.message}</p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="ldp-soft p-3 mb-3">
                        <h6 class="fw-semibold mb-2">
                            <i class="fas fa-info-circle me-2 text-primary"></i>Why was I blocked?
                        </h6>
                        <p class="text-muted small mb-2">Access may be blocked due to:</p>
                        <ul class="text-muted small mb-0" style="padding-left: 1.5rem;">
                            <li>Suspicious activity patterns detected</li>
                            <li>Excessive usage or abuse of service limits</li>
                            <li>Violation of terms of service</li>
                            <li>Multiple failed authentication attempts</li>
                        </ul>
                    </div>
                    
                    <div class="ldp-soft p-3 mb-3" style="background: rgba(13, 110, 253, 0.05); border: 1px solid rgba(13, 110, 253, 0.1);">
                        <h6 class="fw-semibold mb-2">
                            <i class="fas fa-question-circle me-2 text-info"></i>What should I do?
                        </h6>
                        <p class="text-muted small mb-0">
                            If you believe this is a mistake, please contact our support team. 
                            Include details about what you were trying to do when you received this message.
                        </p>
                    </div>
                    
                    <div class="d-grid gap-2">
                        <a href="/contact" class="btn btn-danger btn-lg">
                            <i class="fas fa-envelope me-2"></i>Contact Support Team
                        </a>
                        <button type="button" class="btn btn-outline-secondary" onclick="window.location.href='${this.testerApp?.dataset.mainHomeUrl || '/'}'">
                            <i class="fas fa-home me-2"></i>Return to Homepage
                        </button>
                    </div>
                </div>
            </div>
        `;
        
        document.body.appendChild(modal);
        
        // Add show class after a brief delay to trigger CSS transition
        setTimeout(() => {
            modal.classList.add('show');
        }, 10);
    }

    /**
     * Update usage display in UI
     */
    updateUsageDisplay() {
        if (!this.usageInfo) return;

        const container = document.getElementById('toolUsageInfo');
        if (!container) return;

        const isAuthenticated = document.querySelector('meta[name="user-authenticated"]');
        const hasActivePlan = document.querySelector('meta[name="user-has-plan"]')?.content === 'true';

        if (this.usageInfo.limit === -1) {
            // Unlimited access badge
            container.innerHTML = `
                <div class="info-badge info-badge-info">
                    <i class="fas fa-infinity me-2"></i>
                    <span class="info-badge-text">
                        <strong>${hasActivePlan ? 'Unlimited via active subscription' : 'Unlimited Access'}</strong>
                    </span>
                </div>
            `;
        } else {
            // Determine badge type based on remaining uses
            let badgeType = 'success';
            let icon = 'fa-check-circle';
            
            if (this.usageInfo.remaining === 0) {
                badgeType = 'danger';
                icon = 'fa-exclamation-circle';
            } else if (this.usageInfo.remaining === 1) {
                badgeType = 'warning';
                icon = 'fa-exclamation-triangle';
            }
            
            const upgradeHint = isAuthenticated && !hasActivePlan ? ' <span class="text-muted">•</span> <a href="/pricing" class="info-badge-link" style="color: #8b5cf6; font-weight: 600;">Upgrade for unlimited access</a>' : '';
            
            container.innerHTML = `
                <div class="info-badge info-badge-${badgeType}">
                    <i class="fas ${icon} me-2"></i>
                    <span class="info-badge-text">
                        <strong>${this.usageInfo.remaining}</strong> of <strong>${this.usageInfo.limit}</strong> uses remaining today${upgradeHint}
                    </span>
                </div>
            `;
        }
    }
}

// Create global instance
window.toolUsageHandler = new ToolUsageHandler();
