/**
 * TradingView Username Check Functionality
 * Handles username submission and status checking on landing page
 */

// Wait for DOM and Bootstrap to be ready
document.addEventListener('DOMContentLoaded', function() {
    'use strict';

    // DOM elements
    const usernameInput = document.getElementById('tvUsername');
    const submitBtn = document.getElementById('tvReqBtn');
    const statusChip = document.getElementById('tvStatusChip');

    if (!usernameInput || !submitBtn || !statusChip) {
        console.warn('Username check elements not found');
        return;
    }

    /**
     * Update status chip display
     */
    function updateStatusChip(status, label) {
        statusChip.textContent = label;
        statusChip.className = 'ldp-chip';
        
        // Add status-specific classes
        switch(status) {
            case 1: // Pending
                statusChip.classList.add('ldp-chip-warning');
                break;
            case 2: // Approved
                statusChip.classList.add('ldp-chip-success');
                break;
            case 3: // Declined
                statusChip.classList.add('ldp-chip-danger');
                break;
            case 4: // Removed
                statusChip.classList.add('ldp-chip-secondary');
                break;
            case 5: // Partial
                statusChip.classList.add('ldp-chip-info');
                break;
            default:
                statusChip.classList.add('ldp-chip-secondary');
        }
    }

    /**
     * Load initial username status on page load
     */
    async function loadInitialStatus() {
        try {
            const response = await fetch('/api/username-status', {
                method: 'GET',
                headers: {
                    'Content-Type': 'application/json'
                }
            });

            const data = await response.json();

            if (data.success && data.has_username) {
                // User has a username - update the status chip only
                updateStatusChip(data.data.status, data.data.status_label);
                // Don't pre-fill or lock the input - allow searching for any username
            }
        } catch (error) {
            console.error('Error loading username status:', error);
            // Silently fail - user can still manually check
        }
    }

    /**
     * Show username status modal with details
     */
    function showStatusModal(data) {
        // Update user info
        document.getElementById('modalUserName').textContent = data.user.name;
        document.getElementById('modalUserEmail').textContent = data.user.email;
        
        // Update username details
        document.getElementById('modalUsername').textContent = data.username;
        document.getElementById('modalSubmittedDate').textContent = data.created_at;
        document.getElementById('modalPlan').textContent = data.subscription.plan_name;
        
        // Update status chip in modal
        const modalStatusChip = document.getElementById('modalStatus');
        modalStatusChip.textContent = data.status_label;
        modalStatusChip.className = 'ldp-chip';
        
        switch(data.status) {
            case 1: // Pending
                modalStatusChip.classList.add('ldp-chip-warning');
                break;
            case 2: // Approved
                modalStatusChip.classList.add('ldp-chip-success');
                break;
            case 3: // Declined
                modalStatusChip.classList.add('ldp-chip-danger');
                break;
            case 4: // Removed
                modalStatusChip.classList.add('ldp-chip-secondary');
                break;
            case 5: // Partial
                modalStatusChip.classList.add('ldp-chip-info');
                break;
        }
        
        // Update status message
        const statusMessageEl = document.getElementById('modalStatusMessage');
        const statusTextEl = document.getElementById('modalStatusText');
        statusTextEl.textContent = data.status_message;
        
        // Set alert class based on status
        statusMessageEl.className = 'alert mt-3 mb-0';
        switch(data.status) {
            case 1: // Pending
                statusMessageEl.classList.add('alert-warning');
                break;
            case 2: // Approved
                statusMessageEl.classList.add('alert-success');
                break;
            case 3: // Declined
            case 4: // Removed
                statusMessageEl.classList.add('alert-danger');
                break;
            case 5: // Partial
                statusMessageEl.classList.add('alert-info');
                break;
            default:
                statusMessageEl.classList.add('alert-secondary');
        }
        
        // Show the modal
        const modal = new bootstrap.Modal(document.getElementById('usernameStatusModal'));
        modal.show();
    }

    /**
     * Show login required modal
     */
    function showLoginModal() {
        const modalElement = document.getElementById('tradingviewUsernameCheckModal');
        
        if (!modalElement) {
            console.error('TradingView username check modal element not found');
            showToast('Please log in to continue.', 'info');
            return;
        }
        
        // Show custom ldp-modal
        modalElement.classList.add('show');
        
        // Add click handler only for close button (not backdrop)
        const closeBtn = modalElement.querySelector('.ldp-modal-close');
        
        const closeModal = () => {
            modalElement.classList.remove('show');
        };
        
        if (closeBtn) {
            closeBtn.addEventListener('click', closeModal, { once: true });
        }
    }

    /**
     * Show subscription modal
     */
    function showSubscriptionModal() {
        const modal = new bootstrap.Modal(document.getElementById('subscriptionModal'));
        modal.show();
    }

    /**
     * Show username not found modal
     */
    function showNotFoundModal() {
        const modal = new bootstrap.Modal(document.getElementById('usernameNotFoundModal'));
        modal.show();
    }

    /**
     * Show toast notification
     */
    function showToast(message, type = 'info') {
        if (typeof toastr !== 'undefined') {
            toastr[type](message);
        } else {
            alert(message);
        }
    }

    /**
     * Validate username format
     */
    function validateUsername(username) {
        const regex = /^[A-Za-z0-9_]{3,30}$/;
        return regex.test(username);
    }

    /**
     * Handle username check
     */
    async function checkUsername() {
        const username = usernameInput.value.trim();

        // Validate input
        if (!username) {
            showToast('Please enter your TradingView username.', 'error');
            usernameInput.focus();
            return;
        }

        if (!validateUsername(username)) {
            showToast('Username format looks invalid. Use letters, numbers, or underscore (3-30 characters).', 'error');
            usernameInput.focus();
            return;
        }

        // Disable button during request
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Checking...';

        try {
            const response = await fetch('/api/check-username', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
                },
                body: JSON.stringify({ username })
            });

            const data = await response.json();

            if (data.success) {
                // Username found - display modal with details
                updateStatusChip(data.data.status, data.data.status_label);
                showStatusModal(data.data);
            } else {
                // Handle different error scenarios
                switch(data.action) {
                    case 'login':
                        showLoginModal();
                        break;
                    
                    case 'subscribe':
                        showSubscriptionModal();
                        break;
                    
                    case 'not_found':
                        showNotFoundModal();
                        break;
                    
                    default:
                        showToast(data.message || 'An error occurred. Please try again.', 'error');
                }
            }
        } catch (error) {
            console.error('Error checking username:', error);
            showToast('Failed to check username. Please try again later.', 'error');
        } finally {
            // Re-enable button
            submitBtn.disabled = false;
            submitBtn.innerHTML = 'Submit';
        }
    }

    // Event listeners
    submitBtn.addEventListener('click', checkUsername);
    
    usernameInput.addEventListener('keypress', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            checkUsername();
        }
    });

    // Input validation feedback
    usernameInput.addEventListener('input', function() {
        const username = this.value.trim();
        if (username && !validateUsername(username)) {
            this.classList.add('is-invalid');
        } else {
            this.classList.remove('is-invalid');
        }
    });

    // Load initial status on page load
    loadInitialStatus();

});
