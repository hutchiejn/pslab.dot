/**
 * TradingView Analyzer Integration with Fingerprint Tracking
 * Wraps existing analyzer functionality with usage tracking
 */

document.addEventListener('DOMContentLoaded', function() {
    const testerApp = document.getElementById('tradingviewTesterApp');
    const uploadBtn = document.getElementById('uploadAnalyzeBtn');
    const recalculateBtn = document.getElementById('recalculateBtn');
    const fileInput = document.getElementById('tvExcelFile');
    const fileSelectBtn = document.getElementById('fileSelectBtn');
    const fileNameDisplay = document.getElementById('fileNameDisplay');
    const orderSizeInput = document.getElementById('userOrderSize');
    const leverageInput = document.getElementById('userLeverage');
    const toolUsageInfo = document.getElementById('toolUsageInfo');
    const loginRequiredNotice = document.getElementById('loginRequiredNotice');
    const loginRequiredMessage = document.getElementById('loginRequiredMessage');
    const loginRequiredLoginLink = document.getElementById('loginRequiredLoginLink');
    const loginRequiredRegisterLink = document.getElementById('loginRequiredRegisterLink');
    const testerAccessCopy = document.getElementById('testerAccessCopy');
    const testerNavbarLoginLink = document.getElementById('testerNavbarLoginLink');
    const testerNavbarRegisterLink = document.getElementById('testerNavbarRegisterLink');
    const testerSignedInBadge = document.getElementById('testerSignedInBadge');
    const testerNavbarDashboardLink = document.getElementById('testerNavbarDashboardLink');
    const testerNavbarProfileMenu = document.getElementById('testerNavbarProfileMenu');
    const testerNavbarProfileAvatar = document.getElementById('testerNavbarProfileAvatar');
    const testerNavbarProfileName = document.getElementById('testerNavbarProfileName');
    const testerNavbarProfileDashboardLink = document.getElementById('testerNavbarProfileDashboardLink');
    const testerNavbarProfileSettingsLink = document.getElementById('testerNavbarProfileSettingsLink');
    const testerNavbarProfileLogoutLink = document.getElementById('testerNavbarProfileLogoutLink');
    const testerNavbarLogoutForm = document.getElementById('testerNavbarLogoutForm');
    const testerNavbarLogoutToken = document.getElementById('testerNavbarLogoutToken');
    const toolOnlyMode = testerApp?.dataset.toolOnlyMode === '1';
    const usesSharedSessionAuth = testerApp?.dataset.usesSharedSessionAuth === '1';
    const initiallyAuthenticated = testerApp?.dataset.initialAuthenticated === '1';
    const toolUsageUrl = testerApp?.dataset.usageUrl || '/api/tool-usage-info/tradingview-analyzer';
    const toolAuthStatusUrl = testerApp?.dataset.authStatusUrl || '/api/tool-auth-status/tradingview-analyzer';
    const mainLoginUrl = testerApp?.dataset.mainLoginUrl || '/login';
    const mainRegisterUrl = testerApp?.dataset.mainRegisterUrl || '/register';
    const mainHomeUrl = testerApp?.dataset.mainHomeUrl || '/';
    const guestAccessCopy = testerApp?.dataset.guestAccessCopy || testerAccessCopy?.textContent?.trim() || '';
    const authenticatedAccessCopy = testerApp?.dataset.authenticatedAccessCopy || guestAccessCopy;
    const authTokenStorageKey = 'tradingviewTesterAuthToken';
    const logoutSyncParam = 'tv_logout';
    const sharedSessionReloadParam = 'tv_sync';
    const sharedSessionReloadStorageKey = 'tradingviewTesterSharedSessionReloaded';
    const authenticatedStateReloadStorageKey = 'tradingviewTesterAuthenticatedStateReloaded';
    
    if (!uploadBtn) return;

    // Track if we have analyzed data
    let hasAnalyzedData = false;
    let lastOrderSize = null;
    let lastLeverage = null;
    let requiresMainDomainLogin = !initiallyAuthenticated;
    let toolAuthToken = initializeToolAuthToken();
    let authRefreshInFlight = null;
    let lastAuthRefreshAt = 0;
    let authRefreshRetryTimeout = null;

    if (forceFreshSharedSessionReload()) {
        return;
    }

    // Initialize usage display on page load
    initializeUsageDisplay();

    window.addEventListener('focus', () => {
        initializeUsageDisplay(true);
    });

    window.addEventListener('pageshow', () => {
        initializeUsageDisplay(true);
    });

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            initializeUsageDisplay(true);
        }
    });

    if (toolOnlyMode) {
        window.setInterval(() => {
            if (document.visibilityState === 'visible') {
                initializeUsageDisplay(true);
            }
        }, 10000);
    }

    // File selection handler
    if (fileSelectBtn && fileInput) {
        fileSelectBtn.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            fileInput.click();
        });
        
        fileInput.addEventListener('change', function(e) {
            e.stopPropagation();
            if (this.files.length > 0) {
                const file = this.files[0];
                if (!/\.(xlsx|xls|csv)$/i.test(file.name) || file.size > 10 * 1024 * 1024) {
                    this.value = '';
                    fileNameDisplay.textContent = 'No file selected';
                    showError('Choose an XLSX, XLS or CSV report up to 10 MB.');
                    return;
                }
                hideError();
                fileNameDisplay.textContent = file.name + ' · ' + Math.ceil(file.size / 1024) + ' KB';
                fileNameDisplay.style.color = 'var(--ldp-text)';
            } else {
                fileNameDisplay.textContent = 'No file selected';
                fileNameDisplay.style.color = 'var(--ldp-muted)';
            }
        });
    }

    // Order size and leverage change handlers
    if (orderSizeInput) {
        orderSizeInput.addEventListener('input', checkForRecalculate);
        orderSizeInput.addEventListener('change', checkForRecalculate);
    }

    if (leverageInput) {
        leverageInput.addEventListener('input', checkForRecalculate);
        leverageInput.addEventListener('change', checkForRecalculate);
    }

    /**
     * Check if recalculate button should be enabled
     */
    function checkForRecalculate() {
        if (!recalculateBtn || !hasAnalyzedData) return;

        const currentOrderSize = parseFloat(orderSizeInput.value);
        const currentLeverage = parseFloat(leverageInput.value);

        // Enable recalculate if values have changed
        if (currentOrderSize !== lastOrderSize || currentLeverage !== lastLeverage) {
            recalculateBtn.disabled = false;
        }
    }

    function initializeToolAuthToken() {
        const storage = getToolAuthStorage();
        const url = new URL(window.location.href);
        const hasLogoutSync = url.searchParams.get(logoutSyncParam) === '1';
        const tokenFromUrl = url.searchParams.get('tv_auth');
        const postSyncReturnUrl = resolveSafePostSyncReturnUrl(url.searchParams.get('tv_return'));

        if (hasLogoutSync) {
            if (storage) {
                try {
                    storage.removeItem(authTokenStorageKey);
                    storage.removeItem(sharedSessionReloadStorageKey);
                    storage.removeItem(authenticatedStateReloadStorageKey);
                } catch (error) {
                }
            }

            url.searchParams.delete(logoutSyncParam);
        }

        if (usesSharedSessionAuth) {
            if (storage) {
                storage.removeItem(authTokenStorageKey);
            }

            if (tokenFromUrl || hasLogoutSync) {
                url.searchParams.delete('tv_auth');
                if (window.history && typeof window.history.replaceState === 'function') {
                    window.history.replaceState({}, document.title, url.toString());
                }
            }

            return null;
        }

        if (tokenFromUrl) {
            if (storage) {
                try {
                    storage.setItem(authTokenStorageKey, tokenFromUrl);
                } catch (error) {
                }
            }

            url.searchParams.delete('tv_auth');
            url.searchParams.delete('tv_return');
            if (window.history && typeof window.history.replaceState === 'function') {
                window.history.replaceState({}, document.title, url.toString());
            }

            if (postSyncReturnUrl) {
                window.location.replace(postSyncReturnUrl);
            }

            return tokenFromUrl;
        }

        if (hasLogoutSync && window.history && typeof window.history.replaceState === 'function') {
            window.history.replaceState({}, document.title, url.toString());
        }

        return storage ? storage.getItem(authTokenStorageKey) : null;
    }

    function refreshToolAuthToken() {
        if (usesSharedSessionAuth) {
            return;
        }

        const storage = getToolAuthStorage();
        toolAuthToken = storage ? (storage.getItem(authTokenStorageKey) || null) : null;
    }

    function resolveSafePostSyncReturnUrl(urlValue) {
        if (!urlValue) {
            return null;
        }

        try {
            const candidate = new URL(urlValue, window.location.href);
            const allowedMainUrl = new URL(mainHomeUrl, window.location.href);

            if (!['http:', 'https:'].includes(candidate.protocol)) {
                return null;
            }

            if (candidate.host !== allowedMainUrl.host) {
                return null;
            }

            return candidate.toString();
        } catch (error) {
            return null;
        }
    }

    function forceFreshSharedSessionReload() {
        if (!toolOnlyMode || !usesSharedSessionAuth) {
            clearSharedSessionReloadMarker();
            return false;
        }

        const url = new URL(window.location.href);
        const shouldRefresh = url.searchParams.get(sharedSessionReloadParam) === '1';
        if (!shouldRefresh) {
            clearSharedSessionReloadMarker();
            return false;
        }

        url.searchParams.delete(sharedSessionReloadParam);

        if (window.history && typeof window.history.replaceState === 'function') {
            window.history.replaceState({}, document.title, url.toString());
        }

        const storage = getToolAuthStorage();
        if (!storage) {
            window.location.replace(url.toString());
            return true;
        }

        try {
            if (storage.getItem(sharedSessionReloadStorageKey) === '1') {
                storage.removeItem(sharedSessionReloadStorageKey);
                return false;
            }

            storage.setItem(sharedSessionReloadStorageKey, '1');
        } catch (error) {
        }

        window.location.replace(url.toString());
        return true;
    }

    function clearSharedSessionReloadMarker() {
        const storage = getToolAuthStorage();
        if (!storage) {
            return;
        }

        try {
            storage.removeItem(sharedSessionReloadStorageKey);
        } catch (error) {
        }
    }

    function shouldReloadAuthenticatedSharedSessionView() {
        if (!toolOnlyMode || !usesSharedSessionAuth) {
            return false;
        }

        if (initiallyAuthenticated) {
            return false;
        }

        const loginNoticeVisible = loginRequiredNotice && !loginRequiredNotice.classList.contains('d-none');
        const guestNavVisible = testerNavbarLoginLink && !testerNavbarLoginLink.classList.contains('d-none');

        if (!loginNoticeVisible && !guestNavVisible) {
            clearAuthenticatedStateReloadMarker();
            return false;
        }

        const storage = getToolAuthStorage();
        if (!storage) {
            return true;
        }

        try {
            if (storage.getItem(authenticatedStateReloadStorageKey) === '1') {
                storage.removeItem(authenticatedStateReloadStorageKey);
                return false;
            }

            storage.setItem(authenticatedStateReloadStorageKey, '1');
        } catch (error) {
        }

        return true;
    }

    function clearAuthenticatedStateReloadMarker() {
        const storage = getToolAuthStorage();
        if (!storage) {
            return;
        }

        try {
            storage.removeItem(authenticatedStateReloadStorageKey);
        } catch (error) {
        }
    }

    function getToolAuthStorage() {
        try {
            if (window.localStorage) {
                return window.localStorage;
            }
        } catch (error) {
        }

        try {
            if (window.sessionStorage) {
                return window.sessionStorage;
            }
        } catch (error) {
        }

        return null;
    }

    function clearToolAuthToken() {
        toolAuthToken = null;

        const storage = getToolAuthStorage();
        if (storage) {
            storage.removeItem(authTokenStorageKey);
        }
    }

    function scheduleAuthRefreshRetry(delay = 2500) {
        if (authRefreshRetryTimeout) {
            window.clearTimeout(authRefreshRetryTimeout);
        }

        authRefreshRetryTimeout = window.setTimeout(() => {
            authRefreshRetryTimeout = null;
            initializeUsageDisplay(true);
        }, delay);
    }

    function getToolAuthHeaders(headers = {}) {
        if (!usesSharedSessionAuth && toolAuthToken) {
            headers['X-Tool-Auth-Token'] = toolAuthToken;
        }

        return headers;
    }

    // Upload and analyze handler
    uploadBtn.addEventListener('click', async function() {
        if (requiresMainDomainLogin) {
            showLoginRequiredState();
            return;
        }

        const file = fileInput.files[0];
        const orderSize = document.getElementById('userOrderSize').value;
        const leverage = document.getElementById('userLeverage').value;

        if (!file) {
            showError('Please select a file to upload');
            return;
        }

        if (!orderSize || orderSize <= 0) {
            showError('Please enter a valid order size');
            return;
        }

        if (!leverage || leverage < 1 || leverage > 125) {
            showError('Please enter a valid leverage (1-125)');
            return;
        }

        await handleUpload(file, orderSize, leverage);
    });

    // Recalculate handler
    if (recalculateBtn) {
        recalculateBtn.addEventListener('click', async function() {
            if (requiresMainDomainLogin) {
                showLoginRequiredState();
                return;
            }

            const orderSize = document.getElementById('userOrderSize').value;
            const leverage = document.getElementById('userLeverage').value;

            if (!orderSize || orderSize <= 0) {
                showError('Please enter a valid order size');
                return;
            }

            if (!leverage || leverage < 1 || leverage > 125) {
                showError('Please enter a valid leverage (1-125)');
                return;
            }

            await handleRecalculate(orderSize, leverage);
        });
    }

    /**
     * Initialize usage display on page load
     */
    async function initializeUsageDisplay(forceRefresh = false) {
        if (!toolUsageInfo && !toolOnlyMode) return;

        refreshToolAuthToken();

        const now = Date.now();
        if (authRefreshInFlight) {
            return authRefreshInFlight;
        }

        if (!forceRefresh && lastAuthRefreshAt && (now - lastAuthRefreshAt) < 1500) {
            return;
        }

        lastAuthRefreshAt = now;

        authRefreshInFlight = (async () => {
            const fingerprint = await window.fingerprintTracker.getHash();
            
            const response = await fetch(toolAuthStatusUrl, {
                method: 'GET',
                headers: getToolAuthHeaders({
                    'X-Fingerprint': fingerprint,
                    'Accept': 'application/json'
                }),
                credentials: 'include'
            });

            if (!response.ok) {
                throw new Error(`Auth status request failed with ${response.status}`);
            }

            const data = await response.json();
            updateAuthLinks(data.auth_urls);

            if (data.requires_login) {
                clearToolAuthToken();
                showLoginRequiredState(data);
                return;
            }

            hideLoginRequiredState(Boolean(data.authenticated), data.auth_user || null);

            if (data.usage_info && window.toolUsageHandler) {
                window.toolUsageHandler.usageInfo = data.usage_info;
                window.toolUsageHandler.updateUsageDisplay();
            }
        })().catch((error) => {
            console.error('Failed to load usage info:', error);
            if (toolOnlyMode) {
                scheduleAuthRefreshRetry();
            }
        }).finally(() => {
            authRefreshInFlight = null;
        });

        return authRefreshInFlight;
    }

    /**
     * Handle file upload with fingerprint tracking
     */
    async function handleUpload(file, orderSize, leverage) {
        showLoading('Uploading and analyzing file...');
        hideError();

        try {
            const formData = new FormData();
            formData.append('excel_file', file);
            formData.append('order_size', orderSize);
            formData.append('leverage', leverage);

            // Get fingerprint
            const fingerprint = await window.fingerprintTracker.getHash();

            const response = await fetch(uploadBtn.dataset.uploadUrl, {
                method: 'POST',
                headers: getToolAuthHeaders({
                    'X-Fingerprint': fingerprint,
                    'Accept': 'application/json'
                }),
                body: formData,
                credentials: 'include'
            });

            const data = await response.json();

            if (!response.ok) {
                hideLoading();
                if (data.error === 'login_required') {
                    clearToolAuthToken();
                    showLoginRequiredState(data);
                    return;
                } else if (data.error === 'usage_limit_exceeded') {
                    hideError(); // Hide any existing error messages
                    console.log('Usage limit exceeded, showing modal...', data);
                    
                    // Hide any existing results
                    const resultsContainer = document.getElementById('performanceResults');
                    if (resultsContainer) {
                        resultsContainer.classList.add('d-none');
                    }
                    
                    // Check if toolUsageHandler is available
                    if (window.toolUsageHandler && typeof window.toolUsageHandler.showUsageLimitModal === 'function') {
                        window.toolUsageHandler.showUsageLimitModal(data);
                    } else {
                        console.error('toolUsageHandler not available, showing error instead');
                        showError(data.message || 'Usage limit exceeded');
                    }
                    return;
                } else if (data.error === 'access_blocked') {
                    hideError(); // Hide any existing error messages
                    
                    // Hide any existing results
                    const resultsContainer = document.getElementById('performanceResults');
                    if (resultsContainer) {
                        resultsContainer.classList.add('d-none');
                    }
                    
                    if (window.toolUsageHandler && typeof window.toolUsageHandler.showBlockedModal === 'function') {
                        window.toolUsageHandler.showBlockedModal(data);
                    } else {
                        console.error('toolUsageHandler not available, showing error instead');
                        showError(data.message || 'Access blocked');
                    }
                    return;
                } else {
                    showError(data.message || 'Upload failed');
                }
                return;
            }

            if (data.success) {
                // Update usage info
                if (data.usage_info) {
                    window.toolUsageHandler.usageInfo = data.usage_info;
                    window.toolUsageHandler.updateUsageDisplay();
                }

                // Render results (await completion before hiding loading)
                await renderResults(data.data.metrics, data.data.config);
                
                // Mark that we have analyzed data and store current values
                hasAnalyzedData = true;
                lastOrderSize = parseFloat(orderSize);
                lastLeverage = parseFloat(leverage);
                
                // Disable recalculate button initially (will enable when values change)
                if (recalculateBtn) {
                    recalculateBtn.disabled = true;
                }
                
                // Hide loading after successful render
                hideLoading();
            } else {
                showError(data.message || 'Analysis failed');
                hideLoading();
            }
        } catch (error) {
            console.error('Upload error:', error);
            showError('An error occurred during upload');
            hideLoading();
        }
    }

    /**
     * Handle recalculation with fingerprint tracking
     */
    async function handleRecalculate(orderSize, leverage) {
        showLoading('Recalculating metrics...');
        hideError();

        try {
            const fingerprint = await window.fingerprintTracker.getHash();

            const response = await fetch(recalculateBtn.dataset.calculateUrl, {
                method: 'POST',
                headers: getToolAuthHeaders({
                    'Content-Type': 'application/json',
                    'X-Fingerprint': fingerprint,
                    'Accept': 'application/json'
                }),
                body: JSON.stringify({
                    order_size: orderSize,
                    leverage: leverage
                }),
                credentials: 'include'
            });

            const data = await response.json();

            if (!response.ok) {
                hideLoading();
                if (data.error === 'login_required') {
                    clearToolAuthToken();
                    showLoginRequiredState(data);
                    return;
                } else if (data.error === 'usage_limit_exceeded') {
                    hideError(); // Hide any existing error messages
                    console.log('Usage limit exceeded on recalculate, showing modal...', data);
                    
                    // Hide any existing results
                    const resultsContainer = document.getElementById('performanceResults');
                    if (resultsContainer) {
                        resultsContainer.classList.add('d-none');
                    }
                    
                    // Check if toolUsageHandler is available
                    if (window.toolUsageHandler && typeof window.toolUsageHandler.showUsageLimitModal === 'function') {
                        window.toolUsageHandler.showUsageLimitModal(data);
                    } else {
                        console.error('toolUsageHandler not available, showing error instead');
                        showError(data.message || 'Usage limit exceeded');
                    }
                    return;
                } else if (data.error === 'access_blocked') {
                    hideError(); // Hide any existing error messages
                    
                    // Hide any existing results
                    const resultsContainer = document.getElementById('performanceResults');
                    if (resultsContainer) {
                        resultsContainer.classList.add('d-none');
                    }
                    
                    if (window.toolUsageHandler && typeof window.toolUsageHandler.showBlockedModal === 'function') {
                        window.toolUsageHandler.showBlockedModal(data);
                    } else {
                        console.error('toolUsageHandler not available, showing error instead');
                        showError(data.message || 'Access blocked');
                    }
                    return;
                } else {
                    showError(data.message || 'Recalculation failed');
                }
                return;
            }

            if (data.success) {
                // Update usage info
                if (data.usage_info) {
                    window.toolUsageHandler.usageInfo = data.usage_info;
                    window.toolUsageHandler.updateUsageDisplay();
                }

                // Render results (await completion before hiding loading)
                await renderResults(data.data.metrics, data.data.config);
                
                // Update stored values and disable recalculate button
                lastOrderSize = parseFloat(orderSize);
                lastLeverage = parseFloat(leverage);
                if (recalculateBtn) {
                    recalculateBtn.disabled = true;
                }
                
                // Hide loading after successful render
                hideLoading();
            } else {
                showError(data.message || 'Recalculation failed');
                hideLoading();
            }
        } catch (error) {
            console.error('Recalculation error:', error);
            showError('An error occurred during recalculation');
            hideLoading();
        }
    }

    /**
     * Render performance results
     */
    async function renderResults(metrics, config) {
        const resultsContainer = document.getElementById('performanceResults');
        if (!resultsContainer) return;

        try {
            const response = await fetch(resultsContainer.dataset.renderUrl, {
                method: 'POST',
                headers: getToolAuthHeaders({
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                }),
                body: JSON.stringify({ metrics, config }),
                credentials: 'include'
            });

            const data = await response.json();

            if (data.success) {
                resultsContainer.innerHTML = data.html;
                resultsContainer.classList.remove('d-none');
                
                // Initialize charts after HTML is inserted
                initializeCharts(metrics);
                
                // Initialize hide no trading days toggle
                initializeNoTradingDaysToggle();
                
                // Initialize hide no trades monthly toggle
                initializeNoTradesMonthlyToggle();

                // Initialize hide no trades yearly toggle
                initializeNoTradesYearlyToggle();
                
                // Initialize table load more functionality
                initializeTableLoadMore();
                
                // Scroll to results
                resultsContainer.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        } catch (error) {
            console.error('Render error:', error);
        }
    }

    /**
     * Initialize charts after results are rendered
     */
    function initializeCharts(metrics) {
        // Wait for TradingViewChartManager to be available (loaded in app.bundle.js)
        const maxAttempts = 20;
        let attempts = 0;
        
        const checkAndInitialize = () => {
            attempts++;
            
            if (typeof window.TradingViewChartManager !== 'undefined') {
                console.log('TradingViewChartManager found, initializing charts...');
                const chartManager = new window.TradingViewChartManager();
                chartManager.initializeCharts(metrics);
            } else if (attempts < maxAttempts) {
                // Try again after a short delay
                setTimeout(checkAndInitialize, 100);
            } else {
                console.error('TradingViewChartManager not found after', maxAttempts, 'attempts. Charts will not be rendered.');
            }
        };
        
        // Start checking
        checkAndInitialize();
    }

    /**
     * UI Helper Functions
     */
    function showLoading(message) {
        const loading = document.getElementById('performanceLoading');
        const loadingMessage = document.getElementById('loadingMessage');
        if (loading) {
            loading.classList.remove('d-none');
            if (loadingMessage) loadingMessage.textContent = message;
        }
        uploadBtn.disabled = true;
        if (recalculateBtn) recalculateBtn.disabled = true;
    }

    function hideLoading() {
        const loading = document.getElementById('performanceLoading');
        if (loading) loading.classList.add('d-none');
        uploadBtn.disabled = requiresMainDomainLogin;
        // Don't automatically enable recalculate button here
        // It will be enabled by checkForRecalculate when values change
    }

    function showError(message) {
        const errorDiv = document.getElementById('performanceError');
        const errorMessage = document.getElementById('performanceErrorMessage');
        if (errorDiv && errorMessage) {
            errorMessage.textContent = message;
            errorDiv.classList.remove('d-none');
        }
    }

    function hideError() {
        const errorDiv = document.getElementById('performanceError');
        if (errorDiv) errorDiv.classList.add('d-none');
    }

    function updateAuthLinks(authUrls = {}) {
        if (loginRequiredLoginLink) {
            loginRequiredLoginLink.href = authUrls.login || mainLoginUrl;
        }

        if (loginRequiredRegisterLink) {
            loginRequiredRegisterLink.href = authUrls.register || mainRegisterUrl;
        }

        if (testerNavbarLoginLink) {
            testerNavbarLoginLink.href = authUrls.login || mainLoginUrl;
        }

        if (testerNavbarRegisterLink) {
            testerNavbarRegisterLink.href = authUrls.register || mainRegisterUrl;
        }
    }

    function updateAuthenticatedProfile(authUser = null) {
        if (!testerNavbarProfileMenu || !authUser) {
            return;
        }

        if (testerNavbarProfileAvatar && authUser.avatar_url) {
            testerNavbarProfileAvatar.src = authUser.avatar_url;
            testerNavbarProfileAvatar.alt = authUser.name || 'Signed In User';
        }

        if (testerNavbarProfileName) {
            testerNavbarProfileName.textContent = authUser.name || '';
        }

        if (testerNavbarProfileDashboardLink && authUser.dashboard_url) {
            testerNavbarProfileDashboardLink.href = authUser.dashboard_url;
        }

        if (testerNavbarDashboardLink && authUser.dashboard_url) {
            testerNavbarDashboardLink.href = authUser.dashboard_url;
        }

        if (testerNavbarProfileSettingsLink) {
            if (authUser.settings_url) {
                testerNavbarProfileSettingsLink.href = authUser.settings_url;
                testerNavbarProfileSettingsLink.classList.remove('d-none');
            } else {
                testerNavbarProfileSettingsLink.classList.add('d-none');
            }
        }

        if (testerNavbarLogoutForm && authUser.logout_url) {
            const logoutMethod = (authUser.logout_method || 'POST').toUpperCase();
            testerNavbarLogoutForm.action = authUser.logout_url;
            testerNavbarLogoutForm.method = logoutMethod === 'GET' ? 'GET' : 'POST';
            testerNavbarLogoutForm.setAttribute('method', logoutMethod === 'GET' ? 'GET' : 'POST');

            if (testerNavbarLogoutToken) {
                testerNavbarLogoutToken.disabled = logoutMethod === 'GET';
            }
        }

        if (testerNavbarProfileLogoutLink && authUser.logout_url) {
            testerNavbarProfileLogoutLink.href = authUser.logout_url;
            testerNavbarProfileLogoutLink.dataset.logoutMethod = (authUser.logout_method || 'POST').toUpperCase();
        }
    }

    function applyAuthenticatedUiState(authUser = null) {
        if (toolOnlyMode && testerAccessCopy && authenticatedAccessCopy) {
            testerAccessCopy.textContent = authenticatedAccessCopy;
        }

        updateAuthenticatedProfile(authUser);

        if (testerNavbarLoginLink) {
            testerNavbarLoginLink.classList.add('d-none');
        }

        if (testerNavbarRegisterLink) {
            testerNavbarRegisterLink.classList.add('d-none');
        }

        if (testerNavbarDashboardLink) {
            testerNavbarDashboardLink.classList.remove('d-none');
        }

        if (testerNavbarProfileMenu) {
            testerNavbarProfileMenu.classList.remove('d-none');
        }

        if (testerSignedInBadge) {
            testerSignedInBadge.classList.toggle('d-none', Boolean(testerNavbarProfileMenu));
        }
    }

    function applyGuestUiState() {
        if (toolOnlyMode && testerAccessCopy && guestAccessCopy) {
            testerAccessCopy.textContent = guestAccessCopy;
        }

        if (testerNavbarLoginLink) {
            testerNavbarLoginLink.classList.remove('d-none');
        }

        if (testerNavbarRegisterLink) {
            testerNavbarRegisterLink.classList.remove('d-none');
        }

        if (testerNavbarDashboardLink) {
            testerNavbarDashboardLink.classList.add('d-none');
        }

        if (testerNavbarProfileMenu) {
            testerNavbarProfileMenu.classList.add('d-none');
        }

        if (testerSignedInBadge) {
            testerSignedInBadge.classList.add('d-none');
        }
    }

    function showLoginRequiredState(data = {}) {
        requiresMainDomainLogin = true;
        updateAuthLinks(data.auth_urls || {});
        applyGuestUiState();

        if (loginRequiredMessage) {
            loginRequiredMessage.textContent = data.message
                || 'Please sign in or create an account on the main site to use the TradingView Strategy Tester.';
        }

        if (loginRequiredNotice) {
            loginRequiredNotice.classList.remove('d-none');
        }

        if (toolUsageInfo) {
            toolUsageInfo.innerHTML = '';
        }

        toggleFormAvailability(false);
    }

    function hideLoginRequiredState(isAuthenticated = false, authUser = null) {
        requiresMainDomainLogin = false;

        if (isAuthenticated && shouldReloadAuthenticatedSharedSessionView()) {
            window.location.reload();
            return;
        }

        if (loginRequiredNotice) {
            loginRequiredNotice.classList.add('d-none');
        }

        if (isAuthenticated) {
            applyAuthenticatedUiState(authUser);
            clearAuthenticatedStateReloadMarker();
        } else {
            applyGuestUiState();
        }

        toggleFormAvailability(true);
    }

    function toggleFormAvailability(isEnabled) {
        if (fileInput) {
            fileInput.disabled = !isEnabled;
        }

        if (fileSelectBtn) {
            fileSelectBtn.disabled = !isEnabled;
        }

        if (orderSizeInput) {
            orderSizeInput.disabled = !isEnabled;
        }

        if (leverageInput) {
            leverageInput.disabled = !isEnabled;
        }

        uploadBtn.disabled = !isEnabled;

        if (recalculateBtn) {
            recalculateBtn.disabled = !isEnabled || !hasAnalyzedData;
        }
    }

    /**
     * Initialize hide no trading days toggle
     */
    function initializeNoTradingDaysToggle() {
        const checkbox = document.getElementById('hideNoTradingDays');
        if (checkbox) {
            checkbox.addEventListener('change', (e) => {
                const hideNoActivity = e.target.checked;
                const rows = document.querySelectorAll('.peak-drawdown-row');
                
                rows.forEach(row => {
                    const hasActivity = row.getAttribute('data-has-activity') === 'true';
                    if (hideNoActivity && !hasActivity) {
                        row.style.display = 'none';
                    } else {
                        row.style.display = '';
                    }
                });
            });
            
            // Trigger initial state (checked by default)
            checkbox.dispatchEvent(new Event('change'));
        }
    }

    /**
     * Initialize hide no trades monthly toggle
     */
    function initializeNoTradesMonthlyToggle() {
        const monthlyCheckbox = document.getElementById('hideNoTradesMonthly');
        if (monthlyCheckbox) {
            monthlyCheckbox.addEventListener('change', (e) => {
                const hideNoTrades = e.target.checked;
                const rows = document.querySelectorAll('.monthly-row');
                
                rows.forEach(row => {
                    const hasTrades = row.getAttribute('data-has-trades') === 'true';
                    if (hideNoTrades && !hasTrades) {
                        row.style.display = 'none';
                    } else {
                        row.style.display = '';
                    }
                });
            });
            
            // Trigger initial state
            monthlyCheckbox.dispatchEvent(new Event('change'));
        }
    }

    /**
     * Initialize hide no trades yearly toggle
     */
    function initializeNoTradesYearlyToggle() {
        const yearlyCheckbox = document.getElementById('hideNoTradesYearly');
        if (yearlyCheckbox) {
            yearlyCheckbox.addEventListener('change', (e) => {
                const hideNoTrades = e.target.checked;
                const rows = document.querySelectorAll('.yearly-row');

                rows.forEach(row => {
                    const hasTrades = row.getAttribute('data-has-trades') === 'true';
                    if (hideNoTrades && !hasTrades) {
                        row.style.display = 'none';
                    } else {
                        row.style.display = '';
                    }
                });
            });

            // Trigger initial state
            yearlyCheckbox.dispatchEvent(new Event('change'));
        }
    }

    /**
     * Initialize table load more functionality
     */
    function initializeTableLoadMore() {
        console.log('[TradingView Analyzer] Initializing TableLoadMore...');

        if (typeof window.initializePerformanceTableLoaders === 'function') {
            window.initializePerformanceTableLoaders();
            return;
        }

        let attempts = 0;
        const maxAttempts = 20;
        const interval = setInterval(() => {
            attempts++;

            if (typeof window.initializePerformanceTableLoaders === 'function') {
                window.initializePerformanceTableLoaders();
                clearInterval(interval);
                return;
            }

            if (attempts >= maxAttempts) {
                clearInterval(interval);
                console.warn('[TradingView Analyzer] initializePerformanceTableLoaders is not available');
            }
        }, 50);
    }
});
