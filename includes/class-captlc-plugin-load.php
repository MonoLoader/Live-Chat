<?php
/**
 * The file that defines the load plugin.
 *
 * @since   0.0.1
 *
 * @package captain-live-chat
 * @subpackage captain-live-chat/includes
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Captlc_Plugin_Load' ) ) {

	/**
	 * Class Captlc_Plugin_Load
	 *
	 * @since 0.0.1
	 */
	class Captlc_Plugin_Load {

		/**
		 * Member Variable
		 *
		 * @var instance
		 */
		private static $instance;

		/**
		 * Initiator
		 *
		 * @since 0.0.1
		 */
		public static function get_instance() {
			if ( ! isset( self::$instance ) ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		/**
		 * Define the core functionality of the plugin.
		 *
		 * @since 0.0.1
		 */
		public function __construct() {
			// Activator class must be loaded immediately, activation/deactivation
			// hooks fire before 'plugins_loaded', so it can't wait for captlc_load_dependencies().
			require_once CAPTLC_PATH . 'includes/class-captlc-activator.php';

			register_activation_hook( CAPTLC_FILE, array( 'CAPTLC_Activator', 'activate' ) );
			register_deactivation_hook( CAPTLC_FILE, array( 'CAPTLC_Activator', 'deactivate' ) );

			add_action( 'plugins_loaded', array( $this, 'captlc_init_plugin' ) );
			add_action( 'init', array( 'CAPTLC_Activator', 'maybe_upgrade' ) );
		}

		/**
		 * Files load plugin loaded.
		 *
		 * @since 0.0.1
		 * @return void
		 */
		public function captlc_init_plugin() {
			$this->captlc_load_dependencies();

			new CAPTLC_Ajax();
			new CAPTLC_Notifications();
			new CAPTLC_Telegram();
			new CAPTLC_Webhooks();
			new CAPTLC_Canned_Replies();
			new CAPTLC_History();
			new CAPTLC_Widget_Design();
			new CAPTLC_Faq();
			new CAPTLC_Analytics();
			new CAPTLC_Features();
			new CAPTLC_MCP();
			new CAPTLC_Chat_Buttons();
			CAPTLC_Privacy::init();

			if ( is_admin() ) {
				new Captlc_Menu();
				new CAPTLC_Unread();
				CAPTLC_Deactivate_Feedback::get_instance();
				CAPTLC_Deactivate_Ajax::get_instance();
				CAPTLC_Rating_Prompt::get_instance();
				CAPTLC_Rating_Ajax::get_instance();
				// [SEASONAL SALE] Manages upcoming promo notices, submenu badge & React sale data.
				Captlc_Seasonal_Sale::get_instance();
			} else {
				new CAPTLC_Public();
			}
		}

		/**
		 * Load the required dependencies for this plugin.
		 *
		 * @since 0.0.1
		 */
		public function captlc_load_dependencies() {
			require_once CAPTLC_PATH . 'includes/class-captlc-roles.php';
			require_once CAPTLC_PATH . 'includes/class-captlc-settings.php';
			require_once CAPTLC_PATH . 'includes/class-captlc-db.php';
			require_once CAPTLC_PATH . 'includes/class-captlc-notifications.php';
			require_once CAPTLC_PATH . 'includes/class-captlc-telegram.php';
			require_once CAPTLC_PATH . 'includes/class-captlc-webhooks.php';
			require_once CAPTLC_PATH . 'includes/class-captlc-ajax.php';
			require_once CAPTLC_PATH . 'includes/class-captlc-canned-replies.php';
			require_once CAPTLC_PATH . 'includes/class-captlc-history.php';
			// AI auto-reply (class-captlc-ai.php) is not part of the free
			// plugin - it ships in Captain Live Chat Pro, which defines its own
			// CAPTLC_AI class. See the class_exists( 'CAPTLC_AI' ) guard in
			// CAPTLC_Ajax::maybe_ai_auto_reply().
			require_once CAPTLC_PATH . 'includes/class-captlc-widget-design.php';
			require_once CAPTLC_PATH . 'includes/class-captlc-faq.php';
			require_once CAPTLC_PATH . 'includes/class-captlc-analytics.php';
			require_once CAPTLC_PATH . 'includes/class-captlc-features.php';
			require_once CAPTLC_PATH . 'includes/class-captlc-privacy.php';
			require_once CAPTLC_PATH . 'includes/class-captlc-chat-buttons.php';
			require_once CAPTLC_PATH . 'includes/admin/class-captlc-menu.php';
			require_once CAPTLC_PATH . 'includes/admin/class-captlc-media-shield-notice.php';
			require_once CAPTLC_PATH . 'includes/admin/class-captlc-unread.php';
			require_once CAPTLC_PATH . 'includes/admin/class-captlc-deactivate-feedback.php';
			require_once CAPTLC_PATH . 'includes/admin/class-captlc-deactivate-ajax.php';
			require_once CAPTLC_PATH . 'includes/admin/class-captlc-rating-prompt.php';
			require_once CAPTLC_PATH . 'includes/admin/class-captlc-rating-ajax.php';
			// [SEASONAL SALE] Delete `includes/admin/seasonal-sale/` when all scheduled sales expire.
			require_once CAPTLC_PATH . 'includes/admin/seasonal-sale/class-captlc-seasonal-sale.php';
			require_once CAPTLC_PATH . 'includes/public/class-captlc-public.php';

			// MCP feature: this is the only file linked in here - everything
			// else it needs lives in includes/mcp/ and is required from it.
			require_once CAPTLC_PATH . 'includes/mcp/class-captlc-mcp.php';
		}
	}

	Captlc_Plugin_Load::get_instance();
}
