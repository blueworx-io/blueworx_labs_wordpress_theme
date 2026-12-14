<?php
/**
 * Carrying the old Theme > Header and Theme > Footer settings across.
 *
 * Until 2.40.0 the theme drew its own header and footer, set on two screens:
 * a layout for each, a header button, the footer credit on or off, and a menu
 * for each. Those screens are gone. The header is now built in Spectra Pro and
 * the footer is a shared block section, and each is made once from what the
 * site had set, so no site loses its header or footer on update.
 *
 * The settings are noted once, when the update first runs (a migration in
 * includes/upgrade.php), because the two things that use them can run at
 * different times: the footer on the first load, the headers whenever Spectra
 * Pro is there. The note is kept until both have been made, then removed.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The option holding the noted settings. */
define( 'BLUEWORX_FRAME_LEGACY_OPTION', 'blueworx_frame_legacy' );

/**
 * What the old screens held on a site that never touched them.
 *
 * @return array
 */
function blueworx_frame_legacy_defaults() {
	return array(
		'header_layout' => 'standard',
		'footer_layout' => 'standard',
		'button_label'  => '',
		'button_url'    => '',
		'credit'        => true,
		'menu_primary'  => 0,
		'menu_footer'   => 0,
		'frame_on'      => true,
	);
}

/**
 * Reads the old settings as they stand now. Pure apart from reading options.
 *
 * Read raw, not through the design settings: those no longer know the layouts.
 *
 * @param bool $frame_on Whether Site styles is on, which is whether the old header was drawn at all.
 * @return array
 */
function blueworx_frame_legacy_read( $frame_on ) {
	$legacy = blueworx_frame_legacy_defaults();
	$design = get_option( 'blueworx_design', array() );
	$frame  = get_option( 'blueworx_frame', array() );
	$menus  = get_theme_mod( 'nav_menu_locations' );
	$design = is_array( $design ) ? $design : array();
	$frame  = is_array( $frame ) ? $frame : array();
	$menus  = is_array( $menus ) ? $menus : array();

	if ( isset( $design['header'] ) && 'bold' === $design['header'] ) {
		$legacy['header_layout'] = 'bold';
	}

	if ( isset( $design['footer'] ) && 'logo' === $design['footer'] ) {
		$legacy['footer_layout'] = 'logo';
	}

	if ( isset( $frame['button_label'] ) && is_string( $frame['button_label'] ) ) {
		$legacy['button_label'] = sanitize_text_field( $frame['button_label'] );
	}

	if ( isset( $frame['button_url'] ) && is_string( $frame['button_url'] ) ) {
		$url    = esc_url_raw( trim( $frame['button_url'] ) );
		$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );

		// A web address, or a path on this site.
		if ( in_array( $scheme, array( 'http', 'https' ), true ) || 0 === strpos( $url, '/' ) ) {
			$legacy['button_url'] = $url;
		}
	}

	if ( array_key_exists( 'credit', $frame ) ) {
		$legacy['credit'] = (bool) $frame['credit'];
	}

	$legacy['menu_primary'] = isset( $menus['primary'] ) ? absint( $menus['primary'] ) : 0;
	$legacy['menu_footer']  = isset( $menus['footer'] ) ? absint( $menus['footer'] ) : 0;
	$legacy['frame_on']     = (bool) $frame_on;

	return $legacy;
}

/**
 * Notes the old settings, once. Never overwrites a note already made.
 *
 * @return void
 */
function blueworx_frame_legacy_snapshot() {
	if ( is_array( get_option( BLUEWORX_FRAME_LEGACY_OPTION, null ) ) ) {
		return;
	}

	add_option(
		BLUEWORX_FRAME_LEGACY_OPTION,
		blueworx_frame_legacy_read( function_exists( 'blueworx_feature_enabled' ) ? blueworx_feature_enabled( 'site_styles' ) : true ),
		'',
		false
	);
}

/**
 * The noted settings, or the defaults when nothing was noted.
 *
 * @return array
 */
function blueworx_frame_legacy() {
	$legacy = get_option( BLUEWORX_FRAME_LEGACY_OPTION, null );

	return is_array( $legacy ) ? array_merge( blueworx_frame_legacy_defaults(), $legacy ) : blueworx_frame_legacy_defaults();
}

/**
 * Forgets the old settings once the footer and the headers are both made.
 *
 * Also removes the old screens' option, which nothing reads any more.
 *
 * @return void
 */
function blueworx_frame_legacy_maybe_clear() {
	if ( blueworx_footer_block_id() <= 0 || ! blueworx_spectra_headers_done() ) {
		return;
	}

	delete_option( BLUEWORX_FRAME_LEGACY_OPTION );
	delete_option( 'blueworx_frame' );
}
