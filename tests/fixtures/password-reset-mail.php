<?php
/**
 * Plugin Name: BW Test Password Reset Mail
 * Description: Test fixture only, NOT part of the theme. Copied into mu-plugins
 *              by tests/password-reset-emails.spec.js and removed afterwards.
 *
 * Visiting /?bw_password_reset_probe=1 finishes a password reset for a stand-in
 * user exactly as core does, with sending intercepted, and prints the
 * subjects of the emails that would have gone out as JSON.
 *
 * Visiting /?bw_password_reset_probe=link instead asks for a reset link for a
 * test user, the way the lost-password form does, and prints the recipient,
 * subject and message of every email caught.
 *
 * Other modes, so the spec can leave the site as it found it:
 *   ?bw_password_reset_probe=state            prints the saved switch value, or null.
 *   ?bw_password_reset_probe=restore&saved=X  puts the saved value back (X is 1, 0,
 *                                             none to remove it, or keep) and deletes
 *                                             every test account "link" made.
 *
 * @package BlueWorxLabsTests
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable WordPress.Security.NonceVerification -- A throwaway test endpoint on a disposable site.

add_action(
	'init',
	function () {
		if ( ! isset( $_GET['bw_password_reset_probe'] ) ) {
			return;
		}

		$option = 'blueworx_feature_password_reset_emails';
		$mode   = sanitize_key( wp_unslash( $_GET['bw_password_reset_probe'] ) );

		if ( 'state' === $mode ) {
			wp_send_json( array( 'saved' => get_option( $option, null ) ) );
		}

		if ( 'restore' === $mode ) {
			$saved = isset( $_GET['saved'] ) ? sanitize_key( wp_unslash( $_GET['saved'] ) ) : 'none';
			if ( in_array( $saved, array( '0', '1' ), true ) ) {
				update_option( $option, $saved );
			} elseif ( 'keep' !== $saved ) {
				delete_option( $option );
			}

			// Only accounts this fixture made (they carry its mark) are removed.
			require_once ABSPATH . 'wp-admin/includes/user.php';
			foreach ( get_users( array( 'meta_key' => 'bw_test_made_by_reset_probe' ) ) as $account ) { // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- A throwaway test fixture.
				wp_delete_user( $account->ID );
			}

			wp_send_json( array( 'restored' => $saved ) );
		}

		$mails = array();
		add_filter(
			'pre_wp_mail',
			function ( $pre, $atts ) use ( &$mails ) {
				$mails[] = array(
					'to'      => $atts['to'],
					'subject' => (string) $atts['subject'],
					'message' => (string) $atts['message'],
				);
				return true;
			},
			10,
			2
		);

		if ( 'link' === $mode ) {
			// A new account every time, so a real one is never asked for a reset.
			$suffix  = strtolower( wp_generate_password( 8, false ) );
			$login   = 'reset-link-probe-' . $suffix;
			$email   = $login . '@example.invalid';
			$created = wp_insert_user(
				array(
					'user_login' => $login,
					'user_pass'  => wp_generate_password(),
					'user_email' => $email,
					'role'       => 'subscriber',
				)
			);
			if ( is_wp_error( $created ) ) {
				wp_send_json( array( 'ok' => false ) );
			}
			// The mark lets cleanup find it, and nothing else.
			update_user_meta( $created, 'bw_test_made_by_reset_probe', '1' );

			$result = retrieve_password( $login );
			wp_send_json(
				array(
					'ok'    => true === $result,
					'login' => $login,
					'email' => $email,
					'mails' => $mails,
				)
			);
		}

		$subjects = array();
		add_filter(
			'pre_wp_mail',
			function ( $pre, $atts ) use ( &$subjects ) {
				$subjects[] = (string) $atts['subject'];
				return true;
			},
			10,
			2
		);

		// Core only sends the admin copy when the person's address is not the
		// admin's own, so the stand-in has an address of its own.
		$user             = new WP_User();
		$user->user_login = 'reset-probe';
		$user->user_email = 'reset-probe@example.invalid';
		do_action( 'after_password_reset', $user, 'a-new-password' );

		wp_send_json( array( 'subjects' => $subjects ) );
	},
	99
);
