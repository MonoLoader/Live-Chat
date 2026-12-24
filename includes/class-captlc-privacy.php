<?php
/**
 * GDPR / Privacy Policy, Exporter, and Eraser integration.
 *
 * @package captain-live-chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CAPTLC_Privacy
 */
class CAPTLC_Privacy {

	/**
	 * Registers privacy hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'add_privacy_policy_content' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	/**
	 * Adds suggested text to the WordPress Privacy Policy Guide.
	 *
	 * @return void
	 */
	public static function add_privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content = sprintf(
			'<h2>%1$s</h2>' .
			'<p>%2$s</p>' .
			'<h3>%3$s</h3>' .
			'<p>%4$s</p>' .
			'<h3>%5$s</h3>' .
			'<p>%6$s</p>',
			esc_html__( 'What Personal Data Captain Live Chat Collects and Why', 'captain-live-chat' ),
			esc_html__( 'When visitors use our live chat widget, Captain Live Chat collects the information provided during the chat session, including visitor name, email address, message contents, and uploaded attachments. Technical connection details (such as browser type, operating system, approximate location from language/locale, and referrer URL) may also be logged to help support agents diagnose issues.', 'captain-live-chat' ),
			esc_html__( 'Data Storage & Third Parties', 'captain-live-chat' ),
			esc_html__( 'Captain Live Chat is 100% self-hosted on your WordPress server. All conversations, messages, and files are stored directly in your site database and uploads directory. No chat data, visitor profiles, or analytics are sent to external third-party servers or subscription cloud services.', 'captain-live-chat' ),
			esc_html__( 'Data Retention & Rights', 'captain-live-chat' ),
			esc_html__( 'Chat transcripts are retained for customer support history and audit purposes. Site administrators can configure automated data retention rules or permanently delete individual conversations. Visitors may request an export or erasure of their personal chat history via standard WordPress personal data export and erasure tools.', 'captain-live-chat' )
		);

		wp_add_privacy_policy_content( __( 'Captain Live Chat', 'captain-live-chat' ), $content );
	}

	/**
	 * Registers the personal data exporter.
	 *
	 * @param array $exporters Registered exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['captain-live-chat'] = array(
			'exporter_friendly_name' => __( 'Captain Live Chat Conversations', 'captain-live-chat' ),
			'callback'               => array( __CLASS__, 'export_personal_data' ),
		);
		return $exporters;
	}

	/**
	 * Exports personal data associated with an email address.
	 *
	 * @param string $email_address Email address to export.
	 * @param int    $page          Pagination page.
	 * @return array
	 */
	public static function export_personal_data( $email_address, $page = 1 ) {
		global $wpdb;

		$email_address = sanitize_email( $email_address );
		$page          = absint( $page );
		$limit         = 50;
		$offset        = ( $page - 1 ) * $limit;

		$threads_table  = CAPTLC_DB::threads_table();
		$messages_table = CAPTLC_DB::messages_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$threads = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$threads_table} WHERE visitor_email = %s ORDER BY created_at ASC LIMIT %d OFFSET %d",
				$email_address,
				$limit,
				$offset
			)
		);

		$export_items = array();

		if ( ! empty( $threads ) ) {
			foreach ( $threads as $thread ) {
				$thread_id = (int) $thread->id;

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$messages = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT sender_type, message, attachment_url, created_at FROM {$messages_table} WHERE thread_id = %d ORDER BY created_at ASC",
						$thread_id
					)
				);

				$messages_transcript = array();
				if ( ! empty( $messages ) ) {
					foreach ( $messages as $msg ) {
						$line = sprintf( '[%s] (%s): %s', $msg->created_at, $msg->sender_type, $msg->message );
						if ( ! empty( $msg->attachment_url ) ) {
							/* translators: %s: attachment URL */
							$line .= ' ' . sprintf( __( '[Attachment: %s]', 'captain-live-chat' ), $msg->attachment_url );
						}
						$messages_transcript[] = $line;
					}
				}

				$data = array(
					array(
						'name'  => __( 'Conversation ID', 'captain-live-chat' ),
						'value' => $thread->id,
					),
					array(
						'name'  => __( 'Visitor Name', 'captain-live-chat' ),
						'value' => $thread->visitor_name,
					),
					array(
						'name'  => __( 'Visitor Email', 'captain-live-chat' ),
						'value' => $thread->visitor_email,
					),
					array(
						'name'  => __( 'Status', 'captain-live-chat' ),
						'value' => $thread->status,
					),
					array(
						'name'  => __( 'Started At', 'captain-live-chat' ),
						'value' => $thread->created_at,
					),
					array(
						'name'  => __( 'Browser / Device', 'captain-live-chat' ),
						'value' => trim( $thread->browser . ' ' . $thread->device ),
					),
					array(
						'name'  => __( 'Source URL', 'captain-live-chat' ),
						'value' => $thread->source_url,
					),
					array(
						'name'  => __( 'Transcript', 'captain-live-chat' ),
						'value' => implode( "\n", $messages_transcript ),
					),
				);

				$export_items[] = array(
					'group_id'    => 'captain-live-chat-threads',
					'group_label' => __( 'Captain Live Chat Conversations', 'captain-live-chat' ),
					'item_id'     => 'captlc-thread-' . $thread->id,
					'data'        => $data,
				);
			}
		}

		$done = count( $threads ) < $limit;

		return array(
			'data' => $export_items,
			'done' => $done,
		);
	}

	/**
	 * Registers the personal data eraser.
	 *
	 * @param array $erasers Registered erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['captain-live-chat'] = array(
			'eraser_friendly_name' => __( 'Captain Live Chat Conversations', 'captain-live-chat' ),
			'callback'             => array( __CLASS__, 'erase_personal_data' ),
		);
		return $erasers;
	}

	/**
	 * Erases personal data associated with an email address.
	 *
	 * @param string $email_address Email address to erase.
	 * @param int    $page          Pagination page.
	 * @return array
	 */
	public static function erase_personal_data( $email_address, $page = 1 ) {
		global $wpdb;

		$email_address = sanitize_email( $email_address );
		$page          = absint( $page );
		$limit         = 50;
		$offset        = ( $page - 1 ) * $limit;

		$threads_table  = CAPTLC_DB::threads_table();
		$messages_table = CAPTLC_DB::messages_table();
		$activity_table = CAPTLC_DB::activity_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$thread_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$threads_table} WHERE visitor_email = %s ORDER BY id ASC LIMIT %d OFFSET %d",
				$email_address,
				$limit,
				$offset
			)
		);

		$items_removed  = 0;
		$items_retained = 0;
		$messages       = array();

		if ( ! empty( $thread_ids ) ) {
			foreach ( $thread_ids as $tid ) {
				$tid = (int) $tid;

				// Delete messages.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->delete( $messages_table, array( 'thread_id' => $tid ), array( '%d' ) );

				// Delete activity logs.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->delete( $activity_table, array( 'thread_id' => $tid ), array( '%d' ) );

				// Hard delete thread.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$deleted = $wpdb->delete( $threads_table, array( 'id' => $tid ), array( '%d' ) );

				if ( $deleted ) {
					$items_removed++;
				} else {
					$items_retained++;
					$messages[] = sprintf(
						/* translators: %d: thread ID */
						__( 'Could not delete conversation #%d.', 'captain-live-chat' ),
						$tid
					);
				}
			}
		}

		$done = count( $thread_ids ) < $limit;

		return array(
			'items_removed'  => $items_removed,
			'items_retained' => $items_retained,
			'messages'       => $messages,
			'done'           => $done,
		);
	}
}
