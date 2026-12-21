<?php
/**
 * One show/hide switch for clients: what the server hands the editor script.
 *
 * Run with: php tests/php/editor-visibility-test.php
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter

require __DIR__ . '/stubs.php';

define( 'BLUEWORX_LABS_URL', 'https://example.test/theme/' );

$GLOBALS['staff']    = false;
$GLOBALS['wp']       = '7.2';
$GLOBALS['screen']   = (object) array(
	'base'      => 'post',
	'post_type' => 'page',
);
$GLOBALS['scripts']  = array();
$GLOBALS['localize'] = array();
$GLOBALS['actions']  = array();

function blueworx_staff_capability() {
	return 'blueworx_manage_site';
}
function current_user_can( $cap ) {
	return $GLOBALS['staff'] && blueworx_staff_capability() === $cap;
}
function is_wp_version_compatible( $required ) {
	return version_compare( $GLOBALS['wp'], $required, '>=' );
}
function blueworx_get_admin_asset_version( $file ) {
	return 'v-' . $file;
}
function get_current_screen() {
	return $GLOBALS['screen'];
}
function wp_enqueue_script( $handle, $src, $deps, $ver, $in_footer ) {
	$GLOBALS['scripts'][ $handle ] = array( $src, $deps );
}
function wp_localize_script( $handle, $name, $data ) {
	$GLOBALS['localize'][ $handle ] = array( $name, $data );
	return true;
}
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['actions'][ $hook ][] = $callback;
}

require __DIR__ . '/../../includes/editor-visibility.php';

echo "Hooked on the block editor's scripts\n";
check( 'the loader is hooked', $GLOBALS['actions']['enqueue_block_editor_assets'] ?? array(), array( 'blueworx_editor_visibility_enqueue' ) );

echo "\nA client login\n";
blueworx_editor_visibility_enqueue();
$sent = $GLOBALS['localize']['blueworx-editor-visibility'][1] ?? array();
check( 'the script loads', isset( $GLOBALS['scripts']['blueworx-editor-visibility'] ), true );
check( 'the script comes from the theme', $GLOBALS['scripts']['blueworx-editor-visibility'][0] ?? '', 'https://example.test/theme/assets/js/editor-visibility.js' );
check( "Spectra's device switches are taken away", $sent['hideSwitches'] ?? null, true );
check( 'the plain line is sent, with a place for the List View shortcut', false !== strpos( $sent['note'] ?? '', '%s' ) && false !== strpos( $sent['note'] ?? '', 'stays in the editor' ) && false !== strpos( $sent['note'] ?? '', 'does not show on the live page' ), true );

echo "\nA Client Admin is not staff, so it is covered\n";
check( 'device switches taken away', blueworx_editor_visibility_hides_device_switches(), true );

echo "\nBlueWorx staff\n";
$GLOBALS['staff'] = true;
check( 'keep the device switches', blueworx_editor_visibility_hides_device_switches(), false );
$GLOBALS['scripts']  = array();
$GLOBALS['localize'] = array();
blueworx_editor_visibility_enqueue();
check( 'the script still loads, for the plain line', isset( $GLOBALS['scripts']['blueworx-editor-visibility'] ), true );
check( 'with the switches left in', $GLOBALS['localize']['blueworx-editor-visibility'][1]['hideSwitches'] ?? null, false );

echo "\nBefore WordPress had its own Hide (6.8), Spectra's switches stay for a client\n";
$GLOBALS['staff'] = false;
$GLOBALS['wp']    = '6.8.3';
check( 'switches kept', blueworx_editor_visibility_hides_device_switches(), false );
$GLOBALS['wp'] = '6.9';
check( 'taken away from 6.9', blueworx_editor_visibility_hides_device_switches(), true );
$GLOBALS['wp'] = '7.2';

echo "\nOther screens\n";
$GLOBALS['screen']  = (object) array( 'base' => 'site-editor' );
$GLOBALS['scripts'] = array();
blueworx_editor_visibility_enqueue();
check( 'the Site Editor gets nothing', $GLOBALS['scripts'], array() );
foreach ( array( 'post', 'page' ) as $type ) {
	$GLOBALS['screen']  = (object) array(
		'base'      => 'post',
		'post_type' => $type,
	);
	$GLOBALS['scripts'] = array();
	blueworx_editor_visibility_enqueue();
	check( "a $type gets the script", isset( $GLOBALS['scripts']['blueworx-editor-visibility'] ), true );
}
foreach ( array( 'wp_block', 'product', '' ) as $type ) {
	$GLOBALS['screen']  = (object) array(
		'base'      => 'post',
		'post_type' => $type,
	);
	$GLOBALS['scripts'] = array();
	blueworx_editor_visibility_enqueue();
	check( "'$type' (a synced pattern or another post type) gets nothing", $GLOBALS['scripts'], array() );
}
$GLOBALS['screen']  = null;
$GLOBALS['scripts'] = array();
blueworx_editor_visibility_enqueue();
check( 'no screen, no script', $GLOBALS['scripts'], array() );

finish();
