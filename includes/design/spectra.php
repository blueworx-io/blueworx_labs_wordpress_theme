<?php
/**
 * Site design system: Spectra Blocks uses the site's colours, fonts and sizes.
 *
 * Spectra's colour, font and size pickers read WordPress's own lists, so the
 * theme already offers its named colours, fonts and sizes there (output.php).
 * This file does what is left, and only while Spectra is active and Site styles
 * is on:
 *
 * - offers the site's spacing sizes, which follow the Design screen;
 * - takes everything else out of the pickers: WordPress's own colours,
 *   gradients and sizes, the custom colour / size controls, and the fonts and
 *   colours Spectra or an editor added themselves;
 * - stops Spectra loading fonts of its own, so a page only loads the theme's;
 * - stops Spectra's Global Styles adding colours or fonts of its own;
 * - clears WordPress's saved copy of these lists when the Design screen is
 *   saved, so a block set to "Main colour" follows the main colour even on a
 *   site with a persistent object cache.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether Spectra Blocks (or the older Spectra plugin) is active.
 *
 * @return bool
 */
function blueworx_spectra_active() {
	return defined( 'SPECTRA_BLOCKS_VER' ) || defined( 'UAGB_VER' );
}

/**
 * Whether the theme should be steering Spectra: Spectra is on, and so is Site
 * styles, which is what puts the site's colours, fonts and sizes on offer.
 *
 * @return bool
 */
function blueworx_spectra_steered() {
	return blueworx_spectra_active() && blueworx_feature_enabled( 'site_styles' );
}

/**
 * The spacing sizes on offer: the Design screen's spacing steps.
 *
 * The values are the named styles themselves, so a size follows the spacing
 * chosen on the Design screen.
 *
 * @return array[] Each with name, slug and size.
 */
function blueworx_spectra_spacing_sizes() {
	$steps = array(
		1  => __( 'Tiny', 'blueworx-labs-wordpress' ),
		2  => __( 'Extra small', 'blueworx-labs-wordpress' ),
		3  => __( 'Small', 'blueworx-labs-wordpress' ),
		4  => __( 'Medium', 'blueworx-labs-wordpress' ),
		6  => __( 'Large', 'blueworx-labs-wordpress' ),
		8  => __( 'Extra large', 'blueworx-labs-wordpress' ),
		12 => __( '2X large', 'blueworx-labs-wordpress' ),
		16 => __( '3X large', 'blueworx-labs-wordpress' ),
		24 => __( '4X large', 'blueworx-labs-wordpress' ),
	);

	$sizes = array();

	foreach ( $steps as $step => $name ) {
		$sizes[] = array(
			'name' => $name,
			'slug' => (string) $step,
			'size' => 'var(--space-' . $step . ')',
		);
	}

	return $sizes;
}

/**
 * Offers the site's spacing sizes and turns off every other choice.
 *
 * @param WP_Theme_JSON_Data $theme_json The theme's settings.
 * @return WP_Theme_JSON_Data
 */
function blueworx_spectra_picker_settings( $theme_json ) {
	if ( ! blueworx_spectra_steered() ) {
		return $theme_json;
	}

	return $theme_json->update_with(
		array(
			'version'  => 3,
			'settings' => array(
				'color'      => array(
					'defaultPalette'   => false,
					'defaultGradients' => false,
					'defaultDuotone'   => false,
					'custom'           => false,
					'customGradient'   => false,
					'customDuotone'    => false,
				),
				'typography' => array(
					'defaultFontSizes' => false,
					'customFontSize'   => false,
				),
				'spacing'    => array(
					'defaultSpacingSizes' => false,
					'customSpacingSize'   => false,
					'spacingSizes'        => blueworx_spectra_spacing_sizes(),
				),
			),
		)
	);
}
// After Spectra's own filters on this hook (priorities 15 and 20).
add_filter( 'wp_theme_json_data_theme', 'blueworx_spectra_picker_settings', 30 );
/**
 * The lists a client's own saved choices can add to, as paths into the settings.
 *
 * @return array[]
 */
function blueworx_spectra_added_lists() {
	return array(
		array( 'color', 'palette', 'custom' ),
		array( 'color', 'gradients', 'custom' ),
		array( 'color', 'duotone', 'custom' ),
		array( 'typography', 'fontFamilies', 'custom' ),
		array( 'typography', 'fontSizes', 'custom' ),
		array( 'spacing', 'spacingSizes', 'custom' ),
	);
}

/**
 * Holds the fonts a site had saved before Spectra adds its own.
 *
 * Spectra adds Inter and Cardo to the saved choices on every request. Those
 * are not content, so they come off again (blueworx_spectra_restore_saved_fonts);
 * a font a client saved earlier may be in use by published blocks, so it stays.
 *
 * @param WP_Theme_JSON_Data $theme_json The saved choices.
 * @return WP_Theme_JSON_Data
 */
function blueworx_spectra_keep_saved_fonts( $theme_json ) {
	$data = $theme_json->get_data();

	// get_data() gives each list flat, the saved fonts as one plain list.
	$GLOBALS['blueworx_spectra_saved_fonts'] = isset( $data['settings']['typography']['fontFamilies'] ) ? $data['settings']['typography']['fontFamilies'] : null;

	return $theme_json;
}
// Before Spectra's own filter on this hook, which runs at the default priority.
add_filter( 'wp_theme_json_data_user', 'blueworx_spectra_keep_saved_fonts', 5 );

/**
 * Takes the fonts Spectra added back out, and keeps the site's own saved ones.
 *
 * What is saved stays in the data WordPress builds the page from, so a
 * published block set in one of those fonts looks the same after an update.
 * Only the pickers stop offering them (blueworx_spectra_editor_lists).
 *
 * @param WP_Theme_JSON_Data $theme_json The saved choices.
 * @return WP_Theme_JSON_Data
 */
function blueworx_spectra_restore_saved_fonts( $theme_json ) {
	if ( ! blueworx_spectra_steered() ) {
		return $theme_json;
	}

	$data  = $theme_json->get_data();
	$saved = isset( $GLOBALS['blueworx_spectra_saved_fonts'] ) ? $GLOBALS['blueworx_spectra_saved_fonts'] : null;

	if ( ! isset( $data['settings']['typography']['fontFamilies'] ) ) {
		return $theme_json;
	}

	if ( null === $saved ) {
		unset( $data['settings']['typography']['fontFamilies'] );
	} else {
		$data['settings']['typography']['fontFamilies'] = $saved;
	}

	return new WP_Theme_JSON_Data( $data, 'custom' );
}
// Last, after Spectra's.
add_filter( 'wp_theme_json_data_user', 'blueworx_spectra_restore_saved_fonts', 100 );

/**
 * Stops the pickers offering colours, fonts and sizes saved on the site.
 *
 * Only the editor's lists are trimmed. The saved choices stay in the data the
 * page is built from, so a published block using one keeps its look.
 *
 * @param array $settings Block editor settings.
 * @return array
 */
function blueworx_spectra_editor_lists( $settings ) {
	if ( ! blueworx_spectra_steered() || empty( $settings['__experimentalFeatures'] ) || ! is_array( $settings['__experimentalFeatures'] ) ) {
		return $settings;
	}

	foreach ( blueworx_spectra_added_lists() as $path ) {
		$last = array_pop( $path );
		$node = &$settings['__experimentalFeatures'];

		foreach ( $path as $key ) {
			if ( ! isset( $node[ $key ] ) || ! is_array( $node[ $key ] ) ) {
				unset( $node );
				continue 2;
			}

			$node = &$node[ $key ];
		}

		unset( $node[ $last ] );
		unset( $node );
	}

	return $settings;
}
add_filter( 'block_editor_settings_all', 'blueworx_spectra_editor_lists', 30 );

/**
 * Spectra's font settings, and what the theme holds them at.
 *
 * Spectra downloads and serves fonts picked in its settings, or its own pair
 * (Inter and Cardo) when none is picked. Held off, only the theme's fonts load.
 *
 * @return array Option name => value.
 */
function blueworx_spectra_font_settings() {
	return array(
		'spectra_blocks_load_select_font_globally' => 'disabled',
		'spectra_blocks_select_font_globally'      => array(),
		'spectra_blocks_load_gfonts_locally'       => 'disabled',
		// The older Spectra (Ultimate Addons for Gutenberg) keeps the same settings under its own names.
		'uag_load_select_font_globally'            => 'disabled',
		'uag_select_font_globally'                 => array(),
		'uag_load_gfonts_locally'                  => 'disabled',
	);
}

/**
 * Holds Spectra's font settings off, and refuses a change to them.
 *
 * @return void
 */
function blueworx_spectra_hold_font_settings() {
	if ( ! blueworx_spectra_steered() ) {
		return;
	}

	foreach ( blueworx_spectra_font_settings() as $option => $value ) {
		add_filter(
			'pre_option_' . $option,
			static function () use ( $value ) {
				return $value;
			}
		);
		// A saved change is dropped: the setting stays as it was.
		add_filter(
			'pre_update_option_' . $option,
			static function ( $new_value, $old_value ) {
				return $old_value;
			},
			10,
			2
		);
	}
}
// Spectra is loaded by now, and WordPress has not yet read the options.
add_action( 'init', 'blueworx_spectra_hold_font_settings', 0 );

/**
 * Where Spectra keeps its Style Guide: a site option and, per page, post meta.
 *
 * @return string
 */
function blueworx_spectra_style_guide_key() {
	return 'spectra_blocks_pro_style_guide';
}

/**
 * Makes the Design screen win over a Style Guide saved before the theme took over.
 *
 * A saved Style Guide repaints the theme's Main colour and the others, in the
 * page's styles (Spectra Blocks) or in the colour lists (Pro). Read as empty,
 * the site and every page have none, and the Design screen's colours stand.
 * What was saved is left in the database untouched.
 *
 * @return void
 */
function blueworx_spectra_hold_style_guide() {
	if ( ! blueworx_spectra_steered() ) {
		return;
	}

	$key = blueworx_spectra_style_guide_key();

	add_filter(
		'pre_option_' . $key,
		static function () {
			return array();
		}
	);
	add_filter(
		'get_post_metadata',
		static function ( $value, $post_id, $meta_key, $single = false ) use ( $key ) {
			if ( $key !== $meta_key ) {
				return $value;
			}

			// A single lookup expects a value, a list lookup a list.
			return $single ? '' : array();
		},
		10,
		4
	);
}
add_action( 'init', 'blueworx_spectra_hold_style_guide', 0 );

/**
 * The Spectra routes that add colours or fonts, as patterns.
 *
 * @return string[] Patterns for the route.
 */
function blueworx_spectra_locked_routes() {
	return array(
		// Its own colours: the style guide, its custom colours, its live preview.
		'#^/spectra-blocks/v1/style-guide/(config|preview)/?$#i',
		// Its own variables, which is where a colour or a font gets named.
		'#^/spectra-blocks/v1/global-styles/custom-vars/?$#i',
	);
}

/**
 * The parts of a Global Styles import that set colours or fonts for a whole
 * site or page: its variables, colour presets, root and scope styles, and the
 * rules and imports that can pull a font in.
 *
 * @return string[]
 */
function blueworx_spectra_import_buckets() {
	return array( 'variables', 'presetLock', 'rootStyles', 'rootRules', 'scopeVars', 'atRules', 'imports' );
}

/**
 * Takes the colours and fonts out of a Global Styles import and lets the rest save.
 *
 * @param WP_REST_Request $request The request, changed in place.
 * @return void
 */
function blueworx_spectra_strip_import( $request ) {
	$payload = $request->get_param( 'payload' );

	if ( ! is_array( $payload ) ) {
		return;
	}

	$request->set_param( 'payload', array_diff_key( $payload, array_flip( blueworx_spectra_import_buckets() ) ) );
}

/**
 * Refuses a change to Spectra's Global Styles that adds a colour or a font.
 *
 * Reading stays open, so Spectra's screens still load.
 *
 * @param mixed           $result  Response so far; null to carry on.
 * @param WP_REST_Server  $server  The server.
 * @param WP_REST_Request $request The request.
 * @return mixed
 */
function blueworx_spectra_lock_global_styles( $result, $server, $request ) {
	if ( null !== $result || ! blueworx_spectra_steered() || in_array( $request->get_method(), array( 'GET', 'HEAD', 'OPTIONS' ), true ) ) {
		return $result;
	}

	// An import is let through, without the parts that set colours or fonts.
	if ( preg_match( '#^/spectra-blocks/v1/global-styles/(save|sitewide)/?$#i', $request->get_route() ) ) {
		blueworx_spectra_strip_import( $request );

		return $result;
	}

	foreach ( blueworx_spectra_locked_routes() as $pattern ) {
		if ( preg_match( $pattern, $request->get_route() ) ) {
			return new WP_Error(
				'blueworx_spectra_locked',
				__( 'Colours and fonts come from the site\'s Design screen, so they cannot be added here.', 'blueworx-labs-wordpress' ),
				array( 'status' => 403 )
			);
		}
	}

	return $result;
}
add_filter( 'rest_pre_dispatch', 'blueworx_spectra_lock_global_styles', 10, 3 );

/**
 * Hides the parts of Spectra's inspector that take any colour.
 *
 * Spectra draws these itself, so WordPress's custom colour settings do not
 * reach them: a free colour picker inside its Advanced Gradient colour boxes, a
 * "custom colour" button on its border colour, and the Advanced Gradient
 * switches, which start a gradient from a blue of Spectra's own on top of the
 * colour chosen. What is left is the site's palette.
 *
 * @return string CSS.
 */
function blueworx_spectra_editor_css() {
	return '.block-editor-panel-color-gradient-settings__dropdown-content .components-color-picker,'
		. '.components-color-palette__custom-color-wrapper{display:none !important}';
}

/**
 * The script that hides Spectra's Advanced Gradient switches.
 *
 * They have no class of their own to hide by, so they are found by their label,
 * read in the language Spectra shows them in.
 *
 * @return string JavaScript.
 */
function blueworx_spectra_editor_script() {
	return <<<'JS'
( function () {
	var labels = [ wp.i18n.__( 'Enable Advanced Gradients', 'spectra-blocks' ), wp.i18n.__( 'Use Advanced Gradient', 'spectra-blocks' ) ];
	var queued = false;
	function hide() {
		queued = false;
		document.querySelectorAll( '.components-toggle-control' ).forEach( function ( el ) {
			var text = el.textContent || '';
			if ( labels.some( function ( label ) { return 0 === text.indexOf( label ); } ) ) { el.style.display = 'none'; }
		} );
	}
	new MutationObserver( function () { if ( ! queued ) { queued = true; window.requestAnimationFrame( hide ); } } ).observe( document.body, { childList: true, subtree: true } );
} )();
JS;
}

/**
 * Puts that CSS and script on the editor's own screen, where the inspector lives.
 *
 * @return void
 */
function blueworx_spectra_enqueue_editor_assets() {
	if ( ! blueworx_spectra_steered() ) {
		return;
	}

	wp_add_inline_style( 'wp-edit-blocks', blueworx_spectra_editor_css() );
	wp_add_inline_script( 'wp-edit-post', blueworx_spectra_editor_script() );
}
add_action( 'enqueue_block_editor_assets', 'blueworx_spectra_enqueue_editor_assets' );

/**
 * Clears WordPress's saved copy of the colour, font and size lists.
 *
 * WordPress keeps the built lists, and with a persistent object cache they
 * would go on showing the old colours after the Design screen is saved.
 *
 * @return void
 */
function blueworx_spectra_refresh_lists() {
	if ( function_exists( 'wp_clean_theme_json_cache' ) ) {
		wp_clean_theme_json_cache();
	}
}
add_action( 'update_option_blueworx_design', 'blueworx_spectra_refresh_lists' );
add_action( 'add_option_blueworx_design', 'blueworx_spectra_refresh_lists' );
