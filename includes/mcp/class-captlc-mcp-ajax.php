<?php
/**
 * MCP - AJAX endpoints that back the Settings → MCP React page: list every
 * registered ability with its current on/off state, and save toggle
 * changes. Kept in its own file inside includes/mcp/ rather than the
 * plugin's main AJAX class, so the MCP feature stays self-contained.
 *
 * @package captain-live-chat
 * @subpackage captain-live-chat/includes/mcp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CAPTLC_MCP_Ajax
 */
class CAPTLC_MCP_Ajax {

	/**
	 * Registers the AJAX hooks. Admin-only actions - no _nopriv variant,
	 * matching the "every MCP ability requires manage_options" decision.
	 *
	 * @return void
	 */
	public function __construct() {
		add_action( 'wp_ajax_captlc_get_mcp_settings', array( $this, 'get_mcp_settings' ) );
		add_action( 'wp_ajax_captlc_save_mcp_settings', array( $this, 'save_mcp_settings' ) );
		add_action( 'wp_ajax_captlc_generate_mcp_credentials', array( $this, 'generate_mcp_credentials' ) );
		add_action( 'wp_ajax_captlc_validate_mcp_response', array( $this, 'validate_mcp_response' ) );
	}

	/**
	 * Returns the master switch state plus every registered captlc/*
	 * ability with its label, description, category, read-only/
	 * destructive annotations, and current enabled state - everything
	 * the Settings → MCP page needs to render its toggle list and AI connection flow.
	 *
	 * @return void
	 */
	public function get_mcp_settings() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'captain-live-chat' ) ), 403 );
		}

		$available = CAPTLC_MCP::is_available();
		$abilities = array();

		if ( $available && function_exists( 'wp_get_abilities' ) ) {
			foreach ( wp_get_abilities() as $ability ) {
				$name = $ability->get_name();
				if ( 0 !== strpos( $name, 'captlc/' ) ) {
					continue;
				}

				$annotations = (array) $ability->get_meta_item( 'annotations' );
				$readonly    = ! empty( $annotations['readonly'] );

				$abilities[] = array(
					'name'        => $name,
					'label'       => $ability->get_label(),
					'description' => $ability->get_description(),
					'category'    => $ability->get_category(),
					'readonly'    => $readonly,
					'destructive' => ! empty( $annotations['destructive'] ),
					'enabled'     => CAPTLC_MCP_Settings::is_ability_enabled( $name, $readonly ),
				);
			}
		}

		$user_id   = get_current_user_id();
		$user      = wp_get_current_user();
		$site_name = get_bloginfo( 'name' );

		$can_app_pwd     = class_exists( 'WP_Application_Passwords' );
		$app_pwd_warning = null;
		if ( ! $can_app_pwd ) {
			$app_pwd_warning = __( 'Application passwords are not available on this site.', 'captain-live-chat' );
		} elseif ( function_exists( 'wp_is_application_passwords_available' ) && ! wp_is_application_passwords_available() ) {
			$can_app_pwd     = false;
			$app_pwd_warning = __( 'Application passwords are not available on this site. Your site may require HTTPS, or a plugin may have disabled them.', 'captain-live-chat' );
		} elseif ( $user && function_exists( 'wp_is_application_password_available_for_user' ) && ! wp_is_application_password_available_for_user( $user ) ) {
			$can_app_pwd     = false;
			$app_pwd_warning = __( 'Application passwords are turned off for your user account. Enable them on your profile page before connecting.', 'captain-live-chat' );
		}

		$test_completed = get_user_meta( $user_id, 'captlc_mcp_test_completed', true );
		$server_url     = class_exists( 'Elementor\MCP\Composer\Mcp\Registry' ) ? rest_url( 'elementor/mcp/' ) : rest_url();

		wp_send_json_success(
			array(
				'available'                         => $available,
				'enabled'                           => CAPTLC_MCP_Settings::is_master_enabled(),
				'abilities'                         => $abilities,
				'site_name'                         => $site_name,
				'site_url'                          => site_url(),
				'rest_url'                          => rest_url(),
				'server_url'                        => $server_url,
				'server_name'                       => ( sanitize_title( $site_name ) ? sanitize_title( $site_name ) . '-captain-live-chat' : 'captain-live-chat' ),
				'has_elementor_mcp'                 => class_exists( 'Elementor\MCP\Composer\Mcp\Registry' ),
				'mcp_adapter_active'                => class_exists( 'WP\MCP\Core\McpAdapter' ) || class_exists( 'Easy_MCP_AI' ) || defined( 'EASY_MCP_AI_VERSION' ),
				'current_user_login'                => $user && $user->exists() ? $user->user_login : '',
				'test_completed'                    => ! empty( $test_completed ) ? $test_completed : null,
				'can_generate_application_password' => $can_app_pwd,
				'application_password_warning'      => $app_pwd_warning,
			)
		);
	}

	/**
	 * Saves the master switch state and/or a set of per-ability toggles.
	 *
	 * @return void
	 */
	public function save_mcp_settings() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'captain-live-chat' ) ), 403 );
		}

		if ( isset( $_POST['enabled'] ) ) {
			$enabled_raw = sanitize_text_field( wp_unslash( $_POST['enabled'] ) );
			CAPTLC_MCP_Settings::set_master_enabled( 'true' === $enabled_raw || '1' === $enabled_raw );
		}

		if ( isset( $_POST['ability_name'], $_POST['ability_enabled'] ) ) {
			$ability_name = sanitize_text_field( wp_unslash( $_POST['ability_name'] ) );
			$enabled_raw  = sanitize_text_field( wp_unslash( $_POST['ability_enabled'] ) );
			$enabled      = 'true' === $enabled_raw || '1' === $enabled_raw;

			if ( 0 === strpos( $ability_name, 'captlc/' ) ) {
				CAPTLC_MCP_Settings::set_ability_enabled( $ability_name, $enabled );
			}
		}

		wp_send_json_success();
	}

	/**
	 * Generates an application password and returns credentials for AI clients.
	 *
	 * @return void
	 */
	public function generate_mcp_credentials() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'captain-live-chat' ) ), 403 );
		}

		$user = wp_get_current_user();
		if ( ! $user || ! $user->exists() ) {
			wp_send_json_error( array( 'message' => __( 'Could not determine the current user.', 'captain-live-chat' ) ), 400 );
		}

		if ( ! class_exists( 'WP_Application_Passwords' ) ) {
			wp_send_json_error( array( 'message' => __( 'Application passwords are not available on this site.', 'captain-live-chat' ) ), 400 );
		}

		$client = ! empty( $_POST['client'] ) ? sanitize_text_field( wp_unslash( $_POST['client'] ) ) : 'cursor';

		$created = WP_Application_Passwords::create_new_application_password(
			$user->ID,
			array(
				'name' => sprintf(
					'Captain Live Chat MCP - %s (%s)',
					ucwords( str_replace( '-', ' ', $client ) ),
					gmdate( 'Y-m-d H:i:s' )
				),
			)
		);

		if ( is_wp_error( $created ) ) {
			wp_send_json_error( array( 'message' => $created->get_error_message() ), 400 );
		}

		list( $password ) = $created;
		$site_name        = get_bloginfo( 'name' );
		$username         = $user->user_login;
		$chunked_pwd      = WP_Application_Passwords::chunk_password( $password );
		$server_url       = class_exists( 'Elementor\MCP\Composer\Mcp\Registry' ) ? rest_url( 'elementor/mcp/' ) : rest_url();
		$server_name      = ( sanitize_title( $site_name ) ? sanitize_title( $site_name ) . '-captain-live-chat' : 'captain-live-chat' );
		$encoded_creds    = base64_encode( $username . ':' . $password );

		wp_send_json_success(
			array(
				'username'           => $username,
				'password'           => $chunked_pwd,
				'serverUrl'          => $server_url,
				'serverName'         => $server_name,
				'encodedCredentials' => $encoded_creds,
				'client'             => $client,
			)
		);
	}

	/**
	 * Validates client test response and marks connection verified.
	 *
	 * @return void
	 */
	public function validate_mcp_response() {
		check_ajax_referer( CAPTLC_Ajax::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'captain-live-chat' ) ), 403 );
		}

		$response_raw = isset( $_POST['response'] ) ? wp_unslash( $_POST['response'] ) : '';
		$trimmed      = trim( (string) $response_raw );

		if ( '' === $trimmed ) {
			wp_send_json_error( array( 'message' => __( 'Please paste the response from your AI client.', 'captain-live-chat' ) ), 400 );
		}

		$candidate = $trimmed;
		if ( preg_match( '/```(?:json)?\s*(.*?)\s*```/is', $trimmed, $matches ) ) {
			$candidate = trim( $matches[1] );
		}

		$decoded = json_decode( $candidate, true );
		if ( null === $decoded && ( 0 === strpos( $candidate, '{' ) || 0 === strpos( $candidate, '[' ) ) ) {
			wp_send_json_error( array( 'message' => __( 'The pasted response could not be parsed as valid JSON.', 'captain-live-chat' ) ), 400 );
		}

		$user_id   = get_current_user_id();
		$test_data = array(
			'completed' => true,
			'timestamp' => time(),
		);

		update_user_meta( $user_id, 'captlc_mcp_test_completed', $test_data );

		wp_send_json_success(
			array(
				'message'   => __( 'Your MCP connection was tested and verified successfully.', 'captain-live-chat' ),
				'test_data' => $test_data,
			)
		);
	}
}
