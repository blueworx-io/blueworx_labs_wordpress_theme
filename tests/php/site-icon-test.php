<?php
/**
 * The site icon follows the design: with none under Settings > General, the
 * design's small mark stands in; one that is there always wins.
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
$GLOBALS['did']      = array();
$GLOBALS['doing']    = array();
$GLOBALS['marks']    = array( 1 => 0 );

function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {}
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {}
function did_action( $hook ) {
	return (int) ! empty( $GLOBALS['did'][ $hook ] );
}
function doing_action( $hook ) {
	return ! empty( $GLOBALS['doing'][ $hook ] );
}
function includes_url( $path ) {
	return 'https://site1.test/wp-includes/' . $path;
}
function is_admin() {
	return $GLOBALS['admin'];
}
function is_multisite() {
	return count( $GLOBALS['marks'] ) > 1;
}
function get_current_blog_id() {
	return $GLOBALS['blog'];
}
function switch_to_blog( $id ) {
	$GLOBALS['switched'][] = $GLOBALS['blog'];
	$GLOBALS['blog']       = $id;
}
function restore_current_blog() {
	$GLOBALS['blog'] = array_pop( $GLOBALS['switched'] );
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

$wp_logo = 'https://site1.test/wp-includes/images/w-logo-gray-white-bg.png';

echo "The site icon\n";

check( 'no icon and no small mark stays empty', blueworx_design_site_icon_fallback( '', 512 ), '' );

$GLOBALS['marks'][1] = 42;
check( 'no icon uses the small mark', blueworx_design_site_icon_fallback( '', 512 ), 'https://site1.test/uploads/mark-42-512.png' );
check( 'the size asked for is passed on', $GLOBALS['asked'], array( 512, 512 ) );
check( 'the touch icon size is passed on', blueworx_design_site_icon_fallback( '', 180 ), 'https://site1.test/uploads/mark-42-180.png' );
check( 'a direct favicon request gets the small mark, not the WordPress logo', blueworx_design_site_icon_fallback( $wp_logo, 32 ), 'https://site1.test/uploads/mark-42-32.png' );

check( 'an icon that is there always wins', blueworx_design_site_icon_fallback( 'https://site1.test/uploads/icon.png', 512 ), 'https://site1.test/uploads/icon.png' );
check( 'so does one a plugin supplied', blueworx_design_site_icon_fallback( 'https://cdn.test/plugin-icon.png', 512 ), 'https://cdn.test/plugin-icon.png' );
check( 'the older blue WordPress logo is also not an icon the site chose', blueworx_design_site_icon_fallback( 'https://site1.test/wp-includes/images/w-logo-blue-white-bg.png', 32 ), 'https://site1.test/uploads/mark-42-32.png' );
check( 'an icon of the site own with a WordPress-like name is kept', blueworx_design_site_icon_fallback( 'https://site1.test/uploads/images/w-logo-company.png', 512 ), 'https://site1.test/uploads/images/w-logo-company.png' );

// A saved icon whose image has gone: the option holds an ID, core finds no
// file and passes an empty address on.
$GLOBALS['options']['site_icon'] = 99;
check( 'a saved icon whose image has gone uses the small mark', blueworx_design_site_icon_fallback( '', 512 ), 'https://site1.test/uploads/mark-42-512.png' );
unset( $GLOBALS['options']['site_icon'] );

// Settings > General: the head and the notices follow the design, the controls
// in the page keep core's answer, and the footer follows the design again.
$GLOBALS['admin']   = true;
$GLOBALS['pagenow'] = 'options-general.php';
$GLOBALS['did']     = array( 'admin_head' => true );
$GLOBALS['doing']   = array( 'admin_head' => true );
check( 'the settings screen head tags follow the design', blueworx_design_site_icon_fallback( '', 512 ), 'https://site1.test/uploads/mark-42-512.png' );
$GLOBALS['did']   = array(
	'admin_head'        => true,
	'all_admin_notices' => true,
);
$GLOBALS['doing'] = array( 'all_admin_notices' => true );
check( 'a plugin notice on it follows the design', blueworx_design_site_icon_fallback( '', 512 ), 'https://site1.test/uploads/mark-42-512.png' );
$GLOBALS['doing'] = array();
check( 'its Site Icon controls show only what is saved', blueworx_design_site_icon_fallback( '', 512 ), '' );
$GLOBALS['plugin_page'] = 'some-plugin';
check( 'a plugin page under Settings follows the design', blueworx_design_site_icon_fallback( '', 512 ), 'https://site1.test/uploads/mark-42-512.png' );
unset( $GLOBALS['plugin_page'] );
$GLOBALS['did']['in_admin_footer'] = true;
check( 'a plugin in its footer follows the design', blueworx_design_site_icon_fallback( '', 512 ), 'https://site1.test/uploads/mark-42-512.png' );
$GLOBALS['did']     = array();
$GLOBALS['pagenow'] = 'customize.php';
check( 'the Customizer shows only what is saved', blueworx_design_site_icon_fallback( '', 512 ), '' );
$GLOBALS['pagenow'] = 'edit.php';
check( 'other admin screens follow the design', blueworx_design_site_icon_fallback( '', 512 ), 'https://site1.test/uploads/mark-42-512.png' );
$GLOBALS['admin']   = false;
$GLOBALS['pagenow'] = 'index.php';

$GLOBALS['marks'][1] = 43;
check( 'a small mark that is not an image is ignored', blueworx_design_site_icon_fallback( '', 512 ), '' );
$GLOBALS['marks'][1] = 42;

// Another site on a network: its own mark and its own saved icon decide.
$GLOBALS['marks'][2] = 52;
check( 'another site gets its own small mark', blueworx_design_site_icon_fallback( '', 512, 2 ), 'https://site2.test/uploads/mark-52-512.png' );
check( 'and the current site is put back afterwards', $GLOBALS['blog'], 1 );
check( 'another site with an icon keeps it', blueworx_design_site_icon_fallback( 'https://site2.test/uploads/icon.png', 512, 2 ), 'https://site2.test/uploads/icon.png' );
$GLOBALS['marks'][2] = 0;
check( 'another site with no mark is not given this site\'s', blueworx_design_site_icon_fallback( '', 512, 2 ), '' );

finish();
