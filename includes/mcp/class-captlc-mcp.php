<?php
/**
 * MCP - main bootstrap.
 *
 * This is the ONLY file the rest of the plugin links to
 * (see includes/class-captlc-plugin-load.php). Everything else the MCP
 * feature needs lives inside includes/mcp/ and is required from here.
 *
 * Built entirely on WordPress core's Abilities API. The plugin now
 * requires WordPress 6.9+ (see readme.txt), so the Abilities API is
 * always present - this file registers abilities unconditionally and
 * carries no old-WP fallback path. This plugin does NOT run its own
 * MCP server and does NOT bundle or instantiate any specific bridge
 * plugin - it only registers Abilities. Any general-purpose MCP bridge
 * the site owner installs separately (the official WordPress MCP
 * Adapter, or any other Abilities-API-aware bridge) discovers and
 * exposes these abilities automatically. That keeps the site owner free
 * to pick/swap bridges, and means this file has no dependency on any one
 * bridge's class names.
 *
 * The AI domain's abilities (captlc/ai-*) are not registered here - they
 * ship with the separate AI Agent add-on, which registers them itself
 * on the same wp_abilities_api_init hook when active.
 *
 * @since   0.0.1
 * @package captain-live-chat
 * @subpackage captain-live-chat/includes/mcp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-captlc-mcp-settings.php';
require_once __DIR__ . '/class-captlc-mcp-categories.php';
require_once __DIR__ . '/class-captlc-mcp-ability-meta.php';
require_once __DIR__ . '/class-captlc-mcp-ajax.php';

require_once __DIR__ . '/abilities/class-captlc-mcp-tools-threads.php';
require_once __DIR__ . '/abilities/class-captlc-mcp-tools-messages.php';

/**
 * Class CAPTLC_MCP
 */
class CAPTLC_MCP {

	/**
	 * Sets up hooks.
	 *
	 * @since 0.0.1
	 */
	public function __construct() {
		// Elementor MCP Composer integration:
		add_filter( 'elementor/mcp/server/tools', array( $this, 'filter_elementor_mcp_tools' ) );
		add_action( 'init', array( $this, 'contribute_to_elementor_registry' ), 5 );

		add_action( 'wp_abilities_api_categories_init', array( 'CAPTLC_MCP_Categories', 'register' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );

		new CAPTLC_MCP_Ajax();
	}

	/**
	 * All registered ability slugs in Captain Live Chat.
	 *
	 * @return string[]
	 */
	public function get_ability_slugs() {
		return array(
			'captlc/diagnose',
			'captlc/threads-list',
			'captlc/threads-get',
			'captlc/threads-close',
			'captlc/threads-reopen',
			'captlc/threads-delete',
			'captlc/threads-assign-agent',
			'captlc/threads-mark-read',
			'captlc/messages-get',
			'captlc/messages-get-older',
			'captlc/messages-send',
			'captlc/messages-delete',
		);
	}

	/**
	 * Filter Elementor MCP Server tools to register Captain Live Chat abilities.
	 *
	 * @param array $tools Existing tools.
	 * @return array
	 */
	public function filter_elementor_mcp_tools( $tools ) {
		if ( ! is_array( $tools ) ) {
			$tools = array();
		}
		return array_values( array_unique( array_merge( $tools, $this->get_ability_slugs() ) ) );
	}

	/**
	 * Contribute ability slugs directly to Elementor's MCP shared Registry if active.
	 *
	 * @return void
	 */
	public function contribute_to_elementor_registry() {
		if ( class_exists( '\Elementor\MCP\Composer\Mcp\Registry' ) ) {
			$registry = \Elementor\MCP\Composer\Mcp\Registry::instance();
			$registry->register_tools( $this->get_ability_slugs() );
		}
	}

	/**
	 * Registers every domain's abilities.
	 *
	 * @return void
	 */
	public function register_abilities() {
		self::register_diagnose();
		CAPTLC_MCP_Tools_Threads::register();
		CAPTLC_MCP_Tools_Messages::register();
	}

	/**
	 * Registers the captlc/diagnose ability.
	 *
	 * @return void
	 */
	public static function register_diagnose() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		wp_register_ability(
			'captlc/diagnose',
			array(
				'label'               => __( 'Diagnose Live Chat System', 'captain-live-chat' ),
				'description'         => __( 'Checks live chat health, active threads count, database tables, and MCP environment status.', 'captain-live-chat' ),
				'category'            => CAPTLC_MCP_Categories::CONVERSATIONS,
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => array( __CLASS__, 'diagnose_system' ),
				'permission_callback' => array( 'CAPTLC_MCP_Settings', 'can_manage' ),
				'meta'                => CAPTLC_MCP_Ability_Meta::build( 'captlc/diagnose', true ),
			)
		);
	}

	/**
	 * Ability: captlc/diagnose
	 *
	 * @param array $input Input arguments.
	 * @return array
	 */
	public static function diagnose_system( $input = array() ) {
		global $wpdb;
		$threads_table  = $wpdb->prefix . 'captlc_threads';
		$messages_table = $wpdb->prefix . 'captlc_messages';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$total_threads  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$threads_table}" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$open_threads   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$threads_table} WHERE status = %s", 'open' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$total_messages = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$messages_table}" );

		return array(
			'plugin'              => 'Captain Live Chat',
			'captlc_version'      => defined( 'CAPTLC_VERSION' ) ? CAPTLC_VERSION : 'unknown',
			'wordpress_version'   => get_bloginfo( 'version' ),
			'php_version'         => phpversion(),
			'memory_limit'        => ini_get( 'memory_limit' ),
			'total_threads'       => $total_threads,
			'open_threads'        => $open_threads,
			'total_messages'      => $total_messages,
			'ai_master_enabled'   => CAPTLC_MCP_Settings::is_master_enabled(),
			'abilities_supported' => self::is_available(),
			'mcp_adapter_active'  => class_exists( 'WP\MCP\Core\McpAdapter' ) || class_exists( 'Easy_MCP_AI' ) || defined( 'EASY_MCP_AI_VERSION' ),
		);
	}

	/**
	 * Whether the Abilities API is present. Kept as a single source of
	 * truth for CAPTLC_MCP_Ajax's response payload; always true now that
	 * the plugin requires WordPress 6.9+, but cheap enough to leave as a
	 * defensive check rather than assume.
	 *
	 * @return bool
	 */
	public static function is_available() {
		return function_exists( 'wp_register_ability' );
	}
}
