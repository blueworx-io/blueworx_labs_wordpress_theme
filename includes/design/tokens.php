<?php
/**
 * Site design system: the named styles.
 *
 * Turns the site's choices into the CSS custom properties every public page,
 * the block editor and every plugin read — --color-primary, --font-heading,
 * --space-4 and the rest. The names are a contract: plugins are written
 * against them, so the list only ever grows. docs/design-system.md lists them.
 *
 * The values match the approved design system mock-up for the default look,
 * and every shade is worked out from the chosen colours so text stays readable
 * whatever was chosen. Anything that cannot be made readable is reported by
 * blueworx_design_readability() rather than quietly changed.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Type sizes in px: desktop, then phone (below 640px).
 *
 * @return array Pairs keyed by named style.
 */
function blueworx_design_type_sizes() {
	return array(
		'--text-display' => array( 64, 40 ),
		'--text-h1'      => array( 48, 34 ),
		'--text-h2'      => array( 36, 28 ),
		'--text-h3'      => array( 28, 24 ),
		'--text-h4'      => array( 22, 20 ),
		'--text-h5'      => array( 18, 17 ),
		'--text-h6'      => array( 14, 14 ),
		'--text-lead'    => array( 19, 17 ),
		'--text-body'    => array( 16, 16 ),
		'--text-small'   => array( 14, 14 ),
		'--text-caption' => array( 12, 12 ),
	);
}

/**
 * Whether the type size choice scales a named style.
 *
 * Only display to h5: body text, captions and the capitals of h6 stay put, so
 * "large" means bigger headings rather than a page that no longer fits.
 *
 * @param string $name Named style.
 * @return bool
 */
function blueworx_design_type_scales( $name ) {
	return in_array( $name, array( '--text-display', '--text-h1', '--text-h2', '--text-h3', '--text-h4', '--text-h5' ), true );
}

/**
 * Cleans a font stack or family name down to what a font-family value needs.
 *
 * Fonts can come from plugins, and these values are printed inside a style
 * tag, so anything that could end the rule or the tag is dropped.
 *
 * @param string $value A font-family value.
 * @return string
 */
function blueworx_design_clean_font_value( $value ) {
	$value = preg_replace( '/[^A-Za-z0-9 ,"\'_.-]/', '', (string) $value );

	// A quote left open would run on through every style printed after it.
	foreach ( array( '"', "'" ) as $quote ) {
		if ( 0 !== substr_count( $value, $quote ) % 2 ) {
			$value = str_replace( $quote, '', $value );
		}
	}

	return trim( $value );
}

/**
 * Every named style for a set of choices.
 *
 * @param array|null $settings Choices; null reads the site's.
 * @return array Values keyed by named style, in the documented order.
 */
function blueworx_design_tokens( $settings = null ) {
	$s       = null === $settings ? blueworx_design_settings() : blueworx_design_sanitize( $settings );
	$choices = blueworx_design_choices();
	$fonts   = blueworx_design_fonts();

	$bg      = $s['background'];
	$ink     = $s['text'];
	$primary = $s['primary'];
	$pole    = blueworx_color_pole( $bg );
	$accent  = '' !== $s['accent'] ? $s['accent'] : blueworx_color_partner( $primary, $bg, $ink );

	// Hover and pressed are the button's fill, under the same text as the main
	// colour. They move away from that text — darker under light text, lighter
	// under dark — so the text only ever gets easier to read as they deepen.
	$on_primary = blueworx_color_text_on( $primary, $ink );
	$away       = blueworx_color_luminance( $on_primary ) > blueworx_color_luminance( $primary ) ? '#000000' : '#ffffff';

	$t = array(
		'--color-primary'         => $primary,
		'--color-primary-hover'   => blueworx_color_mix( $primary, $away, 0.82 ),
		'--color-primary-pressed' => blueworx_color_mix( $primary, $away, 0.66 ),
		'--color-primary-tint'    => blueworx_color_mix( $primary, $bg, 0.08 ),
		'--color-on-primary'      => $on_primary,
		// The main colour as text: links, outline buttons.
		'--color-link'            => blueworx_color_readable_on( blueworx_color_mix( $primary, $pole, 0.82 ), $bg ),
	);

	foreach ( blueworx_color_scale( $primary ) as $step => $shade ) {
		$t[ '--color-primary-' . $step ] = $shade;
	}

	// The second colour, then the third and fourth, which work the same way.
	// Left empty, the third and fourth sit 60° either side of the main colour
	// on the colour wheel: related to it, where the second colour contrasts.
	$extra = array(
		'accent' => $accent,
		'third'  => '' !== $s['third'] ? $s['third'] : blueworx_color_partner( $primary, $bg, $ink, -60 ),
		'fourth' => '' !== $s['fourth'] ? $s['fourth'] : blueworx_color_partner( $primary, $bg, $ink, 60 ),
	);

	foreach ( $extra as $name => $color ) {
		$t[ '--color-' . $name ]           = $color;
		$t[ '--color-' . $name . '-text' ] = blueworx_color_readable_on( $color, $bg );
		$t[ '--color-' . $name . '-tint' ] = blueworx_color_mix( $color, $bg, 0.12 );
		$t[ '--color-on-' . $name ]        = blueworx_color_text_on( $color, $ink );
	}

	$t['--color-bg']            = $bg;
	$t['--color-surface']       = blueworx_color_mix( $ink, $bg, 0.035 );
	$t['--color-border']        = blueworx_color_mix( $ink, $bg, 0.15 );
	$t['--color-border-strong'] = blueworx_color_mix( $ink, $bg, 0.42 );
	$t['--color-placeholder']   = blueworx_color_readable_on( blueworx_color_mix( $ink, $bg, 0.62 ), $bg );
	$t['--color-text-muted']    = blueworx_color_readable_on( blueworx_color_mix( $ink, $bg, 0.75 ), $bg );
	$t['--color-text']          = $ink;
	$t['--color-dark-raised']   = blueworx_color_mix( $ink, $bg, 0.92 );

	// Made readable on their own tint, which is the harder of the two places
	// they sit: on a light site the tint is darker than the page, on a dark one
	// lighter, so readable there means readable on the page too.
	foreach ( array(
		'success' => '#1d7a46',
		'warning' => '#9a5108',
		'error'   => '#c42b2b',
		'info'    => '#0b6bcb',
	) as $status => $base ) {
		$tint                                = blueworx_color_mix( $base, $bg, 0.10 );
		$t[ '--color-' . $status ]           = blueworx_color_readable_on( $base, $tint );
		$t[ '--color-' . $status . '-tint' ] = $tint;
	}

	$t['--font-heading'] = blueworx_design_clean_font_value( $fonts[ $s['heading_font'] ]['stack'] );
	$t['--font-body']    = blueworx_design_clean_font_value( $fonts[ $s['body_font'] ]['stack'] );
	$t['--font-label']   = blueworx_design_clean_font_value( $fonts[ blueworx_design_label_font( $s ) ]['stack'] );
	$t['--font-intro']   = blueworx_design_clean_font_value( $fonts[ blueworx_design_intro_font( $s ) ]['stack'] );

	$type = $choices['type_scale'][ $s['type_scale'] ]['value'];

	foreach ( blueworx_design_type_sizes() as $name => $sizes ) {
		$t[ $name ] = (int) round( $sizes[0] * ( blueworx_design_type_scales( $name ) ? $type : 1 ) ) . 'px';
	}

	$space = $choices['spacing'][ $s['spacing'] ]['value'];

	foreach ( array( 1, 2, 3, 4, 6, 8, 12, 16, 24 ) as $step ) {
		$t[ '--space-' . $step ] = (int) round( $step * 4 * $space ) . 'px';
	}

	list( $sm, $md, $lg, $xl ) = $choices['corners'][ $s['corners'] ]['value'];

	$buttons = array(
		'square'  => 0,
		'rounded' => $md,
		'pill'    => 9999,
	);

	$t['--radius-sm']     = $sm . 'px';
	$t['--radius-md']     = $md . 'px';
	$t['--radius-lg']     = $lg . 'px';
	$t['--radius-xl']     = $xl . 'px';
	$t['--radius-full']   = '9999px';
	$t['--radius-button'] = $buttons[ $choices['buttons'][ $s['buttons'] ]['value'] ] . 'px';

	list( $r, $g, $b ) = blueworx_color_rgb( $primary );

	$t['--shadow-sm']  = '0 1px 2px rgba(17, 24, 39, .06), 0 1px 3px rgba(17, 24, 39, .08)';
	$t['--shadow-md']  = '0 4px 16px rgba(17, 31, 85, .10)';
	$t['--shadow-lg']  = '0 16px 40px rgba(17, 31, 85, .16)';
	$t['--focus-ring'] = sprintf( '0 0 0 3px rgba(%d, %d, %d, .28)', $r, $g, $b );
	$t['--overlay']    = 'rgba(17, 24, 39, .55)';

	$t += blueworx_design_width_tokens( $s['width_desktop'] );

	$t['--gutter']        = sprintf( 'clamp(%dpx, 3vw, %dpx)', round( 16 * $space ), round( 32 * $space ) );
	$t['--section-space'] = sprintf( 'clamp(%dpx, 8vw, %dpx)', round( 56 * $space ), round( 96 * $space ) );

	/**
	 * Filters the site's named styles.
	 *
	 * For a plugin that has to adjust a value the choices cannot express.
	 * Values are cleaned again before they reach a page.
	 *
	 * @param array $tokens   Values keyed by named style.
	 * @param array $settings The choices they came from.
	 */
	return (array) apply_filters( 'blueworx_design_tokens', $t, $s );
}

/**
 * The three content widths for one screen size.
 *
 * The page width is the one that is set. The wide width stays at 1440px until
 * the page is wider than that, and the reading column stays at 720px until the
 * page is narrower, so neither ends up on the wrong side of it.
 *
 * @param int $page Content width in px.
 * @return array Named styles to values.
 */
function blueworx_design_width_tokens( $page ) {
	$page = (int) $page;

	return array(
		'--width-reading' => min( 720, $page ) . 'px',
		'--width-page'    => $page . 'px',
		'--width-wide'    => max( 1440, $page ) . 'px',
	);
}

/**
 * The content widths a screen size changes.
 *
 * Empty when they match the desktop's, so a site that never set them prints
 * exactly what it always has.
 *
 * @param array  $s    Clean settings.
 * @param string $size 'tablet' or 'phone'.
 * @return array Named styles to values.
 */
function blueworx_design_width_overrides( $s, $size ) {
	if ( (int) $s[ 'width_' . $size ] === (int) $s['width_desktop'] ) {
		return array();
	}

	return blueworx_design_width_tokens( $s[ 'width_' . $size ] );
}

/**
 * The named styles used on tablets, 640 to 1023px: the content widths.
 *
 * @param array|null $settings Choices; null reads the site's.
 * @return array Values keyed by named style; empty when tablets match desktop.
 */
function blueworx_design_tablet_tokens( $settings = null ) {
	$s = null === $settings ? blueworx_design_settings() : blueworx_design_sanitize( $settings );

	return blueworx_design_width_overrides( $s, 'tablet' );
}

/**
 * The type sizes and content widths used below 640px.
 *
 * @param array|null $settings Choices; null reads the site's.
 * @return array Values keyed by named style.
 */
function blueworx_design_phone_tokens( $settings = null ) {
	$s     = null === $settings ? blueworx_design_settings() : blueworx_design_sanitize( $settings );
	$type  = blueworx_design_choices()['type_scale'][ $s['type_scale'] ]['value'];
	$phone = array();

	foreach ( blueworx_design_type_sizes() as $name => $sizes ) {
		if ( $sizes[0] !== $sizes[1] ) {
			$phone[ $name ] = (int) round( $sizes[1] * ( blueworx_design_type_scales( $name ) ? $type : 1 ) ) . 'px';
		}
	}

	return $phone + blueworx_design_width_overrides( $s, 'phone' );
}

/**
 * One of the site's named styles.
 *
 * @param string $name Named style, e.g. --color-primary.
 * @return string Its value, or an empty string for a name that does not exist.
 */
function blueworx_design_token( $name ) {
	$tokens = blueworx_design_tokens();

	return isset( $tokens[ $name ] ) ? (string) $tokens[ $name ] : '';
}

/**
 * Writes named styles as declarations.
 *
 * Names and values are cleaned here, the last step before a page, so neither a
 * plugin's filter nor a stored value can end the rule or the style tag.
 *
 * @param array $tokens Values keyed by named style.
 * @return string Declarations.
 */
function blueworx_design_declarations( $tokens ) {
	$css = '';

	foreach ( $tokens as $name => $value ) {
		if ( ! is_string( $name ) || ! preg_match( '/^--[a-z0-9-]+$/', $name ) ) {
			continue;
		}

		$css .= $name . ':' . trim( preg_replace( '/[;{}<>\\\\]/', '', (string) $value ) ) . ';';
	}

	return $css;
}

/**
 * The named styles as a readable file: one per line, in labelled groups.
 *
 * What the design system page shows and the download's tokens.css holds, so
 * both always match what pages get. Cleaned exactly as blueworx_design_css()
 * cleans them.
 *
 * @param array|null $settings Choices; null reads the site's.
 * @return string CSS.
 */
function blueworx_design_tokens_file( $settings = null ) {
	$groups = array(
		'--color-'   => 'Colours',
		'--font-'    => 'Fonts',
		'--text-'    => 'Type sizes',
		'--space-'   => 'Spacing',
		'--radius-'  => 'Corners',
		'--shadow-'  => 'Shadows and effects',
		'--focus-'   => 'Shadows and effects',
		'--overlay'  => 'Shadows and effects',
		'--width-'   => 'Layout',
		'--gutter'   => 'Layout',
		'--section-' => 'Layout',
	);

	$lines = static function ( $tokens, $indent, $text_label ) use ( $groups ) {
		$groups['--text-'] = $text_label;
		$out               = '';
		$current           = null;

		foreach ( explode( ';', rtrim( blueworx_design_declarations( $tokens ), ';' ) ) as $declaration ) {
			if ( '' === $declaration ) {
				continue;
			}

			list( $name, $value ) = explode( ':', $declaration, 2 );
			$group                = 'Other';

			foreach ( $groups as $prefix => $label ) {
				if ( 0 === strpos( $name, $prefix ) ) {
					$group = $label;
					break;
				}
			}

			if ( $group !== $current ) {
				$out    .= ( null === $current ? '' : "\n" ) . $indent . '/* ' . $group . " */\n";
				$current = $group;
			}

			$out .= $indent . $name . ': ' . $value . ";\n";
		}

		return $out;
	};

	$tablet = blueworx_design_tablet_tokens( $settings );

	return ":root {\n" . $lines( blueworx_design_tokens( $settings ), '  ', 'Type sizes' ) . "}\n\n"
		. ( $tablet ? "@media (min-width: 640px) and (max-width: 1023px) {\n  :root {\n" . $lines( $tablet, '    ', 'Type sizes on tablets' ) . "  }\n}\n\n" : '' )
		. "@media (max-width: 639px) {\n  :root {\n" . $lines( blueworx_design_phone_tokens( $settings ), '    ', 'Type sizes on phones' ) . "  }\n}\n";
}

/**
 * The named styles as CSS.
 *
 * @param array|null $settings Choices; null reads the site's.
 * @return string A :root block, the tablet widths when they differ, then the phone sizes.
 */
function blueworx_design_css( $settings = null ) {
	$tablet = blueworx_design_tablet_tokens( $settings );

	return ':root{' . blueworx_design_declarations( blueworx_design_tokens( $settings ) ) . '}'
		. ( $tablet ? '@media (min-width:640px) and (max-width:1023px){:root{' . blueworx_design_declarations( $tablet ) . '}}' : '' )
		. '@media (max-width:639px){:root{' . blueworx_design_declarations( blueworx_design_phone_tokens( $settings ) ) . '}}';
}

/**
 * The fonts a set of choices uses: heading, body, label and intro, each once.
 *
 * @param array $settings Clean settings.
 * @return string[] Font ids.
 */
function blueworx_design_chosen_fonts( $settings ) {
	return array_values( array_unique( array( $settings['heading_font'], $settings['body_font'], blueworx_design_label_font( $settings ), blueworx_design_intro_font( $settings ) ) ) );
}

/**
 * The @font-face rules for the chosen fonts.
 *
 * Only the chosen fonts' files, so a site never downloads a typeface it does
 * not use, and none at all for a device font.
 *
 * @param array|null $settings Choices; null reads the site's.
 * @return string CSS.
 */
function blueworx_design_font_face_css( $settings = null ) {
	$s     = null === $settings ? blueworx_design_settings() : blueworx_design_sanitize( $settings );
	$fonts = blueworx_design_fonts();
	$css   = '';

	foreach ( blueworx_design_chosen_fonts( $s ) as $id ) {
		$family = preg_replace( '/[^A-Za-z0-9 _-]/', '', (string) $fonts[ $id ]['family'] );

		if ( '' === $family ) {
			continue;
		}

		// Upright faces, then italic ones.
		foreach ( array(
			'normal' => 'files',
			'italic' => 'italic_files',
		) as $style => $key ) {
			$files = isset( $fonts[ $id ][ $key ] ) && is_array( $fonts[ $id ][ $key ] ) ? $fonts[ $id ][ $key ] : array();

			foreach ( $files as $weight => $url ) {
				$url = preg_replace( '/["\'()<>;{}\s\\\\]/', '', esc_url_raw( (string) $url ) );

				if ( '' === $url ) {
					continue;
				}

				$css .= sprintf(
					'@font-face{font-family:"%1$s";font-style:%2$s;font-weight:%3$d;font-display:swap;src:url(%4$s) format("%5$s");}',
					$family,
					$style,
					absint( $weight ),
					$url,
					blueworx_design_font_format( $url )
				);
			}
		}
	}

	return $css;
}

/**
 * Names the intro font for the base styles, but only once one is chosen.
 *
 * Intro text keeps the font it inherits until an intro font is picked: a lead
 * paragraph inside a block with its own font must not be switched to the body
 * font by an update. The base styles read this name with "inherit" as the
 * fallback, so it exists only when there is a choice to apply.
 *
 * @param array|null $settings Choices; null reads the site's.
 * @return string CSS.
 */
function blueworx_design_intro_css( $settings = null ) {
	$s = null === $settings ? blueworx_design_settings() : blueworx_design_sanitize( $settings );

	if ( '' === $s['intro_font'] ) {
		return '';
	}

	$css = ':root{--font-intro-chosen:' . blueworx_design_tokens( $s )['--font-intro'] . ';}';

	// The base styles' own lead text, only when they are on and only now: a rule
	// that is always there would switch a lead-sized heading or a block with its
	// own font to the body font whenever no intro font was picked. Written with
	// the weight of a class, not as a :where() rule, so that once a font is
	// chosen it wins over the heading style, which loads after it. A font a
	// block sets for itself is a preset class or an inline style and still wins.
	if ( function_exists( 'blueworx_feature_enabled' ) && blueworx_feature_enabled( 'site_styles' ) ) {
		$css .= '.has-lead-font-size,.is-style-lead{font-family:var(--font-intro-chosen);}';
	}

	return $css;
}

/**
 * Checks every text pairing the site uses.
 *
 * @param array|null $tokens Named styles; null reads the site's.
 * @return array Rows: label, text, background, ratio (one decimal) and passes.
 */
function blueworx_design_readability( $tokens = null ) {
	$t = null === $tokens ? blueworx_design_tokens() : $tokens;

	$pairs = array(
		array( __( 'Body text on the background', 'blueworx-labs-wordpress' ), '--color-text', '--color-bg' ),
		array( __( 'Secondary text on the background', 'blueworx-labs-wordpress' ), '--color-text-muted', '--color-bg' ),
		array( __( 'Placeholder text on the background', 'blueworx-labs-wordpress' ), '--color-placeholder', '--color-bg' ),
		array( __( 'Links on the background', 'blueworx-labs-wordpress' ), '--color-link', '--color-bg' ),
		array( __( 'Button text on the main colour', 'blueworx-labs-wordpress' ), '--color-on-primary', '--color-primary' ),
		array( __( 'Button text on hover', 'blueworx-labs-wordpress' ), '--color-on-primary', '--color-primary-hover' ),
		array( __( 'Button text when pressed', 'blueworx-labs-wordpress' ), '--color-on-primary', '--color-primary-pressed' ),
		array( __( 'Text on the second colour', 'blueworx-labs-wordpress' ), '--color-on-accent', '--color-accent' ),
		array( __( 'Second colour as text on the background', 'blueworx-labs-wordpress' ), '--color-accent-text', '--color-bg' ),
		array( __( 'Text on the third colour', 'blueworx-labs-wordpress' ), '--color-on-third', '--color-third' ),
		array( __( 'Third colour as text on the background', 'blueworx-labs-wordpress' ), '--color-third-text', '--color-bg' ),
		array( __( 'Text on the fourth colour', 'blueworx-labs-wordpress' ), '--color-on-fourth', '--color-fourth' ),
		array( __( 'Fourth colour as text on the background', 'blueworx-labs-wordpress' ), '--color-fourth-text', '--color-bg' ),
		array( __( 'Body text on panels', 'blueworx-labs-wordpress' ), '--color-text', '--color-surface' ),
	);

	foreach ( array(
		'success' => __( 'Success messages', 'blueworx-labs-wordpress' ),
		'warning' => __( 'Warnings', 'blueworx-labs-wordpress' ),
		'error'   => __( 'Error messages', 'blueworx-labs-wordpress' ),
		'info'    => __( 'Information messages', 'blueworx-labs-wordpress' ),
	) as $status => $label ) {
		/* translators: %s: a kind of message, e.g. "Warnings". */
		$pairs[] = array( sprintf( __( '%s on the background', 'blueworx-labs-wordpress' ), $label ), '--color-' . $status, '--color-bg' );
		/* translators: %s: a kind of message, e.g. "Warnings". */
		$pairs[] = array( sprintf( __( '%s on their tint', 'blueworx-labs-wordpress' ), $label ), '--color-' . $status, '--color-' . $status . '-tint' );
	}

	$rows = array();

	foreach ( $pairs as $pair ) {
		$ratio = blueworx_color_contrast( $t[ $pair[1] ], $t[ $pair[2] ] );

		$rows[] = array(
			'label'      => $pair[0],
			'text'       => $pair[1],
			'background' => $pair[2],
			'ratio'      => round( $ratio, 1 ),
			'passes'     => $ratio >= 4.5,
		);
	}

	return $rows;
}

/**
 * The colours the design system names, in groups, with what each is for.
 *
 * One list for the design system page and the download's colours.json, so the
 * two can never describe the palette differently.
 *
 * @return array Groups 'brand', 'neutrals' and 'messages', each a list of
 *               array( 'token', 'label', 'use' ).
 */
function blueworx_design_palette() {
	$rows = static function ( $group ) {
		return array_map(
			static function ( $row ) {
				return array_combine( array( 'token', 'label', 'use' ), $row );
			},
			$group
		);
	};

	return array(
		'brand'    => $rows(
			array(
				array( '--color-primary', __( 'Main colour', 'blueworx-labs-wordpress' ), __( 'Buttons, highlights, anything active', 'blueworx-labs-wordpress' ) ),
				array( '--color-primary-hover', __( 'Main, hover', 'blueworx-labs-wordpress' ), __( 'Buttons under the pointer', 'blueworx-labs-wordpress' ) ),
				array( '--color-primary-pressed', __( 'Main, pressed', 'blueworx-labs-wordpress' ), __( 'Buttons being pressed', 'blueworx-labs-wordpress' ) ),
				array( '--color-primary-tint', __( 'Main, tint', 'blueworx-labs-wordpress' ), __( 'Selected rows, soft fills', 'blueworx-labs-wordpress' ) ),
				array( '--color-link', __( 'Links', 'blueworx-labs-wordpress' ), __( 'The main colour as text', 'blueworx-labs-wordpress' ) ),
				array( '--color-accent', __( 'Second colour', 'blueworx-labs-wordpress' ), __( 'Badges and offers. Never text', 'blueworx-labs-wordpress' ) ),
				array( '--color-accent-text', __( 'Second colour as text', 'blueworx-labs-wordpress' ), __( 'When it has to be words', 'blueworx-labs-wordpress' ) ),
				array( '--color-accent-tint', __( 'Second colour, tint', 'blueworx-labs-wordpress' ), __( 'Offer banners', 'blueworx-labs-wordpress' ) ),
				array( '--color-third', __( 'Third colour', 'blueworx-labs-wordpress' ), __( 'Tags, charts, a third kind of thing', 'blueworx-labs-wordpress' ) ),
				array( '--color-third-text', __( 'Third colour as text', 'blueworx-labs-wordpress' ), __( 'When it has to be words', 'blueworx-labs-wordpress' ) ),
				array( '--color-third-tint', __( 'Third colour, tint', 'blueworx-labs-wordpress' ), __( 'Soft fills behind it', 'blueworx-labs-wordpress' ) ),
				array( '--color-fourth', __( 'Fourth colour', 'blueworx-labs-wordpress' ), __( 'Tags, charts, a fourth kind of thing', 'blueworx-labs-wordpress' ) ),
				array( '--color-fourth-text', __( 'Fourth colour as text', 'blueworx-labs-wordpress' ), __( 'When it has to be words', 'blueworx-labs-wordpress' ) ),
				array( '--color-fourth-tint', __( 'Fourth colour, tint', 'blueworx-labs-wordpress' ), __( 'Soft fills behind it', 'blueworx-labs-wordpress' ) ),
			)
		),
		'neutrals' => $rows(
			array(
				array( '--color-bg', __( 'Background', 'blueworx-labs-wordpress' ), __( 'The page', 'blueworx-labs-wordpress' ) ),
				array( '--color-surface', __( 'Panel', 'blueworx-labs-wordpress' ), __( 'Panels, alternate bands', 'blueworx-labs-wordpress' ) ),
				array( '--color-border', __( 'Line', 'blueworx-labs-wordpress' ), __( 'Lines and card edges', 'blueworx-labs-wordpress' ) ),
				array( '--color-border-strong', __( 'Strong line', 'blueworx-labs-wordpress' ), __( 'Form field edges', 'blueworx-labs-wordpress' ) ),
				array( '--color-placeholder', __( 'Placeholder', 'blueworx-labs-wordpress' ), __( 'Hints inside empty fields', 'blueworx-labs-wordpress' ) ),
				array( '--color-text-muted', __( 'Secondary text', 'blueworx-labs-wordpress' ), __( 'Supporting text', 'blueworx-labs-wordpress' ) ),
				array( '--color-text', __( 'Text', 'blueworx-labs-wordpress' ), __( 'Body text, headings, dark bands', 'blueworx-labs-wordpress' ) ),
				array( '--color-dark-raised', __( 'Panel on dark', 'blueworx-labs-wordpress' ), __( 'Panels inside dark bands', 'blueworx-labs-wordpress' ) ),
			)
		),
		'messages' => $rows(
			array(
				array( '--color-success', __( 'Success', 'blueworx-labs-wordpress' ), __( 'Paid, confirmed, saved', 'blueworx-labs-wordpress' ) ),
				array( '--color-warning', __( 'Warning', 'blueworx-labs-wordpress' ), __( 'Needs attention soon', 'blueworx-labs-wordpress' ) ),
				array( '--color-error', __( 'Error', 'blueworx-labs-wordpress' ), __( 'Failed, invalid, danger', 'blueworx-labs-wordpress' ) ),
				array( '--color-info', __( 'Information', 'blueworx-labs-wordpress' ), __( 'Neutral information', 'blueworx-labs-wordpress' ) ),
			)
		),
	);
}
