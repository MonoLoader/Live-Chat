<?php
/**
 * Frontend bootstrap: enqueues and renders the floating chat widget.
 *
 * @package captain-live-chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CAPTLC_Public
 */
class CAPTLC_Public {

	/**
	 * Constructor - registers hooks.
	 */
	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_footer', array( $this, 'render_widget' ) );
		add_shortcode( 'captain-live-chat', array( $this, 'render_shortcode' ) );
	}

	/**
	 * Public static wrapper to check whether the widget is displayed on the current page.
	 *
	 * @return bool
	 */
	public static function is_widget_displayed() {
		if ( is_admin() ) {
			return false;
		}

		if ( ! CAPTLC_Settings::is_widget_enabled() ) {
			return false;
		}

		if ( self::is_page_builder_editor() ) {
			return false;
		}

		return class_exists( 'CAPTLC_Widget_Design' ) ? CAPTLC_Widget_Design::is_visible_on_current_page() : true;
	}

	/**
	 * Whether the widget should load on the current page: turned on in
	 * Widget Settings AND allowed by the page-level display rules.
	 *
	 * @return bool
	 */
	private function should_display() {
		return self::is_widget_displayed();
	}

	/**
	 * Resolves the unified launcher state.
	 *
	 * Returns one of:
	 * - 'none'
	 * - 'widget_only'
	 * - 'widget_with_channels'
	 * - 'channels_only'
	 *
	 * @return string
	 */
	public static function get_launcher_state() {
		if ( is_admin() ) {
			return 'none';
		}

		if ( ! self::is_widget_displayed() ) {
			return 'none';
		}

		$widget = class_exists( 'CAPTLC_Widget_Design' ) ? CAPTLC_Widget_Design::get_settings() : array();
		if ( empty( $widget['widget_enabled'] ) ) {
			return 'none';
		}

		$livechat_enabled = ! isset( $widget['livechat_enabled'] ) || ! empty( $widget['livechat_enabled'] );
		$channels_active  = class_exists( 'CAPTLC_Chat_Buttons' ) && CAPTLC_Chat_Buttons::are_channels_active( isset( $widget['channels'] ) ? $widget['channels'] : null );

		if ( $livechat_enabled && $channels_active ) {
			return 'widget_with_channels';
		}

		if ( $livechat_enabled ) {
			return 'widget_only';
		}

		if ( $channels_active ) {
			return 'channels_only';
		}

		return 'none';
	}

	/**
	 * Whether this page is being shown inside a page builder's editor
	 * (Elementor, Beaver Builder, Divi, Bricks, Oxygen). The chat bubble
	 * would cover the canvas there, a stray click would start a real
	 * conversation, and it would keep polling the server while the editor is
	 * open. Normal previews and the live site are not affected.
	 *
	 * @return bool
	 */
	public static function is_page_builder_editor() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only checks of the builders' own editor flags; nothing is saved.
		$in_editor = isset( $_GET['elementor-preview'] )
			|| isset( $_GET['fl_builder'] )
			|| isset( $_GET['et_fb'] )
			|| isset( $_GET['ct_builder'] )
			|| ( isset( $_GET['bricks'] ) && 'run' === sanitize_key( wp_unslash( $_GET['bricks'] ) ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		/**
		 * Filters whether the current request is a page builder editor, in
		 * which the chat widget is not shown. Return false to show it there.
		 *
		 * @param bool $in_editor Whether a page builder editor is detected.
		 */
		return (bool) apply_filters( 'captlc_is_page_builder_editor', $in_editor );
	}

	/**
	 * Enqueues widget CSS/JS on the public site.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		$state = self::get_launcher_state();
		if ( 'none' === $state ) {
			return;
		}

		// Minified files for visitors (built by `npm run build`); the readable
		// sources load instead when SCRIPT_DEBUG is on or a .min file is missing.
		$use_min = ! ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG )
			&& file_exists( CAPTLC_PATH . 'assets/js/widget.min.js' )
			&& file_exists( CAPTLC_PATH . 'assets/css/widget.min.css' );
		$suffix  = $use_min ? '.min' : '';

		wp_enqueue_style(
			'captlc-widget',
			CAPTLC_URL . 'assets/css/widget' . $suffix . '.css',
			array(),
			CAPTLC_VERSION
		);

		$settings      = CAPTLC_Settings::get_settings();
		$widget_design = class_exists( 'CAPTLC_Widget_Design' ) ? CAPTLC_Widget_Design::get_settings() : array();
		$accent_color   = ! empty( $widget_design['accent_color'] ) ? $widget_design['accent_color'] : '#000000';
			$gradient_start = ! empty( $widget_design['gradient_start'] ) ? $widget_design['gradient_start'] : ( ! empty( $widget_design['accent_color'] ) ? $widget_design['accent_color'] : '#000000' );
			$gradient_end   = ! empty( $widget_design['gradient_end'] ) ? $widget_design['gradient_end'] : '#ffffff';
			$enable_grad    = ! isset( $widget_design['enable_gradient'] ) || (bool) $widget_design['enable_gradient'];
			$gleap_bg       = $enable_grad
				? "linear-gradient(180deg, {$gradient_start} 0%, #0a1122 38%, {$gradient_end} 100%)"
				: $gradient_start;

			// Inline critical override - kills ANY theme reset.css color on the toggle button and injects widget colors.
			// Using wp_add_inline_style for max specificity without an extra HTTP request.
			$inline_css = '
				:root {
					--captlcw-accent: ' . esc_attr( $accent_color ) . ';
					--captlcw-accent-hover: ' . esc_attr( $accent_color ) . ';
					--captlcw-grad-start: ' . esc_attr( $gradient_start ) . ';
					--captlcw-grad-end: ' . esc_attr( $gradient_end ) . ';
					--captlcw-gleap-bg: ' . esc_attr( $gleap_bg ) . ';
				}
				.captlc-widget .captlc-widget__toggle,
				.captlc-widget .captlc-widget__toggle:hover,
				.captlc-widget .captlc-widget__toggle:focus,
				.captlc-widget .captlc-widget__toggle:active,
				.captlc-widget .captlc-widget__toggle:focus-visible {
					background-color: var(--captlcw-accent) !important;
					border: none !important;
					outline: none !important;
					color: #fff !important;
					border-radius: 50% !important;
					box-shadow: var(--captlcw-toggle-shadow, 0 10px 28px rgba(0,0,0,.22)) !important;
				}
				.captlc-widget .captlc-widget__gleap-wrap {
					background: var(--captlcw-gleap-bg) !important;
				}
				@supports (-moz-appearance: none) {
					html,
					body,
					.captlc-widget,
					.captlc-widget * {
						scrollbar-width: thin !important;
						scrollbar-color: rgba(148, 163, 184, 0.45) transparent !important;
					}
				}
				html::-webkit-scrollbar,
				body::-webkit-scrollbar,
				.captlc-widget *::-webkit-scrollbar {
					width: 6px !important;
					height: 6px !important;
				}
				html::-webkit-scrollbar-track,
				body::-webkit-scrollbar-track,
				.captlc-widget *::-webkit-scrollbar-track {
					background: transparent !important;
				}
				html::-webkit-scrollbar-button,
				body::-webkit-scrollbar-button,
				.captlc-widget *::-webkit-scrollbar-button {
					display: none !important;
					width: 0 !important;
					height: 0 !important;
				}
				html::-webkit-scrollbar-corner,
				body::-webkit-scrollbar-corner,
				.captlc-widget *::-webkit-scrollbar-corner {
					background: transparent !important;
				}
				html::-webkit-scrollbar-thumb,
				body::-webkit-scrollbar-thumb,
				.captlc-widget *::-webkit-scrollbar-thumb {
					background: rgba(148, 163, 184, 0.45) !important;
					border-radius: 9999px !important;
				}
				html::-webkit-scrollbar-thumb:hover,
				body::-webkit-scrollbar-thumb:hover,
				.captlc-widget *::-webkit-scrollbar-thumb:hover {
					background: rgba(100, 116, 139, 0.75) !important;
				}
				.captlc-widget .captlc-welcome-channels-section {
					display: flex !important;
					flex-direction: column !important;
					align-items: center !important;
					gap: 10px !important;
					margin-top: 14px !important;
					padding-top: 14px !important;
					padding-bottom: 20px !important;
					border-top: 1px solid rgba(0, 0, 0, 0.08) !important;
					width: 100% !important;
					box-sizing: border-box !important;
					flex-shrink: 0 !important;
				}
				.captlc-widget .captlc-welcome-channels-section--gleap {
					margin-top: 8px !important;
					margin-bottom: 0 !important;
					padding: 12px 16px 22px !important;
					border-top: 1px solid rgba(255, 255, 255, 0.14) !important;
					background: transparent !important;
					width: 100% !important;
					box-sizing: border-box !important;
					flex-shrink: 0 !important;
				}
				.captlc-widget .captlc-welcome-channels-row {
					display: flex !important;
					flex-wrap: wrap !important;
					justify-content: center !important;
					align-items: center !important;
					gap: 12px !important;
					padding: 2px 0 4px !important;
				}
				.captlc-widget .captlc-welcome-channel-btn {
					display: inline-flex !important;
					align-items: center !important;
					justify-content: center !important;
					width: 40px !important;
					height: 40px !important;
					border-radius: 50% !important;
					box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15) !important;
				}
			';
			wp_add_inline_style( 'captlc-widget', $inline_css );

			// Loaded in the footer with "defer" so the widget never delays a
			// page's first render (WordPress 6.3+ script loading strategy).
			wp_enqueue_script(
				'captlc-widget',
				CAPTLC_URL . 'assets/js/widget' . $suffix . '.js',
				array(),
				CAPTLC_VERSION,
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);

		$cb_settings = isset( $widget_design['channels'] ) && is_array( $widget_design['channels'] ) ? $widget_design['channels'] : ( class_exists( 'CAPTLC_Chat_Buttons' ) ? CAPTLC_Chat_Buttons::get_settings() : array() );
		unset( $widget_design['channels'] );

		$channels_for_js  = array();
		$livechat_enabled = ! isset( $widget_design['livechat_enabled'] ) || ! empty( $widget_design['livechat_enabled'] );

		if ( ! empty( $cb_settings['channels'] ) && is_array( $cb_settings['channels'] ) ) {
			foreach ( $cb_settings['channels'] as $ch ) {
				if ( ! empty( $ch['enabled'] ) ) {
					$ch_type = isset( $ch['type'] ) ? $ch['type'] : '';
					if ( 'livechat' === $ch_type && ! $livechat_enabled ) {
						continue;
					}
					$channels_for_js[] = array(
						'id'       => isset( $ch['id'] ) ? $ch['id'] : '',
						'type'     => $ch_type,
						'label'    => isset( $ch['label'] ) ? $ch['label'] : '',
						'url'      => class_exists( 'CAPTLC_Chat_Buttons' ) ? CAPTLC_Chat_Buttons::get_channel_url( $ch ) : '',
						'order'    => isset( $ch['order'] ) ? (int) $ch['order'] : 0,
						'bg_color' => isset( $ch['bg_color'] ) ? $ch['bg_color'] : '',
						'icon_col' => isset( $ch['icon_color'] ) ? $ch['icon_color'] : '',
						'new_tab'  => ! empty( $ch['new_tab'] ),
					);
				}
			}
		}

		wp_localize_script(
			'captlc-widget',
			'captlcData',
			apply_filters(
				'captlc_widget_data',
				array(
					'ajaxUrl'             => admin_url( 'admin-ajax.php' ),
					'nonce'               => wp_create_nonce( CAPTLC_Ajax::NONCE_ACTION ),
					'pollInterval'        => CAPTLC_Widget_Design::clamp_poll_interval( ! empty( $widget_design['poll_interval_ms'] ) ? $widget_design['poll_interval_ms'] : $settings['poll_interval_ms'] ),
					'widgetTitle'         => ! empty( $widget_design['welcome_title'] ) ? $widget_design['welcome_title'] : $settings['widget_title'],
					'offlineMessage'      => ! empty( $widget_design['offline_message'] ) ? $widget_design['offline_message'] : $settings['offline_message'],
					'offlineBtnText'      => ! empty( $widget_design['offline_btn_text'] ) ? $widget_design['offline_btn_text'] : __( 'Send Message', 'captain-live-chat' ),
					'offlineCollectName'  => ! isset( $widget_design['offline_collect_name'] ) || false !== $widget_design['offline_collect_name'],
					'offlineCollectEmail' => ! isset( $widget_design['offline_collect_email'] ) || false !== $widget_design['offline_collect_email'],
					'widgetDesign'        => $widget_design,
					'launcherState'       => $state,
					'channels'            => array(
						'mode'  => ! empty( $cb_settings['mode'] ) ? $cb_settings['mode'] : 'speed_dial',
						'items' => $channels_for_js,
					),
					// Only the device flags are needed in the browser; the page
					// rules were already applied server-side.
					'visibility'          => array(
						'devices' => class_exists( 'CAPTLC_Widget_Design' ) ? CAPTLC_Widget_Design::get_visibility()['devices'] : array(),
					),
					'quickReplies'        => ! empty( $widget_design['quick_replies'] ) ? $widget_design['quick_replies'] : ( isset( $settings['quick_replies'] ) ? $settings['quick_replies'] : array() ),
					// Kept in sync with the backend check in CAPTLC_Ajax::upload_attachment().
					// Default 3 MB (within the 2-5 MB range); a future admin setting can
					// hook the same 'captlc_max_attachment_size' filter to change it.
					'maxAttachmentSize'   => (int) apply_filters( 'captlc_max_attachment_size', 3 * 1024 * 1024 ),
					'i18n'                => array(
						'namePlaceholder'    => __( 'Your name', 'captain-live-chat' ),
						'emailPlaceholder'   => __( 'Your email (optional)', 'captain-live-chat' ),
						'messagePlaceholder' => ! empty( $widget_design['placeholder_text'] ) ? $widget_design['placeholder_text'] : __( 'Type your message…', 'captain-live-chat' ),
						'send'               => __( 'Send', 'captain-live-chat' ),
						'startChat'          => __( 'Start Chat', 'captain-live-chat' ),
						'online'             => __( 'Online', 'captain-live-chat' ),
						'offline'            => __( 'Offline', 'captain-live-chat' ),
						'offlineTitle'       => __( 'Offline', 'captain-live-chat' ),
						'offlineSubtitle'    => __( 'We are currently offline', 'captain-live-chat' ),
						'offlineGuestName'   => __( 'Visitor', 'captain-live-chat' ),
						'typeMessage'        => ! empty( $widget_design['placeholder_text'] ) ? $widget_design['placeholder_text'] : __( 'Type a message…', 'captain-live-chat' ),
						'seen'               => __( 'Seen', 'captain-live-chat' ),
						'you'                => __( 'You', 'captain-live-chat' ),
						'supportAgent'       => __( 'Support Agent', 'captain-live-chat' ),
						'openChat'           => __( 'Open chat', 'captain-live-chat' ),
						'closeChat'          => __( 'Close chat', 'captain-live-chat' ),
						/* translators: %1$s: agent name, %2$s: time, e.g. "2:45 PM" */
						'closedByAt'         => __( 'Conversation closed by %1$s at %2$s.', 'captain-live-chat' ),
						/* translators: %s: agent name */
						'closedBy'           => __( 'Conversation closed by %s.', 'captain-live-chat' ),
						'today'              => __( 'Today', 'captain-live-chat' ),
						'yesterday'          => __( 'Yesterday', 'captain-live-chat' ),
						'welcomeTitle'       => __( '👋 Our team is here for you', 'captain-live-chat' ),
						'welcomeSubtitle'    => __( 'We typically reply in a few minutes.', 'captain-live-chat' ),
						'welcomeMessage'     => __( 'Hi, how can we help?', 'captain-live-chat' ),
						'dismiss'            => __( 'Dismiss', 'captain-live-chat' ),
						'startFailed'        => __( 'Could not start chat. Please try again.', 'captain-live-chat' ),
						'networkError'       => __( 'Network error - please check your connection and try again.', 'captain-live-chat' ),
						'fileTypeError'      => __( 'File type not allowed. Use JPG, PNG, GIF, WEBP or PDF.', 'captain-live-chat' ),
						/* translators: %s: maximum file size in megabytes */
						'fileSizeError'      => __( 'File too large. Maximum %s MB.', 'captain-live-chat' ),
						'uploadFailed'       => __( 'Upload failed.', 'captain-live-chat' ),
						'uploadNetworkError' => __( 'Network error - upload failed.', 'captain-live-chat' ),
						'sendFailed'         => __( 'Message not sent. Please try again.', 'captain-live-chat' ),
						'sendNetworkError'   => __( 'Network error - message not sent.', 'captain-live-chat' ),
						'reportIssue'        => __( 'Report an issue', 'captain-live-chat' ),
						'foundBug'           => __( 'Found a bug? Let us know.', 'captain-live-chat' ),
						'requestFeature'     => __( 'Request a feature', 'captain-live-chat' ),
						'whatNext'           => __( 'What would you like to see next?', 'captain-live-chat' ),
						'sendMessage'        => __( 'Send us a message', 'captain-live-chat' ),
						'hereToHelp'         => __( 'We are here to help.', 'captain-live-chat' ),
						'documentation'      => __( 'Documentation', 'captain-live-chat' ),
						'browseGuides'       => __( 'Browse guides & documentation', 'captain-live-chat' ),
						'helpFaqs'           => __( 'Help & FAQs', 'captain-live-chat' ),
						'quickAnswers'       => __( 'Quick answers and self-service', 'captain-live-chat' ),
						'howCanWeHelp'       => __( 'How can we help?', 'captain-live-chat' ),
						'noFaqsYet'          => __( 'No FAQs have been added yet.', 'captain-live-chat' ),
						'noMatchingFaqs'     => __( 'No matching help articles found.', 'captain-live-chat' ),
						'invalidVisitorId'   => __( 'Invalid visitor ID', 'captain-live-chat' ),
						'visitor'            => __( 'Visitor', 'captain-live-chat' ),
						'anonymousVisitor'   => __( 'Anonymous Visitor', 'captain-live-chat' ),
						'sendingTranscript'  => __( 'Sending transcript...', 'captain-live-chat' ),
						'transcriptFailed'   => __( 'Could not deliver email.', 'captain-live-chat' ),
						'orReachUsOn'        => __( 'Or reach us on', 'captain-live-chat' ),
					),
				)
			)
		);
	}

	/**
	 * Outputs the widget container markup in the site footer.
	 *
	 * @return void
	 */
	public function render_widget() {
		if ( is_admin() ) {
			return;
		}

		$launcher_state = self::get_launcher_state();
		if ( 'none' === $launcher_state ) {
			return;
		}

		// Device display rules: the server can't reliably know the screen
		// size (and page caches would serve one visitor's guess to everyone),
		// so a class per hidden device lets CSS hide the widget instantly
		// and widget.js skip starting it. See assets/css/widget.css.
		$widget_classes = array( 'captlc-widget' );
		$visibility     = class_exists( 'CAPTLC_Widget_Design' ) ? CAPTLC_Widget_Design::get_visibility() : array();

		foreach ( array( 'desktop', 'tablet', 'mobile' ) as $device ) {
			if ( isset( $visibility['devices'][ $device ] ) && ! $visibility['devices'][ $device ] ) {
				$widget_classes[] = 'captlc-hide-' . $device;
			}
		}

		$widget_class_attr = implode( ' ', $widget_classes );

		$show_branding = class_exists( 'CAPTLC_Settings' ) ? ! empty( CAPTLC_Settings::get_settings()['show_branding'] ) : false;
		$branding_text = class_exists( 'CAPTLC_Settings' ) ? CAPTLC_Settings::get_settings()['branding_text'] : __( 'Powered by Captain Live Chat', 'captain-live-chat' );
		$branding_url  = '';

		if ( class_exists( 'CAPTLC_Pro' ) && class_exists( 'CAPTLC_White_Label' ) ) {
			$wl = CAPTLC_White_Label::get_config();
			if ( isset( $wl['show_branding'] ) ) {
				$show_branding = ! empty( $wl['show_branding'] );
			}
			if ( ! empty( $wl['branding_text'] ) ) {
				$branding_text = $wl['branding_text'];
			}
			if ( ! empty( $wl['branding_url'] ) ) {
				$branding_url = $wl['branding_url'];
			}
		}

		$cb_settings = class_exists( 'CAPTLC_Chat_Buttons' ) ? CAPTLC_Chat_Buttons::get_settings() : array();

		include CAPTLC_PATH . 'includes/public/views/widget-container.php';
	}

	/**
	 * Shortcode handler for [captain-live-chat id="..."]
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string HTML placeholder or launcher button.
	 */
	public function render_shortcode( $atts = array() ) {
		if ( ! $this->should_display() ) {
			return '';
		}

		$atts = shortcode_atts(
			array(
				'id' => '',
			),
			$atts,
			'captain-live-chat'
		);

		// If widget assets are not already enqueued, enqueue them once.
		if ( ! wp_script_is( 'captlc-widget', 'enqueued' ) ) {
			$this->enqueue_assets();
		}

		return '<button type="button" class="captlc-shortcode-trigger" data-widget-id="' . esc_attr( $atts['id'] ) . '" onclick="if(window.captlcOpenChat){window.captlcOpenChat();}else{var btn=document.getElementById(\'captlc-widget-toggle\');if(btn)btn.click();}" style="cursor:pointer;display:inline-flex;align-items:center;gap:6px;background:transparent;border:none;font:inherit;color:inherit;padding:0;"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg> ' . esc_html__( 'Chat with us', 'captain-live-chat' ) . '</button>';
	}
}
