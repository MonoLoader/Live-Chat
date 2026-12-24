<?php
/**
 * Chat Tags, Internal Notes and Agent Schedule - combined feature class.
 *
 * @package captain-live-chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CAPTLC_Features
 *
 * Handles: chat tags, internal notes per thread, agent availability schedule.
 */
class CAPTLC_Features {

	const SCHEDULE_OPTION = 'captlc_agent_schedule';

	/**
	 * Registers AJAX hooks.
	 *
	 * @return void
	 */
	public function __construct() {
		// Tags.
		add_action( 'wp_ajax_captlc_get_tags', array( $this, 'get_tags' ) );
		add_action( 'wp_ajax_captlc_save_tags', array( $this, 'save_tags' ) );

		// Internal notes.
		add_action( 'wp_ajax_captlc_get_notes', array( $this, 'get_notes' ) );
		add_action( 'wp_ajax_captlc_add_note', array( $this, 'add_note' ) );
		add_action( 'wp_ajax_captlc_delete_note', array( $this, 'delete_note' ) );

		// Activity & Tracking audit trail.

		// In-app notifications (ticket reassignment, @mentions).
		add_action( 'wp_ajax_captlc_get_notifications', array( $this, 'get_notifications' ) );
		add_action( 'wp_ajax_captlc_mark_notification_read', array( $this, 'mark_notification_read' ) );
		add_action( 'wp_ajax_captlc_mark_all_notifications_read', array( $this, 'mark_all_notifications_read' ) );

		// Agent schedule.
		add_action( 'wp_ajax_captlc_get_schedule', array( $this, 'get_schedule' ) );
		add_action( 'wp_ajax_captlc_save_schedule', array( $this, 'save_schedule' ) );

		// Register the custom cron interval as early as possible, but the
		// filter itself is harmless before init - it's *scheduling* an event
		// (wp_schedule_event) that must wait until init, since that call
		// fires the 'cron_schedules' filter and can trigger other plugins'
		// (e.g. WooCommerce) translation-loading code too early.
		// phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- registers our own 5-minute schedule below; the interval itself is validated in add_cron_interval(), this filter registration is not the interval definition.
		add_filter( 'cron_schedules', array( $this, 'add_cron_interval' ) );

		add_action( 'captlc_schedule_tick', array( $this, 'apply_schedule' ) );
		add_action( 'captlc_retention_purge', array( $this, 'purge_expired_chats' ) );
		add_action( 'init', array( $this, 'maybe_schedule_cron' ) );
	}

	/**
	 * Schedules the recurring cron event, if not already scheduled.
	 * Must run on 'init' or later - scheduling triggers the 'cron_schedules'
	 * filter, which other plugins (e.g. WooCommerce) hook into with code
	 * that isn't safe to run before 'init'.
	 *
	 * @return void
	 */
	public function maybe_schedule_cron() {
		if ( ! wp_next_scheduled( 'captlc_schedule_tick' ) ) {
			wp_schedule_event( time(), 'captlc_5min', 'captlc_schedule_tick' );
		}

		if ( ! wp_next_scheduled( 'captlc_retention_purge' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'captlc_retention_purge' );
		}
	}

	/**
	 * Data retention: permanently erases CLOSED conversations that have not
	 * been touched for the configured number of days (Settings > Data
	 * retention). Off by default (0 = keep forever). Works through a limited
	 * batch per run so a first run on a large site cannot time out; the
	 * rest follows on the next daily run.
	 *
	 * @return void
	 */
	public function purge_expired_chats() {
		$settings = CAPTLC_Settings::get_settings();
		$days     = isset( $settings['retention_days'] ) ? (int) $settings['retention_days'] : 0;

		if ( $days < 1 ) {
			return;
		}

		$cutoff = wp_date( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );

		foreach ( CAPTLC_DB::get_expired_thread_ids( $cutoff, 200 ) as $thread_id ) {
			CAPTLC_DB::hard_delete_thread( $thread_id );
		}
	}

	/**
	 * Adds a 5-minute cron interval.
	 *
	 * @param array $schedules Existing schedules.
	 * @return array
	 */
	public function add_cron_interval( $schedules ) {
		// phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- agent schedule (online/offline) needs to refresh more often than the default minimum; 5 minutes is intentional here.
		$schedules['captlc_5min'] = array(
			'interval' => 300,
			'display'  => __( 'Every 5 minutes', 'captain-live-chat' ),
		);
		return $schedules;
	}

	// ── Tags ─────────────────────────────────────────────────────────────

	/**
	 * Returns tags for a thread.
	 *
	 * @return void
	 */
	public function get_tags() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );
		$this->require_agent();

		$thread_id = isset( $_POST['thread_id'] ) ? absint( $_POST['thread_id'] ) : 0;

		$all_tags    = (array) get_option( 'captlc_tags', array() );
		$thread_tags = (array) get_option( 'captlc_thread_tags_' . $thread_id, array() );

		wp_send_json_success(
			array(
				'all_tags'    => $all_tags,
				'thread_tags' => $thread_tags,
			)
		);
	}

	/**
	 * Saves tags for a thread (and adds any new global tags).
	 *
	 * @return void
	 */
	public function save_tags() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );
		$this->require_action( 'manage_tags_notes' );

		$thread_id = isset( $_POST['thread_id'] ) ? absint( $_POST['thread_id'] ) : 0;
		$raw_tags  = isset( $_POST['tags'] ) ? sanitize_text_field( wp_unslash( $_POST['tags'] ) ) : '';

		if ( ! $thread_id || ! CAPTLC_DB::get_thread( $thread_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Chat thread not found.', 'captain-live-chat' ) ), 404 );
		}

		$tags = array_filter( array_map( 'sanitize_text_field', explode( ',', $raw_tags ) ) );
		$tags = array_values( array_unique( $tags ) );

		// Save tags on thread.
		// Per-conversation options are only read on demand, never autoloaded.
		update_option( 'captlc_thread_tags_' . $thread_id, $tags, false );

		// Merge into global tag library.
		$all_tags = (array) get_option( 'captlc_tags', array() );
		$all_tags = array_values( array_unique( array_merge( $all_tags, $tags ) ) );
		update_option( 'captlc_tags', $all_tags );

		wp_send_json_success( array( 'tags' => $tags ) );
	}

	// ── Internal Notes ────────────────────────────────────────────────────

	/**
	 * Returns internal notes for a thread.
	 *
	 * @return void
	 */
	public function get_notes() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );
		$this->require_agent();

		$thread_id = isset( $_POST['thread_id'] ) ? absint( $_POST['thread_id'] ) : 0;
		$notes     = (array) get_option( 'captlc_notes_' . $thread_id, array() );

		wp_send_json_success( array( 'notes' => $notes ) );
	}

	/**
	 * Adds an internal note to a thread.
	 *
	 * @return void
	 */
	public function add_note() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );
		$this->require_action( 'manage_tags_notes' );

		$thread_id = isset( $_POST['thread_id'] ) ? absint( $_POST['thread_id'] ) : 0;
		$text      = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';

		if ( ! $thread_id || ! $text ) {
			wp_send_json_error( array( 'message' => __( 'Missing thread or note text.', 'captain-live-chat' ) ) );
		}

		if ( ! CAPTLC_DB::get_thread( $thread_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Chat thread not found.', 'captain-live-chat' ) ), 404 );
		}

		$user  = wp_get_current_user();
		$notes = (array) get_option( 'captlc_notes_' . $thread_id, array() );

		$note = array(
			'id'         => uniqid( 'note_', true ),
			'text'       => $text,
			'agent_name' => $user->display_name,
			'created_at' => current_time( 'mysql' ),
		);

		$notes[] = $note;
		update_option( 'captlc_notes_' . $thread_id, $notes, false );

		$this->notify_mentions( $text, $thread_id, $user );

		wp_send_json_success( array( 'note' => $note ) );
	}

	/**
	 * Scans a note's text for @handle mentions, and for every one that
	 * matches a real agent (excluding the note's own author), creates an
	 * in-app notification and - if the Email Service master switch is
	 * on - emails them too.
	 *
	 * A mention matches an agent's WordPress username (user_login) or
	 * nicename, case-insensitively - e.g. "@alex" matches the user whose
	 * login is "alex".
	 *
	 * @param string  $text      Raw note text.
	 * @param int     $thread_id Thread the note was added to.
	 * @param WP_User $author    The agent who wrote the note.
	 * @return void
	 */
	private function notify_mentions( $text, $thread_id, $author ) {
		if ( ! preg_match_all( '/@([A-Za-z0-9._-]+)/', $text, $matches ) ) {
			return;
		}

		$handles = array_unique( array_map( 'strtolower', $matches[1] ) );
		if ( empty( $handles ) ) {
			return;
		}

		$thread        = class_exists( 'CAPTLC_DB' ) ? CAPTLC_DB::get_thread( $thread_id ) : null;
		$visitor_label = $thread && $thread->visitor_name ? $thread->visitor_name : __( 'a visitor', 'captain-live-chat' );
		$settings      = class_exists( 'CAPTLC_Settings' ) ? CAPTLC_Settings::get_settings() : array();
		$email_enabled = ! empty( $settings['email_service_enabled'] );

		$notified = array();

		foreach ( get_users( array( 'fields' => array( 'ID', 'user_login', 'user_nicename' ) ) ) as $candidate ) {
			if ( (int) $candidate->ID === (int) $author->ID ) {
				continue; // Never notify yourself for your own mention.
			}
			if ( ! in_array( strtolower( $candidate->user_login ), $handles, true )
				&& ! in_array( strtolower( $candidate->user_nicename ), $handles, true ) ) {
				continue;
			}
			if ( ! CAPTLC_Roles::can_reply( $candidate->ID ) || in_array( $candidate->ID, $notified, true ) ) {
				continue;
			}

			$notified[] = $candidate->ID;

			CAPTLC_DB::create_notification(
				$candidate->ID,
				'mention',
				$thread_id,
				$author->ID,
				$author->display_name,
				sprintf(
					/* translators: 1: author's name, 2: visitor name */
					__( '%1$s mentioned you in a note on the conversation with %2$s', 'captain-live-chat' ),
					$author->display_name,
					$visitor_label
				)
			);

			if ( $email_enabled ) {
				$recipient = get_userdata( $candidate->ID );
				if ( $recipient && $recipient->user_email ) {
					wp_mail(
						$recipient->user_email,
						sprintf(
							/* translators: %s: author's name */
							__( '[Captain Live Chat] %s mentioned you in a note', 'captain-live-chat' ),
							$author->display_name
						),
						sprintf(
							/* translators: 1: author's name, 2: visitor name, 3: note text */
							__( "%1\$s mentioned you in an internal note on the conversation with %2\$s:\n\n\"%3\$s\"", 'captain-live-chat' ),
							$author->display_name,
							$visitor_label,
							$text
						)
					);
				}
			}
		}
	}

	/**
	 * Deletes an internal note by ID.
	 *
	 * @return void
	 */
	public function delete_note() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );
		$this->require_action( 'manage_tags_notes' );

		$thread_id = isset( $_POST['thread_id'] ) ? absint( $_POST['thread_id'] ) : 0;
		$note_id   = isset( $_POST['note_id'] ) ? sanitize_text_field( wp_unslash( $_POST['note_id'] ) ) : '';

		if ( ! $thread_id || '' === $note_id ) {
			wp_send_json_error( array( 'message' => __( 'Missing thread or note.', 'captain-live-chat' ) ) );
		}

		$notes = (array) get_option( 'captlc_notes_' . $thread_id, array() );
		$notes = array_values( array_filter( $notes, fn( $n ) => ! isset( $n['id'] ) || $n['id'] !== $note_id ) );

		update_option( 'captlc_notes_' . $thread_id, $notes, false );

		wp_send_json_success();
	}

	// ── Activity & Tracking ──────────────────────────────────────────────

	/**
	 * Fetches the current user's notifications (ticket reassignments,
	 *
	 * @mentions) for the Inbox notification bell.
	 *
	 * @return void
	 */
	public function get_notifications() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );
		$this->require_agent();

		$user_id = get_current_user_id();
		$rows    = CAPTLC_DB::get_notifications( $user_id, 30 );

		$notifications = array_map(
			function ( $row ) {
				return array(
					'id'         => (int) $row->id,
					'type'       => $row->type,
					'thread_id'  => (int) $row->thread_id,
					'actor_name' => $row->actor_name,
					'message'    => $row->message,
					'is_read'    => (bool) $row->is_read,
					'created_at' => $row->created_at,
				);
			},
			$rows
		);

		wp_send_json_success(
			array(
				'notifications' => $notifications,
				'unread_count'  => CAPTLC_DB::count_unread_notifications( $user_id ),
			)
		);
	}

	/**
	 * Marks one notification read.
	 *
	 * @return void
	 */
	public function mark_notification_read() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );
		$this->require_agent();

		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( ! $id ) {
			wp_send_json_error( array( 'message' => __( 'Missing notification ID.', 'captain-live-chat' ) ) );
		}

		CAPTLC_DB::mark_notification_read( $id, get_current_user_id() );

		wp_send_json_success();
	}

	/**
	 * Marks every one of the current user's notifications read.
	 *
	 * @return void
	 */
	public function mark_all_notifications_read() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );
		$this->require_agent();

		CAPTLC_DB::mark_all_notifications_read( get_current_user_id() );

		wp_send_json_success();
	}

	// ── Agent Schedule ────────────────────────────────────────────────────

	/**
	 * Returns current schedule.
	 *
	 * @return void
	 */
	public function get_schedule() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		wp_send_json_success( array( 'schedule' => self::get_saved_schedule() ) );
	}

	/**
	 * Saves agent availability schedule.
	 *
	 * @return void
	 */
	public function save_schedule() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, every field is sanitized one by one below.
		$raw  = isset( $_POST['schedule'] ) ? wp_unslash( $_POST['schedule'] ) : '{}';
		$data = is_string( $raw ) ? json_decode( $raw, true ) : null;

		if ( ! is_array( $data ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid data.', 'captain-live-chat' ) ) );
		}

		$days_of_week = array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' );
		$saved        = array(
			'enabled'  => ! empty( $data['enabled'] ),
			'timezone' => ( isset( $data['timezone'] ) && in_array( $data['timezone'], timezone_identifiers_list(), true ) ) ? $data['timezone'] : wp_timezone_string(),
			'days'     => array(),
		);

		foreach ( $days_of_week as $day ) {
			$day_data              = isset( $data['days'][ $day ] ) ? $data['days'][ $day ] : array();
			$saved['days'][ $day ] = array(
				'active' => ! empty( $day_data['active'] ),
				'from'   => self::clean_time( isset( $day_data['from'] ) ? $day_data['from'] : '', '09:00' ),
				'to'     => self::clean_time( isset( $day_data['to'] ) ? $day_data['to'] : '', '18:00' ),
			);
		}

		update_option( self::SCHEDULE_OPTION, $saved );
		$this->apply_schedule();

		wp_send_json_success( array( 'schedule' => $saved ) );
	}

	/**
	 * Returns saved schedule (or default Mon–Fri 9–18).
	 *
	 * @return array
	 */
	public static function get_saved_schedule() {
		$defaults = array(
			'enabled'  => false,
			'timezone' => wp_timezone_string(),
			'days'     => array(
				'monday'    => array(
					'active' => true,
					'from'   => '09:00',
					'to'     => '18:00',
				),
				'tuesday'   => array(
					'active' => true,
					'from'   => '09:00',
					'to'     => '18:00',
				),
				'wednesday' => array(
					'active' => true,
					'from'   => '09:00',
					'to'     => '18:00',
				),
				'thursday'  => array(
					'active' => true,
					'from'   => '09:00',
					'to'     => '18:00',
				),
				'friday'    => array(
					'active' => true,
					'from'   => '09:00',
					'to'     => '18:00',
				),
				'saturday'  => array(
					'active' => false,
					'from'   => '09:00',
					'to'     => '18:00',
				),
				'sunday'    => array(
					'active' => false,
					'from'   => '09:00',
					'to'     => '18:00',
				),
			),
		);

		return wp_parse_args( (array) get_option( self::SCHEDULE_OPTION, array() ), $defaults );
	}

	/**
	 * Returns a valid H:i time, or the fallback.
	 *
	 * @param mixed  $value    Raw value.
	 * @param string $fallback Default time.
	 * @return string
	 */
	private static function clean_time( $value, $fallback ) {
		$value = sanitize_text_field( (string) $value );

		return preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $value ) ? $value : $fallback;
	}

	/**
	 * Whether "now" falls inside the saved weekly schedule.
	 * Supports overnight shifts (for example 22:00 to 06:00): the part after
	 * midnight belongs to the previous day's entry.
	 *
	 * @return bool|null Null when the schedule feature is switched off.
	 */
	public static function is_within_schedule() {
		$schedule = self::get_saved_schedule();

		if ( empty( $schedule['enabled'] ) ) {
			return null;
		}

		try {
			$tz  = new DateTimeZone( $schedule['timezone'] ? $schedule['timezone'] : wp_timezone_string() );
			$now = new DateTime( 'now', $tz );
		} catch ( Exception $e ) {
			$now = new DateTime( 'now', wp_timezone() );
		}

		$time_now  = $now->format( 'H:i' );
		$today     = strtolower( $now->format( 'l' ) );
		$yesterday = strtolower( ( clone $now )->modify( '-1 day' )->format( 'l' ) );

		$today_cfg = isset( $schedule['days'][ $today ] ) ? $schedule['days'][ $today ] : array( 'active' => false );
		$yday_cfg  = isset( $schedule['days'][ $yesterday ] ) ? $schedule['days'][ $yesterday ] : array( 'active' => false );

		if ( ! empty( $today_cfg['active'] ) && isset( $today_cfg['from'], $today_cfg['to'] ) ) {
			if ( $today_cfg['from'] <= $today_cfg['to'] ) {
				if ( $time_now >= $today_cfg['from'] && $time_now <= $today_cfg['to'] ) {
					return true;
				}
			} elseif ( $time_now >= $today_cfg['from'] ) { // Overnight shift, evening part.
				return true;
			}
		}

		// Overnight shift that started yesterday and runs past midnight.
		if ( ! empty( $yday_cfg['active'] ) && isset( $yday_cfg['from'], $yday_cfg['to'] )
			&& $yday_cfg['from'] > $yday_cfg['to'] && $time_now <= $yday_cfg['to'] ) {
			return true;
		}

		return false;
	}

	/**
	 * Applies the schedule: sets every agent who chose "Custom availability"
	 * online or offline. Only agents (members of the allowed roles and the
	 * specifically allowed users) are loaded, not the whole user table.
	 *
	 * @return void
	 */
	public function apply_schedule() {
		$is_online = self::is_within_schedule();

		if ( null === $is_online ) {
			return;
		}

		// Only agents who opted into the shared schedule ("Custom availability" in
		// their profile) are affected - agents forced to Always/Never/manual status
		// must not be overridden by this cron.
		foreach ( CAPTLC_Roles::get_agent_users() as $user ) {
			$profile = CAPTLC_DB::get_agent_profile( $user->ID );
			if ( 'custom' === $profile['availability_mode'] ) {
				CAPTLC_DB::set_agent_status( $user->ID, $is_online );
			}
		}
	}

	/**
	 * Permission guard for agent-only endpoints.
	 *
	 * @return void
	 */
	private function require_agent() {
		if ( ! is_user_logged_in() || ! CAPTLC_Roles::can_reply( get_current_user_id() ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'captain-live-chat' ) ), 403 );
		}
	}

	/**
	 * Gates one specific action-level permission on top of the base agent
	 * check above. See CAPTLC_Roles::get_optional_actions().
	 *
	 * @param string $action Slug from CAPTLC_Roles::get_optional_actions().
	 * @return void
	 */
	private function require_action( $action ) {
		if ( ! is_user_logged_in() || ! CAPTLC_Roles::user_can( get_current_user_id(), $action ) ) {
			$actions = CAPTLC_Roles::get_optional_actions();
			$label   = isset( $actions[ $action ] ) ? $actions[ $action ] : $action;
			wp_send_json_error(
				array(
					'message' => sprintf(
						/* translators: %s: name of the permission, e.g. "Assign conversations to other agents" */
						__( 'You don’t have permission to: %s. Ask an admin to grant it from Profile → Team Access.', 'captain-live-chat' ),
						$label
					),
				),
				403
			);
		}
	}
}
