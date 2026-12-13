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
 * The lists a client's own saved choices, or Spectra, can add to.
 *
 * @return array[] Each a path into the settings.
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
 * Takes out the colours, fonts and sizes Spectra or an editor added themselves.
 *
 * Spectra adds Inter and Cardo, and a client can add more through Spectra or
 * the font library; only the theme's own should be there.
 *
 * @param WP_Theme_JSON_Data $theme_json The saved choices.
 * @return WP_Theme_JSON_Data
 */
function blueworx_spectra_drop_added_lists( $theme_json ) {
	if ( ! blueworx_spectra_steered() ) {
		return $theme_json;
	}

	$data = $theme_json->get_data();

	if ( empty( $data['settings'] ) || ! is_array( $data['settings'] ) ) {
		return $theme_json;
	}

	foreach ( blueworx_spectra_added_lists() as $path ) {
		$last = array_pop( $path );
		$node = &$data['settings'];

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

	return new WP_Theme_JSON_Data( $data, 'custom' );
}
// Last, so it also removes what Spectra added at the default priority.
add_filter( 'wp_theme_json_data_user', 'blueworx_spectra_drop_added_lists', 100 );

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
 * The Spectra routes that add colours or fonts, as patterns.
 *
 * @return string[] Patterns for the route.
 */
function blueworx_spectra_locked_routes() {
	return array(
		// Its own colours: the style guide, its custom colours, its live preview.
		'#^/spectra-blocks/v1/style-guide/(config|preview)/?$#',
		// Its own variables, which is where a colour or a font gets named.
		'#^/spectra-blocks/v1/global-styles/custom-vars/?$#',
	);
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
