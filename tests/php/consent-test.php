<?php
/**
 * Cookie consent: the pure parts.
 *
 * What switching on has to do, the house defaults, how a tracking script is
 * held back for consent, how the screen's fields are cleaned, and what the
 * status card says.
 *
 * Run with: php tests/php/consent-test.php
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter
// phpcs:disable WordPress.WP.EnqueuedResources -- Tag strings under test, never printed.

require __DIR__ . '/stubs.php';

define( 'WP_PLUGIN_DIR', __DIR__ );

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {}
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {}
function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}
function esc_url( $url ) {
	return str_replace( '&', '&#038;', (string) $url );
}
function sanitize_textarea_field( $text ) {
	return trim( strip_tags( (string) $text ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
}
function is_multisite() {
	return false;
}
function wp_get_nav_menus() {
	return array(
		(object) array(
			'term_id' => 12,
			'name'    => 'Footer',
		),
	);
}

require __DIR__ . '/../../includes/consent.php';

/**
 * A yes-or-no check.
 *
 * @param string $label What is being checked.
 * @param bool   $cond  Whether it held.
 * @return void
 */
function ok( $label, $cond ) {
	check( $label, (bool) $cond, true );
}

// What switching on has to do.
check( 'running already means nothing to do', 'nothing', blueworx_consent_plan( true, true, true ) );
check( 'installed but off means switch it on', 'activate', blueworx_consent_plan( true, false, false ) );
check( 'missing and allowed means install', 'install', blueworx_consent_plan( false, false, true ) );
check( 'missing and not allowed is said plainly', 'no-permission', blueworx_consent_plan( false, false, false ) );

// The house defaults.
$defaults = blueworx_consent_house_defaults( 12, 7 );
check( 'ask first', 'opt-in', $defaults['consent_model'] );
ok( 'block until agreed', true === $defaults['blocking_enabled'] && true === $defaults['banner_enabled'] );
ok( 'the scanner stays off', false === $defaults['auto_scan_enabled'] );
check( 'the banner links to the cookies page', 12, $defaults['cookie_policy_page_id'] );
check( 'and the privacy page', 7, $defaults['privacy_policy_page_id'] );

// Version 2 of the house defaults: the site's own look, and accept and
// reject side by side.
check( 'the banner wears the site palette', 'blueworx', $defaults['color_palette'] );
ok( 'and the site fonts', true === $defaults['use_site_fonts'] );
check( 'accept and reject as equals, then preferences', 'accept_all,decline,preferences', $defaults['button_order'] );

// Only the defaults a site has not had yet are applied.
check( 'a new site gets every default', array_keys( $defaults ), array_keys( blueworx_consent_defaults_due( 0, $defaults ) ) );
check(
	'a site on the first defaults gets only the new ones',
	array( 'color_palette', 'use_site_fonts', 'button_order' ),
	array_keys( blueworx_consent_defaults_due( 1, $defaults ) )
);
check( 'a site that is up to date gets nothing', array(), blueworx_consent_defaults_due( BLUEWORX_CONSENT_DEFAULTS_VERSION, $defaults ) );

// The site palette, in SureCookie's shape.
$palette = blueworx_consent_site_palette(
	array(
		'--color-primary'       => '#2f5bea',
		'--color-primary-hover' => '#2649c0',
		'--color-bg'            => '#ffffff',
		'--color-text'          => '#16181d',
	)
);
check( 'the palette is the site palette', 'blueworx', $palette['id'] );
check( 'accept is the main colour', '#2f5bea', $palette['acceptButton'] );
check( 'hover is the main colour on hover', '#2649c0', $palette['acceptButtonHover'] );
check( 'reject looks exactly like accept', $palette['acceptButton'], $palette['declineButton'] );
check( 'the banner is the page background', '#ffffff', $palette['bgColor'] );
check( 'with the page text', '#16181d', $palette['textColor'] );
check( 'no main colour means no palette', array(), blueworx_consent_site_palette( array() ) );
check( 'a value that is not a colour is not passed on', array(), blueworx_consent_site_palette( array( '--color-primary' => 'red;}' ) ) );
check( 'a missing hover falls back to the main colour', '#2f5bea', blueworx_consent_site_palette( array( '--color-primary' => '#2f5bea' ) )['acceptButtonHover'] );

$palettes = blueworx_consent_with_site_palette( array( 'green-lime' => array( 'id' => 'green-lime' ) ), $palette );
ok( 'the site palette joins SureCookie\'s own', isset( $palettes['green-lime'], $palettes['blueworx'] ) );
check( 'and nothing joins when there is none', array( 'green-lime' ), array_keys( blueworx_consent_with_site_palette( array( 'green-lime' => array() ), array() ) ) );

// The footer link for changing cookie choices later.
$legal = array(
	array(
		'label' => 'Privacy',
		'href'  => 'http://x/privacy/',
	),
);
$links = blueworx_consent_add_settings_link( $legal, true );
check( 'the footer gains a link after the legal pages', 2, count( $links ) );
check( 'called Cookie settings', 'Cookie settings', $links[1]['label'] );
check( 'which SureCookie opens its preferences from', 'true', $links[1]['attrs']['data-surecookie-reconsent'] );
check( 'and which is a button to a screen reader', 'button', $links[1]['attrs']['role'] );
check( 'no link while consent is off', $legal, blueworx_consent_add_settings_link( $legal, false ) );

// The banner's own message links to the cookie policy.
check(
	'a link to the policy follows the message',
	'We use cookies. <a href="http://x/cookies/">Cookies</a>',
	blueworx_consent_message_with_policy( 'We use cookies.', 'http://x/cookies/', 'Cookies' )
);
check( 'a message with its own link is left alone', 'See <a href="/p">our policy</a>.', blueworx_consent_message_with_policy( 'See <a href="/p">our policy</a>.', 'http://x/cookies/', 'Cookies' ) );
check( 'no policy page, no link', 'We use cookies.', blueworx_consent_message_with_policy( 'We use cookies.', '', 'Cookies' ) );
check( 'the label is escaped', 'Hi <a href="http://x/c/">A &amp; B</a>', blueworx_consent_message_with_policy( 'Hi', 'http://x/c/', 'A & B' ) );

// Holding a script back, the way SureCookie does it.
check(
	'an inline script',
	'<script type="text/plain" data-surecookie-category="analytics" data-surecookie-name="Google Tag Manager" data-surecookie-original-type="none">',
	blueworx_consent_gate_script_tag( '<script>', 'analytics', 'Google Tag Manager' )
);
check(
	'a script with an address keeps its other attributes and moves the address',
	'<script type="text/plain" data-surecookie-category="analytics" data-surecookie-name="Google Analytics" data-surecookie-original-type="none" data-surecookie-src="https://www.googletagmanager.com/gtag/js?id=G-1" async>',
	blueworx_consent_gate_script_tag( '<script async src="https://www.googletagmanager.com/gtag/js?id=G-1">', 'analytics', 'Google Analytics' )
);
check(
	'marketing is marketing, anything else is analytics',
	'marketing',
	preg_match( '/data-surecookie-category="([a-z]+)"/', blueworx_consent_gate_script_tag( '<script>', 'marketing', 'Meta Pixel' ), $m ) ? $m[1] : ''
);
check( 'an unknown category is analytics', 'analytics', preg_match( '/data-surecookie-category="([a-z]+)"/', blueworx_consent_gate_script_tag( '<script>', 'other', 'X' ), $m ) ? $m[1] : '' );
check( 'a tag already held back is left alone', '<script type="text/plain" data-surecookie-category="marketing">', blueworx_consent_gate_script_tag( '<script type="text/plain" data-surecookie-category="marketing">', 'analytics', 'X' ) );
check( 'something that is not an opening script tag is left alone', '<noscript>', blueworx_consent_gate_script_tag( '<noscript>', 'analytics', 'X' ) );
ok( 'a type attribute is replaced, not doubled', 1 === substr_count( blueworx_consent_gate_script_tag( '<script type="text/javascript">', 'analytics', 'X' ), ' type=' ) );

// Cleaning the screen.
$clean = blueworx_consent_clean_settings(
	array(
		'blueworx_consent_message_heading'     => '  Cookies <b>here</b> ',
		'blueworx_consent_message_description' => "We use them.\nSecond line.",
		'blueworx_consent_banner_position'     => 'sideways',
	)
);
check( 'the heading is plain text', 'Cookies here', $clean['message_heading'] );
check( 'the message keeps its lines', "We use them.\nSecond line.", $clean['message_description'] );
check( 'an unknown position falls back to the first', 'bottom', $clean['banner_position'] );
// The way back to the choices: a Cookie settings link in a menu, through
// SureCookie's own menu setting. Free SureCookie has no floating button.
ok( 'the floating button is not offered, free SureCookie does not have one', ! isset( blueworx_consent_fields()['floating_widget_enabled'] ) );
check( 'no menu by default', '', $clean['reconsent_menu_id'] );
check( 'a menu on the site can be chosen', '12', blueworx_consent_clean_settings( array( 'blueworx_consent_reconsent_menu_id' => '12' ) )['reconsent_menu_id'] );
check( 'a menu that is not on the site cannot', '', blueworx_consent_clean_settings( array( 'blueworx_consent_reconsent_menu_id' => '99' ) )['reconsent_menu_id'] );
check( 'menus are offered by name', 'Footer', blueworx_consent_fields()['reconsent_menu_id']['options']['12'] );
check( 'top is allowed', 'top', blueworx_consent_clean_settings( array( 'blueworx_consent_banner_position' => 'top' ) )['banner_position'] );

// The status card.
check( 'off', 'info', blueworx_consent_status( false, false, false, null )['tone'] );
check( 'running', 'success', blueworx_consent_status( true, true, true, null )['tone'] );
$failed = blueworx_consent_status(
	true,
	false,
	false,
	array(
		'status'  => 'failed',
		'message' => 'No connection.',
		'time'    => 1,
	)
);
check( 'a failed install is a danger', 'danger', $failed['tone'] );
check( 'and says what went wrong', 'No connection.', $failed['text'] );
check( 'installed but off is a warning', 'warning', blueworx_consent_status( true, false, true, null )['tone'] );
ok( 'and says so', false !== strpos( blueworx_consent_status( true, false, true, null )['title'], 'switched off' ) );
ok( 'not installed says so', false !== strpos( blueworx_consent_status( true, false, false, null )['title'], 'not installed' ) );

finish();
