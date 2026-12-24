<?php
/**
 * Seasonal & Upcoming Sale Campaign Manager for Captain Live Chat.
 *
 * Centralizes upcoming sale schedules (loaded from `campaigns.php`),
 * WordPress admin-wide sale notices, submenu badges, and React app promo data.
 *
 * ============================================================================
 * NEXT VERSION CLEANUP:
 * Before releasing a new version, check `includes/admin/seasonal-sale/campaigns.php`.
 * Remove expired campaigns, or delete `includes/admin/seasonal-sale/` and
 * `src/seasonal-sale/` (and search `[SEASONAL SALE]` markers to unhook).
 *
 * PORTABILITY NOTE (for the other 6 Captain plugins):
 * Copy the `includes/admin/seasonal-sale/` and `src/seasonal-sale/` folders,
 * rename the `Captlc_` prefix, and update `get_plugin_config()` + `captlc_data`.
 * The shared constant `CAPTAIN_SEASONAL_SALE_NOTICE_RENDERED` and shared WP
 * notice dismissal user-meta prefix prevent duplicate WP-wide notices when
 * multiple Captain plugins are active on the same site.
 * ============================================================================
 *
 * @package    captain-live-chat
 * @subpackage captain-live-chat/includes/admin/seasonal-sale
 * @since      1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Captlc_Seasonal_Sale' ) ) {

	/**
	 * Class Captlc_Seasonal_Sale
	 */
	class Captlc_Seasonal_Sale {

		/**
		 * Singleton instance.
		 *
		 * @var Captlc_Seasonal_Sale|null
		 */
		private static $instance = null;

		/**
		 * Production default: '' (campaigns activate strictly on their scheduled dates).
		 * Set temporarily to a campaign ID (e.g. 'green-monday-2026' or 'new-year-2026')
		 * ONLY during local QA, and reset to '' before shipping.
		 */
		const TEST_FORCE_SALE_ID = '';

		/**
		 * Initiator.
		 *
		 * @return Captlc_Seasonal_Sale
		 */
		public static function get_instance() {
			if ( null === self::$instance ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		/**
		 * Plugin-specific configuration.
		 * Update ONLY this method when porting to the other 6 Captain plugins.
		 *
		 * @return array
		 */
		public static function get_plugin_config() {
			return array(
				'prefix'             => 'captlc',
				'plugin_slug'        => 'captain-live-chat',
				'plugin_name'        => __( 'Captain Live Chat', 'captain-live-chat' ),
				'plugin_tagline'     => __( 'Live Chat, Chatbots & Team Support Inbox', 'captain-live-chat' ),
				'pro_url'            => 'https://devangvachheta.gumroad.com/l/cytsgs',
				'bundle_url'         => 'https://devangvachheta.gumroad.com/l/captain-plugins-bundle',
				'utm_product'        => 'captain_live_chat_pro',
				'admin_page_slug'    => 'captain-live-chat',
				'white_label_option' => 'captlc_white_label_settings',
				'pro_class'          => 'CAPTLC_Pro',
				'pro_filter'         => 'captlc_is_pro_active',
				'version'            => defined( 'CAPTLC_VERSION' ) ? CAPTLC_VERSION : '1.0.0',
			);
		}

		/**
		 * Scheduled sale campaigns (loaded from `campaigns.php`).
		 * Dates are evaluated in the site's WordPress timezone via current_time( 'Y-m-d' ).
		 *
		 * @return array
		 */
		public static function get_campaigns() {
			static $campaigns = null;
			if ( null === $campaigns ) {
				$file      = __DIR__ . '/campaigns.php';
				$loaded    = file_exists( $file ) ? include $file : array();
				$campaigns = is_array( $loaded ) ? $loaded : array();
			}
			return $campaigns;
		}

		/**
		 * Constructor.
		 */
		public function __construct() {
			add_action( 'admin_init', array( $this, 'maybe_reset_test_dismissals' ) );
			add_action( 'admin_notices', array( $this, 'render_wp_admin_notice' ), 5 );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_wp_notice_assets' ) );
			add_action( 'in_admin_header', array( $this, 'suppress_third_party_dashboard_notices' ), 999 );
			add_action( 'wp_ajax_captlc_dismiss_sale_surface', array( $this, 'ajax_dismiss_surface' ) );
		}

		/**
		 * Keep the plugin's own React dashboard free of distracting WP / third-party admin notices.
		 *
		 * @return void
		 */
		public function suppress_third_party_dashboard_notices() {
			$cfg  = self::get_plugin_config();
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
			if ( $cfg['admin_page_slug'] !== $page ) {
				return;
			}

			global $wp_filter;
			foreach ( array( 'admin_notices', 'all_admin_notices', 'user_admin_notices', 'network_admin_notices' ) as $hook ) {
				if ( empty( $wp_filter[ $hook ] ) || ! is_object( $wp_filter[ $hook ] ) || empty( $wp_filter[ $hook ]->callbacks ) ) {
					continue;
				}
				foreach ( $wp_filter[ $hook ]->callbacks as $priority => $callbacks ) {
					foreach ( $callbacks as $id => $callback ) {
						// Preserve only critical pro compatibility notices from this plugin if any exist.
						$keep = false;
						if ( is_array( $callback['function'] ) && is_string( $callback['function'][1] ) ) {
							if ( false !== strpos( $callback['function'][1], 'outdated_pro_notice' ) || false !== strpos( $callback['function'][1], 'missing_free_notice' ) ) {
								$keep = true;
							}
						}
						if ( ! $keep ) {
							unset( $wp_filter[ $hook ]->callbacks[ $priority ][ $id ] );
						}
					}
				}
			}
		}

		/**
		 * Allow admins to reset dismissed sale surfaces during testing via `?captlc_reset_sale=1`.
		 *
		 * @return void
		 */
		public function maybe_reset_test_dismissals() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( empty( $_GET['captlc_reset_sale'] ) || ! current_user_can( 'manage_options' ) ) {
				return;
			}
			$user_id = get_current_user_id();
			if ( ! $user_id ) {
				return;
			}
			foreach ( array_keys( self::get_campaigns() ) as $sale_id ) {
				foreach ( array( 'wp_notice', 'dashboard_banner', 'create_card' ) as $surface ) {
					delete_user_meta( $user_id, self::get_dismiss_meta_key( $surface, $sale_id ) );
				}
			}
		}

		/**
		 * Whether an admin explicitly requested a sale preview via URL query parameter.
		 * Supports `?captlc_preview_sale=green-monday-2026` or `?captlc_preview_sale=new-year-2026`
		 * (also accepts short aliases `green-monday`, `new-year`, `1`, `2`).
		 *
		 * @return string Empty string if not previewing, otherwise campaign ID.
		 */
		public static function get_preview_campaign_id() {
			if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
				return '';
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( empty( $_GET['captlc_preview_sale'] ) ) {
				return '';
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$raw = sanitize_key( wp_unslash( $_GET['captlc_preview_sale'] ) );

			$aliases = array(
				'1'                 => 'green-monday-2026',
				'green-monday'      => 'green-monday-2026',
				'green-monday-2026' => 'green-monday-2026',
				'2'                 => 'new-year-2026',
				'new-year'          => 'new-year-2026',
				'new-year-2026'     => 'new-year-2026',
				'christmas'         => 'new-year-2026',
			);

			return isset( $aliases[ $raw ] ) ? $aliases[ $raw ] : '';
		}

		/**
		 * Returns the currently active sale campaign (or previewed campaign), or null if none.
		 *
		 * @return array|null
		 */
		public static function get_active_sale() {
			$campaigns  = self::get_campaigns();
			$preview_id = self::get_preview_campaign_id();

			if ( $preview_id && isset( $campaigns[ $preview_id ] ) ) {
				$sale                   = $campaigns[ $preview_id ];
				$sale['is_preview']     = true;
				$sale['is_forced_test'] = false;
				return $sale;
			}

			if ( '' !== self::TEST_FORCE_SALE_ID && isset( $campaigns[ self::TEST_FORCE_SALE_ID ] ) ) {
				$sale                   = $campaigns[ self::TEST_FORCE_SALE_ID ];
				$sale['is_preview']     = false;
				$sale['is_forced_test'] = true;
				return $sale;
			}

			$today = current_time( 'Y-m-d' );
			foreach ( $campaigns as $campaign ) {
				if ( $today >= $campaign['start_date'] && $today <= $campaign['end_date'] ) {
					$campaign['is_preview']     = false;
					$campaign['is_forced_test'] = false;
					return $campaign;
				}
			}

			return null;
		}

		/**
		 * Check whether Pro is active for this plugin.
		 *
		 * @return bool
		 */
		public static function is_pro_active() {
			$cfg = self::get_plugin_config();
			if ( ! empty( $cfg['pro_class'] ) && class_exists( $cfg['pro_class'] ) ) {
				return true;
			}
			if ( ! empty( $cfg['pro_filter'] ) && apply_filters( $cfg['pro_filter'], false ) ) {
				return true;
			}
			return false;
		}

		/**
		 * Check whether White Label explicitly hid promo banners.
		 *
		 * @return bool
		 */
		public static function is_hidden_by_white_label() {
			$wl = ( class_exists( 'CAPTLC_Pro' ) && class_exists( 'CAPTLC_White_Label' ) && method_exists( 'CAPTLC_White_Label', 'get_config' ) )
				? CAPTLC_White_Label::get_config()
				: get_option( 'captlc_white_label_settings', array() );
			if ( ! empty( $wl['hide_items'] ) && is_array( $wl['hide_items'] ) && in_array( 'promo-banners', $wl['hide_items'], true ) ) {
				return true;
			}
			return false;
		}

		/**
		 * Check if a specific surface has been dismissed by the current user for the given campaign.
		 *
		 * @param string $surface Surface key: wp_notice | dashboard_banner | create_card.
		 * @param string $sale_id Campaign ID.
		 * @return bool
		 */
		public static function is_surface_dismissed( $surface, $sale_id ) {
			$user_id = get_current_user_id();
			if ( ! $user_id || ! $sale_id ) {
				return false;
			}

			$meta_key = self::get_dismiss_meta_key( $surface, $sale_id );
			return ! empty( get_user_meta( $user_id, $meta_key, true ) );
		}

		/**
		 * Resolve the user-meta key used to store dismissal for a surface & campaign.
		 *
		 * @param string $surface Surface key.
		 * @param string $sale_id Campaign ID.
		 * @return string
		 */
		private static function get_dismiss_meta_key( $surface, $sale_id ) {
			$safe_sale = sanitize_key( $sale_id );
			if ( 'wp_notice' === $surface ) {
				// Shared across all Captain plugins so dismissing the WP-wide sale notice once hides it everywhere.
				return 'captain_sale_notice_dismissed_' . $safe_sale;
			}
			$cfg = self::get_plugin_config();
			return $cfg['prefix'] . '_sale_' . sanitize_key( $surface ) . '_dismissed_' . $safe_sale;
		}

		/**
		 * Build a UTM-tagged URL for a Gumroad target.
		 *
		 * @param string $base_url     Base Gumroad product/bundle URL.
		 * @param string $utm_source   Surface identifier.
		 * @param string $utm_campaign Campaign UTM slug.
		 * @param string $utm_content  CTA identifier.
		 * @return string
		 */
		public static function build_deal_url( $base_url, $utm_source, $utm_campaign, $utm_content ) {
			return add_query_arg(
				array(
					'utm_source'   => rawurlencode( $utm_source ),
					'utm_medium'   => 'seasonal_sale',
					'utm_campaign' => rawurlencode( $utm_campaign ),
					'utm_content'  => rawurlencode( $utm_content ),
				),
				$base_url
			);
		}

		/**
		 * Data payload passed into `captlc_data.active_sale` for the React dashboard.
		 *
		 * @return array|null
		 */
		public static function get_active_sale_for_js() {
			$sale = self::get_active_sale();
			if ( ! $sale ) {
				return null;
			}

			$is_preview     = ! empty( $sale['is_preview'] );
			$is_forced_test = ! empty( $sale['is_forced_test'] );
			if ( ! $is_preview && ! $is_forced_test && ( self::is_pro_active() || self::is_hidden_by_white_label() ) ) {
				return null;
			}

			$cfg = self::get_plugin_config();

			return array(
				'id'                  => $sale['id'],
				'name'                => $sale['name'],
				'short_name'          => $sale['short_name'],
				'badge'               => $sale['badge'],
				'emoji'               => $sale['emoji'],
				'discount'            => $sale['discount'],
				'discount_pct'        => $sale['discount_pct'],
				'coupon_code'         => $sale['coupon_code'],
				'bundle_discount'     => isset( $sale['bundle_discount'] ) ? $sale['bundle_discount'] : '',
				'bundle_coupon_code'  => isset( $sale['bundle_coupon_code'] ) ? $sale['bundle_coupon_code'] : '',
				'bundle_price'        => isset( $sale['bundle_price'] ) ? $sale['bundle_price'] : '',
				'date_label'          => $sale['date_label'],
				'start_date'          => $sale['start_date'],
				'end_date'            => $sale['end_date'],
				'theme'               => $sale['theme'],
				'headline'            => $sale['headline'],
				'description'         => $sale['description'],
				'cta_label'           => $sale['cta_label'],
				'is_preview'          => $is_preview,
				'is_forced_test'      => $is_forced_test,
				'sale_nonce'         => wp_create_nonce( 'captlc_sale_nonce' ),
				'dashboard_url'      => admin_url( 'admin.php?page=' . $cfg['admin_page_slug'] ),
				'upgrade_url'        => admin_url( 'admin.php?page=' . $cfg['admin_page_slug'] . '#/upgrade' ),
				'pro_url_sidebar'    => self::build_deal_url( $cfg['pro_url'], 'sidebar_sale', $sale['utm_campaign'], 'sidebar_cta' ),
				'pro_url_dashboard'  => self::build_deal_url( $cfg['pro_url'], 'dashboard_sale', $sale['utm_campaign'], 'dashboard_cta' ),
				'pro_url_create'     => self::build_deal_url( $cfg['pro_url'], 'create_card_sale', $sale['utm_campaign'], 'create_card_cta' ),
				'bundle_url'         => self::build_deal_url( $cfg['bundle_url'], 'dashboard_sale', $sale['utm_campaign'], 'bundle_cta' ),
				'dashboard_dismissed' => $is_preview ? false : self::is_surface_dismissed( 'dashboard_banner', $sale['id'] ),
				'create_dismissed'    => $is_preview ? false : self::is_surface_dismissed( 'create_card', $sale['id'] ),
			);
		}

		/**
		 * Returns a compact HTML badge for the WP Admin submenu "Upgrade Now" item during an active sale.
		 *
		 * @return string
		 */
		public static function get_menu_sale_badge() {
			$sale = self::get_active_sale();
			if ( ! $sale ) {
				return '';
			}
			if ( empty( $sale['is_preview'] ) && empty( $sale['is_forced_test'] ) && self::is_pro_active() ) {
				return '';
			}

			$theme_cls = ! empty( $sale['theme'] ) ? ' captlc-menu-sale-badge--' . sanitize_html_class( $sale['theme'] ) : '';

			return sprintf(
				' <span class="captlc-menu-sale-badge%s">%s</span>',
				esc_attr( $theme_cls ),
				esc_html( $sale['discount'] )
			);
		}

		/**
		 * Determine whether the WP-wide admin notice should render on the current screen.
		 * Targets: Dashboard (index.php), Plugins (plugins.php), Appearance (themes.php),
		 * Media (upload.php), Posts & Pages (edit.php), Comments (edit-comments.php).
		 *
		 * @return array|null Returns active sale array if notice should display, otherwise null.
		 */
		private function get_notice_sale_to_display() {
			if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
				return null;
			}

			$sale = self::get_active_sale();
			if ( ! $sale ) {
				return null;
			}

			$is_preview     = ! empty( $sale['is_preview'] );
			$is_forced_test = ! empty( $sale['is_forced_test'] );

			// Ecosystem singleton: prevent duplicate WP notices when multiple Captain plugins are active.
			if ( defined( 'CAPTAIN_SEASONAL_SALE_NOTICE_RENDERED' ) ) {
				return null;
			}

			if ( ! $is_preview ) {
				if ( ! $is_forced_test && ( self::is_pro_active() || self::is_hidden_by_white_label() ) ) {
					return null;
				}
				if ( self::is_surface_dismissed( 'wp_notice', $sale['id'] ) ) {
					return null;
				}
			}

			// Do not show WP-wide admin notices on any Captain plugin dashboard page.
			$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( 0 === strpos( $page, 'captain-' ) ) {
				return null;
			}

			global $pagenow;
			$allowed_pages = array(
				'index.php',         // WP Dashboard.
				'plugins.php',       // Plugins page.
				'themes.php',        // Appearance.
				'upload.php',        // Media Library.
				'edit.php',          // Posts & Pages.
				'edit-comments.php', // Comments.
			);

			if ( isset( $pagenow ) && in_array( $pagenow, $allowed_pages, true ) ) {
				return $sale;
			}

			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( $screen ) {
				$allowed_bases = array( 'dashboard', 'plugins', 'themes', 'upload', 'edit', 'edit-comments' );
				if ( in_array( $screen->base, $allowed_bases, true ) || in_array( $screen->id, $allowed_bases, true ) ) {
					return $sale;
				}
			}

			return null;
		}

		/**
		 * Enqueue inline CSS & JS for the WP admin notice only on screens where it renders.
		 *
		 * @return void
		 */
		public function enqueue_wp_notice_assets() {
			$sale = $this->get_notice_sale_to_display();
			if ( ! $sale || wp_style_is( 'captlc-seasonal-sale-notice', 'registered' ) ) {
				return;
			}

			$cfg = self::get_plugin_config();

			$css = <<<'CSS'
.captlc-sale-notice-wrap {
	clear: both !important;
	position: relative !important;
	margin: 14px 20px 14px 0 !important;
	padding: 0 !important;
	border: none !important;
	background: transparent !important;
	box-shadow: none !important;
}
.captlc-sale-notice {
	position: relative;
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 16px;
	flex-wrap: wrap;
	padding: 13px 18px;
	border-radius: 10px;
	color: #ffffff;
	font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;
	overflow: hidden;
	box-shadow: 0 6px 22px rgba(15, 23, 42, 0.16);
	transition: opacity 0.22s ease, transform 0.22s ease, max-height 0.28s ease, margin 0.28s ease, padding 0.28s ease;
	max-height: 260px;
}
.captlc-sale-notice.is-dismissing {
	opacity: 0;
	transform: translateY(-6px);
	max-height: 0;
	padding-top: 0;
	padding-bottom: 0;
	margin: 0;
	pointer-events: none;
}
/* Theme 1: Green Monday */
.captlc-sale-notice--green-monday {
	background: linear-gradient(135deg, #065f46 0%, #059669 52%, #16a34a 100%);
	border: 1px solid rgba(167, 243, 208, 0.45);
	box-shadow: 0 8px 24px rgba(5, 150, 105, 0.28);
}
.captlc-sale-notice--green-monday::before {
	content: "";
	position: absolute;
	top: -45%;
	right: 10%;
	width: 300px;
	height: 200px;
	background: radial-gradient(circle, rgba(167, 243, 208, 0.28) 0%, transparent 70%);
	pointer-events: none;
}
.captlc-sale-notice--green-monday::after {
	content: "";
	position: absolute;
	bottom: -55%;
	left: 22%;
	width: 240px;
	height: 160px;
	background: radial-gradient(circle, rgba(190, 242, 100, 0.18) 0%, transparent 70%);
	pointer-events: none;
}
.captlc-sale-notice--green-monday .captlc-sale-notice-tag {
	background: rgba(255, 255, 255, 0.18);
	border-color: rgba(255, 255, 255, 0.34);
	color: #ecfccb;
}
.captlc-sale-notice--green-monday .captlc-sale-notice-off {
	color: #d9f99d;
}
.captlc-sale-notice--green-monday .captlc-sale-notice-cta {
	background: #ffffff;
	color: #065f46 !important;
}
.captlc-sale-notice--green-monday .captlc-sale-notice-cta:hover {
	background: #ecfdf5;
	color: #064e3b !important;
}
/* Theme 2: Christmas & New Year */
.captlc-sale-notice--new-year {
	background: linear-gradient(135deg, #0f172a 0%, #1e293b 48%, #7f1d1d 100%);
	border: 1px solid rgba(250, 204, 21, 0.35);
}
.captlc-sale-notice--new-year::before {
	content: "";
	position: absolute;
	top: -50%;
	right: 12%;
	width: 280px;
	height: 180px;
	background: radial-gradient(circle, rgba(250, 204, 21, 0.2) 0%, transparent 70%);
	pointer-events: none;
}
.captlc-sale-notice-left {
	position: relative;
	z-index: 1;
	display: flex;
	align-items: center;
	gap: 12px;
	min-width: 0;
}
.captlc-sale-notice-icon {
	width: 40px;
	height: 40px;
	border-radius: 10px;
	background: rgba(255, 255, 255, 0.16);
	border: 1px solid rgba(255, 255, 255, 0.28);
	display: flex;
	align-items: center;
	justify-content: center;
	flex-shrink: 0;
}
.captlc-sale-notice-icon svg {
	display: block;
	width: 24px;
	height: 24px;
}
.captlc-sale-notice-brand {
	display: flex;
	flex-direction: column;
	gap: 3px;
}
.captlc-sale-notice-title-row {
	display: flex;
	align-items: center;
	gap: 8px;
	flex-wrap: wrap;
}
.captlc-sale-notice-plugin {
	font-size: 14px;
	font-weight: 700;
	color: #ffffff;
	line-height: 1.25;
}
.captlc-sale-notice-tag {
	display: inline-flex;
	align-items: center;
	gap: 4px;
	padding: 2px 8px;
	border-radius: 999px;
	font-size: 11px;
	font-weight: 700;
	letter-spacing: 0.03em;
	background: rgba(255, 255, 255, 0.14);
	border: 1px solid rgba(255, 255, 255, 0.24);
	color: #fef08a;
}
.captlc-sale-notice-sub {
	font-size: 12.5px;
	color: rgba(255, 255, 255, 0.84);
	line-height: 1.4;
}
.captlc-sale-notice-center {
	position: relative;
	z-index: 1;
	display: flex;
	align-items: center;
	gap: 10px;
	flex-wrap: wrap;
}
.captlc-sale-notice-off {
	font-size: 18px;
	font-weight: 900;
	letter-spacing: -0.02em;
	color: #fde047;
	text-shadow: 0 1px 6px rgba(0, 0, 0, 0.25);
	white-space: nowrap;
}
.captlc-sale-notice-code-btn {
	display: inline-flex;
	align-items: center;
	gap: 6px;
	padding: 5px 10px;
	border-radius: 6px;
	background: rgba(255, 255, 255, 0.12);
	border: 1px dashed rgba(255, 255, 255, 0.45);
	color: #ffffff;
	font-size: 12px;
	font-weight: 600;
	cursor: pointer;
	transition: background 0.15s ease, border-color 0.15s ease;
}
.captlc-sale-notice-code-btn:hover {
	background: rgba(255, 255, 255, 0.2);
	border-color: #fde047;
}
.captlc-sale-notice-code-btn code {
	background: transparent;
	padding: 0;
	color: #fef08a;
	font-weight: 800;
	letter-spacing: 0.05em;
	font-size: 12px;
}
.captlc-sale-notice-actions {
	position: relative;
	z-index: 1;
	display: flex;
	align-items: center;
	gap: 8px;
	flex-shrink: 0;
}
.captlc-sale-notice-cta {
	display: inline-flex;
	align-items: center;
	gap: 6px;
	padding: 8px 15px;
	border-radius: 7px;
	background: #fde047;
	color: #0f172a !important;
	font-size: 12.5px;
	font-weight: 800;
	text-decoration: none !important;
	box-shadow: 0 2px 10px rgba(0, 0, 0, 0.2);
	transition: transform 0.15s ease, background 0.15s ease;
	white-space: nowrap;
}
.captlc-sale-notice-cta:hover {
	background: #fef08a;
	color: #0f172a !important;
	transform: translateY(-1px);
}
.captlc-sale-notice-bundle {
	display: inline-flex;
	align-items: center;
	gap: 5px;
	padding: 7px 12px;
	border-radius: 7px;
	background: rgba(255, 255, 255, 0.12);
	border: 1px solid rgba(255, 255, 255, 0.25);
	color: #ffffff !important;
	font-size: 12px;
	font-weight: 600;
	text-decoration: none !important;
	transition: background 0.15s ease;
	white-space: nowrap;
}
.captlc-sale-notice-bundle:hover {
	background: rgba(255, 255, 255, 0.22);
	color: #ffffff !important;
}
.captlc-sale-notice-close {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	width: 28px;
	height: 28px;
	padding: 0;
	border-radius: 6px;
	background: rgba(255, 255, 255, 0.08);
	border: 1px solid rgba(255, 255, 255, 0.16);
	color: rgba(255, 255, 255, 0.8);
	cursor: pointer;
	transition: background 0.15s ease, color 0.15s ease;
}
.captlc-sale-notice-close:hover {
	background: rgba(255, 255, 255, 0.2);
	color: #ffffff;
}
@media (max-width: 782px) {
	.captlc-sale-notice-wrap {
		margin: 12px 12px 12px 0 !important;
	}
	.captlc-sale-notice {
		padding: 14px;
	}
	.captlc-sale-notice-actions {
		width: 100%;
		justify-content: flex-start;
		flex-wrap: wrap;
	}
}
CSS;

			$js = <<<'JS'
(function() {
	function initCaptlcSaleNotice() {
		var banner = document.getElementById('captlc-wp-sale-notice');
		if (!banner) return;

		var wrap = banner.closest('.captlc-sale-notice-wrap');
		var closeBtn = banner.querySelector('.captlc-sale-notice-close');
		var copyBtn = banner.querySelector('.captlc-sale-notice-code-btn');

		if (copyBtn) {
			copyBtn.addEventListener('click', function() {
				var code = copyBtn.getAttribute('data-code') || '';
				var label = copyBtn.querySelector('.captlc-sale-copy-label');
				if (code && navigator.clipboard && navigator.clipboard.writeText) {
					navigator.clipboard.writeText(code).catch(function() {});
				}
				if (label) {
					var orig = label.textContent;
					label.textContent = copyBtn.getAttribute('data-copied-text') || 'Copied!';
					setTimeout(function() {
						label.textContent = orig;
					}, 1800);
				}
			});
		}

		if (closeBtn) {
			closeBtn.addEventListener('click', function(e) {
				e.preventDefault();
				banner.classList.add('is-dismissing');

				var fd = new FormData();
				fd.append('action', 'captlc_dismiss_sale_surface');
				fd.append('nonce', banner.getAttribute('data-nonce') || '');
				fd.append('surface', 'wp_notice');
				fd.append('sale_id', banner.getAttribute('data-sale-id') || '');

				if (typeof ajaxurl !== 'undefined') {
					fetch(ajaxurl, {
						method: 'POST',
						body: fd,
						credentials: 'same-origin'
					}).catch(function() {});
				}

				setTimeout(function() {
					if (wrap && wrap.parentNode) {
						wrap.parentNode.removeChild(wrap);
					} else if (banner.parentNode) {
						banner.parentNode.removeChild(banner);
					}
				}, 260);
			});
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initCaptlcSaleNotice);
	} else {
		initCaptlcSaleNotice();
	}
})();
JS;

			wp_register_style( 'captlc-seasonal-sale-notice', false, array(), $cfg['version'] );
			wp_enqueue_style( 'captlc-seasonal-sale-notice' );
			wp_add_inline_style( 'captlc-seasonal-sale-notice', $css );

			wp_register_script( 'captlc-seasonal-sale-notice', false, array(), $cfg['version'], true );
			wp_enqueue_script( 'captlc-seasonal-sale-notice' );
			wp_add_inline_script( 'captlc-seasonal-sale-notice', $js );
		}

		/**
		 * Render the WordPress admin notice on targeted WP screens.
		 *
		 * @return void
		 */
		public function render_wp_admin_notice() {
			$sale = $this->get_notice_sale_to_display();
			if ( ! $sale ) {
				return;
			}

			if ( ! defined( 'CAPTAIN_SEASONAL_SALE_NOTICE_RENDERED' ) ) {
				define( 'CAPTAIN_SEASONAL_SALE_NOTICE_RENDERED', true );
			}

			$cfg        = self::get_plugin_config();
			$nonce      = wp_create_nonce( 'captlc_sale_nonce' );
			$deal_url   = self::build_deal_url( $cfg['pro_url'], 'wp_admin_notice', $sale['utm_campaign'], 'grab_deal' );
			$bundle_url = self::build_deal_url( $cfg['bundle_url'], 'wp_admin_notice', $sale['utm_campaign'], 'bundle_deal' );
			$theme_cls  = 'captlc-sale-notice--' . sanitize_html_class( $sale['theme'] );
			?>
			<div class="notice captlc-sale-notice-wrap">
				<div
					id="captlc-wp-sale-notice"
					class="captlc-sale-notice <?php echo esc_attr( $theme_cls ); ?>"
					data-nonce="<?php echo esc_attr( $nonce ); ?>"
					data-sale-id="<?php echo esc_attr( $sale['id'] ); ?>"
				>
					<div class="captlc-sale-notice-left">
						<div class="captlc-sale-notice-icon" aria-hidden="true">
							<svg width="24" height="24" viewBox="0 0 472 474" fill="none" xmlns="http://www.w3.org/2000/svg">
								<path d="M422.094 115.728C396.93 72.4528 358.947 38.7656 313.809 19.689C268.671 0.612342 218.794 -2.83222 171.613 9.86879C124.433 22.5699 82.4754 50.7362 51.9956 90.1692C21.516 129.602 4.14658 178.19 2.47655 228.689C0.806515 279.189 14.9254 328.895 42.7283 370.399C70.5314 411.903 110.53 442.982 156.76 459.002C202.991 475.022 252.978 475.126 299.272 459.298C345.564 443.47 385.682 412.56 413.645 371.171L351.871 326.323C333.235 353.906 306.498 374.506 275.647 385.055C244.796 395.602 211.482 395.533 180.672 384.857C149.862 374.18 123.206 353.468 104.677 325.808C86.1478 298.148 76.7384 265.022 77.8515 231.368C78.9643 197.713 90.5401 165.332 110.853 139.052C131.166 112.773 159.128 94.0016 190.572 85.5372C222.013 77.0727 255.254 79.3684 285.336 92.0817C315.417 104.795 340.73 127.245 357.5 156.086L422.094 115.728Z" fill="white" stroke-width="4.6875" stroke="white"/>
								<path d="M196.344 179.344V293.122H276.344V268.333H224.046V179.344H196.344Z" fill="white"/>
								<path d="M422.344 207.161C415.45 196.544 405.043 188.279 392.677 183.599C380.31 178.919 366.645 178.074 353.719 181.19C340.793 184.306 329.298 191.216 320.947 200.89C312.596 210.564 307.838 222.485 307.38 234.874C306.923 247.263 310.791 259.458 318.408 269.64C326.025 279.822 336.984 287.447 349.65 291.377C362.316 295.308 376.011 295.333 388.694 291.45C401.377 287.567 412.368 279.983 420.029 269.829L403.105 258.827C397.999 265.594 390.674 270.648 382.221 273.236C373.769 275.823 364.642 275.806 356.201 273.187C347.76 270.568 340.457 265.486 335.38 258.7C330.304 251.914 327.726 243.788 328.031 235.531C328.336 227.274 331.507 219.33 337.072 212.883C342.637 206.436 350.298 201.83 358.913 199.754C367.527 197.677 376.634 198.24 384.876 201.359C393.117 204.479 400.052 209.986 404.647 217.062L422.344 207.161Z" fill="white" stroke-width="5.39062" stroke="white"/>
							</svg>
						</div>
						<div class="captlc-sale-notice-brand">
							<div class="captlc-sale-notice-title-row">
								<span class="captlc-sale-notice-plugin"><?php echo esc_html( $cfg['plugin_name'] ); ?></span>
								<span class="captlc-sale-notice-tag">
									<?php echo esc_html( $sale['emoji'] . ' ' . $sale['badge'] ); ?>
								</span>
							</div>
							<span class="captlc-sale-notice-sub">
								<?php
								if ( ! empty( $sale['bundle_coupon_code'] ) && ! empty( $sale['bundle_discount'] ) ) {
									printf(
										/* translators: 1: sale date range, 2: single discount, 3: bundle discount, 4: bundle code */
										esc_html__( '%1$s — %2$s Pro, or %3$s on All 7 Plugins Bundle (%4$s).', 'captain-live-chat' ),
										esc_html( $sale['date_label'] ),
										esc_html( $sale['discount'] ),
										esc_html( $sale['bundle_discount'] ),
										esc_html( $sale['bundle_coupon_code'] )
									);
								} else {
									printf(
										/* translators: 1: sale date range, 2: discount text */
										esc_html__( '%1$s — Save %2$s on Captain Live Chat Pro (All 7 Plugins Bundle also available).', 'captain-live-chat' ),
										esc_html( $sale['date_label'] ),
										esc_html( $sale['discount'] )
									);
								}
								?>
							</span>
						</div>
					</div>

					<div class="captlc-sale-notice-center">
						<span class="captlc-sale-notice-off"><?php echo esc_html( $sale['discount'] ); ?></span>
						<button
							type="button"
							class="captlc-sale-notice-code-btn"
							data-code="<?php echo esc_attr( $sale['coupon_code'] ); ?>"
							data-copied-text="<?php esc_attr_e( 'Copied!', 'captain-live-chat' ); ?>"
							title="<?php esc_attr_e( 'Click to copy coupon code', 'captain-live-chat' ); ?>"
						>
							<span class="captlc-sale-copy-label"><?php esc_html_e( 'Code:', 'captain-live-chat' ); ?></span>
							<code><?php echo esc_html( $sale['coupon_code'] ); ?></code>
						</button>
					</div>

					<div class="captlc-sale-notice-actions">
						<a href="<?php echo esc_url( $deal_url ); ?>" target="_blank" rel="noopener noreferrer" class="captlc-sale-notice-cta">
							<?php echo esc_html( $sale['cta_label'] ); ?>
						</a>
						<a href="<?php echo esc_url( $bundle_url ); ?>" target="_blank" rel="noopener noreferrer" class="captlc-sale-notice-bundle">
							<?php
							if ( ! empty( $sale['bundle_discount'] ) ) {
								printf(
									/* translators: %s: bundle discount e.g. 50% OFF */
									esc_html__( '7-Plugin Bundle (%s)', 'captain-live-chat' ),
									esc_html( $sale['bundle_discount'] )
								);
							} else {
								esc_html_e( '7-Plugin Bundle', 'captain-live-chat' );
							}
							?>
						</a>
						<button
							type="button"
							class="captlc-sale-notice-close"
							aria-label="<?php esc_attr_e( 'Dismiss sale notice', 'captain-live-chat' ); ?>"
							title="<?php esc_attr_e( 'Close', 'captain-live-chat' ); ?>"
						>
							<svg width="13" height="13" viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
								<line x1="2" y1="2" x2="12" y2="12"></line>
								<line x1="12" y1="2" x2="2" y2="12"></line>
							</svg>
						</button>
					</div>
				</div>
			</div>
			<?php
		}

		/**
		 * AJAX handler for dismissing any sale surface (wp_notice, dashboard_banner, create_card).
		 *
		 * @return void
		 */
		public function ajax_dismiss_surface() {
			check_ajax_referer( 'captlc_sale_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( array( 'message' => __( 'Unauthorized', 'captain-live-chat' ) ), 403 );
			}

			$surface = isset( $_POST['surface'] ) ? sanitize_key( wp_unslash( $_POST['surface'] ) ) : '';
			$sale_id = isset( $_POST['sale_id'] ) ? sanitize_key( wp_unslash( $_POST['sale_id'] ) ) : '';

			$allowed_surfaces = array( 'wp_notice', 'dashboard_banner', 'create_card' );
			$campaigns        = self::get_campaigns();

			if ( ! in_array( $surface, $allowed_surfaces, true ) || ! isset( $campaigns[ $sale_id ] ) ) {
				wp_send_json_error( array( 'message' => __( 'Invalid sale surface.', 'captain-live-chat' ) ), 400 );
			}

			$meta_key = self::get_dismiss_meta_key( $surface, $sale_id );
			update_user_meta( get_current_user_id(), $meta_key, 1 );

			wp_send_json_success( array( 'dismissed' => true ) );
		}
	}
}
