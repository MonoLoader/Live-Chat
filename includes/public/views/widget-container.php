<?php
/**
 * Frontend widget markup - floating button + chat panel.
 * All dynamic strings are injected via wp_localize_script (captlcData),
 * this file only outputs the static skeleton.
 *
 * @package captain-live-chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$in_panel_channels = array();
if ( isset( $launcher_state ) && 'widget_with_channels' === $launcher_state && isset( $cb_settings['mode'] ) && 'in_panel' === $cb_settings['mode'] ) {
	if ( ! empty( $cb_settings['channels'] ) && is_array( $cb_settings['channels'] ) ) {
		foreach ( $cb_settings['channels'] as $ch ) {
			if ( empty( $ch['enabled'] ) || 'livechat' === ( isset( $ch['type'] ) ? $ch['type'] : '' ) ) {
				continue;
			}
			$url = class_exists( 'CAPTLC_Chat_Buttons' ) ? CAPTLC_Chat_Buttons::get_channel_url( $ch ) : '';
			if ( ! empty( $url ) ) {
				$bg_col   = ! empty( $ch['bg_color'] ) ? $ch['bg_color'] : ( isset( $cb_settings['default_bg_color'] ) ? $cb_settings['default_bg_color'] : '#2563EB' );
				$icon_col = ! empty( $ch['icon_color'] ) ? $ch['icon_color'] : ( isset( $cb_settings['default_icon_col'] ) ? $cb_settings['default_icon_col'] : '#ffffff' );
				$in_panel_channels[] = array(
					'type'    => $ch['type'],
					'url'     => $url,
					'label'   => ! empty( $ch['label'] ) ? $ch['label'] : $ch['type'],
					'style'   => sprintf( 'background-color: %s; color: %s;', esc_attr( $bg_col ), esc_attr( $icon_col ) ),
					'new_tab' => ! empty( $ch['new_tab'] ),
				);
			}
		}
	}
}
?>
<div id="captlc-widget" class="<?php echo esc_attr( isset( $widget_class_attr ) ? $widget_class_attr : 'captlc-widget' ); ?>" data-state="closed">

	<?php
	// Channels inside widget container when widget_with_channels or channels_only.
	$has_channels = ( isset( $launcher_state ) && in_array( $launcher_state, array( 'widget_with_channels', 'channels_only' ), true ) && ! empty( $cb_settings ) );
	$cb_mode      = ! empty( $cb_settings['mode'] ) ? $cb_settings['mode'] : 'speed_dial';
	if ( 'channels_only' === $launcher_state && 'in_panel' === $cb_mode ) {
		$cb_mode = 'speed_dial';
	}

	$active_channels = array();
	if ( $has_channels && ! empty( $cb_settings['channels'] ) && is_array( $cb_settings['channels'] ) ) {
		foreach ( $cb_settings['channels'] as $ch ) {
			if ( empty( $ch['enabled'] ) ) {
				continue;
			}
			$ch_type = isset( $ch['type'] ) ? $ch['type'] : '';
			if ( 'livechat' === $ch_type ) {
				if ( 'widget_with_channels' === $launcher_state && 'speed_dial' === $cb_mode ) {
					$active_channels[] = $ch;
				}
			} else {
				$url = class_exists( 'CAPTLC_Chat_Buttons' ) ? CAPTLC_Chat_Buttons::get_channel_url( $ch ) : '';
				if ( ! empty( $url ) ) {
					$active_channels[] = $ch;
				}
			}
		}
	}

	$single_channel_direct = ( 'channels_only' === $launcher_state && 'speed_dial' === $cb_mode && 1 === count( $active_channels ) );
	$single_channel        = $single_channel_direct ? reset( $active_channels ) : null;

	if ( $has_channels && ( 'stack' === $cb_mode || ( 'speed_dial' === $cb_mode && ! $single_channel_direct ) ) ) :
		$container_class = ( 'speed_dial' === $cb_mode ) ? 'captlc-cb--dial' : 'captlc-cb--stack-above';
		$is_hidden       = ( 'speed_dial' === $cb_mode ) ? 'hidden' : '';
		do_action( 'captlc_chat_buttons_before_render' );
		?>
		<div id="captlc-chat-buttons" class="captlc-chat-buttons <?php echo esc_attr( $container_class ); ?>" <?php echo $is_hidden; ?> role="region" aria-label="<?php esc_attr_e( 'Contact Channels', 'captain-live-chat' ); ?>">
			<div class="captlc-cb-stack">
				<?php
				foreach ( $active_channels as $ch ) :
					$ch_type = isset( $ch['type'] ) ? $ch['type'] : '';

					if ( 'livechat' === $ch_type ) :
						$lc_label = ! empty( $ch['label'] ) ? $ch['label'] : __( 'Live Chat', 'captain-live-chat' );
						$lc_bg    = ! empty( $ch['bg_color'] ) ? $ch['bg_color'] : 'var(--captlcw-accent, #2563EB)';
						$lc_col   = ! empty( $ch['icon_color'] ) ? $ch['icon_color'] : '#ffffff';
						$lc_style = sprintf( 'background-color: %s; color: %s;', esc_attr( $lc_bg ), esc_attr( $lc_col ) );
						?>
						<div class="captlc-cb-item captlc-cb-item--livechat">
							<button
								type="button"
								class="captlc-cb-btn captlc-cb-btn--livechat"
								data-captlc-action="open-chat"
								data-channel="livechat"
								style="<?php echo esc_attr( $lc_style ); ?>"
								aria-label="<?php echo esc_attr( $lc_label ); ?>"
							>
								<span class="captlc-cb-icon" aria-hidden="true">
									<?php echo CAPTLC_Chat_Buttons::render_icon( 'livechat' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								</span>
							</button>
							<span class="captlc-cb-tooltip" role="tooltip"><?php echo esc_html( $lc_label ); ?></span>
						</div>
						<?php
					else :
						$url       = CAPTLC_Chat_Buttons::get_channel_url( $ch );
						$bg_col    = ! empty( $ch['bg_color'] ) ? $ch['bg_color'] : ( isset( $cb_settings['default_bg_color'] ) ? $cb_settings['default_bg_color'] : '#2563EB' );
						$icon_col  = ! empty( $ch['icon_color'] ) ? $ch['icon_color'] : ( isset( $cb_settings['default_icon_col'] ) ? $cb_settings['default_icon_col'] : '#ffffff' );
						$btn_style = sprintf( 'background-color: %s; color: %s;', esc_attr( $bg_col ), esc_attr( $icon_col ) );
						$label     = ! empty( $ch['label'] ) ? $ch['label'] : $ch_type;
						$target    = ! empty( $ch['new_tab'] ) ? '_blank' : '_self';
						$rel       = ! empty( $ch['new_tab'] ) ? 'noopener noreferrer' : '';
						?>
						<div class="captlc-cb-item">
							<a
								href="<?php echo esc_url( $url ); ?>"
								class="captlc-cb-btn captlc-cb-btn--<?php echo esc_attr( $ch_type ); ?>"
								style="<?php echo esc_attr( $btn_style ); ?>"
								target="<?php echo esc_attr( $target ); ?>"
								<?php echo $rel ? 'rel="' . esc_attr( $rel ) . '"' : ''; ?>
								aria-label="<?php echo esc_attr( $label ); ?>"
								data-channel="<?php echo esc_attr( $ch_type ); ?>"
							>
								<span class="captlc-cb-icon" aria-hidden="true">
									<?php echo CAPTLC_Chat_Buttons::render_icon( $ch_type ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								</span>
							</a>
							<?php if ( ! empty( $label ) ) : ?>
								<span class="captlc-cb-tooltip" role="tooltip"><?php echo esc_html( $label ); ?></span>
							<?php endif; ?>
						</div>
						<?php
					endif;
				endforeach;
				?>
			</div>
			<?php
			if ( 'stack' === $cb_mode ) :
				do_action( 'captlc_chat_buttons_after_render' );
			endif;
			?>
		</div>
		<?php
		if ( 'speed_dial' === $cb_mode ) :
			do_action( 'captlc_chat_buttons_after_render' );
		endif;
	endif;
	?>

	<?php if ( $single_channel_direct && $single_channel ) :
		$sc_url    = CAPTLC_Chat_Buttons::get_channel_url( $single_channel );
		$sc_type   = isset( $single_channel['type'] ) ? $single_channel['type'] : '';
		$sc_bg     = ! empty( $single_channel['bg_color'] ) ? $single_channel['bg_color'] : ( isset( $cb_settings['default_bg_color'] ) ? $cb_settings['default_bg_color'] : 'var(--captlcw-accent, #2563EB)' );
		$sc_col    = ! empty( $single_channel['icon_color'] ) ? $single_channel['icon_color'] : '#ffffff';
		$sc_style  = sprintf( 'background:%s;color:%s;border:none;outline:none;border-radius:50%;text-decoration:none;', esc_attr( $sc_bg ), esc_attr( $sc_col ) );
		$sc_label  = ! empty( $single_channel['label'] ) ? $single_channel['label'] : $sc_type;
		$sc_target = ! empty( $single_channel['new_tab'] ) ? '_blank' : '_self';
		$sc_rel    = ! empty( $single_channel['new_tab'] ) ? 'noopener noreferrer' : '';
		?>
		<a
			href="<?php echo esc_url( $sc_url ); ?>"
			id="captlc-widget-toggle"
			class="captlc-widget__toggle captlc-cb-btn captlc-cb-btn--<?php echo esc_attr( $sc_type ); ?>"
			style="<?php echo esc_attr( $sc_style ); ?>"
			target="<?php echo esc_attr( $sc_target ); ?>"
			<?php echo $sc_rel ? 'rel="' . esc_attr( $sc_rel ) . '"' : ''; ?>
			aria-label="<?php echo esc_attr( $sc_label ); ?>"
			data-channel="<?php echo esc_attr( $sc_type ); ?>"
		>
			<span class="captlc-cb-icon" aria-hidden="true">
				<?php echo CAPTLC_Chat_Buttons::render_icon( $sc_type ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</span>
		</a>
	<?php elseif ( 'channels_only' !== $launcher_state || 'speed_dial' === $cb_mode ) : ?>
		<button type="button" id="captlc-widget-toggle" class="captlc-widget__toggle" aria-label="<?php esc_attr_e( 'Open chat', 'captain-live-chat' ); ?>" aria-expanded="false" aria-controls="captlc-widget-panel" style="background:var(--captlcw-accent);border:none;outline:none;box-shadow:0 8px 24px rgba(47,110,240,0.35);border-radius:50%;color:#fff;">
			<span class="captlc-widget__toggle-icon-wrap" id="captlc-toggle-icon-chat" data-icon="chat1" aria-hidden="true">
				<svg class="captlc-widget__icon captlc-widget__icon--chat1" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
					<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
				</svg>
				<svg class="captlc-widget__icon captlc-widget__icon--chat2" viewBox="0 0 24 24" fill="currentColor">
					<path d="M20 2H4a2 2 0 0 0-2 2v18l4-4h14a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2zm-2 12H6v-2h12v2zm0-3H6V9h12v2zm0-3H6V6h12v2z"/>
				</svg>
				<svg class="captlc-widget__icon captlc-widget__icon--chat3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
					<path d="M12 2C6.48 2 2 6.48 2 12c0 1.85.5 3.58 1.38 5.06L2 22l4.94-1.38A9.96 9.96 0 0 0 12 22c5.52 0 10-4.48 10-10S17.52 2 12 2z"/>
					<path d="M8 11h8M8 15h5" stroke-linecap="round"/>
				</svg>
				<svg class="captlc-widget__icon captlc-widget__icon--chat4" viewBox="0 0 24 24" fill="currentColor">
					<path d="M12 2a10 10 0 1 0 10 10A10 10 0 0 0 12 2zm1 15h-2v-6h2zm0-8h-2V7h2z"/>
				</svg>
				<img class="captlc-widget__icon captlc-widget__icon--custom" alt="" id="captlc-toggle-icon-custom" />
			</span>
			<svg class="captlc-widget__icon captlc-widget__icon--close" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
				<path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
			</svg>
		</button>
	<?php endif; ?>

	<?php if ( 'channels_only' !== $launcher_state ) : ?>
	<div class="captlc-widget__panel" id="captlc-widget-panel" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Live chat', 'captain-live-chat' ); ?>" aria-hidden="true">

		<!-- SCREEN 1: Welcome Screen -->
		<div class="captlc-widget__screen is-active" id="captlc-screen-welcome">
			<!-- Classic Layout -->
			<div id="captlc-welcome-classic-wrap">
				<div class="captlc-widget__header captlc-widget__header--welcome" style="background:var(--captlcw-accent);">
					<h2 id="captlc-welcome-title"></h2>
					<p id="captlc-welcome-subtitle"></p>
				</div>
				
				<div class="captlc-widget__welcome-body">
					<div id="captlc-welcome-agent-card" class="captlc-widget__welcome-agent-card">
						<div class="captlc-widget__welcome-avatar" id="captlc-welcome-avatar"></div>
						<div class="captlc-widget__welcome-agent-info">
							<span class="captlc-widget__welcome-status-badge">
								<span class="captlc-widget__welcome-status-dot"></span>
								<span id="captlc-welcome-status-label">ONLINE</span>
							</span>
							<p id="captlc-welcome-message"></p>
						</div>
					</div>
					
					<!-- Action Buttons -->
					<button type="button" id="captlc-btn-start-chat" class="captlc-widget__large-btn" style="background:var(--captlcw-accent);">
						<span><?php esc_html_e( 'Start a new chat', 'captain-live-chat' ); ?></span>
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" width="16" height="16"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
					</button>
					
					<button type="button" id="captlc-btn-resume-chat" class="captlc-widget__large-btn" style="background:var(--captlcw-accent); display:none;">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" width="16" height="16" style="transform:scaleX(-1);"><path d="M9 14L4 9l5-5"/><path d="M20 20v-7a4 4 0 0 0-4-4H4"/></svg>
						<span><?php esc_html_e( 'Return to Conversation', 'captain-live-chat' ); ?></span>
					</button>

					<?php if ( ! empty( $in_panel_channels ) ) : ?>
					<div class="captlc-welcome-channels-section">
						<span class="captlc-welcome-channels-label"><?php esc_html_e( 'Or reach us on', 'captain-live-chat' ); ?></span>
						<div class="captlc-welcome-channels-row">
							<?php foreach ( $in_panel_channels as $ip_ch ) : ?>
								<a
									href="<?php echo esc_url( $ip_ch['url'] ); ?>"
									class="captlc-welcome-channel-btn captlc-cb-btn--<?php echo esc_attr( $ip_ch['type'] ); ?>"
									style="<?php echo esc_attr( $ip_ch['style'] ); ?>"
									target="<?php echo ! empty( $ip_ch['new_tab'] ) ? '_blank' : '_self'; ?>"
									rel="noopener noreferrer"
									aria-label="<?php echo esc_attr( $ip_ch['label'] ); ?>"
									title="<?php echo esc_attr( $ip_ch['label'] ); ?>"
									data-channel="<?php echo esc_attr( $ip_ch['type'] ); ?>"
								>
									<span class="captlc-welcome-channel-icon" aria-hidden="true">
										<?php echo CAPTLC_Chat_Buttons::render_icon( $ip_ch['type'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									</span>
								</a>
							<?php endforeach; ?>
						</div>
					</div>
					<?php endif; ?>
				</div>
			</div>

			<!-- Gleap Front Card Layout -->
			<div id="captlc-welcome-gleap-wrap" class="captlc-widget__gleap-wrap" style="display:none;">
				<div class="captlc-widget__gleap-head" style="background:var(--captlcw-accent);">
					<div class="captlc-widget__gleap-topbar">
						<div class="captlc-widget__gleap-brand-icon" id="captlc-gleap-brand-icon">
							<svg class="captlc-gleap-default-logo" id="captlc-gleap-default-logo" viewBox="0 0 24 24" fill="none" width="18" height="18" aria-label="<?php esc_attr_e( 'Captain Live Chat', 'captain-live-chat' ); ?>">
								<path fill-rule="evenodd" clip-rule="evenodd" d="M12 2C6.477 2 2 5.94 2 10.8c0 2.62 1.304 4.972 3.37 6.59-.1 1.24-.46 2.62-1.244 3.85a.5.5 0 0 0 .55.75c1.9-.36 3.55-1.12 4.79-1.87 0.79 0.17 1.62 0.26 2.484 0.26 5.523 0 10-3.94 10-8.8S17.523 2 12 2z" fill="#ffffff"/>
								<circle cx="8" cy="10.8" r="1.15" fill="#0f172a"/>
								<circle cx="12" cy="10.8" r="1.15" fill="#0f172a"/>
								<circle cx="16" cy="10.8" r="1.15" fill="#0f172a"/>
							</svg>
							<img class="captlc-gleap-custom-logo" id="captlc-gleap-custom-logo" alt="Brand Logo" style="display:none;width:100%;height:100%;object-fit:contain;border-radius:6px;" />
						</div>
						<div class="captlc-widget__gleap-top-actions">
							<button type="button" class="captlc-widget__gleap-top-action-btn" id="captlc-gleap-expand-btn" aria-label="<?php esc_attr_e( 'Expand chat', 'captain-live-chat' ); ?>" title="<?php esc_attr_e( 'Expand', 'captain-live-chat' ); ?>">
								<svg class="captlc-icon-expand" viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 3 21 3 21 9"/><polyline points="9 21 3 21 3 15"/><line x1="21" y1="3" x2="14" y2="10"/><line x1="3" y1="21" x2="10" y2="14"/></svg>
								<svg class="captlc-icon-compress" viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="display:none;"><polyline points="4 14 10 14 10 20"/><polyline points="20 10 14 10 14 4"/><line x1="14" y1="10" x2="21" y2="3"/><line x1="3" y1="21" x2="10" y2="14"/></svg>
							</button>
							<button type="button" class="captlc-widget__gleap-top-action-btn captlc-widget__panel-close" aria-label="<?php esc_attr_e( 'Close chat', 'captain-live-chat' ); ?>" title="<?php esc_attr_e( 'Close', 'captain-live-chat' ); ?>">
								<svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
							</button>
						</div>
					</div>
					<div class="captlc-widget__gleap-avatars">
						<span class="captlc-widget__gleap-avatar" style="background:#ec4899;">A</span>
						<span class="captlc-widget__gleap-avatar" style="background:#3b82f6;">B</span>
						<span class="captlc-widget__gleap-avatar" style="background:#10b981;">C</span>
					</div>
					<h2 id="captlc-gleap-title" class="captlc-widget__gleap-title"></h2>
					<p id="captlc-gleap-subtitle" class="captlc-widget__gleap-subtitle"></p>
				</div>
				<div class="captlc-widget__gleap-cards" id="captlc-gleap-cards-list"></div>

				<?php if ( ! empty( $in_panel_channels ) ) : ?>
				<div class="captlc-welcome-channels-section captlc-welcome-channels-section--gleap">
					<span class="captlc-welcome-channels-label"><?php esc_html_e( 'Or reach us on', 'captain-live-chat' ); ?></span>
					<div class="captlc-welcome-channels-row">
						<?php foreach ( $in_panel_channels as $ip_ch ) : ?>
							<a
								href="<?php echo esc_url( $ip_ch['url'] ); ?>"
								class="captlc-welcome-channel-btn captlc-cb-btn--<?php echo esc_attr( $ip_ch['type'] ); ?>"
								style="<?php echo esc_attr( $ip_ch['style'] ); ?>"
								target="<?php echo ! empty( $ip_ch['new_tab'] ) ? '_blank' : '_self'; ?>"
								rel="noopener noreferrer"
								aria-label="<?php echo esc_attr( $ip_ch['label'] ); ?>"
								title="<?php echo esc_attr( $ip_ch['label'] ); ?>"
								data-channel="<?php echo esc_attr( $ip_ch['type'] ); ?>"
							>
								<span class="captlc-welcome-channel-icon" aria-hidden="true">
									<?php echo CAPTLC_Chat_Buttons::render_icon( $ip_ch['type'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								</span>
							</a>
						<?php endforeach; ?>
					</div>
				</div>
				<?php endif; ?>
			</div>
		</div>

		<!-- SCREEN 2: Pre-chat Form (also used as the "Offline" lead-capture
			screen when no agent is online and there's no active thread yet -
			same form, same captlc_start_thread submit, just re-labelled) -->
		<div class="captlc-widget__screen" id="captlc-screen-prechat" style="display:none;">
			<div class="captlc-widget__header captlc-widget__header--sub" style="background:var(--captlcw-accent);">
			<button type="button" class="captlc-widget__back-btn" id="captlc-prechat-back" aria-label="<?php esc_attr_e( 'Back', 'captain-live-chat' ); ?>"><svg class="captlc-widget__back-icon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M19 12H5"/><path d="M12 19l-7-7 7-7"/></svg></button>
				<div class="captlc-widget__prechat-header-text">
					<span class="captlc-widget__header-title" id="captlc-prechat-title"><?php esc_html_e( 'Start Chat', 'captain-live-chat' ); ?></span>
					<span class="captlc-widget__header-subtitle" id="captlc-prechat-subtitle" hidden></span>
				</div>
				<button type="button" class="captlc-widget__panel-close" aria-label="<?php esc_attr_e( 'Close chat', 'captain-live-chat' ); ?>">✕</button>
			</div>
			
			<form id="captlc-prechat-form" class="captlc-widget__prechat">
				<p class="captlc-widget__prechat-offline-note" id="captlc-prechat-offline-note" hidden></p>
				<input type="text" id="captlc-input-name" class="captlc-widget__input" aria-label="<?php esc_attr_e( 'Your name', 'captain-live-chat' ); ?>" required />
				<input type="email" id="captlc-input-email" class="captlc-widget__input" aria-label="<?php esc_attr_e( 'Your email (optional)', 'captain-live-chat' ); ?>" />
				<textarea id="captlc-input-message" class="captlc-widget__textarea" aria-label="<?php esc_attr_e( 'Your message', 'captain-live-chat' ); ?>" rows="3" required></textarea>
				<button type="submit" class="captlc-widget__send-btn" id="captlc-prechat-submit" style="background:var(--captlcw-accent);"></button>
			</form>

			<?php if ( ! empty( $show_branding ) ) : ?>
			<div class="captlc-widget__branding">
				<?php if ( ! empty( $branding_url ) ) : ?>
					<a href="<?php echo esc_url( $branding_url ); ?>" target="_blank" rel="noopener noreferrer" style="color:inherit;text-decoration:none;"><?php echo esc_html( $branding_text ); ?></a>
				<?php else : ?>
					<?php echo esc_html( $branding_text ); ?>
				<?php endif; ?>
			</div>
			<?php endif; ?>
		</div>

		<!-- SCREEN 3: Active Chat conversation -->
		<div class="captlc-widget__screen" id="captlc-screen-chat" style="display:none;">
			<div class="captlc-widget__header captlc-widget__header--agent" style="background:var(--captlcw-accent);">
				<button type="button" class="captlc-widget__back-btn" id="captlc-chat-back" aria-label="<?php esc_attr_e( 'Back', 'captain-live-chat' ); ?>"><svg class="captlc-widget__back-icon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M19 12H5"/><path d="M12 19l-7-7 7-7"/></svg></button>
				<div class="captlc-widget__header-agent-avatar" id="captlc-chat-header-avatar"></div>
				<div class="captlc-widget__header-agent-meta">
					<span class="captlc-widget__header-agent-name" id="captlc-chat-agent-name"></span>
					<span class="captlc-widget__header-agent-status">
						<span class="captlc-widget__status-dot" id="captlc-widget-status-dot"></span>
						<span id="captlc-widget-status-text"></span>
					</span>
				</div>
				<button type="button" class="captlc-widget__panel-close" aria-label="<?php esc_attr_e( 'Close chat', 'captain-live-chat' ); ?>">✕</button>
			</div>

			<div class="captlc-widget__thread" id="captlc-widget-thread">
				<div class="captlc-widget__messages" id="captlc-widget-messages" role="log" aria-live="polite" aria-relevant="additions"></div>

				<div class="captlc-widget__typing" id="captlc-widget-typing" hidden role="status" aria-live="polite">
					<span class="captlc-typing-dots" aria-hidden="true"><span></span><span></span><span></span></span>
					<span class="captlc-sr-only"><?php esc_html_e( 'Typing…', 'captain-live-chat' ); ?></span>
				</div>

				<div class="captlc-widget__seen" id="captlc-widget-seen" hidden></div>

				<div class="captlc-widget__closed-notice" id="captlc-widget-closed-notice" hidden></div>

				<!-- Post-Chat Survey Rating (Pro) -->
				<div class="captlc-widget__survey" id="captlc-widget-survey" hidden>
					<div class="captlc-widget__survey-header">
						<h4 class="captlc-widget__survey-title" id="captlc-survey-title"><?php esc_html_e( 'How was your experience?', 'captain-live-chat' ); ?></h4>
						<p class="captlc-widget__survey-sub" id="captlc-survey-sub"><?php esc_html_e( 'Please rate your chat session', 'captain-live-chat' ); ?></p>
					</div>
					<div class="captlc-widget__survey-ratings" id="captlc-survey-ratings" role="radiogroup" aria-label="<?php esc_attr_e( 'Rating', 'captain-live-chat' ); ?>"></div>
					<div class="captlc-widget__survey-resolved" id="captlc-survey-resolved" hidden>
						<p class="captlc-widget__survey-resolved-label" id="captlc-survey-resolved-title"><?php esc_html_e( 'Was your issue resolved?', 'captain-live-chat' ); ?></p>
						<div class="captlc-widget__survey-resolved-btns">
							<button type="button" class="captlc-widget__survey-btn-resolved" data-resolved="1"><?php esc_html_e( 'Yes', 'captain-live-chat' ); ?></button>
							<button type="button" class="captlc-widget__survey-btn-resolved" data-resolved="0"><?php esc_html_e( 'No', 'captain-live-chat' ); ?></button>
						</div>
					</div>
					<div class="captlc-widget__survey-comment-wrap" id="captlc-survey-comment-wrap" hidden>
						<textarea id="captlc-survey-comment" class="captlc-widget__survey-comment" placeholder="<?php esc_attr_e( 'Leave an optional comment (max 500 chars)...', 'captain-live-chat' ); ?>" maxlength="500" rows="2"></textarea>
					</div>
					<div class="captlc-widget__survey-actions">
						<button type="button" id="captlc-survey-skip-btn" class="captlc-widget__survey-skip"><?php esc_html_e( 'Skip', 'captain-live-chat' ); ?></button>
						<button type="button" id="captlc-survey-submit-btn" class="captlc-widget__survey-submit" style="background:var(--captlcw-accent);"><?php esc_html_e( 'Submit', 'captain-live-chat' ); ?></button>
					</div>
					<div class="captlc-widget__survey-thanks" id="captlc-survey-thanks" hidden>
						<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
						<span id="captlc-survey-thanks-msg"><?php esc_html_e( 'Thank you for your feedback!', 'captain-live-chat' ); ?></span>
					</div>
				</div>

				<!-- Email Transcript Visitor Box (Pro) -->
				<div class="captlc-widget__transcript-box" id="captlc-widget-transcript-box" hidden>
					<button type="button" id="captlc-btn-email-transcript-toggle" class="captlc-widget__transcript-toggle">
						<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
						<span><?php esc_html_e( 'Email me this chat', 'captain-live-chat' ); ?></span>
					</button>
					<form id="captlc-transcript-form" class="captlc-widget__transcript-form" hidden>
						<input type="email" id="captlc-transcript-email" class="captlc-widget__input captlc-widget__transcript-input" placeholder="<?php esc_attr_e( 'Your email address', 'captain-live-chat' ); ?>" required />
						<div class="captlc-widget__transcript-buttons">
							<button type="submit" id="captlc-transcript-submit" class="captlc-widget__send-btn captlc-widget__transcript-submit-btn" style="background:var(--captlcw-accent);"><?php esc_html_e( 'Send', 'captain-live-chat' ); ?></button>
							<button type="button" id="captlc-transcript-cancel" class="captlc-widget__transcript-cancel-btn"><?php esc_html_e( 'Cancel', 'captain-live-chat' ); ?></button>
						</div>
						<p class="captlc-widget__transcript-feedback" id="captlc-transcript-feedback" hidden></p>
					</form>
				</div>

				<button type="button" id="captlc-btn-new-chat" class="captlc-widget__new-chat-btn" style="background:var(--captlcw-accent);color:#fff;" hidden>
					<?php esc_html_e( 'Start a new chat', 'captain-live-chat' ); ?>
				</button>

				<form id="captlc-reply-form" class="captlc-widget__reply-form">
					<button type="button" id="captlc-widget-emoji-btn" class="captlc-widget__action-btn" aria-label="<?php esc_attr_e( 'Emoji', 'captain-live-chat' ); ?>" title="<?php esc_attr_e( 'Emoji', 'captain-live-chat' ); ?>">
						😊
					</button>

					<button type="button" id="captlc-widget-attach-btn" class="captlc-widget__action-btn" aria-label="<?php esc_attr_e( 'Attach file', 'captain-live-chat' ); ?>" title="<?php esc_attr_e( 'Attach file', 'captain-live-chat' ); ?>">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="16" height="16">
							<path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/>
						</svg>
					</button>

					<input
						type="file"
						id="captlc-widget-attach-input"
						accept=".jpg,.jpeg,.png,.gif,.webp,.pdf"
						style="position:absolute;opacity:0;width:0;height:0;pointer-events:none;"
						aria-hidden="true"
					/>

					<input type="text" id="captlc-reply-input" class="captlc-widget__reply-input" aria-label="<?php esc_attr_e( 'Write your message', 'captain-live-chat' ); ?>" autocomplete="off" />
					<button type="submit" class="captlc-widget__reply-send" aria-label="<?php esc_attr_e( 'Send', 'captain-live-chat' ); ?>" style="background:var(--captlcw-accent);color:#fff;">
						<svg viewBox="0 0 20 20" fill="currentColor" width="14" height="14" style="transform:rotate(90deg);display:block;margin:auto;">
							<path d="M10.894 2.553a1 1 0 00-1.788 0l-7 14a1 1 0 001.169 1.409l5-1.429A1 1 0 009 15.571V11a1 1 0 112 0v4.571a1 1 0 00.725.962l5 1.428a1 1 0 001.17-1.408l-7-14z"/>
						</svg>
					</button>
				</form>
			</div>
		</div>

		<!-- SCREEN 4: FAQ -->
		<div class="captlc-widget__screen" id="captlc-screen-faq" style="display:none;">
			<div class="captlc-widget__header captlc-widget__header--faq" style="background:var(--captlcw-accent);padding:14px 18px;display:flex;align-items:center;justify-content:space-between;flex-shrink:0;">
				<h3 class="captlc-widget__header-title" id="captlc-faq-header-title" style="font-size:15px;font-weight:700;margin:0;color:#fff;"><?php echo esc_html( ! empty( $design['faq_title'] ) ? $design['faq_title'] : __( 'Help & FAQs', 'captain-live-chat' ) ); ?></h3>
				<div style="display:flex;align-items:center;gap:8px;">
					<span class="captlc-widget__faq-pill" id="captlc-faq-header-badge"><?php echo esc_html( ! empty( $design['faq_badge'] ) ? $design['faq_badge'] : __( 'Instant Help', 'captain-live-chat' ) ); ?></span>
					<button type="button" class="captlc-widget__panel-close" aria-label="<?php esc_attr_e( 'Close chat', 'captain-live-chat' ); ?>">✕</button>
				</div>
			</div>

			<div class="captlc-widget__faq-body">
				<div class="captlc-widget__faq-search-wrap">
					<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
					<input type="text" id="captlc-faq-search-input" class="captlc-widget__faq-search-input" placeholder="<?php esc_attr_e( 'Search help articles...', 'captain-live-chat' ); ?>" />
				</div>

				<div class="captlc-widget__faq-quick-replies" id="captlc-faq-quick-replies" style="display:none;">
					<span class="captlc-widget__faq-qr-label"><?php esc_html_e( 'QUICK REPLIES', 'captain-live-chat' ); ?></span>
					<div class="captlc-widget__faq-qr-chips" id="captlc-faq-qr-chips"></div>
				</div>

				<div class="captlc-widget__faq-list" id="captlc-faq-list"></div>
				<p class="captlc-widget__faq-empty" id="captlc-faq-empty" hidden><?php esc_html_e( 'No FAQs have been added yet.', 'captain-live-chat' ); ?></p>
			</div>
		</div>

		<!-- Unified Footer Tabs Menu (Shared across all screens) -->
		<div class="captlc-widget__footer-tabs" id="captlc-widget-footer-tabs">
			<button type="button" class="captlc-widget__footer-tab is-active" data-tab="home" id="captlc-tab-btn-home" aria-pressed="true" style="display:none;">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="18" height="18">
					<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>
				</svg>
				<span><?php esc_html_e( 'Home', 'captain-live-chat' ); ?></span>
			</button>
			<button type="button" class="captlc-widget__footer-tab is-active" data-tab="chat" id="captlc-tab-btn-chat" aria-pressed="true">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="18" height="18">
					<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
				</svg>
				<span><?php esc_html_e( 'Chat', 'captain-live-chat' ); ?></span>
			</button>
			<button type="button" class="captlc-widget__footer-tab" data-tab="news" id="captlc-tab-btn-news" style="display:none;">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="18" height="18">
					<path d="M19 4v16H7a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h12z"/><path d="M19 8H7"/><path d="M19 12H7"/><path d="M19 16H11"/>
				</svg>
				<span><?php esc_html_e( 'News', 'captain-live-chat' ); ?></span>
			</button>
			<button type="button" class="captlc-widget__footer-tab" data-tab="roadmap" id="captlc-tab-btn-roadmap" style="display:none;">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="18" height="18">
					<polygon points="1 6 1 22 8 18 16 22 23 18 23 2 16 6 8 2 1 6"/><line x1="8" y1="2" x2="8" y2="18"/><line x1="16" y1="6" x2="16" y2="22"/>
				</svg>
				<span><?php esc_html_e( 'Roadmap', 'captain-live-chat' ); ?></span>
			</button>
			<button type="button" class="captlc-widget__footer-tab" data-tab="faq" id="captlc-tab-btn-faq" aria-pressed="false">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="18" height="18">
					<circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/>
				</svg>
				<span><?php esc_html_e( 'FAQ', 'captain-live-chat' ); ?></span>
			</button>
		</div>

		<?php if ( ! empty( $show_branding ) ) : ?>
		<div class="captlc-widget__branding">
			<?php if ( ! empty( $branding_url ) ) : ?>
				<a href="<?php echo esc_url( $branding_url ); ?>" target="_blank" rel="noopener noreferrer" style="color:inherit;text-decoration:none;"><?php echo esc_html( $branding_text ); ?></a>
			<?php else : ?>
				<?php echo esc_html( $branding_text ); ?>
			<?php endif; ?>
		</div>
		<?php endif; ?>

	</div>
	<?php endif; // 'channels_only' !== $launcher_state ?>

	<?php do_action( 'captlc_launcher_after_render', isset( $launcher_state ) ? $launcher_state : 'widget_only', isset( $cb_settings ) ? $cb_settings : array() ); ?>
</div>
