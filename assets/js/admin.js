jQuery(document).ready(function($) {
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
                console.log('Test email response:', response);
                if (response.success) {
                    $result.html('<div class="notice notice-success"><p>' + response.data + '</p></div>');
                } else {
                    $result.html('<div class="notice notice-error"><p>' + (response.data || userReactivation.error) + '</p></div>');
                }
            },
            error: function(jqXHR, textStatus, errorThrown) {
                console.error('Ajax error:', jqXHR);
                $result.html('<div class="notice notice-error"><p>' + userReactivation.error + '</p></div>');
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
                console.log('Manual send response:', response);
                if (response.success) {
                    $result.html('<div class="notice notice-success"><p>' + response.data.message + '</p></div>');
                } else {
                    $result.html('<div class="notice notice-error"><p>' + (response.data || userReactivation.error) + '</p></div>');
                }
            },
            error: function(jqXHR, textStatus, errorThrown) {
                console.error('Ajax error:', jqXHR);
                $result.html('<div class="notice notice-error"><p>' + userReactivation.error + '</p></div>');
            },
            complete: function() {
                $button.prop('disabled', false);
                $spinner.css('visibility', 'hidden');
            }
        });
    });
});