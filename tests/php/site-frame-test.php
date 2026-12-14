<?php
/**
 * The page frame: the pure helpers the footer and the header buttons are built from.
 *
 * Run with: php tests/php/site-frame-test.php
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter

require __DIR__ . '/stubs.php';

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {}
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {}

require __DIR__ . '/../../includes/frame.php';

/**
 * A yes-or-no check: shorter than spelling out "expected true" every time.
 *
 * @param string $label What is being checked.
 * @param bool   $cond  Whether it held.
 * @return void
 */
function ok( $label, $cond ) {
	check( $label, (bool) $cond, true );
}

// The brand: a logo when there is one, the name when there is not, always a link home.
$brand = blueworx_frame_brand_html( 'Fixture & Co', '', 'http://x/' );
ok( 'brand without a logo shows the name', false !== strpos( $brand, '<span class="blueworx-brand__name">Fixture &amp; Co</span>' ) );
ok( 'brand links home', false !== strpos( $brand, 'href="http://x/" rel="home"' ) );
$brand = blueworx_frame_brand_html( 'Fixture & Co', 'http://x/logo.png', 'http://x/' );
ok( 'brand with a logo shows the image', false !== strpos( $brand, '<img class="blueworx-brand__logo" src="http://x/logo.png" alt="Fixture &amp; Co">' ) );
ok( 'brand with a logo does not repeat the name as text', false === strpos( $brand, 'blueworx-brand__name' ) );

// Actions as buttons.
$actions = blueworx_frame_actions_html(
	array(
		array(
			'label'   => 'Join',
			'href'    => 'http://x/join/',
			'variant' => 'primary',
		),
		array(
			'label' => 'Sign in',
			'href'  => 'http://x/in/?a=1&b=2',
		),
		array(
			'label' => 'Nowhere',
			'href'  => '',
		),
	)
);
ok( 'a primary action', false !== strpos( $actions, '<a class="blueworx-btn blueworx-btn--primary" href="http://x/join/">Join</a>' ) );
ok( 'an action with no variant is secondary, and its address is escaped once', false !== strpos( $actions, '<a class="blueworx-btn blueworx-btn--secondary" href="http://x/in/?a=1&amp;b=2">Sign in</a>' ) );
ok( 'an action with no address is skipped', false === strpos( $actions, 'Nowhere' ) );

// Social links.
$social = blueworx_frame_social_links(
	array(
		'instagram' => ' https://instagram.com/x ',
		'x'         => '',
		'facebook'  => 'https://facebook.com/x',
	),
	array(
		'facebook'  => 'Facebook',
		'instagram' => 'Instagram',
		'x'         => 'X',
	)
);
ok( 'social links follow the networks order and skip empty ones', array( 'Facebook', 'Instagram' ) === array_column( $social, 'label' ) );
ok( 'social addresses are trimmed', 'https://instagram.com/x' === $social[1]['href'] );

// Copyright.
ok( 'copyright with a name', '© 2026 Fixture' === blueworx_frame_copyright( 2026, 'Fixture' ) );
ok( 'copyright without a name', '© 2026' === blueworx_frame_copyright( 2026, '  ' ) );

// A link can carry data and role attributes, e.g. the cookie settings link.
$with_attrs = blueworx_frame_links_html(
	array(
		array(
			'label' => 'Cookie settings',
			'href'  => '#',
			'attrs' => array(
				'role'                      => 'button',
				'data-surecookie-reconsent' => 'true',
				'onclick'                   => 'alert(1)',
				'data-x"y'                  => 'z',
			),
		),
	),
	'blueworx-footer__legal-link'
);
check( 'a link carries its data and role attributes', '<a class="blueworx-footer__legal-link" href="#" role="button" data-surecookie-reconsent="true">Cookie settings</a>', $with_attrs );

// The page title.
ok( 'pages show their title', true === blueworx_frame_shows_title( false ) );
ok( 'the front page does not', false === blueworx_frame_shows_title( true ), true );

finish();
