<?php
/**
 * Maneja la configuración y la interfaz de administración del plugin
 */
class User_Reactivation_Settings {
    private static $instance = null;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('wp_ajax_send_test_reactivation_email', array($this, 'handle_test_email'));
        add_action('wp_ajax_send_reactivation_emails_manual', array($this, 'handle_manual_send'));
        add_action('wp_ajax_check_cron_status', array($this, 'handle_cron_check'));
    }

    public function add_admin_menu() {
        add_options_page(
            esc_html__('User Reactivation Settings', 'recover-users'),
            esc_html__('User Reactivation', 'recover-users'),
            'manage_options',
            'user-reactivation',
            array($this, 'render_settings_page')
        );
    }

    public function register_settings() {
        register_setting(
            'user_reactivation_options',
            'user_reactivation_settings',
            array($this, 'sanitize_settings')
        );

        // Email Settings Section
        add_settings_section(
            'user_reactivation_email',
            esc_html__('Email Settings', 'recover-users'),
            null,
            'user-reactivation'
        );

        // User Selection Section
        add_settings_section(
            'user_reactivation_users',
            esc_html__('User Selection', 'recover-users'),
            null,
            'user-reactivation'
        );

        // Email Sender Section
        add_settings_section(
            'user_reactivation_sender',
            esc_html__('Email Sender Settings', 'recover-users'),
            null,
            'user-reactivation'
        );

        $this->add_settings_fields();
    }
    
    public function user_posts_number_callback() {
        $options = get_option('user_reactivation_settings');
        $number = isset($options['user_posts_number']) ? absint($options['user_posts_number']) : 5;
        ?>
        <input type="number" 
               id="user_posts_number"
               name="user_reactivation_settings[user_posts_number]" 
               value="<?php echo esc_attr($number); ?>"
               min="0"
               max="20"
               class="small-text">
        <p class="description">
            <?php esc_html_e('Number of user\'s posts to include in the email (0-20).', 'recover-users'); ?>
        </p>
        <?php
    }
    
    public function recent_posts_number_callback() {
        $options = get_option('user_reactivation_settings');
        $number = isset($options['recent_posts_number']) ? absint($options['recent_posts_number']) : 5;
        ?>
        <input type="number" 
               id="recent_posts_number"
               name="user_reactivation_settings[recent_posts_number]" 
               value="<?php echo esc_attr($number); ?>"
               min="0"
               max="20"
               class="small-text">
        <p class="description">
            <?php esc_html_e('Number of recent blog posts to include in the email (0-20).', 'recover-users'); ?>
        </p>
        <?php
    }
        
    private function add_settings_fields() {
        // Email Settings fields
        // En la sección de configuración de email
        add_settings_field(
            'user_posts_number',
            esc_html__('Number of User Posts', 'recover-users'),
            array($this, 'user_posts_number_callback'),
            'user-reactivation',
            'user_reactivation_email'
        );
    
        add_settings_field(
            'recent_posts_number',
            esc_html__('Number of Blog Posts', 'recover-users'),
            array($this, 'recent_posts_number_callback'),
            'user-reactivation',
            'user_reactivation_email'
        );
        add_settings_field(
            'auto_send',
            esc_html__('Automatic Sending', 'recover-users'),
            array($this, 'auto_send_callback'),
            'user-reactivation',
            'user_reactivation_email'
        );

        add_settings_field(
            'inactivity_days',
            esc_html__('Inactivity Period (days)', 'recover-users'),
            array($this, 'inactivity_callback'),
            'user-reactivation',
            'user_reactivation_email'
        );

        add_settings_field(
            'email_message',
            esc_html__('Custom Message', 'recover-users'),
            array($this, 'message_callback'),
            'user-reactivation',
            'user_reactivation_email'
        );

        // User Selection fields
        add_settings_field(
            'user_roles',
            esc_html__('User Roles to Include', 'recover-users'),
            array($this, 'roles_callback'),
            'user-reactivation',
            'user_reactivation_users'
        );

        add_settings_field(
            'only_authors',
            esc_html__('Only Users with Posts', 'recover-users'),
            array($this, 'authors_callback'),
            'user-reactivation',
            'user_reactivation_users'
        );

        // Sender Settings fields
        add_settings_field(
            'sender_name',
            esc_html__('Sender Name', 'recover-users'),
            array($this, 'sender_name_callback'),
            'user-reactivation',
            'user_reactivation_sender'
        );

        add_settings_field(
            'sender_email',
            esc_html__('Sender Email', 'recover-users'),
            array($this, 'sender_email_callback'),
            'user-reactivation',
            'user_reactivation_sender'
        );
    }

     public function sanitize_settings($input) {
        $sanitized = array();
        
        // Configuración de los campos esperados y sus valores por defecto
        $fields = array(
            'auto_send' => 0,
            'inactivity_days' => 30,
            'only_authors' => 0,
            'user_posts_number' => 5,
            'recent_posts_number' => 5,
            'email_message' => '',
            'sender_name' => '',
            'sender_email' => '',
            'user_roles' => array()
        );
    
        // Debug para ver qué llega
        user_reactivation_log('Datos recibidos para sanitizar: ' . print_r($input, true));
        
        // Sanitizar cada campo
        foreach ($fields as $field => $default) {
            switch ($field) {
                case 'auto_send':
                case 'only_authors':
                    $sanitized[$field] = isset($input[$field]) ? 1 : 0;
                    break;
                    
                case 'inactivity_days':
                    $sanitized[$field] = isset($input[$field]) ? absint($input[$field]) : $default;
                    break;
                    
                case 'user_posts_number':
                case 'recent_posts_number':
                    $value = isset($input[$field]) ? absint($input[$field]) : $default;
                    $sanitized[$field] = min(20, max(0, $value)); // Limitar entre 0 y 20
                    break;
                    
                case 'email_message':
                    $sanitized[$field] = isset($input[$field]) ? wp_kses_post($input[$field]) : $default;
                    break;
                    
                case 'sender_name':
                    $sanitized[$field] = isset($input[$field]) ? sanitize_text_field($input[$field]) : $default;
                    break;
                    
                case 'sender_email':
                    $sanitized[$field] = isset($input[$field]) ? sanitize_email($input[$field]) : $default;
                    break;
                    
                case 'user_roles':
                    $sanitized[$field] = array();
                    if (isset($input[$field]) && is_array($input[$field])) {
                        $available_roles = array_keys(wp_roles()->roles);
                        foreach ($input[$field] as $role) {
                            if (in_array($role, $available_roles)) {
                                $sanitized[$field][] = $role;
                            }
                        }
                    }
                    break;
            }
        }
    
        // Debug para ver qué se va a guardar
        user_reactivation_log('Datos sanitizados: ' . print_r($sanitized, true));
    
        return $sanitized;
    }
        
    // Callbacks de campos
    public function auto_send_callback() {
        $options = get_option('user_reactivation_settings');
        $auto_send = isset($options['auto_send']) ? $options['auto_send'] : 0;
        ?>
        <input type="checkbox" 
               name="user_reactivation_settings[auto_send]" 
               value="1" 
               <?php checked(1, $auto_send); ?>>
        <p class="description"><?php esc_html_e('Enable automatic weekly emails', 'recover-users'); ?></p>
        <?php
    }

    public function inactivity_callback() {
        $options = get_option('user_reactivation_settings');
        $days = isset($options['inactivity_days']) ? $options['inactivity_days'] : 30;
        ?>
        <input type="number" 
               name="user_reactivation_settings[inactivity_days]" 
               value="<?php echo esc_attr($days); ?>" 
               min="1">
        <p class="description"><?php esc_html_e('Number of days without posts to consider a user inactive', 'recover-users'); ?></p>
        <?php
    }


    public function message_callback() {
        $options = get_option('user_reactivation_settings');
        $message = isset($options['email_message']) ? $options['email_message'] : 
            esc_html__('We hope you are doing well. We noticed it\'s been a while since you last wrote on our blog. We\'d love to have your contributions again!', 'recover-users');
        
        // Configurar el editor
        $settings = array(
            'textarea_name' => 'user_reactivation_settings[email_message]',
            'textarea_rows' => 10,
            'media_buttons' => true,
            'teeny' => true,
            'quicktags' => true
        );
        
        // Renderizar el editor
        wp_editor($message, 'email_message', $settings);
        
        ?>
        <p class="description">
            <?php esc_html_e('Customize the message sent to inactive users. You can use {display_name} to include the user\'s name.', 'recover-users'); ?>
        </p>
        <?php
    }

    public function roles_callback() {
        $options = get_option('user_reactivation_settings');
        $selected_roles = isset($options['user_roles']) ? $options['user_roles'] : array('author', 'contributor');
        
        foreach (wp_roles()->roles as $role => $details) {
            $name = translate_user_role($details['name']);
            ?>
            <label>
                <input type="checkbox" 
                       name="user_reactivation_settings[user_roles][]" 
                       value="<?php echo esc_attr($role); ?>"
                       <?php checked(in_array($role, $selected_roles)); ?>>
                <?php echo esc_html($name); ?>
            </label><br>
            <?php
        }
    }

    public function authors_callback() {
        $options = get_option('user_reactivation_settings');
        $only_authors = isset($options['only_authors']) ? $options['only_authors'] : 1;
        ?>
        <input type="checkbox" 
               name="user_reactivation_settings[only_authors]" 
               value="1" 
               <?php checked(1, $only_authors); ?>>
        <p class="description">
            <?php esc_html_e('Only send emails to users who have published at least one post', 'recover-users'); ?>
        </p>
        <?php
    }

    public function sender_name_callback() {
        $options = get_option('user_reactivation_settings');
        $sender_name = isset($options['sender_name']) ? $options['sender_name'] : get_bloginfo('name');
        ?>
        <input type="text" 
               name="user_reactivation_settings[sender_name]" 
               value="<?php echo esc_attr($sender_name); ?>"
               class="regular-text">
        <p class="description">
            <?php esc_html_e('Name that will appear as the sender of the reactivation emails', 'recover-users'); ?>
        </p>
        <?php
    }

    public function sender_email_callback() {
        $options = get_option('user_reactivation_settings');
        $sender_email = isset($options['sender_email']) ? $options['sender_email'] : get_bloginfo('admin_email');
        ?>
        <input type="email" 
               name="user_reactivation_settings[sender_email]" 
               value="<?php echo esc_attr($sender_email); ?>"
               class="regular-text">
        <p class="description">
            <?php esc_html_e('Email address that will be used as the sender of the reactivation emails', 'recover-users'); ?>
        </p>
        <?php
    }

    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            
            <form method="post" action="options.php">
                <?php
                settings_fields('user_reactivation_options');
                do_settings_sections('user-reactivation');
                submit_button();
                ?>
            </form>

            <hr>

            <div class="test-email-section">
                <h2><?php esc_html_e('Test Email', 'recover-users'); ?></h2>
                <p><?php esc_html_e('Send a test email to check your settings.', 'recover-users'); ?></p>
                <button type="button" id="send-test-email" class="button button-secondary">
                    <?php esc_html_e('Send Test Email', 'recover-users'); ?>
                </button>
                <span class="spinner"></span>
                <div id="test-result"></div>
            </div>

            <hr>

            <div class="manual-send-section">
                <h2><?php esc_html_e('Manual Email Send', 'recover-users'); ?></h2>
                <p><?php esc_html_e('Click the button below to manually send reactivation emails to inactive users.', 'recover-users'); ?></p>
                <button type="button" id="send-manual-emails" class="button button-primary">
                    <?php esc_html_e('Send Emails Now', 'recover-users'); ?>
                </button>
                <span class="spinner"></span>
                <div id="manual-result"></div>
            </div>

            <hr>

            <div class="cron-info-section">
                <h2><?php esc_html_e('Automatic Email Status', 'recover-users'); ?></h2>
                <?php
                $next_run = wp_next_scheduled('user_reactivation_cron');
                $options = get_option('user_reactivation_settings');
                $auto_send = isset($options['auto_send']) ? $options['auto_send'] : 0;
                ?>
                <p>
                    <strong><?php esc_html_e('Automatic sending:', 'recover-users'); ?></strong>
                    <?php echo $auto_send ? esc_html__('Enabled', 'recover-users') : esc_html__('Disabled', 'recover-users'); ?>
                </p>
                <p>
                    <strong><?php esc_html_e('Next scheduled run:', 'recover-users'); ?></strong>
                    <?php error_log('Próxima ejecución: ' . gmdate('Y-m-d H:i:s', wp_next_scheduled('user_reactivation_cron'))); ?>
                </p>
                <button type="button" id="check-cron-status" class="button button-secondary">
                    <?php esc_html_e('Check Cron Status', 'recover-users'); ?>
                </button>
                <span class="spinner"></span>
                <div id="cron-status-result"></div>
            </div>
        </div>
        <?php
    }

    // AJAX Handlers
    public function handle_test_email() {
        check_ajax_referer('user_reactivation_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permission denied');
            return;
        }

        $sent = User_Reactivation_Email_Sender::send_test_email();

        if ($sent) {
            wp_send_json_success(esc_html__('Test email sent successfully!', 'recover-users'));
        } else {
            wp_send_json_error(esc_html__('Failed to send test email.', 'recover-users'));
        }
    }

    public function handle_manual_send() {
        check_ajax_referer('user_reactivation_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permission denied');
            return;
        }

        $result = User_Reactivation_Email_Sender::send_manual_emails();
        wp_send_json_success($result);
    }

    public function handle_cron_check() {
        check_ajax_referer('user_reactivation_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permission denied');
            return;
        }

        $next_run = wp_next_scheduled('user_reactivation_cron');
        $options = get_option('user_reactivation_settings');
        $auto_send = isset($options['auto_send']) ? $options['auto_send'] : 0;

        wp_send_json_success(array(
            'auto_send' => $auto_send,
            'next_run' => $next_run ? gmdate('Y-m-d H:i:s', $next_run) : 'Not scheduled',
            'message' => sprintf(
                'Automatic sending is %s. Next run scheduled for: %s',
                $auto_send ? 'enabled' : 'disabled',
                $next_run ? gmdate('Y-m-d H:i:s', $next_run) : 'Not scheduled'
            )
        ));
    }
}

// Inicializar
User_Reactivation_Settings::get_instance();