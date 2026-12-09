<?php
/**
 * Selects inactive users and stores each user's email preferences.
 *
 * @package SesoLibre_User_Reactivation
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class User_Reactivation_User_Manager {

	const META_UNSUBSCRIBED = 'user_reactivation_unsubscribed';
	const META_LAST_SENT    = 'user_reactivation_last_sent';

	/**
	 * IDs of users who should receive a reactivation email now.
	 *
	 * A user qualifies when they have a valid email, belong to one of the
	 * selected roles, have not unsubscribed, have not been emailed within the
	 * re-send interval, and have not published anything within the inactivity
	 * period.
	 *
	 * @return int[]
	 */
	public static function get_inactive_user_ids() {
		$settings = user_reactivation_get_settings();
		$now      = time();

		$args = array(
			'fields'     => array( 'ID', 'user_email' ),
			'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Runs only in the background queue or on an admin request.
				array(
					'key'     => self::META_UNSUBSCRIBED,
					'compare' => 'NOT EXISTS',
				),
			),
		);
		if ( ! empty( $settings['user_roles'] ) ) {
			$args['role__in'] = (array) $settings['user_roles'];
		}
		if ( ! empty( $settings['only_authors'] ) ) {
			$args['has_published_posts'] = true;
		}

		$inactive_since = $now - absint( $settings['inactivity_days'] ) * DAY_IN_SECONDS;
		$resend_after   = $now - absint( $settings['resend_days'] ) * DAY_IN_SECONDS;
		$ids            = array();

		foreach ( get_users( $args ) as $user ) {
			if ( empty( $user->user_email ) || ! is_email( $user->user_email ) ) {
				continue;
			}

			$last_sent = (int) get_user_meta( $user->ID, self::META_LAST_SENT, true );
			if ( $last_sent && $last_sent > $resend_after ) {
				continue;
			}

			$last_post = self::get_last_post_time( $user->ID );
			if ( null === $last_post ) {
				// No published posts: only eligible when "only authors" is off.
				if ( empty( $settings['only_authors'] ) ) {
					$ids[] = (int) $user->ID;
				}
				continue;
			}
			if ( $last_post < $inactive_since ) {
				$ids[] = (int) $user->ID;
			}
		}

		return $ids;
	}

	/**
	 * Unix time of the user's latest published post, or null.
	 *
	 * @param int $user_id User ID.
	 * @return int|null
	 */
	private static function get_last_post_time( $user_id ) {
		$posts = get_posts(
			array(
				'author'                 => $user_id,
				'post_type'              => 'post',
				'post_status'            => 'publish',
				'posts_per_page'         => 1,
				'orderby'                => 'date',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		return empty( $posts ) ? null : (int) get_post_time( 'U', true, $posts[0] );
	}

	/**
	 * Whether the user opted out of reactivation emails.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function is_unsubscribed( $user_id ) {
		return (bool) get_user_meta( $user_id, self::META_UNSUBSCRIBED, true );
	}

	/**
	 * Opt-out checkbox on the user profile screen.
	 *
	 * @param WP_User $user User being edited.
	 */
	public static function render_profile_field( $user ) {
		?>
		<h2><?php esc_html_e( 'Reactivation emails', 'sesolibre-user-reactivation' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Reminder emails', 'sesolibre-user-reactivation' ); ?></th>
				<td>
					<?php wp_nonce_field( 'user_reactivation_profile_' . $user->ID, 'user_reactivation_profile_nonce' ); ?>
					<label>
						<input type="checkbox" name="user_reactivation_unsubscribed" value="1" <?php checked( self::is_unsubscribed( $user->ID ) ); ?>>
						<?php esc_html_e( 'Do not send me emails inviting me to write again', 'sesolibre-user-reactivation' ); ?>
					</label>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Save the opt-out checkbox.
	 *
	 * @param int $user_id User ID.
	 */
	public static function save_profile_field( $user_id ) {
		if ( ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}
		if ( ! isset( $_POST['user_reactivation_profile_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['user_reactivation_profile_nonce'] ) ), 'user_reactivation_profile_' . $user_id ) ) {
			return;
		}

		if ( isset( $_POST['user_reactivation_unsubscribed'] ) ) {
			update_user_meta( $user_id, self::META_UNSUBSCRIBED, time() );
		} else {
			delete_user_meta( $user_id, self::META_UNSUBSCRIBED );
		}
	}
}
