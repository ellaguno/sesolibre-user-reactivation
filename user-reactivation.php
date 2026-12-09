<?php
/**
 * Plugin Name: User Reactivation Email
 * Plugin URI: https://sesolibre.com/user-reactivation
 * Description: Sends personalized emails to inactive users with their previous posts and latest blog updates
 * Version: 1.2.5
 * Author: Eduardo Llaguno
 * Author URI: https://sesolibre.com
 * Text Domain: recover-users
 * Domain Path: /languages
 * License: GPL v2 or later
 */

if (!defined('WPINC')) {
    die;
}

// Definiciones básicas
define('USER_REACTIVATION_VERSION', '1.2.0');
define('USER_REACTIVATION_PATH', plugin_dir_path(__FILE__));

// Cargar traducciones
function user_reactivation_load_textdomain() {
    load_plugin_textdomain(
        'recover-users',
        false,
        dirname(plugin_basename(__FILE__)) . '/languages/'
    );
}
add_action('plugins_loaded', 'user_reactivation_load_textdomain');


/**
 * Función de logging que solo escribe cuando WP_DEBUG está activo
 */
function user_reactivation_log($message) {
    if (defined('WP_DEBUG') && WP_DEBUG) {
        error_log('[User Reactivation] ' . $message);
    }
}

// Luego reemplazar todos los error_log por user_reactivation_log:
user_reactivation_log('Activando User Reactivation Plugin...');

// Cargar clases principales
require_once USER_REACTIVATION_PATH . 'includes/class-settings.php';
require_once USER_REACTIVATION_PATH . 'includes/class-user-manager.php';
require_once USER_REACTIVATION_PATH . 'includes/class-email-sender.php';

// Enqueue admin scripts
function user_reactivation_admin_scripts($hook) {
    if ('settings_page_user-reactivation' !== $hook) {
        return;
    }

    wp_enqueue_style(
        'user-reactivation-admin',
        plugins_url('assets/css/admin.css', __FILE__),
        array(),
        USER_REACTIVATION_VERSION
    );

    wp_enqueue_script(
        'user-reactivation-admin',
        plugins_url('assets/js/admin.js', __FILE__),
        array('jquery'),
        USER_REACTIVATION_VERSION,
        true
    );
    
    wp_localize_script(
        'user-reactivation-admin',
        'userReactivation',
        array(
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('user_reactivation_nonce'),
            'confirmMessage' => esc_js(__('Are you sure you want to send reactivation emails now?', 'recover-users')),
            'testEmailSending' => esc_js(__('Sending test email...', 'recover-users')),
            'testEmailSuccess' => esc_js(__('Test email sent successfully!', 'recover-users')),
            'testEmailError' => esc_js(__('Error sending test email. Please try again.', 'recover-users')),
            'error' => esc_js(__('An error occurred. Please try again.', 'recover-users'))
        )
    );
}
add_action('admin_enqueue_scripts', 'user_reactivation_admin_scripts');

// Registrar acciones AJAX
add_action('wp_ajax_user_reactivation_test_email', array('User_Reactivation_Email_Sender', 'send_test_email'));
add_action('wp_ajax_user_reactivation_manual_send', array('User_Reactivation_Email_Sender', 'send_manual_emails'));

// Activación del plugin
register_activation_hook(__FILE__, 'user_reactivation_activation');
function user_reactivation_activation() {
    error_log('Activando User Reactivation Plugin...');
    
    // Limpiar cualquier cron existente
    wp_clear_scheduled_hook('user_reactivation_cron');
    
     $default_settings = array(
        'auto_send' => 0,
        'inactivity_days' => 30,
        'only_authors' => 1,
        'user_roles' => array('author', 'contributor'),
        'email_message' => esc_html__('We hope you are doing well. We noticed it\'s been a while since you last wrote on our blog. We\'d love to have your contributions again!', 'recover-users'),
        'sender_name' => get_bloginfo('name'),
        'sender_email' => get_bloginfo('admin_email'),
        'user_posts_number' => 5,
        'recent_posts_number' => 5
    );
    
    $existing_settings = get_option('user_reactivation_settings');
    if ($existing_settings) {
        $default_settings = wp_parse_args($existing_settings, $default_settings);
        error_log('Configuración existente encontrada y mezclada');
    }
    
    update_option('user_reactivation_settings', $default_settings);
    error_log('Configuración guardada');
    
    // Programar cron si está activado el envío automático
    if ($default_settings['auto_send']) {
        $next_week = strtotime('+1 week');
        wp_schedule_event($next_week, 'weekly', 'user_reactivation_cron');
        error_log('Cron programado para ejecutarse semanalmente');
        error_log('Próxima ejecución: ' . gmdate('Y-m-d H:i:s', wp_next_scheduled('user_reactivation_cron')));
    } else {
        error_log('Envío automático desactivado - no se programó el cron');
    }
}

// Desactivación del plugin
register_deactivation_hook(__FILE__, 'user_reactivation_deactivation');
function user_reactivation_deactivation() {
    // Limpiar cron al desactivar
    $timestamp = wp_next_scheduled('user_reactivation_cron');
    if ($timestamp) {
        wp_unschedule_event($timestamp, 'user_reactivation_cron');
        error_log('Cron de User Reactivation desprogramado');
    }
    wp_clear_scheduled_hook('user_reactivation_cron');
}

// Manejar la ejecución del cron
add_action('user_reactivation_cron', array('User_Reactivation_Email_Sender', 'execute_cron'));

// Función para verificar el estado del cron
function user_reactivation_check_cron_status() {
    if (!current_user_can('manage_options')) {
        return;
    }

    $next_run = wp_next_scheduled('user_reactivation_cron');
    $options = get_option('user_reactivation_settings');
    $auto_send = isset($options['auto_send']) ? $options['auto_send'] : 0;

    error_log('Estado del cron de User Reactivation:');
    error_log('Envío automático activado: ' . ($auto_send ? 'Sí' : 'No'));
    error_log('Próxima ejecución programada: ' . ($next_run ? gmdate('Y-m-d H:i:s', $next_run) : 'No programado'));

    // Reprogramar si es necesario
    if ($auto_send && !$next_run) {
        $next_week = strtotime('+1 week');
        wp_schedule_event($next_week, 'weekly', 'user_reactivation_cron');
        error_log('Cron reprogramado para: ' . gmdate('Y-m-d H:i:s', wp_next_scheduled('user_reactivation_cron')));
    }
}

// Verificar estado del cron al cargar la página de administración
add_action('admin_init', 'user_reactivation_check_cron_status');

// Reajustar cron cuando se guardan las opciones
add_action('update_option_user_reactivation_settings', function($old_value, $value) {
    $old_auto_send = isset($old_value['auto_send']) ? $old_value['auto_send'] : 0;
    $new_auto_send = isset($value['auto_send']) ? $value['auto_send'] : 0;
    
    // Si cambió el estado del envío automático
    if ($old_auto_send !== $new_auto_send) {
        // Limpiar cron existente
        wp_clear_scheduled_hook('user_reactivation_cron');
        
        // Si se activó el envío automático, programar nuevo cron
        if ($new_auto_send) {
            $next_week = strtotime('+1 week');
            wp_schedule_event($next_week, 'weekly', 'user_reactivation_cron');
            error_log('Cron reprogramado después de cambiar configuración');
        }
    }
}, 10, 2);