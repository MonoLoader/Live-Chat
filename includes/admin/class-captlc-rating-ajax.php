<?php
/**
 * Rating Prompt AJAX Handler for Captain Live Chat.
 *
 * @package    captain-live-chat
 * @subpackage captain-live-chat/includes/admin
 * @since      1.1.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'CAPTLC_Rating_Ajax' ) ) {

	/**
	 * Class CAPTLC_Rating_Ajax
	 */
	class CAPTLC_Rating_Ajax {

		/**
		 * Singleton instance.
		 *
		 * @var CAPTLC_Rating_Ajax
		 */
		private static $instance = null;

		/**
		 * Initiator.
		 *
		 * @return CAPTLC_Rating_Ajax
		 */
		public static function get_instance() {
			if ( null === self::$instance ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		/**
		 * Constructor.
		 */
		public function __construct() {
			add_action( 'wp_ajax_captlc_submit_rating', array( $this, 'submit_rating' ) );
			add_action( 'wp_ajax_captlc_dismiss_rating', array( $this, 'dismiss_rating' ) );
		}

		/**
		 * Handle rating submission via AJAX.
		 *
		 * @return void
		 */
		public function submit_rating() {
			check_ajax_referer( 'captlc_rating_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( array( 'message' => 'Unauthorized' ) );
			}

			$rating   = isset( $_POST['rating'] ) ? absint( $_POST['rating'] ) : 0;
			$consent  = isset( $_POST['consent'] ) && '1' === $_POST['consent'];
			$feedback = isset( $_POST['feedback'] ) ? sanitize_textarea_field( wp_unslash( $_POST['feedback'] ) ) : '';

			if ( $rating < 1 || $rating > 5 ) {
				wp_send_json_error( array( 'message' => 'Invalid rating value' ) );
			}

			global $wp_version;

			$payload = array(
				'rating'         => $rating,
				'plugin_name'    => 'captain-live-chat',
				'plugin_version' => defined( 'CAPTLC_VERSION' ) ? CAPTLC_VERSION : '',
			);

			if ( ! empty( $feedback ) ) {
				$payload['feedback'] = $feedback;
			}

			// Only collect site URL and email if the user explicitly checked the consent checkbox
			if ( $consent ) {
				$payload['site_url']    = esc_url( home_url( '/' ) );
				$payload['email']       = sanitize_email( get_option( 'admin_email' ) );
				$payload['wp_version']  = $wp_version;
				$payload['php_version'] = PHP_VERSION;
			}

			// Fire-and-forget background HTTP call to Render backend
			if ( defined( 'CAPTLC_API_BASE' ) ) {
				wp_safe_remote_post(
					CAPTLC_API_BASE . 'v1/rating',
					array(
						'headers'  => array( 'Content-Type' => 'application/json' ),
						'body'     => wp_json_encode( $payload ),
						'timeout'  => 3,
						'blocking' => false,
					)
				);
			}

			// Mark as permanently submitted so the user is never asked again
			update_option( 'captlc_rating_submitted', time() );

			wp_send_json_success( array( 'message' => 'Rating submitted successfully' ) );
		}

		/**
		 * Handle dismiss ("Maybe Later" or "Don't show again").
		 *
		 * @return void
		 */
		public function dismiss_rating() {
			check_ajax_referer( 'captlc_rating_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( array( 'message' => 'Unauthorized' ) );
			}

			$type = isset( $_POST['type'] ) ? sanitize_key( $_POST['type'] ) : 'later';

			if ( 'never' === $type ) {
				// Permanent: never show again
				update_option( 'captlc_rating_dismissed_never', 1 );
			} else {
				// Maybe Later: track dismissal count for graduated intervals (1d -> 7d -> 30d)
				$current_count = (int) get_option( 'captlc_rating_dismiss_count', 0 );
				update_option( 'captlc_rating_dismiss_count', $current_count + 1 );
				update_option( 'captlc_rating_dismissed_later', time() );
				update_option( 'captlc_rating_dismissed_version', defined( 'CAPTLC_VERSION' ) ? CAPTLC_VERSION : '' );
			}

			wp_send_json_success( array( 'message' => 'Dismissed' ) );
		}
	}
}
