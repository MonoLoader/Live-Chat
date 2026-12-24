<?php
/**
 * Analytics - all stats queries for the Analytics Dashboard.
 *
 * @package captain-live-chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CAPTLC_Analytics
 */
class CAPTLC_Analytics {

	/**
	 * Registers AJAX hooks.
	 *
	 * @return void
	 */
	public function __construct() {
		add_action( 'wp_ajax_captlc_get_analytics', array( $this, 'get_analytics' ) );
	}

	/**
	 * Returns all analytics data in one call.
	 *
	 * @return void
	 */
	public function get_analytics() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );

		if ( ! CAPTLC_Roles::can_access_page( get_current_user_id(), 'analytics' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'captain-live-chat' ) ), 403 );
		}

		$range = isset( $_POST['range'] ) ? sanitize_key( $_POST['range'] ) : 'week';
		if ( ! in_array( $range, array( 'week', 'month', 'year' ), true ) ) {
			$range = 'week';
		}

		$status_ratio   = self::get_status_ratio();
		$total_resolved = $status_ratio['closed'];
		$total_all      = $status_ratio['open'] + $status_ratio['closed'];
		$resolution_pct = $total_all > 0 ? round( ( $total_resolved / $total_all ) * 100, 1 ) : 100;

		$response_secs = self::get_avg_response_time();

		wp_send_json_success(
			array(
				'totals'          => self::get_totals(),
				'hourly'          => self::get_hourly_distribution(),
				'agent_stats'     => self::get_agent_stats(),
				'status_ratio'    => $status_ratio,
				'response_time'   => $response_secs,
				'resolution_rate' => $resolution_pct,
				// Visitor satisfaction (CSAT) rating provided by Pro survey module if active.
				'csat'            => apply_filters( 'captlc_analytics_csat', null, $range ),
				'topics'          => self::get_topic_distribution(),
				'trend'           => self::get_trend( $range ),
				'range'           => $range,
			)
		);
	}

	/**
	 * Returns chat counts for today, this week, and this month.
	 *
	 * @return array
	 */
	private static function get_totals() {
		global $wpdb;
		$t = CAPTLC_DB::threads_table();

		$today       = current_time( 'Y-m-d' );
		$week_start  = gmdate( 'Y-m-d', strtotime( 'monday this week', current_datetime()->getTimestamp() ) );
		$month_start = current_time( 'Y-m' ) . '-01';

		return array(
			'today' => (int) $wpdb->get_var(
				$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT COUNT(*) FROM {$t} WHERE DATE(created_at) = %s",
					$today
				)
			),
			'week'  => (int) $wpdb->get_var(
				$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT COUNT(*) FROM {$t} WHERE created_at >= %s",
					$week_start
				)
			),
			'month' => (int) $wpdb->get_var(
				$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT COUNT(*) FROM {$t} WHERE created_at >= %s",
					$month_start
				)
			),
			'total' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t}" ), // phpcs:ignore
		);
	}

	/**
	 * Returns message count grouped by hour of day (0–23) for the last 30 days.
	 *
	 * @return array<int,int> hour => count
	 */
	private static function get_hourly_distribution() {
		global $wpdb;
		$m   = CAPTLC_DB::messages_table();
		$ago = gmdate( 'Y-m-d H:i:s', strtotime( '-30 days', current_datetime()->getTimestamp() ) );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT HOUR(created_at) AS h, COUNT(*) AS cnt FROM {$m} WHERE created_at >= %s GROUP BY h ORDER BY h ASC",
				$ago
			)
		);

		$result = array_fill( 0, 24, 0 );
		foreach ( $rows as $row ) {
			$result[ (int) $row->h ] = (int) $row->cnt;
		}

		return $result;
	}

	/**
	 * Returns per-agent reply counts for all time.
	 *
	 * @return array
	 */
	private static function get_agent_stats() {
		global $wpdb;
		$m = CAPTLC_DB::messages_table();

		$rows = $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT sender_id, COUNT(*) AS replies FROM {$m} WHERE sender_type = 'agent' AND sender_id > 0 GROUP BY sender_id ORDER BY replies DESC LIMIT 10"
		);

		$result = array();
		foreach ( $rows as $row ) {
			$user     = get_userdata( $row->sender_id );
			$result[] = array(
				'id'      => (int) $row->sender_id,
				'name'    => $user ? $user->display_name : __( 'Unknown', 'captain-live-chat' ),
				'replies' => (int) $row->replies,
			);
		}

		return $result;
	}

	/**
	 * Returns count of open vs closed threads.
	 *
	 * @return array
	 */
	private static function get_status_ratio() {
		global $wpdb;
		$t = CAPTLC_DB::threads_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( "SELECT status, COUNT(*) AS cnt FROM {$t} GROUP BY status" );

		$result = array(
			'open'   => 0,
			'closed' => 0,
		);
		foreach ( $rows as $row ) {
			if ( isset( $result[ $row->status ] ) ) {
				$result[ $row->status ] = (int) $row->cnt;
			}
		}

		return $result;
	}

	/**
	 * Calculates average first-response time in seconds (agent's first reply - visitor's first message).
	 *
	 * @return int Seconds, or 0 if no data.
	 */
	private static function get_avg_response_time() {
		global $wpdb;
		$m   = CAPTLC_DB::messages_table();
		$t   = CAPTLC_DB::threads_table();
		$ago = gmdate( 'Y-m-d H:i:s', strtotime( '-30 days', current_datetime()->getTimestamp() ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$threads = $wpdb->get_col(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix, not user input; all bound values are still parameterised.
				"SELECT id FROM {$t} WHERE created_at >= %s AND status = 'closed'",
				$ago
			)
		);

		if ( empty( $threads ) ) {
			return 0;
		}

		$diffs = array();
		foreach ( $threads as $tid ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$visitor_first = $wpdb->get_var(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix, not user input; all bound values are still parameterised.
					"SELECT created_at FROM {$m} WHERE thread_id = %d AND sender_type = 'visitor' ORDER BY id ASC LIMIT 1",
					$tid
				)
			);
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$agent_first = $wpdb->get_var(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix, not user input; all bound values are still parameterised.
					"SELECT created_at FROM {$m} WHERE thread_id = %d AND sender_type = 'agent' ORDER BY id ASC LIMIT 1",
					$tid
				)
			);

			if ( $visitor_first && $agent_first ) {
				$diff = strtotime( $agent_first ) - strtotime( $visitor_first );
				if ( $diff > 0 && $diff < 86400 ) {
					$diffs[] = $diff;
				}
			}
		}

		return empty( $diffs ) ? 0 : (int) ( array_sum( $diffs ) / count( $diffs ) );
	}

	/**
	 * Returns chat volume over time for the requested range - used by the
	 * "Week / Month / Year" toggle on the Analytics page.
	 *
	 * @param string $range One of 'week' (7 days), 'month' (30 days), or 'year' (12 months).
	 * @return array label => count, oldest first.
	 */
	private static function get_trend( $range ) {
		global $wpdb;
		$t = CAPTLC_DB::threads_table();

		if ( 'year' === $range ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix, not user input.
					"SELECT DATE_FORMAT(created_at, '%%Y-%%m') AS d, COUNT(*) AS cnt FROM {$t} WHERE created_at >= %s GROUP BY d ORDER BY d ASC",
					gmdate( 'Y-m-01', strtotime( '-11 months', current_datetime()->getTimestamp() ) )
				)
			);

			$result = array();
			$by_key = array();
			for ( $i = 11; $i >= 0; $i-- ) {
				$ts                               = strtotime( "-{$i} months", current_datetime()->getTimestamp() );
				$key                              = gmdate( 'Y-m', $ts );
				$result[ gmdate( 'M \'y', $ts ) ] = 0;
				$by_key[ $key ]                   = gmdate( 'M \'y', $ts ); // phpcs:ignore Squiz.PHP.DisallowMultipleAssignments.Found
			}
			foreach ( $rows as $row ) {
				if ( isset( $by_key[ $row->d ] ) ) {
					$result[ $by_key[ $row->d ] ] = (int) $row->cnt;
				}
			}
			return $result;
		}

		$days = 'month' === $range ? 29 : 6;
		$ago  = gmdate( 'Y-m-d', strtotime( "-{$days} days", current_datetime()->getTimestamp() ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix, not user input.
				"SELECT DATE(created_at) AS d, COUNT(*) AS cnt FROM {$t} WHERE DATE(created_at) >= %s GROUP BY d ORDER BY d ASC",
				$ago
			)
		);

		$result = array();
		$by_key = array();
		for ( $i = $days; $i >= 0; $i-- ) {
			$ts               = strtotime( "-{$i} days", current_datetime()->getTimestamp() );
			$key              = gmdate( 'Y-m-d', $ts );
			$label            = gmdate( 'D j', $ts );
			$result[ $label ] = 0;
			$by_key[ $key ]   = $label;
		}
		foreach ( $rows as $row ) {
			if ( isset( $by_key[ $row->d ] ) ) {
				$result[ $by_key[ $row->d ] ] = (int) $row->cnt;
			}
		}

		return $result;
	}

	/**
	 * Returns topic distribution based on thread topics or message keywords.
	 *
	 * @return array List of topics with id, label, count, percentage, and color.
	 */
	private static function get_topic_distribution() {
		global $wpdb;
		$m = CAPTLC_DB::messages_table();
		$t = CAPTLC_DB::threads_table();

		$topics = array(
			'tech'    => array(
				'label'    => __( 'Technical Support', 'captain-live-chat' ),
				'keywords' => array( 'bug', 'error', 'issue', 'problem', 'fail', 'broken', 'slow', 'crash', 'not working', 'install', 'update', 'help' ),
				'count'    => 0,
				'color'    => '#6366f1',
			),
			'billing' => array(
				'label'    => __( 'Pricing & Billing', 'captain-live-chat' ),
				'keywords' => array( 'price', 'pricing', 'bill', 'billing', 'invoice', 'payment', 'refund', 'cost', 'charge', 'subscription', 'plan', 'discount' ),
				'count'    => 0,
				'color'    => '#10b981',
			),
			'order'   => array(
				'label'    => __( 'Order & Shipping', 'captain-live-chat' ),
				'keywords' => array( 'order', 'shipping', 'track', 'delivery', 'status', 'dispatch', 'courier', 'package', 'return' ),
				'count'    => 0,
				'color'    => '#f59e0b',
			),
			'account' => array(
				'label'    => __( 'Account & Access', 'captain-live-chat' ),
				'keywords' => array( 'login', 'password', 'account', 'sign in', 'signup', 'reset', 'email', 'profile', 'auth', 'security' ),
				'count'    => 0,
				'color'    => '#ec4899',
			),
			'general' => array(
				'label'    => __( 'General Inquiries', 'captain-live-chat' ),
				'keywords' => array( 'info', 'question', 'contact', 'hello', 'hi', 'feature', 'demo', 'services', 'feedback' ),
				'count'    => 0,
				'color'    => '#3b82f6',
			),
		);

		// Sample recent visitor messages to analyze topics.
		$messages = $wpdb->get_col(
			"SELECT LOWER(message) FROM {$m} WHERE sender_type = 'visitor' ORDER BY id DESC LIMIT 500" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix; no user input.
		);

		$matched_total = 0;
		if ( ! empty( $messages ) ) {
			foreach ( $messages as $body ) {
				if ( empty( $body ) ) {
					continue;
				}
				$found = false;
				foreach ( $topics as $key => &$data ) {
					foreach ( $data['keywords'] as $kw ) {
						if ( false !== strpos( $body, $kw ) ) {
							++$data['count'];
							++$matched_total;
							$found = true;
							break;
						}
					}
					if ( $found ) {
						break;
					}
				}
				unset( $data );
				if ( ! $found ) {
					++$topics['general']['count'];
					++$matched_total;
				}
			}
		}

		// No fabricated fallback here - an empty/all-zero list is a real,
		// honest signal (no visitor messages classified yet) and the caller
		// renders a "no data yet" state for it instead of a chart.

		$result = array();
		foreach ( $topics as $key => $data ) {
			$pct      = $matched_total > 0 ? round( ( $data['count'] / $matched_total ) * 100, 1 ) : 0;
			$result[] = array(
				'id'         => $key,
				'label'      => $data['label'],
				'count'      => $data['count'],
				'percentage' => $pct,
				'color'      => $data['color'],
			);
		}

		usort(
			$result,
			function ( $a, $b ) {
				return $b['count'] - $a['count'];
			}
		);

		return $result;
	}
}
