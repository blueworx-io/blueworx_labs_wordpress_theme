<?php
/**
 * Site design system: the choices the team makes, and where they are kept.
 *
 * One option, blueworx_design, holds every choice. It is cleaned on the way in
 * and again on the way out, so whatever reads it always gets a complete set of
 * values that are among the choices on offer — never a missing key, and never
 * something typed straight into the database.
 *
 * Fonts come from three places: the few that ship with the theme, the site's
 * own uploads (fonts.php), and plugins that add one with the blueworx_design_fonts
 * filter. Plugins add to two lists here and nothing else: fonts and presets (ready-made sets of choices, which
 * is how Clubhouse V2 supplies its skins). The theme itself ships no presets.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What a fresh site gets: the plain default look.
 *
 * An empty accent, third or fourth colour means "work one out from the main
 * colour". An empty label or intro font means "use the body font".
 *
 * @return array Settings keyed by name.
 */
function blueworx_design_defaults() {
	return array(
		'primary'       => '#2f5bea',
		'accent'        => '#f08a2c',
		'third'         => '',
		'fourth'        => '',
		'background'    => '#ffffff',
		'text'          => '#16181d',
		'heading_font'  => 'sora',
		'body_font'     => 'inter',
		'label_font'    => '',
		'intro_font'    => '',
		'type_scale'    => 'standard',
		'spacing'       => 'standard',
		'corners'       => 'rounded',
		'buttons'       => 'rounded',
		'width_desktop' => 1200,
		'width_tablet'  => 1200,
		'width_phone'   => 1200,
		'logo_dark'     => 0,
		'logo_mark'     => 0,
		'social'        => array(),
		'preset'        => '',
	);
}

/**
 * The widest the content may be on each screen size, in px.
 *
 * Desktop is 1024px and up, tablet 640 to 1023px, phone under 640px. The
 * default on every size is the width pages have always had (1200px), so a site
 * only moves when someone changes one.
 *
 * @return array Keyed by setting name: array( min, max ) in px.
 */
function blueworx_design_width_limits() {
	return array(
		'width_desktop' => array( 600, 2400 ),
		'width_tablet'  => array( 320, 1600 ),
		'width_phone'   => array( 280, 1200 ),
	);
}

/**
 * The colours that may be left empty, to be worked out from the main colour.
 *
 * @return string[] Setting names.
 */
function blueworx_design_optional_colors() {
	return array( 'accent', 'third', 'fourth' );
}

/**
 * The font labels use: the one picked for them, or the body font.
 *
 * @param array $settings Clean settings.
 * @return string A font id.
 */
function blueworx_design_label_font( $settings ) {
	return '' !== $settings['label_font'] ? $settings['label_font'] : $settings['body_font'];
}

/**
 * The font intro text uses: the one picked for it, or the body font.
 *
 * Intro text is the larger line under a heading (the "lead" size).
 *
 * @param array $settings Clean settings.
 * @return string A font id.
 */
function blueworx_design_intro_font( $settings ) {
	return '' !== $settings['intro_font'] ? $settings['intro_font'] : $settings['body_font'];
}

/**
 * The options offered for each setting that is a choice rather than a value.
 *
 * Type size and spacing carry the number the named styles are multiplied by;
 * corners and buttons are read by name.
 *
 * @return array Choices keyed by setting, then by choice.
 */
function blueworx_design_choices() {
	return array(
		'type_scale' => array(
			'compact'  => array(
				'label' => __( 'Compact', 'blueworx-labs-wordpress' ),
				'value' => 0.875,
			),
			'standard' => array(
				'label' => __( 'Standard', 'blueworx-labs-wordpress' ),
				'value' => 1,
			),
			'large'    => array(
				'label' => __( 'Large', 'blueworx-labs-wordpress' ),
				'value' => 1.125,
			),
		),
		'spacing'    => array(
			'compact'  => array(
				'label' => __( 'Compact', 'blueworx-labs-wordpress' ),
				'value' => 0.75,
			),
			'standard' => array(
				'label' => __( 'Standard', 'blueworx-labs-wordpress' ),
				'value' => 1,
			),
			'roomy'    => array(
				'label' => __( 'Roomy', 'blueworx-labs-wordpress' ),
				'value' => 1.25,
			),
		),
		'corners'    => array(
			'square'  => array(
				'label' => __( 'Square', 'blueworx-labs-wordpress' ),
				'value' => array( 0, 0, 0, 0 ),
			),
			'subtle'  => array(
				'label' => __( 'Slightly rounded', 'blueworx-labs-wordpress' ),
				'value' => array( 2, 4, 6, 10 ),
			),
			'rounded' => array(
				'label' => __( 'Rounded', 'blueworx-labs-wordpress' ),
				'value' => array( 4, 8, 12, 20 ),
			),
			'round'   => array(
				'label' => __( 'Very rounded', 'blueworx-labs-wordpress' ),
				'value' => array( 8, 12, 20, 32 ),
			),
		),
		'buttons'    => array(
			'square'  => array(
				'label' => __( 'Square', 'blueworx-labs-wordpress' ),
				'value' => 'square',
			),
			'rounded' => array(
				'label' => __( 'Match the corners', 'blueworx-labs-wordpress' ),
				'value' => 'rounded',
			),
			'pill'    => array(
				'label' => __( 'Pill', 'blueworx-labs-wordpress' ),
				'value' => 'pill',
			),
		),
	);
}

/**
 * The social networks a site can link to.
 *
 * @return array Labels keyed by network.
 */
function blueworx_design_social_networks() {
	return array(
		'facebook'  => __( 'Facebook', 'blueworx-labs-wordpress' ),
		'instagram' => __( 'Instagram', 'blueworx-labs-wordpress' ),
		'x'         => __( 'X', 'blueworx-labs-wordpress' ),
		'linkedin'  => __( 'LinkedIn', 'blueworx-labs-wordpress' ),
		'youtube'   => __( 'YouTube', 'blueworx-labs-wordpress' ),
		'tiktok'    => __( 'TikTok', 'blueworx-labs-wordpress' ),
	);
}

/**
 * The fonts a site can choose from.
 *
 * Sora, Inter and JetBrains Mono ship with the theme; two more are fonts every
 * device already has, so they load nothing; and the site's own uploads (see
 * fonts.php) are added after them. Nothing is ever loaded from Google.
 *
 * @return array Fonts keyed by id: label, family, stack (the CSS font-family
 *               value), files (weight => URL of an upright face), italic_files
 *               (weight => URL of an italic face) and licence (URL of the
 *               licence file, or empty).
 */
function blueworx_design_fonts() {
	$dir = BLUEWORX_LABS_URL . 'assets/fonts/';

	$fonts = array(
		'sora'           => array(
			'label'  => 'Sora',
			'family' => 'Sora',
			'stack'  => '"Sora", system-ui, sans-serif',
			'files'  => array(
				400 => $dir . 'sora-400.woff2',
				600 => $dir . 'sora-600.woff2',
				700 => $dir . 'sora-700.woff2',
			),
		),
		'inter'          => array(
			'label'  => 'Inter',
			'family' => 'Inter',
			'stack'  => '"Inter", system-ui, sans-serif',
			'files'  => array(
				400 => $dir . 'inter-400.woff2',
				500 => $dir . 'inter-500.woff2',
				600 => $dir . 'inter-600.woff2',
			),
		),
		// Monospace, for labels, tags and numbers. SIL Open Font License; the
		// licence sits beside the files and goes into the design download.
		'jetbrains-mono' => array(
			'label'   => 'JetBrains Mono',
			'family'  => 'JetBrains Mono',
			'stack'   => '"JetBrains Mono", ui-monospace, "SFMono-Regular", Menlo, Consolas, monospace',
			'files'   => array(
				400 => $dir . 'jetbrains-mono-400.woff2',
				500 => $dir . 'jetbrains-mono-500.woff2',
				700 => $dir . 'jetbrains-mono-700.woff2',
			),
			'licence' => $dir . 'JetBrainsMono-OFL.txt',
		),
		'system'         => array(
			'label'  => __( 'Device font (no download)', 'blueworx-labs-wordpress' ),
			'family' => '',
			'stack'  => 'system-ui, -apple-system, "Segoe UI", sans-serif',
			'files'  => array(),
		),
		'serif'          => array(
			'label'  => __( 'Classic serif (no download)', 'blueworx-labs-wordpress' ),
			'family' => '',
			'stack'  => 'Georgia, "Times New Roman", serif',
			'files'  => array(),
		),
	);

	// The site's own uploads, added before plugins get their say.
	$fonts += blueworx_design_uploaded_fonts();

	/**
	 * Filters the fonts a site can choose from.
	 *
	 * A plugin that needs a typeface adds it here with its own files, so the
	 * theme never has to carry fonts only one product uses.
	 *
	 * @param array $fonts Fonts keyed by id: label, family, stack, files, and
	 *                     optionally italic_files (the same, for italic faces)
	 *                     and licence (URL of the font's licence file).
	 */
	$filtered = (array) apply_filters( 'blueworx_design_fonts', $fonts );
	$valid    = array();

	// A font is used on every request, so one a plugin got wrong is left out
	// rather than allowed to break every page, admin included.
	foreach ( $filtered as $id => $font ) {
		if ( ! is_string( $id ) || ! is_array( $font ) || empty( $font['stack'] ) || ! is_string( $font['stack'] ) ) {
			continue;
		}

		$valid[ $id ] = array(
			'label'        => isset( $font['label'] ) && is_string( $font['label'] ) ? $font['label'] : $id,
			'family'       => isset( $font['family'] ) && is_string( $font['family'] ) ? $font['family'] : '',
			'stack'        => $font['stack'],
			'files'        => isset( $font['files'] ) && is_array( $font['files'] ) ? $font['files'] : array(),
			'italic_files' => isset( $font['italic_files'] ) && is_array( $font['italic_files'] ) ? $font['italic_files'] : array(),
			'licence'      => isset( $font['licence'] ) && is_string( $font['licence'] ) ? $font['licence'] : '',
			'uploaded'     => ! empty( $font['uploaded'] ),
		);
	}

	// A browser treats two fonts with the same family name as one family, so an
	// upload called "Inter" beside the built-in Inter could be drawn from either
	// file. The upload is told apart under its own name; its label stays as typed.
	$taken = array();
	$clash = array();

	foreach ( $valid as $font ) {
		if ( ! $font['uploaded'] && '' !== $font['family'] ) {
			$taken[ strtolower( $font['family'] ) ] = true;
		}
	}

	// Uploads that keep their own name first; then those that clash get a new one
	// that no other font, uploaded or not, already answers to.
	foreach ( $valid as $id => $font ) {
		if ( ! $font['uploaded'] ) {
			continue;
		}

		if ( isset( $taken[ strtolower( $font['family'] ) ] ) ) {
			$clash[] = $id;
		} else {
			$taken[ strtolower( $font['family'] ) ] = true;
		}
	}

	foreach ( $clash as $id ) {
		$family = $valid[ $id ]['family'];

		while ( isset( $taken[ strtolower( $family ) ] ) ) {
			$family .= ' Uploaded';
		}

		$taken[ strtolower( $family ) ] = true;
		$valid[ $id ]['family']         = $family;
		$valid[ $id ]['stack']          = '"' . $family . '", system-ui, sans-serif';
	}

	return $valid;
}

/**
 * Ready-made sets of choices that plugins supply.
 *
 * @return array Presets keyed by id: label, description and settings (any of
 *               the keys in blueworx_design_defaults()).
 */
function blueworx_design_presets() {
	/**
	 * Filters the presets offered on the Design screen.
	 *
	 * The theme ships none. Clubhouse V2 adds its skins here.
	 *
	 * @param array $presets Presets keyed by id: label, description, settings.
	 */
	return (array) apply_filters( 'blueworx_design_presets', array() );
}

/**
 * Cleans a set of choices.
 *
 * Every key comes back. Anything missing, or not one of the choices on offer,
 * takes the default rather than being guessed at.
 *
 * @param array $raw Choices from a form, a preset or the database.
 * @return array A complete, clean set.
 */
function blueworx_design_sanitize( $raw ) {
	$raw      = is_array( $raw ) ? $raw : array();
	$defaults = blueworx_design_defaults();
	$choices  = blueworx_design_choices();
	$fonts    = blueworx_design_fonts();
	$clean    = $defaults;

	foreach ( array( 'primary', 'accent', 'third', 'fourth', 'background', 'text' ) as $key ) {
		if ( ! isset( $raw[ $key ] ) || ! is_scalar( $raw[ $key ] ) ) {
			continue;
		}

		$color = blueworx_color_normalize( $raw[ $key ] );

		// Only the second, third and fourth colours may be left empty: they
		// are then worked out.
		if ( '' !== $color || ( in_array( $key, blueworx_design_optional_colors(), true ) && '' === trim( (string) $raw[ $key ] ) ) ) {
			$clean[ $key ] = $color;
		}
	}

	foreach ( array( 'heading_font', 'body_font', 'label_font', 'intro_font' ) as $key ) {
		if ( isset( $raw[ $key ] ) && is_string( $raw[ $key ] ) && isset( $fonts[ $raw[ $key ] ] ) ) {
			$clean[ $key ] = $raw[ $key ];
		}
	}

	foreach ( $choices as $key => $options ) {
		if ( isset( $raw[ $key ] ) && is_string( $raw[ $key ] ) && isset( $options[ $raw[ $key ] ] ) ) {
			$clean[ $key ] = $raw[ $key ];
		}
	}

	// A whole number of px, kept inside what the screen size can sensibly hold.
	foreach ( blueworx_design_width_limits() as $key => $limit ) {
		if ( isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) && is_numeric( $raw[ $key ] ) ) {
			$clean[ $key ] = (int) max( $limit[0], min( $limit[1], round( (float) $raw[ $key ] ) ) );
		}
	}

	foreach ( array( 'logo_dark', 'logo_mark' ) as $key ) {
		if ( isset( $raw[ $key ] ) ) {
			$clean[ $key ] = absint( $raw[ $key ] );
		}
	}

	if ( isset( $raw['social'] ) && is_array( $raw['social'] ) ) {
		foreach ( array_keys( blueworx_design_social_networks() ) as $network ) {
			if ( empty( $raw['social'][ $network ] ) || ! is_string( $raw['social'][ $network ] ) ) {
				continue;
			}

			$url    = esc_url_raw( trim( $raw['social'][ $network ] ) );
			$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );

			if ( in_array( $scheme, array( 'http', 'https' ), true ) ) {
				$clean['social'][ $network ] = $url;
			}
		}
	}

	if ( isset( $raw['preset'] ) && is_string( $raw['preset'] ) ) {
		$clean['preset'] = preg_replace( '/[^a-z0-9_-]/', '', strtolower( $raw['preset'] ) );
	}

	return $clean;
}

/**
 * The site's current choices.
 *
 * @return array A complete, clean set.
 */
function blueworx_design_settings() {
	return blueworx_design_sanitize( get_option( 'blueworx_design', array() ) );
}

/**
 * Cleans and stores a set of choices.
 *
 * @param array $raw Choices.
 * @return array What was stored.
 */
function blueworx_design_save( $raw ) {
	$clean = blueworx_design_sanitize( $raw );

	update_option( 'blueworx_design', $clean );

	return $clean;
}

/**
 * Replaces the site's choices with a preset's.
 *
 * Anything the preset leaves out takes the default, not the site's previous
 * value, so the same preset always gives the same look. The site's own brand
 * (its extra logos and social links) is not part of a look and is kept. So are
 * the content widths, which belong to the site's layout: a preset that sets
 * them wins, and one that says nothing about them leaves them alone.
 *
 * @param string $id Preset id.
 * @return bool False when no such preset exists.
 */
function blueworx_design_apply_preset( $id ) {
	$presets = blueworx_design_presets();

	if ( ! is_string( $id ) || ! isset( $presets[ $id ] ) ) {
		return false;
	}

	$settings = isset( $presets[ $id ]['settings'] ) && is_array( $presets[ $id ]['settings'] ) ? $presets[ $id ]['settings'] : array();
	$current  = blueworx_design_settings();
	$brand    = array_intersect_key( $current, array_flip( array( 'logo_dark', 'logo_mark', 'social' ) ) );
	$widths   = array_diff_key( array_intersect_key( $current, blueworx_design_width_limits() ), $settings );

	blueworx_design_save( array_merge( $settings, $widths, $brand, array( 'preset' => $id ) ) );

	return true;
}

/**
 * Who may change the design.
 *
 * Administrators, for now.
 *
 * @return string A capability.
 */
function blueworx_design_capability() {
	/**
	 * Filters the capability needed to change the site's design.
	 *
	 * @param string $capability Default: BlueWorx staff (see blueworx_staff_capability()), which is every
	 * administrator except a Client Admin.
	 */
	return (string) apply_filters( 'blueworx_design_capability', blueworx_staff_capability() );
}
