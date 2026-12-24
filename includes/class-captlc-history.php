<?php
/**
 * Chat history - search, filter, paginate, export.
 *
 * @package captain-live-chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CAPTLC_History
 */
class CAPTLC_History {

	/**
	 * Registers ajax hooks.
	 *
	 * @return void
	 */
	public function __construct() {
		add_action( 'wp_ajax_captlc_get_history', array( $this, 'get_history' ) );
		add_action( 'wp_ajax_captlc_get_thread_messages', array( $this, 'get_thread_messages' ) );
		add_action( 'wp_ajax_captlc_get_older_thread_messages', array( $this, 'get_older_thread_messages' ) );
		add_action( 'wp_ajax_captlc_export_history', array( $this, 'export_history' ) );
		add_action( 'wp_ajax_captlc_export_thread_transcript', array( $this, 'export_thread_transcript' ) );
		add_action( 'wp_ajax_captlc_permanently_delete_thread', array( $this, 'permanently_delete_thread' ) );
	}

	/**
	 * Permanently erases a thread and its messages - unlike the Inbox's
	 * "Remove from Inbox" (a soft delete), this is irreversible and also
	 * removes the thread from History. Confirmed client-side before this
	 * call is made; kept admin-only and separate from the Inbox's delete
	 * action on purpose, so permanent erasure is always a deliberate,
	 * harder-to-reach step.
	 *
	 * @return void
	 */
	public function permanently_delete_thread() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) && ! CAPTLC_Roles::user_can( get_current_user_id(), 'delete_conversations' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'captain-live-chat' ) ), 403 );
		}

		$thread_id = isset( $_POST['thread_id'] ) ? absint( $_POST['thread_id'] ) : 0;

		if ( ! $thread_id ) {
			wp_send_json_error( array( 'message' => __( 'Missing thread.', 'captain-live-chat' ) ) );
		}

		CAPTLC_DB::hard_delete_thread( $thread_id );

		wp_send_json_success();
	}

	/**
	 * Returns paginated, filtered thread list for the History page.
	 *
	 * @return void
	 */
	public function get_history() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );

		if ( ! CAPTLC_Roles::can_access_page( get_current_user_id(), 'history' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'captain-live-chat' ) ), 403 );
		}

		global $wpdb;

		$threads_table  = CAPTLC_DB::threads_table();
		$messages_table = CAPTLC_DB::messages_table();

		$search    = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
		$status    = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
		$agent     = isset( $_POST['agent'] ) ? sanitize_text_field( wp_unslash( $_POST['agent'] ) ) : '';
		$topic     = isset( $_POST['topic'] ) ? sanitize_key( wp_unslash( $_POST['topic'] ) ) : '';
		$date_from = isset( $_POST['date_from'] ) ? sanitize_text_field( wp_unslash( $_POST['date_from'] ) ) : '';
		$date_to   = isset( $_POST['date_to'] ) ? sanitize_text_field( wp_unslash( $_POST['date_to'] ) ) : '';
		$page      = isset( $_POST['page'] ) ? max( 1, absint( $_POST['page'] ) ) : 1;
		$per_page  = isset( $_POST['per_page'] ) ? min( 100, absint( $_POST['per_page'] ) ) : 20;
		$offset    = ( $page - 1 ) * $per_page;

		$where  = array( '1=1' );
		$params = array();

		if ( $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(t.visitor_name LIKE %s OR t.visitor_email LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}

		if ( $status ) {
			$where[]  = 't.status = %s';
			$params[] = $status;
		}

		if ( $agent ) {
			if ( 'unassigned' === $agent ) {
				$where[] = '(t.assigned_agent_id IS NULL OR t.assigned_agent_id = 0)';
			} elseif ( is_numeric( $agent ) ) {
				$where[]  = 't.assigned_agent_id = %d';
				$params[] = absint( $agent );
			}
		}

		$topic_keywords = array(
			'tech'    => array( 'bug', 'error', 'issue', 'problem', 'fail', 'broken', 'slow', 'crash', 'not working', 'install', 'update', 'help' ),
			'billing' => array( 'price', 'pricing', 'bill', 'billing', 'invoice', 'payment', 'refund', 'cost', 'charge', 'subscription', 'plan', 'discount' ),
			'order'   => array( 'order', 'shipping', 'track', 'delivery', 'status', 'dispatch', 'courier', 'package', 'return' ),
			'account' => array( 'login', 'password', 'account', 'sign in', 'signup', 'reset', 'email', 'profile', 'auth', 'security' ),
			'general' => array( 'info', 'question', 'contact', 'hello', 'hi', 'feature', 'demo', 'services', 'feedback' ),
		);

		if ( $topic && isset( $topic_keywords[ $topic ] ) ) {
			$kw_conditions = array();
			foreach ( $topic_keywords[ $topic ] as $kw ) {
				$kw_conditions[] = 'm.message LIKE %s';
				$params[]        = '%' . $wpdb->esc_like( $kw ) . '%';
			}
			$where[] = 'EXISTS (SELECT 1 FROM ' . $messages_table . ' m WHERE m.thread_id = t.id AND (' . implode( ' OR ', $kw_conditions ) . '))';
		}

		// Only real Y-m-d dates; anything else is ignored rather than
		// compared as a string.
		$date_from = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_from ) ? $date_from : '';
		$date_to   = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_to ) ? $date_to : '';

		if ( $date_from ) {
			$where[]  = 't.created_at >= %s';
			$params[] = $date_from . ' 00:00:00';
		}

		if ( $date_to ) {
			$where[]  = 't.created_at <= %s';
			$params[] = $date_to . ' 23:59:59';
		}

		$where_sql = implode( ' AND ', $where );

		// Count total.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$count_sql = "SELECT COUNT(*) FROM {$threads_table} t WHERE {$where_sql}";
		$total     = $params
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			? (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) )
			: (int) $wpdb->get_var( $count_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		// Fetch page of threads with message count.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$data_sql = "
			SELECT t.*,
				   ( SELECT COUNT(*) FROM {$messages_table} m WHERE m.thread_id = t.id ) AS message_count
			FROM {$threads_table} t
			WHERE {$where_sql}
			ORDER BY t.updated_at DESC
			LIMIT %d OFFSET %d
		";

		$data_params = array_merge( $params, array( $per_page, $offset ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$threads = $wpdb->get_results( $wpdb->prepare( $data_sql, $data_params ) );

		// The visitor id is the secret that proves a visitor owns a
		// conversation; the History screen never needs it.
		foreach ( (array) $threads as $thread ) {
			unset( $thread->visitor_id );
		}

		wp_send_json_success(
			array(
				'threads'     => $threads,
				'total'       => $total,
				'total_pages' => (int) ceil( $total / $per_page ),
				'page'        => $page,
			)
		);
	}

	/**
	 * Returns all messages for a single thread (for the expandable row).
	 *
	 * @return void
	 */
	public function get_thread_messages() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );

		if ( ! CAPTLC_Roles::can_access_page( get_current_user_id(), 'history' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'captain-live-chat' ) ), 403 );
		}

		$thread_id = isset( $_POST['thread_id'] ) ? absint( $_POST['thread_id'] ) : 0;

		if ( ! $thread_id ) {
			wp_send_json_error( array( 'message' => __( 'Missing thread.', 'captain-live-chat' ) ) );
		}

		// Only the most recent page - a returning customer's thread can span
		// months and thousands of messages, so loading everything at once
		// when the row is expanded would be slow. Older messages are
		// fetched on demand via get_older_thread_messages() as the transcript
		// is scrolled up.
		$page = CAPTLC_DB::get_recent_messages( $thread_id, 50 );

		wp_send_json_success(
			array(
				'messages' => $page['messages'],
				'has_more' => $page['has_more'],
			)
		);
	}

	/**
	 * Loads an older page of a thread's transcript for the History page
	 * (paired with get_thread_messages() above).
	 *
	 * @return void
	 */
	public function get_older_thread_messages() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );

		if ( ! CAPTLC_Roles::can_access_page( get_current_user_id(), 'history' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'captain-live-chat' ) ), 403 );
		}

		$thread_id = isset( $_POST['thread_id'] ) ? absint( $_POST['thread_id'] ) : 0;
		$before_id = isset( $_POST['before_id'] ) ? absint( $_POST['before_id'] ) : 0;

		if ( ! $thread_id || ! $before_id ) {
			wp_send_json_error( array( 'message' => __( 'Missing thread.', 'captain-live-chat' ) ) );
		}

		$page = CAPTLC_DB::get_messages_before( $thread_id, $before_id, 50 );

		wp_send_json_success(
			array(
				'messages' => $page['messages'],
				'has_more' => $page['has_more'],
			)
		);
	}

	/**
	 * Generates and returns a CSV of filtered threads + their messages.
	 * The actual CSV-building logic lives in Captain Live Chat Pro
	 * (CAPTLC_Pro_Export) - this is Pro-only, bulk export is not
	 * implemented in the free plugin.
	 *
	 * @return void
	 */
	public function export_history() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) && ! CAPTLC_Roles::user_can( get_current_user_id(), 'export_transcripts' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'captain-live-chat' ) ), 403 );
		}

		if ( ! class_exists( 'CAPTLC_Pro_Export' ) ) {
			wp_send_json_error(
				array(
					'message'      => __( 'Exporting chat history requires Captain Live Chat Pro.', 'captain-live-chat' ),
					'pro_required' => true,
				),
				403
			);
		}

		$args = array(
			'thread_id' => isset( $_POST['thread_id'] ) ? absint( $_POST['thread_id'] ) : 0,
			'search'    => isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '',
			'status'    => isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '',
			'agent'     => isset( $_POST['agent'] ) ? sanitize_text_field( wp_unslash( $_POST['agent'] ) ) : '',
			'topic'     => isset( $_POST['topic'] ) ? sanitize_key( wp_unslash( $_POST['topic'] ) ) : '',
			'date_from' => isset( $_POST['date_from'] ) ? sanitize_text_field( wp_unslash( $_POST['date_from'] ) ) : '',
			'date_to'   => isset( $_POST['date_to'] ) ? sanitize_text_field( wp_unslash( $_POST['date_to'] ) ) : '',
		);

		wp_send_json_success( array( 'csv' => CAPTLC_Pro_Export::build_history_csv( $args ) ) );
	}

	/**
	 * Exports full formatted transcript for a single thread. The actual
	 * transcript-building logic lives in Captain Live Chat Pro
	 * (CAPTLC_Pro_Export) - this is Pro-only in the free plugin.
	 *
	 * @return void
	 */
	public function export_thread_transcript() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) && ! CAPTLC_Roles::user_can( get_current_user_id(), 'export_transcripts' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'captain-live-chat' ) ), 403 );
		}

		if ( ! class_exists( 'CAPTLC_Pro_Export' ) ) {
			wp_send_json_error(
				array(
					'message'      => __( 'Exporting a chat transcript requires Captain Live Chat Pro.', 'captain-live-chat' ),
					'pro_required' => true,
				),
				403
			);
		}

		$thread_id = isset( $_POST['thread_id'] ) ? absint( $_POST['thread_id'] ) : 0;
		if ( ! $thread_id ) {
			wp_send_json_error( array( 'message' => __( 'Missing thread ID.', 'captain-live-chat' ) ) );
		}

		$result = CAPTLC_Pro_Export::build_thread_transcript( $thread_id );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success(
			array(
				'transcript' => $result['transcript'],
				'filename'   => $result['filename'],
				'thread_id'  => $thread_id,
			)
		);
	}
}
