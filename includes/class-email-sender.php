<?php
/**
 * Builds and sends the reactivation emails.
 *
 * Sending runs in the background: a send (manual or weekly) stores the list of
 * recipients in a queue, and a WP-Cron event processes it in small batches so
 * large sites never hit a request timeout.
 *
 * @package SesoLibre_User_Reactivation
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class User_Reactivation_Email_Sender {

	const QUEUE_OPTION = 'user_reactivation_queue';
	const QUEUE_HOOK   = 'user_reactivation_process_queue';
	const LOCK         = 'user_reactivation_queue_lock';
	const BATCH_SIZE   = 20;

	/*
	 * ------------------------------------------------------------------
	 * AJAX handlers (settings page)
	 * ------------------------------------------------------------------
	 */

	/**
	 * Send a test email to the current administrator.
	 */
	public static function ajax_test_email() {
		check_ajax_referer( 'user_reactivation_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied.', 'sesolibre-user-reactivation' ), 403 );
		}

		$user = wp_get_current_user();
		if ( self::send_to_user( $user, false ) ) {
			wp_send_json_success( __( 'Test email sent successfully!', 'sesolibre-user-reactivation' ) );
		}
		wp_send_json_error( __( 'Failed to send test email.', 'sesolibre-user-reactivation' ) );
	}

	/**
	 * Queue emails for every matching inactive user.
	 */
	public static function ajax_manual_send() {
		check_ajax_referer( 'user_reactivation_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied.', 'sesolibre-user-reactivation' ), 403 );
		}

		$queued = self::start_send();
		if ( 0 === $queued ) {
			wp_send_json_success( array( 'message' => __( 'No inactive users found matching your criteria.', 'sesolibre-user-reactivation' ) ) );
		}

		wp_send_json_success(
			array(
				'message' => sprintf(
					/* translators: %d: number of users queued to receive the email. */
					_n(
						'%d email queued. It will be sent in the background over the next few minutes.',
						'%d emails queued. They will be sent in the background over the next few minutes.',
						$queued,
						'sesolibre-user-reactivation'
					),
					$queued
				),
			)
		);
	}

	/*
	 * ------------------------------------------------------------------
	 * Queue
	 * ------------------------------------------------------------------
	 */

	/**
	 * Weekly WP-Cron callback.
	 */
	public static function run_scheduled_send() {
		$settings = user_reactivation_get_settings();
		if ( empty( $settings['auto_send'] ) ) {
			return;
		}
		$queued = self::start_send();
		user_reactivation_log( sprintf( 'Weekly run queued %d emails.', $queued ) );
	}

	/**
	 * Add all matching inactive users to the queue and start processing it.
	 *
	 * @return int Number of users added.
	 */
	public static function start_send() {
		$queue = self::get_queue();
		$new   = array_diff( User_Reactivation_User_Manager::get_inactive_user_ids(), $queue );

		if ( empty( $new ) ) {
			return 0;
		}

		update_option( self::QUEUE_OPTION, array_values( array_merge( $queue, $new ) ), false );
		if ( ! wp_next_scheduled( self::QUEUE_HOOK ) ) {
			wp_schedule_single_event( time(), self::QUEUE_HOOK );
		}
		return count( $new );
	}

	/**
	 * Send one batch from the queue and schedule the next one.
	 */
	public static function process_queue() {
		if ( get_transient( self::LOCK ) ) {
			return;
		}
		set_transient( self::LOCK, 1, 5 * MINUTE_IN_SECONDS );

		$queue = self::get_queue();
		$batch = array_splice( $queue, 0, self::BATCH_SIZE );
		update_option( self::QUEUE_OPTION, $queue, false );

		$sent = 0;
		foreach ( $batch as $user_id ) {
			$user = get_userdata( $user_id );
			if ( ! $user || User_Reactivation_User_Manager::is_unsubscribed( $user_id ) ) {
				continue;
			}
			if ( self::send_to_user( $user, true ) ) {
				update_user_meta( $user_id, User_Reactivation_User_Manager::META_LAST_SENT, time() );
				++$sent;
			}
		}
		user_reactivation_log( sprintf( 'Batch sent %1$d of %2$d emails, %3$d left in queue.', $sent, count( $batch ), count( $queue ) ) );

		delete_transient( self::LOCK );

		if ( ! empty( $queue ) && ! wp_next_scheduled( self::QUEUE_HOOK ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::QUEUE_HOOK );
		}
	}

	/**
	 * Pending user IDs.
	 *
	 * @return int[]
	 */
	public static function get_queue() {
		$queue = get_option( self::QUEUE_OPTION, array() );
		return is_array( $queue ) ? array_map( 'absint', $queue ) : array();
	}

	/*
	 * ------------------------------------------------------------------
	 * Unsubscribe
	 * ------------------------------------------------------------------
	 */

	/**
	 * Signed one-click unsubscribe URL for a user.
	 *
	 * @param WP_User $user User.
	 * @return string
	 */
	public static function get_unsubscribe_url( $user ) {
		return add_query_arg(
			array(
				'user_reactivation_unsubscribe' => $user->ID,
				'token'                         => self::unsubscribe_token( $user ),
			),
			home_url( '/' )
		);
	}

	/**
	 * Token tied to the user ID, email and the site's secret salt.
	 *
	 * @param WP_User $user User.
	 * @return string
	 */
	private static function unsubscribe_token( $user ) {
		return hash_hmac( 'sha256', $user->ID . '|' . strtolower( $user->user_email ), wp_salt( 'auth' ) );
	}

	/**
	 * Handle a click on the unsubscribe link (signed with an HMAC token, so no
	 * login or nonce is needed: the link works from any mail client).
	 */
	public static function maybe_handle_unsubscribe() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Authenticated by the HMAC token below.
		if ( ! isset( $_GET['user_reactivation_unsubscribe'], $_GET['token'] ) ) {
			return;
		}
		$user_id = absint( $_GET['user_reactivation_unsubscribe'] );
		$token   = sanitize_text_field( wp_unslash( $_GET['token'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$user = $user_id ? get_userdata( $user_id ) : false;
		if ( ! $user || ! hash_equals( self::unsubscribe_token( $user ), $token ) ) {
			wp_die(
				esc_html__( 'This unsubscribe link is not valid.', 'sesolibre-user-reactivation' ),
				esc_html__( 'Unsubscribe', 'sesolibre-user-reactivation' ),
				array( 'response' => 400 )
			);
			return;
		}

		update_user_meta( $user_id, User_Reactivation_User_Manager::META_UNSUBSCRIBED, time() );

		wp_die(
			esc_html__( 'You have been unsubscribed and will not receive more reactivation emails from this site.', 'sesolibre-user-reactivation' ),
			esc_html__( 'Unsubscribed', 'sesolibre-user-reactivation' ),
			array( 'response' => 200 )
		);
	}

	/*
	 * ------------------------------------------------------------------
	 * Email
	 * ------------------------------------------------------------------
	 */

	/**
	 * Build and send the email to one user.
	 *
	 * @param WP_User $user          Recipient.
	 * @param bool    $with_unsubscribe Include the List-Unsubscribe header.
	 * @return bool
	 */
	private static function send_to_user( $user, $with_unsubscribe ) {
		$unsubscribe = self::get_unsubscribe_url( $user );
		$headers     = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( $with_unsubscribe ) {
			$headers[] = 'List-Unsubscribe: <' . esc_url_raw( $unsubscribe ) . '>';
		}

		add_filter( 'wp_mail_from', array( __CLASS__, 'filter_from' ) );
		add_filter( 'wp_mail_from_name', array( __CLASS__, 'filter_from_name' ) );

		$sent = wp_mail(
			$user->user_email,
			__( 'We miss you on our blog!', 'sesolibre-user-reactivation' ),
			self::get_email_content( $user, $unsubscribe ),
			$headers
		);

		remove_filter( 'wp_mail_from', array( __CLASS__, 'filter_from' ) );
		remove_filter( 'wp_mail_from_name', array( __CLASS__, 'filter_from_name' ) );

		if ( ! $sent ) {
			user_reactivation_log( 'wp_mail failed for user ' . $user->ID );
		}
		return (bool) $sent;
	}

	/**
	 * Sender address from the settings.
	 *
	 * @param string $from Default address.
	 * @return string
	 */
	public static function filter_from( $from ) {
		$settings = user_reactivation_get_settings();
		return is_email( $settings['sender_email'] ) ? $settings['sender_email'] : $from;
	}

	/**
	 * Sender name from the settings.
	 *
	 * @param string $name Default name.
	 * @return string
	 */
	public static function filter_from_name( $name ) {
		$settings = user_reactivation_get_settings();
		return '' !== trim( $settings['sender_name'] ) ? $settings['sender_name'] : $name;
	}

	/**
	 * Default message used when none is configured.
	 *
	 * @return string
	 */
	public static function default_message() {
		return __( 'We hope you are doing well. We noticed it\'s been a while since you last wrote on our blog. We\'d love to have your contributions again!', 'sesolibre-user-reactivation' );
	}

	/**
	 * Email HTML.
	 *
	 * @param WP_User $user        Recipient.
	 * @param string  $unsubscribe Unsubscribe URL.
	 * @return string
	 */
	private static function get_email_content( $user, $unsubscribe ) {
		$settings = user_reactivation_get_settings();

		$message  = '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>';
		$message .= 'body{margin:0;padding:0;font-family:Arial,Helvetica,sans-serif;}';
		$message .= '.email-container{width:100%;background-color:#f8f9fa;}';
		$message .= '.content-wrapper{width:90%;max-width:800px;margin:0 auto;padding:20px;}';
		$message .= '.post-grid{display:inline-block;width:100%;margin:20px 0;}';
		$message .= '.post-column{display:inline-block;vertical-align:top;width:100%;padding:10px;box-sizing:border-box;}';
		$message .= '@media screen and (min-width:480px){.post-column{width:50%;}}';
		$message .= '@media screen and (min-width:600px){.post-column{width:33.333%;}}';
		$message .= '.post-card{background:#fff;border:1px solid #dee2e6;border-radius:8px;padding:15px;margin-bottom:15px;}';
		$message .= '.post-title{margin:0 0 10px 0;font-weight:bold;}';
		$message .= '.post-excerpt{margin:10px 0;color:#333;font-size:14px;line-height:1.5;}';
		$message .= 'img{max-width:100%;height:auto;}';
		$message .= '.footer{color:#6c757d;font-size:12px;}';
		$message .= '</style></head><body><div class="email-container"><div class="content-wrapper">';

		$message .= '<h2>' . esc_html(
			sprintf(
				/* translators: %s: the recipient's display name. */
				__( 'Hi %s,', 'sesolibre-user-reactivation' ),
				$user->display_name
			)
		) . '</h2>';

		$body     = '' !== trim( wp_strip_all_tags( $settings['email_message'] ) ) ? $settings['email_message'] : self::default_message();
		$body     = str_replace( '{display_name}', esc_html( $user->display_name ), $body );
		$message .= wpautop( wp_kses_post( $body ) );

		$user_posts_number = absint( $settings['user_posts_number'] );
		if ( $user_posts_number > 0 ) {
			$posts = get_posts(
				array(
					'author'         => $user->ID,
					'posts_per_page' => $user_posts_number,
					'post_status'    => 'publish',
				)
			);
			if ( ! empty( $posts ) ) {
				$message .= '<h2>' . esc_html__( 'Your latest posts:', 'sesolibre-user-reactivation' ) . '</h2><div class="post-grid">';
				foreach ( $posts as $post ) {
					$message .= self::get_post_preview( $post );
				}
				$message .= '</div>';
			}
		}

		$recent_posts_number = absint( $settings['recent_posts_number'] );
		if ( $recent_posts_number > 0 ) {
			$posts = get_posts(
				array(
					'posts_per_page' => $recent_posts_number,
					'post_status'    => 'publish',
					'author__not_in' => array( $user->ID ),
				)
			);
			if ( ! empty( $posts ) ) {
				$message .= '<h2>' . esc_html__( 'Latest blog posts:', 'sesolibre-user-reactivation' ) . '</h2><div class="post-grid">';
				foreach ( $posts as $post ) {
					$message .= self::get_post_preview( $post );
				}
				$message .= '</div>';
			}
		}

		$message .= '<hr style="margin:30px 0;border:0;border-top:1px solid #dee2e6;">';
		$message .= '<p>' . esc_html__( 'We hope to see you back soon!', 'sesolibre-user-reactivation' ) . '</p>';
		$message .= '<p class="footer">' . sprintf(
			/* translators: %s: link to unsubscribe from these emails. */
			esc_html__( 'You received this email because you have an account on this site. %s', 'sesolibre-user-reactivation' ),
			'<a href="' . esc_url( $unsubscribe ) . '">' . esc_html__( 'Unsubscribe from these emails', 'sesolibre-user-reactivation' ) . '</a>'
		) . '</p>';
		$message .= '</div></div></body></html>';

		return $message;
	}

	/**
	 * Card for one post.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	private static function get_post_preview( $post ) {
		$preview = '<div class="post-column"><div class="post-card">';

		if ( has_post_thumbnail( $post->ID ) ) {
			$preview .= get_the_post_thumbnail( $post->ID, 'medium', array( 'style' => 'width:100%;height:auto;margin-bottom:10px;' ) );
		}

		$preview .= '<h3 class="post-title"><a href="' . esc_url( get_permalink( $post->ID ) ) . '" style="color:#0073aa;text-decoration:none;">' . esc_html( get_the_title( $post ) ) . '</a></h3>';

		$excerpt  = has_excerpt( $post->ID ) ? get_the_excerpt( $post ) : wp_trim_words( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ), 20 );
		$preview .= '<p class="post-excerpt">' . esc_html( $excerpt ) . '</p>';

		$preview .= '</div></div>';
		return $preview;
	}
}
