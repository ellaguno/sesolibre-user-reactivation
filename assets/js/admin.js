jQuery(document).ready(function($) {
    function notice($target, type, text) {
        $target.empty().append($('<div>', { 'class': 'notice notice-' + type }).append($('<p>').text(text)));
    }

    // Test email button
    $('#send-test-email').on('click', function() {
        var $button = $(this);
        var $spinner = $button.next('.spinner');
        var $result = $('#test-result');

        $button.prop('disabled', true);
        $spinner.css('visibility', 'visible');

        $.ajax({
            url: userReactivation.ajaxurl,
            type: 'POST',
            data: {
                action: 'user_reactivation_test_email',
                nonce: userReactivation.nonce
            },
            success: function(response) {
                        if (response.success) {
                    notice($result, 'success', response.data);
                } else {
                    notice($result, 'error', response.data || userReactivation.error);
                }
            },
            error: function(jqXHR, textStatus, errorThrown) {
                notice($result, 'error', userReactivation.error);
            },
            complete: function() {
                $button.prop('disabled', false);
                $spinner.css('visibility', 'hidden');
            }
        });
    });

    // Manual send button
    $('#send-manual-emails').on('click', function() {
        if (!confirm(userReactivation.confirmMessage)) {
            return;
        }

        var $button = $(this);
        var $spinner = $button.next('.spinner');
        var $result = $('#manual-result');

        $button.prop('disabled', true);
        $spinner.css('visibility', 'visible');

        $.ajax({
            url: userReactivation.ajaxurl,
            type: 'POST',
            data: {
                action: 'user_reactivation_manual_send',
                nonce: userReactivation.nonce
            },
            success: function(response) {
                if (response.success) {
                    notice($result, 'success', response.data.message);
                } else {
                    notice($result, 'error', response.data || userReactivation.error);
                }
            },
            error: function(jqXHR, textStatus, errorThrown) {
                notice($result, 'error', userReactivation.error);
            },
            complete: function() {
                $button.prop('disabled', false);
                $spinner.css('visibility', 'hidden');
            }
        });
    });
});