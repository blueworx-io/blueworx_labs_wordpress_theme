<?php
/**
 * The page frame: every piece of header and footer markup, built pure.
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

// Pages as a menu.
$pages = blueworx_frame_pages_html(
	array(
		array(
			'label'   => 'About',
			'href'    => 'http://x/about/',
			'current' => true,
		),
		array(
			'label' => 'Contact',
			'href'  => 'http://x/contact/',
		),
		array(
			'label' => '',
			'href'  => 'http://x/empty/',
		),
	),
	'blueworx-nav__list'
);
ok( 'pages list carries the class', false !== strpos( $pages, '<ul class="blueworx-nav__list">' ) );
ok( 'current page is marked', false !== strpos( $pages, '<li class="menu-item current-menu-item"><a href="http://x/about/" aria-current="page">About</a></li>' ) );
ok( 'other pages are plain items', false !== strpos( $pages, '<li class="menu-item"><a href="http://x/contact/">Contact</a></li>' ) );
ok( 'a page with no label is skipped', false === strpos( $pages, 'empty' ) );
ok( 'no pages means no list', '' === blueworx_frame_pages_html( array(), 'x' ) );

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
ok(
	'the drawer gets its extra class',
	false !== strpos(
		blueworx_frame_actions_html(
			array(
				array(
					'label' => 'A',
					'href'  => 'http://x/',
				),
			),
			'blueworx-menu__action'
		),
		'class="blueworx-btn blueworx-btn--secondary blueworx-menu__action"'
	)
);

// The header.
$header = blueworx_frame_header_html( '<a class="blueworx-brand">B</a>', '<nav>MENU</nav>', '<a class="blueworx-btn">ACT</a>', '<a class="blueworx-btn blueworx-menu__action">ACT</a>' );
ok( 'header holds the brand, the menu and the actions', false !== strpos( $header, '<a class="blueworx-brand">B</a><div class="blueworx-header__nav"><nav>MENU</nav></div><div class="blueworx-header__actions"><a class="blueworx-btn">ACT</a>' ) );
ok( 'header has a phone drawer', false !== strpos( $header, '<details class="blueworx-menu"><summary class="blueworx-menu__button" aria-label="Menu">' ) );
ok( 'drawer repeats the actions then the menu', false !== strpos( $header, '<div class="blueworx-menu__drawer"><a class="blueworx-btn blueworx-menu__action">ACT</a><nav>MENU</nav></div>' ) );
ok( 'no menu and no actions means no drawer', false === strpos( blueworx_frame_header_html( 'B', '', '', '' ), 'blueworx-menu' ) );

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

// The footer.
$footer = blueworx_frame_footer_html(
	array(
		'brand'     => '<a class="blueworx-brand">B</a>',
		'tagline'   => 'One club & every sport',
		'menu'      => '<nav>MENU</nav>',
		'social'    => array(
			array(
				'label' => 'Instagram',
				'href'  => 'https://instagram.com/x',
			),
		),
		'legal'     => array(
			array(
				'label' => 'Privacy',
				'href'  => 'http://x/privacy/',
			),
		),
		'copyright' => '© 2026 Fixture',
	)
);
ok( 'footer brand and tagline', false !== strpos( $footer, '<div class="blueworx-footer__brand"><a class="blueworx-brand">B</a><p class="blueworx-footer__tagline">One club &amp; every sport</p>' ) );
ok( 'footer social nav', false !== strpos( $footer, '<nav class="blueworx-footer__social" aria-label="Social links"><a class="blueworx-footer__social-link" href="https://instagram.com/x">Instagram</a></nav>' ) );
ok( 'footer menu', false !== strpos( $footer, '<div class="blueworx-footer__menu"><nav>MENU</nav></div>' ) );
ok( 'footer bottom bar', false !== strpos( $footer, '<div class="blueworx-footer__bottom"><span class="blueworx-footer__copyright">© 2026 Fixture</span><nav class="blueworx-footer__legal" aria-label="Legal"><a class="blueworx-footer__legal-link" href="http://x/privacy/">Privacy</a></nav></div>' ) );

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

$bare = blueworx_frame_footer_html( array( 'brand' => 'B' ) );
ok( 'an empty footer draws no tagline, social, menu or bottom bar', false === strpos( $bare, 'tagline' ) && false === strpos( $bare, '<nav' ) && false === strpos( $bare, 'blueworx-footer__menu' ) && false === strpos( $bare, 'blueworx-footer__bottom' ) );
ok( 'a copyright alone still gets the bottom bar', false !== strpos( blueworx_frame_footer_html( array( 'copyright' => '© 2026' ) ), '<div class="blueworx-footer__bottom"><span class="blueworx-footer__copyright">© 2026</span></div>' ) );

// The header's layouts.
ok( 'the standard header is just the header', 'blueworx-header' === blueworx_frame_header_classes( 'standard', true ) );
ok( 'the bold header is marked', 'blueworx-header blueworx-header--bold' === blueworx_frame_header_classes( 'bold', false ) );
ok( 'the bold header over a photo is marked twice', 'blueworx-header blueworx-header--bold blueworx-header--photo' === blueworx_frame_header_classes( 'bold', true ) );
ok( 'the header carries its classes', 0 === strpos( blueworx_frame_header_html( 'B', '', '', '', 'blueworx-header blueworx-header--bold' ), '<header class="blueworx-header blueworx-header--bold">' ) );
ok( 'the header is standard when no classes are given', 0 === strpos( blueworx_frame_header_html( 'B', '', '' ), '<header class="blueworx-header">' ) );

// A menu item's description goes inside its link, escaped.
ok(
	'description inside the link',
	'<a href="http://x/c/">Coaching<span class="blueworx-nav__desc">Classes &amp; camps</span></a>' === blueworx_frame_described_link( '<a href="http://x/c/">Coaching</a>', ' Classes & camps ' )
);
ok( 'no description leaves the item alone', '<a href="http://x/">A</a>' === blueworx_frame_described_link( '<a href="http://x/">A</a>', '  ' ) );
ok( 'an item with no link is left alone', 'TEXT' === blueworx_frame_described_link( 'TEXT', 'Desc' ) );

// The big logo footer.
$logo_footer = blueworx_frame_footer_logo_html(
	array(
		'brand'     => '<a class="blueworx-brand">B</a>',
		'copyright' => '© 2026 Fixture. All rights reserved.',
		'legal'     => array(
			array(
				'label' => 'Privacy',
				'href'  => 'http://x/privacy/',
			),
		),
		'credit'    => array(
			'label' => 'Website by BlueWorx',
			'href'  => 'https://blueworx.io/',
		),
	)
);
ok( 'logo footer is marked', 0 === strpos( $logo_footer, '<footer class="blueworx-footer blueworx-footer--logo"><div class="blueworx-footer__inner"><div class="blueworx-footer__logo"><a class="blueworx-brand">B</a></div>' ) );
ok( 'logo footer row: copyright, then legal and credit', false !== strpos( $logo_footer, '<div class="blueworx-footer__row"><span class="blueworx-footer__copyright">© 2026 Fixture. All rights reserved.</span><div class="blueworx-footer__end"><nav class="blueworx-footer__legal" aria-label="Legal"><a class="blueworx-footer__legal-link" href="http://x/privacy/">Privacy</a></nav><a class="blueworx-footer__credit" href="https://blueworx.io/">Website by BlueWorx</a></div></div>' ) );
ok( 'logo footer has no menus or social links', false === strpos( $logo_footer, 'blueworx-footer__menu' ) && false === strpos( $logo_footer, 'blueworx-footer__social' ) );
$bare_logo = blueworx_frame_footer_logo_html( array( 'copyright' => '© 2026' ) );
ok( 'no brand, legal or credit: just the copyright', false === strpos( $bare_logo, 'blueworx-footer__logo' ) && false === strpos( $bare_logo, 'blueworx-footer__end' ) && false !== strpos( $bare_logo, '<span class="blueworx-footer__copyright">© 2026</span>' ) );
ok( 'a credit taken away is not drawn', false === strpos( blueworx_frame_footer_logo_html( array( 'credit' => array() ) ), 'credit' ) );
ok( 'the credit defaults to BlueWorx', 'https://blueworx.io/' === blueworx_frame_credit()['href'] );

// The page title.
ok( 'pages show their title', true === blueworx_frame_shows_title( false ) );
ok( 'the front page does not', false === blueworx_frame_shows_title( true ), true );

finish();
