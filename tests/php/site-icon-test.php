<?php
/**
 * The site icon follows the design: with none set under Settings > General,
 * the design's small mark stands in; one that is set always wins.
 *
 * Run with: php tests/php/site-icon-test.php
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter

require __DIR__ . '/stubs.php';

function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {}
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {}

function blueworx_design_settings() {
	return array( 'logo_mark' => isset( $GLOBALS['mark'] ) ? $GLOBALS['mark'] : 0 );
}

/**
 * Stands in for the media library: attachment 42 is an image, 43 is not.
 */
function wp_get_attachment_image_url( $id, $size ) {
	$GLOBALS['asked'] = $size;

	return 42 === $id ? 'https://site.test/uploads/mark-' . $size[0] . '.png' : false;
}

require __DIR__ . '/../../includes/design/output.php';

echo "The site icon\n";

$GLOBALS['mark'] = 0;
check( 'no icon and no small mark stays empty', blueworx_design_site_icon_fallback( '', 512 ), '' );

$GLOBALS['mark'] = 42;
check( 'no icon uses the small mark', blueworx_design_site_icon_fallback( '', 512 ), 'https://site.test/uploads/mark-512.png' );
check( 'the size asked for is passed on', $GLOBALS['asked'], array( 512, 512 ) );
check( 'the touch icon size is passed on', blueworx_design_site_icon_fallback( '', 180 ), 'https://site.test/uploads/mark-180.png' );
check( 'an icon that is set always wins', blueworx_design_site_icon_fallback( 'https://site.test/uploads/icon.png', 512 ), 'https://site.test/uploads/icon.png' );

$GLOBALS['mark'] = 43;
check( 'a small mark that is not an image is ignored', blueworx_design_site_icon_fallback( '', 512 ), '' );

finish();
