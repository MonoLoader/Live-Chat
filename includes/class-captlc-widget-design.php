<?php
/**
 * Widget Designer - stores visual customisation settings for the frontend widget.
 *
 * @package captain-live-chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CAPTLC_Widget_Design
 */
class CAPTLC_Widget_Design {

	const OPTION_KEY = 'captlc_widget_design';

	/**
	 * Background event that clears page caches after a design change.
	 *
	 * @var string
	 */
	const PURGE_HOOK = 'captlc_purge_page_caches';

	/**
	 * Registers AJAX hooks.
	 *
	 * @return void
	 */
	public function __construct() {
		add_action( 'wp_ajax_captlc_get_widget_design', array( $this, 'get_design' ) );
		add_action( 'wp_ajax_captlc_save_widget_design', array( $this, 'save_design' ) );
		add_action( 'wp_ajax_captlc_search_display_content', array( $this, 'search_display_content' ) );
		add_action( 'wp_ajax_captlc_set_widget_enabled', array( $this, 'set_widget_enabled' ) );
		add_action( 'wp_ajax_captlc_set_active_widget', array( $this, 'set_active_widget' ) );
		add_action( 'wp_ajax_captlc_create_widget', array( $this, 'create_widget' ) );
		add_action( 'wp_ajax_captlc_delete_widget', array( $this, 'delete_widget' ) );
		add_action( self::PURGE_HOOK, array( __CLASS__, 'run_cache_purge' ) );
	}

	/**
	 * Turns the chat widget on or off on the website, without touching any
	 * other (possibly unsaved) design setting. Used by the quick switch in
	 * the Widget Settings header and the "widget is off" notice in the Inbox.
	 *
	 * @return void
	 */
	public function set_widget_enabled() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'captain-live-chat' ) ), 403 );
		}

		$enabled = isset( $_POST['enabled'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['enabled'] ) );
		$saved   = self::get_raw_option();

		foreach ( $saved['widgets'] as $index => $widget ) {
			$is_active = ( ! empty( $saved['active_id'] ) && isset( $widget['id'] ) && $widget['id'] === $saved['active_id'] )
				|| ( empty( $saved['active_id'] ) && ! empty( $widget['active'] ) );

			if ( $is_active ) {
				$saved['widgets'][ $index ]['widget_enabled'] = $enabled;
				break;
			}
		}

		// No widget matched the active id: the first one is the live widget
		// (same fallback as get_settings()).
		if ( ! isset( $is_active ) || ! $is_active ) {
			if ( isset( $saved['widgets'][0] ) ) {
				$saved['widgets'][0]['widget_enabled'] = $enabled;
			}
		}

		update_option( self::OPTION_KEY, $saved );
		self::purge_page_caches();

		wp_send_json_success( array( 'enabled' => CAPTLC_Settings::is_widget_enabled() ) );
	}

	/**
	 * Returns current widget design settings (full multi-widget payload).
	 *
	 * @return void
	 */
	public function get_design() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );

		if ( ! is_user_logged_in() || ! CAPTLC_Roles::can_reply( get_current_user_id() ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'captain-live-chat' ) ), 403 );
		}

		wp_send_json_success( array( 'design' => self::get_raw_option() ) );
	}

	/**
	 * Saves widget design settings.
	 *
	 * @return void
	 */
	public function save_design() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'captain-live-chat' ) ), 403 );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, every field is sanitized one by one below.
		$raw  = isset( $_POST['design'] ) ? wp_unslash( $_POST['design'] ) : '{}';
		$data = is_string( $raw ) ? json_decode( $raw, true ) : null;

		if ( ! is_array( $data ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid data.', 'captain-live-chat' ) ) );
		}

		// Handle multi-widget save format.
		if ( isset( $data['widgets'] ) && is_array( $data['widgets'] ) ) {
			$sanitized_widgets = array();
			foreach ( $data['widgets'] as $w ) {
				if ( ! is_array( $w ) ) {
					continue;
				}
				$w_id = isset( $w['id'] ) ? sanitize_key( $w['id'] ) : '';
				$is_active = ( ! empty( $w['active'] ) || ( ! empty( $data['active_id'] ) && strtolower( $w_id ) === strtolower( $data['active_id'] ) ) );

				$livechat_enabled = ! isset( $w['livechat_enabled'] ) || (bool) $w['livechat_enabled'];
				$raw_channels     = isset( $w['channels'] ) && is_array( $w['channels'] ) ? $w['channels'] : array();
				$clean_channels   = class_exists( 'CAPTLC_Chat_Buttons' ) ? CAPTLC_Chat_Buttons::sanitize_settings( $raw_channels ) : array();

				// In-panel requires Live Chat: coerce to speed_dial if live chat is disabled.
				if ( ! $livechat_enabled && isset( $clean_channels['mode'] ) && 'in_panel' === $clean_channels['mode'] ) {
					$clean_channels['mode'] = 'speed_dial';
				}

				// At least one switch must be ON. If both are false, force livechat_enabled = true.
				if ( ! $livechat_enabled && empty( $clean_channels['enabled'] ) ) {
					$livechat_enabled = true;
				}

				$sanitized_widgets[] = array(
					'id'                     => $w_id,
					'name'                   => isset( $w['name'] ) ? sanitize_text_field( $w['name'] ) : '',
					'active'                 => $is_active,
					'is_default'             => 'widget-default' === $w_id || ! empty( $w['is_default'] ),
					'created_at'             => isset( $w['created_at'] ) ? sanitize_text_field( $w['created_at'] ) : current_time( 'mysql' ),
					'widget_enabled'         => isset( $w['widget_enabled'] ) ? (bool) $w['widget_enabled'] : ( $is_active ? true : false ),
					'livechat_enabled'       => $livechat_enabled,
					'channels'               => $clean_channels,
					'accent_color'           => isset( $w['accent_color'] ) ? sanitize_hex_color( $w['accent_color'] ) : '#2f6ef0',
					'button_style'           => isset( $w['button_style'] ) ? sanitize_key( $w['button_style'] ) : 'bubble',
					'button_icon'            => isset( $w['button_icon'] ) ? sanitize_key( $w['button_icon'] ) : 'chat1',
					'button_icon_custom_url' => isset( $w['button_icon_custom_url'] ) ? esc_url_raw( $w['button_icon_custom_url'] ) : '',
					'position'               => isset( $w['position'] ) ? sanitize_key( $w['position'] ) : 'right',
					'widget_size'            => in_array( ( isset( $w['widget_size'] ) ? $w['widget_size'] : '' ), array( 'default', 'large' ), true ) ? $w['widget_size'] : 'default',
					'welcome_title'          => isset( $w['welcome_title'] ) ? sanitize_text_field( $w['welcome_title'] ) : '',
					'welcome_subtitle'       => isset( $w['welcome_subtitle'] ) ? sanitize_text_field( $w['welcome_subtitle'] ) : '',
					'welcome_message'        => isset( $w['welcome_message'] ) ? sanitize_text_field( $w['welcome_message'] ) : '',
					'show_avatar'            => isset( $w['show_avatar'] ) ? (bool) $w['show_avatar'] : true,
					'avatar_initials'        => isset( $w['avatar_initials'] ) ? sanitize_text_field( $w['avatar_initials'] ) : 'A',
					'avatar_bg_color'        => isset( $w['avatar_bg_color'] ) ? sanitize_hex_color( $w['avatar_bg_color'] ) : '#9ca3af',
					'avatar_image_url'       => isset( $w['avatar_image_url'] ) ? esc_url_raw( $w['avatar_image_url'] ) : '',
					'placeholder_text'       => isset( $w['placeholder_text'] ) ? sanitize_text_field( $w['placeholder_text'] ) : '',
					'visitor_bubble_color'   => isset( $w['visitor_bubble_color'] ) ? sanitize_hex_color( $w['visitor_bubble_color'] ) : '#2f6ef0',
					'agent_bubble_color'     => isset( $w['agent_bubble_color'] ) ? sanitize_hex_color( $w['agent_bubble_color'] ) : '#f0f2f5',
					'show_thread_avatar'     => isset( $w['show_thread_avatar'] ) ? (bool) $w['show_thread_avatar'] : true,
					'show_timestamps'        => isset( $w['show_timestamps'] ) ? (bool) $w['show_timestamps'] : true,
					'template'               => in_array( ( isset( $w['template'] ) ? sanitize_key( $w['template'] ) : '' ), array( 'classic', 'gleap', 'faq_hub' ), true ) ? sanitize_key( $w['template'] ) : 'classic',
					'action_cards'           => isset( $w['action_cards'] ) ? self::sanitize_action_cards( $w['action_cards'] ) : self::default_action_cards(),
					'chat_style'             => ( isset( $w['chat_style'] ) && 'modern' === $w['chat_style'] ) ? 'modern' : 'classic',
					'offline_message'        => isset( $w['offline_message'] ) ? sanitize_textarea_field( $w['offline_message'] ) : '',
					'offline_title'          => isset( $w['offline_title'] ) ? sanitize_text_field( $w['offline_title'] ) : __( 'Offline', 'captain-live-chat' ),
					'offline_subtitle'       => isset( $w['offline_subtitle'] ) ? sanitize_text_field( $w['offline_subtitle'] ) : __( 'We are currently offline', 'captain-live-chat' ),
					'offline_collect_name'   => isset( $w['offline_collect_name'] ) ? (bool) $w['offline_collect_name'] : true,
					'offline_collect_email'  => isset( $w['offline_collect_email'] ) ? (bool) $w['offline_collect_email'] : true,
					'offline_btn_text'       => isset( $w['offline_btn_text'] ) ? sanitize_text_field( $w['offline_btn_text'] ) : __( 'Send Message', 'captain-live-chat' ),
					'offline_auto_detect'    => isset( $w['offline_auto_detect'] ) ? (bool) $w['offline_auto_detect'] : true,
					'offline_notice_banner'  => isset( $w['offline_notice_banner'] ) ? (bool) $w['offline_notice_banner'] : true,
					'faq_title'              => isset( $w['faq_title'] ) ? sanitize_text_field( $w['faq_title'] ) : __( 'Help & FAQs', 'captain-live-chat' ),
					'faq_badge'              => isset( $w['faq_badge'] ) ? sanitize_text_field( $w['faq_badge'] ) : __( 'Instant Help', 'captain-live-chat' ),
					'poll_interval_ms'       => self::clamp_poll_interval( isset( $w['poll_interval_ms'] ) ? $w['poll_interval_ms'] : 3000 ),
					'visibility'             => self::sanitize_visibility( isset( $w['visibility'] ) ? $w['visibility'] : array() ),
					'team_avatars'           => isset( $w['team_avatars'] ) && is_array( $w['team_avatars'] )
						? array_values( array_slice( array_map( 'esc_url_raw', $w['team_avatars'] ), 0, 3 ) )
						: array(),
					'team_avatar_names'      => isset( $w['team_avatar_names'] ) && is_array( $w['team_avatar_names'] )
						? array_values( array_slice( array_map( 'sanitize_text_field', $w['team_avatar_names'] ), 0, 3 ) )
						: array( 'A', 'B', 'C' ),
					'gradient_start'         => isset( $w['gradient_start'] ) && ! empty( $w['gradient_start'] ) ? sanitize_hex_color( $w['gradient_start'] ) : '#000000',
					'gradient_end'           => isset( $w['gradient_end'] ) && ! empty( $w['gradient_end'] ) ? sanitize_hex_color( $w['gradient_end'] ) : '#ffffff',
					'enable_gradient'        => ! isset( $w['enable_gradient'] ) || (bool) $w['enable_gradient'],
					'brand_logo_url'         => isset( $w['brand_logo_url'] ) ? esc_url_raw( $w['brand_logo_url'] ) : '',
					'bottom_nav'             => isset( $w['bottom_nav'] ) ? self::sanitize_bottom_nav( $w['bottom_nav'] ) : self::default_bottom_nav(),
					'quick_replies'          => isset( $w['quick_replies'] ) && is_array( $w['quick_replies'] )
						? array_filter( array_map( 'sanitize_text_field', $w['quick_replies'] ) )
						: array(),
				);
			}

			$saved = array(
				'active_id' => isset( $data['active_id'] ) ? sanitize_key( $data['active_id'] ) : '',
				'widgets'   => $sanitized_widgets,
			);

			update_option( self::OPTION_KEY, $saved );
			self::purge_page_caches();
			wp_send_json_success( array( 'design' => $saved ) );
		}

		// Fallback to legacy single widget save.
		$saved = array(
			'widget_enabled'         => isset( $data['widget_enabled'] ) ? (bool) $data['widget_enabled'] : true,
			'accent_color'           => isset( $data['accent_color'] ) ? sanitize_hex_color( $data['accent_color'] ) : '#2f6ef0',
			'button_style'           => isset( $data['button_style'] ) ? sanitize_key( $data['button_style'] ) : 'bubble',
			'button_icon'            => isset( $data['button_icon'] ) ? sanitize_key( $data['button_icon'] ) : 'chat1',
			'button_icon_custom_url' => isset( $data['button_icon_custom_url'] ) ? esc_url_raw( $data['button_icon_custom_url'] ) : '',
			'position'               => isset( $data['position'] ) ? sanitize_key( $data['position'] ) : 'right',
			'widget_size'            => in_array( ( isset( $data['widget_size'] ) ? $data['widget_size'] : '' ), array( 'default', 'large' ), true ) ? $data['widget_size'] : 'default',
			'welcome_title'          => isset( $data['welcome_title'] ) ? sanitize_text_field( $data['welcome_title'] ) : '',
			'welcome_subtitle'       => isset( $data['welcome_subtitle'] ) ? sanitize_text_field( $data['welcome_subtitle'] ) : '',
			'welcome_message'        => isset( $data['welcome_message'] ) ? sanitize_text_field( $data['welcome_message'] ) : '',
			'show_avatar'            => isset( $data['show_avatar'] ) ? (bool) $data['show_avatar'] : true,
			'avatar_initials'        => isset( $data['avatar_initials'] ) ? sanitize_text_field( $data['avatar_initials'] ) : 'A',
			'avatar_bg_color'        => isset( $data['avatar_bg_color'] ) ? sanitize_hex_color( $data['avatar_bg_color'] ) : '#9ca3af',
			'avatar_image_url'       => isset( $data['avatar_image_url'] ) ? esc_url_raw( $data['avatar_image_url'] ) : '',
			'placeholder_text'       => isset( $data['placeholder_text'] ) ? sanitize_text_field( $data['placeholder_text'] ) : '',
			'visitor_bubble_color'   => isset( $data['visitor_bubble_color'] ) ? sanitize_hex_color( $data['visitor_bubble_color'] ) : '#2f6ef0',
			'agent_bubble_color'     => isset( $data['agent_bubble_color'] ) ? sanitize_hex_color( $data['agent_bubble_color'] ) : '#f0f2f5',
			'show_thread_avatar'     => isset( $data['show_thread_avatar'] ) ? (bool) $data['show_thread_avatar'] : true,
			'show_timestamps'        => isset( $data['show_timestamps'] ) ? (bool) $data['show_timestamps'] : true,
			'offline_message'        => isset( $data['offline_message'] ) ? sanitize_textarea_field( $data['offline_message'] ) : '',
			'offline_title'          => isset( $data['offline_title'] ) ? sanitize_text_field( $data['offline_title'] ) : __( 'Offline', 'captain-live-chat' ),
			'offline_subtitle'       => isset( $data['offline_subtitle'] ) ? sanitize_text_field( $data['offline_subtitle'] ) : __( 'We are currently offline', 'captain-live-chat' ),
			'offline_collect_name'   => isset( $data['offline_collect_name'] ) ? (bool) $data['offline_collect_name'] : true,
			'offline_collect_email'  => isset( $data['offline_collect_email'] ) ? (bool) $data['offline_collect_email'] : true,
			'offline_btn_text'       => isset( $data['offline_btn_text'] ) ? sanitize_text_field( $data['offline_btn_text'] ) : __( 'Send Message', 'captain-live-chat' ),
			'offline_auto_detect'    => isset( $data['offline_auto_detect'] ) ? (bool) $data['offline_auto_detect'] : true,
			'offline_notice_banner'  => isset( $data['offline_notice_banner'] ) ? (bool) $data['offline_notice_banner'] : true,
			'faq_title'              => isset( $data['faq_title'] ) ? sanitize_text_field( $data['faq_title'] ) : __( 'Help & FAQs', 'captain-live-chat' ),
			'faq_badge'              => isset( $data['faq_badge'] ) ? sanitize_text_field( $data['faq_badge'] ) : __( 'Instant Help', 'captain-live-chat' ),
			'template'               => isset( $data['template'] ) ? sanitize_key( $data['template'] ) : 'classic',
			'chat_style'             => ( isset( $data['chat_style'] ) && 'modern' === $data['chat_style'] ) ? 'modern' : 'classic',
			'livechat_enabled'       => ! isset( $data['livechat_enabled'] ) || (bool) $data['livechat_enabled'],
			'channels'               => isset( $data['channels'] ) && is_array( $data['channels'] ) ? ( class_exists( 'CAPTLC_Chat_Buttons' ) ? CAPTLC_Chat_Buttons::sanitize_settings( $data['channels'] ) : array() ) : ( class_exists( 'CAPTLC_Chat_Buttons' ) ? CAPTLC_Chat_Buttons::get_default_settings() : array() ),
		);

		// The old single-widget payload only carries part of the design:
		// merge it into what is already saved so the multi-widget list,
		// visibility rules, quick replies and poll interval are not wiped.
		$existing = get_option( self::OPTION_KEY, array() );
		$saved    = array_merge( is_array( $existing ) ? $existing : array(), $saved );

		update_option( self::OPTION_KEY, $saved );
		self::purge_page_caches();
		wp_send_json_success( array( 'design' => $saved ) );
	}

	/**
	 * Keeps the widget's polling interval between 2 and 30 seconds. A tiny
	 * value would hammer the server (and trip the rate limits); a huge one
	 * makes chat feel dead.
	 *
	 * @param mixed $value Raw interval in milliseconds.
	 * @return int
	 */
	public static function clamp_poll_interval( $value ) {
		$value = absint( $value );

		if ( 0 === $value ) {
			return 3000;
		}

		return max( 2000, min( 30000, $value ) );
	}

	/**
	 * Page types an admin can show/hide the widget on. Keys are stored in
	 * the saved settings, so never rename one once released.
	 *
	 * @return string[] List of allowed page-type keys.
	 */
	public static function get_page_type_keys() {
		return array(
			'front_page',
			'posts_page',
			'post',
			'page',
			'archive',
			'search',
			'not_found',
			'shop',
			'product',
			'other_singular',
		);
	}

	/**
	 * Default display rules: show everywhere, on every device.
	 *
	 * @return array
	 */
	public static function default_visibility() {
		return array(
			'devices' => array(
				'desktop' => true,
				'tablet'  => true,
				'mobile'  => true,
			),
			// 'exclude' = show everywhere EXCEPT where the rules below match.
			// 'include' = show ONLY where the rules below match.
			'mode'         => 'exclude',
			'types'        => array(),
			'pages'        => array(),
			'country_mode' => 'all', // 'all' | 'include' | 'exclude'
			'countries'    => array(),
		);
	}

	/**
	 * Cleans a raw display-rules array from the admin form.
	 *
	 * Selected pages are re-read from the database, so titles and post
	 * types are always authoritative and unknown / trashed IDs are dropped.
	 *
	 * @param mixed $raw Raw rules (decoded JSON).
	 * @return array Sanitized rules, same shape as default_visibility().
	 */
	public static function sanitize_visibility( $raw ) {
		$out = self::default_visibility();

		if ( ! is_array( $raw ) ) {
			return $out;
		}

		if ( isset( $raw['devices'] ) && is_array( $raw['devices'] ) ) {
			foreach ( array_keys( $out['devices'] ) as $device ) {
				if ( isset( $raw['devices'][ $device ] ) ) {
					$out['devices'][ $device ] = (bool) $raw['devices'][ $device ];
				}
			}
		}

		if ( isset( $raw['mode'] ) && in_array( $raw['mode'], array( 'exclude', 'include' ), true ) ) {
			$out['mode'] = $raw['mode'];
		}

		if ( isset( $raw['types'] ) && is_array( $raw['types'] ) ) {
			$types        = array_map( 'sanitize_key', $raw['types'] );
			$out['types'] = array_values( array_intersect( self::get_page_type_keys(), $types ) );
		}

		if ( isset( $raw['pages'] ) && is_array( $raw['pages'] ) ) {
			$seen = array();

			foreach ( array_slice( $raw['pages'], 0, 200 ) as $page ) {
				$id = is_array( $page ) && isset( $page['id'] ) ? absint( $page['id'] ) : absint( $page );

				if ( ! $id || isset( $seen[ $id ] ) ) {
					continue;
				}

				$post = get_post( $id );

				if ( ! $post || 'trash' === $post->post_status || 'attachment' === $post->post_type ) {
					continue;
				}

				$seen[ $id ]    = true;
				$out['pages'][] = array(
					'id'    => $id,
					'title' => wp_strip_all_tags( get_the_title( $post ) ),
					'type'  => sanitize_key( $post->post_type ),
				);
			}
		}

		if ( isset( $raw['country_mode'] ) && in_array( $raw['country_mode'], array( 'all', 'include', 'exclude' ), true ) ) {
			$out['country_mode'] = $raw['country_mode'];
		}

		if ( isset( $raw['countries'] ) && is_array( $raw['countries'] ) ) {
			$clean_countries = array();
			foreach ( $raw['countries'] as $c ) {
				$code = strtoupper( sanitize_key( is_array( $c ) && isset( $c['code'] ) ? $c['code'] : $c ) );
				if ( strlen( $code ) === 2 && ! in_array( $code, $clean_countries, true ) ) {
					$clean_countries[] = $code;
				}
			}
			$out['countries'] = array_slice( $clean_countries, 0, 250 );
		}

		return $out;
	}

	/**
	 * Detects visitor country code from HTTP headers or filters.
	 *
	 * @return string 2-letter ISO country code or empty string.
	 */
	public static function detect_visitor_country() {
		$country = '';
		$remote  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$trusted = (array) apply_filters( 'captlc_trusted_proxies', array() );
		$is_trusted = ( '' !== $remote && ! empty( $trusted ) && in_array( $remote, $trusted, true ) );

		if ( ! empty( $_SERVER['HTTP_CF_IPCOUNTRY'] ) && ( $is_trusted || ! empty( $_SERVER['HTTP_CF_RAY'] ) ) ) {
			$country = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_IPCOUNTRY'] ) );
		} elseif ( ! empty( $_SERVER['GEOIP_COUNTRY_CODE'] ) ) {
			$country = sanitize_text_field( wp_unslash( $_SERVER['GEOIP_COUNTRY_CODE'] ) );
		} elseif ( $is_trusted && ! empty( $_SERVER['HTTP_X_COUNTRY_CODE'] ) ) {
			$country = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_COUNTRY_CODE'] ) );
		}

		if ( '' !== $country && ! preg_match( '/^[A-Za-z]{2}$/', $country ) ) {
			$country = '';
		}

		return strtoupper( (string) apply_filters( 'captlc_visitor_country', $country, $remote ) );
	}

	/**
	 * Display rules of the active widget, always fully populated.
	 *
	 * @return array
	 */
	public static function get_visibility() {
		$design   = self::get_settings();
		$defaults = self::default_visibility();
		$saved    = isset( $design['visibility'] ) && is_array( $design['visibility'] ) ? $design['visibility'] : array();

		$rules                 = wp_parse_args( $saved, $defaults );
		$rules['devices']      = wp_parse_args( is_array( $rules['devices'] ) ? $rules['devices'] : array(), $defaults['devices'] );
		$rules['types']        = is_array( $rules['types'] ) ? $rules['types'] : array();
		$rules['pages']        = is_array( $rules['pages'] ) ? $rules['pages'] : array();
		$rules['country_mode'] = isset( $rules['country_mode'] ) && in_array( $rules['country_mode'], array( 'all', 'include', 'exclude' ), true ) ? $rules['country_mode'] : 'all';
		$rules['countries']    = is_array( $rules['countries'] ) ? array_values( array_unique( array_map( 'strtoupper', $rules['countries'] ) ) ) : array();

		return $rules;
	}

	/**
	 * Whether the widget should be output on the page being viewed.
	 *
	 * Front-end only: relies on WordPress conditional tags, so call it
	 * after the main query has run (wp_enqueue_scripts / wp_footer).
	 * Device rules are NOT evaluated here - the server can't know the
	 * visitor's screen reliably (and page caches would break UA sniffing),
	 * so those are applied in CSS and widget.js instead.
	 *
	 * @return bool
	 */
	public static function is_visible_on_current_page() {
		$rules = self::get_visibility();

		// Country-based targeting check.
		$country_mode = isset( $rules['country_mode'] ) ? $rules['country_mode'] : 'all';
		if ( 'all' !== $country_mode && ! empty( $rules['countries'] ) ) {
			$visitor_country = self::detect_visitor_country();
			if ( 'include' === $country_mode ) {
				if ( empty( $visitor_country ) || ! in_array( $visitor_country, $rules['countries'], true ) ) {
					return (bool) apply_filters( 'captlc_widget_visible_on_page', false, $rules );
				}
			} elseif ( 'exclude' === $country_mode ) {
				if ( ! empty( $visitor_country ) && in_array( $visitor_country, $rules['countries'], true ) ) {
					return (bool) apply_filters( 'captlc_widget_visible_on_page', false, $rules );
				}
			}
		}

		$matched = self::current_request_matches( $rules );
		$visible = 'include' === $rules['mode'] ? $matched : ! $matched;

		/**
		 * Filters whether the chat widget shows on the current page.
		 *
		 * @param bool  $visible Result of the saved display rules.
		 * @param array $rules   The saved display rules.
		 */
		return (bool) apply_filters( 'captlc_widget_visible_on_page', $visible, $rules );
	}

	/**
	 * Whether the current request matches any selected page type or page.
	 *
	 * @param array $rules Display rules from get_visibility().
	 * @return bool
	 */
	private static function current_request_matches( $rules ) {
		$is_shop = function_exists( 'is_shop' ) && is_shop();

		foreach ( $rules['types'] as $type ) {
			switch ( $type ) {
				case 'front_page':
					$hit = is_front_page();
					break;
				case 'posts_page':
					$hit = is_home() && ! is_front_page();
					break;
				case 'post':
					$hit = is_singular( 'post' );
					break;
				case 'page':
					$hit = is_page();
					break;
				case 'archive':
					$hit = is_archive() && ! $is_shop;
					break;
				case 'search':
					$hit = is_search();
					break;
				case 'not_found':
					$hit = is_404();
					break;
				case 'shop':
					$hit = $is_shop;
					break;
				case 'product':
					$hit = is_singular( 'product' );
					break;
				case 'other_singular':
					$hit = is_singular() && ! is_singular( array( 'post', 'page', 'product' ) );
					break;
				default:
					$hit = false;
			}

			if ( $hit ) {
				return true;
			}
		}

		if ( ! empty( $rules['pages'] ) ) {
			$ids = array();
			foreach ( $rules['pages'] as $page ) {
				if ( is_array( $page ) && ! empty( $page['id'] ) ) {
					$ids[] = (int) $page['id'];
				}
			}

			$current = $is_shop && function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : (int) get_queried_object_id();

			if ( $current && in_array( $current, $ids, true ) && ( is_singular() || is_home() || $is_shop ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Admin: searches published pages/posts/custom post types by title for
	 * the "specific pages" picker in the Display Rules card.
	 *
	 * @return void
	 */
	public function search_display_content() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'captain-live-chat' ) ), 403 );
		}

		$term       = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
		$post_types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $post_types['attachment'] );

		$query = new WP_Query(
			array(
				'post_type'           => array_keys( $post_types ),
				'post_status'         => 'publish',
				's'                   => $term,
				'posts_per_page'      => 20,
				'orderby'             => '' === $term ? 'title' : 'relevance',
				'order'               => 'ASC',
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
			)
		);

		$results = array();

		foreach ( $query->posts as $post ) {
			$title     = wp_strip_all_tags( get_the_title( $post ) );
			$type_obj  = isset( $post_types[ $post->post_type ] ) ? $post_types[ $post->post_type ] : null;
			$results[] = array(
				'id'         => (int) $post->ID,
				'title'      => '' !== $title ? $title : __( '(no title)', 'captain-live-chat' ),
				'type'       => sanitize_key( $post->post_type ),
				'type_label' => $type_obj ? $type_obj->labels->singular_name : $post->post_type,
			);
		}

		wp_send_json_success( array( 'results' => $results ) );
	}

	/**
	 * Returns current design settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get_settings() {
		$defaults = array(
			'widget_enabled'         => true,
			'accent_color'           => '#2f6ef0',
			'button_style'           => 'bubble',
			'button_icon'            => 'chat1',
			'button_icon_custom_url' => '',
			'position'               => 'right',
			'widget_size'            => 'default',
			'welcome_title'          => __( '👋 Our team is here for you', 'captain-live-chat' ),
			'welcome_subtitle'       => __( 'We typically reply in a few minutes.', 'captain-live-chat' ),
			'welcome_message'        => __( 'Hi, how can we help?', 'captain-live-chat' ),
			'show_avatar'            => true,
			'avatar_initials'        => 'A',
			'avatar_bg_color'        => '#9ca3af',
			'avatar_image_url'       => '',
			'placeholder_text'       => __( 'Write your message…', 'captain-live-chat' ),
			'visitor_bubble_color'   => '#2f6ef0',
			'agent_bubble_color'     => '#f0f2f5',
			'show_thread_avatar'     => true,
			'show_timestamps'        => true,
			'template'               => 'classic',
			'chat_style'             => 'classic',
			'offline_message'        => __( 'Leave your message. We\'ll reply soon.', 'captain-live-chat' ),
			'offline_title'          => __( 'Offline', 'captain-live-chat' ),
			'offline_subtitle'       => __( 'We are currently offline', 'captain-live-chat' ),
			'offline_collect_name'   => true,
			'offline_collect_email'  => true,
			'offline_btn_text'       => __( 'Send Message', 'captain-live-chat' ),
			'offline_auto_detect'    => true,
			'offline_notice_banner'  => true,
			'faq_title'              => __( 'Help & FAQs', 'captain-live-chat' ),
			'faq_badge'              => __( 'Instant Help', 'captain-live-chat' ),
			'poll_interval_ms'       => 3000,
			'visibility'             => self::default_visibility(),
			'quick_replies'          => array( __( 'Pricing', 'captain-live-chat' ), __( 'Support', 'captain-live-chat' ), __( 'Get a Demo', 'captain-live-chat' ) ),
			'action_cards'           => self::default_action_cards(),
			'team_avatars'           => array(),
			'team_avatar_names'      => array( 'A', 'B', 'C' ),
			'gradient_start'         => '#000000',
			'gradient_end'           => '#ffffff',
			'enable_gradient'        => true,
			'brand_logo_url'         => '',
			'bottom_nav'             => self::default_bottom_nav(),
			'livechat_enabled'       => true,
			'channels'               => class_exists( 'CAPTLC_Chat_Buttons' ) ? CAPTLC_Chat_Buttons::get_default_settings() : array(),
		);

		$saved = get_option( self::OPTION_KEY, array() );

		// If it's a list format, return the active widget's settings.
		if ( isset( $saved['widgets'] ) && is_array( $saved['widgets'] ) ) {
			$active_id     = isset( $saved['active_id'] ) ? $saved['active_id'] : '';
			$active_widget = null;
			foreach ( $saved['widgets'] as $w ) {
				if ( ! is_array( $w ) ) {
					continue;
				}
				if ( ( ! empty( $active_id ) && isset( $w['id'] ) && strtolower( $w['id'] ) === strtolower( $active_id ) ) || ( empty( $active_id ) && ! empty( $w['active'] ) ) ) {
					$active_widget = $w;
					break;
				}
			}
			if ( ! $active_widget ) {
				return array_merge( $defaults, array( 'widget_enabled' => false ) );
			}
			$active_widget['widget_enabled'] = isset( $active_widget['widget_enabled'] ) ? (bool) $active_widget['widget_enabled'] : true;
			return wp_parse_args( $active_widget, $defaults );
		}

		// Fallback to legacy flat structure.
		return wp_parse_args( $saved, $defaults );
	}

	/**
	 * Schedules a cache purge a few seconds from now. The designer auto-saves
	 * on every change, so purging on each save would empty the site cache over
	 * and over; one purge after a burst of saves is enough.
	 *
	 * @return void
	 */
	public static function purge_page_caches() {
		if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
			self::run_cache_purge();
			return;
		}

		if ( ! wp_next_scheduled( self::PURGE_HOOK ) ) {
			wp_schedule_single_event( time() + 5, self::PURGE_HOOK );
		}
	}

	/**
	 * Clears the page cache of the common caching plugins after the widget
	 * design changed. The widget colours and texts are printed into every page,
	 * so a cached page would keep showing the old design until the cache is
	 * cleared by hand.
	 *
	 * Only the cache plugins' own public purge functions / actions are called,
	 * and only when that plugin is active. Other cache layers (server or CDN
	 * cache) must still be cleared by the site owner.
	 *
	 * @return void
	 */
	public static function run_cache_purge() {
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain(); // WP Rocket.
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all(); // W3 Total Cache.
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache(); // WP Super Cache.
		}
		if ( function_exists( 'wpfc_clear_all_cache' ) ) {
			wpfc_clear_all_cache( true ); // WP Fastest Cache.
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache(); // SiteGround Optimizer.
		}
		if ( function_exists( 'wphb_clear_page_cache' ) ) {
			wphb_clear_page_cache(); // Hummingbird.
		}

		// Plugins that expose a purge action.
		do_action( 'litespeed_purge_all' ); // LiteSpeed Cache.
		do_action( 'cache_enabler_clear_complete_cache' ); // Cache Enabler.
		do_action( 'breeze_clear_all_cache' ); // Breeze.
		do_action( 'swcfpc_purge_cache' ); // Super Page Cache for Cloudflare.

		/**
		 * Fires after the widget design changed and the known page caches were cleared.
		 * Hook here to clear a server or CDN cache.
		 */
		do_action( 'captlc_design_changed' );
	}

	/**
	 * Default action cards for Gleap-style Front Card design.
	 *
	 * @return array
	 */
	public static function default_action_cards() {
		return array(
			array(
				'id'       => 'report_bug',
				'icon'     => 'bug',
				'title'    => __( 'Report an issue', 'captain-live-chat' ),
				'subtitle' => __( 'Found a bug? Let us know.', 'captain-live-chat' ),
				'action'   => 'chat',
				'prefill'  => __( 'Found a bug: ', 'captain-live-chat' ),
				'url'      => '',
			),
			array(
				'id'       => 'request_feature',
				'icon'     => 'bulb',
				'title'    => __( 'Request a feature', 'captain-live-chat' ),
				'subtitle' => __( 'What would you like to see next?', 'captain-live-chat' ),
				'action'   => 'chat',
				'prefill'  => __( 'Feature request: ', 'captain-live-chat' ),
				'url'      => '',
			),
			array(
				'id'       => 'send_message',
				'icon'     => 'message',
				'title'    => __( 'Send us a message', 'captain-live-chat' ),
				'subtitle' => __( 'We are here to help.', 'captain-live-chat' ),
				'action'   => 'chat',
				'prefill'  => '',
				'url'      => '',
			),
			array(
				'id'       => 'docs',
				'icon'     => 'doc',
				'title'    => __( 'Documentation', 'captain-live-chat' ),
				'subtitle' => __( 'Browse guides & documentation', 'captain-live-chat' ),
				'action'   => 'link',
				'prefill'  => '',
				'url'      => '#',
			),
			array(
				'id'       => 'helpdesk',
				'icon'     => 'help',
				'title'    => __( 'Help & FAQs', 'captain-live-chat' ),
				'subtitle' => __( 'Quick answers and self-service', 'captain-live-chat' ),
				'action'   => 'faq',
				'prefill'  => '',
				'url'      => '',
			),
		);
	}

	/**
	 * Sanitizes action cards for Front Card design.
	 *
	 * @param mixed $raw_cards Decoded JSON or array.
	 * @return array
	 */
	public static function sanitize_action_cards( $raw_cards ) {
		if ( ! is_array( $raw_cards ) ) {
			return self::default_action_cards();
		}
		$sanitized = array();
		foreach ( $raw_cards as $card ) {
			if ( ! is_array( $card ) ) {
				continue;
			}
			$sanitized[] = array(
				'id'       => isset( $card['id'] ) ? sanitize_key( $card['id'] ) : 'card_' . strtolower( wp_generate_password( 4, false, false ) ),
				'icon'     => isset( $card['icon'] ) ? sanitize_key( $card['icon'] ) : 'message',
				'title'    => isset( $card['title'] ) ? sanitize_text_field( $card['title'] ) : '',
				'subtitle' => isset( $card['subtitle'] ) ? sanitize_text_field( $card['subtitle'] ) : '',
				'action'   => in_array( isset( $card['action'] ) ? $card['action'] : '', array( 'chat', 'faq', 'link', 'custom' ), true ) ? $card['action'] : 'chat',
				'prefill'  => isset( $card['prefill'] ) ? sanitize_text_field( $card['prefill'] ) : '',
				'url'      => isset( $card['url'] ) ? esc_url_raw( $card['url'] ) : '',
			);
		}
		return ! empty( $sanitized ) ? $sanitized : self::default_action_cards();
	}

	/**
	 * Default bottom navigation options for front card styles.
	 *
	 * @return array
	 */
	public static function default_bottom_nav() {
		return array(
			'show_home'     => true,
			'show_messages' => true,
			'show_news'     => true,
			'news_url'      => '',
			'show_roadmap'  => true,
			'roadmap_url'   => '',
			'show_help'     => true,
		);
	}

	/**
	 * Sanitizes bottom navigation bar options.
	 *
	 * @param mixed $nav Decoded array.
	 * @return array
	 */
	public static function sanitize_bottom_nav( $nav ) {
		if ( ! is_array( $nav ) ) {
			return self::default_bottom_nav();
		}
		return array(
			'show_home'     => ! empty( $nav['show_home'] ),
			'show_messages' => ! empty( $nav['show_messages'] ),
			'show_news'     => ! empty( $nav['show_news'] ),
			'news_url'      => isset( $nav['news_url'] ) ? esc_url_raw( $nav['news_url'] ) : '',
			'show_roadmap'  => ! empty( $nav['show_roadmap'] ),
			'roadmap_url'   => isset( $nav['roadmap_url'] ) ? esc_url_raw( $nav['roadmap_url'] ) : '',
			'show_help'     => ! empty( $nav['show_help'] ),
		);
	}

	/**
	 * Default settings template for a given widget style.
	 *
	 * @param string $template 'classic' | 'gleap' | 'faq_hub'.
	 * @return array
	 */
	public static function get_default_widget_for_template( $template = 'classic' ) {
		$defaults = array(
			'widget_enabled'         => true,
			'button_style'           => 'bubble',
			'button_icon'            => 'chat1',
			'button_icon_custom_url' => '',
			'position'               => 'right',
			'widget_size'            => 'default',
			'show_avatar'            => true,
			'avatar_initials'        => 'A',
			'avatar_bg_color'        => '#9ca3af',
			'avatar_image_url'       => '',
			'placeholder_text'       => __( 'Write your message…', 'captain-live-chat' ),
			'visitor_bubble_color'   => '#2f6ef0',
			'agent_bubble_color'     => '#f0f2f5',
			'show_thread_avatar'     => true,
			'show_timestamps'        => true,
			'chat_style'             => 'classic',
			'offline_message'        => __( 'Leave your message. We\'ll reply soon.', 'captain-live-chat' ),
			'offline_title'          => __( 'Offline', 'captain-live-chat' ),
			'offline_subtitle'       => __( 'We are currently offline', 'captain-live-chat' ),
			'offline_collect_name'   => true,
			'offline_collect_email'  => true,
			'offline_btn_text'       => __( 'Send Message', 'captain-live-chat' ),
			'offline_auto_detect'    => true,
			'offline_notice_banner'  => true,
			'faq_title'              => __( 'Help & FAQs', 'captain-live-chat' ),
			'faq_badge'              => __( 'Instant Help', 'captain-live-chat' ),
			'poll_interval_ms'       => 3000,
			'visibility'             => self::default_visibility(),
			'quick_replies'          => array( __( 'Pricing', 'captain-live-chat' ), __( 'Support', 'captain-live-chat' ), __( 'Get a Demo', 'captain-live-chat' ) ),
			'action_cards'           => self::default_action_cards(),
			'team_avatars'           => array(),
			'team_avatar_names'      => array( 'A', 'B', 'C' ),
			'gradient_start'         => '#000000',
			'gradient_end'           => '#ffffff',
			'enable_gradient'        => true,
			'brand_logo_url'         => '',
			'bottom_nav'             => self::default_bottom_nav(),
			'livechat_enabled'       => true,
			'channels'               => class_exists( 'CAPTLC_Chat_Buttons' ) ? CAPTLC_Chat_Buttons::get_default_settings() : array(),
		);

		if ( 'gleap' === $template ) {
			$defaults['template']         = 'gleap';
			$defaults['accent_color']     = '#000000';
			$defaults['gradient_start']   = '#000000';
			$defaults['gradient_end']     = '#ffffff';
			$defaults['welcome_title']     = __( 'Hi 👋', 'captain-live-chat' );
			$defaults['welcome_subtitle']  = __( 'How can we help?', 'captain-live-chat' );
			$defaults['welcome_message']   = __( 'Hi, how can we help today?', 'captain-live-chat' );
			$defaults['chat_style']        = 'modern';
		} elseif ( 'faq_hub' === $template ) {
			$defaults['template']         = 'faq_hub';
			$defaults['accent_color']     = '#0d9488';
			$defaults['welcome_title']     = __( 'Knowledge & Help Desk', 'captain-live-chat' );
			$defaults['welcome_subtitle']  = __( 'Find quick answers or start a conversation.', 'captain-live-chat' );
			$defaults['welcome_message']   = __( 'Hello! Search our FAQs or drop us a line below.', 'captain-live-chat' );
			$defaults['chat_style']        = 'classic';
		} else {
			$defaults['template']         = 'classic';
			$defaults['accent_color']     = '#2f6ef0';
			$defaults['welcome_title']     = __( '👋 Our team is here for you', 'captain-live-chat' );
			$defaults['welcome_subtitle']  = __( 'We typically reply in a few minutes.', 'captain-live-chat' );
			$defaults['welcome_message']   = __( 'Hi, how can we help?', 'captain-live-chat' );
			$defaults['chat_style']        = 'classic';
		}

		return $defaults;
	}

	/**
	 * Sets the active widget.
	 *
	 * @return void
	 */
	public function set_active_widget() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'captain-live-chat' ) ), 403 );
			return;
		}

		$widget_id = isset( $_POST['widget_id'] ) ? sanitize_key( wp_unslash( $_POST['widget_id'] ) ) : '';
		$activate  = ! isset( $_POST['activate'] ) || '1' === (string) $_POST['activate'] || true === $_POST['activate'];

		if ( empty( $widget_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid widget ID.', 'captain-live-chat' ) ) );
			return;
		}

		$saved = self::get_raw_option();
		$found = false;

		foreach ( $saved['widgets'] as &$widget ) {
			if ( isset( $widget['id'] ) && $widget['id'] === $widget_id ) {
				$widget['active']         = $activate;
				$widget['widget_enabled'] = $activate;
				$found                    = true;
			} else {
				if ( $activate ) {
					$widget['active']         = false;
					$widget['widget_enabled'] = false;
				}
			}
		}

		if ( ! $found ) {
			wp_send_json_error( array( 'message' => __( 'Widget not found.', 'captain-live-chat' ) ) );
			return;
		}

		$saved['active_id'] = $activate ? $widget_id : '';

		update_option( self::OPTION_KEY, $saved );
		self::purge_page_caches();

		wp_send_json_success( array(
			'message'   => __( 'Active widget updated.', 'captain-live-chat' ),
			'active_id' => $saved['active_id'],
			'design'    => $saved,
		) );
	}

	/**
	 * Creates a new widget with given name and template.
	 *
	 * @return void
	 */
	public function create_widget() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'captain-live-chat' ) ), 403 );
		}

		$name     = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$template = isset( $_POST['template'] ) ? sanitize_key( wp_unslash( $_POST['template'] ) ) : 'classic';

		if ( ! in_array( $template, array( 'classic', 'gleap', 'faq_hub' ), true ) ) {
			$template = 'classic';
		}

		$saved = self::get_raw_option();
		$count = isset( $saved['widgets'] ) ? count( $saved['widgets'] ) : 1;

		if ( empty( $name ) ) {
			/* translators: %d: widget number */
			$name = sprintf( __( 'Widget #%d', 'captain-live-chat' ), $count + 1 );
		}

		$widget_id = 'widget-' . strtolower( wp_generate_password( 6, false, false ) );

		$new_widget               = self::get_default_widget_for_template( $template );
		$new_widget['id']         = $widget_id;
		$new_widget['name']       = $name;
		$new_widget['active']     = false;
		$new_widget['is_default'] = false;
		$new_widget['created_at'] = current_time( 'mysql' );

		$saved['widgets'][] = $new_widget;

		update_option( self::OPTION_KEY, $saved );
		self::purge_page_caches();

		wp_send_json_success( array(
			'widget_id' => $widget_id,
			'widget'    => $new_widget,
			'design'    => $saved,
		) );
	}

	/**
	 * Deletes a widget by ID. Default widget can never be deleted.
	 *
	 * @return void
	 */
	public function delete_widget() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'captain-live-chat' ) ), 403 );
			return;
		}

		$widget_id = isset( $_POST['widget_id'] ) ? sanitize_key( wp_unslash( $_POST['widget_id'] ) ) : '';

		if ( empty( $widget_id ) || 'widget-default' === $widget_id ) {
			wp_send_json_error( array( 'message' => __( 'Default widget cannot be deleted.', 'captain-live-chat' ) ) );
			return;
		}

		$saved    = self::get_raw_option();
		$found    = false;
		$filtered = array();

		foreach ( $saved['widgets'] as $widget ) {
			if ( isset( $widget['id'] ) && $widget['id'] === $widget_id ) {
				if ( ! empty( $widget['is_default'] ) ) {
					wp_send_json_error( array( 'message' => __( 'Default widget cannot be deleted.', 'captain-live-chat' ) ) );
					return;
				}
				$found = true;
				continue;
			}
			$filtered[] = $widget;
		}

		if ( ! $found ) {
			wp_send_json_error( array( 'message' => __( 'Widget not found.', 'captain-live-chat' ) ) );
			return;
		}

		if ( empty( $filtered ) ) {
			wp_send_json_error( array( 'message' => __( 'Cannot delete the only widget.', 'captain-live-chat' ) ) );
			return;
		}

		// If deleted widget was active, activate default or first widget.
		$active_id = isset( $saved['active_id'] ) ? $saved['active_id'] : '';
		if ( $active_id === $widget_id ) {
			$active_id = $filtered[0]['id'];
			foreach ( $filtered as &$fw ) {
				$fw['active'] = ( $fw['id'] === $active_id );
			}
		}

		$saved['active_id'] = $active_id;
		$saved['widgets']   = $filtered;

		update_option( self::OPTION_KEY, $saved );
		self::purge_page_caches();

		wp_send_json_success( array(
			'message' => __( 'Widget deleted successfully.', 'captain-live-chat' ),
			'design'  => $saved,
		) );
	}

	/**
	 * Returns raw settings option array (wrapped as list if legacy flat structure).
	 *
	 * @return array
	 */
	public static function get_raw_option() {
		$saved = get_option( self::OPTION_KEY, array() );

		// If it's legacy flat structure, wrap it into a list format.
		if ( ! isset( $saved['widgets'] ) || ! is_array( $saved['widgets'] ) || empty( $saved['widgets'] ) ) {
			$flat_settings                 = self::get_settings(); // merges defaults.
			$flat_settings['id']           = 'widget-default';
			$flat_settings['name']         = __( 'Default Widget', 'captain-live-chat' );
			$flat_settings['active']       = true;
			$flat_settings['is_default']   = true;
			$flat_settings['template']     = isset( $flat_settings['template'] ) ? $flat_settings['template'] : 'classic';
			$flat_settings['action_cards'] = self::default_action_cards();
			$flat_settings['created_at']   = current_time( 'mysql' );

			$saved = array(
				'active_id' => 'widget-default',
				'widgets'   => array( $flat_settings ),
			);
			update_option( self::OPTION_KEY, $saved );
		} else {
			$has_default = false;
			$has_active  = false;
			foreach ( $saved['widgets'] as &$w ) {
				$w_id = isset( $w['id'] ) ? $w['id'] : '';
				if ( 'widget-default' === $w_id || ! empty( $w['is_default'] ) ) {
					$w['is_default'] = true;
					$has_default     = true;
				}
				if ( ! empty( $saved['active_id'] ) && $w_id === $saved['active_id'] ) {
					$w['active'] = true;
					$has_active  = true;
				} elseif ( empty( $saved['active_id'] ) && ! empty( $w['active'] ) ) {
					$has_active         = true;
					$saved['active_id'] = $w_id;
				}
				if ( ! isset( $w['action_cards'] ) ) {
					$w['action_cards'] = self::default_action_cards();
				}
				if ( ! isset( $w['template'] ) ) {
					$w['template'] = 'classic';
				}
				if ( ! isset( $w['livechat_enabled'] ) ) {
					$w['livechat_enabled'] = true;
				}
				if ( ! isset( $w['channels'] ) || ! is_array( $w['channels'] ) ) {
					$w['channels'] = class_exists( 'CAPTLC_Chat_Buttons' ) ? CAPTLC_Chat_Buttons::get_default_settings() : array();
				} else {
					$legacy = get_option( 'captlc_chat_buttons', array() );
					if ( ! empty( $legacy['channels'] ) && is_array( $legacy['channels'] ) && ! empty( $w['channels']['channels'] ) && is_array( $w['channels']['channels'] ) ) {
						$legacy_by_type = array();
						foreach ( $legacy['channels'] as $lc ) {
							if ( ! empty( $lc['type'] ) ) {
								$legacy_by_type[ $lc['type'] ] = $lc;
							}
						}
						foreach ( $w['channels']['channels'] as &$wch ) {
							$wtype = isset( $wch['type'] ) ? $wch['type'] : '';
							if ( 'livechat' !== $wtype && ( ! isset( $wch['value'] ) || '' === trim( $wch['value'] ) ) && ! empty( $legacy_by_type[ $wtype ]['value'] ) ) {
								$wch['value'] = $legacy_by_type[ $wtype ]['value'];
								if ( empty( $wch['message'] ) && ! empty( $legacy_by_type[ $wtype ]['message'] ) ) {
									$wch['message'] = $legacy_by_type[ $wtype ]['message'];
								}
								if ( empty( $wch['subject'] ) && ! empty( $legacy_by_type[ $wtype ]['subject'] ) ) {
									$wch['subject'] = $legacy_by_type[ $wtype ]['subject'];
								}
							}
						}
					}
				}
			}
			if ( ! $has_default && isset( $saved['widgets'][0] ) ) {
				$saved['widgets'][0]['is_default'] = true;
			}
			if ( ! $has_active && isset( $saved['widgets'][0] ) ) {
				$saved['widgets'][0]['active'] = true;
				$saved['active_id']            = $saved['widgets'][0]['id'];
			}
		}

		return $saved;
	}
}
