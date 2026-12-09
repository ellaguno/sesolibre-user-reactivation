<?php
/**
 * Uninstall SesoLibre User Reactivation: remove settings, queue, schedules and user meta.
 *
 * @package SesoLibre_User_Reactivation
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'user_reactivation_settings' );
delete_option( 'user_reactivation_queue' );
delete_transient( 'user_reactivation_queue_lock' );
wp_clear_scheduled_hook( 'user_reactivation_cron' );
wp_clear_scheduled_hook( 'user_reactivation_process_queue' );

delete_metadata( 'user', 0, 'user_reactivation_unsubscribed', '', true );
delete_metadata( 'user', 0, 'user_reactivation_last_sent', '', true );
