/**
 * Access Status Manager
 * 
 * Manages API communication, state management, caching, and polling
 * for the Access Status Center feature.
 * 
 * @class AccessStatusManager
 */
class AccessStatusManager {
    /**
     * Constructor
     * 
     * @param {Object} options - Configuration options
     * @param {string} options.apiEndpoint - API endpoint URL
     * @param {number} options.userId - Current user ID
     * @param {number} [options.pollingInterval=30000] - Default polling interval (ms)
     * @param {number} [options.fastPollingInterval=10000] - Fast polling interval when panel open (ms)
     * @param {number} [options.cacheMaxAge=300000] - Max cache age in milliseconds (5 minutes)
     */
    constructor(options) {
        this.apiEndpoint = options.apiEndpoint;
        this.userId = options.userId;
        this.pollingInterval = options.pollingInterval || 30000; // 30s default
        this.fastPollingInterval = options.fastPollingInterval || 10000; // 10s when panel open
        this.cacheMaxAge = options.cacheMaxAge || 300000; // 5 minutes
        this.cacheKey = `access_status_${this.userId}`;
        
        this.currentStatus = null;
        this.pollingTimer = null;
        this.isFastPolling = false;
        this.eventListeners = {};
        this.retryCount = 0;
        this.maxRetries = 3;
        this.retryDelay = 1000; // Start with 1 second
        
        // Bind methods
        this.handleVisibilityChange = this.handleVisibilityChange.bind(this);
        
        // Listen for page visibility changes
        document.addEventListener('visibilitychange', this.handleVisibilityChange);
    }
    
    /**
     * Initialize the manager
     * Load cached data and start polling
     * 
     * @returns {Promise<void>}
     */
    async init() {
        try {
            // Load cached data first
            const cachedData = this.getCachedStatus();
            if (cachedData) {
                this.currentStatus = cachedData;
                this.emit('cacheLoaded', cachedData);
            }
            
            // Fetch fresh data
            await this.fetchStatus();
            
            // Start polling
            this.startPolling();
        } catch (error) {
            console.error('Failed to initialize AccessStatusManager:', error);
            this.emit('error', {
                type: 'initialization',
                message: 'Failed to initialize status manager',
                error: error
            });
        }
    }
    
    /**
     * Fetch status from API
     * 
     * @returns {Promise<Object>}
     */
    async fetchStatus() {
        try {
            const response = await fetch(this.apiEndpoint, {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin'
            });
            
            // Handle authentication errors
            if (response.status === 401) {
                this.handleAuthenticationFailure();
                throw new Error('Authentication required');
            }
            
            // Handle rate limiting
            if (response.status === 429) {
                this.emit('error', {
                    type: 'rate_limit',
                    message: 'Too many requests. Please wait a moment.',
                    retryAfter: response.headers.get('Retry-After')
                });
                throw new Error('Rate limit exceeded');
            }
            
            // Handle server errors
            if (response.status >= 500) {
                this.emit('error', {
                    type: 'server_error',
                    message: 'Server error. Please try again later.',
                    status: response.status
                });
                throw new Error('Server error');
            }
            
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            
            const data = await response.json();
            
            // Update cache and current status
            this.updateCache(data);
            this.currentStatus = data;
            this.retryCount = 0; // Reset retry count on success
            
            // Emit status changed event
            this.emit('statusChanged', data);
            
            return data;
        } catch (error) {
            console.error('Failed to fetch access status:', error);
            
            // Try to use cached data as fallback
            const cachedData = this.getCachedStatus();
            if (cachedData) {
                console.log('Using cached data as fallback');
                this.currentStatus = cachedData;
                this.emit('error', {
                    type: 'network',
                    message: 'Unable to connect. Showing last known status.',
                    usingCache: true
                });
                return cachedData;
            }
            
            // No cache available, emit error
            this.emit('error', {
                type: 'network',
                message: 'Unable to load status information.',
                error: error
            });
            
            throw error;
        }
    }
    
    /**
     * Handle authentication failure
     * Clear cache and redirect to login
     */
    handleAuthenticationFailure() {
        console.log('Authentication failed, clearing cache and redirecting to login');
        
        // Clear cached data
        this.clearCache();
        
        // Stop polling
        this.stopPolling();
        
        // Emit authentication error event
        this.emit('authenticationFailed', {
            message: 'Your session has expired. Please log in again.'
        });
        
        // Preserve current page URL for post-login redirect
        const currentUrl = window.location.href;
        const loginUrl = '/login';
        
        // Redirect to login after 3 seconds
        setTimeout(() => {
            window.location.href = `${loginUrl}?redirect=${encodeURIComponent(currentUrl)}`;
        }, 3000);
    }
    
    /**
     * Get cached status from localStorage
     * 
     * @returns {Object|null}
     */
    getCachedStatus() {
        try {
            const cached = localStorage.getItem(this.cacheKey);
            if (!cached) {
                return null;
            }
            
            const { data, timestamp } = JSON.parse(cached);
            const age = Date.now() - timestamp;
            
            // Check if cache is still valid
            if (age > this.cacheMaxAge) {
                console.log('Cache expired, removing');
                this.clearCache();
                return null;
            }
            
            return data;
        } catch (error) {
            console.error('Failed to read cache:', error);
            return null;
        }
    }
    
    /**
     * Update cache in localStorage
     * 
     * @param {Object} data - Status data to cache
     */
    updateCache(data) {
        try {
            const cacheData = {
                data: data,
                timestamp: Date.now()
            };
            localStorage.setItem(this.cacheKey, JSON.stringify(cacheData));
        } catch (error) {
            console.error('Failed to update cache:', error);
        }
    }
    
    /**
     * Clear cached data
     */
    clearCache() {
        try {
            localStorage.removeItem(this.cacheKey);
        } catch (error) {
            console.error('Failed to clear cache:', error);
        }
    }
    
    /**
     * Start polling for status updates
     * 
     * @param {boolean} [fast=false] - Use fast polling interval
     */
    startPolling(fast = false) {
        // Stop existing polling
        this.stopPolling();
        
        this.isFastPolling = fast;
        const interval = fast ? this.fastPollingInterval : this.pollingInterval;
        
        console.log(`Starting polling with ${interval}ms interval`);
        
        this.pollingTimer = setInterval(async () => {
            // Don't poll if page is hidden
            if (document.hidden) {
                return;
            }
            
            try {
                await this.fetchStatus();
            } catch (error) {
                // Error already handled in fetchStatus
            }
        }, interval);
    }
    
    /**
     * Stop polling
     */
    stopPolling() {
        if (this.pollingTimer) {
            clearInterval(this.pollingTimer);
            this.pollingTimer = null;
            console.log('Polling stopped');
        }
    }
    
    /**
     * Handle page visibility changes
     * Stop polling when page is hidden, resume when visible
     */
    handleVisibilityChange() {
        if (document.hidden) {
            console.log('Page hidden, stopping polling');
            this.stopPolling();
        } else {
            console.log('Page visible, resuming polling');
            this.startPolling(this.isFastPolling);
            // Fetch immediately when page becomes visible
            this.fetchStatus().catch(error => {
                // Error already handled in fetchStatus
            });
        }
    }
    
    /**
     * Get current status
     * 
     * @returns {Object|null}
     */
    getCurrentStatus() {
        return this.currentStatus;
    }
    
    /**
     * Register event listener
     * 
     * @param {string} event - Event name
     * @param {Function} callback - Callback function
     */
    on(event, callback) {
        if (!this.eventListeners[event]) {
            this.eventListeners[event] = [];
        }
        this.eventListeners[event].push(callback);
    }
    
    /**
     * Emit event to all registered listeners
     * 
     * @param {string} event - Event name
     * @param {*} data - Event data
     */
    emit(event, data) {
        if (this.eventListeners[event]) {
            this.eventListeners[event].forEach(callback => {
                try {
                    callback(data);
                } catch (error) {
                    console.error(`Error in event listener for ${event}:`, error);
                }
            });
        }
    }
    
    /**
     * Destroy the manager
     * Clean up event listeners and stop polling
     */
    destroy() {
        this.stopPolling();
        document.removeEventListener('visibilitychange', this.handleVisibilityChange);
        this.eventListeners = {};
    }
}

// Export for use in other modules
if (typeof module !== 'undefined' && module.exports) {
    module.exports = AccessStatusManager;
}
