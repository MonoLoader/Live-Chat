<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * Removes ALL plugin-created database tables, options, notes, tags,
 * scheduled tasks, transients and uploaded chat attachments so that no
 * orphaned data is left behind after the plugin is deleted.
 *
 * This file is ONLY executed when the admin clicks "Delete" on the
 * Plugins screen, NOT on deactivation.
 *
 * @package captain-live-chat
 * @link    https://developer.wordpress.org/plugins/plugin-basics/uninstall-methods/
 */

// Exit if called directly (WordPress sets WP_UNINSTALL_PLUGIN on uninstall).
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Removes the plugin's data for ONE site. Runs once on a normal install and
 * once per site when a multisite network deletes the plugin.
 *
 * @return void
 */
function captlc_uninstall_site() {
	global $wpdb;

	// Read the "Settings > Uninstall" preferences before touching anything.
	// Both toggles live inside the captlc_settings option itself, so they must
	// be read first - deleting that option later would destroy the very flags
	// being checked.
	$settings                       = get_option( 'captlc_settings', array() );
	$delete_data_on_uninstall       = ! empty( $settings['delete_data_on_uninstall'] );
	$preserve_settings_on_uninstall = ! empty( $settings['preserve_settings_on_uninstall'] );

	// The scheduled tasks are always removed - they do nothing without the plugin.
	wp_clear_scheduled_hook( 'captlc_schedule_tick' );
	wp_clear_scheduled_hook( 'captlc_retention_purge' );
	wp_unschedule_hook( 'captlc_purge_page_caches' );
	wp_unschedule_hook( 'captlc_telegram_deliver' );
	wp_unschedule_hook( 'captlc_webhooks_deliver' );

	// Secrets are ALWAYS removed, whatever the "delete data" toggle says:
	// saved AI provider keys and the knowledge base must never be left behind
	// in the database after the plugin is deleted.
	foreach ( array( 'captlc_ai_providers', 'captlc_ai_knowledge', 'captlc_ai_last_error', 'captlc_ai_kb_lock', 'captlc_telegram', 'captlc_webhooks' ) as $secret_option ) {
		delete_option( $secret_option );
	}

	// Nothing else to do if the admin never opted in to deletion.
	if ( ! $delete_data_on_uninstall ) {
		return;
	}

	// Delete uploaded chat attachments. They live in the plugin's own
	// folder (uploads/captlc-chat); files uploaded by older versions sit in
	// the normal dated uploads folders and are found through the message
	// table. Runs BEFORE the messages table is dropped. Only files inside
	// the uploads directory are touched.
	$uploads     = wp_get_upload_dir();
	$upload_base = isset( $uploads['baseurl'] ) ? trailingslashit( $uploads['baseurl'] ) : '';
	$upload_dir  = isset( $uploads['basedir'] ) ? realpath( $uploads['basedir'] ) : false;
	$messages    = $wpdb->prefix . 'captlc_messages';

	if ( $upload_base && $upload_dir ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- one-off uninstall query on our own table.
		$attachment_urls = $wpdb->get_col( "SELECT DISTINCT attachment_url FROM `{$messages}` WHERE attachment_url IS NOT NULL AND attachment_url <> ''" );

		foreach ( (array) $attachment_urls as $url ) {
			if ( 0 !== strpos( $url, $upload_base ) ) {
				continue;
			}

			$relative = ltrim( rawurldecode( substr( $url, strlen( $upload_base ) ) ), '/' );

			if ( false !== strpos( $relative, '..' ) ) {
				continue;
			}

			$file = realpath( $upload_dir . '/' . $relative );

			// realpath() resolves any ../ tricks; the file must still sit inside uploads.
			if ( ! $file || 0 !== strpos( $file, $upload_dir . DIRECTORY_SEPARATOR ) || ! is_file( $file ) ) {
				continue;
			}

			$in_chat_folder = 0 === strpos( $file, $upload_dir . DIRECTORY_SEPARATOR . 'captlc-chat' . DIRECTORY_SEPARATOR );

			// Legacy files: only those carrying the plugin's random filename prefix.
			if ( $in_chat_folder || preg_match( '/^[A-Za-z0-9]{12}-/', basename( $file ) ) ) {
				wp_delete_file( $file );
			}
		}

		// The plugin's own attachment folder: remove whatever is left.
		$chat_dir = $upload_dir . DIRECTORY_SEPARATOR . 'captlc-chat';

		if ( is_dir( $chat_dir ) ) {
			foreach ( (array) glob( $chat_dir . DIRECTORY_SEPARATOR . '*' ) as $leftover ) {
				if ( is_file( $leftover ) ) {
					wp_delete_file( $leftover );
				}
			}

			@rmdir( $chat_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- plain empty-folder cleanup; failure is harmless.
		}
	}

	// Drop custom tables.
	$tables = array(
		$wpdb->prefix . 'captlc_threads',
		$wpdb->prefix . 'captlc_messages',
		$wpdb->prefix . 'captlc_agents',
		$wpdb->prefix . 'captlc_activity_log',
		$wpdb->prefix . 'captlc_notifications',
	);

	foreach ( $tables as $table ) {
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $table ) . '`' );
	}

	// Remove plugin options. Includes options written by Captain Live Chat Pro
	// (AI settings, white label) since they are useless without this plugin.
	$options = array(
		'captlc_settings',
		'captlc_canned_replies',
		'captlc_widget_design',
		'captlc_agent_schedule',
		'captlc_tags',
		'captlc_faqs',
		'captlc_mcp_settings',
		'captlc_db_version',
		'captlc_white_label_name',
		'captlc_white_label_desc',
		'captlc_white_label_author',
		'captlc_white_label_author_url',
		'captlc_white_label_logo_url',
		'captlc_white_label_hide_products',
		'captlc_white_label_hide_docs',
		'captlc_white_label_custom_docs_url',
		'captlc_white_label_hide_help',
		'captlc_white_label_custom_help_url',
		'captlc_white_label_hide_version',
		'captlc_white_label_show_branding',
		'captlc_white_label_branding_text',
		'captlc_white_label_branding_url',
		'captlc_white_label_admin_footer',
		'captlc_blocked_emails',
		'captlc_blocked_ip_hashes',
		'captlc_ai_general',
		'captlc_install_time',
		'captlc_rating_submitted',
		'captlc_rating_dismissed_later',
		'captlc_rating_dismissed_never',
		'captlc_rating_dismissed_version',
	);

	// "Preserve Settings on Uninstall" overrides deletion of captlc_settings
	// specifically, so allowed roles/notification preferences etc. survive a
	// future reinstall even though everything else (threads, messages, canned
	// replies...) is still wiped.
	if ( $preserve_settings_on_uninstall ) {
		$options = array_diff( $options, array( 'captlc_settings' ) );
	}

	foreach ( $options as $option ) {
		delete_option( $option );
		// Also remove from the site options table in multisite installs.
		delete_site_option( $option );
	}

	// Per-thread options (internal notes and thread tags): one option per
	// conversation, named captlc_notes_{id} / captlc_thread_tags_{id}.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query(
		"DELETE FROM {$wpdb->options}
		 WHERE option_name LIKE 'captlc\\_notes\\_%'
		    OR option_name LIKE 'captlc\\_thread\\_tags\\_%'"
	);

	// Clear all plugin transients (rate limits, typing flags, upload counters,
	// upgrade lock). They follow the pattern captlc_* - deleted with a LIKE
	// query rather than iterating, since there can be many.
	$wpdb->query(
		"DELETE FROM {$wpdb->options}
		 WHERE option_name LIKE '\\_transient\\_captlc\\_%'
		    OR option_name LIKE '\\_transient\\_timeout\\_captlc\\_%'"
	);

	// Delete plugin user meta.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query(
		"DELETE FROM {$wpdb->usermeta}
		 WHERE meta_key = 'captlc_mcp_test_completed'"
	);
}

if ( is_multisite() ) {
	// Tables and options are per site: clean every site of the network.
	$captlc_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $captlc_site_ids as $captlc_site_id ) {
		switch_to_blog( $captlc_site_id );
		captlc_uninstall_site();
		restore_current_blog();
	}

	global $wpdb;
	$wpdb->query(
		"DELETE FROM {$wpdb->sitemeta}
		 WHERE meta_key LIKE '\\_site\\_transient\\_captlc\\_%'
		    OR meta_key LIKE '\\_site\\_transient\\_timeout\\_captlc\\_%'"
	);
} else {
	captlc_uninstall_site();
}
