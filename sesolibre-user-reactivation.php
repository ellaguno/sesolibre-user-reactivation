<?php
/**
 * Plugin Name: SesoLibre User Reactivation
 * Plugin URI: https://sesolibre.com/user-reactivation
 * Description: Sends personalized emails to inactive authors with their previous posts and the latest blog updates, with one-click unsubscribe.
 * Version: 1.3.0
 * Requires at least: 5.3
 * Requires PHP: 7.0
 * Author: Eduardo Llaguno
 * Author URI: https://sesolibre.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: sesolibre-user-reactivation
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'USER_REACTIVATION_VERSION', '1.3.0' );
define( 'USER_REACTIVATION_PATH', plugin_dir_path( __FILE__ ) );

/**
 * Load the bundled translations.
 */
function user_reactivation_load_textdomain() {
	// Loads the Spanish translation bundled in /languages; WordPress only
	// auto-loads language packs installed from translate.wordpress.org.
	// phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound
	load_plugin_textdomain( 'sesolibre-user-reactivation', false, dirname( plugin_basename( __FILE__ ) ) . '/languages/' );
}
add_action( 'plugins_loaded', 'user_reactivation_load_textdomain' );

/**
 * Debug logging, only when WP_DEBUG is enabled.
 *
 * @param string $message Message.
 */
function user_reactivation_log( $message ) {
	if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug-only logging.
		error_log( '[SesoLibre User Reactivation] ' . $message );
	}
}

/**
 * Settings with defaults applied.
 *
 * @return array
 */
function user_reactivation_get_settings() {
	$defaults = array(
		'auto_send'           => 0,
		'inactivity_days'     => 30,
		'resend_days'         => 30,
		'only_authors'        => 1,
		'user_roles'          => array( 'author', 'contributor' ),
		'email_message'       => '',
		'sender_name'         => get_bloginfo( 'name' ),
		'sender_email'        => get_bloginfo( 'admin_email' ),
		'user_posts_number'   => 5,
		'recent_posts_number' => 5,
	);
	$options  = get_option( 'user_reactivation_settings' );
	return is_array( $options ) ? array_merge( $defaults, $options ) : $defaults;
}

require_once USER_REACTIVATION_PATH . 'includes/class-settings.php';
require_once USER_REACTIVATION_PATH . 'includes/class-user-manager.php';
require_once USER_REACTIVATION_PATH . 'includes/class-email-sender.php';

/**
 * Admin assets for the settings page.
 *
 * @param string $hook Current admin page.
 */
function user_reactivation_admin_scripts( $hook ) {
	if ( 'settings_page_user-reactivation' !== $hook ) {
		return;
	}

	wp_enqueue_style( 'user-reactivation-admin', plugins_url( 'assets/css/admin.css', __FILE__ ), array(), USER_REACTIVATION_VERSION );
	wp_enqueue_script( 'user-reactivation-admin', plugins_url( 'assets/js/admin.js', __FILE__ ), array( 'jquery' ), USER_REACTIVATION_VERSION, true );

	wp_localize_script(
		'user-reactivation-admin',
		'userReactivation',
		array(
			'ajaxurl'        => admin_url( 'admin-ajax.php' ),
			'nonce'          => wp_create_nonce( 'user_reactivation_nonce' ),
			'confirmMessage' => __( 'Send reactivation emails to all matching inactive users now?', 'sesolibre-user-reactivation' ),
			'error'          => __( 'An error occurred. Please try again.', 'sesolibre-user-reactivation' ),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'user_reactivation_admin_scripts' );

// AJAX (admins only; nonce and capability are checked in the handlers).
add_action( 'wp_ajax_user_reactivation_test_email', array( 'User_Reactivation_Email_Sender', 'ajax_test_email' ) );
add_action( 'wp_ajax_user_reactivation_manual_send', array( 'User_Reactivation_Email_Sender', 'ajax_manual_send' ) );

// Background sending.
add_action( 'user_reactivation_cron', array( 'User_Reactivation_Email_Sender', 'run_scheduled_send' ) );
add_action( User_Reactivation_Email_Sender::QUEUE_HOOK, array( 'User_Reactivation_Email_Sender', 'process_queue' ) );

// Unsubscribe link and profile preference.
add_action( 'init', array( 'User_Reactivation_Email_Sender', 'maybe_handle_unsubscribe' ) );
add_action( 'show_user_profile', array( 'User_Reactivation_User_Manager', 'render_profile_field' ) );
add_action( 'edit_user_profile', array( 'User_Reactivation_User_Manager', 'render_profile_field' ) );
add_action( 'personal_options_update', array( 'User_Reactivation_User_Manager', 'save_profile_field' ) );
add_action( 'edit_user_profile_update', array( 'User_Reactivation_User_Manager', 'save_profile_field' ) );

/**
 * Schedule or clear the weekly event to match the "auto_send" setting.
 *
 * @param bool $enabled Whether automatic sending is enabled.
 */
function user_reactivation_sync_cron( $enabled ) {
	$next = wp_next_scheduled( 'user_reactivation_cron' );
	if ( $enabled && ! $next ) {
		wp_schedule_event( time() + WEEK_IN_SECONDS, 'weekly', 'user_reactivation_cron' );
	} elseif ( ! $enabled && $next ) {
		wp_clear_scheduled_hook( 'user_reactivation_cron' );
	}
}

/**
 * Activation: store defaults (keeping existing settings) and sync the schedule.
 */
function user_reactivation_activation() {
	$settings = user_reactivation_get_settings();
	update_option( 'user_reactivation_settings', $settings );
	user_reactivation_sync_cron( ! empty( $settings['auto_send'] ) );
}
register_activation_hook( __FILE__, 'user_reactivation_activation' );

/**
 * Deactivation: stop all scheduled sending.
 */
function user_reactivation_deactivation() {
	wp_clear_scheduled_hook( 'user_reactivation_cron' );
	wp_clear_scheduled_hook( User_Reactivation_Email_Sender::QUEUE_HOOK );
}
register_deactivation_hook( __FILE__, 'user_reactivation_deactivation' );

// Keep the schedule in sync when the settings are saved.
add_action(
	'update_option_user_reactivation_settings',
	function ( $old_value, $value ) {
		user_reactivation_sync_cron( ! empty( $value['auto_send'] ) );
	},
	10,
	2
);
