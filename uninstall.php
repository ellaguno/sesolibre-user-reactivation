<?php
// Si no es WordPress, salir
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Eliminar opciones del plugin
delete_option('user_reactivation_settings');

// Eliminar tarea programada si existe
wp_clear_scheduled_hook('user_reactivation_cron');

// Limpiar transients si existieran
delete_transient('user_reactivation_cache');
delete_transient('recover-users_translations');

// Opcionalmente, eliminar meta datos de usuarios si los hubiera
global $wpdb;
$wpdb->query("DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE 'user_reactivation_%'");

// Eliminar cualquier post/option transitorio que pudiera haber quedado
$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_user_reactivation_%'");
$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_user_reactivation_%'");