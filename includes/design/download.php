<?php
/**
 * Site design system: the download.
 *
 * One zip of the site's design system, built from its current settings, so a
 * designer or another tool gets exactly what the site uses: the named styles
 * (the same file the design system page shows), the palette, the font files,
 * the logos and a short read-me.
 *
 * Built with WordPress's own PclZip rather than ZipArchive, which some hosts
 * leave out; PclZip needs nothing but zlib. Nothing is ever fetched from
 * another site: a font hosted elsewhere is named in the read-me instead.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The zip's folder name.
 *
 * @param string $site_name The site's name.
 * @return string e.g. "cafe-co-design-system".
 */
function blueworx_design_download_folder( $site_name ) {
	$slug = sanitize_title( $site_name );

	return ( '' !== $slug ? $slug : 'site' ) . '-design-system';
}

/**
 * The file on this site behind a URL in the theme, wp-content or the uploads folder.
 *
 * Only ever a file inside those folders, so a crafted URL cannot reach
 * anything else on the server. The uploads folder is asked for separately
 * because it can sit outside wp-content, and http and https are treated as the
 * same address, since the site and its admin do not always agree on which.
 *
 * @param string $url A URL.
 * @return string The absolute path, or an empty string.
 */
function blueworx_design_local_path( $url ) {
	// Addresses are compared without http or https, which the site, its admin
	// and the uploads folder do not always agree on. The start is dropped
	// before they are ordered, so the order is of what is compared.
	$strip = function ( $address ) {
		return (string) preg_replace( '#^https?:#i', '', (string) $address );
	};
	// A list of pairs, not a map keyed by address: two folders can share one
	// address once the protocol is gone, and both must be tried.
	$roots   = array(
		array( $strip( BLUEWORX_LABS_URL ), BLUEWORX_LABS_PATH ),
		array( $strip( trailingslashit( content_url() ) ), trailingslashit( WP_CONTENT_DIR ) ),
	);
	$uploads = wp_upload_dir( null, false );

	if ( is_array( $uploads ) && empty( $uploads['error'] ) && ! empty( $uploads['baseurl'] ) && ! empty( $uploads['basedir'] ) ) {
		$roots[] = array( $strip( trailingslashit( $uploads['baseurl'] ) ), trailingslashit( $uploads['basedir'] ) );
	}

	// The longest address first. Each is the start of the next shorter one's
	// territory (uploads inside wp-content, the theme inside it too, or an uploads
	// address that is the whole site), and the broader match would send the file
	// to the wrong place on disk.
	usort(
		$roots,
		function ( $a, $b ) {
			return strlen( $b[0] ) - strlen( $a[0] );
		}
	);

	$url = $strip( $url );

	$matched = null;

	foreach ( $roots as list( $base_url, $base_path ) ) {
		if ( 0 !== strpos( $url, $base_url ) ) {
			continue;
		}

		// Folders at the very same address are all tried. A wider address is
		// not: the more specific one owns the file, and if it is not there, a
		// copy under the wider folder is an old one, not this font.
		if ( null !== $matched && strlen( $base_url ) !== $matched ) {
			break;
		}

		$matched = strlen( $base_url );

		$relative = substr( $url, strlen( $base_url ) );

		if ( false !== strpos( $relative, '..' ) || false !== strpos( $relative, '?' ) ) {
			return '';
		}

		$path = $base_path . $relative;

		// The first folder that really holds the file; the next one is tried
		// when this one does not.
		if ( is_readable( $path ) && is_file( $path ) ) {
			return $path;
		}
	}

	return '';
}

/**
 * The file on this site behind an uploaded font's address.
 *
 * An uploaded font is only ever in the fonts folder, so it is looked for
 * there by name and nowhere else. Going by its address could find an old copy
 * in another folder that shares that address.
 *
 * @param string $url An uploaded font's address.
 * @return string The absolute path, or an empty string when it is not there.
 */
function blueworx_design_uploaded_font_path( $url ) {
	$dir  = blueworx_design_font_dir();
	$file = basename( (string) strtok( (string) $url, '?#' ) );

	if ( is_wp_error( $dir ) || ! preg_match( '/^[a-z0-9][a-z0-9.-]*$/', $file ) || false !== strpos( $file, '..' ) ) {
		return '';
	}

	$path = $dir['path'] . '/' . $file;

	return is_readable( $path ) && is_file( $path ) ? $path : '';
}

/**
 * Everything that goes in the zip.
 *
 * @param array|null $settings Choices; null reads the site's.
 * @return array Paths inside the folder => array( 'content' => text ) or
 *               array( 'file' => absolute path ).
 */
function blueworx_design_download_manifest( $settings = null ) {
	$s       = null === $settings ? blueworx_design_settings() : blueworx_design_sanitize( $settings );
	$tokens  = blueworx_design_tokens( $s );
	$fonts   = blueworx_design_fonts();
	$name    = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
	$files   = array();
	$missing = array();

	$files['tokens/tokens.css']  = array( 'content' => blueworx_design_tokens_file( $s ) );
	$files['tokens/tokens.json'] = array(
		'content' => wp_json_encode(
			array(
				'root'   => $tokens,
				'tablet' => (object) blueworx_design_tablet_tokens( $s ),
				'phone'  => blueworx_design_phone_tokens( $s ),
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		) . "\n",
	);

	$colours = array();

	foreach ( blueworx_design_palette() as $group => $rows ) {
		foreach ( $rows as $row ) {
			$colours[ $group ][] = array(
				'name'  => $row['label'],
				'token' => $row['token'],
				'hex'   => $tokens[ $row['token'] ],
				'use'   => $row['use'],
			);
		}
	}

	$files['tokens/colours.json'] = array( 'content' => wp_json_encode( $colours, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n" );

	// Fonts: the chosen ones, from their files on this site, with any licence.
	$faces = '';

	foreach ( blueworx_design_chosen_fonts( $s ) as $id ) {
		$font    = $fonts[ $id ];
		$licence = '' !== $font['licence'] ? blueworx_design_local_path( $font['licence'] ) : '';

		// A licence is a text file; anything else a plugin points at stays out.
		if ( '' !== $licence && in_array( strtolower( pathinfo( $licence, PATHINFO_EXTENSION ) ), array( 'txt', 'md' ), true ) ) {
			$files[ 'fonts/' . basename( $licence ) ] = array( 'file' => $licence );
		}

		foreach ( array(
			'normal' => 'files',
			'italic' => 'italic_files',
		) as $style => $key ) {
			foreach ( $font[ $key ] as $weight => $url ) {
				$path = ! empty( $font['uploaded'] ) ? blueworx_design_uploaded_font_path( $url ) : blueworx_design_local_path( $url );

				if ( '' === $path ) {
					$missing[] = $font['label'];
					continue;
				}

				$file = basename( $path );

				// Two sources can share a file name (an upright and an italic kept in
				// separate folders): the second gets its own name in the zip.
				while ( isset( $files[ 'fonts/' . $file ] ) && $files[ 'fonts/' . $file ]['file'] !== $path ) {
					$file = $style . '-' . absint( $weight ) . '-' . $file;
				}

				$files[ 'fonts/' . $file ] = array( 'file' => $path );

				$faces .= sprintf(
					"@font-face {\n  font-family: \"%1\$s\";\n  font-weight: %2\$d;\n  font-style: %3\$s;\n  font-display: swap;\n  src: url(\"%4\$s\") format(\"%5\$s\");\n}\n\n",
					preg_replace( '/[^A-Za-z0-9 _-]/', '', $font['family'] ),
					absint( $weight ),
					$style,
					$file,
					blueworx_design_font_format( $file )
				);
			}
		}
	}

	if ( '' !== $faces ) {
		$files['fonts/fonts.css'] = array( 'content' => rtrim( $faces ) . "\n" );
	}

	// Logos: whichever are set, as uploaded.
	$logos = array(
		'logo'      => (int) get_theme_mod( 'custom_logo', 0 ),
		'logo-dark' => $s['logo_dark'],
		'logo-mark' => $s['logo_mark'],
		'favicon'   => (int) get_option( 'site_icon', 0 ),
	);
	$found = array();

	foreach ( $logos as $label => $id ) {
		$path = $id ? get_attached_file( $id ) : false;

		if ( $path && is_readable( $path ) ) {
			$files[ 'logos/' . $label . '.' . strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) ] = array( 'file' => $path );
			$found[] = $label;
		}
	}

	$files['logos/LOGO-USAGE.md'] = array( 'content' => blueworx_design_download_logo_usage( $name ) );
	$files['README.md']           = array( 'content' => blueworx_design_download_readme( $name, $s, $found, array_unique( $missing ) ) );

	return $files;
}

/**
 * The read-me at the top of the zip.
 *
 * @param string $name    Site name.
 * @param array  $s       Clean settings.
 * @param array  $logos   Which logos went in.
 * @param array  $missing Fonts whose files are not on this site.
 * @return string Markdown.
 */
function blueworx_design_download_readme( $name, $s, $logos, $missing ) {
	$fonts = blueworx_design_fonts();
	$lines = array(
		'# ' . $name . ' design system',
		'',
		'Built from the site\'s settings on ' . wp_date( 'j F Y' ) . ' by BlueWorx Enhance ' . BLUEWORX_LABS_VERSION . '. It matches the site exactly as it was then.',
		'',
		'## What is here',
		'',
		'- `tokens/tokens.css`: every named style, ready to paste into a stylesheet. Use the names (`var(--color-primary)`), never the values.',
		'- `tokens/tokens.json`: the same values for design tools. `root` is every style; `tablet` is the content widths from 640 to 1023px and `phone` the type sizes and content widths below 640px. Both are empty or left out of a size where it matches the desktop.',
		'- `tokens/colours.json`: the palette, with what each colour is for.',
		'- `fonts/`: the font files, any licences that came with them, and `fonts.css`, which loads them.',
		'- `logos/`: the logos, and `LOGO-USAGE.md` on how to use them.',
		'',
		'## Fonts',
		'',
		'- Headings: ' . $fonts[ $s['heading_font'] ]['label'],
		'- Body: ' . $fonts[ $s['body_font'] ]['label'],
		'- Labels: ' . $fonts[ blueworx_design_label_font( $s ) ]['label'],
		'- Intro text: ' . $fonts[ blueworx_design_intro_font( $s ) ]['label'],
	);

	if ( $missing ) {
		$lines[] = '';
		$lines[] = 'Not included, because their files are not on this site: ' . implode( ', ', $missing ) . '. Get them from wherever the site loads them.';
	}

	$lines[] = '';
	$lines[] = '## Logos';
	$lines[] = '';
	$lines[] = $logos
		? 'Included: ' . implode( ', ', $logos ) . '.'
		: 'No logo is set on the site yet. Add one on BlueWorx › Design and download again.';
	$lines[] = '';

	return implode( "\n", $lines );
}

/**
 * The logo guidance that sits beside the logos.
 *
 * @param string $name Site name.
 * @return string Markdown.
 */
function blueworx_design_download_logo_usage( $name ) {
	return implode(
		"\n",
		array(
			'# Using the ' . $name . ' logo',
			'',
			'- **Clear space:** leave space around the logo at least the height of the mark, on every side.',
			'- **Smallest size:** 24px tall for the mark, 120px wide for the full logo.',
			'- **On dark backgrounds** and on the main colour, use `logo-dark`.',
			'- **Where space is tight,** such as an app icon or avatar, use `logo-mark`.',
			'- **Never** stretch, recolour, rotate or add effects to it, or put it on a busy photo.',
			'',
		)
	);
}

/**
 * The download's address, carrying a nonce.
 *
 * @return string URL.
 */
function blueworx_design_download_url() {
	return wp_nonce_url( admin_url( 'admin-post.php?action=blueworx_download_design' ), 'blueworx_download_design' );
}

/**
 * Builds the zip in a temporary file.
 *
 * @param array  $manifest From blueworx_design_download_manifest().
 * @param string $folder   The folder everything sits in.
 * @return string|WP_Error The zip's path, or why it could not be made.
 */
function blueworx_design_build_zip( $manifest, $folder ) {
	if ( ! class_exists( 'PclZip' ) ) {
		require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
	}

	$path = wp_tempnam( $folder . '.zip' );
	$zip  = new PclZip( $path );
	$list = array();

	foreach ( $manifest as $name => $entry ) {
		// A file goes in by its path, so a large collection of fonts is read one
		// file at a time by the archive and never all held in memory.
		$list[] = isset( $entry['content'] )
			? array(
				PCLZIP_ATT_FILE_NAME    => $folder . '/' . $name,
				PCLZIP_ATT_FILE_CONTENT => $entry['content'],
			)
			: array(
				PCLZIP_ATT_FILE_NAME          => $entry['file'],
				PCLZIP_ATT_FILE_NEW_FULL_NAME => $folder . '/' . $name,
			);
	}

	if ( 0 === $zip->create( $list ) ) {
		wp_delete_file( $path );
		return new WP_Error( 'blueworx_design_zip', $zip->errorInfo( true ) );
	}

	return $path;
}

/**
 * Sends the design system download.
 *
 * A read, so a nonce in the link is enough; nothing on the site changes.
 *
 * @return void
 */
function blueworx_design_handle_download() {
	if ( ! current_user_can( blueworx_design_capability() ) ) {
		wp_die( esc_html__( 'You do not have sufficient permissions to perform this action.', 'blueworx-labs-wordpress' ), 403 );
	}

	check_admin_referer( 'blueworx_download_design' );

	$folder = blueworx_design_download_folder( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) );
	$zip    = blueworx_design_build_zip( blueworx_design_download_manifest(), $folder );

	if ( is_wp_error( $zip ) ) {
		wp_die( esc_html__( 'The design system could not be packed up just now. Try again, and if it keeps happening, tell BlueWorx.', 'blueworx-labs-wordpress' ), 500 );
	}

	// Anything another plugin or a displayed notice has already buffered would
	// otherwise land inside the zip and spoil it, so it is thrown away first.
	// Output that has already gone out cannot be taken back: say so instead of
	// sending a broken file.
	while ( ob_get_level() > 0 ) {
		ob_end_clean();
	}

	if ( headers_sent() ) {
		wp_delete_file( $zip );
		wp_die( esc_html__( 'The design system could not be sent because something else on the site has already written to the page. Try again, and if it keeps happening, tell BlueWorx.', 'blueworx-labs-wordpress' ), 500 );
	}

	nocache_headers();
	header( 'Content-Type: application/zip' );
	header( 'Content-Disposition: attachment; filename="' . $folder . '.zip"' );
	header( 'Content-Length: ' . filesize( $zip ) );

	readfile( $zip ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streaming the zip just built.
	wp_delete_file( $zip );
	exit;
}
add_action( 'admin_post_blueworx_download_design', 'blueworx_design_handle_download' );
