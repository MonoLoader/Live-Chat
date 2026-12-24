<?php
/**
 * Telegram alerts: sends a short message to the site owner's Telegram chat
 * whenever a visitor sends a new live chat message, so it shows up on the
 * phone as a normal push notification.
 *
 * The bot token is kept in its own non-autoloaded option (never in the
 * `captlc_settings` option, which is printed to every agent's browser) and is
 * never sent back to the browser after it is saved.
 *
 * External service: https://api.telegram.org (Telegram Bot API), only called
 * when the site admin turns this feature on and enters their own bot token.
 *
 * @package captain-live-chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CAPTLC_Telegram
 */
class CAPTLC_Telegram {

	const OPTION_KEY = 'captlc_telegram';

	/**
	 * Minimum seconds between two Telegram alerts for the same conversation.
	 *
	 * @var int
	 */
	const THREAD_RATE_LIMIT = 60;

	/**
	 * Background event that delivers queued alerts.
	 *
	 * @var string
	 */
	const DELIVER_HOOK = 'captlc_telegram_deliver';

	/**
	 * Messages waiting to be sent after the visitor's request has finished.
	 *
	 * @var array
	 */
	private static $queue = array();

	/**
	 * Whether the shutdown sender has been hooked already.
	 *
	 * @var bool
	 */
	private static $hooked = false;

	/**
	 * Registers the admin-only test endpoint.
	 */
	public function __construct() {
		add_action( 'wp_ajax_captlc_test_telegram', array( $this, 'ajax_test' ) );
		add_action( self::DELIVER_HOOK, array( __CLASS__, 'deliver' ) );
	}

	/**
	 * Returns the saved config merged with defaults.
	 *
	 * @return array
	 */
	public static function get_config() {
		$saved = get_option( self::OPTION_KEY, array() );

		return wp_parse_args(
			is_array( $saved ) ? $saved : array(),
			array(
				'enabled'    => false,
				'bot_token'  => '',
				'chat_id'    => '',
				'last_error' => '',
				'bot_username' => '',
			)
		);
	}

	/**
	 * Safe-for-browser view of the config: the token itself is never included.
	 *
	 * @return array
	 */
	public static function get_public_config() {
		$config = self::get_config();

		// The part of the token before the colon is the bot's public numeric id,
		// safe to show; the secret half is never sent to the browser.
		$token_hint = '' !== $config['bot_token'] ? strtok( $config['bot_token'], ':' ) . ':' . str_repeat( "\xE2\x80\xA2", 10 ) : '';

		return array(
			'enabled'      => ! empty( $config['enabled'] ),
			'token_set'    => '' !== $config['bot_token'],
			'token_hint'   => $token_hint,
			'bot_username' => $config['bot_username'],
			'chat_id'      => $config['chat_id'],
			'last_error'   => $config['last_error'],
		);
	}

	/**
	 * Whether a bot token has the format BotFather hands out.
	 *
	 * @param string $token Token.
	 * @return bool
	 */
	public static function is_valid_token( $token ) {
		return (bool) preg_match( '/^\d{5,}:[A-Za-z0-9_-]{30,}$/', $token );
	}

	/**
	 * Whether a chat ID is a numeric id (users, groups) or a @channelname.
	 *
	 * @param string $chat_id Chat ID.
	 * @return bool
	 */
	public static function is_valid_chat_id( $chat_id ) {
		return (bool) preg_match( '/^(-?\d{3,20}|@[A-Za-z][A-Za-z0-9_]{4,31})$/', $chat_id );
	}

	/**
	 * Asks Telegram who the token belongs to (getMe). Proves the token works.
	 *
	 * @param string $token Bot token.
	 * @return string|WP_Error The bot's @username, or an error: 'captlc_tg_auth'
	 *                         when Telegram rejects the token, 'captlc_tg_http' when
	 *                         Telegram could not be reached at all.
	 */
	public static function verify_token( $token ) {
		$response = wp_remote_get( 'https://api.telegram.org/bot' . $token . '/getMe', array( 'timeout' => 8 ) );

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'captlc_tg_http', __( 'Could not reach Telegram. Check that your server allows outgoing connections.', 'captain-live-chat' ) );
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 === (int) wp_remote_retrieve_response_code( $response ) && is_array( $body ) && ! empty( $body['ok'] ) ) {
			return isset( $body['result']['username'] ) ? sanitize_text_field( $body['result']['username'] ) : '';
		}

		return new WP_Error( 'captlc_tg_auth', __( 'Telegram rejected this bot token. Copy it again from @BotFather.', 'captain-live-chat' ) );
	}

	/**
	 * Saves the Telegram fields from the Settings form. An empty token field
	 * keeps the token that is already stored (the token is write-only).
	 *
	 * Nothing is saved when the input is invalid; a readable error is returned
	 * instead, so the Settings page can show it and keep the switch as typed.
	 *
	 * @param array $raw Unslashed request data.
	 * @return array Public config, plus an 'error' key (string) when nothing was saved.
	 */
	public static function save_from_request( $raw ) {
		$config  = self::get_config();
		$enabled = ! empty( $raw['telegram_enabled'] );

		$token = isset( $raw['telegram_bot_token'] ) ? trim( sanitize_text_field( $raw['telegram_bot_token'] ) ) : '';
		// Accept a token pasted as part of the API link ("bot123:AA...").
		$token   = preg_replace( '/^bot(?=\d)/i', '', $token );
		$chat_id = isset( $raw['telegram_chat_id'] ) ? preg_replace( '/\s+/', '', sanitize_text_field( $raw['telegram_chat_id'] ) ) : '';

		$error = '';

		if ( '' !== $token && ! self::is_valid_token( $token ) ) {
			$error = __( 'Telegram bot token looks invalid. It should look like 123456789:AAxxxxxxxx (copy it from @BotFather).', 'captain-live-chat' );
		} elseif ( $enabled && '' === $token && '' === $config['bot_token'] ) {
			$error = __( 'Enter your Telegram bot token to turn on Telegram alerts.', 'captain-live-chat' );
		} elseif ( $enabled && '' === $chat_id ) {
			$error = __( 'Enter your Telegram Chat ID to turn on Telegram alerts.', 'captain-live-chat' );
		} elseif ( '' !== $chat_id && ! self::is_valid_chat_id( $chat_id ) ) {
			$error = __( 'Telegram Chat ID looks invalid. It should be a number such as 123456789.', 'captain-live-chat' );
		}

		if ( '' !== $error ) {
			$public          = self::get_public_config();
			$public['error'] = $error;

			return $public;
		}

		// A new token is checked with Telegram before it is stored, so a wrong
		// token is reported now instead of failing silently on the first alert.
		if ( '' !== $token && ( $token !== $config['bot_token'] || '' === $config['bot_username'] ) ) {
			$username = self::verify_token( $token );

			if ( is_wp_error( $username ) && 'captlc_tg_auth' === $username->get_error_code() ) {
				$public          = self::get_public_config();
				$public['error'] = $username->get_error_message();

				return $public;
			}

			$config['bot_token']    = $token;
			$config['bot_username'] = is_wp_error( $username ) ? '' : $username;
			$config['last_error']   = '';
		}

		$config['chat_id'] = $chat_id;
		$config['enabled'] = $enabled;

		if ( ! $enabled ) {
			$config['last_error'] = '';
		}

		update_option( self::OPTION_KEY, $config, false );

		return self::get_public_config();
	}

	/**
	 * Queues a Telegram alert for a new visitor message. Sending happens on
	 * shutdown so a slow Telegram API never delays the visitor's chat request.
	 *
	 * @param int    $thread_id    Thread ID.
	 * @param string $visitor_name Visitor display name.
	 * @param string $message      Message text.
	 * @return void
	 */
	public static function maybe_notify_new_message( $thread_id, $visitor_name, $message ) {
		$config = self::get_config();

		if ( empty( $config['enabled'] ) || '' === $config['bot_token'] || '' === $config['chat_id'] ) {
			return;
		}

		$rate_key = 'captlc_tg_sent_' . (int) $thread_id;

		if ( get_transient( $rate_key ) ) {
			// Remember how many messages were folded into the next alert.
			$skipped_key = 'captlc_tg_skipped_' . (int) $thread_id;
			set_transient( $skipped_key, (int) get_transient( $skipped_key ) + 1, HOUR_IN_SECONDS );
			return;
		}

		// Site-wide ceiling so a bot opening many chats cannot flood the phone.
		$window_key = 'captlc_tg_window';
		$sent_count = (int) get_transient( $window_key );
		$max_alerts = (int) apply_filters( 'captlc_max_telegram_alerts_per_window', 20 );

		if ( $max_alerts > 0 && $sent_count >= $max_alerts ) {
			return;
		}

		set_transient( $window_key, $sent_count + 1, 10 * MINUTE_IN_SECONDS );
		set_transient( $rate_key, 1, self::THREAD_RATE_LIMIT );

		$preview = wp_strip_all_tags( (string) $message );
		$preview = function_exists( 'mb_substr' ) ? mb_substr( $preview, 0, 300 ) : substr( $preview, 0, 300 );

		if ( '' === trim( $preview ) ) {
			$preview = __( '[Attachment]', 'captain-live-chat' );
		}

		$text = sprintf(
			/* translators: 1: site name, 2: visitor name, 3: message text, 4: dashboard URL */
			__( "New live chat message on %1\$s\n\n%2\$s: %3\$s\n\nReply: %4\$s", 'captain-live-chat' ),
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			$visitor_name ? $visitor_name : __( 'Visitor', 'captain-live-chat' ),
			$preview,
			admin_url( 'admin.php?page=captain-live-chat' )
		);

		$skipped_key = 'captlc_tg_skipped_' . (int) $thread_id;
		$skipped     = (int) get_transient( $skipped_key );

		if ( $skipped > 0 ) {
			delete_transient( $skipped_key );
			$text .= "\n\n" . sprintf(
				/* translators: %d: number of earlier messages not sent as separate alerts */
				_n( '(+%d earlier message in this chat)', '(+%d earlier messages in this chat)', $skipped, 'captain-live-chat' ),
				$skipped
			);
		}

		self::$queue[] = $text;

		if ( ! self::$hooked ) {
			self::$hooked = true;
			add_action( 'shutdown', array( __CLASS__, 'flush_queue' ) );
		}
	}

	/**
	 * Hands the queued alerts over for sending. Runs on shutdown.
	 *
	 * When the server can close the visitor's connection first (PHP-FPM,
	 * LiteSpeed) the alerts are sent right away. Otherwise they are handed to a
	 * background WP-Cron event, so a slow Telegram API can never keep the
	 * visitor's chat request waiting.
	 *
	 * @return void
	 */
	public static function flush_queue() {
		$items       = self::$queue;
		self::$queue = array();

		if ( empty( $items ) ) {
			return;
		}

		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		} elseif ( function_exists( 'litespeed_finish_request' ) ) {
			litespeed_finish_request();
		} elseif ( ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) ) {
			$scheduled = wp_schedule_single_event( time(), self::DELIVER_HOOK, array( array( 'id' => wp_generate_uuid4(), 'items' => $items ) ) );

			if ( $scheduled ) {
				spawn_cron();
				return;
			}
		}

		self::deliver( array( 'items' => $items ) );
	}

	/**
	 * Sends alerts and records the delivery state. Runs in the background.
	 *
	 * @param array $job Job with an 'items' list of message texts.
	 * @return void
	 */
	public static function deliver( $job ) {
		if ( ! is_array( $job ) || empty( $job['items'] ) || ! is_array( $job['items'] ) ) {
			return;
		}

		$config = self::get_config();

		if ( empty( $config['enabled'] ) ) {
			return;
		}

		$error = '';

		foreach ( $job['items'] as $text ) {
			$result = self::send( $config['bot_token'], $config['chat_id'], (string) $text );

			if ( is_wp_error( $result ) ) {
				$error = $result->get_error_message();
			}
		}

		// Only write when the state changes, to avoid an option write per alert.
		if ( $error !== $config['last_error'] ) {
			$config['last_error'] = $error;
			update_option( self::OPTION_KEY, $config, false );
		}
	}

	/**
	 * Calls the Telegram Bot API sendMessage method.
	 *
	 * @param string $token   Bot token.
	 * @param string $chat_id Chat ID.
	 * @param string $text    Plain text to send.
	 * @return true|WP_Error
	 */
	public static function send( $token, $chat_id, $text ) {
		if ( ! self::is_valid_token( $token ) || ! self::is_valid_chat_id( $chat_id ) ) {
			return new WP_Error( 'captlc_tg_config', __( 'Telegram bot token or chat ID is missing or invalid.', 'captain-live-chat' ) );
		}

		$response = wp_remote_post(
			'https://api.telegram.org/bot' . $token . '/sendMessage',
			array(
				'timeout' => 6,
				'body'    => array(
					'chat_id'                  => $chat_id,
					'text'                     => $text,
					'disable_web_page_preview' => 'true',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'captlc_tg_http', __( 'Could not reach Telegram. Check that your server allows outgoing connections.', 'captain-live-chat' ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( 200 === $code ) {
			return true;
		}

		$body        = json_decode( wp_remote_retrieve_body( $response ), true );
		$description = is_array( $body ) && ! empty( $body['description'] ) ? sanitize_text_field( $body['description'] ) : '';

		return new WP_Error(
			'captlc_tg_api',
			sprintf(
				/* translators: 1: HTTP status code, 2: error text from Telegram */
				__( 'Telegram refused the message (%1$d): %2$s', 'captain-live-chat' ),
				$code,
				$description
			)
		);
	}

	/**
	 * Admin-only: sends a test message using the values currently typed in the
	 * form (a blank token falls back to the saved one).
	 *
	 * @return void
	 */
	public function ajax_test() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'captain-live-chat' ) ), 403 );
		}

		$config = self::get_config();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
		$token = isset( $_POST['telegram_bot_token'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['telegram_bot_token'] ) ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
		$chat_id = isset( $_POST['telegram_chat_id'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['telegram_chat_id'] ) ) ) : '';

		$token   = preg_replace( '/^bot(?=\\d)/i', '', $token );
		$chat_id = preg_replace( '/\\s+/', '', $chat_id );

		if ( '' === $token ) {
			$token = $config['bot_token'];
		}

		$result = self::send(
			$token,
			$chat_id,
			sprintf(
				/* translators: %s: site name */
				__( 'Test message from Captain Live Chat on %s. Telegram alerts are working.', 'captain-live-chat' ),
				wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES )
			)
		);

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		// A working test means any earlier delivery error is outdated.
		if ( '' !== $config['last_error'] && $token === $config['bot_token'] ) {
			$config['last_error'] = '';
			update_option( self::OPTION_KEY, $config, false );
		}

		wp_send_json_success(
			array(
				'message' => __( 'Test message sent. Check Telegram.', 'captain-live-chat' ),
				'cleared' => '' === $config['last_error'],
			)
		);
	}
}
