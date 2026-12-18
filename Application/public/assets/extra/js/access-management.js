/**
 * Access Management JavaScript
 * Handles TradingView username script access viewing
 */

$(document).ready(function() {
    function buildActionLink(url, buttonClass, iconClass, label, rel = 'noopener noreferrer') {
        return '<a href="' + url + '" class="btn btn-sm ' + buttonClass + ' ldp-btn-gradient compact-action-btn" target="_blank" rel="' + rel + '" title="' + label + '" aria-label="' + label + '">' +
            '<i class="' + iconClass + ' me-1" aria-hidden="true"></i>' +
            '<span>' + label + '</span>' +
            '</a>';
    }

    // View Access button click handler
    $('.view-access-btn').on('click', function() {
        const usernameId = $(this).data('username-id');
        const username = $(this).data('username');
        
        // Show the script access section
        $('#script-access-section').slideDown();
        $('#selected-username').text(username);
        
        // Show loading state
        $('#script-access-loading').show();
        $('#script-access-content').hide();
        $('#script-access-empty').hide();
        
        // Scroll to the section
        $('html, body').animate({
            scrollTop: $('#script-access-section').offset().top - 100
        }, 500);
        
        // Get the route URL from data attribute
        const routeUrl = $('.view-access-btn').first().data('route-url');
        
        // Fetch script access data
        $.ajax({
            url: routeUrl,
            method: 'GET',
            data: { username_id: usernameId },
            success: function(response) {
                $('#script-access-loading').hide();
                
                if (response.scripts && response.scripts.length > 0) {
                    let tbody = $('#script-access-tbody');
                    tbody.empty();
                    
                    // Get translation strings from data attributes
                    const translations = {
                        granted: $('.view-access-btn').first().data('lang-granted') || 'Granted',
                        pending: $('.view-access-btn').first().data('lang-pending') || 'Pending',
                        declined: $('.view-access-btn').first().data('lang-declined') || 'Declined',
                        removed: $('.view-access-btn').first().data('lang-removed') || 'Removed',
                        viewDetails: $('.view-access-btn').first().data('lang-view-details') || 'View Details',
                        viewStrategy: 'View Strategy',
                        viewIndicator: 'View Indicator',
                        viewChart: 'View Chart'
                    };
                    
                    response.scripts.forEach(function(script) {
                        console.log('Script:', script.name, 'Status:', script.status, 'TV URL:', script.tradingview_script_url, 'Chart URL:', script.chart_url);
                        
                        let statusBadge = '';
                        if (script.status === 'granted') {
                            statusBadge = '<span class="badge bg-success">' + translations.granted + '</span>';
                        } else if (script.status === 'pending') {
                            statusBadge = '<span class="badge bg-warning">' + translations.pending + '</span>';
                        } else if (script.status === 'declined') {
                            statusBadge = '<span class="badge bg-danger">' + translations.declined + '</span>';
                        } else if (script.status === 'removed') {
                            statusBadge = '<span class="badge bg-secondary">' + translations.removed + '</span>';
                        }
                        
                        let typeBadge = '<span class="badge ' + script.type_badge_class + '">' + script.type_label + '</span>';
                        
                        // Build action buttons
                        let actionButtons = '<div class="compact-action-group justify-content-center">';
                        
                        // TradingView Script URL button (show if URL exists, regardless of status)
                        if (script.tradingview_script_url) {
                            console.log('Adding TradingView Script button for:', script.name);
                            // Determine button label based on script type
                            const scriptLabel = script.type_label.toLowerCase() === 'strategy' ? translations.viewStrategy : translations.viewIndicator;
                            actionButtons += buildActionLink(script.tradingview_script_url, 'btn-success', 'fas fa-code', scriptLabel);
                        }
                        
                        // Chart URL button (show if URL exists, regardless of status)
                        if (script.chart_url) {
                            console.log('Adding Chart button for:', script.name);
                            actionButtons += buildActionLink(script.chart_url, 'btn-info', 'fas fa-chart-line', translations.viewChart);
                        }
                        
                        // View Details button (always show, rightmost position)
                        actionButtons += buildActionLink(script.view_url, 'btn-primary', 'fas fa-eye', translations.viewDetails, 'noopener');
                        
                        actionButtons += '</div>';
                        
                        let row = '<tr>' +
                            '<td>' + script.name + '</td>' +
                            '<td>' + typeBadge + '</td>' +
                            '<td>' + statusBadge + '</td>' +
                            '<td class="text-center">' + actionButtons + '</td>' +
                            '</tr>';
                        
                        tbody.append(row);
                    });
                    
                    $('#script-access-content').show();
                } else {
                    $('#script-access-empty').show();
                }
            },
            error: function(xhr) {
                $('#script-access-loading').hide();
                const errorMsg = $('.view-access-btn').first().data('lang-error') || 'Failed to load script access data';
                if (typeof toastr !== 'undefined') {
                    toastr.error(errorMsg);
                } else {
                    alert(errorMsg);
                }
            }
        });
    });
    
    // Close button handler
    $('#close-script-access').on('click', function() {
        $('#script-access-section').slideUp();
    });
});
