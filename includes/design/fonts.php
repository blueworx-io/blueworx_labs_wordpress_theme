<?php
/**
 * Site design system: a site's own fonts.
 *
 * Font files uploaded on the Design screen live in the site's uploads folder
 * (wp-content/uploads/blueworx-fonts), never in the theme. Some client fonts
 * are licensed and the theme's code is public, so a font file must never be
 * able to end up in the theme or its repository.
 *
 * What is kept in the database is only the list of files: family name, weight,
 * upright or italic, and a file name. The address is worked out when it is
 * needed, so a site that moves to another domain keeps its fonts.
 *
 * An uploaded font joins the list the Design screen offers (see
 * blueworx_design_fonts()), so it is chosen, loaded and put in the editor and
 * the design download exactly like a font that ships with the theme.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The option holding the list of uploaded font files.
 *
 * @return string Option name.
 */
function blueworx_design_uploaded_fonts_option() {
	return 'blueworx_design_uploaded_fonts';
}

/**
 * The font file types that can be uploaded, with how each starts.
 *
 * Every font file starts with a few fixed bytes saying what it is, so a file
 * is judged by what it is, not by what its name says.
 *
 * @return array Extension => array( format (the CSS format() name), magic (the first bytes) ).
 */
function blueworx_design_font_types() {
	return array(
		'woff2' => array(
			'format' => 'woff2',
			'magic'  => array( 'wOF2' ),
		),
		'woff'  => array(
			'format' => 'woff',
			'magic'  => array( 'wOFF' ),
		),
		'ttf'   => array(
			'format' => 'truetype',
			'magic'  => array( "\x00\x01\x00\x00", 'true' ),
		),
		'otf'   => array(
			'format' => 'opentype',
			'magic'  => array( 'OTTO' ),
		),
	);
}

/**
 * The CSS format() name for a font file, from its address.
 *
 * @param string $url A font file's address or name.
 * @return string woff2, woff, truetype or opentype; woff2 when it cannot tell.
 */
function blueworx_design_font_format( $url ) {
	$path  = (string) strtok( (string) $url, '?#' );
	$ext   = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
	$types = blueworx_design_font_types();

	return isset( $types[ $ext ] ) ? $types[ $ext ]['format'] : 'woff2';
}

/**
 * The weights a font can be uploaded for.
 *
 * @return array Weight => label.
 */
function blueworx_design_font_weights() {
	return array(
		100 => __( 'Thin (100)', 'blueworx-labs-wordpress' ),
		200 => __( 'Extra light (200)', 'blueworx-labs-wordpress' ),
		300 => __( 'Light (300)', 'blueworx-labs-wordpress' ),
		400 => __( 'Regular (400)', 'blueworx-labs-wordpress' ),
		500 => __( 'Medium (500)', 'blueworx-labs-wordpress' ),
		600 => __( 'Semi-bold (600)', 'blueworx-labs-wordpress' ),
		700 => __( 'Bold (700)', 'blueworx-labs-wordpress' ),
		800 => __( 'Extra bold (800)', 'blueworx-labs-wordpress' ),
		900 => __( 'Black (900)', 'blueworx-labs-wordpress' ),
	);
}

/**
 * The most a font file can weigh, in bytes.
 *
 * @return int Bytes.
 */
function blueworx_design_font_max_bytes() {
	return 5 * 1024 * 1024;
}

/**
 * The most font files a site can hold.
 *
 * @return int Count.
 */
function blueworx_design_font_max_files() {
	return 60;
}

/**
 * Cleans a font family name down to what a font-family value can carry.
 *
 * @param mixed $name What was typed.
 * @return string Letters, numbers, spaces, hyphens and underscores; up to 60.
 */
function blueworx_design_font_clean_family( $name ) {
	$name = is_scalar( $name ) ? preg_replace( '/[^A-Za-z0-9 _-]/', '', (string) $name ) : '';
	$name = trim( (string) preg_replace( '/\s+/', ' ', (string) $name ) );

	return substr( $name, 0, 60 );
}

/**
 * The part of a family name that goes in file names and the font's id.
 *
 * @param string $family A clean family name.
 * @return string Lower-case letters, numbers and hyphens.
 */
function blueworx_design_font_slug( $family ) {
	return trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( $family ) ), '-' );
}

/**
 * The uploaded fonts' list, cleaned.
 *
 * Whatever is in the database, what comes back has a safe file name, a real
 * weight and a family name that can sit in CSS.
 *
 * @return array Slug => array( family, files: list of array( file, weight, italic ) ).
 */
function blueworx_design_uploaded_fonts_list() {
	$raw   = get_option( blueworx_design_uploaded_fonts_option(), array() );
	$clean = array();

	if ( ! is_array( $raw ) ) {
		return $clean;
	}

	$weights = blueworx_design_font_weights();
	$types   = blueworx_design_font_types();

	foreach ( $raw as $slug => $entry ) {
		if ( ! is_string( $slug ) || '' === $slug || $slug !== blueworx_design_font_slug( $slug ) || ! is_array( $entry ) ) {
			continue;
		}

		$family = blueworx_design_font_clean_family( isset( $entry['family'] ) ? $entry['family'] : '' );
		$files  = array();

		if ( '' === $family || ! isset( $entry['files'] ) || ! is_array( $entry['files'] ) ) {
			continue;
		}

		foreach ( $entry['files'] as $file ) {
			if ( ! is_array( $file ) || empty( $file['file'] ) || ! is_string( $file['file'] ) ) {
				continue;
			}

			$weight = isset( $file['weight'] ) ? (int) $file['weight'] : 0;
			$ext    = strtolower( pathinfo( $file['file'], PATHINFO_EXTENSION ) );

			// A bare file name: no folder, nothing that could point elsewhere.
			if ( ! isset( $weights[ $weight ] ) || ! isset( $types[ $ext ] ) || ! preg_match( '/^[a-z0-9][a-z0-9.-]*$/', $file['file'] ) || false !== strpos( $file['file'], '..' ) ) {
				continue;
			}

			$files[] = array(
				'file'   => $file['file'],
				'weight' => $weight,
				'italic' => ! empty( $file['italic'] ),
			);
		}

		if ( $files ) {
			$clean[ $slug ] = array(
				'family' => $family,
				'files'  => $files,
			);
		}
	}

	return $clean;
}

/**
 * Where the uploaded font files are kept.
 *
 * @return array|WP_Error array( path, url ) with no trailing slash, or an error when uploads are not usable.
 */
function blueworx_design_font_dir() {
	$uploads = wp_upload_dir( null, false );

	if ( ! is_array( $uploads ) || ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) || empty( $uploads['baseurl'] ) ) {
		return new WP_Error( 'uploads', __( 'This site\'s uploads folder is not available, so fonts cannot be stored.', 'blueworx-labs-wordpress' ) );
	}

	return array(
		'path' => untrailingslashit( $uploads['basedir'] ) . '/blueworx-fonts',
		'url'  => untrailingslashit( $uploads['baseurl'] ) . '/blueworx-fonts',
	);
}

/**
 * The site's uploaded fonts, as entries for the list of fonts on offer.
 *
 * Same shape as a font that ships with the theme, so everything that reads a
 * font reads these: files (weight => address) for the upright faces, and
 * italic_files for the italic ones.
 *
 * A family with no upright file is left out: chosen for text, it would make all
 * of it italic, because a browser has no upright face to use. Its files stay
 * listed on the Design screen so they can be removed, or an upright one added.
 *
 * @return array Font id => font.
 */
function blueworx_design_uploaded_fonts() {
	$list = blueworx_design_uploaded_fonts_list();
	$dir  = $list ? blueworx_design_font_dir() : null;
	$out  = array();

	if ( ! $list || is_wp_error( $dir ) ) {
		return $out;
	}

	foreach ( $list as $slug => $entry ) {
		$font = array(
			'label'        => $entry['family'],
			'family'       => $entry['family'],
			'stack'        => '"' . $entry['family'] . '", system-ui, sans-serif',
			'files'        => array(),
			'italic_files' => array(),
			'licence'      => '',
			'uploaded'     => true,
		);

		foreach ( $entry['files'] as $file ) {
			$key                             = $file['italic'] ? 'italic_files' : 'files';
			$font[ $key ][ $file['weight'] ] = $dir['url'] . '/' . $file['file'];
		}

		if ( ! $font['files'] ) {
			continue;
		}

		ksort( $font['files'] );
		ksort( $font['italic_files'] );

		$out[ 'upload-' . $slug ] = $font;
	}

	return $out;
}

/**
 * Checks a file is a font of an allowed type, by what it starts with.
 *
 * @param string $path File to check.
 * @return string The file's extension (woff2, woff, ttf or otf), or '' when it is not a font we accept.
 */
function blueworx_design_font_detect( $path ) {
	if ( ! is_string( $path ) || ! is_readable( $path ) ) {
		return '';
	}

	$handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Reads four bytes of a file the visitor just uploaded.

	if ( ! $handle ) {
		return '';
	}

	$head = (string) fread( $handle, 4 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- As above.
	fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- As above.

	foreach ( blueworx_design_font_types() as $ext => $type ) {
		if ( in_array( $head, $type['magic'], true ) ) {
			return $ext;
		}
	}

	return '';
}

/**
 * Stores one uploaded font file.
 *
 * A file for a weight and style the family already has replaces it. The caller
 * has already checked the request and that the file really was uploaded.
 *
 * @param string $family Family name as typed.
 * @param int    $weight One of blueworx_design_font_weights().
 * @param bool   $italic  Whether this is the italic face.
 * @param string $tmp     Path of the uploaded file.
 * @param string $name    The file's original name.
 * @return string|WP_Error The family name that was stored, or what went wrong.
 */
function blueworx_design_font_add( $family, $weight, $italic, $tmp, $name ) {
	$family = blueworx_design_font_clean_family( $family );
	$slug   = blueworx_design_font_slug( $family );
	$weight = (int) $weight;

	if ( '' === $slug ) {
		return new WP_Error( 'family', __( 'Give the font a name, using letters and numbers.', 'blueworx-labs-wordpress' ) );
	}

	if ( ! isset( blueworx_design_font_weights()[ $weight ] ) ) {
		return new WP_Error( 'weight', __( 'Choose the weight this file is.', 'blueworx-labs-wordpress' ) );
	}

	$types = blueworx_design_font_types();
	$ext   = strtolower( pathinfo( (string) $name, PATHINFO_EXTENSION ) );

	if ( ! isset( $types[ $ext ] ) ) {
		return new WP_Error( 'type', __( 'That is not a font file. Use a .woff2, .woff, .ttf or .otf file.', 'blueworx-labs-wordpress' ) );
	}

	if ( ! is_readable( (string) $tmp ) || filesize( $tmp ) > blueworx_design_font_max_bytes() ) {
		return new WP_Error( 'size', __( 'That font file is too big. Fonts can be up to 5 MB each.', 'blueworx-labs-wordpress' ) );
	}

	$real = blueworx_design_font_detect( $tmp );

	if ( '' === $real ) {
		return new WP_Error( 'type', __( 'That file is not a font we can use. Use a .woff2, .woff, .ttf or .otf file.', 'blueworx-labs-wordpress' ) );
	}

	$dir = blueworx_design_font_dir();

	if ( is_wp_error( $dir ) ) {
		return $dir;
	}

	$list = blueworx_design_uploaded_fonts_list();
	$have = 0;

	foreach ( $list as $entry ) {
		$have += count( $entry['files'] );
	}

	// A file for a weight and style the family already has takes its place, so
	// it does not count against the limit.
	$replaces = false;

	if ( isset( $list[ $slug ] ) ) {
		foreach ( $list[ $slug ]['files'] as $existing ) {
			if ( $existing['weight'] === $weight && $existing['italic'] === (bool) $italic ) {
				$replaces = true;
			}
		}
	}

	if ( ! $replaces && $have >= blueworx_design_font_max_files() ) {
		return new WP_Error( 'limit', __( 'This site already holds as many font files as it can. Remove one first.', 'blueworx-labs-wordpress' ) );
	}

	if ( ! wp_mkdir_p( $dir['path'] ) ) {
		return new WP_Error( 'folder', __( 'The fonts folder could not be created. Check that the uploads folder can be written to.', 'blueworx-labs-wordpress' ) );
	}

	// Nothing else is ever put here, and nobody should be able to list it.
	if ( ! file_exists( $dir['path'] . '/index.php' ) ) {
		file_put_contents( $dir['path'] . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A fixed one-line file in our own folder.
	}

	// The name carries a random part so a replaced file is never served from a
	// cache, and the extension is the real type, never the one that was typed.
	$file = sprintf( '%1$s-%2$d%3$s-%4$s.%5$s', $slug, $weight, $italic ? '-italic' : '', substr( md5( uniqid( '', true ) ), 0, 8 ), $real );
	$to   = $dir['path'] . '/' . $file;

	if ( ! copy( $tmp, $to ) ) {
		return new WP_Error( 'move', __( 'The font file could not be saved. Check that the uploads folder can be written to.', 'blueworx-labs-wordpress' ) );
	}

	if ( ! isset( $list[ $slug ] ) ) {
		$list[ $slug ] = array(
			'family' => $family,
			'files'  => array(),
		);
	}

	$replaced = array();
	$kept     = array();

	foreach ( $list[ $slug ]['files'] as $existing ) {
		if ( $existing['weight'] === $weight && $existing['italic'] === (bool) $italic ) {
			$replaced[] = $existing['file'];
		} else {
			$kept[] = $existing;
		}
	}

	$kept[]                  = array(
		'file'   => $file,
		'weight' => $weight,
		'italic' => (bool) $italic,
	);
	$list[ $slug ]['files']  = $kept;
	$list[ $slug ]['family'] = $family;

	update_option( blueworx_design_uploaded_fonts_option(), $list, false );

	foreach ( $replaced as $old ) {
		blueworx_design_font_delete_file( $dir['path'], $old );
	}

	return $family;
}

/**
 * Deletes a font file from the fonts folder.
 *
 * @param string $dir  The fonts folder.
 * @param string $file A bare file name.
 * @return void
 */
function blueworx_design_font_delete_file( $dir, $file ) {
	if ( $file !== basename( $file ) ) {
		return;
	}

	$path = $dir . '/' . $file;

	if ( is_file( $path ) ) {
		wp_delete_file( $path );
	}
}

/**
 * Removes one uploaded font file.
 *
 * A family with no files left is removed too, and a design setting that used
 * it falls back to the default the next time the settings are read.
 *
 * @param string $slug A family's slug.
 * @param string $file The file's name, as stored.
 * @return bool Whether a file was removed.
 */
function blueworx_design_font_remove( $slug, $file ) {
	$list = blueworx_design_uploaded_fonts_list();

	if ( ! is_string( $slug ) || ! isset( $list[ $slug ] ) ) {
		return false;
	}

	$kept    = array();
	$removed = false;

	foreach ( $list[ $slug ]['files'] as $existing ) {
		if ( $existing['file'] === $file ) {
			$removed = true;
		} else {
			$kept[] = $existing;
		}
	}

	if ( ! $removed ) {
		return false;
	}

	if ( $kept ) {
		$list[ $slug ]['files'] = $kept;
	} else {
		unset( $list[ $slug ] );
	}

	update_option( blueworx_design_uploaded_fonts_option(), $list, false );

	$dir = blueworx_design_font_dir();

	if ( ! is_wp_error( $dir ) ) {
		blueworx_design_font_delete_file( $dir['path'], $file );
	}

	return true;
}

/**
 * Does what a save of the Design screen asked of the site's fonts.
 *
 * Removes the files ticked for removal, then adds the one uploaded. The
 * request has already been checked (nonce and capability) by the caller, which
 * also passes in what the request held, so this can be tested on its own.
 *
 * @param array         $remove      Entries as "slug|file name".
 * @param array         $upload      One entry of $_FILES, or an empty array.
 * @param string        $family      Family name as typed.
 * @param int           $weight      The weight picked.
 * @param bool          $italic      Whether the italic box was ticked.
 * @param callable|null $is_uploaded Tells whether a path is a file PHP received from this request; defaults to is_uploaded_file().
 * @return array What to tell the user: 'removed' (count), 'added' (family name) and 'error' (text). Empty when nothing was asked.
 */
function blueworx_design_fonts_apply( $remove, $upload, $family, $weight, $italic, $is_uploaded = null ) {
	$notice = array();
	$count  = 0;

	foreach ( (array) $remove as $pair ) {
		$pair = is_string( $pair ) ? explode( '|', $pair, 2 ) : array();

		if ( 2 === count( $pair ) && blueworx_design_font_remove( $pair[0], $pair[1] ) ) {
			++$count;
		}
	}

	if ( $count ) {
		$notice['removed'] = $count;
	}

	$code = isset( $upload['error'] ) && is_int( $upload['error'] ) ? $upload['error'] : UPLOAD_ERR_NO_FILE;

	if ( UPLOAD_ERR_NO_FILE === $code ) {
		return $notice;
	}

	$tmp         = isset( $upload['tmp_name'] ) && is_string( $upload['tmp_name'] ) ? $upload['tmp_name'] : '';
	$is_uploaded = null === $is_uploaded ? 'is_uploaded_file' : $is_uploaded;

	if ( UPLOAD_ERR_OK !== $code || '' === $tmp || ! call_user_func( $is_uploaded, $tmp ) ) {
		$notice['error'] = in_array( $code, array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true )
			? __( 'That font file is too big for this server to take.', 'blueworx-labs-wordpress' )
			: __( 'The font file did not upload. Try again.', 'blueworx-labs-wordpress' );

		return $notice;
	}

	$added = blueworx_design_font_add( $family, $weight, $italic, $tmp, isset( $upload['name'] ) && is_string( $upload['name'] ) ? $upload['name'] : '' );

	if ( is_wp_error( $added ) ) {
		$notice['error'] = $added->get_error_message();
	} else {
		$notice['added'] = $added;
	}

	return $notice;
}
