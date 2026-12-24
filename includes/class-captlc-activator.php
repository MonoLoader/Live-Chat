<?php
/**
 * Fired during plugin activation.
 *
 * @package captain-live-chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CAPTLC_Activator
 *
 * Handles table creation and default option seeding on activation.
 */
class CAPTLC_Activator {

	/**
	 * Runs on plugin activation.
	 *
	 * @return void
	 */
	public static function activate() {
		self::create_tables();
		self::seed_default_options();
	}

	/**
	 * Runs on plugin deactivation.
	 * Intentionally does not remove tables/data - only the scheduled task,
	 * which would otherwise keep firing with no plugin code to handle it.
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'captlc_schedule_tick' );
		wp_clear_scheduled_hook( 'captlc_retention_purge' );
		wp_unschedule_hook( 'captlc_purge_page_caches' );
		wp_unschedule_hook( 'captlc_telegram_deliver' );
		wp_unschedule_hook( 'captlc_webhooks_deliver' );
	}

	/**
	 * Creates all custom DB tables required by the plugin.
	 *
	 * @return void
	 */
	private static function create_tables() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table_threads       = $wpdb->prefix . 'captlc_threads';
		$table_messages      = $wpdb->prefix . 'captlc_messages';
		$table_agents        = $wpdb->prefix . 'captlc_agents';
		$table_activity      = $wpdb->prefix . 'captlc_activity_log';
		$table_notifications = $wpdb->prefix . 'captlc_notifications';

		$sql_threads = "CREATE TABLE {$table_threads} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			visitor_id VARCHAR(64) NOT NULL,
			visitor_name VARCHAR(191) DEFAULT '' NOT NULL,
			visitor_email VARCHAR(191) DEFAULT '' NOT NULL,
			assigned_agent_id BIGINT UNSIGNED DEFAULT NULL,
			status VARCHAR(20) DEFAULT 'open' NOT NULL,
			source_url TEXT NULL,
			browser VARCHAR(100) DEFAULT '' NOT NULL,
			device VARCHAR(100) DEFAULT '' NOT NULL,
			location VARCHAR(191) DEFAULT '' NOT NULL,
			language VARCHAR(50) DEFAULT '' NOT NULL,
			is_favorite TINYINT(1) DEFAULT 0 NOT NULL,
			is_blocked TINYINT(1) DEFAULT 0 NOT NULL,
			custom_data LONGTEXT NULL,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			reminder_sent_at DATETIME NULL,
			deleted_at DATETIME NULL,
			PRIMARY KEY  (id),
			KEY visitor_id (visitor_id),
			KEY status (status),
			KEY assigned_agent_id (assigned_agent_id),
			KEY deleted_at (deleted_at),
			KEY deleted_updated (deleted_at, updated_at)
		) {$charset_collate};";

		$sql_messages = "CREATE TABLE {$table_messages} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			thread_id BIGINT UNSIGNED NOT NULL,
			sender_type VARCHAR(20) NOT NULL,
			sender_id BIGINT UNSIGNED DEFAULT NULL,
			message LONGTEXT NULL,
			attachment_url TEXT NULL,
			is_read TINYINT(1) DEFAULT 0 NOT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY thread_id (thread_id),
			KEY is_read (is_read),
			KEY thread_sender (thread_id, sender_type)
		) {$charset_collate};";

		$sql_agents = "CREATE TABLE {$table_agents} (
			user_id BIGINT UNSIGNED NOT NULL,
			is_online TINYINT(1) DEFAULT 0 NOT NULL,
			last_active_at DATETIME NULL,
			company_name VARCHAR(191) DEFAULT '' NOT NULL,
			country VARCHAR(2) DEFAULT '' NOT NULL,
			address TEXT NULL,
			preferred_language VARCHAR(10) DEFAULT 'en' NOT NULL,
			availability_mode VARCHAR(20) DEFAULT 'status' NOT NULL,
			PRIMARY KEY  (user_id)
		) {$charset_collate};";

		// Per-thread audit trail: first message, every assignment/reassignment,
		// resolve, and reopen - powers the Inbox "Activity & Tracking" tab.
		$sql_activity = "CREATE TABLE {$table_activity} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			thread_id BIGINT UNSIGNED NOT NULL,
			event_type VARCHAR(30) NOT NULL,
			actor_type VARCHAR(20) NOT NULL,
			actor_id BIGINT UNSIGNED DEFAULT NULL,
			actor_name VARCHAR(191) DEFAULT '' NOT NULL,
			from_value VARCHAR(191) DEFAULT '' NOT NULL,
			to_value VARCHAR(191) DEFAULT '' NOT NULL,
			meta LONGTEXT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY thread_id (thread_id),
			KEY event_type (event_type)
		) {$charset_collate};";

		dbDelta( $sql_threads );
		dbDelta( $sql_messages );
		dbDelta( $sql_agents );
		dbDelta( $sql_activity );

		// Per-user in-app notifications (ticket reassignment, @mentions in
		// Team Notes) - powers the Inbox notification bell.
		$sql_notifications = "CREATE TABLE {$table_notifications} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id BIGINT UNSIGNED NOT NULL,
			type VARCHAR(30) NOT NULL,
			thread_id BIGINT UNSIGNED NOT NULL,
			actor_id BIGINT UNSIGNED DEFAULT NULL,
			actor_name VARCHAR(191) DEFAULT '' NOT NULL,
			message TEXT NULL,
			is_read TINYINT(1) DEFAULT 0 NOT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY user_read (user_id, is_read),
			KEY thread_id (thread_id)
		) {$charset_collate};";

		dbDelta( $sql_notifications );

		update_option( 'captlc_db_version', CAPTLC_DB_VERSION );
	}

	/**
	 * Runs dbDelta again if the stored schema version is behind the current
	 * plugin's expected version - lets already-active installs pick up new
	 * columns without needing to deactivate/reactivate the plugin.
	 *
	 * Guarded by a short-lived transient lock: the Inbox screen fires
	 * several AJAX requests at once on page load, and each of them reaches
	 * this check independently. Without the lock, more than one of them
	 * can see the same stale db_version and run dbDelta() at the same
	 * time, which then issues the same ALTER TABLE twice and fails with a
	 * "Duplicate column/key" fatal error on whichever request loses the
	 * race - even though the schema itself ends up correct either way.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'captlc_db_version' ) === CAPTLC_DB_VERSION ) {
			return;
		}

		if ( get_transient( 'captlc_db_upgrading' ) ) {
			return;
		}
		set_transient( 'captlc_db_upgrading', 1, 60 );

		self::create_tables();

		delete_transient( 'captlc_db_upgrading' );
	}

	/**
	 * Seeds default plugin settings if they do not already exist.
	 *
	 * @return void
	 */
	private static function seed_default_options() {
		if ( false === get_option( 'captlc_settings' ) ) {
			$defaults = array(
				'allowed_roles'          => array( 'administrator' ),
				'allowed_users'          => array(),
				'sound_enabled'          => true,
				'email_notif'            => true,
				'browser_notif'          => true,
				'email_service_enabled'  => true,
				'reminder_email_enabled' => true,
				'reminder_delay_hours'   => 4,
				'offline_message'        => __( 'Leave your message. We\'ll reply soon.', 'captain-live-chat' ),
				'widget_title'           => __( 'Chat with us', 'captain-live-chat' ),
				'poll_interval_ms'       => 3000,
			);

			add_option( 'captlc_settings', $defaults );
		}
	}
}
