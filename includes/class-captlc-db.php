<?php
/**
 * Database access layer - all custom table queries live here.
 *
 * @package captain-live-chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CAPTLC_DB
 */
class CAPTLC_DB {

	/**
	 * Returns the threads table name.
	 *
	 * @return string
	 */
	public static function threads_table() {
		global $wpdb;
		return $wpdb->prefix . 'captlc_threads';
	}

	/**
	 * Returns the messages table name.
	 *
	 * @return string
	 */
	public static function messages_table() {
		global $wpdb;
		return $wpdb->prefix . 'captlc_messages';
	}

	/**
	 * Returns the agents table name.
	 *
	 * @return string
	 */
	public static function agents_table() {
		global $wpdb;
		return $wpdb->prefix . 'captlc_agents';
	}

	/**
	 * Returns the activity log table name.
	 *
	 * @return string
	 */
	public static function activity_table() {
		global $wpdb;
		return $wpdb->prefix . 'captlc_activity_log';
	}

	/**
	 * Returns the in-app notifications table name.
	 *
	 * @return string
	 */
	public static function notifications_table() {
		global $wpdb;
		return $wpdb->prefix . 'captlc_notifications';
	}

	/**
	 * Records one audit-trail event for a thread (session start, assignment
	 * change, resolve, reopen, …). Powers the Inbox "Activity & Tracking" tab.
	 *
	 * @param int      $thread_id  Thread ID.
	 * @param string   $event_type One of: session_start, assigned, reassigned, resolved, reopened.
	 * @param string   $actor_type One of: visitor, agent, system.
	 * @param int|null $actor_id   WP user ID of the agent who triggered this, if any.
	 * @param string   $actor_name Display name to show, cached at event time (survives the user being renamed/deleted later).
	 * @param string   $from_value Previous value (e.g. previous agent's name, previous status). Empty string if not applicable.
	 * @param string   $to_value   New value (e.g. new agent's name, new status). Empty string if not applicable.
	 * @param array    $meta       Extra structured detail (e.g. first message text, browser/device). JSON-encoded.
	 * @return int Inserted row ID.
	 */
	public static function log_activity( $thread_id, $event_type, $actor_type, $actor_id, $actor_name, $from_value = '', $to_value = '', $meta = array() ) {
		global $wpdb;

		$wpdb->insert(
			self::activity_table(),
			array(
				'thread_id'  => $thread_id,
				'event_type' => $event_type,
				'actor_type' => $actor_type,
				'actor_id'   => $actor_id ? $actor_id : null,
				'actor_name' => $actor_name,
				'from_value' => $from_value,
				'to_value'   => $to_value,
				'meta'       => ! empty( $meta ) ? wp_json_encode( $meta ) : null,
				'created_at' => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s' )
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * Fetches a thread's full activity log, oldest first (the frontend
	 * renders it newest-first itself).
	 *
	 * @param int $thread_id Thread ID.
	 * @return array
	 */
	public static function get_activity_log( $thread_id ) {
		global $wpdb;

		$table = self::activity_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix, not user input; the bound value is still parameterised.
		return $wpdb->get_results(
			// Newest first - matches how the Inbox "Activity & Tracking" feed
			// has always displayed events (most recent event at the top).
			$wpdb->prepare( "SELECT * FROM {$table} WHERE thread_id = %d ORDER BY created_at DESC, id DESC", $thread_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
	}

	/**
	 * Fetches the most recent activity-log event of a given type for a
	 * thread (e.g. the last 'resolved' event, to show "closed by X at Y").
	 *
	 * @param int    $thread_id  Thread ID.
	 * @param string $event_type Event type, e.g. 'resolved'.
	 * @return object|null
	 */
	public static function get_latest_activity_event( $thread_id, $event_type ) {
		global $wpdb;

		$table = self::activity_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix, not user input; bound values are still parameterised.
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE thread_id = %d AND event_type = %s ORDER BY created_at DESC, id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$thread_id,
				$event_type
			)
		);
	}

	// ── In-App Notifications ────────────────────────────────────────────

	/**
	 * Creates an in-app notification for one user (ticket reassignment,
	 * an @mention in Team Notes, ...). Powers the Inbox notification bell.
	 *
	 * @param int    $user_id    Recipient WP user ID.
	 * @param string $type       'assignment' | 'mention'.
	 * @param int    $thread_id  Related thread ID.
	 * @param int    $actor_id   Who triggered it (0/null for system).
	 * @param string $actor_name Display name of the actor, for the message text.
	 * @param string $message    Pre-built human-readable message.
	 * @return int Inserted notification ID.
	 */
	public static function create_notification( $user_id, $type, $thread_id, $actor_id, $actor_name, $message ) {
		global $wpdb;

		$wpdb->insert(
			self::notifications_table(),
			array(
				'user_id'    => $user_id,
				'type'       => $type,
				'thread_id'  => $thread_id,
				'actor_id'   => $actor_id ? $actor_id : null,
				'actor_name' => $actor_name,
				'message'    => $message,
				'is_read'    => 0,
				'created_at' => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%d', '%d', '%s', '%s', '%d', '%s' )
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * Fetches one user's most recent notifications, newest first.
	 *
	 * @param int $user_id User ID.
	 * @param int $limit   Max rows.
	 * @return array
	 */
	public static function get_notifications( $user_id, $limit = 30 ) {
		global $wpdb;
		$table = self::notifications_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix, not user input; bound values are still parameterised.
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d ORDER BY created_at DESC, id DESC LIMIT %d", $user_id, $limit ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
	}

	/**
	 * Counts one user's unread notifications.
	 *
	 * @param int $user_id User ID.
	 * @return int
	 */
	public static function count_unread_notifications( $user_id ) {
		global $wpdb;
		$table = self::notifications_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix, not user input; bound value is still parameterised.
		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE user_id = %d AND is_read = 0", $user_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
	}

	/**
	 * Marks one notification read (only if it belongs to that user).
	 *
	 * @param int $notification_id Notification ID.
	 * @param int $user_id         Owning user ID (ownership check).
	 * @return void
	 */
	public static function mark_notification_read( $notification_id, $user_id ) {
		global $wpdb;
		$wpdb->update(
			self::notifications_table(),
			array( 'is_read' => 1 ),
			array(
				'id'      => $notification_id,
				'user_id' => $user_id,
			),
			array( '%d' ),
			array( '%d', '%d' )
		);
	}

	/**
	 * Marks all of one user's notifications read.
	 *
	 * @param int $user_id User ID.
	 * @return void
	 */
	public static function mark_all_notifications_read( $user_id ) {
		global $wpdb;
		$wpdb->update(
			self::notifications_table(),
			array( 'is_read' => 1 ),
			array( 'user_id' => $user_id ),
			array( '%d' ),
			array( '%d' )
		);
	}

	/**
	 * Creates a new chat thread.
	 *
	 * @param array $data Thread fields (visitor_id, visitor_name, visitor_email, source_url, browser, device, location).
	 * @return int Inserted thread ID.
	 */
	public static function create_thread( $data ) {
		global $wpdb;

		$now = current_time( 'mysql' );

		$wpdb->insert(
			self::threads_table(),
			array(
				'visitor_id'    => $data['visitor_id'],
				'visitor_name'  => isset( $data['visitor_name'] ) ? $data['visitor_name'] : '',
				'visitor_email' => isset( $data['visitor_email'] ) ? $data['visitor_email'] : '',
				'status'        => 'open',
				'source_url'    => isset( $data['source_url'] ) ? $data['source_url'] : '',
				'browser'       => isset( $data['browser'] ) ? $data['browser'] : '',
				'device'        => isset( $data['device'] ) ? $data['device'] : '',
				'location'      => isset( $data['location'] ) ? $data['location'] : '',
				'created_at'    => $now,
				'updated_at'    => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * Fetches a single thread by ID.
	 *
	 * @param int $thread_id Thread ID.
	 * @return object|null
	 */
	public static function get_thread( $thread_id ) {
		global $wpdb;

		$table = self::threads_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix, not user input; all bound values are still parameterised.
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $thread_id )
		);
	}

	/**
	 * Fetches a thread by the visitor's cookie/localStorage ID.
	 *
	 * @param string $visitor_id Visitor identifier.
	 * @return object|null
	 */
	public static function get_thread_by_visitor( $visitor_id ) {
		global $wpdb;

		$table = self::threads_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix, not user input; all bound values are still parameterised.
				"SELECT * FROM {$table} WHERE visitor_id = %s AND status != 'closed' AND deleted_at IS NULL ORDER BY id DESC LIMIT 1",
				$visitor_id
			)
		);
	}

	/**
	 * Whether any conversation of this visitor has been blocked by an agent.
	 * Checks visitor_id, visitor_email (if known), and client IP-hash so that
	 * clearing local storage or opening an incognito tab does not bypass the block.
	 *
	 * @param string $visitor_id    Visitor identifier.
	 * @param string $visitor_email Optional visitor email.
	 * @param string $ip_hash       Optional client IP hash.
	 * @return bool
	 */
	public static function is_visitor_blocked( $visitor_id, $visitor_email = '', $ip_hash = '' ) {
		global $wpdb;

		$table = self::threads_table();

		if ( ! empty( $visitor_id ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix, not user input; the bound value is still parameterised.
			$by_id = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$table} WHERE visitor_id = %s AND is_blocked = 1 LIMIT 1", $visitor_id ) );
			if ( $by_id ) {
				return true;
			}
		}

		if ( ! empty( $visitor_email ) && is_email( $visitor_email ) ) {
			$blocked_emails = (array) get_option( 'captlc_blocked_emails', array() );
			if ( in_array( strtolower( $visitor_email ), $blocked_emails, true ) ) {
				return true;
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$by_email = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$table} WHERE visitor_email = %s AND is_blocked = 1 LIMIT 1", $visitor_email ) );
			if ( $by_email ) {
				return true;
			}
		}

		if ( ! empty( $ip_hash ) ) {
			$blocked_ips = (array) get_option( 'captlc_blocked_ip_hashes', array() );
			if ( in_array( $ip_hash, $blocked_ips, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Returns threads for the inbox list, most recently updated first.
	 *
	 * @param string $status      Optional status filter ('open', 'pending', 'closed', or '' for all).
	 * @param int    $limit       Max rows (0 = no limit; only the MCP list ability still passes a status without a limit).
	 * @param int[]  $include_ids Thread IDs that must be part of the result even when older than the limit.
	 * @return array
	 */
	public static function get_threads( $status = '', $limit = 0, $include_ids = array() ) {
		global $wpdb;

		$table = self::threads_table();
		$limit = max( 0, (int) $limit );

		$where = 'deleted_at IS NULL';
		$args  = array();

		if ( $status ) {
			$where .= ' AND status = %s';
			$args[] = $status;
		}

		$sql = "SELECT * FROM {$table} WHERE {$where} ORDER BY updated_at DESC";

		if ( $limit > 0 ) {
			$sql   .= ' LIMIT %d';
			$args[] = $limit;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table name comes from $wpdb->prefix; every value is bound by prepare().
		$threads = $args ? $wpdb->get_results( $wpdb->prepare( $sql, $args ) ) : $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$include_ids = array_values( array_filter( array_map( 'absint', (array) $include_ids ) ) );

		if ( $limit > 0 && ! empty( $include_ids ) ) {
			$have = array_map( 'intval', wp_list_pluck( $threads, 'id' ) );
			$need = array_values( array_diff( $include_ids, $have ) );

			if ( ! empty( $need ) ) {
				$placeholders = implode( ',', array_fill( 0, count( $need ), '%d' ) );

				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- IN() list is built from %d placeholders only.
				$extra = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE deleted_at IS NULL AND id IN ({$placeholders})", $need ) );

				if ( $extra ) {
					$threads = array_merge( $threads, $extra );
				}
			}
		}

		return $threads;
	}

	/**
	 * IDs of closed conversations (including ones removed from the Inbox)
	 * last updated before the cutoff, oldest first.
	 *
	 * @param string $cutoff MySQL datetime in the site's timezone.
	 * @param int    $limit  Max IDs.
	 * @return int[]
	 */
	public static function get_expired_thread_ids( $cutoff, $limit = 200 ) {
		global $wpdb;

		$table = self::threads_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix, not user input; bound values are still parameterised.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE status = 'closed' AND updated_at < %s ORDER BY updated_at ASC LIMIT %d", $cutoff, max( 1, (int) $limit ) ) );

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Summary of conversations that are waiting for an agent: how many
	 * conversations (people) and messages are unread, and the most recent
	 * unread message of up to $limit different conversations.
	 *
	 * "Unread" = visitor messages no agent has opened yet, in conversations
	 * that are not closed or removed from the Inbox.
	 *
	 * @param int $limit Max entries in 'latest'.
	 * @return array{threads:int,messages:int,max_id:int,latest:array}
	 */
	public static function get_unread_summary( $limit = 5 ) {
		global $wpdb;

		$messages = self::messages_table();
		$threads  = self::threads_table();

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- table names come from $wpdb->prefix, not user input; live counts must not be cached.
		$totals = $wpdb->get_row(
			"SELECT COUNT(DISTINCT m.thread_id) AS threads, COUNT(*) AS messages, MAX(m.id) AS max_id
			 FROM {$messages} m
			 INNER JOIN {$threads} t ON t.id = m.thread_id
			 WHERE m.sender_type = 'visitor' AND m.is_read = 0
			   AND t.status <> 'closed' AND t.deleted_at IS NULL"
		);

		$rows = $wpdb->get_results(
			"SELECT m.id, m.thread_id, m.message, m.attachment_url, m.created_at, t.visitor_name
			 FROM {$messages} m
			 INNER JOIN {$threads} t ON t.id = m.thread_id
			 WHERE m.sender_type = 'visitor' AND m.is_read = 0
			   AND t.status <> 'closed' AND t.deleted_at IS NULL
			 ORDER BY m.id DESC
			 LIMIT 40"
		);
		// phpcs:enable

		$latest = array();

		foreach ( (array) $rows as $row ) {
			$thread_id = (int) $row->thread_id;

			if ( isset( $latest[ $thread_id ] ) ) {
				continue; // One entry per conversation: its newest unread message.
			}

			$text    = trim( wp_strip_all_tags( (string) $row->message ) );
			$preview = '' !== $text
				? ( mb_strlen( $text ) > 100 ? mb_substr( $text, 0, 100 ) . '...' : $text )
				: __( 'Sent an attachment', 'captain-live-chat' );

			$latest[ $thread_id ] = array(
				'id'        => (int) $row->id,
				'thread_id' => $thread_id,
				'name'      => $row->visitor_name ? $row->visitor_name : __( 'Visitor', 'captain-live-chat' ),
				'preview'   => $preview,
				'time'      => $row->created_at,
			);

			if ( count( $latest ) >= max( 1, (int) $limit ) ) {
				break;
			}
		}

		$summary = array(
			'threads'  => $totals ? (int) $totals->threads : 0,
			'messages' => $totals ? (int) $totals->messages : 0,
			'max_id'   => $totals ? (int) $totals->max_id : 0,
			'latest'   => array_values( $latest ),
		);

		/**
		 * Filters the unread summary shown in the menu badge and used by alerts.
		 *
		 * @param array $summary Summary array.
		 */
		return apply_filters( 'captlc_unread_summary', $summary );
	}

	/**
	 * Whether any conversation was started with this visitor email.
	 *
	 * @param string $email Email address.
	 * @return bool
	 */
	public static function thread_email_exists( $email ) {
		global $wpdb;

		$table = self::threads_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix, not user input; the bound value is still parameterised.
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$table} WHERE visitor_email = %s LIMIT 1", $email ) );
	}

	/**
	 * Updates thread status.
	 *
	 * @param int    $thread_id Thread ID.
	 * @param string $status    New status.
	 * @return void
	 */
	public static function update_thread_status( $thread_id, $status ) {
		global $wpdb;

		$old_status = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM ' . self::threads_table() . ' WHERE id = %d', $thread_id ) );

		$wpdb->update(
			self::threads_table(),
			array(
				'status'     => $status,
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => $thread_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		/**
		 * Fired whenever a chat thread's status changes (e.g. open -> closed).
		 *
		 * @param int    $thread_id  Thread ID.
		 * @param string $status     New status.
		 * @param string $old_status Old status.
		 */
		do_action( 'captlc_thread_status_changed', (int) $thread_id, $status, $old_status );
	}

	/**
	 * Toggles the is_favorite (star) flag on a thread.
	 *
	 * @param int  $thread_id Thread ID.
	 * @param bool $favorite  New value.
	 * @return void
	 */
	public static function set_thread_favorite( $thread_id, $favorite ) {
		global $wpdb;

		$wpdb->update(
			self::threads_table(),
			array( 'is_favorite' => $favorite ? 1 : 0 ),
			array( 'id' => $thread_id ),
			array( '%d' ),
			array( '%d' )
		);
	}

	/**
	 * Toggles the is_blocked flag on a thread (blocks the visitor from sending
	 * further messages).
	 *
	 * @param int  $thread_id Thread ID.
	 * @param bool $blocked   New value.
	 * @return void
	 */
	public static function set_thread_blocked( $thread_id, $blocked ) {
		global $wpdb;

		$wpdb->update(
			self::threads_table(),
			array( 'is_blocked' => $blocked ? 1 : 0 ),
			array( 'id' => $thread_id ),
			array( '%d' ),
			array( '%d' )
		);

		$thread = self::get_thread( $thread_id );
		if ( ! $thread ) {
			return;
		}

		$blocked_emails = (array) get_option( 'captlc_blocked_emails', array() );
		$blocked_ips    = (array) get_option( 'captlc_blocked_ip_hashes', array() );

		$email = ! empty( $thread->visitor_email ) ? strtolower( trim( $thread->visitor_email ) ) : '';
		$ip_hash = '';
		if ( ! empty( $thread->custom_data ) ) {
			$cd = json_decode( $thread->custom_data, true );
			if ( is_array( $cd ) && ! empty( $cd['ip_hash'] ) ) {
				$ip_hash = $cd['ip_hash'];
			}
		}

		if ( $blocked ) {
			if ( $email && ! in_array( $email, $blocked_emails, true ) ) {
				$blocked_emails[] = $email;
				update_option( 'captlc_blocked_emails', array_values( array_unique( $blocked_emails ) ) );
			}
			if ( $ip_hash && ! in_array( $ip_hash, $blocked_ips, true ) ) {
				$blocked_ips[] = $ip_hash;
				update_option( 'captlc_blocked_ip_hashes', array_values( array_unique( $blocked_ips ) ) );
			}
		} else {
			if ( $email && in_array( $email, $blocked_emails, true ) ) {
				$blocked_emails = array_diff( $blocked_emails, array( $email ) );
				update_option( 'captlc_blocked_emails', array_values( $blocked_emails ) );
			}
			if ( $ip_hash && in_array( $ip_hash, $blocked_ips, true ) ) {
				$blocked_ips = array_diff( $blocked_ips, array( $ip_hash ) );
				update_option( 'captlc_blocked_ip_hashes', array_values( $blocked_ips ) );
			}
		}
	}

	/**
	 * Soft-deletes a thread - hides it from the Inbox and from being
	 * matched as a visitor's ongoing conversation, but keeps the thread
	 * and its messages in the database so History still shows it as a
	 * permanent record. Use hard_delete_thread() to actually erase data.
	 *
	 * @param int $thread_id Thread ID.
	 * @return void
	 */
	public static function soft_delete_thread( $thread_id ) {
		global $wpdb;

		$wpdb->update(
			self::threads_table(),
			array( 'deleted_at' => current_time( 'mysql' ) ),
			array( 'id' => $thread_id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Permanently deletes a thread and EVERYTHING that belongs to it:
	 * messages, uploaded attachment files, the activity log (which stores
	 * the visitor's name and first message), in-app notifications, and the
	 * per-thread team notes and tags. Irreversible - this also removes it
	 * from History, unlike soft_delete_thread().
	 *
	 * @param int $thread_id Thread ID.
	 * @return void
	 */
	public static function hard_delete_thread( $thread_id ) {
		global $wpdb;

		$thread_id = (int) $thread_id;

		if ( $thread_id < 1 ) {
			return;
		}

		// Attachment files first: their URLs live in the messages we delete next.
		foreach ( self::get_thread_attachment_urls( $thread_id ) as $url ) {
			self::delete_attachment_file( $url );
		}

		$wpdb->delete( self::messages_table(), array( 'thread_id' => $thread_id ), array( '%d' ) );
		$wpdb->delete( self::activity_table(), array( 'thread_id' => $thread_id ), array( '%d' ) );
		$wpdb->delete( self::notifications_table(), array( 'thread_id' => $thread_id ), array( '%d' ) );
		$wpdb->delete( self::threads_table(), array( 'id' => $thread_id ), array( '%d' ) );

		delete_option( 'captlc_notes_' . $thread_id );
		delete_option( 'captlc_thread_tags_' . $thread_id );
		delete_transient( 'captlc_typing_' . $thread_id . '_visitor' );
		delete_transient( 'captlc_typing_' . $thread_id . '_agent' );

		/**
		 * Action fired when a conversation thread is permanently deleted.
		 *
		 * @param int $thread_id Thread ID.
		 */
		do_action( 'captlc_delete_thread', $thread_id );
	}

	/**
	 * Attachment URLs referenced by a thread's messages.
	 *
	 * @param int $thread_id Thread ID.
	 * @return string[]
	 */
	public static function get_thread_attachment_urls( $thread_id ) {
		global $wpdb;

		$table = self::messages_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix, not user input; the bound value is still parameterised.
		return (array) $wpdb->get_col( $wpdb->prepare( "SELECT attachment_url FROM {$table} WHERE thread_id = %d AND attachment_url IS NOT NULL AND attachment_url <> ''", $thread_id ) );
	}

	/**
	 * Folder (path and URL) where chat attachments are stored.
	 *
	 * @return array{dir:string,url:string}
	 */
	public static function attachments_location() {
		$uploads = wp_get_upload_dir();

		return array(
			'dir' => trailingslashit( $uploads['basedir'] ) . 'captlc-chat',
			'url' => trailingslashit( $uploads['baseurl'] ) . 'captlc-chat',
		);
	}

	/**
	 * Whether a URL is a chat attachment this plugin stored for the given
	 * conversation: inside the plugin's own attachments folder, one plain
	 * file name, and (when the upload is still on record) uploaded for this
	 * very conversation.
	 *
	 * @param string $url       Attachment URL.
	 * @param int    $thread_id Conversation the message is being added to.
	 * @return bool
	 */
	public static function is_chat_attachment_url( $url, $thread_id ) {
		$location = self::attachments_location();
		$base     = trailingslashit( $location['url'] );

		if ( 0 !== strpos( $url, $base ) ) {
			return false;
		}

		$rest = substr( $url, strlen( $base ) );

		// One plain file name: no sub-folders, query strings, fragments or
		// (encoded) dot segments.
		if ( '' === $rest || ! preg_match( '/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $rest ) || false !== strpos( $rest, '..' ) ) {
			return false;
		}

		$owner = get_transient( 'captlc_att_' . md5( $url ) );

		// Known upload: it must belong to this very conversation. If the
		// short-lived record is gone, the folder restriction above still holds.
		if ( false !== $owner && (int) $owner !== (int) $thread_id ) {
			return false;
		}

		return true;
	}

	/**
	 * Deletes one chat attachment file, and ONLY a chat attachment.
	 *
	 * A message stores a plain URL, so it must never be trusted to point at
	 * a file this plugin created. A file is removed only when it sits in the
	 * plugin's own attachments folder, or (for files uploaded by older
	 * versions, which lived in the dated uploads folders) when it carries the
	 * plugin's random filename prefix AND is not a Media Library item.
	 *
	 * @param string $url Attachment URL.
	 * @return bool True when a file was removed.
	 */
	public static function delete_attachment_file( $url ) {
		$url     = (string) $url;
		$uploads = wp_get_upload_dir();
		$base    = trailingslashit( $uploads['baseurl'] );
		$basedir = realpath( $uploads['basedir'] );

		if ( '' === $url || ! $basedir || 0 !== strpos( $url, $base ) ) {
			return false;
		}

		$relative = ltrim( rawurldecode( substr( $url, strlen( $base ) ) ), '/' );

		if ( '' === $relative || false !== strpos( $relative, '..' ) ) {
			return false;
		}

		$file = realpath( $basedir . '/' . $relative );

		if ( ! $file || 0 !== strpos( $file, $basedir . DIRECTORY_SEPARATOR ) || ! is_file( $file ) ) {
			return false;
		}

		$chat_dir = realpath( $basedir . '/captlc-chat' );
		$in_chat  = $chat_dir && 0 === strpos( $file, $chat_dir . DIRECTORY_SEPARATOR );

		if ( ! $in_chat ) {
			if ( ! preg_match( '/^[A-Za-z0-9]{12}-/', basename( $file ) ) ) {
				return false;
			}

			if ( function_exists( 'attachment_url_to_postid' ) && attachment_url_to_postid( $url ) ) {
				return false;
			}
		}

		wp_delete_file( $file );

		return true;
	}

	/**
	 * Assigns (or unassigns, if null) an agent to a thread.
	 *
	 * @param int      $thread_id Thread ID.
	 * @param int|null $agent_id  User ID of the agent, or null to unassign.
	 * @return void
	 */
	public static function assign_thread_agent( $thread_id, $agent_id ) {
		global $wpdb;

		$wpdb->update(
			self::threads_table(),
			array( 'assigned_agent_id' => $agent_id ? $agent_id : null ),
			array( 'id' => $thread_id ),
			array( '%d' ),
			array( '%d' )
		);
	}

	/**
	 * Merges a key/value pair into a thread's custom_data JSON column.
	 *
	 * @param int    $thread_id Thread ID.
	 * @param string $key       Custom field label.
	 * @param string $value     Custom field value.
	 * @return array Updated custom data (assoc array).
	 */
	public static function set_thread_custom_data( $thread_id, $key, $value ) {
		global $wpdb;

		$thread = self::get_thread( $thread_id );
		$data   = array();

		if ( $thread && ! empty( $thread->custom_data ) ) {
			$decoded = json_decode( $thread->custom_data, true );
			if ( is_array( $decoded ) ) {
				$data = $decoded;
			}
		}

		$data[ $key ] = $value;

		$wpdb->update(
			self::threads_table(),
			array( 'custom_data' => wp_json_encode( $data ) ),
			array( 'id' => $thread_id ),
			array( '%s' ),
			array( '%d' )
		);

		return $data;
	}

	/**
	 * Removes a single custom data key from a thread.
	 *
	 * @param int    $thread_id Thread ID.
	 * @param string $key       Field name to remove.
	 * @return array Updated custom data array.
	 */
	public static function delete_thread_custom_data( $thread_id, $key ) {
		global $wpdb;

		$thread = self::get_thread( $thread_id );
		$data   = array();

		if ( $thread && ! empty( $thread->custom_data ) ) {
			$decoded = json_decode( $thread->custom_data, true );
			if ( is_array( $decoded ) ) {
				$data = $decoded;
			}
		}

		unset( $data[ $key ] );

		$wpdb->update(
			self::threads_table(),
			array( 'custom_data' => wp_json_encode( $data ) ),
			array( 'id' => $thread_id ),
			array( '%s' ),
			array( '%d' )
		);

		return $data;
	}

	/**
	 * Touches a thread's updated_at timestamp (used on new message).
	 *
	 * @param int $thread_id Thread ID.
	 * @return void
	 */
	public static function touch_thread( $thread_id ) {
		global $wpdb;

		$wpdb->update(
			self::threads_table(),
			array( 'updated_at' => current_time( 'mysql' ) ),
			array( 'id' => $thread_id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Inserts a new message into a thread.
	 *
	 * @param array $data Message fields (thread_id, sender_type, sender_id, message, attachment_url).
	 * @return int Inserted message ID.
	 */
	public static function add_message( $data ) {
		global $wpdb;

		$wpdb->insert(
			self::messages_table(),
			array(
				'thread_id'      => $data['thread_id'],
				'sender_type'    => $data['sender_type'],
				'sender_id'      => isset( $data['sender_id'] ) ? $data['sender_id'] : null,
				'message'        => isset( $data['message'] ) ? $data['message'] : '',
				'attachment_url' => isset( $data['attachment_url'] ) ? $data['attachment_url'] : '',
				'is_read'        => 0,
				'created_at'     => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%d', '%s', '%s', '%d', '%s' )
		);

		self::touch_thread( $data['thread_id'] );

		return (int) $wpdb->insert_id;
	}

	/**
	 * Returns messages for a thread, optionally only messages newer than $since_id.
	 *
	 * @param int $thread_id Thread ID.
	 * @param int $since_id  Only return messages with ID greater than this.
	 * @return array
	 */
	public static function get_messages( $thread_id, $since_id = 0 ) {
		global $wpdb;

		$table = self::messages_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix, not user input; all bound values are still parameterised.
				"SELECT * FROM {$table} WHERE thread_id = %d AND id > %d ORDER BY id ASC",
				$thread_id,
				$since_id
			)
		);
	}

	/**
	 * Returns the most recent $limit messages for a thread (oldest-first),
	 * used for the INITIAL load of a conversation so opening a thread with
	 * years of history doesn't pull every message at once.
	 *
	 * @param int $thread_id Thread ID.
	 * @param int $limit     Max messages to return.
	 * @return array{ messages: object[], has_more: bool }
	 */
	public static function get_recent_messages( $thread_id, $limit = 50 ) {
		global $wpdb;

		$table = self::messages_table();

		// Fetch the newest $limit+1 rows (DESC), then reverse to ASC for display.
		// The "+1" lets us detect whether there are older messages beyond this
		// page without a separate COUNT query.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix, not user input.
				"SELECT * FROM {$table} WHERE thread_id = %d ORDER BY id DESC LIMIT %d",
				$thread_id,
				$limit + 1
			)
		);

		$has_more = count( $rows ) > $limit;
		if ( $has_more ) {
			array_pop( $rows ); // drop the extra probe row.
		}

		return array(
			'messages' => array_reverse( $rows ),
			'has_more' => $has_more,
		);
	}

	/**
	 * Returns up to $limit messages older than $before_id (oldest-first) -
	 * used to lazy-load earlier history as the agent/visitor scrolls up.
	 *
	 * @param int $thread_id Thread ID.
	 * @param int $before_id Only messages with id < this are returned.
	 * @param int $limit     Max messages to return.
	 * @return array{ messages: object[], has_more: bool }
	 */
	public static function get_messages_before( $thread_id, $before_id, $limit = 50 ) {
		global $wpdb;

		$table = self::messages_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix, not user input.
				"SELECT * FROM {$table} WHERE thread_id = %d AND id < %d ORDER BY id DESC LIMIT %d",
				$thread_id,
				$before_id,
				$limit + 1
			)
		);

		$has_more = count( $rows ) > $limit;
		if ( $has_more ) {
			array_pop( $rows );
		}

		return array(
			'messages' => array_reverse( $rows ),
			'has_more' => $has_more,
		);
	}

	/**
	 * Marks all visitor messages in a thread as read (agent has opened the chat).
	 *
	 * @param int $thread_id Thread ID.
	 * @return void
	 */
	public static function mark_thread_read( $thread_id ) {
		global $wpdb;

		$table = self::messages_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix, not user input; all bound values are still parameterised.
				"UPDATE {$table} SET is_read = 1 WHERE thread_id = %d AND sender_type = 'visitor'",
				$thread_id
			)
		);
	}

	/**
	 * Returns a single message row (or null).
	 *
	 * @param int $message_id Message ID.
	 * @return object|null
	 */
	public static function get_message( $message_id ) {
		global $wpdb;

		$table = self::messages_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix, not user input; all bound values are still parameterised.
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $message_id )
		);
	}

	/**
	 * Deletes a single message by ID.
	 *
	 * @param int $message_id Message ID.
	 * @return bool
	 */
	public static function delete_message( $message_id ) {
		global $wpdb;

		$table = self::messages_table();

		return (bool) $wpdb->delete( $table, array( 'id' => $message_id ), array( '%d' ) );
	}

	/**
	 * Counts unread visitor messages across all open threads (for badge/notification).
	 *
	 * @return int
	 */
	public static function count_unread() {
		global $wpdb;

		$messages_table = self::messages_table();
		$threads_table  = self::threads_table();

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names come from $wpdb->prefix, not user input; query has no user-supplied values to bind.
		return (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$messages_table} m
			 INNER JOIN {$threads_table} t ON t.id = m.thread_id
			 WHERE m.sender_type = 'visitor' AND m.is_read = 0 AND t.status != 'closed' AND t.deleted_at IS NULL"
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Counts unread visitor messages for a single thread (used for the "seen" tick).
	 *
	 * @param int $thread_id Thread ID.
	 * @return int
	 */
	public static function count_unread_for_thread( $thread_id ) {
		global $wpdb;

		$table = self::messages_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix, not user input; all bound values are still parameterised.
				"SELECT COUNT(*) FROM {$table} WHERE thread_id = %d AND sender_type = 'visitor' AND is_read = 0",
				$thread_id
			)
		);
	}

	/**
	 * Updates the visitor's current page URL on a thread (live presence heartbeat).
	 *
	 * @param int    $thread_id Thread ID.
	 * @param string $url       Current page URL.
	 * @return void
	 */
	public static function update_thread_url( $thread_id, $url ) {
		global $wpdb;

		$wpdb->update(
			self::threads_table(),
			array( 'source_url' => $url ),
			array( 'id' => $thread_id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Updates thread fields by thread ID.
	 *
	 * @param int   $thread_id Thread ID.
	 * @param array $data      Associative array of columns to update.
	 * @return bool True on success, false on failure.
	 */
	public static function update_thread( $thread_id, $data ) {
		global $wpdb;

		$thread_id = absint( $thread_id );
		if ( ! $thread_id || empty( $data ) || ! is_array( $data ) ) {
			return false;
		}

		$allowed_fields = array(
			'visitor_email' => '%s',
			'visitor_name'  => '%s',
			'source_url'    => '%s',
			'custom_data'   => '%s',
			'status'        => '%s',
		);

		$update_data   = array();
		$update_format = array();

		foreach ( $data as $field => $val ) {
			if ( ! isset( $allowed_fields[ $field ] ) ) {
				continue;
			}
			if ( 'visitor_email' === $field ) {
				$val = sanitize_email( $val );
			} elseif ( 'visitor_name' === $field || 'status' === $field ) {
				$val = sanitize_text_field( $val );
			} elseif ( 'source_url' === $field ) {
				$val = esc_url_raw( $val );
			}
			$update_data[ $field ] = $val;
			$update_format[]       = $allowed_fields[ $field ];
		}

		if ( empty( $update_data ) ) {
			return false;
		}

		$updated = $wpdb->update(
			self::threads_table(),
			$update_data,
			array( 'id' => $thread_id ),
			$update_format,
			array( '%d' )
		);

		return false !== $updated;
	}

	/**
	 * Updates the visitor's email on a thread.
	 *
	 * @param int    $thread_id Thread ID.
	 * @param string $email     Visitor email address.
	 * @return bool
	 */
	public static function update_thread_email( $thread_id, $email ) {
		return self::update_thread( $thread_id, array( 'visitor_email' => $email ) );
	}

	/**
	 * Sets an agent's online/offline flag.
	 *
	 * @param int  $user_id  WP user ID.
	 * @param bool $is_online Online state.
	 * @return void
	 */
	public static function set_agent_status( $user_id, $is_online ) {
		self::upsert_agent_row(
			$user_id,
			array(
				'is_online'      => $is_online ? 1 : 0,
				'last_active_at' => current_time( 'mysql' ),
			),
			array( '%d', '%s' )
		);
	}

	/**
	 * Seconds without a heartbeat after which an agent who is switched
	 * online counts as away (their admin was closed). Every open admin
	 * screen sends a heartbeat at least once a minute, also from a
	 * background tab, which browsers slow down to about once a minute.
	 */
	const PRESENCE_TIMEOUT = 150;

	/**
	 * Refreshes the "still here" time of an agent who is switched online.
	 * Called by the admin heartbeats; never switches anyone online.
	 *
	 * @param int $user_id WP user ID.
	 * @return void
	 */
	public static function touch_agent_presence( $user_id ) {
		global $wpdb;

		$wpdb->update(
			self::agents_table(),
			array( 'last_active_at' => current_time( 'mysql' ) ),
			array(
				'user_id'   => (int) $user_id,
				'is_online' => 1,
			),
			array( '%s' ),
			array( '%d', '%d' )
		);
	}

	/**
	 * Returns a single agent's profile row, merged with sane defaults so the
	 * caller never has to null-check individual fields.
	 *
	 * @param int $user_id WP user ID.
	 * @return array
	 */
	public static function get_agent_profile( $user_id ) {
		global $wpdb;

		$table = self::agents_table();
		$row   = $wpdb->get_row(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix, not user input; all bound values are still parameterised.
			$wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d", $user_id ),
			ARRAY_A
		);

		return wp_parse_args(
			$row ? $row : array(),
			array(
				'user_id'            => $user_id,
				'is_online'          => 0,
				'last_active_at'     => null,
				'company_name'       => '',
				'country'            => '',
				'address'            => '',
				'preferred_language' => 'en',
				'availability_mode'  => 'status',
			)
		);
	}

	/**
	 * Saves the editable profile fields for an agent (does not touch
	 * is_online / last_active_at - use set_agent_status() for those).
	 *
	 * @param int   $user_id WP user ID.
	 * @param array $data    Associative array; only recognised keys are saved.
	 * @return void
	 */
	public static function save_agent_profile( $user_id, array $data ) {
		$allowed = array(
			'company_name'       => '%s',
			'country'            => '%s',
			'address'            => '%s',
			'preferred_language' => '%s',
			'availability_mode'  => '%s',
		);

		$values  = array();
		$formats = array();
		foreach ( $allowed as $key => $format ) {
			if ( array_key_exists( $key, $data ) ) {
				$values[ $key ] = $data[ $key ];
				$formats[]      = $format;
			}
		}

		if ( empty( $values ) ) {
			return;
		}

		self::upsert_agent_row( $user_id, $values, $formats );
	}

	/**
	 * Inserts or partially updates a single agent row without clobbering
	 * columns that aren't part of this call - unlike $wpdb->replace(), which
	 * does a DELETE+INSERT and would reset every unlisted column to its
	 * default.
	 *
	 * @param int   $user_id WP user ID.
	 * @param array $data    Column => value pairs to set.
	 * @param array $formats Matching sprintf-style format list for $data.
	 * @return void
	 */
	private static function upsert_agent_row( $user_id, array $data, array $formats ) {
		global $wpdb;

		$table = self::agents_table();

		$columns      = array_keys( $data );
		$placeholders = array();
		$updates      = array();
		$values       = array( $user_id );

		foreach ( $columns as $i => $column ) {
			$placeholders[] = $formats[ $i ];
			$updates[]      = "{$column} = VALUES({$column})";
			$values[]       = $data[ $column ];
		}

		$columns_sql      = 'user_id, ' . implode( ', ', $columns );
		$placeholders_sql = '%d, ' . implode( ', ', $placeholders );
		$updates_sql      = implode( ', ', $updates );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared
		// Table/column names above come from a hardcoded internal whitelist, never
		// user input. All bound values are still passed through prepare() - as a
		// single array, which these SQL-safety sniffs can't statically trace.
		$sql = $wpdb->prepare(
			"INSERT INTO {$table} ({$columns_sql}) VALUES ({$placeholders_sql}) ON DUPLICATE KEY UPDATE {$updates_sql}",
			$values
		);

		$wpdb->query( $sql );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Returns true if at least one agent is currently online.
	 * An agent is considered online if flagged AND a heartbeat arrived within PRESENCE_TIMEOUT seconds.
	 *
	 * @return bool
	 */
	public static function is_any_agent_online() {
		global $wpdb;

		$table = self::agents_table();

		// Agents forced to "Always online" count regardless of the heartbeat cutoff below.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix, not user input; static query has no user-supplied value to bind.
		$always_online = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE availability_mode = 'always'" );
		if ( $always_online > 0 ) {
			return true;
		}

		// last_active_at is written with current_time( 'mysql' ), i.e. in the
		// SITE's timezone. The cutoff must use the same clock; comparing it
		// with a UTC time made agents look online for hours (sites ahead of
		// UTC) or always offline (sites behind UTC).
		$cutoff = wp_date( 'Y-m-d H:i:s', time() - self::PRESENCE_TIMEOUT );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix, not user input; all bound values are still parameterised.
		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix, not user input; all bound values are still parameterised.
				"SELECT COUNT(*) FROM {$table} WHERE availability_mode != 'never' AND is_online = 1 AND last_active_at >= %s",
				$cutoff
			)
		);

		return $count > 0;
	}

	/**
	 * Finds open/pending threads whose last message is an unreplied visitor
	 * message older than the given cutoff, and for which a reminder email
	 * hasn't already been sent since that message arrived.
	 *
	 * @param string $cutoff MySQL datetime - only threads whose last visitor
	 *                       message is at or before this time are eligible.
	 * @return array<int,object> Rows with thread_id, visitor_name, visitor_email, last_message_at.
	 */
	public static function get_threads_needing_reminder( $cutoff ) {
		global $wpdb;

		$threads_table  = self::threads_table();
		$messages_table = self::messages_table();

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names come from $wpdb->prefix, not user input; all bound values are still parameterised.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.id AS thread_id, t.visitor_name, t.visitor_email, m.created_at AS last_message_at
				 FROM {$threads_table} t
				 INNER JOIN {$messages_table} m ON m.id = (
					 SELECT MAX(id) FROM {$messages_table} WHERE thread_id = t.id
				 )
				 WHERE t.status != 'closed'
				 AND t.deleted_at IS NULL
				 AND m.sender_type = 'visitor'
				 AND m.created_at <= %s
				 AND ( t.reminder_sent_at IS NULL OR t.reminder_sent_at < m.created_at )",
				$cutoff
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return $rows;
	}

	/**
	 * Returns the visitor messages in a thread that haven't been replied to
	 * yet - i.e. every visitor message sent after the agent's last reply
	 * (or all visitor messages, if the agent hasn't replied at all).
	 *
	 * @param int $thread_id Thread ID.
	 * @return array<int,object>
	 */
	public static function get_unreplied_visitor_messages( $thread_id ) {
		global $wpdb;

		$table = self::messages_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix, not user input; all bound values are still parameterised.
		$last_agent_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix, not user input; all bound values are still parameterised.
				"SELECT MAX(id) FROM {$table} WHERE thread_id = %d AND sender_type = 'agent'",
				$thread_id
			)
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix, not user input; all bound values are still parameterised.
		return $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix, not user input; all bound values are still parameterised.
				"SELECT * FROM {$table} WHERE thread_id = %d AND id > %d AND sender_type = 'visitor' ORDER BY id ASC",
				$thread_id,
				$last_agent_id
			)
		);
	}

	/**
	 * Records that a reminder email was just sent for a thread, so the
	 * same pending message(s) don't trigger another email.
	 *
	 * @param int $thread_id Thread ID.
	 * @return void
	 */
	public static function mark_reminder_sent( $thread_id ) {
		global $wpdb;

		$wpdb->update(
			self::threads_table(),
			array( 'reminder_sent_at' => current_time( 'mysql' ) ),
			array( 'id' => $thread_id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Returns the most recent agent-sent message in a thread (sender_type
	 * = 'agent', which also covers AI auto-replies - those are stored the
	 * same way), or null if the agent/AI hasn't sent anything yet. Used to
	 * check "did we already send this exact fallback text?" before
	 * re-sending it - checking the thread's last message generally isn't
	 * enough here, since by the time this runs the visitor's own message
	 * that triggered it has already been saved, so it would always be the
	 * most recent row.
	 *
	 * @param int $thread_id Thread ID.
	 * @return object|null
	 */
	public static function get_last_agent_message( $thread_id ) {
		global $wpdb;

		$table = self::messages_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix, not user input.
		return $wpdb->get_row(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix, not user input.
				"SELECT * FROM {$table} WHERE thread_id = %d AND sender_type = 'agent' ORDER BY id DESC LIMIT 1",
				$thread_id
			)
		);
	}
}
