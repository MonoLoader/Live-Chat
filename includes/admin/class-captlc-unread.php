<?php
/**
 * Live "unread conversations" badge for the WordPress admin.
 *
 * Shows how many people are waiting for an answer as a number next to the
 * plugin's menu item, on EVERY admin screen, and keeps it up to date while
 * the page stays open. The same live data is published as a browser event
 * (`captlc:unread`), which Captain Live Chat Pro uses for pop-up alerts.
 *
 * @package captain-live-chat
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CAPTLC_Unread
 */
class CAPTLC_Unread {

	const MENU_SLUG = 'captain-live-chat';
	const HANDLE    = 'captlc-admin-unread';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Markup of the red number bubble WordPress uses in its menus.
	 *
	 * @param int $count Number of unread conversations.
	 * @return string Empty string when there is nothing unread.
	 */
	public static function bubble_html( $count ) {
		$count = (int) $count;

		if ( $count < 1 ) {
			return '';
		}

		$label = sprintf(
			/* translators: %d: number of conversations waiting for a reply */
			_n( '%d conversation waiting', '%d conversations waiting', $count, 'captain-live-chat' ),
			$count
		);

		return sprintf(
			' <span class="update-plugins captlc-menu-bubble count-%1$d"><span class="plugin-count" aria-hidden="true">%2$s</span><span class="screen-reader-text">%3$s</span></span>',
			$count,
			esc_html( $count > 99 ? '99+' : (string) $count ),
			esc_html( $label )
		);
	}

	/**
	 * Loads the small live-badge script on every admin screen, for agents only.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public function enqueue( $hook_suffix ) {
		if ( ! is_user_logged_in() || ! class_exists( 'CAPTLC_Roles' ) || ! CAPTLC_Roles::can_reply( get_current_user_id() ) ) {
			return;
		}

		wp_enqueue_script(
			self::HANDLE,
			CAPTLC_URL . 'assets/js/admin-unread.js',
			array(),
			CAPTLC_VERSION,
			true
		);

		// wp_localize_script() turns every value into a string (false becomes ""),
		// so pass real JSON booleans/numbers through an inline script instead.
		$config = array(
			'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( CAPTLC_Ajax::NONCE_ACTION ),
			'menuId'   => 'toplevel_page_' . self::MENU_SLUG,
			'inboxUrl' => admin_url( 'admin.php?page=' . self::MENU_SLUG . '#/inbox' ),
			// On the plugin's own screen the dashboard app already polls
			// faster and publishes the same event, so do not poll twice.
			'poll'     => 'toplevel_page_' . self::MENU_SLUG !== $hook_suffix,
			'interval' => (int) apply_filters( 'captlc_unread_poll_seconds', 20 ),
		);

		wp_add_inline_script( self::HANDLE, 'window.captlcUnread = ' . wp_json_encode( $config ) . ';', 'before' );

		// Small "Pro" tag next to Pro-only menu items (see Captlc_Menu).
		wp_register_style( self::HANDLE, false, array(), CAPTLC_VERSION );
		wp_enqueue_style( self::HANDLE );
		wp_add_inline_style(
			self::HANDLE,
			'#adminmenu .captlc-menu-pro-tag{display:inline-block;margin-inline-start:4px;padding:0 6px;border-radius:999px;background:#72aee6;color:#1d2327;font-size:9px;font-weight:600;line-height:16px;vertical-align:middle;text-transform:uppercase}'
		);
	}
}
