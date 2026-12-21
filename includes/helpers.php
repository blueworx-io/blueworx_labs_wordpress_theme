<?php
/**
 * Shared helper functions.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Redirects the visitor to the site homepage and halts execution.
 *
 * Temporary, never permanent. Where this sends someone depends on whether they
 * are signed in, so the same URL answers differently a moment later. A 301 told
 * the browser otherwise: one logged-out hit on a wp-admin screen was cached
 * against that exact URL, and every later visit followed the cached redirect to
 * the home page without ever asking the site again. Signing back in did not
 * help, because the request never left the browser.
 *
 * The no-cache headers go with it. This runs on `init` at priority 1, before
 * WordPress sends its own admin no-cache headers, so nothing else is going to
 * send them for us.
 *
 * @return void
 */
function blueworx_redirect_home() {
	nocache_headers();
	wp_safe_redirect( home_url( '/' ), 302 );
	exit;
}

/**
 * Refuses a state-changing admin request that did not arrive as a POST.
 *
 * WordPress reads the nonce from $_REQUEST in check_admin_referer(), so one
 * presented in the query string satisfies it just as well as one posted in a
 * form body. Without a
 * method check an admin_post handler therefore runs happily on a plain GET —
 * every $_POST read comes back empty, and the handler writes those empty
 * values straight over real settings. Anyone who can load the screen the nonce
 * is printed on can scrape it and follow the link.
 *
 * Every handler registered on admin_post_* changes state, so every one of them
 * calls this first.
 *
 * @return void
 */
function blueworx_require_post_request() {
	$method = isset( $_SERVER['REQUEST_METHOD'] )
		? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) )
		: 'GET';

	if ( 'POST' === $method ) {
		return;
	}

	wp_die(
		esc_html__( 'This action must be submitted as a form post.', 'blueworx-labs-wordpress' ),
		esc_html__( 'BlueWorx', 'blueworx-labs-wordpress' ),
		array( 'response' => 403 )
	);
}

/**
 * Whether the BlueWorx theme is running on the current site.
 *
 * Asked after switch_to_blog(), where the code being run is the current
 * request's copy and says nothing about which theme that other site uses. A
 * child theme of this one counts, because its parent's code runs under it.
 *
 * @return bool
 */
function blueworx_theme_active_here() {
	return BLUEWORX_THEME_SLUG === get_option( 'template' );
}

/**
 * Whether a request came straight from this machine, so from a proxy set up on it.
 *
 * Asked the same way, of the same networks, as the check that decides whether a
 * proxy may name the visitor (blueworx_trusted_proxy_ranges()). A loopback
 * address can be written many ways (0:0:0:0:0:0:0:1, ::ffff:7f00:1); if this
 * missed one that the other check knows, a local proxy nobody named would be
 * believed after all.
 *
 * Without those checks loaded nothing forwarded is believed anyway, so the
 * answer is yes: the address then has to be named before it is trusted.
 *
 * @param string $ip Address the server saw.
 * @return bool
 */
function blueworx_address_is_this_machine( $ip ) {
	if ( ! function_exists( 'blueworx_ip_in_range' ) || ! function_exists( 'blueworx_this_machine_ranges' ) ) {
		return true;
	}

	foreach ( blueworx_this_machine_ranges() as $range ) {
		if ( blueworx_ip_in_range( (string) $ip, $range ) ) {
			return true;
		}
	}

	return false;
}

/**
 * The address to count a sign-in or sign-up attempt against.
 *
 * The visitor's own address when a proxy the site is sure of vouches for it
 * (see blueworx_visitor_ip()), and otherwise the address the server saw. Raw
 * REMOTE_ADDR on its own is the proxy on a site behind Cloudflare or a load
 * balancer, so one person guessing would use up every visitor's allowance.
 *
 * A proxy on the same machine is NOT believed here unless the site's own code
 * names it with the blueworx_trusted_proxies filter. The missing-page limiter
 * believes it by default, but it only slows a crawler; these limits guard keys
 * and sign-ups, and a local proxy that hands a visitor's own X-Forwarded-For
 * through unchanged would let them pick a fresh address for every attempt.
 *
 * @return string Address, or an empty string when there is none.
 */
function blueworx_throttle_address() {
	$seen = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

	if ( '' === $seen || ! function_exists( 'blueworx_visitor_ip' ) ) {
		return $seen;
	}

	if ( blueworx_address_is_this_machine( $seen ) ) {
		$named = false;
		$extra = apply_filters( 'blueworx_trusted_proxies', array() );

		if ( is_array( $extra ) && function_exists( 'blueworx_ip_in_range' ) ) {
			foreach ( $extra as $range ) {
				if ( blueworx_ip_in_range( $seen, (string) $range ) ) {
					$named = true;
					break;
				}
			}
		}

		if ( ! $named ) {
			return $seen;
		}
	}

	$ip = (string) blueworx_visitor_ip();

	return '' !== $ip ? $ip : $seen;
}
