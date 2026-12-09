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
