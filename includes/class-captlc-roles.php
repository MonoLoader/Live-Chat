<?php
/**
 * Role and user permission handling.
 *
 * @package captain-live-chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CAPTLC_Roles
 *
 * Central place to decide who is allowed to act as a chat agent.
 */
class CAPTLC_Roles {

	/**
	 * Returns all WordPress roles available for selection in settings.
	 *
	 * @return array<string,string> role_slug => role_label
	 */
	public static function get_selectable_roles() {
		if ( ! function_exists( 'get_editable_roles' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}

		$roles  = get_editable_roles();
		$output = array();

		foreach ( $roles as $slug => $role ) {
			$output[ $slug ] = translate_user_role( $role['name'] );
		}

		return $output;
	}

	/**
	 * Returns users list for the "specific users" checkbox list.
	 * Limited to users who can at least read the admin area.
	 *
	 * @return array<int,array{id:int,name:string,email:string,avatar:string}>
	 */
	public static function get_selectable_users() {
		// Capped: loading every user of a membership / shop site into one
		// admin page is slow and exposes far more people than needed.
		$limit = max( 50, (int) apply_filters( 'captlc_selectable_users_limit', 500 ) );

		$users = get_users(
			array(
				'orderby' => 'display_name',
				'order'   => 'ASC',
				'number'  => $limit,
			)
		);

		$output = array();

		foreach ( $users as $user ) {
			$roles    = ! empty( $user->roles ) ? array_values( $user->roles ) : array();
			$output[] = array(
				'id'     => (int) $user->ID,
				'name'   => $user->display_name,
				'email'  => $user->user_email,
				'avatar' => get_avatar_url( $user->ID, array( 'size' => 64 ) ),
				'roles'  => $roles,
			);
		}

		return $output;
	}

	/**
	 * Every user who can act as an agent: members of the allowed roles plus
	 * the specifically allowed users. Queries only those users instead of
	 * loading the whole user table.
	 *
	 * @return WP_User[]
	 */
	public static function get_agent_users() {
		$settings = CAPTLC_Settings::get_settings();
		$roles    = array_values( array_filter( array_map( 'sanitize_key', (array) $settings['allowed_roles'] ) ) );
		$ids      = array_values( array_filter( array_map( 'intval', (array) $settings['allowed_users'] ) ) );
		$users    = array();

		if ( ! empty( $roles ) ) {
			foreach ( get_users(
				array(
					'role__in' => $roles,
					'orderby'  => 'display_name',
					'order'    => 'ASC',
					'number'   => 1000,
				)
			) as $user ) {
				$users[ $user->ID ] = $user;
			}
		}

		if ( ! empty( $ids ) ) {
			foreach ( get_users( array( 'include' => $ids ) ) as $user ) {
				$users[ $user->ID ] = $user;
			}
		}

		return array_values( $users );
	}

	/**
	 * Agent list for non-admin agents: names and avatars only, no emails
	 * or roles of other people.
	 *
	 * @return array<int,array{id:int,name:string,email:string,avatar:string,roles:array}>
	 */
	public static function get_agent_directory() {
		$output = array();

		foreach ( self::get_agent_users() as $user ) {
			$output[] = array(
				'id'     => (int) $user->ID,
				'name'   => $user->display_name,
				'email'  => '',
				'avatar' => get_avatar_url( $user->ID, array( 'size' => 64 ) ),
				'roles'  => array(),
			);
		}

		return $output;
	}

	/**
	 * The plugin pages that are gated behind per-user access (in addition
	 * to the always-available base pages: Inbox, Profile, Documentation,
	 * Help). Keys match the React route slugs used in routes.js /
	 * navigation.jsx and the submenu slugs registered in class-captlc-menu.php.
	 *
	 * @return array<string,string> slug => label
	 */
	public static function get_optional_pages() {
		return array(
			'analytics'       => __( 'Analytics', 'captain-live-chat' ),
			'settings'        => __( 'Settings', 'captain-live-chat' ),
			'ai-settings'     => __( 'AI Agent', 'captain-live-chat' ),
			'widget-settings' => __( 'Chat Widget', 'captain-live-chat' ),
			'canned-replies'  => __( 'Canned Responses', 'captain-live-chat' ),
			'history'         => __( 'History', 'captain-live-chat' ),
			'white-label'     => __( 'White Label', 'captain-live-chat' ),
		);
	}

	/**
	 * Pages that change site-wide configuration. They are always
	 * administrator-only on the server (their AJAX handlers require
	 * manage_options), so they cannot be granted to other agents.
	 *
	 * @return string[]
	 */
	public static function get_admin_only_pages() {
		return array( 'settings', 'ai-settings', 'widget-settings', 'white-label' );
	}

	/**
	 * Optional pages an administrator CAN grant to another agent
	 * (everything except the administrator-only configuration pages).
	 *
	 * @return array<string,string> slug => label
	 */
	public static function get_grantable_pages() {
		return array_diff_key( self::get_optional_pages(), array_flip( self::get_admin_only_pages() ) );
	}

	/**
	 * Single server-side answer to "may this user use this page's data?".
	 * Used by every page-backed AJAX handler so the Team Access page grants
	 * are enforced by the server, not only by the menu.
	 *
	 * @param int    $user_id User ID.
	 * @param string $slug    Page slug, e.g. 'history' or 'analytics'.
	 * @return bool
	 */
	public static function can_access_page( $user_id, $slug ) {
		if ( user_can( $user_id, 'manage_options' ) ) {
			return true;
		}

		if ( in_array( $slug, self::get_admin_only_pages(), true ) ) {
			return false;
		}

		if ( ! self::can_reply( $user_id ) ) {
			return false;
		}

		return in_array( $slug, self::get_user_allowed_pages( $user_id ), true );
	}

	/**
	 * Returns the optional-page slugs a given user is allowed to open.
	 * Admins (manage_options) implicitly get every page, so this is only
	 * meaningful for non-admin agents granted access via the "specific
	 * users" list on the Profile → Team Access screen.
	 *
	 * @param int $user_id WP user ID.
	 * @return array<int,string>
	 */
	public static function get_user_allowed_pages( $user_id ) {
		if ( user_can( $user_id, 'manage_options' ) ) {
			return array_keys( self::get_optional_pages() );
		}

		$settings = CAPTLC_Settings::get_settings();
		$map      = isset( $settings['user_page_access'] ) && is_array( $settings['user_page_access'] ) ? $settings['user_page_access'] : array();
		$pages    = isset( $map[ $user_id ] ) && is_array( $map[ $user_id ] ) ? $map[ $user_id ] : array();

		return array_values( array_intersect( $pages, array_keys( self::get_grantable_pages() ) ) );
	}

	/**
	 * Determines whether a given user is allowed to act as a chat agent.
	 *
	 * @param int $user_id WP user ID (defaults to current user).
	 * @return bool
	 */
	public static function can_reply( $user_id = 0 ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		if ( ! $user_id ) {
			return false;
		}

		$user = get_userdata( $user_id );

		if ( ! $user ) {
			return false;
		}

		// Site administrators can always act as chat agents.
		if ( user_can( $user_id, 'manage_options' ) ) {
			return true;
		}

		$settings = CAPTLC_Settings::get_settings();

		// Specific user override - always wins if listed.
		$allowed_users = ! empty( $settings['allowed_users'] ) && is_array( $settings['allowed_users'] )
			? array_map( 'intval', $settings['allowed_users'] )
			: array();

		if ( in_array( (int) $user_id, $allowed_users, true ) ) {
			return true;
		}

		// Role based check.
		$allowed_roles = ! empty( $settings['allowed_roles'] ) && is_array( $settings['allowed_roles'] )
			? $settings['allowed_roles']
			: array( 'administrator' );

		foreach ( (array) $user->roles as $role ) {
			if ( in_array( $role, $allowed_roles, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The individual actions a non-admin agent can be granted or denied on
	 * the Profile → Team Access screen, in addition to the base "can reply"
	 * gate above. This is the single place to register a new permission -
	 * add a slug/label pair here, then gate the relevant ajax handler(s)
	 * with CAPTLC_Roles::user_can( $user_id, 'your_new_slug' ); nothing
	 * else needs to change (the Team Access UI and storage are generic).
	 *
	 * @return array<string,string> slug => label
	 */
	public static function get_optional_actions() {
		return array(
			'resolve_reopen'        => __( 'Resolve & reopen conversations', 'captain-live-chat' ),
			'assign_tickets'        => __( 'Assign conversations to other agents', 'captain-live-chat' ),
			'delete_messages'       => __( 'Delete messages', 'captain-live-chat' ),
			'delete_conversations'  => __( 'Permanently delete conversations', 'captain-live-chat' ),
			'manage_canned_replies' => __( 'Create & edit canned responses', 'captain-live-chat' ),
			'manage_tags_notes'     => __( 'Manage tags & internal notes', 'captain-live-chat' ),
			'export_transcripts'    => __( 'Export chat history & transcripts', 'captain-live-chat' ),
		);
	}

	/**
	 * Returns the action-permission slugs a given user is allowed to
	 * perform. Admins (manage_options) implicitly get every action; for
	 * everyone else this reflects what was granted on Profile → Team
	 * Access (defaults to none until explicitly turned on).
	 *
	 * @param int $user_id WP user ID.
	 * @return array<int,string>
	 */
	public static function get_user_allowed_actions( $user_id ) {
		if ( user_can( $user_id, 'manage_options' ) ) {
			return array_keys( self::get_optional_actions() );
		}

		$settings = CAPTLC_Settings::get_settings();
		$map      = isset( $settings['user_action_permissions'] ) && is_array( $settings['user_action_permissions'] ) ? $settings['user_action_permissions'] : array();
		$actions  = isset( $map[ $user_id ] ) && is_array( $map[ $user_id ] ) ? $map[ $user_id ] : array();

		return array_values( array_intersect( $actions, array_keys( self::get_optional_actions() ) ) );
	}

	/**
	 * Single generic check for one action-level permission - the method
	 * every ajax handler should call to gate a specific action (as
	 * opposed to can_reply(), which only gates base inbox access).
	 * Admins always pass; other agents need can_reply() PLUS this
	 * specific action granted on Team Access.
	 *
	 * @param int    $user_id WP user ID.
	 * @param string $action  One of the slugs from get_optional_actions().
	 * @return bool
	 */
	public static function user_can( $user_id, $action ) {
		if ( user_can( $user_id, 'manage_options' ) ) {
			return true;
		}

		if ( ! self::can_reply( $user_id ) ) {
			return false;
		}

		return in_array( $action, self::get_user_allowed_actions( $user_id ), true );
	}
}
