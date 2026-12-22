<?php
/**
 * Site design system: what is stored, and what a plugin can add.
 *
 * Whatever reaches the option — from the Design screen, a preset or straight
 * into the database — has to come back as a complete, clean set of choices, so
 * nothing downstream ever meets a missing key or a value that is not one of the
 * choices on offer.
 *
 * Run with: php tests/php/design-settings-test.php
 *
 * @package BlueWorxLabs
 */

// A command-line script WordPress never loads: its stubs have to carry core's
// own unprefixed names, and its working variables are never seen by a site.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals

require __DIR__ . '/stubs.php';

define( 'BLUEWORX_LABS_URL', 'https://site.test/wp-content/themes/blueworx-labs-wordpress-theme/' );

// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.

function absint( $value ) {
	return abs( (int) $value );
}

function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- The stub stands in for it.
}

function esc_url_raw( $url ) {
	return filter_var( $url, FILTER_SANITIZE_URL );
}

// phpcs:enable Squiz.Commenting.FunctionComment.Missing

require dirname( __DIR__, 2 ) . '/includes/client-admin-core.php';
require dirname( __DIR__, 2 ) . '/includes/design/color.php';
require dirname( __DIR__, 2 ) . '/includes/design/fonts.php';
require dirname( __DIR__, 2 ) . '/includes/design/settings.php';

check( 'fresh site gets defaults', blueworx_design_settings(), blueworx_design_defaults() );
check( 'default primary', blueworx_design_defaults()['primary'], '#2f5bea' );

$clean = blueworx_design_sanitize(
	array(
		'primary'      => 'red',
		'heading_font' => 'comic',
		'corners'      => 'wobbly',
		'logo_dark'    => '-7',
		'social'       => array(
			'facebook' => 'javascript:alert(1)',
			'myspace'  => 'https://x.test',
		),
	)
);
check( 'bad colour falls back', $clean['primary'], '#2f5bea' );
check( 'unknown font falls back', $clean['heading_font'], 'sora' );
check( 'unknown choice falls back', $clean['corners'], 'rounded' );
check( 'logo id is a whole number', $clean['logo_dark'], 7 );
check( 'bad and unknown social links dropped', $clean['social'], array() );
check( 'every key is present', array_keys( $clean ), array_keys( blueworx_design_defaults() ) );

check( 'the old header and footer layouts are no longer settings', array_intersect_key( blueworx_design_defaults(), array_flip( array( 'header', 'header_photo', 'footer' ) ) ), array() );

check( 'empty accent is kept as automatic', blueworx_design_sanitize( array( 'accent' => '' ) )['accent'], '' );

// The third and fourth colours and the label font, added in 2.39.0.
check( 'the third and fourth colours start automatic', array( blueworx_design_defaults()['third'], blueworx_design_defaults()['fourth'] ), array( '', '' ) );
check( 'the label font starts as the body font', blueworx_design_defaults()['label_font'], '' );
$extra = blueworx_design_sanitize(
	array(
		'third'      => '#0A7D5C',
		'fourth'     => '7c3aed',
		'label_font' => 'jetbrains-mono',
	)
);
check( 'a third colour is kept', $extra['third'], '#0a7d5c' );
check( 'a fourth colour is kept', $extra['fourth'], '#7c3aed' );
check( 'a label font is kept', $extra['label_font'], 'jetbrains-mono' );
$extra = blueworx_design_sanitize(
	array(
		'third'      => 'javascript:alert(1)',
		'fourth'     => '',
		'label_font' => 'comic',
	)
);
check( 'a bad third colour falls back to automatic', $extra['third'], '' );
check( 'an empty fourth colour is kept as automatic', $extra['fourth'], '' );
check( 'an unknown label font follows the body font', $extra['label_font'], '' );
check( 'the label font can be set back to the body font', blueworx_design_sanitize( array( 'label_font' => '' ) )['label_font'], '' );
check( 'the label font can be any font on offer', blueworx_design_sanitize( array( 'label_font' => 'sora' ) )['label_font'], 'sora' );
$old = blueworx_design_sanitize(
	array(
		'primary'      => '#d1202f',
		'accent'       => '#ffcc00',
		'heading_font' => 'serif',
		'body_font'    => 'system',
	)
);
check( 'settings saved before 2.39.0 get the new keys', array( $old['third'], $old['fourth'], $old['label_font'] ), array( '', '', '' ) );
check( 'settings saved before 2.39.0 keep their own', array( $old['primary'], $old['accent'], $old['body_font'] ), array( '#d1202f', '#ffcc00', 'system' ) );
check( 'a width is a whole number of px', blueworx_design_sanitize( array( 'width_desktop' => '1100.4' ) )['width_desktop'], 1100 );
check( 'a width too wide is held at the limit', blueworx_design_sanitize( array( 'width_desktop' => 99999 ) )['width_desktop'], 2400 );
check( 'a width too narrow is held at the limit', blueworx_design_sanitize( array( 'width_phone' => 10 ) )['width_phone'], 280 );
check( 'a width that is not a number takes the default', blueworx_design_sanitize( array( 'width_tablet' => 'wide' ) )['width_tablet'], 1200 );
check( 'a width that is an array takes the default', blueworx_design_sanitize( array( 'width_tablet' => array( 1 ) ) )['width_tablet'], 1200 );
check( 'a site saved before the widths existed gets the old width', blueworx_design_sanitize( array( 'primary' => '#112233' ) )['width_desktop'], 1200 );
check( 'a good link is kept', blueworx_design_sanitize( array( 'social' => array( 'instagram' => 'https://instagram.com/site' ) ) )['social'], array( 'instagram' => 'https://instagram.com/site' ) );
check( 'a non-array stored value is survived', blueworx_design_sanitize( array( 'social' => 'oops' ) )['social'], array() );

$GLOBALS['options']['blueworx_design'] = array( 'primary' => 'nonsense' );
check( 'a bad stored value is cleaned on the way out', blueworx_design_settings()['primary'], '#2f5bea' );

$saved = blueworx_design_save( array( 'primary' => '#0A7D5C' ) );
check( 'save returns what it stored', $saved['primary'], '#0a7d5c' );
check( 'save stores a clean copy', $GLOBALS['options']['blueworx_design']['primary'], '#0a7d5c' );

$fonts = blueworx_design_fonts();
check( 'Sora ships with the theme', $fonts['sora']['files'][700], BLUEWORX_LABS_URL . 'assets/fonts/sora-700.woff2' );
check( 'the system font has no files', $fonts['system']['files'], array() );
check( 'JetBrains Mono ships with the theme', $fonts['jetbrains-mono']['files'][400], BLUEWORX_LABS_URL . 'assets/fonts/jetbrains-mono-400.woff2' );
check( 'JetBrains Mono is a monospace stack', false !== strpos( $fonts['jetbrains-mono']['stack'], 'monospace' ), true );
foreach ( array( 400, 500, 700 ) as $weight ) {
	check( "the JetBrains Mono $weight file is in the theme", is_readable( dirname( __DIR__, 2 ) . "/assets/fonts/jetbrains-mono-$weight.woff2" ), true );
}
check( 'the JetBrains Mono licence ships with it', is_readable( dirname( __DIR__, 2 ) . '/assets/fonts/JetBrainsMono-OFL.txt' ), true );

$GLOBALS['filters']['blueworx_design_fonts'] = function ( $fonts ) {
	$fonts['syne'] = array(
		'label'  => 'Syne',
		'family' => 'Syne',
		'stack'  => '"Syne", sans-serif',
		'files'  => array( 700 => 'https://club.test/syne.woff2' ),
	);
	return $fonts;
};
check( 'a plugin font can be chosen', blueworx_design_sanitize( array( 'heading_font' => 'syne' ) )['heading_font'], 'syne' );

$GLOBALS['filters']['blueworx_design_fonts'] = function ( $fonts ) {
	$fonts['broken']  = 'not a font';
	$fonts['nostack'] = array( 'label' => 'No stack' );
	return $fonts;
};
check( 'a malformed plugin font is left out', isset( blueworx_design_fonts()['broken'] ), false );
check( 'a plugin font with no stack is left out', isset( blueworx_design_fonts()['nostack'] ), false );
check( 'a malformed plugin font cannot be chosen', blueworx_design_sanitize( array( 'heading_font' => 'broken' ) )['heading_font'], 'sora' );
check( 'the built-in fonts survive a bad plugin', isset( blueworx_design_fonts()['inter'] ), true );
unset( $GLOBALS['filters']['blueworx_design_fonts'] );

check( 'no presets by default', blueworx_design_presets(), array() );

$GLOBALS['filters']['blueworx_design_presets'] = function () {
	return array(
		'court' => array(
			'label'       => 'Court',
			'description' => '',
			'settings'    => array(
				'primary' => '#c6f24e',
				'corners' => 'nonsense',
			),
		),
	);
};
$GLOBALS['options']['blueworx_design']         = array(
	'logo_dark' => 12,
	'social'    => array( 'x' => 'https://x.com/site' ),
);
check( 'preset applies', blueworx_design_apply_preset( 'court' ), true );
check( 'preset colour saved', blueworx_design_settings()['primary'], '#c6f24e' );
check( 'preset bad value cleaned', blueworx_design_settings()['corners'], 'rounded' );
check( 'preset untouched keys are defaults', blueworx_design_settings()['body_font'], 'inter' );
check( 'a preset without the new colours has them worked out', array( blueworx_design_settings()['third'], blueworx_design_settings()['fourth'], blueworx_design_settings()['label_font'] ), array( '', '', '' ) );
check( 'preset recorded', blueworx_design_settings()['preset'], 'court' );
check( 'preset keeps the logos', blueworx_design_settings()['logo_dark'], 12 );
check( 'preset keeps the social links', blueworx_design_settings()['social'], array( 'x' => 'https://x.com/site' ) );
check( 'preset leaves the content widths at the default', blueworx_design_settings()['width_desktop'], 1200 );
$GLOBALS['options']['blueworx_design'] = array(
	'width_desktop' => 1000,
	'width_phone'   => 400,
);
blueworx_design_apply_preset( 'court' );
check( 'preset keeps the content widths', array( blueworx_design_settings()['width_desktop'], blueworx_design_settings()['width_phone'] ), array( 1000, 400 ) );
check( 'unknown preset refused', blueworx_design_apply_preset( 'nope' ), false );
check( 'refused preset changes nothing', blueworx_design_settings()['primary'], '#c6f24e' );
check( 'BlueWorx staff set the design, not a Client Admin', blueworx_design_capability(), 'blueworx_manage_site' );

finish();
