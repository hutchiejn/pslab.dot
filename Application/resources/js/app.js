// App Bundle Entry Point
// This bundle is loaded on all pages (public and authenticated)

// Import jQuery globally
import $ from 'jquery';
window.$ = window.jQuery = $;

// Import Bootstrap (depends on jQuery)
import 'bootstrap';

// Import app bundle JavaScript files
import '../../../assets/extra/js/theme.js';
import '../../../assets/extra/js/extra.js';
import '../../../assets/landing/js/landing.js';
import '../../../assets/landing/js/analyzer.js';
import '../../../assets/landing/js/username-check.js';
import '../../../assets/extra/js/tool-usage-handler.js';
import '../../../assets/extra/js/fingerprint-tracker.js';
import '../../../assets/extra/js/sales-notification-popup.js';
import '../../../assets/extra/js/bot-ui.js';
import '../../../assets/extra/js/extensions.js';
import '../../../assets/extra/js/processing-submit.js';
import '../../../assets/extra/js/ajax-submit.js';
import '../../../assets/extra/js/modal-reset.js';

