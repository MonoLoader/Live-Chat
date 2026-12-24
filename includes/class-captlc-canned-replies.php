<?php
/**
 * Canned Replies management - stored as a single WP option (JSON array).
 *
 * @package captain-live-chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CAPTLC_Canned_Replies
 */
class CAPTLC_Canned_Replies {

	const OPTION_KEY = 'captlc_canned_replies';

	/**
	 * Max saved replies on the free plan. Captain Live Chat Pro removes
	 * this cap (see the class_exists( 'CAPTLC_Pro' ) checks below).
	 */
	const FREE_REPLY_LIMIT = 5;

	/**
	 * Registers ajax hooks.
	 *
	 * @return void
	 */
	public function __construct() {
		add_action( 'wp_ajax_captlc_get_canned_replies', array( $this, 'get_replies' ) );
		add_action( 'wp_ajax_captlc_save_canned_replies', array( $this, 'save_replies' ) );
		add_action( 'wp_ajax_captlc_quick_add_canned_reply', array( $this, 'quick_add_reply' ) );
		add_action( 'wp_ajax_captlc_increment_canned_usage', array( $this, 'increment_usage' ) );
	}

	/**
	 * Returns all canned replies. Agent/admin only - canned replies can
	 * contain internal notes, policy, or pricing text, so this is never
	 * registered as `wp_ajax_nopriv_*` (only the Inbox and Canned
	 * Responses admin screens call this, never the public widget).
	 *
	 * @return void
	 */
	public function get_replies() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );

		if ( ! is_user_logged_in() || ! CAPTLC_Roles::can_reply( get_current_user_id() ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'captain-live-chat' ) ), 403 );
		}

		wp_send_json_success( array( 'replies' => self::all() ) );
	}

	/**
	 * Saves the full canned replies list (replace strategy - client sends the full array).
	 *
	 * @return void
	 */
	public function save_replies() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) && ! CAPTLC_Roles::user_can( get_current_user_id(), 'manage_canned_replies' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'captain-live-chat' ) ), 403 );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, every field is sanitized one by one below.
		$raw = isset( $_POST['replies'] ) ? wp_unslash( $_POST['replies'] ) : '[]';

		// The client sends JSON string.
		$decoded = is_string( $raw ) ? json_decode( $raw, true ) : null;

		if ( ! is_array( $decoded ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid data.', 'captain-live-chat' ) ) );
		}

		$sanitized = array();
		foreach ( $decoded as $item ) {
			if ( ! is_array( $item ) || empty( $item['shortcut'] ) || empty( $item['text'] ) || ! is_scalar( $item['shortcut'] ) || ! is_scalar( $item['text'] ) ) {
				continue;
			}

			$sanitized[] = array(
				'id'         => isset( $item['id'] ) ? absint( $item['id'] ) : time() + wp_rand( 0, 999 ),
				'shortcut'   => sanitize_text_field( $item['shortcut'] ),
				'text'       => sanitize_textarea_field( $item['text'] ),
				'category'   => ! empty( $item['category'] ) ? sanitize_text_field( $item['category'] ) : __( 'General Support', 'captain-live-chat' ),
				'used_count' => isset( $item['used_count'] ) ? absint( $item['used_count'] ) : 0,
				'updated_at' => ! empty( $item['updated_at'] ) ? sanitize_text_field( $item['updated_at'] ) : current_time( 'mysql' ),
			);
		}

		if ( ! class_exists( 'CAPTLC_Pro' ) && count( $sanitized ) > self::FREE_REPLY_LIMIT && count( $sanitized ) > count( self::all() ) ) {
			wp_send_json_error(
				array(
					'message'      => sprintf(
						/* translators: %d: max replies allowed on the free plan. */
						__( 'The free plan is limited to %d canned replies. Upgrade to Captain Live Chat Pro for unlimited replies.', 'captain-live-chat' ),
						self::FREE_REPLY_LIMIT
					),
					'pro_required' => true,
				),
				403
			);
		}

		update_option( self::OPTION_KEY, $sanitized );

		wp_send_json_success( array( 'replies' => $sanitized ) );
	}

	/**
	 * Appends a single canned reply from the chat context menu ("Save as
	 * shortcut"). Any agent (not just admins) may add one - unlike
	 * save_replies() this never replaces the full list, so it's safe for a
	 * lower-privileged agent to call from a stale client state.
	 *
	 * @return void
	 */
	public function quick_add_reply() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );

		if ( ! is_user_logged_in() || ! CAPTLC_Roles::can_reply( get_current_user_id() ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'captain-live-chat' ) ), 403 );
		}

		$shortcut = isset( $_POST['shortcut'] ) ? sanitize_text_field( wp_unslash( $_POST['shortcut'] ) ) : '';
		$text     = isset( $_POST['text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['text'] ) ) : '';
		$category = isset( $_POST['category'] ) ? sanitize_text_field( wp_unslash( $_POST['category'] ) ) : __( 'General Support', 'captain-live-chat' );

		if ( '' === $shortcut || '' === $text ) {
			wp_send_json_error( array( 'message' => __( 'Shortcut and text are required.', 'captain-live-chat' ) ) );
		}

		if ( ! class_exists( 'CAPTLC_Pro' ) && count( self::all() ) >= self::FREE_REPLY_LIMIT ) {
			wp_send_json_error(
				array(
					'message'      => sprintf(
						/* translators: %d: max replies allowed on the free plan. */
						__( 'The free plan is limited to %d canned replies. Upgrade to Captain Live Chat Pro for unlimited replies.', 'captain-live-chat' ),
						self::FREE_REPLY_LIMIT
					),
					'pro_required' => true,
				),
				403
			);
		}

		$replies   = self::all();
		$replies[] = array(
			'id'         => time() + wp_rand( 0, 999 ),
			'shortcut'   => $shortcut,
			'text'       => $text,
			'category'   => $category,
			'used_count' => 0,
			'updated_at' => current_time( 'mysql' ),
		);

		update_option( self::OPTION_KEY, $replies );

		wp_send_json_success( array( 'replies' => $replies ) );
	}

	/**
	 * Increments the used_count of a canned reply by ID or shortcut.
	 *
	 * @return void
	 */
	public function increment_usage() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );

		if ( ! is_user_logged_in() || ! CAPTLC_Roles::can_reply( get_current_user_id() ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'captain-live-chat' ) ), 403 );
		}

		$id       = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$shortcut = isset( $_POST['shortcut'] ) ? sanitize_text_field( wp_unslash( $_POST['shortcut'] ) ) : '';
		$shortcut = ltrim( strtolower( trim( $shortcut ) ), '/' );

		$replies = self::all();
		$found   = false;

		foreach ( $replies as &$item ) {
			$item_shortcut = isset( $item['shortcut'] ) ? ltrim( strtolower( trim( $item['shortcut'] ) ), '/' ) : '';
			$item_id       = isset( $item['id'] ) ? absint( $item['id'] ) : 0;

			if ( ( $id > 0 && $item_id === $id ) || ( ! empty( $shortcut ) && $item_shortcut === $shortcut ) ) {
				$item['used_count'] = ( isset( $item['used_count'] ) ? absint( $item['used_count'] ) : 0 ) + 1;
				$item['updated_at'] = 'Used recently';
				$found              = true;
				break;
			}
		}
		unset( $item );

		if ( $found ) {
			update_option( self::OPTION_KEY, $replies );
		}

		wp_send_json_success( array( 'replies' => $replies ) );
	}

	/**
	 * Returns all canned replies from the DB.
	 *
	 * @return array
	 */
	public static function all() {
		$replies = get_option( self::OPTION_KEY, null );
		if ( null === $replies ) {
			// Starter replies for a fresh install - plain text only (merge tags
			// are not replaced), no usage numbers until they are really used.
			$seed     = array(
				'hello'   => array( __( 'Hi there! How can I help you today?', 'captain-live-chat' ), __( 'General Support', 'captain-live-chat' ) ),
				'pricing' => array( __( 'Happy to help with pricing. Which plan or product are you interested in?', 'captain-live-chat' ), __( 'Sales & Pricing', 'captain-live-chat' ) ),
				'refund'  => array( __( 'Sorry to hear that. Please share your order ID or email address so we can look into a refund.', 'captain-live-chat' ), __( 'Billing & Refunds', 'captain-live-chat' ) ),
				'docs'    => array( __( 'You can find setup guides and answers to common questions in our documentation.', 'captain-live-chat' ), __( 'Technical & Setup', 'captain-live-chat' ) ),
				'offline' => array( __( 'Our team is offline right now. Please leave your email address and we will get back to you as soon as possible.', 'captain-live-chat' ), __( 'General Support', 'captain-live-chat' ) ),
			);
			$defaults = array();
			$id       = 0;

			foreach ( $seed as $shortcut => $reply ) {
				$defaults[] = array(
					'id'         => ++$id,
					'shortcut'   => $shortcut,
					'text'       => $reply[0],
					'category'   => $reply[1],
					'used_count' => 0,
					'updated_at' => current_time( 'mysql' ),
				);
			}
			update_option( self::OPTION_KEY, $defaults );
			return $defaults;
		}
		return (array) $replies;
	}
}
