<?php
/**
 * The site icon follows the design: with none saved under Settings > General,
 * the design's small mark stands in; one that is saved always wins.
 *
 * Run with: php tests/php/site-icon-test.php
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment -- Test stubs mirror core signatures.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter

require __DIR__ . '/stubs.php';

$GLOBALS['pagenow']  = 'index.php';
$GLOBALS['admin']    = false;
$GLOBALS['blog']     = 1;
$GLOBALS['switched'] = array();
$GLOBALS['marks']    = array( 1 => 0 );
$GLOBALS['saved']    = array( 1 => 0 );

function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {}
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {}
function is_admin() {
	return $GLOBALS['admin'];
}
function is_multisite() {
	return count( $GLOBALS['marks'] ) > 1;
}
function get_current_blog_id() {
	return $GLOBALS['blog'];
}
// The stubs' own get_option() reads this: the saved icon of whichever site is current.
function sync_saved_icon() {
	$GLOBALS['options']['site_icon'] = $GLOBALS['saved'][ $GLOBALS['blog'] ];
}
function switch_to_blog( $id ) {
	$GLOBALS['switched'][] = $GLOBALS['blog'];
	$GLOBALS['blog']       = $id;
	sync_saved_icon();
}
function restore_current_blog() {
	$GLOBALS['blog'] = array_pop( $GLOBALS['switched'] );
	sync_saved_icon();
}
function blueworx_design_settings() {
	return array( 'logo_mark' => $GLOBALS['marks'][ $GLOBALS['blog'] ] );
}

/**
 * Stands in for the media library: attachments 42 and 52 are images, 43 is not.
 */
function wp_get_attachment_image_url( $id, $size ) {
	$GLOBALS['asked'] = $size;

	return in_array( $id, array( 42, 52 ), true ) ? 'https://site' . $GLOBALS['blog'] . '.test/uploads/mark-' . $id . '-' . $size[0] . '.png' : false;
}

require __DIR__ . '/../../includes/design/output.php';

$wp_logo = 'https://site1.test/wp-includes/images/w-logo-blue-white-bg.png';

echo "The site icon\n";

check( 'no icon and no small mark stays empty', blueworx_design_site_icon_fallback( '', 512 ), '' );

$GLOBALS['marks'][1] = 42;
check( 'no icon uses the small mark', blueworx_design_site_icon_fallback( '', 512 ), 'https://site1.test/uploads/mark-42-512.png' );
check( 'the size asked for is passed on', $GLOBALS['asked'], array( 512, 512 ) );
check( 'the touch icon size is passed on', blueworx_design_site_icon_fallback( '', 180 ), 'https://site1.test/uploads/mark-42-180.png' );
check( 'a direct favicon request gets the small mark, not the WordPress logo', blueworx_design_site_icon_fallback( $wp_logo, 32 ), 'https://site1.test/uploads/mark-42-32.png' );

$GLOBALS['saved'][1] = 7;
sync_saved_icon();
check( 'an icon that is saved always wins', blueworx_design_site_icon_fallback( 'https://site1.test/uploads/icon.png', 512 ), 'https://site1.test/uploads/icon.png' );
check( 'and so does the WordPress logo core falls back to when its file is gone', blueworx_design_site_icon_fallback( $wp_logo, 32 ), $wp_logo );
$GLOBALS['saved'][1] = 0;
sync_saved_icon();

$GLOBALS['admin'] = true;
foreach ( array( 'options-general.php', 'customize.php' ) as $screen ) {
	$GLOBALS['pagenow'] = $screen;
	check( "$screen shows only the saved icon", blueworx_design_site_icon_fallback( '', 512 ), '' );
}
$GLOBALS['pagenow'] = 'edit.php';
check( 'other admin screens follow the design', blueworx_design_site_icon_fallback( '', 512 ), 'https://site1.test/uploads/mark-42-512.png' );
$GLOBALS['admin']   = false;
$GLOBALS['pagenow'] = 'index.php';

$GLOBALS['marks'][1] = 43;
check( 'a small mark that is not an image is ignored', blueworx_design_site_icon_fallback( '', 512 ), '' );
$GLOBALS['marks'][1] = 42;

// Another site on a network: its own mark and its own saved icon decide.
$GLOBALS['marks'][2] = 52;
$GLOBALS['saved'][2] = 0;
sync_saved_icon();
check( 'another site gets its own small mark', blueworx_design_site_icon_fallback( '', 512, 2 ), 'https://site2.test/uploads/mark-52-512.png' );
check( 'and the current site is put back afterwards', $GLOBALS['blog'], 1 );
$GLOBALS['saved'][2] = 9;
sync_saved_icon();
check( 'another site with a saved icon keeps it', blueworx_design_site_icon_fallback( 'https://site2.test/uploads/icon.png', 512, 2 ), 'https://site2.test/uploads/icon.png' );
$GLOBALS['saved'][2] = 0;
sync_saved_icon();
$GLOBALS['marks'][2] = 0;
check( 'another site with no mark is not given this site\'s', blueworx_design_site_icon_fallback( '', 512, 2 ), '' );

finish();
