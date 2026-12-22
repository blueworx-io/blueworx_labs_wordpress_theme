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
		// PHP turns a key such as "3270" into a whole number; it is a name all the same.
		$slug = (string) $slug;

		if ( '' === $slug || blueworx_design_font_slug( $slug ) !== $slug || ! is_array( $entry ) ) {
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
				'stale'  => ! empty( $file['stale'] ),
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
			// An old copy that could not be deleted is listed so it can be removed,
			// and is never served or chosen.
			if ( $file['stale'] ) {
				continue;
			}

			$key = $file['italic'] ? 'italic_files' : 'files';
			$url = $dir['url'] . '/' . $file['file'];

			// A secure page cannot load a font over http, and a site can still
			// have an http uploads address behind an https front.
			$font[ $key ][ $file['weight'] ] = is_ssl() ? set_url_scheme( $url, 'https' ) : $url;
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
 * What a file claims to be, from its first four bytes.
 *
 * @param string $path File to check.
 * @return string The file's extension (woff2, woff, ttf or otf), or '' when it is not a font we accept.
 */
function blueworx_design_font_magic( $path ) {
	if ( ! is_string( $path ) || ! is_readable( $path ) ) {
		return '';
	}

	$head = (string) file_get_contents( $path, false, null, 0, 4 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Four bytes of a file the visitor just uploaded.

	foreach ( blueworx_design_font_types() as $ext => $type ) {
		if ( in_array( $head, $type['magic'], true ) ) {
			return $ext;
		}
	}

	return '';
}

/**
 * Whether a font file is whole, by its own header.
 *
 * Four bytes are not enough to tell a font from a file that was cut short in
 * transit, which a browser then refuses. Each type states its own length or
 * where its tables sit, so a file whose tables run past its end is caught.
 *
 * @param string $path File to check.
 * @param string $ext  What blueworx_design_font_magic() said it is.
 * @return bool
 */
function blueworx_design_font_structure_ok( $path, $ext ) {
	clearstatcache( true, $path );
	$size = is_readable( $path ) ? (int) filesize( $path ) : 0;
	$head = $size ? (string) file_get_contents( $path, false, null, 0, min( $size, 8192 ) ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The header of a file the visitor just uploaded.

	if ( 'woff2' === $ext || 'woff' === $ext ) {
		$base = 'woff2' === $ext ? 48 : 44;

		if ( $size < $base || strlen( $head ) < $base ) {
			return false;
		}

		$h = unpack( 'Nlength/ntables', substr( $head, 8, 6 ) );

		if ( $h['length'] !== $size || $h['tables'] < 1 || $h['tables'] > 100 ) {
			return false;
		}

		// A woff2's compressed font data and its optional notes must sit inside the
		// file. Its data is compressed with Brotli, which cannot be unpacked here,
		// so a file damaged in the middle that keeps its length is caught by the
		// browser and not by this check.
		if ( 'woff2' === $ext ) {
			$w = unpack( 'Nsfnt/Ncompressed/nmajor/nminor/NmetaOffset/NmetaLength/NmetaOrig/NprivOffset/NprivLength', substr( $head, 16, 32 ) );

			if ( $w['compressed'] < 1 || 48 + $w['compressed'] > $size || ( $w['metaLength'] && $w['metaOffset'] + $w['metaLength'] > $size ) || ( $w['privLength'] && $w['privOffset'] + $w['privLength'] > $size ) ) {
				return false;
			}
		}

		// A woff also lists where each table sits; a woff2 packs its list too tightly to read here.
		if ( 'woff' === $ext ) {
			if ( strlen( $head ) < $base + 20 * $h['tables'] ) {
				return false;
			}

			for ( $i = 0; $i < $h['tables']; $i++ ) {
				$t = unpack( 'Noffset/Nlength', substr( $head, $base + 20 * $i + 4, 8 ) );

				if ( $t['offset'] < $base + 20 * $h['tables'] || $t['offset'] + $t['length'] > $size ) {
					return false;
				}
			}
		}

		return true;
	}

	// TrueType and OpenType: a directory of tables, each of which must fit in the file.
	if ( $size < 28 || strlen( $head ) < 12 ) {
		return false;
	}

	$n = unpack( 'ntables', substr( $head, 4, 2 ) )['tables'];

	if ( $n < 1 || $n > 100 || strlen( $head ) < 12 + 16 * $n ) {
		return false;
	}

	$has_head = false;

	for ( $i = 0; $i < $n; $i++ ) {
		$entry = substr( $head, 12 + 16 * $i, 16 );
		$t     = unpack( 'Noffset/Nlength', substr( $entry, 8, 8 ) );

		if ( $t['offset'] < 12 + 16 * $n || $t['offset'] + $t['length'] > $size ) {
			return false;
		}

		$has_head = $has_head || 'head' === substr( $entry, 0, 4 );
	}

	return $has_head;
}

/**
 * Checks a file is a whole font of an allowed type.
 *
 * @param string $path File to check.
 * @return string The file's extension (woff2, woff, ttf or otf), or '' when it is not a font we accept.
 */
function blueworx_design_font_detect( $path ) {
	$ext = blueworx_design_font_magic( $path );

	return '' !== $ext && blueworx_design_font_structure_ok( $path, $ext ) ? $ext : '';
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
	// WordPress's own rule for who may put files on the site; the Design
	// capability can be widened by a filter and is not that.
	if ( ! current_user_can( 'upload_files' ) ) {
		return new WP_Error( 'cap', __( 'Your account is not allowed to upload files to this site.', 'blueworx-labs-wordpress' ) );
	}

	$family = blueworx_design_font_clean_family( $family );
	$slug   = blueworx_design_font_slug( $family );
	$weight = (int) $weight;
	$italic = (bool) $italic;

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

	$real = blueworx_design_font_magic( $tmp );

	if ( '' === $real ) {
		return new WP_Error( 'type', __( 'That file is not a font we can use. Use a .woff2, .woff, .ttf or .otf file.', 'blueworx-labs-wordpress' ) );
	}

	if ( ! blueworx_design_font_structure_ok( $tmp, $real ) ) {
		return new WP_Error( 'damaged', __( 'That font file looks damaged or cut short, so a browser would not load it. Export it again and try again.', 'blueworx-labs-wordpress' ) );
	}

	// WordPress's upload policy: on a network, the site's storage allowance and
	// largest file, and whatever else a plugin enforces on uploads.
	$checked = apply_filters(
		'wp_handle_upload_prefilter', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own upload hook, run so its rules apply.
		array(
			'name'     => (string) $name,
			'type'     => 'application/octet-stream',
			'tmp_name' => $tmp,
			'error'    => 0,
			'size'     => filesize( $tmp ),
		)
	);

	if ( ! is_array( $checked ) || ! empty( $checked['error'] ) ) {
		return new WP_Error( 'policy', is_array( $checked ) && is_string( $checked['error'] ) ? $checked['error'] : __( 'This site does not accept that upload.', 'blueworx-labs-wordpress' ) );
	}

	$dir = blueworx_design_font_dir();

	if ( is_wp_error( $dir ) ) {
		return $dir;
	}

	// One change to the list at a time: it is read, changed and saved, and two
	// people doing that together would lose one of the changes.
	if ( ! blueworx_design_fonts_lock() ) {
		return new WP_Error( 'busy', __( 'Another change to the fonts is being made. Try again in a moment.', 'blueworx-labs-wordpress' ) );
	}

	try {
		return blueworx_design_font_store( $family, $slug, $weight, $italic, $tmp, $real, $dir );
	} finally {
		blueworx_design_fonts_unlock();
	}
}

/**
 * Takes the lock on the list of uploaded fonts.
 *
 * WordPress has no way to change an option only if it is as it was read, so
 * changes to this list take turns. The lock is an option that can only be
 * added once; one left by a request that died is taken over after 30 seconds.
 *
 * @return bool Whether this request now holds the lock.
 */
function blueworx_design_fonts_lock() {
	$name     = 'blueworx_design_fonts_lock';
	$attempts = (int) apply_filters( 'blueworx_design_fonts_lock_attempts', 30 );

	for ( $i = 0; $i < $attempts; $i++ ) {
		if ( add_option( $name, time(), '', false ) ) {
			return true;
		}

		wp_cache_delete( $name, 'options' );
		$held = (int) get_option( $name );

		if ( $held && time() - $held > 30 ) {
			delete_option( $name );
			continue;
		}

		usleep( 100000 );
	}

	return false;
}

/**
 * Lets go of the lock on the list of uploaded fonts.
 *
 * @return void
 */
function blueworx_design_fonts_unlock() {
	delete_option( 'blueworx_design_fonts_lock' );
}

/**
 * Stores a font file whose checks have passed, with the lock held.
 *
 * @param string $family Clean family name.
 * @param string $slug   Its slug.
 * @param int    $weight Weight.
 * @param bool   $italic Whether italic.
 * @param string $tmp    Path of the file.
 * @param string $real   Its real type (extension).
 * @param array  $dir    From blueworx_design_font_dir().
 * @return string|WP_Error The family name, or what went wrong.
 */
function blueworx_design_font_store( $family, $slug, $weight, $italic, $tmp, $real, $dir ) {
	$list     = blueworx_design_uploaded_fonts_list();
	$have     = 0;
	$replaces = false;

	// "Aero Matics" and "Aero-Matics" share a slug, so a file for one would
	// silently replace the other's. The name already held is the one to use.
	if ( isset( $list[ $slug ] ) && strtolower( $list[ $slug ]['family'] ) !== strtolower( $family ) ) {
		/* translators: %s: the font name already on the site. */
		return new WP_Error( 'name', sprintf( __( 'This site already has a font called "%s", which this name would be mixed up with. Use that name to add to it, or pick a different one.', 'blueworx-labs-wordpress' ), $list[ $slug ]['family'] ) );
	}

	foreach ( $list as $key => $entry ) {
		$have += count( $entry['files'] );

		// A file for a weight and style the family already has takes its place,
		// so it does not count against the limit.
		if ( (string) $key === $slug ) {
			foreach ( $entry['files'] as $existing ) {
				$replaces = $replaces || ( ! $existing['stale'] && $existing['weight'] === $weight && $existing['italic'] === $italic );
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

	blueworx_design_font_forget_usage( $to );

	if ( ! isset( $list[ $slug ] ) ) {
		$list[ $slug ] = array(
			'family' => $family,
			'files'  => array(),
		);
	}

	$replaced = array();
	$kept     = array();

	foreach ( $list[ $slug ]['files'] as $existing ) {
		if ( ! $existing['stale'] && $existing['weight'] === $weight && $existing['italic'] === $italic ) {
			$replaced[] = $existing['file'];
		} else {
			$kept[] = $existing;
		}
	}

	$kept[]                  = array(
		'file'   => $file,
		'weight' => $weight,
		'italic' => $italic,
	);
	$list[ $slug ]['files']  = $kept;
	$list[ $slug ]['family'] = $family;

	// The site points at the old file until the list is saved, so the old file
	// is only deleted once it is, and the new copy goes if saving fails.
	if ( ! update_option( blueworx_design_uploaded_fonts_option(), $list, false ) ) {
		blueworx_design_font_delete_file( $dir['path'], $file );

		return new WP_Error( 'save', __( 'WordPress could not save the font list, so nothing was changed. Try again.', 'blueworx-labs-wordpress' ) );
	}

	$stuck = array();

	foreach ( $replaced as $old ) {
		if ( ! blueworx_design_font_delete_file( $dir['path'], $old ) ) {
			$stuck[] = $old;
		}
	}

	if ( $stuck ) {
		// An old file that will not delete is still public, so it goes back into the
		// list as an old copy: it is never served, but it shows on the Design screen
		// to be removed again.
		foreach ( $stuck as $old ) {
			$list[ $slug ]['files'][] = array(
				'file'   => $old,
				'weight' => $weight,
				'italic' => $italic,
				'stale'  => true,
			);
		}

		update_option( blueworx_design_uploaded_fonts_option(), $list, false );

		/* translators: %s: file names. */
		return new WP_Error( 'cleanup', sprintf( __( 'The new file is in place, but the old one (%s) could not be deleted from the uploads folder. It is listed as an old copy: tick Remove beside it to try again.', 'blueworx-labs-wordpress' ), implode( ', ', $stuck ) ) );
	}

	return $family;
}

/**
 * Deletes a font file from the fonts folder.
 *
 * @param string $dir  The fonts folder.
 * @param string $file A bare file name.
 * @return bool Whether the file is gone (including when it was never there).
 */
function blueworx_design_font_delete_file( $dir, $file ) {
	if ( basename( $file ) !== $file ) {
		return false;
	}

	$path = $dir . '/' . $file;

	if ( is_file( $path ) ) {
		wp_delete_file( $path );
		clearstatcache( true, $path );
		blueworx_design_font_forget_usage( $path );
	}

	return ! is_file( $path );
}

/**
 * Tells WordPress the uploads folder's size has changed.
 *
 * On a network with storage limits, WordPress keeps the folder's size and
 * checks new uploads against it; files written or deleted behind its back would
 * leave that figure wrong until it next expires.
 *
 * @param string $path A file just written or deleted.
 * @return void
 */
function blueworx_design_font_forget_usage( $path ) {
	if ( function_exists( 'clean_dirsize_cache' ) ) {
		clean_dirsize_cache( $path );
	}
}

/**
 * Removes one uploaded font file.
 *
 * A family with no files left is removed too, and a design setting that used
 * it falls back to the default the next time the settings are read. The file
 * goes first and the list second: a file that cannot be deleted stays listed,
 * so it is never left on the site, public, without anyone seeing it.
 *
 * @param string $slug A family's slug.
 * @param string $file The file's name, as stored.
 * @return bool Whether the file was removed.
 */
function blueworx_design_font_remove( $slug, $file ) {
	if ( ! blueworx_design_fonts_lock() ) {
		return false;
	}

	try {
		return blueworx_design_font_remove_locked( (string) $slug, $file );
	} finally {
		blueworx_design_fonts_unlock();
	}
}

/**
 * Removes one uploaded font file, with the lock held.
 *
 * @param string $slug A family's slug.
 * @param string $file The file's name, as stored.
 * @return bool Whether the file was removed.
 */
function blueworx_design_font_remove_locked( $slug, $file ) {
	$list = blueworx_design_uploaded_fonts_list();

	if ( ! isset( $list[ $slug ] ) ) {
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

	$dir = blueworx_design_font_dir();

	if ( is_wp_error( $dir ) ) {
		return false;
	}

	$gone = array();

	foreach ( $list[ $slug ]['files'] as $existing ) {
		if ( $existing['file'] === $file ) {
			$gone = $existing;
		}
	}

	$family = $list[ $slug ]['family'];

	if ( $kept ) {
		$list[ $slug ]['files'] = $kept;
	} else {
		unset( $list[ $slug ] );
	}

	// The list first: if it cannot be saved, nothing has been deleted and the
	// font is still there and still listed. Then the file: if that cannot be
	// deleted, the list goes back as it was, so it stays visible to try again.
	if ( ! update_option( blueworx_design_uploaded_fonts_option(), $list, false ) ) {
		return false;
	}

	if ( ! blueworx_design_font_delete_file( $dir['path'], $file ) ) {
		// Put this one file back into the list as it stands now, rather than
		// the list as it was a moment ago: someone else may have saved a font
		// change in between, and theirs must not be lost.
		// The list is read afresh: within one request WordPress hands back the
		// copy it read at the start, which is exactly what may be out of date.
		wp_cache_delete( blueworx_design_uploaded_fonts_option(), 'options' );

		$now   = blueworx_design_uploaded_fonts_list();
		$taken = false;

		if ( isset( $now[ $slug ] ) ) {
			// If someone has since uploaded a file for the same weight and style,
			// theirs is the one the site should use: the old one is not put back
			// over it.
			foreach ( $now[ $slug ]['files'] as $existing ) {
				$taken = $taken || ( ! $existing['stale'] && ! $gone['stale'] && $existing['weight'] === $gone['weight'] && $existing['italic'] === $gone['italic'] );
			}
		} else {
			$now[ $slug ] = array(
				'family' => $family,
				'files'  => array(),
			);
		}

		if ( ! $taken ) {
			$now[ $slug ]['files'][] = $gone;
			update_option( blueworx_design_uploaded_fonts_option(), $now, false );
		}

		return false;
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

	$failed = 0;
	$gone   = array();

	foreach ( (array) $remove as $pair ) {
		$pair = is_string( $pair ) ? explode( '|', $pair, 2 ) : array();

		// Asked twice, or for a file that is not listed: nothing to do, nothing to report.
		if ( 2 !== count( $pair ) || isset( $gone[ $pair[0] . '|' . $pair[1] ] ) ) {
			continue;
		}

		$gone[ $pair[0] . '|' . $pair[1] ] = true;
		$listed                            = blueworx_design_uploaded_fonts_list();
		$exists                            = false;

		if ( isset( $listed[ $pair[0] ] ) ) {
			foreach ( $listed[ $pair[0] ]['files'] as $existing ) {
				$exists = $exists || $existing['file'] === $pair[1];
			}
		}

		if ( ! $exists ) {
			continue;
		}

		if ( blueworx_design_font_remove( $pair[0], $pair[1] ) ) {
			++$count;
		} else {
			++$failed;
		}
	}

	if ( $count ) {
		$notice['removed'] = $count;
	}

	if ( $failed ) {
		$notice['error'] = __( 'A font file could not be deleted from the uploads folder, so it is still listed. Check that the folder can be written to, then remove it again.', 'blueworx-labs-wordpress' );
	}

	$code = isset( $upload['error'] ) && is_int( $upload['error'] ) ? $upload['error'] : UPLOAD_ERR_NO_FILE;

	if ( UPLOAD_ERR_NO_FILE === $code ) {
		return $notice;
	}

	$tmp         = isset( $upload['tmp_name'] ) && is_string( $upload['tmp_name'] ) ? $upload['tmp_name'] : '';
	$is_uploaded = null === $is_uploaded ? 'is_uploaded_file' : $is_uploaded;

	if ( UPLOAD_ERR_OK !== $code || '' === $tmp || ! call_user_func( $is_uploaded, $tmp ) ) {
		$notice['error'] = ( isset( $notice['error'] ) ? $notice['error'] . ' ' : '' ) . __( 'The font was not added.', 'blueworx-labs-wordpress' ) . ' ' . (
			in_array( $code, array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true )
				? __( 'That font file is too big for this server to take.', 'blueworx-labs-wordpress' )
				: __( 'The font file did not upload. Try again.', 'blueworx-labs-wordpress' )
		);

		return $notice;
	}

	$added = blueworx_design_font_add( $family, $weight, $italic, $tmp, isset( $upload['name'] ) && is_string( $upload['name'] ) ? $upload['name'] : '' );

	if ( is_wp_error( $added ) ) {
		$notice['error'] = ( isset( $notice['error'] ) ? $notice['error'] . ' ' : '' ) . ( 'cleanup' === $added->get_error_code() ? '' : __( 'The font was not added.', 'blueworx-labs-wordpress' ) . ' ' ) . $added->get_error_message();
	} else {
		$notice['added'] = $added;
	}

	return $notice;
}
