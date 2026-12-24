<?php
/**
 * Deactivation Feedback Modal Handler for Captain Live Chat
 *
 * @package    captain-live-chat
 * @subpackage captain-live-chat/includes/admin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'CAPTLC_Deactivate_Feedback' ) ) {

	/**
	 * CAPTLC_Deactivate_Feedback
	 */
	class CAPTLC_Deactivate_Feedback {

		/**
		 * Singleton instance.
		 *
		 * @var CAPTLC_Deactivate_Feedback
		 */
		private static $instance;

		/**
		 * Initiator.
		 *
		 * @return CAPTLC_Deactivate_Feedback
		 */
		public static function get_instance() {
			if ( ! isset( self::$instance ) ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		/**
		 * Constructor.
		 */
		public function __construct() {
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
			add_action( 'admin_footer', array( $this, 'render_modal' ) );
		}

		/**
		 * Enqueue assets on plugins.php screen only.
		 *
		 * @param string $hook
		 */
		public function enqueue_assets( $hook ) {
			if ( 'plugins.php' !== $hook ) {
				return;
			}

			wp_enqueue_style(
				'captlc-deactivate-feedback',
				CAPTLC_URL . 'assets/css/deactivate-feedback.css',
				array(),
				CAPTLC_VERSION
			);

			wp_enqueue_script(
				'captlc-deactivate-feedback',
				CAPTLC_URL . 'assets/js/deactivate-feedback.js',
				array( 'jquery' ),
				CAPTLC_VERSION,
				true
			);

			wp_localize_script(
				'captlc-deactivate-feedback',
				'captlcDeactivate',
				array(
					'ajax_url' => admin_url( 'admin-ajax.php' ),
					'nonce'    => wp_create_nonce( 'captlc_deactivate_nonce' ),
				)
			);
		}

		/**
		 * Render modern, compact deactivation feedback modal.
		 */
		public function render_modal() {
			$screen = get_current_screen();

			if ( ! $screen || 'plugins' !== $screen->id ) {
				return;
			}
			?>
			<div id="captlc-deactivate-overlay" style="display:none;" aria-hidden="true">
				<div id="captlc-deactivate-modal" role="dialog" aria-modal="true" aria-labelledby="captlc-modal-title">

					<!-- Header -->
					<div class="captlc-modal-header">
						<span class="captlc-modal-title" id="captlc-modal-title"><?php esc_html_e( 'Quick Feedback', 'captain-live-chat' ); ?></span>
						<button type="button" class="captlc-modal-close" id="captlc-modal-close" aria-label="<?php esc_attr_e( 'Close', 'captain-live-chat' ); ?>">&times;</button>
					</div>

					<!-- Body -->
					<div class="captlc-modal-body">
						<p class="captlc-modal-subtitle">
							<?php esc_html_e( 'If you have a moment, please share why you are deactivating', 'captain-live-chat' ); ?>
							<strong><?php esc_html_e( 'Captain Live Chat', 'captain-live-chat' ); ?></strong>:
						</p>

						<!-- Professional Thumbs Row -->
						<div class="captlc-thumb-grid">
							<button type="button" class="captlc-thumb-card captlc-thumb-active" id="captlc-thumb-like" data-val="like">
								<svg class="captlc-thumb-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
									<path d="M14 9V5a3 3 0 0 0-3-3l-4 9v11h11.28a2 2 0 0 0 2-1.7l1.38-9a2 2 0 0 0-2-2.3zM7 22H4a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2h3"></path>
								</svg>
								<span class="captlc-thumb-text"><?php esc_html_e( 'Like it', 'captain-live-chat' ); ?></span>
							</button>

							<button type="button" class="captlc-thumb-card" id="captlc-thumb-notlike" data-val="notlike">
								<svg class="captlc-thumb-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
									<path d="M10 15v4a3 3 0 0 0 3 3l4-9V2H5.72a2 2 0 0 0-2 1.7l-1.38 9a2 2 0 0 0 2 2.3zm7-13h3a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2h-3"></path>
								</svg>
								<span class="captlc-thumb-text"><?php esc_html_e( 'Not Like it', 'captain-live-chat' ); ?></span>
							</button>
						</div>

						<!-- Like it View: Compact Feedback Textarea -->
						<div id="captlc-like-view" class="captlc-view-section">
							<textarea
								id="captlc-like-message"
								class="captlc-textarea"
								rows="3"
								placeholder="<?php esc_attr_e( 'Want to share anything else? (optional)', 'captain-live-chat' ); ?>"
							></textarea>
						</div>

						<!-- Not Like it View: Sleek Reasons (Elementor style list) -->
						<div id="captlc-reason-view" class="captlc-view-section" style="display:none;">
							<div class="captlc-reason-list" role="radiogroup">
								<label class="captlc-reason-item">
									<input type="radio" name="captlc_reason" value="missing_features" />
									<span class="captlc-radio-mark"></span>
									<span class="captlc-reason-label"><?php esc_html_e( 'Missing features I need', 'captain-live-chat' ); ?></span>
								</label>

								<label class="captlc-reason-item">
									<input type="radio" name="captlc_reason" value="found_better" />
									<span class="captlc-radio-mark"></span>
									<span class="captlc-reason-label"><?php esc_html_e( 'I found a better live chat plugin', 'captain-live-chat' ); ?></span>
								</label>

								<label class="captlc-reason-item">
									<input type="radio" name="captlc_reason" value="could_not_work" />
									<span class="captlc-radio-mark"></span>
									<span class="captlc-reason-label"><?php esc_html_e( 'I couldn’t get the chat widget to work properly', 'captain-live-chat' ); ?></span>
								</label>

								<label class="captlc-reason-item">
									<input type="radio" name="captlc_reason" value="temporary_deactivation" />
									<span class="captlc-radio-mark"></span>
									<span class="captlc-reason-label"><?php esc_html_e( 'It’s a temporary deactivation', 'captain-live-chat' ); ?></span>
								</label>

								<label class="captlc-reason-item">
									<input type="radio" name="captlc_reason" value="no_longer_need" />
									<span class="captlc-radio-mark"></span>
									<span class="captlc-reason-label"><?php esc_html_e( 'I no longer need live chat on my site', 'captain-live-chat' ); ?></span>
								</label>

								<label class="captlc-reason-item">
									<input type="radio" name="captlc_reason" value="other" />
									<span class="captlc-radio-mark"></span>
									<span class="captlc-reason-label"><?php esc_html_e( 'Other', 'captain-live-chat' ); ?></span>
								</label>
							</div>

							<!-- Dynamic textarea on reason select -->
							<div id="captlc-reason-message-wrap" style="display:none;">
								<textarea
									id="captlc-reason-message"
									class="captlc-textarea"
									rows="2"
									placeholder="<?php esc_attr_e( 'Tell us a bit more (optional)', 'captain-live-chat' ); ?>"
								></textarea>
							</div>
						</div>
					</div>

					<!-- Footer Actions -->
					<div class="captlc-modal-footer">
						<button type="button" class="captlc-btn captlc-btn-primary" id="captlc-submit-btn">
							<span class="captlc-btn-text"><?php esc_html_e( 'Submit & Deactivate', 'captain-live-chat' ); ?></span>
							<span class="captlc-btn-spinner" style="display:none;"></span>
						</button>
						<button type="button" class="captlc-btn captlc-btn-link" id="captlc-skip-btn">
							<?php esc_html_e( 'Skip & Deactivate', 'captain-live-chat' ); ?>
						</button>
					</div>

				</div>
			</div>
			<?php
		}
	}
}
