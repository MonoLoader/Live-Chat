<?php
/**
 * Registers the admin menu page and mounts the React app.
 *
 * @since      0.0.1
 *
 * @package    captain-live-chat
 * @subpackage captain-live-chat/includes/admin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Captlc_Menu' ) ) {

	/**
	 * Class Captlc_Menu
	 *
	 * @since 0.0.1
	 */
	class Captlc_Menu {

		/**
		 * Constructor - registers hooks.
		 *
		 * @since 0.0.1
		 */
		public function __construct() {
			add_action( 'admin_menu', array( $this, 'captlc_admin_menu' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'captlc_admin_enqueue_scripts' ), 10, 1 );
			add_action( 'admin_enqueue_scripts', array( $this, 'captlc_admin_menu_upgrade_style' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'captlc_admin_menu_styles' ) );
			add_filter( 'plugin_action_links_' . CAPTLC_BASENAME, array( $this, 'captlc_plugin_action_links' ) );
			add_filter( 'plugin_row_meta', array( $this, 'captlc_plugin_row_meta' ), 10, 2 );
		}

		/**
		 * Builds the base64 SVG data URI used for the WP admin-menu icon.
		 *
		 * Reads the single source-of-truth logo at assets/img/logo.svg so the
		 * same artwork is reused everywhere (WP left menu here, React app
		 * sidebar via captlc_data.plugin_url) - replace that one file to
		 * update the logo everywhere it appears.
		 *
		 * @since 0.0.1
		 * @return string Data URI, or the dashicon fallback if the file is missing.
		 */
		private static function captlc_menu_icon() {
			$path = CAPTLC_PATH . 'assets/img/logo.svg';

			if ( ! file_exists( $path ) ) {
				return 'dashicons-format-chat';
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_file_get_contents -- static asset bundled with the plugin.
			$svg = file_get_contents( $path );

			return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		}

		/**
		 * Registers the top level admin menu and submenus.
		 *
		 * @since 0.0.1
		 */
		public function captlc_admin_menu() {
			// Admins always get full access. Non-admin users who've been granted
			// chat-reply permission (Settings → Who can reply) get the menu too,
			// just capped to 'read' so WP itself doesn't block the page render -
			// see captlc_menu_page_template() for the actual gate, and the React
			// sidebar hides admin-only sections for these users.
			$is_admin      = current_user_can( 'manage_options' );
			$is_agent_only = ! $is_admin && class_exists( 'CAPTLC_Roles' ) && CAPTLC_Roles::can_reply( get_current_user_id() );

			if ( ! $is_admin && ! $is_agent_only ) {
				return;
			}

			$capability = $is_admin ? 'manage_options' : 'read';

			// If Captain Live Chat Pro's white-label settings have set a custom
			// name/logo, use them for the native WP admin menu too. Empty by
			// default - only Pro's settings page ever writes these options.
			// White labelling is a Pro feature: the saved branding only applies while Pro is active.
			$wl_active  = class_exists( 'CAPTLC_Pro' );
			$wl_name    = $wl_active ? get_option( 'captlc_white_label_name', '' ) : '';
			$wl_logo    = $wl_active ? get_option( 'captlc_white_label_logo_url', '' ) : '';
			$menu_title = $wl_name ? esc_html( $wl_name ) : __( 'Captain Live Chat', 'captain-live-chat' );
			$page_title = $wl_name ? $wl_name : __( 'Captain Live Chat', 'captain-live-chat' );

			// Number of people waiting for an answer, shown next to the main
			// menu name and next to "Inbox". Page titles stay plain text.
			$unread_bubble = '';
			if ( class_exists( 'CAPTLC_DB' ) && class_exists( 'CAPTLC_Unread' ) ) {
				$unread_bubble = CAPTLC_Unread::bubble_html( CAPTLC_DB::get_unread_summary( 1 )['threads'] );
			}
			$menu_icon = $wl_logo ? esc_url( $wl_logo ) : self::captlc_menu_icon();

			// Optional pages (Analytics, Settings, AI Agent, Widget Settings,
			// Canned Responses, History) are gated per-user, set from Profile →
			// Team Access. Admins get all of them; agents only see the
			// submenu entry for a page if it's in their allowed list -
			// otherwise 'do_not_allow' hides that specific item, while still
			// letting the same agent through on pages they ARE allowed.
			$allowed_pages = $is_admin || ! class_exists( 'CAPTLC_Roles' )
				? array()
				: CAPTLC_Roles::get_user_allowed_pages( get_current_user_id() );

			$page_capability = function ( $slug ) use ( $is_admin, $capability, $allowed_pages ) {
				if ( $is_admin ) {
					return $capability;
				}
				return in_array( $slug, $allowed_pages, true ) ? 'read' : 'do_not_allow';
			};

			add_menu_page(
				$page_title,
				$menu_title . $unread_bubble,
				$capability,
				'captain-live-chat',
				array( $this, 'captlc_menu_page_template' ),
				$menu_icon,
				26
			);

			add_submenu_page(
				'captain-live-chat',
				__( 'Inbox', 'captain-live-chat' ),
				__( 'Inbox', 'captain-live-chat' ) . $unread_bubble,
				$capability,
				'captain-live-chat',
				array( $this, 'captlc_menu_page_template' )
			);

			add_submenu_page(
				'captain-live-chat',
				__( 'Chat Widget', 'captain-live-chat' ),
				__( 'Chat Widget', 'captain-live-chat' ),
				$page_capability( 'widget-settings' ),
				'admin.php?page=captain-live-chat#/widget-settings'
			);

			// Insights & Tools.
			add_submenu_page(
				'captain-live-chat',
				__( 'Analytics', 'captain-live-chat' ),
				__( 'Analytics', 'captain-live-chat' ),
				$page_capability( 'analytics' ),
				'admin.php?page=captain-live-chat#/analytics'
			);

			add_submenu_page(
				'captain-live-chat',
				__( 'Canned Responses', 'captain-live-chat' ),
				__( 'Canned Responses', 'captain-live-chat' ),
				$page_capability( 'canned-replies' ),
				'admin.php?page=captain-live-chat#/canned-replies'
			);

			add_submenu_page(
				'captain-live-chat',
				__( 'Live Visitors', 'captain-live-chat' ),
				__( 'Live Visitors', 'captain-live-chat' ) . ( class_exists( 'CAPTLC_Pro' ) ? '' : ' <span class="captlc-menu-pro-tag">' . esc_html__( 'Pro', 'captain-live-chat' ) . '</span>' ),
				$capability,
				'admin.php?page=captain-live-chat#/live-visitors'
			);

			// AI & Automation.
			add_submenu_page(
				'captain-live-chat',
				__( 'AI Agent', 'captain-live-chat' ),
				// The AI Agent needs Captain Live Chat Pro: say so in the menu.
				__( 'AI Agent', 'captain-live-chat' ) . ( class_exists( 'CAPTLC_Pro' ) ? '' : ' <span class="captlc-menu-pro-tag">' . esc_html__( 'Pro', 'captain-live-chat' ) . '</span>' ),
				$page_capability( 'ai-settings' ),
				'admin.php?page=captain-live-chat#/ai-settings'
			);

			// MCP is admin-only - every MCP ability requires manage_options.
			add_submenu_page(
				'captain-live-chat',
				__( 'MCP', 'captain-live-chat' ),
				__( 'MCP', 'captain-live-chat' ),
				'manage_options',
				'admin.php?page=captain-live-chat#/mcp'
			);

			// General.
			add_submenu_page(
				'captain-live-chat',
				__( 'History', 'captain-live-chat' ),
				__( 'History', 'captain-live-chat' ),
				$page_capability( 'history' ),
				'admin.php?page=captain-live-chat#/history'
			);

			add_submenu_page(
				'captain-live-chat',
				__( 'Settings', 'captain-live-chat' ),
				__( 'Settings', 'captain-live-chat' ),
				$page_capability( 'settings' ),
				'admin.php?page=captain-live-chat#/settings'
			);

			// Extra Options.
			if ( ! ( $wl_active && get_option( 'captlc_white_label_hide_help' ) ) ) {
				add_submenu_page(
					'captain-live-chat',
					__( 'Help', 'captain-live-chat' ),
					__( 'Help', 'captain-live-chat' ),
					$capability,
					'admin.php?page=captain-live-chat#/help'
				);
			}

			add_submenu_page(
				'captain-live-chat',
				__( 'White Label', 'captain-live-chat' ),
				__( 'White Label', 'captain-live-chat' ),
				$page_capability( 'white-label' ),
				'admin.php?page=captain-live-chat#/white-label'
			);

			if ( ! ( $wl_active && get_option( 'captlc_white_label_hide_products' ) ) ) {
				add_submenu_page(
					'captain-live-chat',
					__( 'Our Products', 'captain-live-chat' ),
					__( 'Our Products', 'captain-live-chat' ),
					$capability,
					'admin.php?page=captain-live-chat#/our-products'
				);
			}

			// Nothing to upgrade to once Pro is active.
			if ( ! class_exists( 'CAPTLC_Pro' ) ) {
				// [SEASONAL SALE] Append compact sale pill (e.g. "20% OFF") when a scheduled sale is active.
				$sale_badge = class_exists( 'Captlc_Seasonal_Sale' ) ? Captlc_Seasonal_Sale::get_menu_sale_badge() : '';
				add_submenu_page(
					'captain-live-chat',
					__( 'Upgrade Now', 'captain-live-chat' ),
					__( 'Upgrade Now', 'captain-live-chat' ) . ' <span class="captlc-menu-crown" aria-hidden="true">&#9813;</span>' . $sale_badge,
					$capability,
					'admin.php?page=captain-live-chat#/upgrade'
				);
			}
		}

		/**
		 * Enqueues styling for the gold "Upgrade Now" submenu item and crown icon.
		 *
		 * @since 1.1.3
		 * @return void
		 */
		public function captlc_admin_menu_upgrade_style() {
			if ( class_exists( 'CAPTLC_Pro' ) ) {
				return;
			}

			$css = '#adminmenu #toplevel_page_captain-live-chat .captlc-menu-crown { color: #ffb900; margin-left: 2px; } #adminmenu #toplevel_page_captain-live-chat ul li a[href$="#/upgrade"] { color: #ffb900 !important; font-weight: 600; } #adminmenu #toplevel_page_captain-live-chat ul li a[href$="#/upgrade"]:hover { color: #ffd75e !important; } .captlc-menu-sale-badge { display: inline-block; margin-left: 5px; padding: 1px 5px; border-radius: 3px; font-size: 9px; font-weight: 700; line-height: 1.4; letter-spacing: .02em; color: #fff; background: #16a34a; vertical-align: middle; } .captlc-menu-sale-badge--new-year { background: #dc2626; }';

			wp_register_style( 'captlc-admin-menu-upgrade', false, array(), CAPTLC_VERSION );
			wp_enqueue_style( 'captlc-admin-menu-upgrade' );
			wp_add_inline_style( 'captlc-admin-menu-upgrade', $css );
		}

		/**
		 * Enqueues styling for the Captain Live Chat WordPress admin menu icon.
		 *
		 * Styles the menu icon:
		 * - Uses currentColor to follow WordPress admin color schemes (Light, Dark, Modern, etc.)
		 *
		 * @since 1.1.3
		 * @return void
		 */
		public function captlc_admin_menu_styles() {
			$logo_url = CAPTLC_URL . 'assets/img/logo.svg';

			$css = '
				#adminmenu #toplevel_page_captain-live-chat .wp-menu-image {
					display: flex;
					align-items: center;
					justify-content: center;
				}
				#adminmenu #toplevel_page_captain-live-chat .wp-menu-image img {
					display: none !important;
				}
				#adminmenu #toplevel_page_captain-live-chat .wp-menu-image::before {
					content: "" !important;
					display: block !important;
					width: 20px !important;
					height: 20px !important;
					background-color: currentColor;
					-webkit-mask: url("' . esc_url( $logo_url ) . '") no-repeat center / contain;
					mask: url("' . esc_url( $logo_url ) . '") no-repeat center / contain;
					opacity: 0.85;
					transition: opacity 0.2s ease;
				}
				#adminmenu #toplevel_page_captain-live-chat:hover .wp-menu-image::before,
				#adminmenu #toplevel_page_captain-live-chat.wp-has-current-submenu .wp-menu-image::before,
				#adminmenu #toplevel_page_captain-live-chat.current .wp-menu-image::before {
					opacity: 1 !important;
				}
			';

			wp_register_style( 'captlc-admin-menu-icon', false, array(), CAPTLC_VERSION );
			wp_enqueue_style( 'captlc-admin-menu-icon' );
			wp_add_inline_style( 'captlc-admin-menu-icon', $css );
		}

		/**
		 * Outputs the React app mount point.
		 *
		 * @since 0.0.1
		 */
		public function captlc_menu_page_template() {
			$is_admin = current_user_can( 'manage_options' );
			$is_agent = $is_admin || ( class_exists( 'CAPTLC_Roles' ) && CAPTLC_Roles::can_reply( get_current_user_id() ) );

			if ( ! $is_agent ) {
				wp_die( esc_html__( 'You do not have permission to access Captain Live Chat.', 'captain-live-chat' ) );
			}

			echo '<div id="captain-live-chat-app"></div>';
		}

		/**
		 * Enqueues the compiled React app and localizes plugin data.
		 * Only loads on the plugin's own admin page.
		 *
		 * @since 0.0.1
		 * @param string $hook Current admin page hook suffix.
		 * @return void
		 */
		public function captlc_admin_enqueue_scripts( $hook ) {
			if ( 'toplevel_page_captain-live-chat' !== $hook ) {
				return;
			}

			$asset_file = CAPTLC_PATH . 'build/index.asset.php';

			if ( ! file_exists( $asset_file ) ) {
				return;
			}

			$asset = require $asset_file;

			// Versioned by file time, so browsers fetch the new stylesheet after
			// every build (the plugin version does not change on each build).
			wp_enqueue_style(
				'captlc-admin-css',
				CAPTLC_URL . 'build/index.css',
				array(),
				CAPTLC_VERSION . '.' . filemtime( CAPTLC_PATH . 'build/index.css' )
			);
			wp_style_add_data( 'captlc-admin-css', 'rtl', 'replace' );

			wp_enqueue_style(
				'captlc-admin-overrides',
				CAPTLC_URL . 'assets/css/admin.css',
				array(),
				CAPTLC_VERSION
			);

			wp_enqueue_media();

			wp_enqueue_script(
				'captlc-admin-script',
				CAPTLC_URL . 'build/index.js',
				$asset['dependencies'],
				$asset['version'],
				true
			);

			wp_set_script_translations( 'captlc-admin-script', 'captain-live-chat', CAPTLC_PATH . 'languages' );

			// Safely call static methods only if classes are loaded.
			$settings      = class_exists( 'CAPTLC_Settings' ) ? CAPTLC_Settings::get_settings() : array();

			// Seasonal Christmas snow effect (auto-hides after 2027-01-05; standalone file).
			$snow_js_path         = CAPTLC_PATH . 'assets/js/christmas-snow.js';
			$snow_js_ver          = file_exists( $snow_js_path ) ? filemtime( $snow_js_path ) : CAPTLC_VERSION;
			$captlc_snow_disabled = isset( $settings['disable_christmas_snow'] ) && ( '1' === (string) $settings['disable_christmas_snow'] || true === $settings['disable_christmas_snow'] || 1 === $settings['disable_christmas_snow'] );
			if ( ! $captlc_snow_disabled && current_time( 'Y-m-d' ) <= '2027-01-05' ) {
				wp_enqueue_script( 'captlc-christmas-snow', CAPTLC_URL . 'assets/js/christmas-snow.js', array(), $snow_js_ver, true );
			}
			$roles         = class_exists( 'CAPTLC_Roles' ) ? CAPTLC_Roles::get_selectable_roles() : array();
			$users         = class_exists( 'CAPTLC_Roles' )
				? ( current_user_can( 'manage_options' ) ? CAPTLC_Roles::get_selectable_users() : CAPTLC_Roles::get_agent_directory() )
				: array();
			$canned        = class_exists( 'CAPTLC_Canned_Replies' ) ? CAPTLC_Canned_Replies::all() : array();
			$widget_design = class_exists( 'CAPTLC_Widget_Design' ) ? CAPTLC_Widget_Design::get_raw_option() : array();

			$agent_profile    = class_exists( 'CAPTLC_DB' ) ? CAPTLC_DB::get_agent_profile( get_current_user_id() ) : array();
			$optional_pages   = class_exists( 'CAPTLC_Roles' ) ? CAPTLC_Roles::get_grantable_pages() : array();
			$allowed_pages    = class_exists( 'CAPTLC_Roles' ) ? CAPTLC_Roles::get_user_allowed_pages( get_current_user_id() ) : array();
			$optional_actions = class_exists( 'CAPTLC_Roles' ) ? CAPTLC_Roles::get_optional_actions() : array();
			$allowed_actions  = class_exists( 'CAPTLC_Roles' ) ? CAPTLC_Roles::get_user_allowed_actions( get_current_user_id() ) : array();

			wp_localize_script(
				'captlc-admin-script',
				'captlc_data',
				array(
					'is_pro'           => class_exists( 'CAPTLC_Pro' ),
					'ajax_url'         => admin_url( 'admin-ajax.php' ),
					'nonce'            => wp_create_nonce( CAPTLC_Ajax::NONCE_ACTION ),
					'home_url'         => esc_url( home_url( '/' ) ),
					'has_woocommerce'  => class_exists( 'WooCommerce' ),
					'settings'         => $settings,
					// Telegram config for the Settings page, admins only. Never includes the bot token.
					// Slack / Discord / webhook config for the Integrations tab, admins only. Never includes URLs or secrets.
					'webhooks'         => ( class_exists( 'CAPTLC_Webhooks' ) && current_user_can( 'manage_options' ) ) ? CAPTLC_Webhooks::get_public_config() : array(),
					'telegram'         => ( class_exists( 'CAPTLC_Telegram' ) && current_user_can( 'manage_options' ) ) ? CAPTLC_Telegram::get_public_config() : array(),
					'roles'            => $roles,
					'users'            => $users,
					'optional_pages'   => $optional_pages,
					'allowed_pages'    => $allowed_pages,
					'optional_actions' => $optional_actions,
					'allowed_actions'  => $allowed_actions,
					'agent_online'     => ! empty( $agent_profile['is_online'] ),
					'agent_profile'    => array(
						'company_name'       => isset( $agent_profile['company_name'] ) ? $agent_profile['company_name'] : '',
						'country'            => isset( $agent_profile['country'] ) ? $agent_profile['country'] : '',
						'address'            => isset( $agent_profile['address'] ) ? $agent_profile['address'] : '',
						'preferred_language' => isset( $agent_profile['preferred_language'] ) ? $agent_profile['preferred_language'] : 'en',
						'availability_mode'  => isset( $agent_profile['availability_mode'] ) ? $agent_profile['availability_mode'] : 'status',
						// Sent as a UTC epoch ms timestamp (not the raw MySQL
						// site-local string) so the browser can format it
						// correctly regardless of the visitor's own timezone;
						// null if this agent has never been marked online/
						// offline yet.
						'last_active_at'     => isset( $agent_profile['last_active_at'] ) && $agent_profile['last_active_at']
							? strtotime( get_gmt_from_date( $agent_profile['last_active_at'] ) . ' GMT' ) * 1000
							: null,
					),
					'current_user'     => array(
						'id'         => get_current_user_id(),
						'name'       => wp_get_current_user()->display_name,
						'email'      => wp_get_current_user()->user_email,
						'avatar_url' => get_avatar_url( get_current_user_id(), array( 'size' => 128 ) ),
					),
					'poll_interval'    => absint( isset( $settings['poll_interval_ms'] ) ? $settings['poll_interval_ms'] : 3000 ),
					'sound_enabled'    => ! empty( $settings['sound_enabled'] ),
					'browser_notif'    => ! empty( $settings['browser_notif'] ),
					'captlc_version'   => CAPTLC_VERSION,
					'snow_ver'         => $snow_js_ver,
					'wp_version'       => get_bloginfo( 'version' ),
					'plugin_url'       => CAPTLC_URL,
					'text_domain'      => 'captain-live-chat',
					'canned_replies'   => $canned,
					'widget_design'    => $widget_design,
					'current_user_id'  => get_current_user_id(),
					'is_admin'         => current_user_can( 'manage_options' ),
					'unread_count'     => class_exists( 'CAPTLC_DB' ) ? (int) CAPTLC_DB::get_unread_summary( 1 )['threads'] : 0,
					// Only Captain Live Chat Pro's white-label settings page ever
					// writes this option - the free plugin only reads it so the
					// menu/sidebar can display whatever branding was set, and
					// falls back to the real plugin name/logo when it's empty.
					'white_label'      => ( class_exists( 'CAPTLC_Pro' ) && class_exists( 'CAPTLC_White_Label' ) )
						? CAPTLC_White_Label::get_config()
						: array(
							'name'     => class_exists( 'CAPTLC_Pro' ) ? get_option( 'captlc_white_label_name', '' ) : '',
							'logo_url' => class_exists( 'CAPTLC_Pro' ) ? get_option( 'captlc_white_label_logo_url', '' ) : '',
						),
					// [SEASONAL SALE] Remove when deleting `includes/admin/seasonal-sale/`.
					'active_sale'      => class_exists( 'Captlc_Seasonal_Sale' ) ? Captlc_Seasonal_Sale::get_active_sale_for_js() : null,
				)
			);
		}

		/**
		 * Adds action links on the Plugins screen (under plugin name).
		 *
		 * @since 1.1.3
		 * @param array $links Existing action links.
		 * @return array Modified action links.
		 */
		public function captlc_plugin_action_links( $links ) {
			$action_links = array(
				'settings' => sprintf(
					'<a href="%1$s">%2$s</a>',
					esc_url( admin_url( 'admin.php?page=captain-live-chat' ) ),
					esc_html__( 'Settings', 'captain-live-chat' )
				),
			);

			if ( ! class_exists( 'CAPTLC_Pro' ) ) {
				$pro_url = 'https://devangvachheta.gumroad.com/l/cytsgs?utm_source=plugins_page&utm_medium=action_link&utm_campaign=captain_live_chat&utm_content=action_link_cta';
				$action_links['upgrade'] = sprintf(
					'<a href="%1$s" target="_blank" rel="noopener noreferrer" style="color:#d63638;font-weight:600;">%2$s</a>',
					esc_url( $pro_url ),
					esc_html__( 'Upgrade to Pro', 'captain-live-chat' )
				);
			}

			return array_merge( $action_links, $links );
		}

		/**
		 * Adds row meta links on the Plugins screen (under description).
		 *
		 * @since 1.1.3
		 * @param array  $links Existing row meta links.
		 * @param string $file  Plugin file the row belongs to.
		 * @return array Modified row meta links.
		 */
		public function captlc_plugin_row_meta( $links, $file ) {
			if ( CAPTLC_BASENAME !== $file ) {
				return $links;
			}

			$row_meta = array(
				'video_tutorials' => sprintf(
					'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
					esc_url( 'https://www.youtube.com/@captaininfokit' ),
					esc_html__( 'Video Tutorials', 'captain-live-chat' )
				),
				'community'       => sprintf(
					'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
					esc_url( 'https://www.facebook.com/captaininfokit/' ),
					esc_html__( 'Join Community', 'captain-live-chat' )
				),
				'request_feature' => sprintf(
					'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
					esc_url( 'https://discord.gg/wKHDy2pyS6' ),
					esc_html__( 'Request Feature', 'captain-live-chat' )
				),
				'support'         => sprintf(
					'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
					esc_url( 'https://wordpress.org/support/plugin/captain-live-chat/' ),
					esc_html__( 'Support', 'captain-live-chat' )
				),
			);

			return array_merge( $links, $row_meta );
		}
	}
}
