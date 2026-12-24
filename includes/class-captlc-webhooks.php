<?php
/**
 * Webhook-style alerts for new visitor messages: Slack, Discord and a generic
 * JSON webhook (Zapier, Make, n8n, your own server...).
 *
 * Every channel is OFF by default and only contacts the address the site
 * administrator enters. The addresses (and the generic webhook's signing
 * secret) are secrets, so they live in their own non-autoloaded option, are
 * never printed into the admin page, and are write-only after saving.
 *
 * External services (only when enabled by the admin): hooks.slack.com,
 * discord.com, and whatever URL the admin enters for the generic webhook.
 *
 * @package captain-live-chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CAPTLC_Webhooks
 */
class CAPTLC_Webhooks {

	const OPTION_KEY = 'captlc_webhooks';

	/**
	 * Minimum seconds between two alerts for the same conversation and channel.
	 *
	 * @var int
	 */
	const THREAD_RATE_LIMIT = 60;

	/**
	 * Background event that delivers queued alerts.
	 *
	 * @var string
	 */
	const DELIVER_HOOK = 'captlc_webhooks_deliver';

	/**
	 * Channel keys.
	 *
	 * @var string[]
	 */
	const CHANNELS = array( 'slack', 'discord', 'webhook' );

	/**
	 * Alerts waiting to be sent once the visitor's request has finished.
	 *
	 * @var array
	 */
	private static $queue = array();

	/**
	 * Whether the shutdown sender is hooked.
	 *
	 * @var bool
	 */
	private static $hooked = false;

	/**
	 * Registers the admin-only test endpoint.
	 */
	public function __construct() {
		add_action( 'wp_ajax_captlc_test_webhook', array( $this, 'ajax_test' ) );
		add_action( self::DELIVER_HOOK, array( __CLASS__, 'deliver' ) );
	}

	/**
	 * Saved config merged with defaults, for every channel.
	 *
	 * @return array
	 */
	public static function get_config() {
		$saved  = get_option( self::OPTION_KEY, array() );
		$saved  = is_array( $saved ) ? $saved : array();
		$config = array();

		foreach ( self::CHANNELS as $channel ) {
			$config[ $channel ] = wp_parse_args(
				isset( $saved[ $channel ] ) && is_array( $saved[ $channel ] ) ? $saved[ $channel ] : array(),
				array(
					'enabled'    => false,
					'url'        => '',
					'secret'     => '',
					'last_error' => '',
					'last_ok'    => 0,
				)
			);
		}

		return $config;
	}

	/**
	 * Safe-for-browser view of the config: URLs and secrets are never included,
	 * only a masked hint so the admin can recognise what is saved.
	 *
	 * @return array
	 */
	public static function get_public_config() {
		$public = array();

		foreach ( self::get_config() as $channel => $cfg ) {
			$host = '' !== $cfg['url'] ? wp_parse_url( $cfg['url'], PHP_URL_HOST ) : '';

			$public[ $channel ] = array(
				'enabled'     => ! empty( $cfg['enabled'] ),
				'url_set'     => '' !== $cfg['url'],
				'url_hint'    => $host ? $host . '/' . str_repeat( "\xE2\x80\xA2", 8 ) : '',
				'secret_set'  => '' !== $cfg['secret'],
				'last_error'  => $cfg['last_error'],
				'last_ok_ago' => ! empty( $cfg['last_ok'] )
					/* translators: %s: time span such as "5 minutes" */
					? sprintf( __( '%s ago', 'captain-live-chat' ), human_time_diff( (int) $cfg['last_ok'] ) )
					: '',
			);
		}

		return $public;
	}

	/**
	 * Whether a URL is acceptable for a channel.
	 *
	 * @param string $channel Channel key.
	 * @param string $url     URL.
	 * @param bool   $strict  Also resolve the host of a generic webhook (needs DNS).
	 * @return bool
	 */
	public static function is_valid_url( $channel, $url, $strict = true ) {
		switch ( $channel ) {
			case 'slack':
				return (bool) preg_match( '#^https://hooks\.slack\.com/(services|workflows|triggers)/[A-Za-z0-9/_-]+$#', $url );
			case 'discord':
				return (bool) preg_match( '#^https://(?:(?:ptb|canary)\.)?(?:discord|discordapp)\.com/api(?:/v\d+)?/webhooks/\d+/[A-Za-z0-9_-]+$#', $url );
			case 'webhook':
				if ( ! in_array( wp_parse_url( $url, PHP_URL_SCHEME ), array( 'http', 'https' ), true ) || ! wp_parse_url( $url, PHP_URL_HOST ) ) {
					return false;
				}

				return $strict ? (bool) wp_http_validate_url( $url ) : true;
		}

		return false;
	}

	/**
	 * Human name of a channel for messages.
	 *
	 * @param string $channel Channel key.
	 * @return string
	 */
	private static function label( $channel ) {
		$labels = array(
			'slack'   => 'Slack',
			'discord' => 'Discord',
			'webhook' => __( 'Webhook', 'captain-live-chat' ),
		);

		return isset( $labels[ $channel ] ) ? $labels[ $channel ] : $channel;
	}

	/**
	 * Saves the Integrations form, one channel at a time: a channel with a
	 * problem is skipped and reported, the others are still saved.
	 *
	 * An empty URL / secret field keeps what is already stored (write-only).
	 *
	 * @param array $raw Unslashed request data.
	 * @return array Public config, plus an 'error' key (string, all problems joined) when a channel was not saved.
	 */
	public static function save_from_request( $raw ) {
		$config = self::get_config();
		$errors = array();
		$failed = array();

		foreach ( self::CHANNELS as $channel ) {
			if ( ! isset( $raw[ $channel . '_enabled' ] ) ) {
				continue;
			}

			$enabled = ! empty( $raw[ $channel . '_enabled' ] );
			$url     = isset( $raw[ $channel . '_url' ] ) ? trim( sanitize_text_field( $raw[ $channel . '_url' ] ) ) : '';
			$name    = self::label( $channel );
			$error   = '';

			if ( '' !== $url && ! self::is_valid_url( $channel, $url ) ) {
				$error = sprintf(
					/* translators: %s: channel name (Slack, Discord, Webhook) */
					__( '%s URL looks invalid. Copy the full address again.', 'captain-live-chat' ),
					$name
				);

				if ( 'webhook' === $channel ) {
					$error = __( 'Webhook URL is not allowed. Use a full public http(s) address that can be reached from this server.', 'captain-live-chat' );
				}
			} elseif ( $enabled && '' === $url && '' === $config[ $channel ]['url'] ) {
				$error = sprintf(
					/* translators: %s: channel name (Slack, Discord, Webhook) */
					__( 'Enter the %s URL to turn it on.', 'captain-live-chat' ),
					$name
				);
			}

			if ( '' !== $error ) {
				$errors[] = $error;
				$failed[] = $channel;
				continue;
			}

			if ( '' !== $url && $url !== $config[ $channel ]['url'] ) {
				$config[ $channel ]['url']        = $url;
				$config[ $channel ]['last_error'] = '';
			}

			if ( 'webhook' === $channel ) {
				if ( ! empty( $raw['webhook_secret_clear'] ) ) {
					$config[ $channel ]['secret'] = '';
				} elseif ( isset( $raw['webhook_secret'] ) && '' !== trim( (string) $raw['webhook_secret'] ) ) {
					$config[ $channel ]['secret'] = substr( trim( sanitize_text_field( $raw['webhook_secret'] ) ), 0, 128 );
				}
			}

			$config[ $channel ]['enabled'] = $enabled;

			if ( ! $enabled ) {
				$config[ $channel ]['last_error'] = '';
			}
		}

		update_option( self::OPTION_KEY, $config, false );

		$public = self::get_public_config();

		if ( ! empty( $errors ) ) {
			$public['error']  = implode( ' ', $errors );
			$public['failed'] = $failed;
		}

		return $public;
	}

	/**
	 * Queues alerts for every enabled channel. Sending happens on shutdown so a
	 * slow remote service never delays the visitor's chat request.
	 *
	 * @param int    $thread_id    Thread ID.
	 * @param string $visitor_name Visitor display name.
	 * @param string $message      Message text.
	 * @return void
	 */
	public static function maybe_notify_new_message( $thread_id, $visitor_name, $message ) {
		$config  = self::get_config();
		$preview = wp_strip_all_tags( (string) $message );
		$preview = function_exists( 'mb_substr' ) ? mb_substr( $preview, 0, 300 ) : substr( $preview, 0, 300 );
		$preview = '' === trim( $preview ) ? __( '[Attachment]', 'captain-live-chat' ) : $preview;
		$visitor = $visitor_name ? $visitor_name : __( 'Visitor', 'captain-live-chat' );
		$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$link    = admin_url( 'admin.php?page=captain-live-chat' );

		foreach ( self::CHANNELS as $channel ) {
			$cfg = $config[ $channel ];

			if ( empty( $cfg['enabled'] ) || '' === $cfg['url'] ) {
				continue;
			}

			$rate_key = 'captlc_wh_' . $channel . '_' . (int) $thread_id;

			if ( get_transient( $rate_key ) ) {
				// Remember how many messages were folded into the next alert.
				$skipped_key = 'captlc_wh_skipped_' . $channel . '_' . (int) $thread_id;
				set_transient( $skipped_key, (int) get_transient( $skipped_key ) + 1, HOUR_IN_SECONDS );
				continue;
			}

			// Site-wide ceiling per channel so a bot opening many chats cannot flood it.
			$window_key = 'captlc_wh_window_' . $channel;
			$sent_count = (int) get_transient( $window_key );
			$max_alerts = (int) apply_filters( 'captlc_max_webhook_alerts_per_window', 20, $channel );

			if ( $max_alerts > 0 && $sent_count >= $max_alerts ) {
				continue;
			}

			set_transient( $window_key, $sent_count + 1, 10 * MINUTE_IN_SECONDS );
			set_transient( $rate_key, 1, self::THREAD_RATE_LIMIT );

			$skipped_key = 'captlc_wh_skipped_' . $channel . '_' . (int) $thread_id;
			$skipped     = (int) get_transient( $skipped_key );
			$note        = '';

			if ( $skipped > 0 ) {
				delete_transient( $skipped_key );
				$note = sprintf(
					/* translators: %d: number of earlier messages not sent as separate alerts */
					_n( '(+%d earlier message in this chat)', '(+%d earlier messages in this chat)', $skipped, 'captain-live-chat' ),
					$skipped
				);
			}

			self::$queue[] = array(
				'channel' => $channel,
				'text'    => sprintf(
					/* translators: 1: site name, 2: visitor name, 3: message text, 4: dashboard URL */
					__( "New live chat message on %1\$s\n\n%2\$s: %3\$s\n\nReply: %4\$s", 'captain-live-chat' ),
					$site,
					$visitor,
					$preview,
					$link
				) . ( '' !== $note ? "\n\n" . $note : '' ),
				'data'    => array(
					'event'         => 'new_message',
					'site_name'     => $site,
					'site_url'      => home_url( '/' ),
					'thread_id'     => (int) $thread_id,
					'visitor_name'  => $visitor,
					'message'       => $preview,
					'dashboard_url' => $link,
					'sent_at'       => gmdate( 'c' ),
					'earlier_count' => $skipped,
				),
			);
		}

		if ( ! empty( self::$queue ) && ! self::$hooked ) {
			self::$hooked = true;
			add_action( 'shutdown', array( __CLASS__, 'flush_queue' ) );
		}
	}

	/**
	 * Hands the queued alerts over for sending. Runs on shutdown.
	 *
	 * When the server can close the visitor's connection first (PHP-FPM,
	 * LiteSpeed) the alerts are sent right away. Otherwise they go to a
	 * background WP-Cron event, so a slow remote service can never keep the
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
	 * Sends alerts, then stores each channel's delivery state once.
	 *
	 * @param array $job Job with an 'items' list (channel, text, data).
	 * @return void
	 */
	public static function deliver( $job ) {
		if ( ! is_array( $job ) || empty( $job['items'] ) || ! is_array( $job['items'] ) ) {
			return;
		}

		$config  = self::get_config();
		$results = array();

		foreach ( $job['items'] as $item ) {
			if ( empty( $item['channel'] ) || ! in_array( $item['channel'], self::CHANNELS, true ) ) {
				continue;
			}

			$channel = $item['channel'];
			$cfg     = $config[ $channel ];

			if ( empty( $cfg['enabled'] ) ) {
				continue;
			}

			$result = self::send( $channel, $cfg['url'], $cfg['secret'], (string) $item['text'], (array) $item['data'] );

			$results[ $channel ] = is_wp_error( $result ) ? $result->get_error_message() : '';
		}

		$changed = false;

		foreach ( $results as $channel => $error ) {
			if ( '' === $error ) {
				// Refresh "last delivered" at most once a minute to avoid a write per alert.
				if ( time() - (int) $config[ $channel ]['last_ok'] > 60 || '' !== $config[ $channel ]['last_error'] ) {
					$config[ $channel ]['last_ok']    = time();
					$config[ $channel ]['last_error'] = '';
					$changed                          = true;
				}
			} elseif ( $error !== $config[ $channel ]['last_error'] ) {
				$config[ $channel ]['last_error'] = $error;
				$changed                          = true;
			}
		}

		if ( $changed ) {
			update_option( self::OPTION_KEY, $config, false );
		}
	}

	/**
	 * Sends one alert to one channel.
	 *
	 * @param string $channel Channel key.
	 * @param string $url     Destination URL.
	 * @param string $secret  Signing secret (generic webhook only).
	 * @param string $text    Plain text alert (Slack / Discord).
	 * @param array  $data    Structured data (generic webhook).
	 * @return true|WP_Error
	 */
	public static function send( $channel, $url, $secret, $text, $data ) {
		if ( ! in_array( $channel, self::CHANNELS, true ) || ! self::is_valid_url( $channel, $url, false ) ) {
			return new WP_Error( 'captlc_wh_config', __( 'The URL is missing or invalid. Copy the full address again.', 'captain-live-chat' ) );
		}

		$headers = array(
			'Content-Type' => 'application/json; charset=utf-8',
			'User-Agent'   => 'CaptainLiveChat/' . ( defined( 'CAPTLC_VERSION' ) ? CAPTLC_VERSION : '1' ),
		);

		if ( 'slack' === $channel ) {
			// Slack treats &, < and > as markup: escape them so visitor text can never ping channels or build links.
			$body = array(
				'text'         => str_replace( array( '&', '<', '>' ), array( '&amp;', '&lt;', '&gt;' ), $text ),
				'mrkdwn'       => false,
				'unfurl_links' => false,
				'unfurl_media' => false,
			);
		} elseif ( 'discord' === $channel ) {
			$body = array(
				'content'          => function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 1900 ) : substr( $text, 0, 1900 ),
				// Never let visitor text trigger @everyone / @role pings.
				'allowed_mentions' => array( 'parse' => array() ),
				// 4 = suppress link embeds, so a link in visitor text never expands in the channel.
				'flags'            => 4,
			);
		} else {
			$body                      = $data;
			$headers['X-Captlc-Event'] = isset( $data['event'] ) ? $data['event'] : 'new_message';
		}

		$json = wp_json_encode( $body );

		if ( 'webhook' === $channel && '' !== $secret ) {
			$headers['X-Captlc-Signature'] = 'sha256=' . hash_hmac( 'sha256', $json, $secret );
		}

		// The "safe" variant refuses private / local addresses (no SSRF into the host's network).
		$response = wp_safe_remote_post(
			$url,
			array(
				'timeout'     => 6,
				'redirection' => 0,
				'headers'     => $headers,
				'body'        => $json,
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'captlc_wh_http',
				sprintf(
					/* translators: %s: channel name */
					__( 'Could not reach %s. Check the URL (a generic webhook must be a public address) and that your server allows outgoing connections.', 'captain-live-chat' ),
					self::label( $channel )
				)
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( $code >= 200 && $code < 300 ) {
			return true;
		}

		return new WP_Error(
			'captlc_wh_api',
			sprintf(
				/* translators: 1: channel name, 2: HTTP status code */
				__( '%1$s refused the message (HTTP %2$d). Check the URL.', 'captain-live-chat' ),
				self::label( $channel ),
				$code
			)
		);
	}

	/**
	 * Admin-only: sends a test alert using the values currently typed in the
	 * form (a blank URL / secret falls back to the saved one).
	 *
	 * @return void
	 */
	public function ajax_test() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'captain-live-chat' ) ), 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
		$channel = isset( $_POST['channel'] ) ? sanitize_key( wp_unslash( $_POST['channel'] ) ) : '';

		if ( ! in_array( $channel, self::CHANNELS, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown channel.', 'captain-live-chat' ) ) );
		}

		$config = self::get_config();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
		$url = isset( $_POST['url'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['url'] ) ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
		$secret = isset( $_POST['secret'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['secret'] ) ) ) : '';

		if ( '' === $url ) {
			$url = $config[ $channel ]['url'];
		}

		if ( '' === $secret ) {
			$secret = $config[ $channel ]['secret'];
		}

		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$text = sprintf(
			/* translators: %s: site name */
			__( 'Test message from Captain Live Chat on %s. Alerts are working.', 'captain-live-chat' ),
			$site
		);

		$result = self::send(
			$channel,
			$url,
			$secret,
			$text,
			array(
				'event'     => 'test',
				'site_name' => $site,
				'site_url'  => home_url( '/' ),
				'message'   => $text,
				'sent_at'   => gmdate( 'c' ),
			)
		);

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		// A working test means any earlier delivery error for the saved URL is outdated.
		if ( $url === $config[ $channel ]['url'] && '' !== $config[ $channel ]['last_error'] ) {
			$config[ $channel ]['last_error'] = '';
			$config[ $channel ]['last_ok']    = time();
			update_option( self::OPTION_KEY, $config, false );
		}

		wp_send_json_success( array( 'message' => __( 'Test message sent.', 'captain-live-chat' ) ) );
	}
}
