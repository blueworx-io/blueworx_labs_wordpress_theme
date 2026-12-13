<?php
/**
 * Spectra Blocks and the site design: what the theme turns on and off for it.
 *
 * Run with: php tests/php/spectra-test.php
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter
// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment

require __DIR__ . '/stubs.php';

$GLOBALS['filters']  = array();
$GLOBALS['features'] = array( 'site_styles' => true );

function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['filters'][ $hook ][] = array( $callback, $priority );
}
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	add_filter( $hook, $callback, $priority, $args );
}
function blueworx_feature_enabled( $key ) {
	return ! empty( $GLOBALS['features'][ $key ] );
}
function apply_test_filter( $hook, $value, ...$args ) {
	foreach ( $GLOBALS['filters'][ $hook ] ?? array() as $entry ) {
		$value = call_user_func( $entry[0], $value, ...$args );
	}
	return $value;
}
function wp_clean_theme_json_cache() {
	++$GLOBALS['cache_clears'];
}

/** The slice of WP_Theme_JSON_Data the theme touches. */
class WP_Theme_JSON_Data {
	public $data;
	public $origin;
	public function __construct( $data = array(), $origin = 'theme' ) {
		$this->data   = $data;
		$this->origin = $origin;
	}
	public function get_data() {
		return $this->data;
	}
	public function update_with( $new ) {
		$this->data = array_replace_recursive( $this->data, $new );
		return $this;
	}
}

class WP_REST_Request {
	public function __construct( private $method, private $route ) {}
	public function get_method() {
		return $this->method;
	}
	public function get_route() {
		return $this->route;
	}
}

$GLOBALS['cache_clears'] = 0;

require __DIR__ . '/../../includes/design/spectra.php';

function settings_after( $hook, $data, $origin = 'theme' ) {
	return apply_test_filter( $hook, new WP_Theme_JSON_Data( $data, $origin ) )->get_data();
}

echo "Without Spectra\n";
check( 'not active', blueworx_spectra_active(), false );
$plain = settings_after( 'wp_theme_json_data_theme', array( 'settings' => array() ) );
check( 'the theme leaves WordPress as it was', $plain, array( 'settings' => array() ) );
check( 'the REST lock stays out of the way', apply_test_filter( 'rest_pre_dispatch', null, null, new WP_REST_Request( 'POST', '/spectra-blocks/v1/global-styles/custom-vars' ) ), null );

define( 'SPECTRA_BLOCKS_VER', '1.0.19' );

echo "\nWith Spectra\n";
check( 'active', blueworx_spectra_active(), true );

$theme = settings_after( 'wp_theme_json_data_theme', array( 'settings' => array() ) )['settings'];
check( 'WordPress colours are off', $theme['color']['defaultPalette'], false );
check( 'WordPress gradients are off', $theme['color']['defaultGradients'], false );
check( 'custom colours are off', $theme['color']['custom'], false );
check( 'WordPress text sizes are off', $theme['typography']['defaultFontSizes'], false );
check( 'custom text sizes are off', $theme['typography']['customFontSize'], false );
check( 'WordPress spacing sizes are off', $theme['spacing']['defaultSpacingSizes'], false );
check( 'custom spacing is off', $theme['spacing']['customSpacingSize'], false );
check( 'the theme\'s spacing steps are on offer', array_column( $theme['spacing']['spacingSizes'], 'slug' ), array( '1', '2', '3', '4', '6', '8', '12', '16', '24' ) );
check( 'a spacing step reads the named style', $theme['spacing']['spacingSizes'][3]['size'], 'var(--space-4)' );

$GLOBALS['features']['site_styles'] = false;
check( 'with Site styles off, nothing changes', settings_after( 'wp_theme_json_data_theme', array( 'settings' => array() ) ), array( 'settings' => array() ) );
$GLOBALS['features']['site_styles'] = true;

$saved = array(
	'settings' => array(
		'color'      => array( 'palette' => array( 'custom' => array( array( 'slug' => 'brand' ) ) ) ),
		'typography' => array(
			'fontFamilies' => array(
				'theme'  => array( array( 'slug' => 'heading' ) ),
				'custom' => array( array( 'slug' => 'inter' ), array( 'slug' => 'cardo' ) ),
			),
		),
	),
);
$clean = settings_after( 'wp_theme_json_data_user', $saved, 'custom' );
check( 'fonts Spectra or an editor added are removed', isset( $clean['settings']['typography']['fontFamilies']['custom'] ), false );
check( 'colours an editor added are removed', isset( $clean['settings']['color']['palette']['custom'] ), false );
check( 'the theme\'s own fonts stay', $clean['settings']['typography']['fontFamilies']['theme'], array( array( 'slug' => 'heading' ) ) );
check( 'an empty saved set is fine', settings_after( 'wp_theme_json_data_user', array(), 'custom' ), array() );

echo "\nSpectra's own fonts\n";
$settings = blueworx_spectra_font_settings();
check( 'fonts picked in Spectra are not loaded', $settings['spectra_blocks_load_select_font_globally'], 'disabled' );
check( 'none are picked', $settings['spectra_blocks_select_font_globally'], array() );
check( 'nothing is downloaded to the site', $settings['spectra_blocks_load_gfonts_locally'], 'disabled' );
blueworx_spectra_hold_font_settings();
check( 'the load switch reads as off', apply_test_filter( 'pre_option_spectra_blocks_load_select_font_globally', false ), 'disabled' );
check( 'a saved change is dropped', apply_test_filter( 'pre_update_option_spectra_blocks_load_select_font_globally', 'enabled', 'disabled' ), 'disabled' );

echo "\nGlobal Styles\n";
function locked( $method, $route ) {
	$result = apply_test_filter( 'rest_pre_dispatch', null, null, new WP_REST_Request( $method, $route ) );
	return $result instanceof WP_Error ? $result->code : null;
}
check( 'adding a variable is refused', locked( 'POST', '/spectra-blocks/v1/global-styles/custom-vars' ), 'blueworx_spectra_locked' );
check( 'adding a style guide colour is refused', locked( 'POST', '/spectra-blocks/v1/style-guide/config' ), 'blueworx_spectra_locked' );
check( 'reading variables still works', locked( 'GET', '/spectra-blocks/v1/global-styles/custom-vars' ), null );
check( 'other routes are untouched', locked( 'POST', '/wp/v2/posts' ), null );

echo "\nThe Design screen\n";
apply_test_filter( 'update_option_blueworx_design', null );
check( 'saving it clears WordPress\'s saved lists', $GLOBALS['cache_clears'], 1 );

finish();
