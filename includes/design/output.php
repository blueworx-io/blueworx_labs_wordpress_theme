<?php
/**
 * Site design system: putting it on the page.
 *
 * Two layers, deliberately separate:
 *
 * - The named styles and the chosen fonts, on every public page and in the
 *   block editor. They style nothing on their own, so they are always there
 *   for plugins to read. A plugin declares the blueworx-design style handle as
 *   a dependency to be sure they come first.
 * - The base site styles (assets/css/site.css), which style plain WordPress
 *   content from those names. Behind the site_styles switch, because turning
 *   them on restyles every page — which a site that already had the theme must
 *   choose, not get from an update.
 *
 * Never on admin screens: those keep the BlueWorx admin design system.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The CSS every page and the editor get: font faces, then the named styles.
 *
 * @return string CSS.
 */
function blueworx_design_page_css() {
	return blueworx_design_font_face_css() . blueworx_design_css() . blueworx_design_intro_css();
}

/**
 * Registers the design system's style handle, on every kind of request.
 *
 * Registered everywhere, and not only on public pages, because plugins are
 * told to depend on it and WordPress silently drops a stylesheet whose
 * dependency is missing — a plugin's editor or admin styles would vanish.
 *
 * @return void
 */
function blueworx_design_register() {
	// No file: the handle exists to carry the inline block and to be depended on.
	wp_register_style( 'blueworx-design', false, array(), BLUEWORX_LABS_VERSION );
	wp_add_inline_style( 'blueworx-design', blueworx_design_page_css() );
}
add_action( 'init', 'blueworx_design_register' );

/**
 * The site icon when there is none: the design's small mark.
 *
 * The Site Icon (Settings > General) is the browser tab icon, the phone home
 * screen icon and the square mark some plugins draw in a corner. The design
 * screen already holds a square "small mark" for exactly those tight spaces, so
 * a site that has no icon of its own uses that instead of showing nothing. An
 * icon that is there, whether saved under Settings > General or supplied by a
 * plugin, always wins.
 *
 * Works through core's own `get_site_icon_url`, so the tab icon, the touch
 * icons and every plugin that asks for the site icon all follow it.
 *
 * "None" is an empty address, or the WordPress logo core offers for a request
 * to /favicon.ico, which is not an icon the site chose. A saved icon whose
 * image has gone also comes back empty, so the mark covers that too.
 *
 * Where the settings screen draws its Site Icon controls (in the page, after
 * its notices and before its footer; a plugin's own page under Settings has
 * none of these), core's own answer is kept, or they would
 * show a "Remove Site Icon" button for an icon that was never saved, which
 * saving cannot remove. The icon tags in the page's head, and plugins asking in
 * a notice or the footer, still follow the design.
 *
 * @param string $url     The icon found so far, or what core falls back to.
 * @param int    $size    Size asked for, in pixels.
 * @param int    $blog_id Site the icon is asked for; 0 for the current one.
 * @return string The icon's address.
 */
function blueworx_design_site_icon_fallback( $url, $size = 512, $blog_id = 0 ) {
	global $pagenow, $plugin_page;

	$url = (string) $url;

	// The WordPress logo is core's own address for a /favicon.ico request (the
	// blue file before WordPress 6.x moved to the gray one); an icon of the
	// site's own with a similar name is not that.
	if (
		'' !== $url
		&& includes_url( 'images/w-logo-gray-white-bg.png' ) !== $url
		&& includes_url( 'images/w-logo-blue-white-bg.png' ) !== $url
	) {
		return $url;
	}

	if ( is_admin() ) {
		// The Customizer's controls are drawn by script, not in a body that can
		// be told from its head, so the whole screen keeps core's answer.
		if ( 'customize.php' === $pagenow ) {
			return $url;
		}

		// Settings > General draws its tags in the head and its controls in the
		// page, after the notices and before the footer. Plugins asking in a
		// notice or in the footer still get the design's mark.
		if (
			'options-general.php' === $pagenow
			&& empty( $plugin_page )
			&& did_action( 'all_admin_notices' ) && ! doing_action( 'all_admin_notices' )
			&& ! did_action( 'in_admin_footer' )
		) {
			return $url;
		}
	}

	// Core has put the current site back before this filter runs, so a request
	// for another site's icon has to look at that site, not this one.
	$switched = false;

	if ( ! empty( $blog_id ) && function_exists( 'is_multisite' ) && is_multisite() && get_current_blog_id() !== (int) $blog_id ) {
		switch_to_blog( (int) $blog_id );
		$switched = true;
	}

	$settings = blueworx_design_settings();
	$size     = max( 1, (int) $size );
	$mark     = empty( $settings['logo_mark'] ) ? false : wp_get_attachment_image_url( (int) $settings['logo_mark'], array( $size, $size ) );

	if ( $switched ) {
		restore_current_blog();
	}

	return $mark ? $mark : $url;
}
add_filter( 'get_site_icon_url', 'blueworx_design_site_icon_fallback', 10, 3 );

/**
 * Adds the design system to public pages.
 *
 * @return void
 */
function blueworx_design_enqueue() {
	wp_enqueue_style( 'blueworx-design' );

	if ( blueworx_feature_enabled( 'site_styles' ) ) {
		wp_enqueue_style( 'blueworx-site', BLUEWORX_LABS_URL . 'assets/css/site.css', array( 'blueworx-design' ), BLUEWORX_LABS_VERSION );
	}
}
// Early, so a plugin enqueuing at the default priority finds the handle ready.
add_action( 'wp_enqueue_scripts', 'blueworx_design_enqueue', 5 );

/**
 * Gives the block editor the same named styles, fonts and base styles.
 *
 * Passed as editor settings rather than enqueued, so WordPress scopes them to
 * the content area — and into the editor's frame when it has one — instead of
 * restyling the editor's own controls.
 *
 * @param array $settings Block editor settings.
 * @return array
 */
function blueworx_design_editor_settings( $settings ) {
	$css = blueworx_design_page_css();

	if ( blueworx_feature_enabled( 'site_styles' ) ) {
		$css .= (string) file_get_contents( BLUEWORX_LABS_PATH . 'assets/css/site.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file in the theme, not a remote URL.
	}

	$settings['styles']   = isset( $settings['styles'] ) && is_array( $settings['styles'] ) ? $settings['styles'] : array();
	$settings['styles'][] = array( 'css' => $css );

	return $settings;
}
add_filter( 'block_editor_settings_all', 'blueworx_design_editor_settings' );

/**
 * Offers the site's colours and type sizes in the block editor.
 *
 * So a colour or size picked for a block is one of the design system's, and
 * follows it when the design changes.
 *
 * Only with Site styles on. Replacing the palette and sizes changes what a
 * site's existing content looks like and what its editors can pick, which a
 * site that already had the theme must choose rather than get from an update.
 *
 * @return void
 */
function blueworx_design_editor_supports() {
	if ( ! blueworx_feature_enabled( 'site_styles' ) ) {
		return;
	}

	$t = blueworx_design_tokens();

	$colors = array(
		'primary'     => array( __( 'Main colour', 'blueworx-labs-wordpress' ), '--color-primary' ),
		'accent'      => array( __( 'Second colour', 'blueworx-labs-wordpress' ), '--color-accent' ),
		'third'       => array( __( 'Third colour', 'blueworx-labs-wordpress' ), '--color-third' ),
		'fourth'      => array( __( 'Fourth colour', 'blueworx-labs-wordpress' ), '--color-fourth' ),
		// Soft fills behind the third and fourth colours.
		'third-tint'  => array( __( 'Third colour, tint', 'blueworx-labs-wordpress' ), '--color-third-tint' ),
		'fourth-tint' => array( __( 'Fourth colour, tint', 'blueworx-labs-wordpress' ), '--color-fourth-tint' ),
		// Not "text": core puts has-text-color on every block with a text colour,
		// and a palette colour with that slug would repaint all of them.
		'ink'         => array( __( 'Text', 'blueworx-labs-wordpress' ), '--color-text' ),
		'muted'       => array( __( 'Secondary text', 'blueworx-labs-wordpress' ), '--color-text-muted' ),
		'surface'     => array( __( 'Panel', 'blueworx-labs-wordpress' ), '--color-surface' ),
		'bg'          => array( __( 'Background', 'blueworx-labs-wordpress' ), '--color-bg' ),
	);

	$palette = array();

	foreach ( $colors as $slug => $color ) {
		$palette[] = array(
			'name'  => $color[0],
			'slug'  => $slug,
			'color' => $t[ $color[1] ],
		);
	}

	$sizes = array(
		'small' => array( __( 'Small', 'blueworx-labs-wordpress' ), '--text-small' ),
		'body'  => array( __( 'Body', 'blueworx-labs-wordpress' ), '--text-body' ),
		'lead'  => array( __( 'Lead', 'blueworx-labs-wordpress' ), '--text-lead' ),
		'h3'    => array( __( 'Heading 3', 'blueworx-labs-wordpress' ), '--text-h3' ),
		'h2'    => array( __( 'Heading 2', 'blueworx-labs-wordpress' ), '--text-h2' ),
		'h1'    => array( __( 'Heading 1', 'blueworx-labs-wordpress' ), '--text-h1' ),
	);

	$font_sizes = array();

	foreach ( $sizes as $slug => $size ) {
		$font_sizes[] = array(
			'name' => $size[0],
			'slug' => $slug,
			'size' => (int) $t[ $size[1] ],
		);
	}

	add_theme_support( 'editor-color-palette', $palette );
	add_theme_support( 'editor-font-sizes', $font_sizes );
}
add_action( 'after_setup_theme', 'blueworx_design_editor_supports' );

/**
 * Offers the site's four fonts in the block editor's font picker.
 *
 * Each points at its named style, so text set in the label font follows the
 * Design screen when the font there changes. Block plugins that use the
 * editor's own font picker get them too.
 *
 * Only with Site styles on, for the same reason as blueworx_design_editor_supports().
 *
 * @param WP_Theme_JSON_Data $theme_json The theme's settings.
 * @return WP_Theme_JSON_Data
 */
function blueworx_design_font_families( $theme_json ) {
	if ( ! blueworx_feature_enabled( 'site_styles' ) ) {
		return $theme_json;
	}

	return $theme_json->update_with(
		array(
			'version'  => 3,
			'settings' => array(
				'typography' => array(
					'fontFamilies' => array(
						array(
							'name'       => __( 'Heading font', 'blueworx-labs-wordpress' ),
							'slug'       => 'heading',
							'fontFamily' => 'var(--font-heading)',
						),
						array(
							'name'       => __( 'Body font', 'blueworx-labs-wordpress' ),
							'slug'       => 'body',
							'fontFamily' => 'var(--font-body)',
						),
						array(
							'name'       => __( 'Label font', 'blueworx-labs-wordpress' ),
							'slug'       => 'label',
							'fontFamily' => 'var(--font-label)',
						),
						array(
							'name'       => __( 'Intro font', 'blueworx-labs-wordpress' ),
							'slug'       => 'intro',
							'fontFamily' => 'var(--font-intro)',
						),
					),
				),
			),
		)
	);
}
add_filter( 'wp_theme_json_data_theme', 'blueworx_design_font_families' );

/**
 * Tells WordPress, and so the block editor and Spectra, the site's content width.
 *
 * WordPress's layout width (contentSize) is what a constrained group, the
 * editor's canvas and Spectra's "theme width" containers read. Pointed at the
 * named styles, they follow the three widths on the Design screen, and change
 * with the screen size because the named styles do.
 *
 * Only with Site styles on, for the same reason as blueworx_design_editor_supports().
 *
 * @param WP_Theme_JSON_Data $theme_json The theme's settings.
 * @return WP_Theme_JSON_Data
 */
function blueworx_design_layout_widths( $theme_json ) {
	if ( ! blueworx_feature_enabled( 'site_styles' ) ) {
		return $theme_json;
	}

	return $theme_json->update_with(
		array(
			'version'  => 3,
			'settings' => array(
				'layout' => array(
					'contentSize' => 'var(--width-page)',
					'wideSize'    => 'var(--width-wide)',
				),
			),
		)
	);
}
add_filter( 'wp_theme_json_data_theme', 'blueworx_design_layout_widths' );

/**
 * Replaces WordPress's own button colours and block gap with the site's.
 *
 * Core's theme.json paints every button dark grey (#32373c) with class-level
 * weight, which beats site.css: its rules sit in :where() so a plugin's own
 * styles always win, and that means core's win too. Changing the defaults at
 * source keeps both halves honest: the site's buttons take the site's colours,
 * in the editor and on the page, and site.css keeps carrying no weight.
 *
 * Only with Site styles on, for the same reason as blueworx_design_editor_supports().
 *
 * @param WP_Theme_JSON_Data $theme_json Core's default settings and styles.
 * @return WP_Theme_JSON_Data
 */
function blueworx_design_button_defaults( $theme_json ) {
	if ( ! blueworx_feature_enabled( 'site_styles' ) ) {
		return $theme_json;
	}

	$button = array(
		'color'      => array(
			'text'       => 'var(--color-on-primary)',
			'background' => 'var(--color-primary)',
		),
		'border'     => array(
			'radius' => 'var(--radius-button)',
			'width'  => '0',
		),
		'spacing'    => array(
			'padding' => array(
				'top'    => 'var(--space-3)',
				'right'  => 'var(--space-6)',
				'bottom' => 'var(--space-3)',
				'left'   => 'var(--space-6)',
			),
		),
		'typography' => array(
			'fontFamily'     => 'var(--font-body)',
			'fontSize'       => 'var(--text-body)',
			'fontWeight'     => '600',
			'lineHeight'     => '1.2',
			'textDecoration' => 'none',
		),
		':hover'     => array(
			'color' => array(
				'text'       => 'var(--color-on-primary)',
				'background' => 'var(--color-primary-hover)',
			),
		),
		':focus'     => array(
			'color' => array(
				'text'       => 'var(--color-on-primary)',
				'background' => 'var(--color-primary-hover)',
			),
		),
		':active'    => array(
			'color' => array(
				'text'       => 'var(--color-on-primary)',
				'background' => 'var(--color-primary-pressed)',
			),
		),
	);

	return $theme_json->update_with(
		array(
			'version' => 3,
			'styles'  => array(
				'elements' => array(
					'button' => $button,
				),
				// The same gap site.css sets on the page, so columns and buttons
				// rows sit the same way in the editor's canvas.
				'spacing'  => array(
					'blockGap' => 'var(--space-6)',
				),
			),
		)
	);
}
add_filter( 'wp_theme_json_data_default', 'blueworx_design_button_defaults' );
