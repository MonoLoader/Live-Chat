<?php
/**
 * Settings storage and defaults.
 *
 * @package captain-live-chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CAPTLC_Settings
 *
 * Reads/writes the single `captlc_settings` option.
 * Saving happens via CAPTLC_Ajax::save_settings() (called from the React Settings page).
 */
class CAPTLC_Settings {

	const OPTION_KEY = 'captlc_settings';

	/**
	 * Returns merged settings (defaults + saved).
	 *
	 * @return array
	 */
	public static function get_settings() {
		$defaults = array(
			'allowed_roles'                  => array( 'administrator' ),
			'allowed_users'                  => array(),
			'user_page_access'               => array(),
			'user_action_permissions'        => array(),
			'sound_enabled'                  => true,
			'email_notif'                    => true,
			'browser_notif'                  => true,
			'email_service_enabled'          => true,
			'reminder_email_enabled'         => true,
			'reminder_delay_hours'           => 4,
			'retention_days'                 => 0,
			'closed_ticket_email_enabled'    => false,
			'offline_message'                => __( 'Leave your message. We\'ll reply soon.', 'captain-live-chat' ),
			'widget_title'                   => __( 'Chat with us', 'captain-live-chat' ),
			'poll_interval_ms'               => 3000,
			'quick_replies'                  => array( __( 'Pricing', 'captain-live-chat' ), __( 'Support', 'captain-live-chat' ), __( 'Get a Demo', 'captain-live-chat' ) ),
			'delete_data_on_uninstall'       => false,
			'preserve_settings_on_uninstall' => false,
			'disable_christmas_snow'         => false,
			'show_branding'                  => false,
			'branding_text'                  => __( 'Powered by Captain Live Chat', 'captain-live-chat' ),
			'email_templates'                => array(
				'new_message' => array( 'subject' => '', 'body' => '' ),
				'reminder'    => array( 'subject' => '', 'body' => '' ),
				'closed'      => array( 'subject' => '', 'body' => '' ),
			),
		);

		$saved = get_option( self::OPTION_KEY, array() );
		$merged = wp_parse_args( $saved, $defaults );

		if ( empty( $merged['allowed_roles'] ) || ! is_array( $merged['allowed_roles'] ) ) {
			$merged['allowed_roles'] = array( 'administrator' );
			if ( is_array( $saved ) && empty( $saved['allowed_roles'] ) ) {
				$saved['allowed_roles'] = array( 'administrator' );
				update_option( self::OPTION_KEY, $saved );
			}
		}

		return $merged;
	}

	/**
	 * Whether the chat widget is enabled on the public site.
	 *
	 * The on/off switch lives in Widget Settings (Step 5) and is stored with
	 * the widget design. Defaults to true, also for installs that never saved
	 * it. Site owners/developers can override with the
	 * 'captlc_widget_enabled' filter.
	 *
	 * @return bool
	 */
	public static function is_widget_enabled() {
		$enabled = true;

		if ( class_exists( 'CAPTLC_Widget_Design' ) ) {
			$design  = CAPTLC_Widget_Design::get_settings();
			$enabled = ! isset( $design['widget_enabled'] ) || ! empty( $design['widget_enabled'] );
		}

		/**
		 * Filters whether the frontend chat widget is enabled.
		 *
		 * @param bool $enabled Current enabled state.
		 */
		return (bool) apply_filters( 'captlc_widget_enabled', $enabled );
	}

	/**
	 * Sanitizes and persists a settings array (called from the ajax save handler).
	 *
	 * @param array $raw Raw, unsanitized settings (typically from $_POST).
	 * @return array The sanitized settings that were saved.
	 */
	public static function save_settings( $raw ) {
		$existing = get_option( self::OPTION_KEY, array() );

		if ( isset( $raw['allowed_roles'] ) && is_array( $raw['allowed_roles'] ) ) {
			$allowed_roles = array_values( array_filter( array_map( 'sanitize_key', $raw['allowed_roles'] ) ) );
			if ( empty( $allowed_roles ) ) {
				$allowed_roles = array( 'administrator' );
			}
		} else {
			$allowed_roles = ! empty( $existing['allowed_roles'] ) && is_array( $existing['allowed_roles'] )
				? $existing['allowed_roles']
				: array( 'administrator' );
		}

		// offline_message / widget_title / poll_interval_ms / quick_replies are
		// intentionally NOT part of this form anymore - they're edited on the
		// Widget Designer page (CAPTLC_Widget_Design) and only fall back to the
		// static defaults from get_settings() above if that's ever empty.
		// allowed_users / user_page_access are likewise intentionally excluded -
		// they're edited on the Profile → Team Access screen via
		// save_team_access() below, and would otherwise get wiped to empty
		// every time this form (which doesn't include them) is submitted.
		$settings = array(
			'allowed_roles'                  => $allowed_roles,
			'sound_enabled'                  => ! empty( $raw['sound_enabled'] ) ? 1 : 0,
			'email_notif'                    => ! empty( $raw['email_notif'] ) ? 1 : 0,
			'browser_notif'                  => ! empty( $raw['browser_notif'] ) ? 1 : 0,
			'email_service_enabled'          => ! empty( $raw['email_service_enabled'] ) ? 1 : 0,
			'reminder_email_enabled'         => ! empty( $raw['reminder_email_enabled'] ) ? 1 : 0,
			'reminder_delay_hours'           => isset( $raw['reminder_delay_hours'] ) ? max( 1, min( 72, absint( $raw['reminder_delay_hours'] ) ) ) : 4,
			// 0 = keep chats forever; otherwise closed chats older than this many days are erased automatically.
			'retention_days'                 => isset( $raw['retention_days'] ) ? max( 0, min( 3650, absint( $raw['retention_days'] ) ) ) : 0,
			'closed_ticket_email_enabled'    => ! empty( $raw['closed_ticket_email_enabled'] ) ? 1 : 0,
			'delete_data_on_uninstall'       => ! empty( $raw['delete_data_on_uninstall'] ) ? 1 : 0,
			'preserve_settings_on_uninstall' => ! empty( $raw['preserve_settings_on_uninstall'] ) ? 1 : 0,
			'show_branding'                  => ! empty( $raw['show_branding'] ) ? 1 : 0,
			// sanitize_text_field() strips all HTML/tags, so no matter what a
			// site owner types here, it can never become a clickable link or
			// markup - always rendered as plain text (see widget-container.php).
			'branding_text'                  => isset( $raw['branding_text'] ) && '' !== trim( (string) $raw['branding_text'] )
				? sanitize_text_field( wp_unslash( $raw['branding_text'] ) )
				: __( 'Powered by Captain Live Chat', 'captain-live-chat' ),
		);

		if ( isset( $raw['disable_christmas_snow'] ) ) {
			$settings['disable_christmas_snow'] = ! empty( $raw['disable_christmas_snow'] ) ? 1 : 0;
		}

		if ( isset( $raw['email_templates'] ) ) {
			$raw_templates = is_string( $raw['email_templates'] )
				? json_decode( wp_unslash( $raw['email_templates'] ), true )
				: $raw['email_templates'];

			if ( is_array( $raw_templates ) ) {
				$sanitized_templates = array();
				foreach ( array( 'new_message', 'reminder', 'closed' ) as $tpl_key ) {
					if ( isset( $raw_templates[ $tpl_key ] ) && is_array( $raw_templates[ $tpl_key ] ) ) {
						$sanitized_templates[ $tpl_key ] = array(
							'subject' => isset( $raw_templates[ $tpl_key ]['subject'] )
								? sanitize_text_field( wp_unslash( $raw_templates[ $tpl_key ]['subject'] ) )
								: '',
							'body'    => isset( $raw_templates[ $tpl_key ]['body'] )
								? sanitize_textarea_field( wp_unslash( $raw_templates[ $tpl_key ]['body'] ) )
								: '',
						);
					}
				}
				$settings['email_templates'] = $sanitized_templates;
			}
		}

		// An administrator who unticks their own role must not lock
		// themselves out of the Inbox: keep the current user in the
		// specific-users list when no remaining role covers them.
		$current = wp_get_current_user();

		if ( $current && $current->ID ) {
			$covered = array_intersect( (array) $current->roles, $allowed_roles );
			$saved   = get_option( self::OPTION_KEY, array() );
			$users   = isset( $saved['allowed_users'] ) && is_array( $saved['allowed_users'] ) ? array_map( 'intval', $saved['allowed_users'] ) : array();

			if ( empty( $covered ) && ! in_array( (int) $current->ID, $users, true ) ) {
				$users[]                   = (int) $current->ID;
				$settings['allowed_users'] = $users;
			}
		}

		// Existing keys not covered by this form (e.g. offline_message,
		// widget_title, poll_interval_ms, quick_replies, allowed_users,
		// user_page_access) are preserved rather than wiped on save.
		$existing = get_option( self::OPTION_KEY, array() );
		$settings = array_merge( $existing, $settings );

		/**
		 * Filter sanitized settings before saving to database.
		 *
		 * @param array $settings Sanitized settings array.
		 * @param array $raw      Raw unsanitized POST array.
		 */
		$settings = (array) apply_filters( 'captlc_sanitize_settings', $settings, $raw );

		update_option( self::OPTION_KEY, $settings );
		delete_transient( 'captlc_agent_emails' );

		return self::get_settings();
	}

	/**
	 * Sanitizes and persists the "specific users" allow-list and their
	 * per-page access, from the Profile → Team Access screen. Only touches
	 * these two keys - everything else in the settings option (roles,
	 * notification toggles, etc.) is left exactly as it was.
	 *
	 * @param array $raw Raw, unsanitized POST data.
	 * @return array The sanitized settings that were saved.
	 */
	public static function save_team_access( $raw ) {
		$allowed_users = isset( $raw['allowed_users'] ) && is_array( $raw['allowed_users'] )
			? array_values( array_unique( array_map( 'absint', $raw['allowed_users'] ) ) )
			: array();

		$valid_pages = array_keys( CAPTLC_Roles::get_grantable_pages() );
		$page_access = array();

		if ( isset( $raw['user_page_access'] ) && is_string( $raw['user_page_access'] ) ) {
			$decoded = json_decode( wp_unslash( $raw['user_page_access'] ), true );

			if ( is_array( $decoded ) ) {
				foreach ( $decoded as $user_id => $pages ) {
					$user_id = absint( $user_id );
					if ( ! $user_id || ! is_array( $pages ) ) {
						continue;
					}
					$clean = array_values( array_intersect( array_map( 'sanitize_key', $pages ), $valid_pages ) );
					if ( ! empty( $clean ) ) {
						$page_access[ $user_id ] = $clean;
					}
				}
			}
		}

		$valid_actions      = array_keys( CAPTLC_Roles::get_optional_actions() );
		$action_permissions = array();

		if ( isset( $raw['user_action_permissions'] ) && is_string( $raw['user_action_permissions'] ) ) {
			$decoded = json_decode( wp_unslash( $raw['user_action_permissions'] ), true );

			if ( is_array( $decoded ) ) {
				foreach ( $decoded as $user_id => $actions ) {
					$user_id = absint( $user_id );
					if ( ! $user_id || ! is_array( $actions ) ) {
						continue;
					}
					$clean = array_values( array_intersect( array_map( 'sanitize_key', $actions ), $valid_actions ) );
					if ( ! empty( $clean ) ) {
						$action_permissions[ $user_id ] = $clean;
					}
				}
			}
		}

		// Never let a request strip the current admin's own Team Access, or
		// restrict their own page/action scope - the Team Access UI already
		// disables editing your own row for this reason (avoids accidental
		// self-lockout), but enforce it here too so a crafted/direct request
		// can't slip past that UI-only check.
		$current_user_id = get_current_user_id();
		if ( $current_user_id ) {
			if ( ! in_array( $current_user_id, $allowed_users, true ) ) {
				$allowed_users[] = $current_user_id;
			}
			unset( $page_access[ $current_user_id ] );
			unset( $action_permissions[ $current_user_id ] );
		}

		$existing = get_option( self::OPTION_KEY, array() );
		$settings = array_merge(
			$existing,
			array(
				'allowed_users'           => $allowed_users,
				'user_page_access'        => $page_access,
				'user_action_permissions' => $action_permissions,
			)
		);

		update_option( self::OPTION_KEY, $settings );
		delete_transient( 'captlc_agent_emails' );

		return self::get_settings();
	}
}
