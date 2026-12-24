<?php
/**
 * MCP - Abilities API category registration. Categories must exist
 * before any ability in them is registered.
 *
 * @package captain-live-chat
 * @subpackage captain-live-chat/includes/mcp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CAPTLC_MCP_Categories
 */
class CAPTLC_MCP_Categories {

	const CONVERSATIONS = 'captlc-conversations';
	const AI            = 'captlc-ai';

	/**
	 * Registers all ability categories used by this plugin.
	 *
	 * @return void
	 */
	public static function register() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		wp_register_ability_category(
			self::CONVERSATIONS,
			array(
				'label'       => __( 'Conversations', 'captain-live-chat' ),
				'description' => __( 'Chat threads and messages.', 'captain-live-chat' ),
			)
		);

		wp_register_ability_category(
			self::AI,
			array(
				'label'       => __( 'AI & Automation', 'captain-live-chat' ),
				'description' => __( 'AI auto-reply engine and automated chat agents.', 'captain-live-chat' ),
			)
		);
	}
}
