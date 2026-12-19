<?php
/**
 * WP-CLI: switch a user between Administrator and Client Admin.
 *
 * Loaded by includes/client-admin.php only when WP-CLI is running.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Switches a user between Administrator and Client Admin.
 */
class Blueworx_Client_Admin_CLI {

	/**
	 * Makes a user an Administrator or a Client Admin.
	 *
	 * ## OPTIONS
	 *
	 * <user>
	 * : User id, login or email.
	 *
	 * <role>
	 * : administrator or client-admin.
	 *
	 * ## EXAMPLES
	 *
	 *     wp blueworx-client-admin set jane client-admin
	 *     wp blueworx-client-admin set jane administrator
	 *
	 * @param array $args Positional arguments.
	 * @return void
	 */
	public function set( $args ) {
		list( $who, $to ) = $args;

		$user = is_numeric( $who ) ? get_userdata( (int) $who ) : get_user_by( 'login', $who );

		if ( ! $user ) {
			$user = get_user_by( 'email', $who );
		}

		if ( ! $user ) {
			WP_CLI::error( 'No such user.' );
		}

		$done = blueworx_client_admin_switch_user( $user->ID, sanitize_key( $to ) );

		if ( is_wp_error( $done ) ) {
			WP_CLI::error( $done->get_error_message() );
		}

		WP_CLI::success( sprintf( '%s is now %s.', $user->user_login, 'client-admin' === $to ? 'a Client Admin' : 'an Administrator' ) );
	}
}
