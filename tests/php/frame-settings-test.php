<?php
/**
 * Theme > Header and Theme > Footer: what they store and what it does.
 *
 * Run with: php tests/php/frame-settings-test.php
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter

require __DIR__ . '/stubs.php';

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {}
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {}

function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- The stub stands in for it.
}

function esc_url_raw( $url ) {
	return filter_var( $url, FILTER_SANITIZE_URL );
}

function home_url( $path = '' ) {
	return 'https://site.test' . $path;
}

require __DIR__ . '/../../includes/frame-screens.php';

// What a fresh site has: no button, the credit shown.
check(
	'defaults',
	blueworx_frame_settings(),
	array(
		'button_label' => '',
		'button_url'   => '',
		'credit'       => true,
	)
);

// Cleaning.
$clean = blueworx_frame_settings_sanitize(
	array(
		'button_label' => ' Book now ',
		'button_url'   => 'https://playtomic.io/padlx',
		'credit'       => '',
	)
);
check( 'button text is trimmed', $clean['button_label'], 'Book now' );
check( 'a web address is kept', $clean['button_url'], 'https://playtomic.io/padlx' );
check( 'the credit can be switched off', $clean['credit'], false );
check( 'a script address is dropped', blueworx_frame_settings_sanitize( array( 'button_url' => 'javascript:alert(1)' ) )['button_url'], '' );
check( 'a path on this site is kept', blueworx_frame_settings_sanitize( array( 'button_url' => '/memberships/' ) )['button_url'], '/memberships/' );
check( 'a missing credit stays on', blueworx_frame_settings_sanitize( array() )['credit'], true );
check( 'every key comes back', array_keys( blueworx_frame_settings_sanitize( 'oops' ) ), array( 'button_label', 'button_url', 'credit' ) );

// The button as a header action.
check(
	'a set button is a main action',
	blueworx_frame_button_action( $clean ),
	array(
		'label'   => 'Book now',
		'href'    => 'https://playtomic.io/padlx',
		'variant' => 'primary',
	)
);
check(
	'a path becomes an address on this site',
	blueworx_frame_button_action(
		array(
			'button_label' => 'Join',
			'button_url'   => '/join/',
		)
	)['href'],
	'https://site.test/join/'
);
check(
	'no text means no button',
	blueworx_frame_button_action(
		array(
			'button_label' => '',
			'button_url'   => 'https://x.test/',
		)
	),
	null
);
check(
	'no link means no button',
	blueworx_frame_button_action(
		array(
			'button_label' => 'Go',
			'button_url'   => '',
		)
	),
	null
);

$GLOBALS['options']['blueworx_frame'] = array(
	'button_label' => 'Book now',
	'button_url'   => 'https://playtomic.io/',
);
check( 'the button goes after the theme\'s own actions', array_column( blueworx_frame_add_button( array( array( 'label' => 'My account' ) ) ), 'label' ), array( 'My account', 'Book now' ) );

// The credit.
$credit = array(
	'label' => 'Website by BlueWorx',
	'href'  => 'https://blueworx.io/',
);
check( 'the credit is shown by default', blueworx_frame_credit_setting( $credit ), $credit );
$GLOBALS['options']['blueworx_frame']['credit'] = false;
check( 'the credit can be taken away', blueworx_frame_credit_setting( $credit ), array() );

finish();
