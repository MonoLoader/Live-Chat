<?php
/**
 * In-App Rating Prompt for Captain Live Chat.
 *
 * Renders a floating feedback card at the bottom-right corner 1 hour after install,
 * with graduated cooldown intervals (1 day, 7 days, 30 days) when dismissed.
 *
 * @package    captain-live-chat
 * @subpackage captain-live-chat/includes/admin
 * @since      1.1.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'CAPTLC_Rating_Prompt' ) ) {

	/**
	 * Class CAPTLC_Rating_Prompt
	 */
	class CAPTLC_Rating_Prompt {

		/**
		 * Singleton instance.
		 *
		 * @var CAPTLC_Rating_Prompt
		 */
		private static $instance = null;

		/**
		 * Initiator.
		 *
		 * @return CAPTLC_Rating_Prompt
		 */
		public static function get_instance() {
			if ( null === self::$instance ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		/**
		 * Constructor.
		 */
		public function __construct() {
			add_action( 'admin_init', array( $this, 'check_install_time' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
			add_action( 'admin_footer', array( $this, 'render_card' ) );
		}

		/**
		 * Ensure installation timestamp is tracked.
		 *
		 * @return void
		 */
		public function check_install_time() {
			if ( isset( $_GET['captlc_reset_rating'] ) && current_user_can( 'manage_options' ) ) {
				delete_option( 'captlc_rating_submitted' );
				delete_option( 'captlc_rating_dismissed_never' );
				delete_option( 'captlc_rating_dismissed_later' );
				delete_option( 'captlc_rating_dismiss_count' );
				delete_option( 'captlc_rating_dismissed_version' );
				update_option( 'captlc_install_time', time() - ( HOUR_IN_SECONDS + 120 ) );
			}

			$install_time = get_option( 'captlc_install_time' );
			if ( ! $install_time ) {
				add_option( 'captlc_install_time', time() );
			}
		}

		/**
		 * Check whether the current admin screen belongs to this plugin.
		 *
		 * @return bool
		 */
		private function is_plugin_screen() {
			$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
			if ( false !== strpos( $page, 'captlc' ) || false !== strpos( $page, 'captain-live-chat' ) ) {
				return true;
			}

			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( $screen && ( false !== strpos( $screen->id, 'captlc' ) || false !== strpos( $screen->id, 'captain-live-chat' ) ) ) {
				return true;
			}

			return false;
		}

		/**
		 * Check whether the rating card should be displayed.
		 *
		 * @return bool
		 */
		public function should_display() {
			if ( ! current_user_can( 'manage_options' ) ) {
				return false;
			}

			// Developer / tester preview override
			if ( isset( $_GET['captlc_preview_rating'] ) ) {
				return true;
			}

			// Only show on this plugin's own dashboard / admin screens
			if ( ! $this->is_plugin_screen() ) {
				return false;
			}

			// Don't show in the block/site editor or customizer
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( $screen && ( $screen->is_block_editor() || 'customize' === $screen->base ) ) {
				return false;
			}

			// 1. Never show if rating was already submitted
			if ( get_option( 'captlc_rating_submitted' ) ) {
				return false;
			}

			// 2. Never show if user chose "Don't show again"
			if ( get_option( 'captlc_rating_dismissed_never' ) ) {
				return false;
			}

			// 3. Check 1-hour delay since installation
			$install_time = (int) get_option( 'captlc_install_time' );
			if ( ! $install_time ) {
				add_option( 'captlc_install_time', time() );
				return false;
			}

			if ( ( time() - $install_time ) < HOUR_IN_SECONDS ) {
				return false;
			}

			// 4. Graduated snooze intervals if dismissed earlier:
			//    - 1st dismissal: 1 day (24 hours)
			//    - 2nd dismissal: 1 week (7 days)
			//    - 3rd+ dismissal: 30 days
			$dismissed_later = (int) get_option( 'captlc_rating_dismissed_later' );
			if ( $dismissed_later ) {
				$dismiss_count = (int) get_option( 'captlc_rating_dismiss_count', 1 );

				if ( $dismiss_count <= 1 ) {
					$cooldown = DAY_IN_SECONDS;
				} elseif ( 2 === $dismiss_count ) {
					$cooldown = 7 * DAY_IN_SECONDS;
				} else {
					$cooldown = 30 * DAY_IN_SECONDS;
				}

				if ( ( time() - $dismissed_later ) < $cooldown ) {
					return false;
				}
			}

			return true;
		}

		/**
		 * Enqueue styles and scripts.
		 *
		 * @return void
		 */
		public function enqueue_assets() {
			if ( ! $this->should_display() ) {
				return;
			}

			$ver = CAPTLC_VERSION;

			wp_enqueue_style(
				'captlc-rating-prompt',
				CAPTLC_URL . 'assets/css/rating-prompt.css',
				array(),
				$ver
			);

			wp_enqueue_script(
				'captlc-rating-prompt',
				CAPTLC_URL . 'assets/js/rating-prompt.js',
				array( 'jquery' ),
				$ver,
				true
			);

			wp_localize_script(
				'captlc-rating-prompt',
				'captlcRatingData',
				array(
					'ajax_url'  => admin_url( 'admin-ajax.php' ),
					'nonce'     => wp_create_nonce( 'captlc_rating_nonce' ),
					'wporg_url' => 'https://wordpress.org/support/plugin/captain-live-chat/reviews/#new-post',
				)
			);
		}

		/**
		 * Render the floating bottom-right toast card in admin footer.
		 *
		 * @return void
		 */
		public function render_card() {
			if ( ! $this->should_display() ) {
				return;
			}

			$admin_email = get_option( 'admin_email' );
			?>
			<div id="captlc-rating-card" class="captlc-rating-card" role="dialog" aria-labelledby="captlc-rate-title" aria-modal="false">
				<button type="button" class="captlc-rating-close" id="captlc-rate-close" title="<?php esc_attr_e( 'Close', 'captain-live-chat' ); ?>" aria-label="<?php esc_attr_e( 'Close', 'captain-live-chat' ); ?>">&times;</button>

				<div class="captlc-rating-body">
					<!-- Step 1: Initial Question & 1-5 Rating -->
					<div class="captlc-rating-step captlc-rating-step--ask" id="captlc-step-ask">
						<div class="captlc-rating-header">
							<span class="captlc-rating-badge"><?php esc_html_e( 'Feedback', 'captain-live-chat' ); ?></span>
							<h4 class="captlc-rating-title" id="captlc-rate-title">
								<?php
								/* translators: %s: Plugin name */
								printf( esc_html__( 'How is your experience with %s?', 'captain-live-chat' ), '<strong>Captain Live Chat</strong>' );
								?>
							</h4>
							<p class="captlc-rating-sub">
								<?php esc_html_e( 'Your feedback helps us build a better product!', 'captain-live-chat' ); ?>
							</p>
						</div>

						<div class="captlc-rating-scale" role="radiogroup" aria-label="<?php esc_attr_e( 'Rate 1 to 5', 'captain-live-chat' ); ?>">
							<?php for ( $i = 1; $i <= 5; $i++ ) : ?>
								<?php
								/* translators: %d: rating value from 1 to 5 */
								$rating_title = sprintf( __( 'Rate %d of 5', 'captain-live-chat' ), $i );
								?>
								<button type="button" class="captlc-scale-btn" data-rating="<?php echo esc_attr( $i ); ?>" title="<?php echo esc_attr( $rating_title ); ?>">
									<span class="captlc-scale-num"><?php echo esc_html( $i ); ?></span>
									<span class="captlc-scale-star">★</span>
								</button>
							<?php endfor; ?>
						</div>

						<!-- Explicit Opt-in Checkbox (Unchecked by default) -->
						<label class="captlc-rating-consent" for="captlc-consent-checkbox">
							<input type="checkbox" id="captlc-consent-checkbox" />
							<span class="captlc-consent-text">
								<?php
								/* translators: %s: admin email */
								printf( esc_html__( 'Allow sharing email (%s) & site URL to follow up on feedback.', 'captain-live-chat' ), esc_html( $admin_email ) );
								?>
							</span>
						</label>

						<div class="captlc-rating-footer">
							<button type="button" class="captlc-action-link captlc-action-later" id="captlc-action-later">
								<?php esc_html_e( 'Maybe Later', 'captain-live-chat' ); ?>
							</button>
							<button type="button" class="captlc-action-link captlc-action-never" id="captlc-action-never">
								<?php esc_html_e( "Don't show again", 'captain-live-chat' ); ?>
							</button>
						</div>
					</div>

					<!-- Step 2: High Rating (4 or 5) -> Thank You & WP.org Review Prompt -->
					<div class="captlc-rating-step captlc-rating-step--high" id="captlc-step-high" style="display:none;">
						<div class="captlc-rating-header">
							<span class="captlc-rating-badge captlc-badge-success"><?php esc_html_e( 'Thank You! 🎉', 'captain-live-chat' ); ?></span>
							<h4 class="captlc-rating-title">
								<?php esc_html_e( 'Would you mind helping us with a review?', 'captain-live-chat' ); ?>
							</h4>
							<p class="captlc-rating-sub">
								<?php esc_html_e( 'Positive reviews on WordPress.org motivate us and help other users discover Captain Live Chat!', 'captain-live-chat' ); ?>
							</p>
						</div>

						<div class="captlc-step-actions">
							<a href="https://wordpress.org/support/plugin/captain-live-chat/reviews/#new-post" target="_blank" rel="noopener noreferrer" class="captlc-btn-primary" id="captlc-btn-wporg">
								<?php esc_html_e( '⭐ Leave a 5-Star Review', 'captain-live-chat' ); ?>
							</a>
							<button type="button" class="captlc-btn-secondary" id="captlc-btn-high-done">
								<?php esc_html_e( "I've already done it / Done", 'captain-live-chat' ); ?>
							</button>
						</div>
					</div>

					<!-- Step 3: Low Rating (1, 2, or 3) -> Helpful Feedback Prompt -->
					<div class="captlc-rating-step captlc-rating-step--low" id="captlc-step-low" style="display:none;">
						<div class="captlc-rating-header">
							<span class="captlc-rating-badge captlc-badge-muted"><?php esc_html_e( 'We appreciate it', 'captain-live-chat' ); ?></span>
							<h4 class="captlc-rating-title">
								<?php esc_html_e( 'How can we make it better?', 'captain-live-chat' ); ?>
							</h4>
							<p class="captlc-rating-sub">
								<?php esc_html_e( 'Tell us what was missing or what we should improve:', 'captain-live-chat' ); ?>
							</p>
						</div>

						<textarea class="captlc-rating-textarea" id="captlc-feedback-text" rows="3" placeholder="<?php esc_attr_e( 'What went wrong or what feature would help you? (optional)', 'captain-live-chat' ); ?>"></textarea>

						<div class="captlc-step-actions">
							<button type="button" class="captlc-btn-primary" id="captlc-btn-submit-feedback">
								<?php esc_html_e( 'Send Feedback', 'captain-live-chat' ); ?>
							</button>
							<button type="button" class="captlc-btn-secondary" id="captlc-btn-low-done">
								<?php esc_html_e( 'Close', 'captain-live-chat' ); ?>
							</button>
						</div>
					</div>
				</div>
			</div>
			<?php
		}
	}
}
