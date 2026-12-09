<?php
/**
 * Maneja la lógica relacionada con la obtención y filtrado de usuarios inactivos
 */
class User_Reactivation_User_Manager {
    /**
     * Obtiene la lista de usuarios inactivos según los criterios configurados
     */
    public static function get_inactive_users() {
        try {
            $options = get_option('user_reactivation_settings');
            $inactivity_days = isset($options['inactivity_days']) ? $options['inactivity_days'] : 30;
            $only_authors = isset($options['only_authors']) ? $options['only_authors'] : 1;
            $selected_roles = isset($options['user_roles']) ? $options['user_roles'] : array('author', 'contributor');
            
            // Argumentos para la consulta de usuarios
            $args = array(
                'fields' => array('ID', 'user_email', 'display_name')
            );
            
            if (!empty($selected_roles)) {
                $args['role__in'] = $selected_roles;
            }
            
            if ($only_authors) {
                $args['has_published_posts'] = true;
            }
            
            $users = get_users($args);
            $inactive_users = array();
            
            foreach ($users as $user) {
                // Verificar que el usuario tenga email válido
                if (empty($user->user_email) || !is_email($user->user_email)) {
                    continue;
                }

                // Verificar inactividad
                if (self::is_user_inactive($user, $inactivity_days, $only_authors)) {
                    $inactive_users[] = $user;
                }
            }
            
            return $inactive_users;

        } catch (Exception $e) {
            error_log('Error getting inactive users: ' . $e->getMessage());
            return array();
        }
    }

    /**
     * Verifica si un usuario está inactivo según los criterios
     */
    private static function is_user_inactive($user, $inactivity_days, $only_authors) {
        $last_post = get_posts(array(
            'author' => $user->ID,
            'posts_per_page' => 1,
            'orderby' => 'post_date',
            'order' => 'DESC'
        ));
        
        // Si no tiene posts y no requerimos solo autores, es inactivo
        if (empty($last_post)) {
            return !$only_authors;
        }
        
        // Si tiene posts, verificar la fecha del último
        $last_post_date = strtotime($last_post[0]->post_date);
        return ((time() - $last_post_date) / DAY_IN_SECONDS > $inactivity_days);
    }

    /**
     * Obtiene el último post de un usuario
     */
    public static function get_user_last_post($user_id) {
        $last_post = get_posts(array(
            'author' => $user_id,
            'posts_per_page' => 1,
            'orderby' => 'post_date',
            'order' => 'DESC'
        ));

        return !empty($last_post) ? $last_post[0] : null;
    }

    /**
     * Obtiene los últimos posts de un usuario
     */
    public static function get_user_recent_posts($user_id, $count = 5) {
        return get_posts(array(
            'author' => $user_id,
            'posts_per_page' => $count,
            'orderby' => 'post_date',
            'order' => 'DESC'
        ));
    }

    /**
     * Obtiene los posts recientes del blog excluyendo al usuario
     */
    public static function get_blog_recent_posts($user_id, $count = 5) {
        return get_posts(array(
            'posts_per_page' => $count,
            'orderby' => 'post_date',
            'order' => 'DESC',
            'author__not_in' => array($user_id)
        ));
    }

    /**
     * Verifica si un usuario existe y es válido
     */
    public static function is_valid_user($user) {
        return (
            !empty($user) && 
            is_object($user) && 
            !empty($user->ID) && 
            !empty($user->user_email) && 
            is_email($user->user_email)
        );
    }

    /**
     * Obtiene estadísticas de usuarios inactivos
     */
    public static function get_inactive_users_stats() {
        $inactive_users = self::get_inactive_users();
        $total = count($inactive_users);
        $with_posts = 0;
        $without_posts = 0;

        foreach ($inactive_users as $user) {
            if (count_user_posts($user->ID) > 0) {
                $with_posts++;
            } else {
                $without_posts++;
            }
        }

        return array(
            'total' => $total,
            'with_posts' => $with_posts,
            'without_posts' => $without_posts,
            'users' => $inactive_users
        );
    }
}