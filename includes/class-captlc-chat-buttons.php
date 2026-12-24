<?php
/**
 * Contact Channels controller and sanitizer.
 *
 * Handles channel definitions, URLs, settings sanitization and icon rendering for
 * widget contact channels.
 *
 * @package captain-live-chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CAPTLC_Chat_Buttons
 */
class CAPTLC_Chat_Buttons {

	/**
	 * Returns available default channels. Extensible via filter.
	 *
	 * @return array
	 */
	public static function get_default_channels() {
		$channels = array(
			'livechat'   => array(
				'id'          => 'livechat',
				'name'        => __( 'Live Chat', 'captain-live-chat' ),
				'placeholder' => '',
				'hint'        => __( 'Opens the live chat conversation window.', 'captain-live-chat' ),
				'bg_color'    => '',
				'icon_color'  => '',
			),
			'whatsapp'   => array(
				'id'          => 'whatsapp',
				'name'        => __( 'WhatsApp', 'captain-live-chat' ),
				'placeholder' => __( '+1234567890', 'captain-live-chat' ),
				'hint'        => __( 'Enter full phone number with country code, digits only.', 'captain-live-chat' ),
				'bg_color'    => '#25D366',
				'icon_color'  => '#ffffff',
			),
			'messenger'  => array(
				'id'          => 'messenger',
				'name'        => __( 'Messenger', 'captain-live-chat' ),
				'placeholder' => __( 'page_username_or_id', 'captain-live-chat' ),
				'hint'        => __( 'Enter your Facebook Page username or ID.', 'captain-live-chat' ),
				'bg_color'    => '#0084FF',
				'icon_color'  => '#ffffff',
			),
			'instagram'  => array(
				'id'          => 'instagram',
				'name'        => __( 'Instagram', 'captain-live-chat' ),
				'placeholder' => __( 'username', 'captain-live-chat' ),
				'hint'        => __( 'Enter your Instagram username without @.', 'captain-live-chat' ),
				'bg_color'    => '#E1306C',
				'icon_color'  => '#ffffff',
			),
			'telegram'   => array(
				'id'          => 'telegram',
				'name'        => __( 'Telegram', 'captain-live-chat' ),
				'placeholder' => __( 'username', 'captain-live-chat' ),
				'hint'        => __( 'Enter your Telegram username without @.', 'captain-live-chat' ),
				'bg_color'    => '#229ED9',
				'icon_color'  => '#ffffff',
			),
			'call'       => array(
				'id'          => 'call',
				'name'        => __( 'Phone Call', 'captain-live-chat' ),
				'placeholder' => __( '+1234567890', 'captain-live-chat' ),
				'hint'        => __( 'Enter phone number with country code.', 'captain-live-chat' ),
				'bg_color'    => '#10B981',
				'icon_color'  => '#ffffff',
			),
			'email'      => array(
				'id'          => 'email',
				'name'        => __( 'Email', 'captain-live-chat' ),
				'placeholder' => __( 'support@example.com', 'captain-live-chat' ),
				'hint'        => __( 'Enter contact email address.', 'captain-live-chat' ),
				'bg_color'    => '#6366F1',
				'icon_color'  => '#ffffff',
			),
			'custom'     => array(
				'id'          => 'custom',
				'name'        => __( 'Custom Link', 'captain-live-chat' ),
				'placeholder' => __( 'https://example.com/help', 'captain-live-chat' ),
				'hint'        => __( 'Enter any valid website URL.', 'captain-live-chat' ),
				'bg_color'    => '#0F172A',
				'icon_color'  => '#ffffff',
			),
		);

		/**
		 * Filters the registered channels for contact channels.
		 * Allows Pro to register additional channels.
		 *
		 * @param array $channels Array of channel definitions.
		 */
		return (array) apply_filters( 'captlc_chat_buttons_channels', $channels );
	}

	/**
	 * Returns default settings for channels inside a widget. Extensible via filter.
	 *
	 * @return array
	 */
	public static function get_default_settings() {
		$legacy         = get_option( 'captlc_chat_buttons', array() );
		$legacy_by_type = array();
		if ( is_array( $legacy ) && ! empty( $legacy['channels'] ) && is_array( $legacy['channels'] ) ) {
			foreach ( $legacy['channels'] as $lc ) {
				if ( ! empty( $lc['type'] ) ) {
					$legacy_by_type[ $lc['type'] ] = $lc;
				}
			}
		}

		$defaults = array(
			'enabled'          => ! empty( $legacy['enabled'] ),
			'mode'             => ! empty( $legacy['mode'] ) ? sanitize_key( $legacy['mode'] ) : 'speed_dial', // 'speed_dial' | 'in_panel' | 'stack'
			'default_bg_color' => '#2563EB',
			'default_icon_col' => '#ffffff',
			'channels'         => array(
				array(
					'id'         => 'livechat',
					'type'       => 'livechat',
					'enabled'    => true,
					'value'      => '',
					'label'      => __( 'Live Chat', 'captain-live-chat' ),
					'new_tab'    => false,
					'order'      => 0,
					'bg_color'   => '',
					'icon_color' => '',
				),
				array(
					'id'         => 'whatsapp',
					'type'       => 'whatsapp',
					'enabled'    => ! empty( $legacy_by_type['whatsapp']['enabled'] ),
					'value'      => isset( $legacy_by_type['whatsapp']['value'] ) ? sanitize_text_field( $legacy_by_type['whatsapp']['value'] ) : '',
					'message'    => isset( $legacy_by_type['whatsapp']['message'] ) ? sanitize_text_field( $legacy_by_type['whatsapp']['message'] ) : '',
					'label'      => ! empty( $legacy_by_type['whatsapp']['label'] ) ? sanitize_text_field( $legacy_by_type['whatsapp']['label'] ) : __( 'Chat on WhatsApp', 'captain-live-chat' ),
					'new_tab'    => true,
					'order'      => 1,
					'bg_color'   => '#25D366',
					'icon_color' => '#ffffff',
				),
				array(
					'id'         => 'messenger',
					'type'       => 'messenger',
					'enabled'    => ! empty( $legacy_by_type['messenger']['enabled'] ),
					'value'      => isset( $legacy_by_type['messenger']['value'] ) ? sanitize_text_field( $legacy_by_type['messenger']['value'] ) : '',
					'label'      => ! empty( $legacy_by_type['messenger']['label'] ) ? sanitize_text_field( $legacy_by_type['messenger']['label'] ) : __( 'Message on Facebook', 'captain-live-chat' ),
					'new_tab'    => true,
					'order'      => 2,
					'bg_color'   => '#0084FF',
					'icon_color' => '#ffffff',
				),
				array(
					'id'         => 'telegram',
					'type'       => 'telegram',
					'enabled'    => ! empty( $legacy_by_type['telegram']['enabled'] ),
					'value'      => isset( $legacy_by_type['telegram']['value'] ) ? sanitize_text_field( $legacy_by_type['telegram']['value'] ) : '',
					'label'      => ! empty( $legacy_by_type['telegram']['label'] ) ? sanitize_text_field( $legacy_by_type['telegram']['label'] ) : __( 'Chat on Telegram', 'captain-live-chat' ),
					'new_tab'    => true,
					'order'      => 3,
					'bg_color'   => '#229ED9',
					'icon_color' => '#ffffff',
				),
				array(
					'id'         => 'call',
					'type'       => 'call',
					'enabled'    => ! empty( $legacy_by_type['call']['enabled'] ),
					'value'      => isset( $legacy_by_type['call']['value'] ) ? sanitize_text_field( $legacy_by_type['call']['value'] ) : '',
					'label'      => ! empty( $legacy_by_type['call']['label'] ) ? sanitize_text_field( $legacy_by_type['call']['label'] ) : __( 'Call Us', 'captain-live-chat' ),
					'new_tab'    => false,
					'order'      => 4,
					'bg_color'   => '#10B981',
					'icon_color' => '#ffffff',
				),
				array(
					'id'         => 'email',
					'type'       => 'email',
					'enabled'    => ! empty( $legacy_by_type['email']['enabled'] ),
					'value'      => isset( $legacy_by_type['email']['value'] ) ? sanitize_text_field( $legacy_by_type['email']['value'] ) : '',
					'subject'    => isset( $legacy_by_type['email']['subject'] ) ? sanitize_text_field( $legacy_by_type['email']['subject'] ) : '',
					'label'      => ! empty( $legacy_by_type['email']['label'] ) ? sanitize_text_field( $legacy_by_type['email']['label'] ) : __( 'Email Support', 'captain-live-chat' ),
					'new_tab'    => false,
					'order'      => 5,
					'bg_color'   => '#6366F1',
					'icon_color' => '#ffffff',
				),
				array(
					'id'         => 'instagram',
					'type'       => 'instagram',
					'enabled'    => ! empty( $legacy_by_type['instagram']['enabled'] ),
					'value'      => isset( $legacy_by_type['instagram']['value'] ) ? sanitize_text_field( $legacy_by_type['instagram']['value'] ) : '',
					'label'      => ! empty( $legacy_by_type['instagram']['label'] ) ? sanitize_text_field( $legacy_by_type['instagram']['label'] ) : __( 'Follow on Instagram', 'captain-live-chat' ),
					'new_tab'    => true,
					'order'      => 6,
					'bg_color'   => '#E1306C',
					'icon_color' => '#ffffff',
				),
				array(
					'id'         => 'custom',
					'type'       => 'custom',
					'enabled'    => ! empty( $legacy_by_type['custom']['enabled'] ),
					'value'      => isset( $legacy_by_type['custom']['value'] ) ? sanitize_text_field( $legacy_by_type['custom']['value'] ) : '',
					'label'      => ! empty( $legacy_by_type['custom']['label'] ) ? sanitize_text_field( $legacy_by_type['custom']['label'] ) : __( 'Help Center', 'captain-live-chat' ),
					'new_tab'    => true,
					'order'      => 7,
					'bg_color'   => '#0F172A',
					'icon_color' => '#ffffff',
				),
			),
		);

		/**
		 * Filters the default settings for Contact Channels.
		 * Allows Pro to register proactive greeting defaults and extra settings.
		 *
		 * @param array $defaults Array of default settings.
		 */
		return (array) apply_filters( 'captlc_chat_buttons_settings_defaults', $defaults );
	}

	/**
	 * Retrieves settings for the active widget merged with defaults.
	 *
	 * @return array
	 */
	public static function get_settings() {
		$defaults = self::get_default_settings();

		if ( class_exists( 'CAPTLC_Widget_Design' ) ) {
			$widget = CAPTLC_Widget_Design::get_settings();
			if ( ! empty( $widget['channels'] ) && is_array( $widget['channels'] ) ) {
				$settings = wp_parse_args( $widget['channels'], $defaults );
				if ( ! isset( $settings['channels'] ) || ! is_array( $settings['channels'] ) ) {
					$settings['channels'] = $defaults['channels'];
				}
				return $settings;
			}
		}

		return $defaults;
	}

	/**
	 * Builds destination URL for a given channel.
	 *
	 * @param array $channel Channel data.
	 * @return string Validated link target.
	 */
	public static function get_channel_url( $channel ) {
		$type  = isset( $channel['type'] ) ? $channel['type'] : '';
		$value = isset( $channel['value'] ) ? trim( $channel['value'] ) : '';

		if ( 'livechat' === $type ) {
			return '';
		}

		if ( empty( $value ) ) {
			return '';
		}

		switch ( $type ) {
			case 'whatsapp':
				// Strip everything except digits.
				$digits  = preg_replace( '/\D+/', '', $value );
				$message = ! empty( $channel['message'] ) ? rawurlencode( $channel['message'] ) : '';
				if ( empty( $digits ) ) {
					return '';
				}
				return 'https://wa.me/' . $digits . ( $message ? '?text=' . $message : '' );

			case 'messenger':
				$page_id = sanitize_text_field( $value );
				return 'https://m.me/' . rawurlencode( $page_id );

			case 'instagram':
				$user = ltrim( sanitize_text_field( $value ), '@' );
				return 'https://ig.me/m/' . rawurlencode( $user );

			case 'telegram':
				$user = ltrim( sanitize_text_field( $value ), '@' );
				return 'https://t.me/' . rawurlencode( $user );

			case 'call':
				$phone = preg_replace( '/[^\d\+\-\(\)\s]/', '', $value );
				return 'tel:' . esc_attr( $phone );

			case 'email':
				$email   = sanitize_email( $value );
				$subject = ! empty( $channel['subject'] ) ? rawurlencode( $channel['subject'] ) : '';
				if ( ! is_email( $email ) ) {
					return '';
				}
				return 'mailto:' . $email . ( $subject ? '?subject=' . $subject : '' );

			case 'custom':
				return esc_url_raw( $value );

			default:
				/**
				 * Filters channel URL generation for custom or Pro channels.
				 *
				 * @param string $url     Computed URL.
				 * @param array  $channel Channel data.
				 */
				return (string) apply_filters( 'captlc_chat_buttons_channel_url', esc_url_raw( $value ), $channel );
		}
	}

	/**
	 * Sanitizes channels payload for per-widget storage.
	 *
	 * @param array $raw Raw input.
	 * @return array Sanitized array.
	 */
	public static function sanitize_settings( $raw ) {
		$defaults = self::get_default_settings();
		$clean    = array();

		$clean['enabled'] = ! empty( $raw['enabled'] );
		$mode             = isset( $raw['mode'] ) ? sanitize_key( $raw['mode'] ) : 'speed_dial';
		$clean['mode']    = in_array( $mode, array( 'speed_dial', 'in_panel', 'stack' ), true ) ? $mode : 'speed_dial';

		$clean['default_bg_color'] = ! empty( $raw['default_bg_color'] ) ? sanitize_hex_color( $raw['default_bg_color'] ) : '#2563EB';
		$clean['default_icon_col'] = ! empty( $raw['default_icon_col'] ) ? sanitize_hex_color( $raw['default_icon_col'] ) : '#ffffff';

		$known_channels = self::get_default_channels();

		// Channels list.
		$clean['channels'] = array();
		$has_livechat      = false;

		if ( ! empty( $raw['channels'] ) && is_array( $raw['channels'] ) ) {
			$max_limit = (int) apply_filters( 'captlc_chat_buttons_max_limit', PHP_INT_MAX );
			$count     = 0;

			foreach ( $raw['channels'] as $ch ) {
				if ( ! is_array( $ch ) ) {
					continue;
				}
				if ( $count >= $max_limit ) {
					break;
				}

				$type = isset( $ch['type'] ) ? sanitize_key( $ch['type'] ) : '';
				if ( empty( $type ) || ! isset( $known_channels[ $type ] ) ) {
					continue;
				}

				if ( 'livechat' === $type ) {
					$has_livechat = true;
				}

				$item = array(
					'id'         => isset( $ch['id'] ) ? sanitize_key( $ch['id'] ) : $type . '_' . $count,
					'type'       => $type,
					'enabled'    => ! empty( $ch['enabled'] ),
					'value'      => 'livechat' === $type ? '' : ( isset( $ch['value'] ) ? sanitize_text_field( $ch['value'] ) : '' ),
					'label'      => isset( $ch['label'] ) ? sanitize_text_field( $ch['label'] ) : '',
					'new_tab'    => 'livechat' === $type ? false : ! empty( $ch['new_tab'] ),
					'order'      => isset( $ch['order'] ) ? absint( $ch['order'] ) : $count,
					'bg_color'   => ! empty( $ch['bg_color'] ) ? sanitize_hex_color( $ch['bg_color'] ) : '',
					'icon_color' => ! empty( $ch['icon_color'] ) ? sanitize_hex_color( $ch['icon_color'] ) : '',
				);

				if ( 'whatsapp' === $type ) {
					$item['message'] = isset( $ch['message'] ) ? sanitize_text_field( $ch['message'] ) : '';
				}

				if ( 'email' === $type ) {
					$item['subject'] = isset( $ch['subject'] ) ? sanitize_text_field( $ch['subject'] ) : '';
				}

				$clean['channels'][] = $item;
				$count++;
			}
		}

		// Ensure livechat row is always present as a fixed channel option.
		if ( ! $has_livechat ) {
			array_unshift(
				$clean['channels'],
				array(
					'id'         => 'livechat',
					'type'       => 'livechat',
					'enabled'    => true,
					'value'      => '',
					'label'      => __( 'Live Chat', 'captain-live-chat' ),
					'new_tab'    => false,
					'order'      => 0,
					'bg_color'   => '',
					'icon_color' => '',
				)
			);
		}

		// Sort channels by order.
		usort(
			$clean['channels'],
			function ( $a, $b ) {
				return (int) ( isset( $a['order'] ) ? $a['order'] : 0 ) - (int) ( isset( $b['order'] ) ? $b['order'] : 0 );
			}
		);

		/**
		 * Filters the sanitized settings before saving.
		 * Allows Pro to sanitize proactive greeting and advanced options per widget.
		 *
		 * @param array $clean Cleaned settings.
		 * @param array $raw   Raw request payload.
		 */
		return (array) apply_filters( 'captlc_chat_buttons_sanitize_settings', $clean, $raw );
	}

	/**
	 * Checks if contact channels are active.
	 *
	 * @param array|null $channels_settings Optional channels array to inspect.
	 * @return bool
	 */
	public static function are_channels_active( $channels_settings = null ) {
		if ( null === $channels_settings ) {
			$channels_settings = self::get_settings();
		}

		if ( empty( $channels_settings['enabled'] ) ) {
			return false;
		}

		// Don't render inside page builders.
		if ( class_exists( 'CAPTLC_Public' ) && CAPTLC_Public::is_page_builder_editor() ) {
			return false;
		}

		// Check if at least one external channel is active with a valid target.
		if ( ! empty( $channels_settings['channels'] ) && is_array( $channels_settings['channels'] ) ) {
			foreach ( $channels_settings['channels'] as $ch ) {
				if ( empty( $ch['enabled'] ) || 'livechat' === ( isset( $ch['type'] ) ? $ch['type'] : '' ) ) {
					continue;
				}
				$url = self::get_channel_url( $ch );
				if ( ! empty( $url ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Renders SVG icon markup for a channel.
	 *
	 * @param string $type Channel type.
	 * @return string Inline SVG.
	 */
	public static function render_icon( $type ) {
		switch ( $type ) {
			case 'livechat':
				return '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>';

			case 'whatsapp':
				return '<svg viewBox="0 0 24 24" width="24" height="24" fill="currentColor"><path d="M12.04 2c-5.46 0-9.91 4.45-9.91 9.91 0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38c1.45.79 3.08 1.21 4.74 1.21 5.46 0 9.91-4.45 9.91-9.91 0-2.65-1.03-5.14-2.9-7.01A9.82 9.82 0 0012.04 2zm5.78 14.12c-.24.68-1.39 1.3-1.92 1.38-.49.08-1.12.11-3.62-.92-3.19-1.32-5.23-4.57-5.39-4.78-.16-.21-1.29-1.72-1.29-3.28s.82-2.33 1.11-2.64c.29-.31.64-.39.85-.39.21 0 .43.01.62.01.2 0 .47-.08.73.55.27.65.91 2.22.99 2.38.08.16.13.35.03.56-.11.21-.16.34-.32.53-.16.19-.34.42-.48.56-.16.16-.33.34-.14.66.19.32.84 1.38 1.8 2.23 1.24 1.1 2.29 1.44 2.61 1.6.32.16.51.13.7-.08.19-.21.82-.96 1.04-1.29.22-.33.44-.27.73-.16.29.11 1.86.88 2.18 1.04.32.16.53.24.61.37.08.13.08.78-.16 1.46z"/></svg>';

			case 'messenger':
				return '<svg viewBox="0 0 24 24" width="24" height="24" fill="currentColor"><path d="M12 2C6.477 2 2 6.145 2 11.258c0 2.91 1.45 5.513 3.722 7.195V22l3.418-1.876c.907.251 1.87.39 2.86.39 5.523 0 10-4.145 10-9.256C22 6.145 17.523 2 12 2zm1.045 12.443l-2.659-2.836-5.193 2.836 5.716-6.068 2.727 2.836 5.125-2.836-5.716 6.068z"/></svg>';

			case 'instagram':
				return '<svg viewBox="0 0 24 24" width="24" height="24" fill="currentColor"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/></svg>';

			case 'telegram':
				return '<svg viewBox="0 0 24 24" width="24" height="24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm4.64 6.8c-.15 1.58-.8 5.42-1.13 7.19-.14.75-.42 1-.68 1.03-.58.05-1.02-.38-1.58-.75-.88-.58-1.38-.94-2.23-1.5-.99-.65-.35-1.01.22-1.59.15-.15 2.71-2.48 2.76-2.69a.2.2 0 00-.05-.18c-.06-.05-.14-.03-.21-.02-.09.02-1.49.95-4.22 2.79-.4.27-.76.41-1.08.4-.36-.01-1.04-.2-1.55-.37-.63-.2-1.12-.31-1.08-.66.02-.18.27-.36.75-.55 2.92-1.27 4.86-2.11 5.83-2.51 2.78-1.16 3.35-1.36 3.73-1.36.08 0 .27.02.39.12.1.08.13.19.14.27-.01.06.01.24 0 .38z"/></svg>';

			case 'call':
				return '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>';

			case 'email':
				return '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>';

			case 'custom':
			default:
				return '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>';
		}
	}
}
