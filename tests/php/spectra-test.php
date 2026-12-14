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

/**
 * The slice of WP_Theme_JSON_Data the theme touches.
 */
class WP_Theme_JSON_Data {
	/**
	 * The settings.
	 *
	 * @var array
	 */
	public $data;

	/**
	 * Where they came from.
	 *
	 * @var string
	 */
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

/**
 * The slice of WP_REST_Request the theme touches.
 */
class WP_REST_Request {
	/**
	 * Its parameters.
	 *
	 * @var array
	 */
	public $params = array();

	/**
	 * The method.
	 *
	 * @var string
	 */
	private $method;

	/**
	 * The route.
	 *
	 * @var string
	 */
	private $route;

	public function __construct( $method, $route, $params = array() ) {
		$this->method = $method;
		$this->route  = $route;
		$this->params = $params;
	}
	public function get_method() {
		return $this->method;
	}
	public function get_route() {
		return $this->route;
	}
	public function get_param( $key ) {
		return isset( $this->params[ $key ] ) ? $this->params[ $key ] : null;
	}
	public function set_param( $key, $value ) {
		$this->params[ $key ] = $value;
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

// The saved choices as WordPress hands them to the filters: get_data() gives
// each list flat, not split by where it came from.
$saved = array(
	'settings' => array(
		'color'      => array( 'palette' => array( array( 'slug' => 'brand' ) ) ),
		'typography' => array(
			'fontFamilies' => array( array( 'slug' => 'inter' ), array( 'slug' => 'cardo' ) ),
		),
	),
);

// The editor's lists are split by where they came from.
$editor_features = array(
	'color'      => array( 'palette' => array( 'custom' => array( array( 'slug' => 'brand' ) ) ) ),
	'typography' => array(
		'fontFamilies' => array(
			'theme'  => array( array( 'slug' => 'heading' ) ),
			'custom' => array( array( 'slug' => 'inter' ), array( 'slug' => 'cardo' ) ),
		),
	),
);

/**
 * Runs the saved choices through the user-layer filters the way WordPress does,
 * with a filter of Spectra's own between the theme's two, adding its fonts.
 *
 * @param array $data The saved choices.
 * @return array What the filters leave.
 */
function user_layer( $data ) {
	$theme_json = new WP_Theme_JSON_Data( $data, 'custom' );
	foreach ( $GLOBALS['filters']['wp_theme_json_data_user'] as $entry ) {
		if ( 10 === $entry[1] ) {
			continue;
		}
		if ( 100 === $entry[1] ) {
			// Spectra's filter, at the default priority, runs just before this one.
			$theme_json->data['settings']['typography']['fontFamilies'][] = array( 'slug' => 'spectra-inter' );
		}
		$theme_json = call_user_func( $entry[0], $theme_json );
	}
	return $theme_json->get_data();
}

$clean = user_layer( $saved );
check( 'a font the site saved earlier stays, for blocks already published', array_column( $clean['settings']['typography']['fontFamilies'], 'slug' ), array( 'inter', 'cardo' ) );
check( 'the font Spectra adds is taken out again', in_array( 'spectra-inter', array_column( $clean['settings']['typography']['fontFamilies'], 'slug' ), true ), false );
check( 'no list gains an entry without a name', in_array( null, array_column( $clean['settings']['typography']['fontFamilies'], 'slug' ), true ), false );
check( 'no origin key is left inside a list', isset( $clean['settings']['typography']['fontFamilies']['custom'] ), false );
check( 'a colour the site saved earlier stays', $clean['settings']['color']['palette'], array( array( 'slug' => 'brand' ) ) );
check( 'with none saved, Spectra\'s font is still taken out', isset( user_layer( array( 'settings' => array() ) )['settings']['typography']['fontFamilies'] ), false );

$editor = apply_test_filter( 'block_editor_settings_all', array( '__experimentalFeatures' => $editor_features ) );
check( 'the pickers do not offer a saved font', isset( $editor['__experimentalFeatures']['typography']['fontFamilies']['custom'] ), false );
check( 'the pickers do not offer a saved colour', isset( $editor['__experimentalFeatures']['color']['palette']['custom'] ), false );
check( 'the theme\'s own fonts stay in the pickers', $editor['__experimentalFeatures']['typography']['fontFamilies']['theme'], array( array( 'slug' => 'heading' ) ) );
check( 'no features is fine', apply_test_filter( 'block_editor_settings_all', array() ), array() );

echo "\nSpectra's own fonts\n";
$settings = blueworx_spectra_font_settings();
check( 'fonts picked in Spectra are not loaded', $settings['spectra_blocks_load_select_font_globally'], 'disabled' );
check( 'none are picked', $settings['spectra_blocks_select_font_globally'], array() );
check( 'nothing is downloaded to the site', $settings['spectra_blocks_load_gfonts_locally'], 'disabled' );
check( 'the older Spectra fonts are held off too', array( $settings['uag_load_select_font_globally'], $settings['uag_select_font_globally'], $settings['uag_load_gfonts_locally'] ), array( 'disabled', array(), 'disabled' ) );
blueworx_spectra_hold_font_settings();
check( 'the older Spectra load switch reads as off', apply_test_filter( 'pre_option_uag_load_select_font_globally', false ), 'disabled' );
check( 'the load switch reads as off', apply_test_filter( 'pre_option_spectra_blocks_load_select_font_globally', false ), 'disabled' );
check( 'a saved change is dropped', apply_test_filter( 'pre_update_option_spectra_blocks_load_select_font_globally', 'enabled', 'disabled' ), 'disabled' );

echo "\nA Style Guide saved before the theme took over\n";
blueworx_spectra_hold_style_guide();
check( 'the site reads as having none', apply_test_filter( 'pre_option_spectra_blocks_pro_style_guide', false ), array() );
check( 'a page reads as having none', apply_test_filter( 'get_post_metadata', null, 5, 'spectra_blocks_pro_style_guide', true ), '' );
check( 'a list lookup gets an empty list', apply_test_filter( 'get_post_metadata', null, 5, 'spectra_blocks_pro_style_guide', false ), array() );
check( 'other post meta is left alone', apply_test_filter( 'get_post_metadata', null, 5, '_edit_lock' ), null );

echo "\nGlobal Styles\n";
function locked( $method, $route ) {
	$result = apply_test_filter( 'rest_pre_dispatch', null, null, new WP_REST_Request( $method, $route ) );
	return $result instanceof WP_Error ? $result->code : null;
}
check( 'adding a variable is refused', locked( 'POST', '/spectra-blocks/v1/global-styles/custom-vars' ), 'blueworx_spectra_locked' );
check( 'adding a style guide colour is refused', locked( 'POST', '/spectra-blocks/v1/style-guide/config' ), 'blueworx_spectra_locked' );
check( 'a route in other letter case is refused too', locked( 'POST', '/Spectra-Blocks/v1/global-styles/Custom-Vars' ), 'blueworx_spectra_locked' );
check( 'reading variables still works', locked( 'GET', '/spectra-blocks/v1/global-styles/custom-vars' ), null );
$import = new WP_REST_Request(
	'POST',
	'/spectra-blocks/v1/global-styles/save',
	array(
		'scope'   => 'global',
		'payload' => array(
			'v'          => '1',
			'classes'    => array( 'gs-card' => array( 'padding' => '1rem' ) ),
			'presetLock' => array( '--wp--preset--color--primary' => '#f0f' ),
			'variables'  => array( '--brand-font' => 'Comic Sans MS' ),
			'imports'    => array( 'https://fonts.googleapis.com/css2?family=Lato' ),
		),
	)
);
check( 'an import is let through', apply_test_filter( 'rest_pre_dispatch', null, null, $import ), null );
check( 'an import keeps what is not a colour or a font', array_keys( $import->get_param( 'payload' ) ), array( 'v', 'classes' ) );
check( 'other routes are untouched', locked( 'POST', '/wp/v2/posts' ), null );

echo "\nThe editor's own screen\n";
check( 'Spectra\'s custom colour pickers are hidden', false !== strpos( blueworx_spectra_editor_css(), '.components-color-picker' ), true );
check( 'its Advanced Gradient switches are looked for by label', false !== strpos( blueworx_spectra_editor_script(), 'Enable Advanced Gradients' ), true );

echo "\nThe Design screen\n";
apply_test_filter( 'update_option_blueworx_design', null );
check( 'saving it clears WordPress\'s saved lists', $GLOBALS['cache_clears'], 1 );

finish();
