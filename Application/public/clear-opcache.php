<?php
/**
 * OPcache Clear Script
 * Access this file via browser to clear OPcache
 * Delete this file after use for security
 */

if (function_exists('opcache_reset')) {
    opcache_reset();
    echo "OPcache has been cleared successfully!";
} else {
    echo "OPcache is not enabled on this server.";
}
