<?php
/**
 * Maneja toda la lógica de envío de correos
 */
 

 
class User_Reactivation_Email_Sender {
    /**
     * Envía un correo de prueba al usuario actual
     */
    public static function send_test_email() {
        if (!check_ajax_referer('user_reactivation_nonce', 'nonce', false)) {
            wp_send_json_error('Invalid nonce');
            return;
        }
    
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permission denied');
            return;
        }
    
        $current_user = wp_get_current_user();
        $message = self::get_email_content($current_user);
        
        $sent = self::send_email(
            $current_user->user_email,
            __('We miss you on our blog!', 'recover-users'),
            $message
        );
    
        if ($sent) {
            wp_send_json_success(__('Test email sent successfully!', 'recover-users'));
        } else {
            wp_send_json_error(__('Failed to send test email.', 'recover-users'));
        }
    }

    /**
     * Envía correos a todos los usuarios inactivos
     */
    public static function send_manual_emails() {
        if (!check_ajax_referer('user_reactivation_nonce', 'nonce', false)) {
            wp_send_json_error('Invalid nonce');
            return;
        }
    
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permission denied');
            return;
        }
    
        $inactive_users = User_Reactivation_User_Manager::get_inactive_users();
        $total_users = count($inactive_users);
    
        if ($total_users === 0) {
            wp_send_json_success(array(
                'message' => __('No inactive users found matching your criteria.', 'recover-users')
            ));
            return;
        }
    
        $emails_sent = 0;
        
        foreach ($inactive_users as $user) {
            $message = self::get_email_content($user);
            
            $sent = self::send_email(
                $user->user_email,
                __('We miss you on our blog!', 'recover-users'),
                $message
            );
    
            if ($sent) {
                $emails_sent++;
            }
    
            // Pequeña pausa entre envíos
            usleep(250000);
        }
    
        wp_send_json_success(array(
            'message' => sprintf(
                /* translators: %1$d is the number of emails sent, %2$d is the total number of users */
                __('Successfully sent %1$d reactivation emails out of %2$d inactive users.', 'recover-users'),
                $emails_sent,
                $total_users
            )
        ));
    }

    /**
     * Ejecuta el envío automático programado
     */
    public static function execute_cron() {
        try {
            // Verificar si ya se está ejecutando
            if (get_transient('user_reactivation_cron_running')) {
                return;
            }
            
            // Marcar como en ejecución
            set_transient('user_reactivation_cron_running', true, 15 * MINUTE_IN_SECONDS);
            
            $options = get_option('user_reactivation_settings');
            if (!isset($options['auto_send']) || !$options['auto_send']) {
                delete_transient('user_reactivation_cron_running');
                return;
            }

            self::send_manual_emails();
            
            delete_transient('user_reactivation_cron_running');

        } catch (Exception $e) {
            error_log('Error in cron execution: ' . $e->getMessage());
            delete_transient('user_reactivation_cron_running');
        }
    }

    /**
     * Genera el contenido del correo
     */
    private static function get_email_content($user) {
        $options = get_option('user_reactivation_settings');
        
        // Estructura base del email con diseño responsivo
        $message = '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <style>
                /* Estilos base */
                body { margin: 0; padding: 0; }
                .email-container { width: 100%; max-width: 100%; margin: 0 auto; background-color: #f8f9fa; }
                .content-wrapper { width: 90%; max-width: 800px; margin: 0 auto; padding: 20px; }
                
                /* Grid system */
                .post-grid { display: inline-block; width: 100%; margin: 20px 0; }
                .post-column { display: inline-block; vertical-align: top; width: 100%; padding: 10px; box-sizing: border-box; }
                
                /* Media queries para columnas */
                @media screen and (min-width: 480px) {
                    .post-column { width: 50%; }
                }
                @media screen and (min-width: 600px) {
                    .post-column { width: 33.333%; }
                }
                
                /* Estilos para posts */
                .post-card {
                    background: #ffffff;
                    border: 1px solid #dee2e6;
                    border-radius: 8px;
                    padding: 15px;
                    margin-bottom: 15px;
                    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
                }
                .post-title {
                    margin: 0 0 10px 0;
                    color: #0073aa;
                    text-decoration: none;
                    font-weight: bold;
                }
                .post-excerpt {
                    margin: 10px 0;
                    color: #333;
                    font-size: 14px;
                    line-height: 1.5;
                }
                img { max-width: 100%; height: auto; }
            </style>
        </head>
        <body>
            <div class="email-container">
                <div class="content-wrapper">';
    
        // Mensaje de bienvenida
        $message .= '<h2>' . sprintf(esc_html__('Hi %s,', 'recover-users'), esc_html($user->display_name)) . '</h2>';
        
        // Mensaje personalizado
        $email_message = isset($options['email_message']) ? $options['email_message'] : 
            esc_html__('We hope you are doing well. We noticed it\'s been a while since you last wrote on our blog. We\'d love to have your contributions again!', 'recover-users');
        $email_message = str_replace('{display_name}', esc_html($user->display_name), $email_message);
        $message .= wpautop($email_message); // Procesar párrafos automáticamente
    
        // Posts del usuario
        $user_posts_number = isset($options['user_posts_number']) ? absint($options['user_posts_number']) : 5;
        if ($user_posts_number > 0) {
            $user_posts = get_posts(array(
                'author' => $user->ID,
                'posts_per_page' => $user_posts_number,
                'post_status' => 'publish'
            ));
    
            if (!empty($user_posts)) {
                $message .= '<h2>' . esc_html__('Your latest posts:', 'recover-users') . '</h2>';
                $message .= '<div class="post-grid">';
                foreach ($user_posts as $post) {
                    $message .= self::get_post_preview($post, true);
                }
                $message .= '</div>';
            }
        }
    
        // Posts recientes del blog
        $recent_posts_number = isset($options['recent_posts_number']) ? absint($options['recent_posts_number']) : 5;
        if ($recent_posts_number > 0) {
            $recent_posts = get_posts(array(
                'posts_per_page' => $recent_posts_number,
                'post_status' => 'publish',
                'author__not_in' => array($user->ID)
            ));
    
            if (!empty($recent_posts)) {
                $message .= '<h2>' . esc_html__('Latest blog posts:', 'recover-users') . '</h2>';
                $message .= '<div class="post-grid">';
                foreach ($recent_posts as $post) {
                    $message .= self::get_post_preview($post, true);
                }
                $message .= '</div>';
            }
        }
    
        // Pie del email
        $message .= '
                <hr style="margin: 30px 0; border: 0; border-top: 1px solid #dee2e6;">
                <p>' . esc_html__('We hope to see you back soon!', 'recover-users') . '</p>
                </div>
            </div>
        </body>
        </html>';
    
        return $message;
    }

    /**
     * Genera la vista previa de un post
     */
    private static function get_post_preview($post, $use_columns = false) {
        $preview = $use_columns ? '<div class="post-column">' : '';
        $preview .= '<div class="post-card">';
        
        if (has_post_thumbnail($post->ID)) {
            $preview .= get_the_post_thumbnail($post->ID, 'medium', array('style' => 'width: 100%; height: auto; margin-bottom: 10px;'));
        }
    
        $preview .= '<h3 class="post-title"><a href="' . esc_url(get_permalink($post->ID)) . 
                   '" style="color: #0073aa; text-decoration: none;">' . esc_html(get_the_title($post)) . '</a></h3>';
    
        $excerpt = has_excerpt($post->ID) ? get_the_excerpt($post) : wp_trim_words(get_the_content(null, false, $post), 20);
        $preview .= '<p class="post-excerpt">' . wp_kses_post($excerpt) . '</p>';
    
        $preview .= '</div>';
        $preview .= $use_columns ? '</div>' : '';
        
        return $preview;
    }

    /**
     * Envía un correo con la configuración correcta
     */
    private static function send_email($to, $subject, $message) {
        try {
            // Configurar remitente
            add_action('phpmailer_init', array(__CLASS__, 'setup_sender'));
            
            $headers = array('Content-Type: text/html; charset=UTF-8');
            
            $sent = wp_mail($to, $subject, $message, $headers);
            
            // Limpiar configuración
            remove_action('phpmailer_init', array(__CLASS__, 'setup_sender'));
            
            return $sent;

        } catch (Exception $e) {
            error_log('Error sending email: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Configura el remitente en PHPMailer
     */
    public static function setup_sender($phpmailer) {
        $options = get_option('user_reactivation_settings');
        
        if (!empty($options['sender_email'])) {
            $phpmailer->From = $options['sender_email'];
            $phpmailer->FromName = $options['sender_name'];
        }
    }
}