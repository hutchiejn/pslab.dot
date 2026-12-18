/**
 * ScriptAccessManager - Manages the script access modal interactions and AJAX requests
 * Handles loading data, updating permissions, and managing user interactions
 */
class ScriptAccessManager {
    constructor() {
        this.modal = null;
        this.currentTradingviewId = null;
        this.currentData = null;
        this.isLoading = false;
        this.retryCount = 0;
        this.maxRetries = 3;
        this.retryDelay = 1000; // Start with 1 second delay
        this.requestTimeout = 30000; // 30 seconds timeout
        
        this.initializeModal();
        this.initializeEventListeners();
        this.initializeErrorHandling();
    }
    
    /**
     * Initialize global error handling
     */
    initializeErrorHandling() {
        // Handle unhandled promise rejections
        window.addEventListener('unhandledrejection', (event) => {
            console.error('Unhandled promise rejection:', event.reason);
            this.showErrorMessage('An unexpected error occurred. Please try again.');
            event.preventDefault();
        });
        
        // Handle network connectivity issues
        window.addEventListener('online', () => {
            this.showSuccessMessage('Connection restored. You can retry your last action.');
        });
        
        window.addEventListener('offline', () => {
            this.showErrorMessage('Connection lost. Please check your internet connection.');
        });
    }
    
    /**
     * Initialize the Bootstrap modal instance
     */
    initializeModal() {
        const modalElement = document.getElementById('scriptAccessModal');
        if (modalElement) {
            try {
                // Try Bootstrap 5 first
                if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                    this.modal = new bootstrap.Modal(modalElement, {
                        backdrop: 'static',
                        keyboard: false
                    });
                }
                // Fallback to jQuery modal
                else if (typeof $ !== 'undefined' && $.fn.modal) {
                    this.modal = {
                        show: () => $(modalElement).modal({
                            backdrop: 'static',
                            keyboard: false
                        }),
                        hide: () => $(modalElement).modal('hide')
                    };
                }
                // Last resort - direct DOM manipulation
                else {
                    this.modal = {
                        show: () => {
                            modalElement.style.display = 'block';
                            modalElement.classList.add('show');
                            modalElement.setAttribute('aria-modal', 'true');
                            modalElement.removeAttribute('aria-hidden');
                            
                            // Add backdrop
                            const backdrop = document.createElement('div');
                            backdrop.className = 'modal-backdrop fade show';
                            backdrop.id = 'modal-backdrop-' + Date.now();
                            document.body.appendChild(backdrop);
                            document.body.classList.add('modal-open');
                        },
                        hide: () => {
                            modalElement.style.display = 'none';
                            modalElement.classList.remove('show');
                            modalElement.setAttribute('aria-hidden', 'true');
                            modalElement.removeAttribute('aria-modal');
                            
                            // Remove backdrop
                            const backdrop = document.querySelector('.modal-backdrop');
                            if (backdrop) {
                                backdrop.remove();
                            }
                            document.body.classList.remove('modal-open');
                        }
                    };
                }
            } catch (error) {
                console.error('Error initializing modal:', error);
                // Fallback to jQuery if Bootstrap fails
                if (typeof $ !== 'undefined' && $.fn.modal) {
                    this.modal = {
                        show: () => $(modalElement).modal('show'),
                        hide: () => $(modalElement).modal('hide')
                    };
                }
            }
        }
    }
    
    /**
     * Initialize all event listeners
     */
    initializeEventListeners() {
        // Modal trigger buttons
        document.addEventListener('click', (e) => {
            if (e.target.matches('.view-script-access-btn') || e.target.closest('.view-script-access-btn')) {
                e.preventDefault();
                e.stopPropagation();
                
                const button = e.target.matches('.view-script-access-btn') ? e.target : e.target.closest('.view-script-access-btn');
                const tradingviewId = button.dataset.tradingviewId;
                if (tradingviewId) {
                    this.openScriptAccessModal(tradingviewId);
                }
            }
        });
        
        // Bulk action buttons
        const grantAllBtn = document.getElementById('grantAllBtn');
        const declineAllBtn = document.getElementById('declineAllBtn');
        
        if (grantAllBtn) {
            grantAllBtn.addEventListener('click', () => {
                this.bulkGrantAll();
            });
        }
        
        if (declineAllBtn) {
            declineAllBtn.addEventListener('click', () => {
                this.bulkDeclineAll();
            });
        }
        
        // Save button (handles both save and approve functionality)
        const saveAccessBtn = document.getElementById('saveAccessBtn');
        
        if (saveAccessBtn) {
            saveAccessBtn.addEventListener('click', () => {
                this.saveAndApprove(); // Use the combined functionality
            });
        }
        
        // Retry button
        const retryBtn = document.getElementById('retryBtn');
        if (retryBtn) {
            retryBtn.addEventListener('click', () => {
                if (this.currentTradingviewId) {
                    this.openScriptAccessModal(this.currentTradingviewId);
                }
            });
        }

        // Filter and search controls
        this.initializeFilterControls();
        
        // Modal hidden event
        const modalElement = document.getElementById('scriptAccessModal');
        if (modalElement) {
            modalElement.addEventListener('hidden.bs.modal', () => {
                this.resetModal();
            });
        }
    }

    /**
     * Initialize filter and search controls
     */
    initializeFilterControls() {
        // Category filter
        const categoryFilter = document.getElementById('categoryFilter');
        if (categoryFilter) {
            categoryFilter.addEventListener('change', () => {
                this.applyFilters();
            });
        }

        // Type filter
        const typeFilter = document.getElementById('typeFilter');
        if (typeFilter) {
            typeFilter.addEventListener('change', () => {
                this.applyFilters();
            });
        }

        // Status filter
        const statusFilter = document.getElementById('statusFilter');
        if (statusFilter) {
            statusFilter.addEventListener('change', () => {
                this.applyFilters();
            });
        }

        // Search input
        const scriptSearch = document.getElementById('scriptSearch');
        if (scriptSearch) {
            let searchTimeout;
            scriptSearch.addEventListener('input', () => {
                clearTimeout(searchTimeout);
                searchTimeout = setTimeout(() => {
                    this.applyFilters();
                }, 300); // Debounce search
            });
        }

        // Clear filters button
        const clearFiltersBtn = document.getElementById('clearFiltersBtn');
        if (clearFiltersBtn) {
            clearFiltersBtn.addEventListener('click', () => {
                this.clearAllFilters();
            });
        }
    }
    
    /**
     * Open the script access modal and load data
     * @param {string|number} tradingviewId - The TradingView username ID
     */
    async openScriptAccessModal(tradingviewId) {
        if (this.isLoading) return;
        
        this.currentTradingviewId = tradingviewId;
        this.retryCount = 0;
        this.showLoadingState();
        
        if (this.modal) {
            this.modal.show();
        } else {
            // Try to create modal instance again
            this.initializeModal();
            if (this.modal) {
                this.modal.show();
            }
        }
        
        await this.loadScriptAccessDataWithRetry();
    }
    
    /**
     * Load script access data with retry logic
     */
    async loadScriptAccessDataWithRetry() {
        try {
            this.isLoading = true;
            const response = await this.fetchScriptAccessDataWithTimeout(this.currentTradingviewId);
            
            if (response.ok) {
                const data = await response.json();
                
                // Check if it's a success response with data
                if (data.success && data.data) {
                    this.currentData = data.data;
                    this.populateModalData(data.data);
                    this.showContentState();
                    this.retryCount = 0; // Reset retry count on success
                } else if (data.data) {
                    // Handle case where success flag might be missing but data exists
                    this.currentData = data.data;
                    this.populateModalData(data.data);
                    this.showContentState();
                    this.retryCount = 0;
                } else if (data.user) {
                    // Handle case where data is at root level
                    this.currentData = data;
                    this.populateModalData(data);
                    this.showContentState();
                    this.retryCount = 0;
                } else {
                    this.showErrorState(data.message || 'No valid data received from server.');
                }
            } else {
                await this.handleResponseError(response);
            }
        } catch (error) {
            await this.handleNetworkError(error);
        } finally {
            this.isLoading = false;
        }
    }
    
    /**
     * Handle response errors with retry logic
     * @param {Response} response - Failed response
     */
    async handleResponseError(response) {
        let errorMessage = 'Failed to load script access data';
        
        try {
            const errorData = await response.json();
            errorMessage = errorData.message || errorData.error || errorMessage;
            
            // Handle specific error codes
            switch (response.status) {
                case 401:
                    errorMessage = 'Your session has expired. Please refresh the page and try again.';
                    break;
                case 403:
                    errorMessage = 'You do not have permission to access this resource.';
                    break;
                case 404:
                    errorMessage = 'The requested TradingView username was not found.';
                    break;
                case 422:
                    errorMessage = errorData.message || 'Invalid request data.';
                    break;
                case 429:
                    errorMessage = 'Too many requests. Please wait a moment and try again.';
                    break;
                case 500:
                    errorMessage = 'Server error occurred. Please try again later.';
                    break;
                case 503:
                    errorMessage = 'Service temporarily unavailable. Please try again later.';
                    break;
            }
        } catch (parseError) {
            console.error('Error parsing response:', parseError);
        }
        
        // Attempt retry for certain error codes
        if (this.shouldRetry(response.status) && this.retryCount < this.maxRetries) {
            await this.retryWithBackoff();
        } else {
            this.showErrorState(errorMessage);
        }
    }
    
    /**
     * Handle network errors with retry logic
     * @param {Error} error - Network error
     */
    async handleNetworkError(error) {
        let errorMessage = 'Network error occurred while loading data';
        
        if (error.name === 'AbortError') {
            errorMessage = 'Request timed out. Please check your connection and try again.';
        } else if (error.message.includes('Failed to fetch')) {
            errorMessage = 'Unable to connect to server. Please check your internet connection.';
        }
        
        // Attempt retry for network errors
        if (this.retryCount < this.maxRetries) {
            await this.retryWithBackoff();
        } else {
            // Stop retrying and show error state
            this.showErrorState(errorMessage);
        }
    }
    
    /**
     * Determine if we should retry based on status code
     * @param {number} status - HTTP status code
     * @returns {boolean}
     */
    shouldRetry(status) {
        // Retry on server errors and rate limiting
        return status >= 500 || status === 429 || status === 408;
    }
    
    /**
     * Retry with exponential backoff
     */
    async retryWithBackoff() {
        this.retryCount++;
        const delay = this.retryDelay * Math.pow(2, this.retryCount - 1);
        
        this.showRetryState(delay);
        
        await new Promise(resolve => setTimeout(resolve, delay));
        await this.loadScriptAccessDataWithRetry();
    }
    
    /**
     * Show retry state with countdown
     * @param {number} delay - Delay in milliseconds
     */
    showRetryState(delay) {
        const loading = document.getElementById('modalLoading');
        const content = document.getElementById('modalContent');
        const error = document.getElementById('modalError');
        
        if (loading) {
            loading.style.display = 'block';
            const loadingText = loading.querySelector('p');
            if (loadingText) {
                const seconds = Math.ceil(delay / 1000);
                loadingText.textContent = `Retrying in ${seconds} seconds... (Attempt ${this.retryCount + 1}/${this.maxRetries})`;
                
                // Countdown timer
                let countdown = seconds;
                const countdownInterval = setInterval(() => {
                    countdown--;
                    if (countdown > 0 && loadingText) {
                        loadingText.textContent = `Retrying in ${countdown} seconds... (Attempt ${this.retryCount + 1}/${this.maxRetries})`;
                    } else {
                        clearInterval(countdownInterval);
                        if (loadingText) {
                            loadingText.textContent = 'Loading script access data...';
                        }
                    }
                }, 1000);
            }
        }
        if (content) content.style.display = 'none';
        if (error) error.style.display = 'none';
    }
    
    /**
     * Fetch script access data from the server with timeout
     * @param {string|number} tradingviewId - The TradingView username ID
     * @returns {Promise<Response>}
     */
    async fetchScriptAccessDataWithTimeout(tradingviewId) {
        const controller = new AbortController();
        const timeoutId = setTimeout(() => controller.abort(), this.requestTimeout);
        
        try {
            const url = `${BASE_URL}/tradingview/${tradingviewId}/script-access`;
            
            // Get CSRF token
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            
            const headers = {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            };
            
            if (csrfToken) {
                headers['X-CSRF-TOKEN'] = csrfToken;
            }
            
            const response = await fetch(url, {
                method: 'GET',
                headers: headers,
                signal: controller.signal
            });
            
            clearTimeout(timeoutId);
            return response;
        } catch (error) {
            clearTimeout(timeoutId);
            throw error;
        }
    }
    
    /**
     * Populate the modal with data
     * @param {Object} data - The script access data
     */
    populateModalData(data) {
        // Populate user information
        this.populateUserInfo(data);
        
        // Populate scripts list
        this.renderScriptsList(data.availableScripts || [], data.scriptAccess || {});
        
        // Show appropriate buttons based on TradingView username status
        this.updateModalButtons(data.tradingviewUsername);
    }
    
    /**
     * Populate user information section
     * @param {Object} data - The script access data
     */
    populateUserInfo(data) {
        const { user, tradingviewUsername } = data;
        
        // User avatar
        const userAvatar = document.getElementById('userAvatar');
        if (userAvatar) {
            const defaultAvatar = '/images/avatars/default.png';
            userAvatar.src = user.avatar && user.avatar !== 'undefined' ? user.avatar : defaultAvatar;
            userAvatar.alt = user.name || 'User Avatar';
            // Fallback to default avatar if image fails to load
            userAvatar.onerror = function() {
                this.onerror = null; // Prevent infinite loop
                this.src = defaultAvatar;
            };
        }
        
        // User name and email
        const userName = document.getElementById('userName');
        const userEmail = document.getElementById('userEmail');
        if (userName) userName.textContent = user.name || 'N/A';
        if (userEmail) userEmail.textContent = user.email || 'N/A';
        
        // User ID
        const userId = document.getElementById('userId');
        if (userId) userId.textContent = `#${user.id}`;
        
        // User status
        const userStatus = document.getElementById('userStatus');
        if (userStatus) {
            const statusText = user.status === 1 ? 'Active' : 'Inactive';
            const statusClass = user.status === 1 ? 'bg-success' : 'bg-danger';
            userStatus.textContent = statusText;
            userStatus.className = `badge ${statusClass}`;
        }
        
        // Email verification status
        const emailVerificationStatus = document.getElementById('emailVerificationStatus');
        if (emailVerificationStatus) {
            const isVerified = user.email_verified_at !== null;
            const verificationText = isVerified ? 'Verified' : 'Unverified';
            const verificationClass = isVerified ? 'bg-info' : 'bg-warning';
            emailVerificationStatus.textContent = verificationText;
            emailVerificationStatus.className = `badge ${verificationClass}`;
        }
        
        // Registration date
        const registrationDate = document.getElementById('registrationDate');
        if (registrationDate) {
            const regDate = new Date(user.created_at);
            registrationDate.textContent = regDate.toLocaleDateString();
        }
        
        // TradingView username
        const tvUsername = document.getElementById('tvUsername');
        if (tvUsername) tvUsername.textContent = tradingviewUsername.username || 'N/A';
        
        // TradingView status
        const tvStatus = document.getElementById('tvStatus');
        if (tvStatus) {
            const statusMap = {
                1: { text: 'Pending', class: 'bg-warning' },
                2: { text: 'Approved', class: 'bg-success' },
                3: { text: 'Declined', class: 'bg-danger' },
                4: { text: 'Removed', class: 'bg-secondary' },
                5: { text: 'Partial', class: 'bg-warning' }
            };
            const status = statusMap[tradingviewUsername.status] || statusMap[1];
            tvStatus.textContent = status.text;
            tvStatus.className = `badge ${status.class}`;
        }
        
        // Request date
        const requestDate = document.getElementById('requestDate');
        if (requestDate) {
            const date = new Date(tradingviewUsername.created_at);
            requestDate.textContent = date.toLocaleDateString();
        }
        
        // Plan name
        const planName = document.getElementById('planName');
        if (planName) {
            const plan = user.subscription?.plan;
            planName.textContent = plan?.name || 'No Plan';
        }
        
        // Subscription status
        const subscriptionStatus = document.getElementById('subscriptionStatus');
        if (subscriptionStatus) {
            const subscription = user.subscription;
            if (subscription) {
                const statusText = subscription.status === 1 ? 'Active' : 'Inactive';
                const statusClass = subscription.status === 1 ? 'bg-success' : 'bg-danger';
                subscriptionStatus.textContent = statusText;
                subscriptionStatus.className = `badge ${statusClass}`;
            } else {
                subscriptionStatus.textContent = 'No Subscription';
                subscriptionStatus.className = 'badge bg-secondary';
            }
        }
        
        // Plan price
        const planPrice = document.getElementById('planPrice');
        if (planPrice) {
            const plan = user.subscription?.plan;
            if (plan && plan.price !== undefined) {
                const price = parseFloat(plan.price);
                const currency = plan.currency || '$';
                planPrice.textContent = price === 0 ? 'Free' : `${currency}${price.toFixed(2)}`;
            } else {
                planPrice.textContent = 'N/A';
            }
        }
        
        // Subscription dates
        const subscriptionDates = document.getElementById('subscriptionDates');
        if (subscriptionDates) {
            const subscription = user.subscription;
            if (subscription) {
                const startDate = new Date(subscription.created_at).toLocaleDateString();
                let dateText = `Started: ${startDate}`;
                
                if (subscription.expiry_at) {
                    const expiryDate = new Date(subscription.expiry_at).toLocaleDateString();
                    dateText += ` | Expires: ${expiryDate}`;
                }
                
                subscriptionDates.textContent = dateText;
            } else {
                subscriptionDates.textContent = 'No subscription information';
            }
        }
    }
    
    /**
     * Render the scripts list
     * @param {Array} scripts - Available scripts
     * @param {Object} scriptAccess - Current script access records
     */
    renderScriptsList(scripts, scriptAccess) {
        const container = document.getElementById('scriptsList');
        const scriptCount = document.getElementById('scriptCount');
        
        if (!container) return;
        
        // Store original data for filtering
        this.originalScripts = scripts;
        this.originalScriptAccess = scriptAccess;
        
        // Update script count
        if (scriptCount) {
            scriptCount.textContent = scripts.length;
        }
        
        // Clear container
        container.innerHTML = '';
        
        if (scripts.length === 0) {
            const emptyRow = document.createElement('tr');
            const emptyCell = document.createElement('td');
            emptyCell.setAttribute('colspan', '4');
            emptyCell.className = 'text-center py-5';
            emptyCell.innerHTML = '<div class="text-muted"><h5>No Scripts Available</h5><p>This user\'s subscription plan does not include any Pine Scripts.</p></div>';
            emptyRow.appendChild(emptyCell);
            container.appendChild(emptyRow);
            return;
        }
        
        // Populate category filter
        this.populateCategoryFilter(scripts);
        
        // Update statistics
        this.updateScriptStatistics(scripts, scriptAccess);
        
        // Render each script as a table row
        scripts.forEach(script => {
            const row = this.createScriptTableRow(script, scriptAccess[script.id]);
            container.appendChild(row);
        });
    }

    /**
     * Populate category filter dropdown
     * @param {Array} scripts - Available scripts
     */
    populateCategoryFilter(scripts) {
        const categoryFilter = document.getElementById('categoryFilter');
        if (!categoryFilter) return;
        
        // Get unique categories
        const categories = [...new Set(scripts.map(script => script.category?.name || 'Uncategorized'))];
        categories.sort();
        
        // Clear existing options (except "All Categories")
        while (categoryFilter.children.length > 1) {
            categoryFilter.removeChild(categoryFilter.lastChild);
        }
        
        // Add category options
        categories.forEach(category => {
            const option = document.createElement('option');
            option.value = category;
            option.textContent = category;
            categoryFilter.appendChild(option);
        });
    }

    /**
     * Update script statistics
     * @param {Array} scripts - Available scripts
     * @param {Object} scriptAccess - Current script access records
     */
    updateScriptStatistics(scripts, scriptAccess) {
        const totalScripts = document.getElementById('totalScripts');
        const grantedScripts = document.getElementById('grantedScripts');
        const declinedScripts = document.getElementById('declinedScripts');
        const pendingScripts = document.getElementById('pendingScripts');
        
        let granted = 0, declined = 0, pending = 0;
        
        scripts.forEach(script => {
            const access = scriptAccess[script.id];
            const status = access ? access.status : 1; // Default to pending
            
            switch (status) {
                case 2: granted++; break;
                case 3: declined++; break;
                default: pending++; break;
            }
        });
        
        if (totalScripts) totalScripts.textContent = scripts.length;
        if (grantedScripts) grantedScripts.textContent = granted;
        if (declinedScripts) declinedScripts.textContent = declined;
        if (pendingScripts) pendingScripts.textContent = pending;
    }

    /**
     * Apply filters to the scripts list
     */
    applyFilters() {
        if (!this.originalScripts) return;
        
        const categoryFilter = document.getElementById('categoryFilter');
        const typeFilter = document.getElementById('typeFilter');
        const statusFilter = document.getElementById('statusFilter');
        const scriptSearch = document.getElementById('scriptSearch');
        
        const selectedCategory = categoryFilter ? categoryFilter.value : '';
        const selectedType = typeFilter ? typeFilter.value : '';
        const selectedStatus = statusFilter ? statusFilter.value : '';
        const searchTerm = scriptSearch ? scriptSearch.value.toLowerCase().trim() : '';
        
        // Filter scripts
        let filteredScripts = this.originalScripts.filter(script => {
            // Category filter
            if (selectedCategory) {
                const scriptCategory = script.category?.name || 'Uncategorized';
                if (scriptCategory !== selectedCategory) return false;
            }
            
            // Type filter
            if (selectedType && script.type !== selectedType) return false;
            
            // Status filter
            if (selectedStatus) {
                const access = this.originalScriptAccess[script.id];
                const status = access ? access.status : 1;
                const statusText = this.getStatusText(status);
                if (statusText.toLowerCase() !== selectedStatus) return false;
            }
            
            // Search filter
            if (searchTerm && !script.name.toLowerCase().includes(searchTerm)) return false;
            
            return true;
        });
        
        // Update display
        this.displayFilteredScripts(filteredScripts);
    }

    /**
     * Display filtered scripts
     * @param {Array} filteredScripts - Filtered scripts array
     */
    displayFilteredScripts(filteredScripts) {
        const container = document.getElementById('scriptsList');
        const scriptCount = document.getElementById('scriptCount');
        
        if (!container) return;
        
        // Update script count
        if (scriptCount) {
            scriptCount.textContent = filteredScripts.length;
        }
        
        // Clear container
        container.innerHTML = '';
        
        if (filteredScripts.length === 0) {
            const emptyRow = document.createElement('tr');
            const emptyCell = document.createElement('td');
            emptyCell.setAttribute('colspan', '4');
            emptyCell.className = 'text-center py-5';
            emptyCell.innerHTML = '<div class="text-muted"><h5>No Scripts Found</h5><p>No scripts match your current filters.</p></div>';
            emptyRow.appendChild(emptyCell);
            container.appendChild(emptyRow);
            return;
        }
        
        // Update statistics with filtered data
        this.updateScriptStatistics(filteredScripts, this.originalScriptAccess);
        
        // Render each script as a table row
        filteredScripts.forEach(script => {
            const row = this.createScriptTableRow(script, this.originalScriptAccess[script.id]);
            container.appendChild(row);
        });
    }

    /**
     * Clear all filters
     */
    clearAllFilters() {
        const categoryFilter = document.getElementById('categoryFilter');
        const typeFilter = document.getElementById('typeFilter');
        const statusFilter = document.getElementById('statusFilter');
        const scriptSearch = document.getElementById('scriptSearch');
        
        if (categoryFilter) categoryFilter.value = '';
        if (typeFilter) typeFilter.value = '';
        if (statusFilter) statusFilter.value = '';
        if (scriptSearch) scriptSearch.value = '';
        
        // Reapply filters (which will show all scripts)
        this.applyFilters();
    }

    /**
     * Get status text from status code
     * @param {number} status - Status code
     * @returns {string}
     */
    getStatusText(status) {
        const statusMap = {
            1: 'pending',
            2: 'granted',
            3: 'declined',
            4: 'removed'
        };
        return statusMap[status] || 'pending';
    }
    
    /**
     * Group scripts by category
     * @param {Array} scripts - Scripts to group
     * @returns {Object} Grouped scripts
     */
    groupScriptsByCategory(scripts) {
        return scripts.reduce((groups, script) => {
            const category = script.category?.name || 'Uncategorized';
            if (!groups[category]) {
                groups[category] = [];
            }
            groups[category].push(script);
            return groups;
        }, {});
    }
    
    /**
     * Create a category section element
     * @param {string} categoryName - Category name
     * @param {Array} scripts - Scripts in this category
     * @param {Object} scriptAccess - Current script access records
     * @returns {HTMLElement}
     */
    /**
     * Create a script table row
     * @param {Object} script - Script data
     * @param {Object} accessRecord - Current access record
     * @returns {HTMLElement}
     */
    createScriptTableRow(script, accessRecord) {
        const currentStatus = accessRecord ? accessRecord.status : 1;
        const isGranted = currentStatus === 2;
        const isDeclined = currentStatus === 3;
        
        const tr = document.createElement('tr');
        
        // Column 1: Script Name (40%)
        const td1 = document.createElement('td');
        td1.innerHTML = `
            <div>
                <strong>${this.escapeHtml(script.name)}</strong>
                ${script.category ? `<br><small class="text-muted">${this.escapeHtml(script.category.name)}</small>` : ''}
            </div>
        `;
        
        // Column 2: Type (15%)
        const td2 = document.createElement('td');
        td2.className = 'text-center';
        td2.innerHTML = `<span class="badge ${script.type === 'indicator' ? 'bg-info' : 'bg-success'}">${this.escapeHtml(script.type)}</span>`;
        
        // Column 3: Status (15%)
        const td3 = document.createElement('td');
        td3.className = 'text-center status-cell';
        td3.innerHTML = this.getStatusBadge(currentStatus);
        
        // Column 4: Actions (30%)
        const td4 = document.createElement('td');
        td4.className = 'text-center';
        td4.innerHTML = `
            <div class="btn-group" role="group">
                <input type="radio" class="btn-check" name="script_${script.id}" id="grant_${script.id}" value="granted" ${isGranted ? 'checked' : ''} autocomplete="off">
                <label class="btn btn-outline-success btn-sm" for="grant_${script.id}">Grant</label>
                
                <input type="radio" class="btn-check" name="script_${script.id}" id="decline_${script.id}" value="declined" ${isDeclined ? 'checked' : ''} autocomplete="off">
                <label class="btn btn-outline-danger btn-sm" for="decline_${script.id}">Decline</label>
            </div>
        `;
        
        tr.appendChild(td1);
        tr.appendChild(td2);
        tr.appendChild(td3);
        tr.appendChild(td4);
        
        // Add event listeners
        const grantRadio = td4.querySelector(`#grant_${script.id}`);
        const declineRadio = td4.querySelector(`#decline_${script.id}`);
        
        if (grantRadio) {
            grantRadio.addEventListener('change', () => {
                if (grantRadio.checked) {
                    td3.innerHTML = this.getStatusBadge(2);
                }
            });
        }
        
        if (declineRadio) {
            declineRadio.addEventListener('change', () => {
                if (declineRadio.checked) {
                    td3.innerHTML = this.getStatusBadge(3);
                }
            });
        }
        
        return tr;
    }
    
    /**
     * Get status badge HTML
     * @param {number} status - Status code
     * @returns {string}
     */
    getStatusBadge(status) {
        const statusMap = {
            1: { class: 'bg-warning', text: 'Pending' },
            2: { class: 'bg-success', text: 'Granted' },
            3: { class: 'bg-danger', text: 'Declined' },
            4: { class: 'bg-secondary', text: 'Removed' }
        };
        
        const statusInfo = statusMap[status] || statusMap[1];
        return `<span class="badge ${statusInfo.class}">${statusInfo.text}</span>`;
    }
    
    /**
     * Update modal buttons based on TradingView username status
     * @param {Object} tradingviewUsername - TradingView username data
     */
    updateModalButtons(tradingviewUsername) {
        const saveBtn = document.getElementById('saveAccessBtn');
        
        // Always show the save button since it handles both save and approve functionality
        if (saveBtn) saveBtn.style.display = 'inline-block';
    }
    
    /**
     * Set all script access to granted or declined
     * @param {string} status - 'granted' or 'declined'
     */
    setAllScriptAccess(status) {
        const radioButtons = document.querySelectorAll(`input[type="radio"][value="${status}"]`);
        radioButtons.forEach(radio => {
            radio.checked = true;
        });
        
        // Show confirmation message
        const actionText = status === 'granted' ? 'granted' : 'declined';
        const count = radioButtons.length;
        this.showSuccessMessage(`All ${count} scripts have been ${actionText}. Don't forget to save your changes.`);
    }

    /**
     * Bulk update script access via API
     * @param {string} action - 'grant' or 'decline'
     * @returns {Promise<Response>}
     */
    async bulkUpdateScriptAccess(action) {
        if (!this.currentTradingviewId) {
            throw new Error('No TradingView username selected');
        }

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        if (!csrfToken) {
            throw new Error('CSRF token not found. Please refresh the page and try again.');
        }

        const url = `${BASE_URL}/tradingview/${this.currentTradingviewId}/bulk-script-access`;
        
        return fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({ action: action })
        });
    }

    /**
     * Enhanced bulk grant all with server update
     */
    async bulkGrantAll() {
        if (!this.currentTradingviewId) return;

        try {
            this.showOperationInProgress('Granting access to all scripts...');
            const response = await this.bulkUpdateScriptAccessWithTimeout('grant');
            
            if (response.ok) {
                const result = await response.json();
                this.showSuccessMessage(`Successfully granted access to ${result.updated_count || 'all'} scripts.`);
                
                // Update UI to reflect changes
                this.setAllScriptAccess('granted');
                
                // Optionally reload data to ensure consistency
                setTimeout(() => {
                    this.openScriptAccessModal(this.currentTradingviewId);
                }, 1000);
            } else {
                await this.handleBulkOperationError(response, 'grant');
            }
        } catch (error) {
            console.error('Error in bulk grant:', error);
            this.handleBulkOperationNetworkError(error, 'grant');
        }
    }

    /**
     * Enhanced bulk decline all with server update
     */
    async bulkDeclineAll() {
        if (!this.currentTradingviewId) return;

        try {
            this.showOperationInProgress('Declining access to all scripts...');
            const response = await this.bulkUpdateScriptAccessWithTimeout('decline');
            
            if (response.ok) {
                const result = await response.json();
                this.showSuccessMessage(`Successfully declined access to ${result.updated_count || 'all'} scripts.`);
                
                // Update UI to reflect changes
                this.setAllScriptAccess('declined');
                
                // Optionally reload data to ensure consistency
                setTimeout(() => {
                    this.openScriptAccessModal(this.currentTradingviewId);
                }, 1000);
            } else {
                await this.handleBulkOperationError(response, 'decline');
            }
        } catch (error) {
            console.error('Error in bulk decline:', error);
            this.handleBulkOperationNetworkError(error, 'decline');
        }
    }
    
    /**
     * Handle bulk operation errors
     * @param {Response} response - Failed response
     * @param {string} operation - Operation type ('grant' or 'decline')
     */
    async handleBulkOperationError(response, operation) {
        let errorMessage = `Error ${operation === 'grant' ? 'granting' : 'declining'} access to all scripts.`;
        
        try {
            const error = await response.json();
            errorMessage = error.message || errorMessage;
        } catch (parseError) {
            console.error('Error parsing bulk operation response:', parseError);
        }
        
        this.showErrorMessage(errorMessage);
    }
    
    /**
     * Handle bulk operation network errors
     * @param {Error} error - Network error
     * @param {string} operation - Operation type ('grant' or 'decline')
     */
    handleBulkOperationNetworkError(error, operation) {
        let errorMessage = `Network error occurred during bulk ${operation} operation.`;
        
        if (error.name === 'AbortError') {
            errorMessage = `Bulk ${operation} operation timed out. Please try again.`;
        }
        
        this.showErrorMessage(errorMessage);
    }

    /**
     * Bulk update script access via API with timeout
     * @param {string} action - 'grant' or 'decline'
     * @returns {Promise<Response>}
     */
    async bulkUpdateScriptAccessWithTimeout(action) {
        const controller = new AbortController();
        const timeoutId = setTimeout(() => controller.abort(), this.requestTimeout);
        
        try {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            if (!csrfToken) {
                throw new Error('CSRF token not found. Please refresh the page and try again.');
            }
            
            const url = `${BASE_URL}/tradingview/${this.currentTradingviewId}/bulk-script-access`;
            
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ action: action }),
                signal: controller.signal
            });
            
            clearTimeout(timeoutId);
            return response;
        } catch (error) {
            clearTimeout(timeoutId);
            throw error;
        }
    }

    /**
     * Remove specific script access
     * @param {Array} scriptIds - Array of script IDs to remove
     */
    async removeSpecificScriptAccess(scriptIds) {
        if (!this.currentTradingviewId || !scriptIds || scriptIds.length === 0) return;

        try {
            const response = await this.removeScriptAccessAPI(scriptIds);
            
            if (response.ok) {
                const result = await response.json();
                let message = `Successfully removed access to ${result.removed_count} scripts.`;
                
                if (result.complete_removal) {
                    message += ' TradingView username status has been updated to "Removed" as all script access has been removed.';
                }
                
                this.showSuccessMessage(message);
                
                // Reload data to reflect changes
                setTimeout(() => {
                    this.openScriptAccessModal(this.currentTradingviewId);
                }, 1000);
            } else {
                const error = await response.json().catch(() => ({}));
                this.showErrorMessage(error.message || 'Error removing script access.');
            }
        } catch (error) {
            console.error('Error removing script access:', error);
            this.showErrorMessage('Network error occurred while removing script access.');
        }
    }

    /**
     * Remove script access via API
     * @param {Array} scriptIds - Array of script IDs to remove
     * @returns {Promise<Response>}
     */
    async removeScriptAccessAPI(scriptIds) {
        const url = `${BASE_URL}/tradingview/${this.currentTradingviewId}/remove-script-access`;
        
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        if (!csrfToken) {
            throw new Error('CSRF token not found. Please refresh the page and try again.');
        }
        
        return fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({ script_ids: scriptIds })
        });
    }
    
    /**
     * Collect script access data from the form
     * @returns {Object}
     */
    collectScriptAccessData() {
        const scriptAccess = {};
        
        // Get all radio button groups by their name attribute
        const allRadioNames = new Set();
        document.querySelectorAll('input[type="radio"][name^="script_"]').forEach(radio => {
            allRadioNames.add(radio.name);
        });
        
        // For each script, determine its status
        allRadioNames.forEach(radioName => {
            const scriptId = radioName.replace('script_', '');
            const checkedRadio = document.querySelector(`input[name="${radioName}"]:checked`);
            
            if (checkedRadio) {
                // Radio button is checked - use its value
                scriptAccess[scriptId] = checkedRadio.value;
            } else {
                // No radio button checked - it's pending
                scriptAccess[scriptId] = 'pending';
            }
        });
        
        return scriptAccess;
    }
    
    /**
     * Save script access settings with enhanced error handling
     */
    async saveScriptAccess() {
        if (!this.currentTradingviewId) return;
        
        const scriptAccess = this.collectScriptAccessData();
        
        // Allow saving even if all scripts are declined (no validation needed)
        
        try {
            this.showOperationInProgress('Saving script access settings...');
            const response = await this.updateScriptAccessWithTimeout(scriptAccess);
            
            if (response.ok) {
                this.showSuccessMessage('Script access settings saved successfully.');
                this.modal.hide();
                // Refresh the page to show updated data
                setTimeout(() => location.reload(), 1000);
            } else {
                await this.handleSaveError(response);
            }
        } catch (error) {
            console.error('Error saving script access:', error);
            this.handleSaveNetworkError(error);
        }
    }
    
    /**
     * Save and approve TradingView username with enhanced error handling
     */
    async saveAndApprove() {
        if (!this.currentTradingviewId) return;
        
        const scriptAccess = this.collectScriptAccessData();
        
        // Check if all scripts are declined
        const declinedCount = Object.values(scriptAccess).filter(status => status === 'declined').length;
        const totalCount = Object.keys(scriptAccess).length;
        const allDeclined = totalCount > 0 && declinedCount === totalCount;
        
        try {
            if (allDeclined) {
                this.showOperationInProgress('All scripts declined - moving to declined list...');
            } else {
                this.showOperationInProgress('Saving settings and approving access...');
            }
            
            // First save the access settings
            const saveResponse = await this.updateScriptAccessWithTimeout(scriptAccess);
            
            if (!saveResponse.ok) {
                await this.handleSaveError(saveResponse);
                return;
            }
            
            // Then approve the TradingView username (backend will handle declined status)
            const approveResponse = await this.approveWithAccessTimeout();
            
            if (approveResponse.ok) {
                const data = await approveResponse.json();
                console.log('Approval response:', data);
                
                this.modal.hide();
                
                // Redirect based on the new status
                if (data.data && data.data.new_status) {
                    const newStatus = data.data.new_status;
                    const newStatusLabel = data.data.new_status_label || 'Updated';
                    
                    // Show success message
                    this.showSuccessMessage(`TradingView access ${newStatusLabel.toLowerCase()} successfully.`);
                    
                    // Redirect to appropriate page based on status
                    setTimeout(() => {
                        this.redirectToStatusPage(newStatus, newStatusLabel);
                    }, 1500);
                } else {
                    // Fallback - just reload current page
                    this.showSuccessMessage('TradingView access updated successfully.');
                    setTimeout(() => location.reload(), 1500);
                }
            } else {
                await this.handleApprovalError(approveResponse);
            }
        } catch (error) {
            console.error('Error in save and approve:', error);
            this.handleSaveAndApproveNetworkError(error);
        }
    }
    
    /**
     * Redirect to the appropriate page based on TradingView username status
     * @param {number} status - New status code
     * @param {string} statusLabel - New status label
     */
    redirectToStatusPage(status, statusLabel) {
        // Status constants: 1 = Pending, 2 = Approved, 3 = Declined, 4 = Removed, 5 = Partial
        const baseUrl = window.location.origin + window.location.pathname.replace(/\/[^\/]*$/, '');
        
        let redirectUrl;
        
        switch (status) {
            case 1: // Pending
                redirectUrl = baseUrl + '/pending';
                break;
            case 2: // Approved
                redirectUrl = baseUrl + '/approved';
                break;
            case 3: // Declined
                redirectUrl = baseUrl + '/declined';
                break;
            case 4: // Removed
                redirectUrl = baseUrl + '/removed';
                break;
            case 5: // Partial
                redirectUrl = baseUrl + '/partial';
                break;
            default:
                // Fallback - reload current page
                location.reload();
                return;
        }
        
        console.log(`Redirecting to ${redirectUrl} for status ${statusLabel}`);
        window.location.href = redirectUrl;
    }
    
    /**
     * Handle save operation errors
     * @param {Response} response - Failed response
     */
    async handleSaveError(response) {
        let errorMessage = 'Error saving script access settings.';
        
        try {
            const error = await response.json();
            errorMessage = error.message || errorMessage;
            
            // Handle validation errors
            if (response.status === 422 && error.errors) {
                const validationErrors = Object.values(error.errors).flat();
                errorMessage = validationErrors.join(' ');
            }
        } catch (parseError) {
            console.error('Error parsing save response:', parseError);
        }
        
        this.showErrorMessage(errorMessage);
    }
    
    /**
     * Handle approval operation errors
     * @param {Response} response - Failed response
     */
    async handleApprovalError(response) {
        let errorMessage = 'Error occurred during approval process.';
        
        try {
            const error = await response.json();
            errorMessage = error.message || errorMessage;
        } catch (parseError) {
            console.error('Error parsing approval response:', parseError);
        }
        
        this.showErrorMessage(errorMessage);
    }
    
    /**
     * Handle save operation network errors
     * @param {Error} error - Network error
     */
    handleSaveNetworkError(error) {
        let errorMessage = 'Network error occurred while saving.';
        
        if (error.name === 'AbortError') {
            errorMessage = 'Save operation timed out. Please try again.';
        }
        
        this.showErrorMessage(errorMessage);
    }
    
    /**
     * Handle save and approve network errors
     * @param {Error} error - Network error
     */
    handleSaveAndApproveNetworkError(error) {
        let errorMessage = 'Network error occurred during approval process.';
        
        if (error.name === 'AbortError') {
            errorMessage = 'Approval process timed out. Please try again.';
        }
        
        this.showErrorMessage(errorMessage);
    }
    
    /**
     * Update script access via API (legacy method for backward compatibility)
     * @param {Object} scriptAccess - Script access data
     * @returns {Promise<Response>}
     */
    async updateScriptAccess(scriptAccess) {
        return this.updateScriptAccessWithTimeout(scriptAccess);
    }
    /**
     * Update script access via API (legacy method for backward compatibility)
     * @param {Object} scriptAccess - Script access data
     * @returns {Promise<Response>}
     */
    async updateScriptAccess(scriptAccess) {
        return this.updateScriptAccessWithTimeout(scriptAccess);
    }
    
    /**
     * Approve TradingView username with access validation (legacy method)
     * @returns {Promise<Response>}
     */
    async approveWithAccess() {
        return this.approveWithAccessTimeout();
    }
    
    /**
     * Update script access via API with timeout
     * @param {Object} scriptAccess - Script access data
     * @returns {Promise<Response>}
     */
    async updateScriptAccessWithTimeout(scriptAccess) {
        const controller = new AbortController();
        const timeoutId = setTimeout(() => controller.abort(), this.requestTimeout);
        
        try {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            if (!csrfToken) {
                throw new Error('CSRF token not found. Please refresh the page and try again.');
            }
            
            const url = `${BASE_URL}/tradingview/${this.currentTradingviewId}/script-access`;
            
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ script_access: scriptAccess }),
                signal: controller.signal
            });
            
            clearTimeout(timeoutId);
            return response;
        } catch (error) {
            clearTimeout(timeoutId);
            throw error;
        }
    }
    
    /**
     * Approve TradingView username with access validation and timeout
     * @returns {Promise<Response>}
     */
    async approveWithAccessTimeout() {
        const controller = new AbortController();
        const timeoutId = setTimeout(() => controller.abort(), this.requestTimeout);
        
        try {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            if (!csrfToken) {
                throw new Error('CSRF token not found. Please refresh the page and try again.');
            }
            
            const url = `${BASE_URL}/tradingview/${this.currentTradingviewId}/approve-with-access`;
            
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                signal: controller.signal
            });
            
            clearTimeout(timeoutId);
            return response;
        } catch (error) {
            clearTimeout(timeoutId);
            throw error;
        }
    }
    
    /**
     * Show operation in progress state
     * @param {string} message - Progress message
     */
    showOperationInProgress(message) {
        // Disable action buttons to prevent multiple submissions
        const buttons = ['saveAccessBtn', 'grantAllBtn', 'declineAllBtn'];
        buttons.forEach(buttonId => {
            const button = document.getElementById(buttonId);
            if (button) {
                button.disabled = true;
                const originalText = button.innerHTML;
                button.dataset.originalText = originalText;
                button.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Processing...';
            }
        });
        
        // Show progress message
        this.showInfoMessage(message);
    }
    
    /**
     * Hide operation in progress state
     */
    hideOperationInProgress() {
        // Re-enable action buttons
        const buttons = ['saveAccessBtn', 'grantAllBtn', 'declineAllBtn'];
        buttons.forEach(buttonId => {
            const button = document.getElementById(buttonId);
            if (button) {
                button.disabled = false;
                if (button.dataset.originalText) {
                    button.innerHTML = button.dataset.originalText;
                    delete button.dataset.originalText;
                }
            }
        });
    }
    
    /**
     * Show loading state
     */
    showLoadingState() {
        const loading = document.getElementById('modalLoading');
        const content = document.getElementById('modalContent');
        const error = document.getElementById('modalError');
        
        if (loading) loading.style.display = 'block';
        if (content) content.style.display = 'none';
        if (error) error.style.display = 'none';
        
        this.hideOperationInProgress();
    }
    
    /**
     * Show content state
     */
    showContentState() {
        const loading = document.getElementById('modalLoading');
        const content = document.getElementById('modalContent');
        const error = document.getElementById('modalError');
        
        if (loading) loading.style.display = 'none';
        if (content) content.style.display = 'block';
        if (error) error.style.display = 'none';
        
        this.hideOperationInProgress();
    }
    
    /**
     * Show error state
     * @param {string} message - Error message
     */
    showErrorState(message) {
        const loading = document.getElementById('modalLoading');
        const content = document.getElementById('modalContent');
        const error = document.getElementById('modalError');
        const errorMessage = document.getElementById('errorMessage');
        
        if (loading) loading.style.display = 'none';
        if (content) content.style.display = 'none';
        if (error) error.style.display = 'block';
        if (errorMessage) errorMessage.textContent = message;
        
        this.hideOperationInProgress();
    }
    
    /**
     * Reset modal to initial state
     */
    resetModal() {
        this.currentTradingviewId = null;
        this.currentData = null;
        this.originalScripts = null;
        this.originalScriptAccess = null;
        this.showLoadingState();
        
        // Clear form data
        const scriptsList = document.getElementById('scriptsList');
        if (scriptsList) {
            scriptsList.innerHTML = '';
        }
        
        // Clear filters
        this.clearAllFilters();
        
        // Reset statistics
        const totalScripts = document.getElementById('totalScripts');
        const grantedScripts = document.getElementById('grantedScripts');
        const declinedScripts = document.getElementById('declinedScripts');
        const pendingScripts = document.getElementById('pendingScripts');
        
        if (totalScripts) totalScripts.textContent = '0';
        if (grantedScripts) grantedScripts.textContent = '0';
        if (declinedScripts) declinedScripts.textContent = '0';
        if (pendingScripts) pendingScripts.textContent = '0';
        
        // Hide buttons
        const saveBtn = document.getElementById('saveAccessBtn');
        const approveBtn = document.getElementById('approveWithAccessBtn');
        if (saveBtn) saveBtn.style.display = 'none';
        if (approveBtn) approveBtn.style.display = 'none';
        
        // Hide no results message
        const noResultsMessage = document.getElementById('noResultsMessage');
        if (noResultsMessage) {
            noResultsMessage.style.display = 'none';
        }
    }
    
    /**
     * Show success message with enhanced feedback
     * @param {string} message - Success message
     */
    showSuccessMessage(message) {
        // Use toastr if available, otherwise use custom notification
        if (typeof toastr !== 'undefined') {
            toastr.success(message, 'Success', {
                timeOut: 5000,
                progressBar: true,
                closeButton: true
            });
        } else {
            this.showCustomNotification(message, 'success');
        }
    }
    
    /**
     * Show error message with enhanced feedback
     * @param {string} message - Error message
     */
    showErrorMessage(message) {
        // Use toastr if available, otherwise use custom notification
        if (typeof toastr !== 'undefined') {
            toastr.error(message, 'Error', {
                timeOut: 8000,
                progressBar: true,
                closeButton: true
            });
        } else {
            this.showCustomNotification(message, 'error');
        }
    }
    
    /**
     * Show info message
     * @param {string} message - Info message
     */
    showInfoMessage(message) {
        // Use toastr if available, otherwise use custom notification
        if (typeof toastr !== 'undefined') {
            toastr.info(message, 'Info', {
                timeOut: 3000,
                progressBar: true,
                closeButton: true
            });
        } else {
            this.showCustomNotification(message, 'info');
        }
    }
    
    /**
     * Show custom notification when toastr is not available
     * @param {string} message - Notification message
     * @param {string} type - Notification type ('success', 'error', 'info')
     */
    showCustomNotification(message, type) {
        // Create notification element
        const notification = document.createElement('div');
        notification.className = `alert alert-${type === 'error' ? 'danger' : type} alert-dismissible fade show position-fixed`;
        notification.style.cssText = 'top: 20px; right: 20px; z-index: 9999; max-width: 400px;';
        
        notification.innerHTML = `
            <div class="d-flex align-items-center">
                <i class="fas fa-${type === 'success' ? 'check-circle' : type === 'error' ? 'exclamation-triangle' : 'info-circle'} me-2"></i>
                <div class="flex-grow-1">${message}</div>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        `;
        
        document.body.appendChild(notification);
        
        // Auto-remove after delay
        const delay = type === 'error' ? 8000 : type === 'success' ? 5000 : 3000;
        setTimeout(() => {
            if (notification.parentNode) {
                notification.remove();
            }
        }, delay);
    }
    
    /**
     * Escape HTML to prevent XSS
     * @param {string} text - Text to escape
     * @returns {string}
     */
    escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
}

// Initialize the script access manager when DOM is loaded
document.addEventListener('DOMContentLoaded', () => {
    // Only initialize if we're on a page with the modal
    if (document.getElementById('scriptAccessModal')) {
        window.scriptAccessManager = new ScriptAccessManager();
    }
});