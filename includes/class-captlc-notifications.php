<?php
/**
 * Handles outbound notifications (currently: email) for new visitor messages,
 * unanswered-message reminders, and conversation-closed confirmations.
 * Browser notification + sound are handled client-side in JS using the
 * settings values this class' sibling (CAPTLC_Settings) exposes.
 *
 * @package captain-live-chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CAPTLC_Notifications
 */
class CAPTLC_Notifications {

	/**
	 * How long to wait before sending another email for the same thread, in seconds.
	 * Prevents inbox flooding when a visitor sends several messages quickly.
	 *
	 * @var int
	 */
	const EMAIL_RATE_LIMIT = 300;

	/**
	 * Hooks the unanswered-message reminder check onto the plugin's existing
	 * 5-minute cron tick (registered by CAPTLC_Features), so no extra cron
	 * event needs to be scheduled.
	 */
	public function __construct() {
		add_action( 'captlc_schedule_tick', array( __CLASS__, 'maybe_send_reminders' ) );
	}

	/**
	 * Sends an email to all allowed agents if email notifications are enabled
	 * and this thread hasn't already triggered one recently.
	 *
	 * @param int    $thread_id    Thread ID.
	 * @param string $visitor_name Visitor's display name.
	 * @param string $message      Message text.
	 * @return void
	 */
	public static function maybe_notify_new_message( $thread_id, $visitor_name, $message ) {
		// Telegram, Slack, Discord and the generic webhook each have their own
		// on/off switch and rate limits, and are not affected by the Email
		// Service master toggle.
		CAPTLC_Telegram::maybe_notify_new_message( $thread_id, $visitor_name, $message );
		CAPTLC_Webhooks::maybe_notify_new_message( $thread_id, $visitor_name, $message );

		$settings = CAPTLC_Settings::get_settings();

		if ( empty( $settings['email_service_enabled'] ) || empty( $settings['email_notif'] ) ) {
			return;
		}

		$rate_limit_key = 'captlc_email_sent_' . $thread_id;

		if ( get_transient( $rate_limit_key ) ) {
			return;
		}

		// Site-wide ceiling: even if a bot opens many new conversations, the
		// agents' inboxes (and the host's mail reputation) are not flooded.
		// Later messages are still in the dashboard; the reminder email
		// covers anything left unanswered.
		$window_key = 'captlc_email_window';
		$sent_count = (int) get_transient( $window_key );
		$max_emails = (int) apply_filters( 'captlc_max_notification_emails_per_window', 10 );

		if ( $max_emails > 0 && $sent_count >= $max_emails ) {
			return;
		}

		$recipients = self::get_agent_emails();

		if ( empty( $recipients ) ) {
			return;
		}

		$rendered = self::render_email_template(
			'new_message',
			array(
				'visitor_name'  => $visitor_name ? $visitor_name : __( 'a visitor', 'captain-live-chat' ),
				'message'       => $message,
				'dashboard_url' => admin_url( 'admin.php?page=captain-live-chat' ),
				'site_name'     => get_bloginfo( 'name' ),
			)
		);

		$sent = wp_mail( $recipients, $rendered['subject'], $rendered['body'] );

		if ( $sent ) {
			set_transient( $window_key, $sent_count + 1, 10 * MINUTE_IN_SECONDS );
			set_transient( $rate_limit_key, 1, self::EMAIL_RATE_LIMIT );
		}
	}

	/**
	 * Emails the visitor letting them know their conversation was closed,
	 * if email is enabled overall and this notification is turned on.
	 * Silently does nothing if the visitor never gave an email address.
	 *
	 * @param object $thread     Row from CAPTLC_DB::get_thread().
	 * @param string $agent_name Display name of the agent who closed it.
	 * @return void
	 */
	public static function maybe_notify_thread_closed( $thread, $agent_name ) {
		$settings = CAPTLC_Settings::get_settings();

		if ( empty( $settings['email_service_enabled'] ) || empty( $settings['closed_ticket_email_enabled'] ) ) {
			return;
		}

		if ( empty( $thread->visitor_email ) || ! is_email( $thread->visitor_email ) ) {
			return;
		}

		// The visitor's email is self-declared and never verified, so this message
		// could be aimed at a third party. Limit the abuse surface: at most one
		// "closed" email per address per day, and no free-text from the visitor
		// beyond a short plain name (no URLs, tags or line breaks).
		$throttle_key = 'captlc_closed_mail_' . md5( strtolower( $thread->visitor_email ) );
		if ( get_transient( $throttle_key ) ) {
			return;
		}

		$safe_name = wp_strip_all_tags( (string) $thread->visitor_name );
		$safe_name = preg_replace( '~(https?://|www\.)\S+~i', '', $safe_name );
		$safe_name = trim( preg_replace( '/[\r\n\t]+/', ' ', $safe_name ) );
		$safe_name = function_exists( 'mb_substr' ) ? mb_substr( $safe_name, 0, 40 ) : substr( $safe_name, 0, 40 );

		$visitor_label = '' !== $safe_name ? $safe_name : __( 'there', 'captain-live-chat' );

		$rendered = self::render_email_template(
			'closed',
			array(
				'visitor_name' => $visitor_label,
				'agent_name'   => $agent_name ? $agent_name : __( 'our team', 'captain-live-chat' ),
				'site_name'    => get_bloginfo( 'name' ),
			)
		);

		if ( wp_mail( $thread->visitor_email, $rendered['subject'], $rendered['body'] ) ) {
			set_transient( $throttle_key, 1, DAY_IN_SECONDS );
		}
	}

	/**
	 * Checks for threads whose last visitor message has gone unreplied for
	 * longer than the configured delay, and emails agents a reminder with
	 * the pending message(s) so they can follow up. Runs on the plugin's
	 * 5-minute cron tick.
	 *
	 * @return void
	 */
	public static function maybe_send_reminders() {
		$settings = CAPTLC_Settings::get_settings();

		if ( empty( $settings['email_service_enabled'] ) || empty( $settings['reminder_email_enabled'] ) ) {
			return;
		}

		$delay_hours = ! empty( $settings['reminder_delay_hours'] ) ? max( 1, min( 72, (int) $settings['reminder_delay_hours'] ) ) : 4;
		// Message timestamps are stored in the SITE's timezone, so the cutoff must be too.
		$cutoff = wp_date( 'Y-m-d H:i:s', time() - ( $delay_hours * HOUR_IN_SECONDS ) );

		$threads = CAPTLC_DB::get_threads_needing_reminder( $cutoff );

		if ( empty( $threads ) ) {
			return;
		}

		$recipients = self::get_agent_emails();

		if ( empty( $recipients ) ) {
			return;
		}

		foreach ( $threads as $thread ) {
			self::send_reminder_email( $thread, $recipients );
			CAPTLC_DB::mark_reminder_sent( $thread->thread_id );
		}
	}

	/**
	 * Builds and sends a single reminder email for one thread's pending
	 * (unreplied) visitor messages.
	 *
	 * @param object $thread     Row from CAPTLC_DB::get_threads_needing_reminder().
	 * @param array  $recipients Agent email addresses.
	 * @return void
	 */
	private static function send_reminder_email( $thread, $recipients ) {
		$messages = CAPTLC_DB::get_unreplied_visitor_messages( $thread->thread_id );

		if ( empty( $messages ) ) {
			return;
		}

		$visitor_label = $thread->visitor_name ? $thread->visitor_name : __( 'A visitor', 'captain-live-chat' );

		$transcript = '';
		foreach ( $messages as $message ) {
			$transcript .= sprintf(
				"[%s] %s\n",
				mysql2date( 'M j, g:i a', $message->created_at ),
				$message->message
			);
		}

		$rendered = self::render_email_template(
			'reminder',
			array(
				'visitor_name'  => $visitor_label,
				'transcript'    => trim( $transcript ),
				'dashboard_url' => admin_url( 'admin.php?page=captain-live-chat&thread=' . $thread->thread_id ),
				'site_name'     => get_bloginfo( 'name' ),
			)
		);

		wp_mail( $recipients, $rendered['subject'], $rendered['body'] );
	}

	/**
	 * Collects unique email addresses for every user allowed to act as an agent.
	 * Falls back to the site admin email if no agents are configured yet.
	 *
	 * @return array<int,string>
	 */
	private static function get_agent_emails() {
		$cached = get_transient( 'captlc_agent_emails' );

		if ( is_array( $cached ) && ! empty( $cached ) ) {
			return $cached;
		}

		$emails = array();

		foreach ( CAPTLC_Roles::get_agent_users() as $user ) {
			$emails[] = $user->user_email;
		}

		$emails = array_values( array_unique( array_filter( $emails ) ) );

		if ( empty( $emails ) ) {
			$emails[] = get_option( 'admin_email' );
		}

		set_transient( 'captlc_agent_emails', $emails, 5 * MINUTE_IN_SECONDS );

		return $emails;
	}

	/**
	 * Default subject and body definitions for outbound notification emails.
	 *
	 * @return array<string,array{subject:string,body:string}>
	 */
	public static function get_default_templates() {
		return array(
			'new_message' => array(
				'subject' => __( 'New live chat message from {visitor_name}', 'captain-live-chat' ),
				'body'    => __( "{visitor_name} says:\n\n{message}\n\nReply from your dashboard: {dashboard_url}", 'captain-live-chat' ),
			),
			'reminder'    => array(
				'subject' => __( 'Reminder: {visitor_name} is still waiting for a reply', 'captain-live-chat' ),
				'body'    => __( "{visitor_name} has been waiting for a reply:\n\n{transcript}\nReply from your dashboard: {dashboard_url}", 'captain-live-chat' ),
			),
			'closed'      => array(
				'subject' => __( 'Your conversation has been closed', 'captain-live-chat' ),
				'body'    => __( "Hi {visitor_name},\n\nYour conversation with our support team has been closed by {agent_name}.\n\nIf you need anything else, just reply to start a new conversation - we're happy to help.", 'captain-live-chat' ),
			),
		);
	}

	/**
	 * Compiles an email subject and body by filling template tags with actual values.
	 * Falls back to built-in defaults if no custom template has been configured.
	 *
	 * @param string               $template_key 'new_message' | 'reminder' | 'closed'
	 * @param array<string,string> $vars         Replacement map: key => value.
	 * @return array{subject:string,body:string}
	 */
	public static function render_email_template( $template_key, $vars = array() ) {
		$defaults = self::get_default_templates();
		$default  = isset( $defaults[ $template_key ] ) ? $defaults[ $template_key ] : array( 'subject' => '', 'body' => '' );

		$settings = CAPTLC_Settings::get_settings();
		$custom   = isset( $settings['email_templates'][ $template_key ] ) ? $settings['email_templates'][ $template_key ] : array();

		$subject = ( ! empty( $custom['subject'] ) && '' !== trim( (string) $custom['subject'] ) )
			? (string) $custom['subject']
			: $default['subject'];

		$body = ( ! empty( $custom['body'] ) && '' !== trim( (string) $custom['body'] ) )
			? (string) $custom['body']
			: $default['body'];

		$pairs = array();
		foreach ( $vars as $k => $v ) {
			$pairs[ '{' . $k . '}' ] = (string) $v;
		}

		$subject = strtr( $subject, $pairs );
		$body    = strtr( $body, $pairs );

		return array(
			'subject' => $subject,
			'body'    => $body,
		);
	}
}
