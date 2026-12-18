/**
 * Browser Fingerprint Tracker
 * 
 * Uses FingerprintJS (open source) to generate unique browser fingerprints
 * that persist across:
 * - IP address changes
 * - VPN usage
 * - Incognito/private mode
 * - Browser data clearing
 * 
 * @see https://github.com/fingerprintjs/fingerprintjs
 */

class FingerprintTracker {
    constructor() {
        this.fingerprint = null;
        this.fpPromise = null;
        this.initialized = false;
    }

    /**
     * Initialize FingerprintJS library
     */
    async init() {
        if (this.initialized) {
            return this.fingerprint;
        }

        try {
            // Load FingerprintJS from CDN
            const FingerprintJS = await this.loadFingerprintJS();
            
            // Initialize the agent
            const fp = await FingerprintJS.load();
            
            // Get the visitor identifier
            const result = await fp.get();
            
            this.fingerprint = {
                visitorId: result.visitorId,
                confidence: result.confidence?.score || 1,
                components: this.extractComponents(result.components),
                timestamp: Date.now()
            };
            
            this.initialized = true;
            
            // Store in sessionStorage for quick access
            sessionStorage.setItem('browser_fingerprint', JSON.stringify(this.fingerprint));
            
            return this.fingerprint;
        } catch (error) {
            console.error('Fingerprint initialization failed:', error);
            // Fallback to basic fingerprint
            return this.generateFallbackFingerprint();
        }
    }

    /**
     * Load FingerprintJS library dynamically
     */
    async loadFingerprintJS() {
        // Check if already loaded
        if (window.FingerprintJS) {
            return window.FingerprintJS;
        }

        // Load from CDN using script tag (UMD version)
        return new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = 'https://cdn.jsdelivr.net/npm/@fingerprintjs/fingerprintjs@4/dist/fp.min.js';
            script.async = true;
            script.onload = () => {
                if (window.FingerprintJS) {
                    resolve(window.FingerprintJS);
                } else {
                    reject(new Error('FingerprintJS not loaded'));
                }
            };
            script.onerror = () => {
                console.warn('CDN load failed, using fallback method');
                reject(new Error('Failed to load FingerprintJS'));
            };
            document.head.appendChild(script);
        });
    }

    /**
     * Extract relevant components for storage
     */
    extractComponents(components) {
        const relevant = {};
        const keys = [
            'userAgent', 'language', 'colorDepth', 'deviceMemory',
            'hardwareConcurrency', 'screenResolution', 'timezone',
            'platform', 'vendor', 'touchSupport'
        ];

        for (const key of keys) {
            if (components[key]) {
                relevant[key] = components[key].value;
            }
        }

        return relevant;
    }

    /**
     * Generate fallback fingerprint if FingerprintJS fails
     */
    generateFallbackFingerprint() {
        const canvas = document.createElement('canvas');
        const ctx = canvas.getContext('2d');
        ctx.textBaseline = 'top';
        ctx.font = '14px Arial';
        ctx.fillText('Browser Fingerprint', 2, 2);
        
        const canvasData = canvas.toDataURL();
        
        const components = {
            userAgent: navigator.userAgent,
            language: navigator.language,
            colorDepth: screen.colorDepth,
            screenResolution: `${screen.width}x${screen.height}`,
            timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
            platform: navigator.platform,
            canvasHash: this.hashCode(canvasData)
        };

        const fingerprint = this.hashCode(JSON.stringify(components));

        return {
            visitorId: fingerprint,
            confidence: 0.7,
            components: components,
            timestamp: Date.now(),
            fallback: true
        };
    }

    /**
     * Simple hash function for fallback
     */
    hashCode(str) {
        let hash = 0;
        for (let i = 0; i < str.length; i++) {
            const char = str.charCodeAt(i);
            hash = ((hash << 5) - hash) + char;
            hash = hash & hash;
        }
        return Math.abs(hash).toString(36);
    }

    /**
     * Get cached fingerprint or generate new one
     */
    async getFingerprint() {
        // Try to get from session storage first
        const cached = sessionStorage.getItem('browser_fingerprint');
        if (cached) {
            try {
                const parsed = JSON.parse(cached);
                // Check if cache is less than 1 hour old
                if (Date.now() - parsed.timestamp < 3600000) {
                    this.fingerprint = parsed;
                    this.initialized = true;
                    return parsed;
                }
            } catch (e) {
                // Invalid cache, regenerate
            }
        }

        return await this.init();
    }

    /**
     * Get fingerprint hash for API requests
     */
    async getHash() {
        const fp = await this.getFingerprint();
        return fp.visitorId;
    }

    /**
     * Attach fingerprint to AJAX requests
     */
    async attachToRequest(config = {}) {
        const hash = await this.getHash();
        const fp = await this.getFingerprint();

        return {
            ...config,
            headers: {
                ...config.headers,
                'X-Fingerprint': hash
            },
            data: {
                ...config.data,
                fingerprint_data: fp.components
            }
        };
    }
}

// Create global instance
window.fingerprintTracker = new FingerprintTracker();

// Auto-initialize on page load
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        window.fingerprintTracker.init().catch(console.error);
    });
} else {
    window.fingerprintTracker.init().catch(console.error);
}

// Helper function for easy integration
window.withFingerprint = async function(ajaxConfig) {
    return await window.fingerprintTracker.attachToRequest(ajaxConfig);
};
