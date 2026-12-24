<?php
/**
 * All admin-ajax.php request handlers for the plugin.
 *
 * @package captain-live-chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Every handler calls verify_nonce() (check_ajax_referer) before reading
// $_POST; the sniff cannot follow that helper call.
// phpcs:disable WordPress.Security.NonceVerification.Missing

/**
 * Class CAPTLC_Ajax
 */
class CAPTLC_Ajax {

	const NONCE_ACTION = 'captlc_ajax_nonce';

	/**
	 * Longest chat message accepted, in characters.
	 */
	const MAX_MESSAGE_LENGTH = 5000;

	/**
	 * Registers all ajax hooks.
	 *
	 * @return void
	 */
	public function __construct() {
		// Visitor-facing (works for logged-out users too).
		add_action( 'wp_ajax_captlc_start_thread', array( $this, 'start_thread' ) );
		add_action( 'wp_ajax_nopriv_captlc_start_thread', array( $this, 'start_thread' ) );

		add_action( 'wp_ajax_captlc_send_message', array( $this, 'send_message' ) );
		add_action( 'wp_ajax_nopriv_captlc_send_message', array( $this, 'send_message' ) );

		add_action( 'wp_ajax_captlc_get_messages', array( $this, 'get_messages' ) );
		add_action( 'wp_ajax_nopriv_captlc_get_messages', array( $this, 'get_messages' ) );
		add_action( 'wp_ajax_captlc_get_older_messages', array( $this, 'get_older_messages' ) );
		add_action( 'wp_ajax_nopriv_captlc_get_older_messages', array( $this, 'get_older_messages' ) );

		// Hands out a fresh nonce so the widget keeps working on pages that a
		// cache plugin served long after the nonce printed in them expired.
		add_action( 'wp_ajax_captlc_refresh_nonce', array( $this, 'refresh_nonce' ) );
		add_action( 'wp_ajax_nopriv_captlc_refresh_nonce', array( $this, 'refresh_nonce' ) );

		add_action( 'wp_ajax_captlc_get_unread_summary', array( $this, 'get_unread_summary' ) );

		add_action( 'wp_ajax_captlc_widget_status', array( $this, 'widget_status' ) );
		add_action( 'wp_ajax_nopriv_captlc_widget_status', array( $this, 'widget_status' ) );

		add_action( 'wp_ajax_captlc_update_typing', array( $this, 'update_typing' ) );
		add_action( 'wp_ajax_nopriv_captlc_update_typing', array( $this, 'update_typing' ) );

		add_action( 'wp_ajax_captlc_update_presence', array( $this, 'update_presence' ) );
		add_action( 'wp_ajax_nopriv_captlc_update_presence', array( $this, 'update_presence' ) );

		add_action( 'wp_ajax_captlc_save_settings', array( $this, 'save_settings' ) );
		add_action( 'wp_ajax_captlc_set_christmas_snow', array( $this, 'set_christmas_snow' ) );
		add_action( 'wp_ajax_captlc_save_team_access', array( $this, 'save_team_access' ) );

		add_action( 'wp_ajax_captlc_upload_attachment', array( $this, 'upload_attachment' ) );
		add_action( 'wp_ajax_nopriv_captlc_upload_attachment', array( $this, 'upload_attachment' ) );

		// Agent/admin-only.
		add_action( 'wp_ajax_captlc_get_threads', array( $this, 'get_threads' ) );
		add_action( 'wp_ajax_captlc_close_thread', array( $this, 'close_thread' ) );
		add_action( 'wp_ajax_captlc_reopen_thread', array( $this, 'reopen_thread' ) );
		add_action( 'wp_ajax_captlc_get_activity_log', array( $this, 'get_activity_log' ) );
		add_action( 'wp_ajax_captlc_mark_read', array( $this, 'mark_read' ) );
		add_action( 'wp_ajax_captlc_toggle_agent_status', array( $this, 'toggle_agent_status' ) );
		add_action( 'wp_ajax_captlc_delete_message', array( $this, 'delete_message' ) );
		add_action( 'wp_ajax_captlc_toggle_favorite', array( $this, 'toggle_favorite' ) );
		add_action( 'wp_ajax_captlc_assign_agent', array( $this, 'assign_agent' ) );
		add_action( 'wp_ajax_captlc_toggle_block', array( $this, 'toggle_block' ) );
		add_action( 'wp_ajax_captlc_get_commerce_data', array( $this, 'get_commerce_data' ) );
		add_action( 'wp_ajax_captlc_save_profile', array( $this, 'save_profile' ) );

		// Email transcript (Pro).
		add_action( 'wp_ajax_captlc_send_email_transcript', array( $this, 'send_email_transcript' ) );
		add_action( 'wp_ajax_nopriv_captlc_send_email_transcript', array( $this, 'send_email_transcript' ) );
		add_action( 'wp_ajax_captlc_send_email_transcript_admin', array( $this, 'send_email_transcript_admin' ) );
	}

	/**
	 * Safely decodes the threads.custom_data JSON column into an assoc array.
	 *
	 * @param string|null $raw Raw JSON string from the DB.
	 * @return array
	 */
	public static function decode_custom_data( $raw ) {
		if ( empty( $raw ) ) {
			return array();
		}
		$decoded = json_decode( $raw, true );
		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * True when the current AJAX request came from the public-facing chat
	 * widget rather than the agent inbox/admin app.
	 *
	 * Both surfaces share the same nonce action and ajax endpoints, so an
	 * agent/admin who is logged into wp-admin in the same browser while
	 * testing the front-end widget would otherwise still pass
	 * `is_user_logged_in() && can_reply()`, and have their own widget
	 * messages misclassified as agent replies. The widget's JS always sends
	 * `widget_context=1` (see assets/js/widget.js), so this flag is the
	 * source of truth for "is this a visitor message", not the viewer's WP
	 * login/capability state.
	 *
	 * @return bool
	 */
	private function is_widget_request() {
		return ! empty( $_POST['widget_context'] );
	}

	/**
	 * True when the current request is a genuine agent/admin request from
	 * the Inbox app (logged in, allowed to reply, and NOT sent from the
	 * public widget). Used to decide who is exempt from rate limiting: a
	 * merely logged-in site member chatting through the public widget is
	 * still a visitor and must be limited like any other.
	 *
	 * @return bool
	 */
	private function is_agent_request() {
		return ! $this->is_widget_request() && is_user_logged_in() && CAPTLC_Roles::can_reply( get_current_user_id() );
	}

	/**
	 * Whether a URL is a chat attachment this plugin stored for the given
	 * conversation. Only files inside the plugin's own attachments folder
	 * are accepted - never an arbitrary file from the uploads folder (a
	 * Media Library image, another customer's document, ...) - and a file
	 * uploaded for one conversation cannot be re-used in another.
	 *
	 * @param string $url       Attachment URL.
	 * @param int    $thread_id Conversation the message is being added to.
	 * @return bool
	 */
	private function is_chat_attachment_url( $url, $thread_id ) {
		return CAPTLC_DB::is_chat_attachment_url( $url, $thread_id );
	}

	/**
	 * Generates and stores an AI auto-reply for a visitor message, if the
	 * feature is enabled and no agent is currently online. Shared by
	 * start_thread() (the visitor's first message) and send_message()
	 * (every message after it) so both paths behave identically.
	 *
	 * @param int    $thread_id Thread ID.
	 * @param string $message   The visitor's message that triggered this.
	 * @return void
	 */
	private function maybe_ai_auto_reply( $thread_id, $message ) {
		// AI Auto-Reply lives entirely in Captain Live Chat Pro
		// (CAPTLC_AI is only defined when Pro is installed and
		// active). Without it, there's simply nothing to trigger here -
		// visitors fall through to the offline-message behaviour below
		// exactly as if the feature were toggled off.
		if ( ! class_exists( 'CAPTLC_AI' ) ) {
			return;
		}

		$general = (array) get_option( CAPTLC_AI::OPTION_GENERAL, array() );

		if ( empty( $general['auto_reply_enabled'] ) || CAPTLC_DB::is_any_agent_online() ) {
			return;
		}

		$ai_reply = CAPTLC_AI::auto_reply( $thread_id, $message );

		if ( ! is_wp_error( $ai_reply ) && $ai_reply ) {
			CAPTLC_DB::add_message(
				array(
					'thread_id'   => $thread_id,
					'sender_type' => 'agent',
					'sender_id'   => null,
					'message'     => $ai_reply,
				)
			);
			return;
		}

		// AI failed - bad/expired key, provider outage, rate limit, or the
		// daily reply cap was hit. Previously this just returned silently,
		// leaving the visitor with no reply at all and no indication
		// anything had gone wrong. Fall back to the site's configured
		// offline message instead, so they at least know they've been
		// heard (CAPTLC_AI has already logged the underlying error for the
		// admin to see on the AI Agent settings page).
		$settings = class_exists( 'CAPTLC_Settings' ) ? CAPTLC_Settings::get_settings() : array();
		$fallback = ! empty( $settings['offline_message'] )
			? $settings['offline_message']
			: __( "Thanks for reaching out - we can't reply instantly right now, but we'll get back to you soon.", 'captain-live-chat' );

		// Don't repeat the exact same fallback on every subsequent message
		// while AI stays broken (e.g. an expired key that hasn't been
		// noticed yet) - only send it once per outage. Checking the very
		// last message in the thread wouldn't work here: the visitor's own
		// message that triggered this call has already been saved by the
		// time we get here, so that would always be the most recent row.
		// We specifically want the last *agent-sent* message instead.
		$last_agent_msg = CAPTLC_DB::get_last_agent_message( $thread_id );
		if ( $last_agent_msg && $last_agent_msg->message === $fallback ) {
			return;
		}

		// sender_id 0 (not NULL) marks an automatic reply, so it is not shown
		// or counted as an AI answer.
		CAPTLC_DB::add_message(
			array(
				'thread_id'   => $thread_id,
				'sender_type' => 'agent',
				'sender_id'   => 0,
				'message'     => $fallback,
			)
		);
	}

	/**
	 * Verifies the shared front/back nonce or dies.
	 *
	 * @return void
	 */
	private function verify_nonce() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
	}

	/**
	 * Simple transient-based rate limiter to stop spam from a single visitor/IP.
	 * Dies with a JSON error if the limit is exceeded. Public and static so
	 * other public (nopriv) endpoints, such as the FAQ list, can reuse it.
	 *
	 * @param string $bucket     Distinguishes different limited actions (e.g. 'start_thread').
	 * @param int    $max_hits   Max allowed hits within the window.
	 * @param int    $window_sec Window length in seconds.
	 * @param bool   $per_visitor Count per IP and visitor id instead of per IP only.
	 * @return bool
	 */
	public static function enforce_rate_limit( $bucket, $max_hits = 20, $window_sec = 60, $per_visitor = false ) {
		// Endpoints that act on an existing conversation ($per_visitor = true)
		// are counted per IP AND visitor id: the visitor id is only accepted
		// for a thread it owns, so a fresh random id cannot dodge the limit,
		// and several real visitors behind one office / school / mobile-carrier
		// IP no longer share a single bucket. Endpoints that create things
		// from nothing (new conversations, status checks) stay IP-only.
		$identity = self::get_client_ip();

		if ( $per_visitor && ! empty( $_POST['visitor_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified by every caller before this runs.
			$candidate = sanitize_text_field( wp_unslash( $_POST['visitor_id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

			if ( wp_is_uuid( $candidate, 4 ) ) {
				$identity .= '|' . strtolower( $candidate );
			}
		}

		// Fixed window: the window number is part of the key, so the count
		// starts again in every new window. Re-saving one transient on each
		// hit would push its expiry forward every time, so a widget that keeps
		// polling would never get its count reset and stay locked out.
		$window_sec = max( 1, (int) $window_sec );
		$key        = 'captlc_rl_' . $bucket . '_' . md5( $identity ) . '_' . (int) floor( time() / $window_sec );

		// With a persistent object cache the increment is atomic; without
		// one, fall back to a transient (good enough for spam protection).
		if ( wp_using_ext_object_cache() ) {
			wp_cache_add( $key, 0, 'captlc_rate_limit', $window_sec );
			$hits = (int) wp_cache_incr( $key, 1, 'captlc_rate_limit' );
		} else {
			$hits = (int) get_transient( $key ) + 1;
			set_transient( $key, $hits, $window_sec );
		}

		if ( $hits > $max_hits ) {
			wp_send_json_error( array( 'message' => __( 'Too many requests. Please slow down and try again shortly.', 'captain-live-chat' ) ), 429 );
		}

		return true;
	}

	/**
	 * Best-effort client IP lookup, used only for rate-limiting (not stored).
	 *
	 * REMOTE_ADDR is the real connection address and cannot be spoofed, so
	 * it is used by default. Behind a reverse proxy or CDN it would be the
	 * proxy's address for every visitor; a site owner can list the proxy
	 * addresses with the 'captlc_trusted_proxies' filter, and only then are
	 * the CDN / forwarded-for headers honoured.
	 *
	 * @return string
	 */
	public static function get_client_ip() {
		$remote = ! empty( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		$trusted = (array) apply_filters( 'captlc_trusted_proxies', array() );

		if ( '' !== $remote && ! empty( $trusted ) && in_array( $remote, $trusted, true ) ) {
			foreach ( array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR' ) as $header ) {
				if ( ! empty( $_SERVER[ $header ] ) ) {
					$parts = explode( ',', sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) ) );
					$ip    = trim( $parts[0] );

					if ( false !== filter_var( $ip, FILTER_VALIDATE_IP ) ) {
						return $ip;
					}
				}
			}
		}

		return '' !== $remote ? $remote : 'unknown';
	}

	/**
	 * Resolves (or generates) the current visitor's stable identifier.
	 *
	 * @return string
	 */
	private function get_visitor_id() {
		// The visitor ID doubles as the ownership secret for a thread, so it
		// must be a real UUIDv4 (what the widget generates). Anything else
		// (short/guessable/oversized values) is replaced with a fresh one.
		if ( ! empty( $_POST['visitor_id'] ) ) {
			$candidate = sanitize_text_field( wp_unslash( $_POST['visitor_id'] ) );
			if ( wp_is_uuid( $candidate, 4 ) ) {
				return strtolower( $candidate );
			}
		}

		return wp_generate_uuid4();
	}

	/**
	 * Guards thread-scoped endpoints against IDOR: a logged-in agent (with
	 * reply capability, calling from the dashboard rather than an embedded
	 * widget) may access any thread - that's the inbox. Anyone else (the
	 * public widget) must prove ownership of the thread by sending back the
	 * same unguessable visitor_id (a client-generated UUIDv4) that was used
	 * to create it, since thread_id alone is a small sequential integer and
	 * is trivially enumerable.
	 *
	 * Sends a 403 and terminates the request if the caller isn't authorized.
	 *
	 * @param object $thread Thread row from CAPTLC_DB::get_thread().
	 * @return void
	 */
	private function require_thread_access( $thread ) {
		$is_agent = ! $this->is_widget_request() && is_user_logged_in() && CAPTLC_Roles::can_reply( get_current_user_id() );

		if ( $is_agent ) {
			return;
		}

		$visitor_id = isset( $_POST['visitor_id'] ) ? sanitize_text_field( wp_unslash( $_POST['visitor_id'] ) ) : '';

		if ( '' === $visitor_id || ! hash_equals( (string) $thread->visitor_id, $visitor_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Chat thread not found.', 'captain-live-chat' ) ), 403 );
		}
	}

	/**
	 * Detects a coarse browser + device string from the user agent (no external service).
	 *
	 * @return array{browser:string,device:string}
	 */
	private function detect_client() {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

		$browser = 'Unknown';
		if ( stripos( $ua, 'Edg' ) !== false ) {
			$browser = 'Edge';
		} elseif ( stripos( $ua, 'Chrome' ) !== false ) {
			$browser = 'Chrome';
		} elseif ( stripos( $ua, 'Firefox' ) !== false ) {
			$browser = 'Firefox';
		} elseif ( stripos( $ua, 'Safari' ) !== false ) {
			$browser = 'Safari';
		}

		$device = ( stripos( $ua, 'Mobile' ) !== false || stripos( $ua, 'Android' ) !== false ) ? 'Mobile' : 'Desktop';

		return array(
			'browser' => $browser,
			'device'  => $device,
		);
	}

	/**
	 * Starts a new chat thread from the pre-chat form.
	 *
	 * @return void
	 */
	public function start_thread() {
		$this->verify_nonce();

		// Chat switched off from Settings: no new conversations (e.g. from a cached page).
		if ( ! CAPTLC_Settings::is_widget_enabled() ) {
			wp_send_json_error(
				array( 'message' => __( 'Chat is currently unavailable.', 'captain-live-chat' ) ),
				403
			);
		}

		self::enforce_rate_limit( 'start_thread', 10, 60 );

		$visitor_id    = $this->get_visitor_id();
		$visitor_name  = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$visitor_email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$message       = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';
		$source_url    = isset( $_POST['source_url'] ) ? esc_url_raw( wp_unslash( $_POST['source_url'] ) ) : '';

		if ( empty( $visitor_name ) || empty( $message ) ) {
			wp_send_json_error( array( 'message' => __( 'Name and message are required.', 'captain-live-chat' ) ) );
		}

		// Cap input sizes so a single request can't bloat the database.
		$visitor_name  = mb_substr( $visitor_name, 0, 100 );
		$visitor_email = mb_substr( $visitor_email, 0, 100 );
		$source_url    = mb_substr( $source_url, 0, 500 );

		if ( mb_strlen( $message ) > self::MAX_MESSAGE_LENGTH ) {
			wp_send_json_error( array( 'message' => __( 'Your message is too long. Please shorten it and try again.', 'captain-live-chat' ) ) );
		}

		$client = $this->detect_client();

		$client_ip = self::get_client_ip();
		$ip_hash   = ( 'unknown' !== $client_ip && '' !== $client_ip ) ? wp_hash( $client_ip ) : '';

		$existing = CAPTLC_DB::get_thread_by_visitor( $visitor_id );

		if ( ( $existing && 1 === (int) $existing->is_blocked ) || CAPTLC_DB::is_visitor_blocked( $visitor_id, $visitor_email, $ip_hash ) ) {
			wp_send_json_error( array( 'message' => __( 'This conversation is no longer accepting messages.', 'captain-live-chat' ) ), 403 );
		}

		if ( $existing ) {
			$thread_id = (int) $existing->id;
		} else {
			$thread_id = CAPTLC_DB::create_thread(
				array(
					'visitor_id'    => $visitor_id,
					'visitor_name'  => $visitor_name,
					'visitor_email' => $visitor_email,
					'source_url'    => $source_url,
					'browser'       => $client['browser'],
					'device'        => $client['device'],
					'location'      => '',
					'custom_data'   => $ip_hash ? wp_json_encode( array( 'ip_hash' => $ip_hash ) ) : null,
				)
			);

			CAPTLC_DB::log_activity(
				$thread_id,
				'session_start',
				'visitor',
				null,
				$visitor_name,
				'',
				'',
				array(
					'topic'   => $message,
					'browser' => $client['browser'],
					'device'  => $client['device'],
					'url'     => $source_url,
				)
			);
		}

		$message_id = CAPTLC_DB::add_message(
			array(
				'thread_id'   => $thread_id,
				'sender_type' => 'visitor',
				'message'     => $message,
			)
		);

		CAPTLC_Notifications::maybe_notify_new_message( $thread_id, $visitor_name, $message );

		$this->maybe_ai_auto_reply( $thread_id, $message );

		wp_send_json_success(
			array(
				'thread_id'  => $thread_id,
				'visitor_id' => $visitor_id,
				'message_id' => $message_id,
			)
		);
	}

	/**
	 * Loads an older page of messages for a thread - called when the agent
	 * or visitor scrolls to the top of a conversation that has more history
	 * than the initial page (see get_recent_messages()).
	 *
	 * @return void
	 */
	public function get_older_messages() {
		$this->verify_nonce();

		if ( ! $this->is_agent_request() ) {
			self::enforce_rate_limit( 'get_messages', 60, 60, true );
		}

		$thread_id = isset( $_POST['thread_id'] ) ? absint( $_POST['thread_id'] ) : 0;
		$before_id = isset( $_POST['before_id'] ) ? absint( $_POST['before_id'] ) : 0;

		if ( ! $thread_id || ! $before_id ) {
			wp_send_json_error( array( 'message' => __( 'Missing thread.', 'captain-live-chat' ) ) );
		}

		$thread = CAPTLC_DB::get_thread( $thread_id );

		if ( ! $thread ) {
			wp_send_json_error( array( 'message' => __( 'Chat thread not found.', 'captain-live-chat' ) ), 404 );
		}

		$this->require_thread_access( $thread );

		$page     = CAPTLC_DB::get_messages_before( $thread_id, $before_id, 50 );
		$messages = array();

		foreach ( $page['messages'] as $row ) {
			$messages[] = $this->format_message_row( $row );
		}

		wp_send_json_success(
			array(
				'messages' => $messages,
				'has_more' => $page['has_more'],
			)
		);
	}

	/**
	 * Sends a message - used by both visitor (nopriv) and logged-in agents.
	 *
	 * @return void
	 */
	public function send_message() {
		$this->verify_nonce();

		if ( ! $this->is_agent_request() ) {
			self::enforce_rate_limit( 'send_message', 30, 60, true );
		}

		$thread_id      = isset( $_POST['thread_id'] ) ? absint( $_POST['thread_id'] ) : 0;
		$message        = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';
		$attachment_url = isset( $_POST['attachment_url'] ) ? esc_url_raw( wp_unslash( $_POST['attachment_url'] ) ) : '';

		if ( ! $thread_id || ( '' === trim( $message ) && '' === $attachment_url ) ) {
			wp_send_json_error( array( 'message' => __( 'Message cannot be empty.', 'captain-live-chat' ) ) );
		}

		if ( mb_strlen( $message ) > self::MAX_MESSAGE_LENGTH ) {
			wp_send_json_error( array( 'message' => __( 'Your message is too long. Please shorten it and try again.', 'captain-live-chat' ) ) );
		}

		if ( '' !== $attachment_url && ! $this->is_chat_attachment_url( $attachment_url, $thread_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid attachment.', 'captain-live-chat' ) ) );
		}

		$thread = CAPTLC_DB::get_thread( $thread_id );

		if ( ! $thread ) {
			wp_send_json_error( array( 'message' => __( 'Chat thread not found.', 'captain-live-chat' ) ), 404 );
		}

		$this->require_thread_access( $thread );

		$is_agent = ! $this->is_widget_request() && is_user_logged_in() && CAPTLC_Roles::can_reply( get_current_user_id() );

		if ( ! $is_agent ) {
			$client_ip = self::get_client_ip();
			$ip_hash   = ( 'unknown' !== $client_ip && '' !== $client_ip ) ? wp_hash( $client_ip ) : '';

			if ( 1 === (int) $thread->is_blocked || CAPTLC_DB::is_visitor_blocked( $thread->visitor_id, $thread->visitor_email, $ip_hash ) ) {
				wp_send_json_error( array( 'message' => __( 'This conversation is no longer accepting messages.', 'captain-live-chat' ) ), 403 );
			}
		}

		if ( $is_agent ) {
			$sender_type = 'agent';
			$sender_id   = get_current_user_id();
		} else {
			$sender_type = 'visitor';
			$sender_id   = null;
		}

		// First reply on a brand-new conversation auto-claims it for whichever
		// agent answers first - visitor-facing threads start unassigned, and
		// without this the ticket just sits ownerless until someone opens the
		// assign dropdown manually. Only fires when nobody is assigned yet, so
		// it never steals a ticket that's already someone else's.
		$auto_assigned_agent_id = null;
		if ( $is_agent && empty( $thread->assigned_agent_id ) ) {
			$acting_agent = get_userdata( $sender_id );

			CAPTLC_DB::assign_thread_agent( $thread_id, $sender_id );

			CAPTLC_DB::log_activity(
				$thread_id,
				'assigned',
				'agent',
				$sender_id,
				$acting_agent ? $acting_agent->display_name : __( 'Agent', 'captain-live-chat' ),
				__( 'Unassigned', 'captain-live-chat' ),
				$acting_agent ? $acting_agent->display_name : __( 'Agent', 'captain-live-chat' )
			);

			// No notification here - same rule as manual assignment: an
			// agent assigning a ticket to themselves doesn't need a ping.
			$auto_assigned_agent_id = $sender_id;
		}

		// If this message lands on a closed thread, it reopens it - for an
		// agent that's a deliberate "un-resolve", for a visitor it's them
		// replying to the "leave your message" closed notice. Either way,
		// flip the status, log it on the activity timeline, AND drop a
		// persisted system note into the transcript itself - so the
		// "reopened" marker survives reloads and shows up in the same
		// place (between the old and new messages) for both the widget
		// and the admin Inbox, not just for the current live session.
		$reopened       = false;
		$system_message = null;
		if ( 'closed' === $thread->status ) {
			CAPTLC_DB::update_thread_status( $thread_id, 'open' );
			$reopened = true;

			if ( $is_agent ) {
				$agent_user = get_userdata( $sender_id );
				$actor_name = $agent_user ? $agent_user->display_name : __( 'Agent', 'captain-live-chat' );
				CAPTLC_DB::log_activity( $thread_id, 'reopened', 'agent', $sender_id, $actor_name, 'closed', 'open' );
			} else {
				$actor_name = ! empty( $thread->visitor_name ) ? $thread->visitor_name : __( 'Visitor', 'captain-live-chat' );
				CAPTLC_DB::log_activity( $thread_id, 'reopened', 'visitor', null, $actor_name, 'closed', 'open' );
			}

			$system_message = $this->add_system_message( $thread_id, __( 'Conversation reopened.', 'captain-live-chat' ) );
		}

		$message_id = CAPTLC_DB::add_message(
			array(
				'thread_id'      => $thread_id,
				'sender_type'    => $sender_type,
				'sender_id'      => $sender_id,
				'message'        => $message,
				'attachment_url' => $attachment_url,
			)
		);

		if ( 'agent' === $sender_type ) {
			CAPTLC_DB::mark_thread_read( $thread_id );
		} else {
			CAPTLC_Notifications::maybe_notify_new_message( $thread_id, $thread->visitor_name, $message );
			$this->maybe_ai_auto_reply( $thread_id, $message );
		}

		// Sending a message counts as "no longer typing".
		delete_transient( 'captlc_typing_' . $thread_id . '_' . $sender_type );

		$sender_name   = '';
		$sender_avatar = '';
		if ( 'agent' === $sender_type && $sender_id ) {
			$user          = get_userdata( $sender_id );
			$sender_name   = $user ? $user->display_name : __( 'Agent', 'captain-live-chat' );
			$sender_avatar = get_avatar_url( $sender_id, array( 'size' => 64 ) );
		}

		$created_at = current_time( 'mysql' );

		wp_send_json_success(
			array(
				'message_id'             => $message_id,
				'sender_id'              => $sender_id,
				'sender_name'            => $sender_name,
				'sender_avatar'          => $sender_avatar,
				'is_ai'                  => false,
				'created_at'             => $created_at,
				'created_at_gmt'         => get_gmt_from_date( $created_at, 'Y-m-d\TH:i:s' ) . 'Z',
				'reopened'               => $reopened,
				'system_message'         => $system_message,
				'auto_assigned_agent_id' => $auto_assigned_agent_id,
			)
		);
	}

	/**
	 * Inserts a persisted, non-chat "system note" into a thread's message
	 * stream (e.g. "Conversation reopened.") and returns it pre-formatted
	 * the same way a real message would be, so callers can append it to
	 * the UI immediately without waiting for the next poll.
	 *
	 * These are real rows in the messages table (sender_type = 'system'),
	 * not client-side-only UI state - that's what makes them survive page
	 * reloads and show up in the same spot in both the widget and the
	 * admin Inbox transcript.
	 *
	 * @param int    $thread_id Thread ID.
	 * @param string $text      Note text, already translated.
	 * @return array Formatted message row.
	 */
	private function add_system_message( $thread_id, $text ) {
		$message_id = CAPTLC_DB::add_message(
			array(
				'thread_id'   => $thread_id,
				'sender_type' => 'system',
				'sender_id'   => null,
				'message'     => $text,
			)
		);

		$created_at = current_time( 'mysql' );

		return array(
			'id'             => $message_id,
			'sender_type'    => 'system',
			'sender_id'      => null,
			'sender_name'    => '',
			'sender_avatar'  => '',
			'is_ai'          => false,
			'message'        => $text,
			'attachment_url' => '',
			'created_at'     => $created_at,
			'created_at_gmt' => get_gmt_from_date( $created_at, 'Y-m-d\TH:i:s' ) . 'Z',
		);
	}

	/**
	 * Formats a message row for JSON response.
	 *
	 * @param object $row Database row.
	 * @return array
	 */
	private function format_message_row( $row ) {
		$sender_name   = '';
		$sender_avatar = '';
		$is_ai         = false;
		$is_auto       = false;

		if ( 'agent' === $row->sender_type ) {
			if ( ! empty( $row->sender_id ) ) {
				$user        = get_userdata( (int) $row->sender_id );
				$sender_name = $user ? $user->display_name : __( 'Agent', 'captain-live-chat' );
				// Agents' avatars come from Gravatar (a hash of their email).
				// Show them to the agent dashboard only, never to site visitors.
				$sender_avatar = $this->is_widget_request() ? '' : get_avatar_url( (int) $row->sender_id, array( 'size' => 64 ) );
			} elseif ( null === $row->sender_id ) {
				$is_ai       = true;
				$sender_name = __( 'Captain AI Bot', 'captain-live-chat' );
			} else {
				// sender_id 0: the offline message sent when the AI could not answer.
				$is_auto     = true;
				$sender_name = __( 'Automatic reply', 'captain-live-chat' );
			}
		}

		return array(
			'id'             => (int) $row->id,
			'sender_type'    => $row->sender_type,
			'sender_id'      => $row->sender_id ? (int) $row->sender_id : null,
			'sender_name'    => $sender_name,
			'sender_avatar'  => $sender_avatar,
			'is_ai'          => $is_ai,
			'is_auto'        => $is_auto,
			'message'        => $row->message,
			'attachment_url' => $row->attachment_url,
			// `created_at` is stored via current_time( 'mysql' ), i.e. the site's
			// configured timezone - not UTC and not the visitor's timezone. We
			// also send a proper UTC/ISO-8601 timestamp so the browser can render
			// it in the *visitor's own* local time (see widget.js formatMessageTime()).
			'created_at'     => $row->created_at,
			'created_at_gmt' => get_gmt_from_date( $row->created_at, 'Y-m-d\TH:i:s' ) . 'Z',
		);
	}

	/**
	 * Polling endpoint - returns new messages for a thread since a given ID.
	 *
	 * @return void
	 */
	public function get_messages() {
		$this->verify_nonce();

		if ( ! $this->is_agent_request() ) {
			self::enforce_rate_limit( 'get_messages', 60, 60, true );
		}

		$thread_id = isset( $_POST['thread_id'] ) ? absint( $_POST['thread_id'] ) : 0;
		$since_id  = isset( $_POST['since_id'] ) ? absint( $_POST['since_id'] ) : 0;

		if ( ! $thread_id ) {
			wp_send_json_error( array( 'message' => __( 'Missing thread.', 'captain-live-chat' ) ) );
		}

		$thread = CAPTLC_DB::get_thread( $thread_id );

		if ( ! $thread ) {
			wp_send_json_error( array( 'message' => __( 'Chat thread not found.', 'captain-live-chat' ) ), 404 );
		}

		$this->require_thread_access( $thread );

		$is_agent = ! $this->is_widget_request() && is_user_logged_in() && CAPTLC_Roles::can_reply( get_current_user_id() );

		if ( $is_agent ) {
			CAPTLC_DB::mark_thread_read( $thread_id );
		}

		$has_more = false;

		if ( 0 === $since_id ) {
			// Initial load - only pull the most recent page, not the whole
			// history, so opening a thread with months of messages stays fast.
			$page     = CAPTLC_DB::get_recent_messages( $thread_id, 50 );
			$rows     = $page['messages'];
			$has_more = $page['has_more'];
		} else {
			// Polling for new messages since the last known id - this is
			// always a small delta, so no limit is needed here.
			$rows = CAPTLC_DB::get_messages( $thread_id, $since_id );
		}

		$messages = array();
		foreach ( $rows as $row ) {
			$messages[] = $this->format_message_row( $row );
		}

		// "Other side" typing indicator: agent watches for visitor typing and vice versa.
		$other_sender = $is_agent ? 'visitor' : 'agent';
		$is_typing    = (bool) get_transient( 'captlc_typing_' . $thread_id . '_' . $other_sender );

		// Visitor-facing "seen" tick: true once the agent has read all of the visitor's messages.
		$seen = 0 === CAPTLC_DB::count_unread_for_thread( $thread_id );

		$closed_by     = '';
		$closed_at_gmt = '';
		if ( 'closed' === $thread->status ) {
			$closed_event = CAPTLC_DB::get_latest_activity_event( $thread_id, 'resolved' );
			if ( $closed_event ) {
				$closed_by     = $closed_event->actor_name;
				$closed_at_gmt = get_gmt_from_date( $closed_event->created_at, 'Y-m-d\TH:i:s' ) . 'Z';
			}
		}

		wp_send_json_success(
			array(
				'messages'      => $messages,
				'status'        => $thread->status,
				'typing'        => $is_typing,
				'seen'          => $seen,
				'has_more'      => $has_more,
				'closed_by'     => $closed_by,
				'closed_at_gmt' => $closed_at_gmt,
			)
		);
	}

	/**
	 * Live "who is waiting" summary for the menu badge and pop-up alerts.
	 * Cheap (two indexed queries) and polled by every open admin tab.
	 *
	 * @return void
	 */
	public function get_unread_summary() {
		$this->verify_nonce();
		$this->require_agent();

		// This runs on every admin screen an agent has open, so it doubles
		// as the presence heartbeat: an agent who is online stays online
		// while any wp-admin tab is open, not only the Inbox.
		CAPTLC_DB::touch_agent_presence( get_current_user_id() );

		wp_send_json_success( CAPTLC_DB::get_unread_summary() );
	}

	/**
	 * Returns a fresh nonce for the widget. A cached page can be served for
	 * longer than a nonce lives; the widget calls this once when a request is
	 * rejected for an expired nonce, then retries. A nonce does not grant
	 * access by itself (thread access is checked separately), so handing it
	 * out publicly is safe; the endpoint is rate-limited.
	 *
	 * @return void
	 */
	public function refresh_nonce() {
		self::enforce_rate_limit( 'refresh_nonce', 20, 60 );

		wp_send_json_success( array( 'nonce' => wp_create_nonce( self::NONCE_ACTION ) ) );
	}

	/**
	 * Tells the widget whether any agent is currently online (for the pre-chat status dot).
	 *
	 * @return void
	 */
	public function widget_status() {
		$this->verify_nonce();

		if ( ! $this->is_agent_request() ) {
			self::enforce_rate_limit( 'widget_status', 60, 60 );
		}

		wp_send_json_success(
			array(
				'online' => CAPTLC_DB::is_any_agent_online(),
			)
		);
	}

	/**
	 * Sets a short-lived "is typing" flag for a thread.
	 * Uses a transient instead of a DB table since it is disposable, high-frequency data.
	 *
	 * @return void
	 */
	public function update_typing() {
		$this->verify_nonce();

		if ( ! $this->is_agent_request() ) {
			self::enforce_rate_limit( 'typing', 60, 60, true );
		}

		$thread_id = isset( $_POST['thread_id'] ) ? absint( $_POST['thread_id'] ) : 0;

		if ( ! $thread_id ) {
			wp_send_json_error();
		}

		$thread = CAPTLC_DB::get_thread( $thread_id );

		if ( ! $thread ) {
			wp_send_json_error( null, 404 );
		}

		$this->require_thread_access( $thread );

		$is_agent    = ! $this->is_widget_request() && is_user_logged_in() && CAPTLC_Roles::can_reply( get_current_user_id() );
		$sender_type = $is_agent ? 'agent' : 'visitor';

		set_transient( 'captlc_typing_' . $thread_id . '_' . $sender_type, 1, 5 );

		wp_send_json_success();
	}

	/**
	 * Updates the visitor's current page URL for a thread (called periodically while the widget is open).
	 *
	 * @return void
	 */
	public function update_presence() {
		$this->verify_nonce();

		if ( ! $this->is_agent_request() ) {
			self::enforce_rate_limit( 'presence', 30, 60, true );
		}

		$thread_id = isset( $_POST['thread_id'] ) ? absint( $_POST['thread_id'] ) : 0;
		$url       = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : '';

		if ( ! $thread_id || ! $url ) {
			wp_send_json_error();
		}

		$thread = CAPTLC_DB::get_thread( $thread_id );

		if ( ! $thread ) {
			wp_send_json_error( null, 404 );
		}

		$this->require_thread_access( $thread );

		CAPTLC_DB::update_thread_url( $thread_id, $url );

		wp_send_json_success();
	}

	/**
	 * Returns the thread list for the agent inbox (with unread counts).
	 *
	 * @return void
	 */
	public function get_threads() {
		$this->verify_nonce();
		$this->require_agent();

		// The Inbox shows the most recently active conversations. Older ones
		// stay reachable through History. A specific conversation (opened from
		// a notification or a link) is always included.
		$limit       = isset( $_POST['limit'] ) ? absint( $_POST['limit'] ) : 150; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
		$limit       = max( 20, min( 500, $limit ) );
		$include_id  = isset( $_POST['thread_id'] ) ? absint( $_POST['thread_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$all_threads = CAPTLC_DB::get_threads( '', $limit + 1 );
		$has_more    = count( $all_threads ) > $limit;
		$threads     = $has_more ? array_slice( $all_threads, 0, $limit ) : $all_threads;

		if ( $include_id && ! in_array( $include_id, array_map( 'intval', wp_list_pluck( $threads, 'id' ) ), true ) ) {
			$wanted = CAPTLC_DB::get_thread( $include_id );

			if ( $wanted && empty( $wanted->deleted_at ) ) {
				$threads[] = $wanted;
			}
		}

		$output = array();

		// Unread counts and last-message previews for ALL listed threads in two
		// queries, instead of two queries per thread (this endpoint runs every
		// few seconds for every open Inbox).
		$unread_counts = array();
		$last_messages = array();
		$thread_ids    = array_map( 'intval', wp_list_pluck( $threads, 'id' ) );

		if ( ! empty( $thread_ids ) ) {
			global $wpdb;
			$messages_table = CAPTLC_DB::messages_table();
			$placeholders   = implode( ',', array_fill( 0, count( $thread_ids ), '%d' ) );

			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery -- table name comes from $wpdb->prefix and the IN() list is built only from integer placeholders; all values are bound by prepare().
			$unread_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT thread_id, COUNT(*) AS unread FROM {$messages_table} WHERE sender_type = 'visitor' AND is_read = 0 AND thread_id IN ({$placeholders}) GROUP BY thread_id",
					$thread_ids
				)
			);

			$last_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT m.thread_id, m.message FROM {$messages_table} m INNER JOIN ( SELECT MAX(id) AS id FROM {$messages_table} WHERE thread_id IN ({$placeholders}) GROUP BY thread_id ) latest ON latest.id = m.id",
					$thread_ids
				)
			);
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery

			foreach ( (array) $unread_rows as $row ) {
				$unread_counts[ (int) $row->thread_id ] = (int) $row->unread;
			}

			foreach ( (array) $last_rows as $row ) {
				$last_messages[ (int) $row->thread_id ] = $row->message;
			}
		}

		foreach ( $threads as $thread ) {
			$unread       = isset( $unread_counts[ (int) $thread->id ] ) ? $unread_counts[ (int) $thread->id ] : 0;
			$last_message = isset( $last_messages[ (int) $thread->id ] ) ? $last_messages[ (int) $thread->id ] : '';

			$output[] = array(
				'id'                => (int) $thread->id,
				'visitor_name'      => $thread->visitor_name,
				'visitor_email'     => $thread->visitor_email,
				'status'            => $thread->status,
				'source_url'        => $thread->source_url,
				'browser'           => $thread->browser,
				'device'            => $thread->device,
				'location'          => $thread->location,
				'language'          => $thread->language,
				'assigned_agent_id' => $thread->assigned_agent_id ? (int) $thread->assigned_agent_id : null,
				'is_favorite'       => (bool) $thread->is_favorite,
				'is_blocked'        => (bool) $thread->is_blocked,
				'custom_data'       => self::decode_custom_data( $thread->custom_data ),
				'unread'            => $unread,
				'last_message'      => $last_message ? wp_trim_words( $last_message, 10 ) : '',
				'updated_at'        => $thread->updated_at,
			);
		}

		wp_send_json_success(
			array(
				'threads'  => $output,
				'has_more' => $has_more,
			)
		);
	}

	/**
	 * Closes a chat thread.
	 *
	 * @return void
	 */
	public function close_thread() {
		$this->verify_nonce();
		$this->require_action( 'resolve_reopen' );

		$thread_id = isset( $_POST['thread_id'] ) ? absint( $_POST['thread_id'] ) : 0;

		if ( ! $thread_id ) {
			wp_send_json_error( array( 'message' => __( 'Missing thread.', 'captain-live-chat' ) ) );
		}

		$thread = CAPTLC_DB::get_thread( $thread_id );

		if ( ! $thread ) {
			wp_send_json_error( array( 'message' => __( 'Chat thread not found.', 'captain-live-chat' ) ), 404 );
		}

		CAPTLC_DB::update_thread_status( $thread_id, 'closed' );

		$user = wp_get_current_user();
		CAPTLC_DB::log_activity( $thread_id, 'resolved', 'agent', $user->ID, $user->display_name, 'open', 'closed' );
		$this->add_system_message( $thread_id, __( 'Conversation closed.', 'captain-live-chat' ) );

		CAPTLC_Notifications::maybe_notify_thread_closed( $thread, $user->display_name );

		wp_send_json_success();
	}

	/**
	 * Reopens a previously resolved/closed thread.
	 *
	 * @return void
	 */
	public function reopen_thread() {
		$this->verify_nonce();
		$this->require_action( 'resolve_reopen' );

		$thread_id = isset( $_POST['thread_id'] ) ? absint( $_POST['thread_id'] ) : 0;

		if ( ! $thread_id ) {
			wp_send_json_error( array( 'message' => __( 'Missing thread.', 'captain-live-chat' ) ) );
		}

		if ( ! CAPTLC_DB::get_thread( $thread_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Chat thread not found.', 'captain-live-chat' ) ), 404 );
		}

		CAPTLC_DB::update_thread_status( $thread_id, 'open' );

		$user = wp_get_current_user();
		CAPTLC_DB::log_activity( $thread_id, 'reopened', 'agent', $user->ID, $user->display_name, 'closed', 'open' );
		$this->add_system_message( $thread_id, __( 'Conversation reopened.', 'captain-live-chat' ) );

		wp_send_json_success();
	}

	/**
	 * Returns the audit-trail timeline for a thread - powers the Inbox
	 * "Activity & Tracking" tab (who closed/reopened/assigned it, and when).
	 *
	 * @return void
	 */
	public function get_activity_log() {
		$this->verify_nonce();
		$this->require_agent();

		$thread_id = isset( $_POST['thread_id'] ) ? absint( $_POST['thread_id'] ) : 0;

		if ( ! $thread_id ) {
			wp_send_json_error( array( 'message' => __( 'Missing thread.', 'captain-live-chat' ) ) );
		}

		$rows   = CAPTLC_DB::get_activity_log( $thread_id );
		$events = array();

		foreach ( $rows as $row ) {
			$events[] = $this->format_activity_event( $row );
		}

		wp_send_json_success( array( 'events' => $events ) );
	}

	/**
	 * Maps one raw captlc_activity_log row onto the fields the Inbox's
	 * timeline feed renders directly (author/action/target/icon/...).
	 *
	 * @param object $row Database row.
	 * @return array
	 */
	private function format_activity_event( $row ) {
		$author     = $row->actor_name;
		$action     = $row->event_type;
		$target     = '';
		$icon       = 'memo';
		$node_color = 'brand';
		$category   = 'system';
		$is_bot     = 'system' === $row->actor_type && empty( $row->actor_id );

		switch ( $row->event_type ) {
			case 'session_start':
				$action     = __( 'started the conversation', 'captain-live-chat' );
				$icon       = 'zap';
				$node_color = 'blue';
				$category   = 'system';
				break;

			case 'resolved':
				$action     = __( 'closed this conversation', 'captain-live-chat' );
				$icon       = 'check';
				$node_color = 'emerald';
				$category   = 'status';
				break;

			case 'reopened':
				$action     = __( 'reopened this conversation', 'captain-live-chat' );
				$icon       = 'zap';
				$node_color = 'brand';
				$category   = 'status';
				break;

			case 'assigned':
			case 'reassigned':
				$action     = 'reassigned' === $row->event_type
					? __( 'reassigned this conversation to', 'captain-live-chat' )
					: __( 'assigned this conversation to', 'captain-live-chat' );
				$target     = $row->to_value;
				$icon       = 'transfer';
				$node_color = 'slate';
				$category   = 'assignment';
				break;
		}

		$initials = '';
		if ( $author ) {
			$words = preg_split( '/\s+/', trim( $author ) );
			foreach ( array_slice( $words, 0, 2 ) as $word ) {
				$initials .= mb_substr( $word, 0, 1 );
			}
			$initials = mb_strtoupper( $initials );
		}

		return array(
			'id'              => (int) $row->id,
			'created_at'      => $row->created_at,
			'created_at_gmt'  => get_gmt_from_date( $row->created_at, 'Y-m-d\TH:i:s' ) . 'Z',
			// Pre-formatted using the site's own timezone, matching every
			// other admin-side timestamp in the Inbox.
			'time_label'      => date_i18n( get_option( 'time_format' ), strtotime( $row->created_at ) ),
			'author'          => $author,
			'author_initials' => $initials,
			'author_color'    => 'assignment' === $category ? 'indigo' : ( 'status' === $category ? 'amber' : 'brand' ),
			'is_bot'          => $is_bot,
			'action'          => $action,
			'target'          => $target,
			'target_is_slate' => 'assignment' === $category,
			'category'        => $category,
			'event_type'      => $row->event_type,
			'icon'            => $icon,
			'nodeColor'       => $node_color,
		);
	}

	/**
	 * Toggles the star/favorite flag on a thread.
	 *
	 * @return void
	 */
	public function toggle_favorite() {
		$this->verify_nonce();
		$this->require_agent();

		$thread_id = isset( $_POST['thread_id'] ) ? absint( $_POST['thread_id'] ) : 0;
		$favorite  = isset( $_POST['favorite'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['favorite'] ) );

		if ( ! $thread_id ) {
			wp_send_json_error( array( 'message' => __( 'Missing thread.', 'captain-live-chat' ) ) );
		}

		if ( ! CAPTLC_DB::get_thread( $thread_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Chat thread not found.', 'captain-live-chat' ) ), 404 );
		}

		CAPTLC_DB::set_thread_favorite( $thread_id, $favorite );

		wp_send_json_success();
	}

	/**
	 * Assigns (or unassigns) an agent to a thread. Any agent may reassign -
	 * matches the plugin's existing single-tier "agent" permission model.
	 *
	 * @return void
	 */
	public function assign_agent() {
		$this->verify_nonce();
		$this->require_agent();

		$thread_id = isset( $_POST['thread_id'] ) ? absint( $_POST['thread_id'] ) : 0;
		$agent_id  = isset( $_POST['agent_id'] ) ? absint( $_POST['agent_id'] ) : 0;

		if ( ! $thread_id ) {
			wp_send_json_error( array( 'message' => __( 'Missing thread.', 'captain-live-chat' ) ) );
		}

		$thread_before = CAPTLC_DB::get_thread( $thread_id );

		if ( ! $thread_before ) {
			wp_send_json_error( array( 'message' => __( 'Chat thread not found.', 'captain-live-chat' ) ), 404 );
		}

		// Any agent may claim a conversation nobody owns, take one that is
		// already theirs, or release their own. Anything that touches a
		// conversation owned by SOMEONE ELSE (taking it, reassigning it,
		// unassigning it) or hands it to another agent needs the "assign
		// tickets" permission.
		$current_user_id = get_current_user_id();
		$owner_id        = $thread_before->assigned_agent_id ? (int) $thread_before->assigned_agent_id : 0;
		$owned_by_other  = $owner_id && $owner_id !== $current_user_id;
		$to_other        = $agent_id && $agent_id !== $current_user_id;

		if ( $owned_by_other || $to_other ) {
			$this->require_action( 'assign_tickets' );
		}

		// 0 means "assign to me" wasn't explicit - but an empty agent_id unassigns.
		if ( $agent_id && ! CAPTLC_Roles::can_reply( $agent_id ) ) {
			wp_send_json_error( array( 'message' => __( 'That user is not an agent.', 'captain-live-chat' ) ) );
		}

		$previous_agent = $thread_before->assigned_agent_id ? get_userdata( $thread_before->assigned_agent_id ) : null;
		$new_agent      = $agent_id ? get_userdata( $agent_id ) : null;
		$acting_user    = wp_get_current_user();

		CAPTLC_DB::assign_thread_agent( $thread_id, $agent_id ? $agent_id : null );

		CAPTLC_DB::log_activity(
			$thread_id,
			$previous_agent ? 'reassigned' : 'assigned',
			'agent',
			$acting_user->ID,
			$acting_user->display_name,
			$previous_agent ? $previous_agent->display_name : __( 'Unassigned', 'captain-live-chat' ),
			$new_agent ? $new_agent->display_name : __( 'Unassigned', 'captain-live-chat' )
		);

		// Let the newly assigned agent know - but never notify someone for
		// assigning a ticket to themselves, and never re-notify if the
		// assignment didn't actually change who owns it.
		if ( $new_agent && $new_agent->ID !== $acting_user->ID
			&& ( ! $previous_agent || $previous_agent->ID !== $new_agent->ID ) ) {
			$visitor_label = $thread_before->visitor_name ? $thread_before->visitor_name : __( 'a visitor', 'captain-live-chat' );
			CAPTLC_DB::create_notification(
				$new_agent->ID,
				'assignment',
				$thread_id,
				$acting_user->ID,
				$acting_user->display_name,
				sprintf(
					/* translators: 1: assigning agent's name, 2: visitor name */
					__( '%1$s assigned you a conversation with %2$s', 'captain-live-chat' ),
					$acting_user->display_name,
					$visitor_label
				)
			);
		}

		wp_send_json_success();
	}

	/**
	 * Toggles whether a visitor is blocked from sending further messages.
	 *
	 * @return void
	 */
	public function toggle_block() {
		$this->verify_nonce();
		$this->require_agent();

		$thread_id = isset( $_POST['thread_id'] ) ? absint( $_POST['thread_id'] ) : 0;
		$blocked   = isset( $_POST['blocked'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['blocked'] ) );

		if ( ! $thread_id ) {
			wp_send_json_error( array( 'message' => __( 'Missing thread.', 'captain-live-chat' ) ) );
		}

		if ( ! CAPTLC_DB::get_thread( $thread_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Chat thread not found.', 'captain-live-chat' ) ), 404 );
		}

		CAPTLC_DB::set_thread_blocked( $thread_id, $blocked );

		wp_send_json_success();
	}

	/**
	 * Returns the WooCommerce currency symbol as a plain UTF-8 character
	 * (WooCommerce's own get_woocommerce_currency_symbol() returns an
	 * HTML entity like "&#8377;", meant for direct HTML echo - decoding it
	 * here keeps it correct once it round-trips through JSON into React,
	 * which renders text as literal characters, not HTML).
	 *
	 * @return string
	 */
	private function get_currency_symbol() {
		if ( ! function_exists( 'get_woocommerce_currency_symbol' ) ) {
			return '$';
		}

		return html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Looks up a visitor's WooCommerce order history (by billing email) and,
	 * for visitors matched to a registered WP user, their saved persistent
	 * cart. Returns a graceful "unavailable" shape when WooCommerce isn't
	 * active or the visitor is a guest with no matching account.
	 *
	 * @return void
	 */
	public function get_commerce_data() {
		$this->verify_nonce();
		$this->require_agent();

		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';

		// This lookup is for the visitor of an open conversation. Refuse any
		// other address, so the endpoint cannot be used to read order totals
		// of arbitrary customers.
		if ( $email && ! CAPTLC_DB::thread_email_exists( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'No conversation uses that email address.', 'captain-live-chat' ) ), 403 );
		}

		if ( ! class_exists( 'WooCommerce' ) ) {
			wp_send_json_success(
				array(
					'available' => false,
					'reason'    => __( 'WooCommerce is not active.', 'captain-live-chat' ),
				)
			);
		}

		if ( ! $email ) {
			wp_send_json_success(
				array(
					'available' => true,
					'orders'    => array(
						'count' => 0,
						'total' => 0,
					),
					'cart'      => array(
						'available' => false,
						'reason'    => __( 'No email on file for this visitor.', 'captain-live-chat' ),
					),
					'currency'  => $this->get_currency_symbol(),
				)
			);
		}

		$orders_count = 0;
		$orders_total = 0.0;

		if ( function_exists( 'wc_get_orders' ) ) {
			// Bounded: a customer with thousands of orders must not load them all.
			$orders = wc_get_orders(
				array(
					'billing_email' => $email,
					'limit'         => 200,
					'return'        => 'objects',
				)
			);

			$orders_count = count( $orders );

			foreach ( $orders as $order ) {
				$orders_total += (float) $order->get_total();
			}
		}

		$cart = array(
			'available' => false,
			'reason'    => __( 'This visitor has no matching account, so their in-progress cart can\'t be read.', 'captain-live-chat' ),
		);

		$user = get_user_by( 'email', $email );

		if ( $user ) {
			$saved_cart = get_user_meta( $user->ID, '_woocommerce_persistent_cart_' . get_current_blog_id(), true );

			if ( ! empty( $saved_cart['cart'] ) && is_array( $saved_cart['cart'] ) ) {
				$items = 0;
				$total = 0.0;

				foreach ( $saved_cart['cart'] as $line ) {
					$qty    = isset( $line['quantity'] ) ? (int) $line['quantity'] : 1;
					$items += $qty;

					if ( ! empty( $line['product_id'] ) && function_exists( 'wc_get_product' ) ) {
						$product = wc_get_product( $line['product_id'] );
						if ( $product ) {
							$total += (float) $product->get_price() * $qty;
						}
					}
				}

				$cart = array(
					'available' => true,
					'items'     => $items,
					'total'     => $total,
				);
			} else {
				$cart = array(
					'available' => true,
					'items'     => 0,
					'total'     => 0,
				);
			}
		}

		wp_send_json_success(
			array(
				'available' => true,
				'orders'    => array(
					'count' => $orders_count,
					'total' => $orders_total,
				),
				'cart'      => $cart,
				'currency'  => $this->get_currency_symbol(),
			)
		);
	}

	/**
	 * Marks a thread's visitor messages as read.
	 *
	 * @return void
	 */
	public function mark_read() {
		$this->verify_nonce();
		$this->require_agent();

		$thread_id = isset( $_POST['thread_id'] ) ? absint( $_POST['thread_id'] ) : 0;

		if ( $thread_id ) {
			CAPTLC_DB::mark_thread_read( $thread_id );
		}

		wp_send_json_success();
	}

	/**
	 * Toggles the current agent's online/offline flag.
	 *
	 * @return void
	 */
	public function toggle_agent_status() {
		$this->verify_nonce();
		$this->require_agent();

		$user_id = get_current_user_id();
		$profile = CAPTLC_DB::get_agent_profile( $user_id );

		// "Always"/"Never" are forced states - the manual switch is disabled
		// client-side for those modes, but guard here too against direct calls.
		if ( in_array( $profile['availability_mode'], array( 'always', 'never' ), true ) ) {
			wp_send_json_success( array( 'is_online' => 'always' === $profile['availability_mode'] ) );
		}

		$is_online = isset( $_POST['is_online'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['is_online'] ) );

		// "Custom availability" follows the weekly schedule. The open
		// dashboard's 45-second heartbeat must not push the agent back online
		// outside their hours; it only keeps the freshness stamp current.
		if ( 'custom' === $profile['availability_mode'] && class_exists( 'CAPTLC_Features' ) ) {
			$within = CAPTLC_Features::is_within_schedule();

			if ( null !== $within ) {
				$is_online = $is_online && $within;
			}
		}

		CAPTLC_DB::set_agent_status( $user_id, $is_online );

		wp_send_json_success( array( 'is_online' => $is_online ) );
	}

	/**
	 * Deletes a single message. Agents may only delete their own agent-sent
	 * messages (not visitor messages), keeping a visitor's original wording intact.
	 *
	 * @return void
	 */
	public function delete_message() {
		$this->verify_nonce();
		$this->require_action( 'delete_messages' );

		$message_id = isset( $_POST['message_id'] ) ? absint( $_POST['message_id'] ) : 0;

		if ( ! $message_id ) {
			wp_send_json_error( array( 'message' => __( 'Missing message.', 'captain-live-chat' ) ) );
		}

		$message = CAPTLC_DB::get_message( $message_id );

		if ( ! $message ) {
			wp_send_json_error( array( 'message' => __( 'Message not found.', 'captain-live-chat' ) ) );
		}

		$is_admin = current_user_can( 'manage_options' );

		if ( 'agent' !== $message->sender_type || ( ! $is_admin && get_current_user_id() !== (int) $message->sender_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You can only delete your own messages.', 'captain-live-chat' ) ), 403 );
		}

		CAPTLC_DB::delete_message( $message_id );

		if ( ! empty( $message->attachment_url ) ) {
			CAPTLC_DB::delete_attachment_file( $message->attachment_url );
		}

		wp_send_json_success();
	}

	/**
	 * Dies with an error if the current user is not an allowed chat agent.
	 *
	 * @return void
	 */
	private function require_agent() {
		if ( ! is_user_logged_in() || ! CAPTLC_Roles::can_reply( get_current_user_id() ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to perform this action.', 'captain-live-chat' ) ), 403 );
		}
	}

	/**
	 * Gates one specific action-level permission (resolve/reopen, assign,
	 * delete, …) on top of the base agent check above. Admins always pass.
	 * See CAPTLC_Roles::get_optional_actions() to add a new permission.
	 *
	 * @param string $action Slug from CAPTLC_Roles::get_optional_actions().
	 * @return void
	 */
	private function require_action( $action ) {
		if ( ! is_user_logged_in() || ! CAPTLC_Roles::user_can( get_current_user_id(), $action ) ) {
			$actions = CAPTLC_Roles::get_optional_actions();
			$label   = isset( $actions[ $action ] ) ? $actions[ $action ] : $action;
			wp_send_json_error(
				array(
					'message' => sprintf(
						/* translators: %s: name of the permission, e.g. "Assign conversations to other agents" */
						__( 'You don’t have permission to: %s. Ask an admin to grant it from Profile → Team Access.', 'captain-live-chat' ),
						$label
					),
				),
				403
			);
		}
	}

	/**
	 * Handles file/image upload from visitor widget or agent dashboard.
	 * Uses wp_handle_upload() - stores in standard WP uploads folder.
	 *
	 * @return void
	 */
	public function upload_attachment() {
		$this->verify_nonce();
		if ( ! $this->is_agent_request() ) {
			self::enforce_rate_limit( 'upload', 10, 60, true );
		}

		// The nonce is public (printed on every page), so on its own it proves
		// nothing. An upload must belong to a real conversation the caller
		// owns (visitor_id match) or be sent by an agent from the Inbox -
		// otherwise anyone could use this endpoint as a free file host.
		$thread_id = isset( $_POST['thread_id'] ) ? absint( $_POST['thread_id'] ) : 0;
		$thread    = $thread_id ? CAPTLC_DB::get_thread( $thread_id ) : null;

		if ( ! $thread ) {
			wp_send_json_error( array( 'message' => __( 'Chat thread not found.', 'captain-live-chat' ) ), 403 );
		}

		$this->require_thread_access( $thread );

		if ( ! $this->is_agent_request() ) {
			$client_ip = self::get_client_ip();
			$ip_hash   = ( 'unknown' !== $client_ip && '' !== $client_ip ) ? wp_hash( $client_ip ) : '';

			if ( 1 === (int) $thread->is_blocked || CAPTLC_DB::is_visitor_blocked( $thread->visitor_id, $thread->visitor_email, $ip_hash ) ) {
				wp_send_json_error( array( 'message' => __( 'This conversation is no longer accepting messages.', 'captain-live-chat' ) ), 403 );
			}
		}

		// Daily cap per conversation for visitors, so one chat cannot be used
		// to fill the disk with files.
		$upload_count_key = 'captlc_upl_' . $thread_id;
		$upload_cap       = (int) apply_filters( 'captlc_max_uploads_per_thread_per_day', 20 );

		if ( ! $this->is_agent_request() && $upload_cap > 0 && (int) get_transient( $upload_count_key ) >= $upload_cap ) {
			wp_send_json_error( array( 'message' => __( 'Upload limit reached for this conversation. Please try again tomorrow.', 'captain-live-chat' ) ), 429 );
		}

		if ( empty( $_FILES['captlc_file'] ) || ! is_array( $_FILES['captlc_file'] ) ) {
			wp_send_json_error( array( 'message' => __( 'No file received.', 'captain-live-chat' ) ) );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated below via wp_check_filetype_and_ext(), not trusted as-is.
		$file = $_FILES['captlc_file'];

		if ( ! empty( $file['error'] ) && UPLOAD_ERR_OK !== $file['error'] ) {
			wp_send_json_error( array( 'message' => __( 'Upload failed.', 'captain-live-chat' ) ) );
		}

		// Max attachment size - checked before touching the file at all.
		// Default 3 MB (within the 2-5 MB range); filterable so an admin-side
		// setting can override it later without touching this code.
		$max_size = (int) apply_filters( 'captlc_max_attachment_size', 3 * 1024 * 1024 );
		if ( isset( $file['size'] ) && ( (int) $file['size'] > $max_size || (int) $file['size'] <= 0 ) ) {
			wp_send_json_error(
				array(
					/* translators: %s: maximum file size, e.g. "3 MB" */
					'message' => sprintf( __( 'File too large. Maximum size is %s.', 'captain-live-chat' ), size_format( $max_size ) ),
				)
			);
		}

		// Allowed extensions + MIME types - images + common docs only.
		$allowed_mimes = array(
			'jpg|jpeg' => 'image/jpeg',
			'png'      => 'image/png',
			'gif'      => 'image/gif',
			'webp'     => 'image/webp',
			'pdf'      => 'application/pdf',
		);

		if ( ! function_exists( 'wp_check_filetype_and_ext' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		// The browser-supplied `type` field is client input and easily spoofed
		// (e.g. a renamed .php file sent with type=image/png). Determine the
		// REAL type from the file's actual bytes + extension instead, and
		// reject anything that doesn't match an allowed type.
		$checked = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], $allowed_mimes );

		if ( empty( $checked['ext'] ) || empty( $checked['type'] ) || ! in_array( $checked['type'], $allowed_mimes, true ) ) {
			wp_send_json_error( array( 'message' => __( 'File type not allowed. Allowed: JPG, PNG, GIF, WEBP, PDF.', 'captain-live-chat' ) ) );
		}

		// Extra sanity check for images specifically - confirms the content is
		// a genuine, decodable image and not just bytes that merely pass the
		// MIME sniff (belt-and-braces against crafted polyglot files).
		if ( 0 === strpos( $checked['type'], 'image/' ) && ! @getimagesize( $file['tmp_name'] ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			wp_send_json_error( array( 'message' => __( 'This file does not appear to be a valid image.', 'captain-live-chat' ) ) );
		}

		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		// Force WP's own upload handler to use the verified type/extension
		// (not whatever the browser claimed) and re-restrict to our allowlist
		// as a second, independent layer of defense.
		$file['type'] = $checked['type'];

		// Chat attachments live in their own folder (not the dated Media
		// Library folders), so they can be recognised, cleaned up and never
		// confused with the site's own files.
		$location      = CAPTLC_DB::attachments_location();
		$upload_dir_cb = static function ( $dirs ) use ( $location ) {
			$dirs['path']   = $location['dir'];
			$dirs['url']    = $location['url'];
			$dirs['subdir'] = '/captlc-chat';
			$dirs['error']  = false;

			return $dirs;
		};

		if ( ! is_dir( $location['dir'] ) ) {
			wp_mkdir_p( $location['dir'] );
		}

		if ( is_dir( $location['dir'] ) && ! file_exists( $location['dir'] . '/index.php' ) ) {
			// Stops directory listing on servers that allow it.
			file_put_contents( $location['dir'] . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		if ( is_dir( $location['dir'] ) && ! file_exists( $location['dir'] . '/.htaccess' ) ) {
			// Prevent script execution in uploads directory.
			$htaccess_rules = "# Disable PHP execution\n<FilesMatch \"(?i)\\.(php|phtml|php3|php4|php5|php7|phps|pl|py|cgi|sh)$\">\nOrder Allow,Deny\nDeny from all\n</FilesMatch>\nOptions -Indexes\n";
			file_put_contents( $location['dir'] . '/.htaccess', $htaccess_rules ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		add_filter( 'upload_dir', $upload_dir_cb );

		$uploaded = wp_handle_upload(
			$file,
			array(
				'test_form'                => false,
				'mimes'                    => $allowed_mimes,
				// Prefix a random token so uploaded files in the public
				// uploads folder can't be guessed from the original name.
				'unique_filename_callback' => function ( $dir, $name ) {
					return wp_generate_password( 12, false, false ) . '-' . $name;
				},
			)
		);

		remove_filter( 'upload_dir', $upload_dir_cb );

		if ( isset( $uploaded['error'] ) ) {
			wp_send_json_error( array( 'message' => $uploaded['error'] ) );
		}

		// Remember which conversation this file belongs to (so it cannot be
		// attached to a different one) and count it against the daily cap.
		set_transient( 'captlc_att_' . md5( $uploaded['url'] ), $thread_id, DAY_IN_SECONDS );
		set_transient( $upload_count_key, (int) get_transient( $upload_count_key ) + 1, DAY_IN_SECONDS );

		wp_send_json_success(
			array(
				'url'  => $uploaded['url'],
				'type' => $uploaded['type'],
				'name' => basename( $uploaded['file'] ),
			)
		);
	}

	/**
	 * Saves plugin settings from the React Settings page.
	 * Restricted to users who can manage options (not just agents).
	 *
	 * @return void
	 */
	public function save_settings() {
		$this->verify_nonce();

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'captain-live-chat' ) ), 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce already verified above.
		$raw = wp_unslash( $_POST );

		$saved = CAPTLC_Settings::save_settings( $raw );

		// Telegram fields live in their own option (the bot token is a secret).
		$telegram = isset( $raw['telegram_chat_id'] ) ? CAPTLC_Telegram::save_from_request( $raw ) : CAPTLC_Telegram::get_public_config();

		// Slack / Discord / generic webhook (Settings > Integrations tab).
		$webhooks = isset( $raw['webhooks_present'] ) ? CAPTLC_Webhooks::save_from_request( $raw ) : CAPTLC_Webhooks::get_public_config();

		wp_send_json_success(
			array(
				'settings' => $saved,
				'telegram' => $telegram,
				'webhooks' => $webhooks,
			)
		);
	}

	/**
	 * Saves the seasonal Christmas snow preference immediately (used by both
	 * the Settings toggle and the floating "Hide snow" pill button).
	 *
	 * @return void
	 */
	public function set_christmas_snow() {
		$this->verify_nonce();

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'captain-live-chat' ) ), 403 );
		}

		$disabled = ! empty( $_POST['disabled'] ) ? 1 : 0;
		$saved    = CAPTLC_Settings::save_settings( array( 'disable_christmas_snow' => $disabled ) );

		wp_send_json_success(
			array(
				'disable_christmas_snow' => ! empty( $saved['disable_christmas_snow'] ) ? 1 : 0,
			)
		);
	}

	/**
	 * Saves the "specific users" allow-list and their per-page access from
	 * the Profile → Team Access screen. Admin-only, like save_settings().
	 *
	 * @return void
	 */
	public function save_team_access() {
		$this->verify_nonce();

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'captain-live-chat' ) ), 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce already verified above; user_page_access is JSON-decoded and whitelisted inside CAPTLC_Settings::save_team_access().
		$saved = CAPTLC_Settings::save_team_access( $_POST );

		wp_send_json_success(
			array(
				'settings' => $saved,
				'users'    => CAPTLC_Roles::get_selectable_users(),
			)
		);
	}

	/**
	 * Saves user profile data.
	 *
	 * @return void
	 */
	public function save_profile() {
		$this->verify_nonce();
		$this->require_agent();

		$user_id      = get_current_user_id();
		$display_name = isset( $_POST['display_name'] ) ? sanitize_text_field( wp_unslash( $_POST['display_name'] ) ) : '';

		// Email is intentionally NOT accepted from this form - it's the
		// user's WordPress account email (used for login + as the address
		// notification/reminder emails are sent to), so it's read-only here
		// and can only be changed from the user's native WP profile page.
		// We always resolve it from the DB rather than trust $_POST, so a
		// crafted request can't slip a different address through.
		$current_user = get_userdata( $user_id );
		$user_email   = $current_user ? $current_user->user_email : '';

		if ( empty( $display_name ) || empty( $user_email ) ) {
			wp_send_json_error( array( 'message' => __( 'Name and email are required.', 'captain-live-chat' ) ) );
		}

		if ( ! is_email( $user_email ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid email address.', 'captain-live-chat' ) ) );
		}

		$userdata = array(
			'ID'           => $user_id,
			'display_name' => $display_name,
		);

		$result = wp_update_user( $userdata );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		$valid_availability = array( 'status', 'never', 'always', 'custom' );
		$availability_mode  = isset( $_POST['availability_mode'] ) ? sanitize_text_field( wp_unslash( $_POST['availability_mode'] ) ) : 'status';
		if ( ! in_array( $availability_mode, $valid_availability, true ) ) {
			$availability_mode = 'status';
		}

		// Columns are VARCHAR(2) / VARCHAR(10): validate instead of letting
		// strict-mode MySQL reject the row while we report success.
		$country = isset( $_POST['country'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['country'] ) ) ) : '';
		if ( ! preg_match( '/^[A-Z]{2}$/', $country ) ) {
			$country = '';
		}

		$language = isset( $_POST['preferred_language'] ) ? sanitize_text_field( wp_unslash( $_POST['preferred_language'] ) ) : 'en';
		if ( ! preg_match( '/^[A-Za-z]{2,3}([_-][A-Za-z0-9]{2,4})?$/', $language ) || strlen( $language ) > 10 ) {
			$language = 'en';
		}

		CAPTLC_DB::save_agent_profile(
			$user_id,
			array(
				'company_name'       => isset( $_POST['company_name'] ) ? sanitize_text_field( wp_unslash( $_POST['company_name'] ) ) : '',
				'country'            => $country,
				'address'            => isset( $_POST['address'] ) ? sanitize_textarea_field( wp_unslash( $_POST['address'] ) ) : '',
				'preferred_language' => $language,
				'availability_mode'  => $availability_mode,
			)
		);

		wp_send_json_success(
			array(
				'message' => __( 'Profile updated successfully.', 'captain-live-chat' ),
				'user'    => array(
					'id'         => $user_id,
					'name'       => $display_name,
					'email'      => $user_email,
					'avatar_url' => get_avatar_url( $user_id, array( 'size' => 128 ) ),
				),
				'profile' => CAPTLC_DB::get_agent_profile( $user_id ),
			)
		);
	}

	/**
	 * Visitor request to email chat transcript (Pro).
	 *
	 * @return void
	 */
	public function send_email_transcript() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		$thread_id = isset( $_POST['thread_id'] ) ? absint( $_POST['thread_id'] ) : 0;
		if ( 0 === $thread_id ) {
			wp_send_json_error( array( 'message' => __( 'Missing thread ID.', 'captain-live-chat' ) ), 400 );
		}

		$thread = CAPTLC_DB::get_thread( $thread_id );
		if ( ! $thread ) {
			wp_send_json_error( array( 'message' => __( 'Chat thread not found.', 'captain-live-chat' ) ), 404 );
		}

		$this->require_thread_access( $thread );

		if ( ! class_exists( 'CAPTLC_Pro_Email_Transcript' ) ) {
			wp_send_json_error( array( 'message' => __( 'Email transcript is a Pro feature.', 'captain-live-chat' ) ), 403 );
		}

		if ( ! self::enforce_rate_limit( 'email_transcript_ip', 3, 3600 ) ) {
			wp_send_json_error( array( 'message' => __( 'Too many transcript requests. Please try again later.', 'captain-live-chat' ) ), 429 );
		}

		$transcript_settings = CAPTLC_Pro_Email_Transcript::get_settings();
		if ( ! empty( $transcript_settings['transcript_require_consent'] ) && empty( $_POST['consent'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Please agree to the consent terms to receive your transcript.', 'captain-live-chat' ) ), 400 );
		}

		// Restrict recipient to the thread's own visitor email to prevent email relay / spam abuse.
		if ( ! empty( $thread->visitor_email ) && is_email( $thread->visitor_email ) ) {
			$email = sanitize_email( $thread->visitor_email );
		} else {
			$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
			if ( ! empty( $email ) && is_email( $email ) ) {
				CAPTLC_DB::update_thread( $thread_id, array( 'visitor_email' => $email ) );
			}
		}

		if ( empty( $email ) || ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Please provide a valid email address.', 'captain-live-chat' ) ), 400 );
		}

		$res = CAPTLC_Pro_Email_Transcript::send_transcript( $thread_id, $email, false, '' );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ), 400 );
		}

		wp_send_json_success( array( 'message' => __( 'Transcript sent to your email!', 'captain-live-chat' ) ) );
	}

	/**
	 * Agent request to email chat transcript to an arbitrary email (Pro).
	 *
	 * @return void
	 */
	public function send_email_transcript_admin() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! is_user_logged_in() || ! CAPTLC_Roles::can_reply( get_current_user_id() ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'captain-live-chat' ) ), 403 );
		}

		$thread_id = isset( $_POST['thread_id'] ) ? absint( $_POST['thread_id'] ) : 0;
		if ( 0 === $thread_id ) {
			wp_send_json_error( array( 'message' => __( 'Missing thread ID.', 'captain-live-chat' ) ), 400 );
		}

		$thread = CAPTLC_DB::get_thread( $thread_id );
		if ( ! $thread ) {
			wp_send_json_error( array( 'message' => __( 'Chat thread not found.', 'captain-live-chat' ) ), 404 );
		}

		if ( ! class_exists( 'CAPTLC_Pro_Email_Transcript' ) ) {
			wp_send_json_error( array( 'message' => __( 'Email transcript is a Pro feature.', 'captain-live-chat' ) ), 403 );
		}

		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		if ( empty( $email ) || ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Please provide a valid recipient email.', 'captain-live-chat' ) ), 400 );
		}

		$note = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';

		$res = CAPTLC_Pro_Email_Transcript::send_transcript( $thread_id, $email, true, $note );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ), 400 );
		}

		wp_send_json_success( array( 'message' => __( 'Transcript sent successfully!', 'captain-live-chat' ) ) );
	}
}
// phpcs:enable WordPress.Security.NonceVerification.Missing
