<?php
/**
 * Site design system: a site's own fonts.
 *
 * Uploaded font files are judged by what they are, kept in the site's uploads
 * folder (never the theme), offered on the Design screen beside the theme's
 * fonts, and loaded with their italic faces. Nothing here may reach Google.
 *
 * Run with: php tests/php/design-fonts-test.php
 *
 * @package BlueWorxLabs
 */

// A command-line script WordPress never loads: its stubs have to carry core's
// own unprefixed names, and its working variables are never seen by a site.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals

require __DIR__ . '/stubs.php';
require __DIR__ . '/font-fixtures.php';

define( 'BLUEWORX_LABS_URL', 'https://site.test/wp-content/themes/blueworx-labs-wordpress-theme/' );

// The uploads folder lives inside the (git-ignored) test folder, never outside the project.
$scratch = dirname( __DIR__, 2 ) . '/.wp-test/php-fonts-test-' . getmypid();
mkdir( $scratch . '/uploads', 0777, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- A scratch folder for this check only.

// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.

function absint( $value ) {
	return abs( (int) $value );
}

function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- The stub stands in for it.
}

function esc_url_raw( $url ) {
	return filter_var( $url, FILTER_SANITIZE_URL );
}

function current_user_can( $capability ) {
	return ! isset( $GLOBALS['cannot'] ) || ! in_array( $capability, $GLOBALS['cannot'], true );
}

function is_ssl() {
	return ! empty( $GLOBALS['ssl'] );
}

function set_url_scheme( $url, $scheme = null ) {
	return preg_replace( '#^[a-z]+://#i', $scheme . '://', $url );
}

function wp_upload_dir( $time = null, $create = true ) {
	return array(
		'basedir' => $GLOBALS['scratch'] . '/uploads',
		'baseurl' => isset( $GLOBALS['baseurl'] ) ? $GLOBALS['baseurl'] : 'https://site.test/wp-content/uploads',
		'error'   => false,
	);
}

function wp_mkdir_p( $dir ) {
	return is_dir( $dir ) || mkdir( $dir, 0777, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Stub.
}

function add_option( $key, $value = '', $deprecated = '', $autoload = 'yes' ) {
	if ( array_key_exists( $key, $GLOBALS['options'] ) ) {
		return false;
	}

	$GLOBALS['options'][ $key ] = $value;

	return true;
}

function delete_option( $key ) {
	unset( $GLOBALS['options'][ $key ] );

	return true;
}

function wp_cache_delete( $key, $group = '' ) {
	$GLOBALS['cache_deleted'][] = $group . ':' . $key;

	if ( 'options' === $group ) {
		unset( $GLOBALS['option_cache'][ $key ] );
	}

	return true;
}

font_fixture_setup();

function clean_dirsize_cache( $path ) {
	$GLOBALS['dirsize_cleaned'][] = basename( $path );
}

function wp_delete_file( $path ) {
	// A check can make something else happen while a file is being deleted.
	if ( isset( $GLOBALS['during_delete'] ) ) {
		call_user_func( $GLOBALS['during_delete'] );
	}

	if ( ! empty( $GLOBALS['delete_fails'] ) ) {
		return;
	}

	unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Stub.
}

// phpcs:enable Squiz.Commenting.FunctionComment.Missing

$GLOBALS['scratch'] = $scratch;

require dirname( __DIR__, 2 ) . '/includes/design/color.php';
require dirname( __DIR__, 2 ) . '/includes/design/fonts.php';
require dirname( __DIR__, 2 ) . '/includes/design/settings.php';
require dirname( __DIR__, 2 ) . '/includes/design/tokens.php';

/**
 * The files a pattern matches, or none.
 *
 * @param string $pattern A glob pattern.
 * @return string[]
 */
function files_matching( $pattern ) {
	$found = glob( $pattern );

	return false === $found ? array() : $found;
}

/**
 * Writes a pretend upload and returns its path.
 *
 * @param string $head First bytes.
 * @param string $name File name.
 * @return string Path.
 */
function font_upload( $head, $name = 'upload.bin' ) {
	$path = $GLOBALS['scratch'] . '/' . $name;
	file_put_contents( $path, font_fixture_bytes( $head ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Scratch file.
	return $path;
}

$dir = $scratch . '/uploads/blueworx-fonts';

/**
 * A full set of choices with some of them changed.
 *
 * @param array $changes Settings to change.
 * @return array
 */
function with_fonts( $changes ) {
	return array_merge( blueworx_design_defaults(), $changes );
}

// --- Nothing uploaded: the site is exactly as it was. ---
check( 'no uploads, no uploaded fonts', blueworx_design_uploaded_fonts(), array() );
check( 'no uploads, the same fonts on offer', array_keys( blueworx_design_fonts() ), array( 'sora', 'inter', 'jetbrains-mono', 'system', 'serif' ) );
check( 'the intro font starts as the body font', blueworx_design_defaults()['intro_font'], '' );
check( 'with nothing chosen the intro font is the body font', blueworx_design_tokens()['--font-intro'], blueworx_design_tokens()['--font-body'] );
check( 'the default look loads the same six faces', substr_count( blueworx_design_font_face_css( blueworx_design_defaults() ), '@font-face' ), 6 );

// --- Judging a file by what it is. ---
check( 'a woff2 is recognised', blueworx_design_font_detect( font_upload( 'wOF2' ) ), 'woff2' );
check( 'a woff is recognised', blueworx_design_font_detect( font_upload( 'wOFF' ) ), 'woff' );
check( 'a truetype font is recognised', blueworx_design_font_detect( font_upload( "\x00\x01\x00\x00" ) ), 'ttf' );
check( 'an opentype font is recognised', blueworx_design_font_detect( font_upload( 'OTTO' ) ), 'otf' );
check( 'a script is not a font', blueworx_design_font_detect( font_upload( '<?ph' ) ), '' );
check( 'an image is not a font', blueworx_design_font_detect( font_upload( "\x89PNG" ) ), '' );
check( 'a missing file is not a font', blueworx_design_font_detect( $scratch . '/nope.woff2' ), '' );

// --- Refusals. ---
$bad = blueworx_design_font_add( 'Evil', 400, false, font_upload( '<?ph' ), 'evil.woff2' );
check( 'a script renamed .woff2 is refused', is_wp_error( $bad ), true );
check( 'a refused file stores nothing', blueworx_design_uploaded_fonts_list(), array() );
check( 'a php file is refused by name', is_wp_error( blueworx_design_font_add( 'Evil', 400, false, font_upload( 'wOF2' ), 'evil.php' ) ), true );
check( 'a name with nothing usable is refused', is_wp_error( blueworx_design_font_add( '!!!', 400, false, font_upload( 'wOF2' ), 'a.woff2' ) ), true );
check( 'a weight that is not one is refused', is_wp_error( blueworx_design_font_add( 'Aero', 450, false, font_upload( 'wOF2' ), 'a.woff2' ) ), true );
check( 'no folder was made for refused files', is_dir( $dir ), false );

// --- Adding fonts. ---
$added = blueworx_design_font_add( 'Aero Matics', 700, false, font_upload( 'wOF2' ), 'AeroMatics-Bold.woff2' );
check( 'a good font is added', $added, 'Aero Matics' );
check( 'the files are in the uploads folder, not the theme', is_dir( $dir ), true );
check( 'the folder is not listable', is_file( $dir . '/index.php' ), true );

$list = blueworx_design_uploaded_fonts_list();
check( 'the family is listed', array_keys( $list ), array( 'aero-matics' ) );
$stored = $list['aero-matics']['files'][0];
check( 'the file sits in the fonts folder', is_file( $dir . '/' . $stored['file'] ), true );
check( 'the file name has the right extension', substr( $stored['file'], -6 ), '.woff2' );
check( 'the weight is kept', $stored['weight'], 700 );

blueworx_design_font_add( 'Aero Matics', 700, true, font_upload( 'wOFF' ), 'AeroMatics-BoldItalic.woff' );
blueworx_design_font_add( 'Aero Matics', 400, false, font_upload( "\x00\x01\x00\x00" ), 'regular.ttf' );
blueworx_design_font_add( 'Rubik', 400, false, font_upload( 'wOF2' ), 'rubik.woff2' );

$fonts = blueworx_design_fonts();
check( 'uploaded fonts join the list', array_keys( $fonts ), array( 'sora', 'inter', 'jetbrains-mono', 'system', 'serif', 'upload-aero-matics', 'upload-rubik' ) );
check( 'an uploaded font has a name to show', $fonts['upload-aero-matics']['label'], 'Aero Matics' );
check( 'upright files are by weight', array_keys( $fonts['upload-aero-matics']['files'] ), array( 400, 700 ) );
check( 'italic files are by weight', array_keys( $fonts['upload-aero-matics']['italic_files'] ), array( 700 ) );
check( 'the files load from the site\'s uploads, not the theme', 0 === strpos( $fonts['upload-rubik']['files'][400], 'https://site.test/wp-content/uploads/blueworx-fonts/rubik-400-' ), true );
check( 'a font from the theme has no italic files', $fonts['sora']['italic_files'], array() );

// --- Choosing them, headings, body and intro. ---
$clean = blueworx_design_sanitize(
	array(
		'heading_font' => 'upload-aero-matics',
		'body_font'    => 'upload-rubik',
		'intro_font'   => 'upload-aero-matics',
	)
);
check( 'an uploaded font can be the heading font', $clean['heading_font'], 'upload-aero-matics' );
check( 'an uploaded font can be the body font', $clean['body_font'], 'upload-rubik' );
check( 'an uploaded font can be the intro font', $clean['intro_font'], 'upload-aero-matics' );
check( 'an unknown intro font is dropped', blueworx_design_sanitize( array( 'intro_font' => 'comic' ) )['intro_font'], '' );

$t = blueworx_design_tokens( $clean );
check( 'the heading follows the upload', 0 === strpos( $t['--font-heading'], '"Aero Matics"' ), true );
check( 'the body follows the upload', 0 === strpos( $t['--font-body'], '"Rubik"' ), true );
check( 'the intro text follows the upload', 0 === strpos( $t['--font-intro'], '"Aero Matics"' ), true );
check( 'the label font is the body font until picked', $t['--font-label'], $t['--font-body'] );

// --- Loading them: first-party files only, italic included. ---
$css = blueworx_design_font_face_css( $clean );
check( 'every face is declared', substr_count( $css, '@font-face' ), 4 );
check( 'the italic face is declared italic', 1, substr_count( $css, 'font-style:italic;font-weight:700' ) );
check( 'upright faces are declared normal', 3, substr_count( $css, 'font-style:normal' ) );
check( 'a woff gets its own format', false !== strpos( $css, 'format("woff")' ), true );
check( 'a truetype file gets its own format', false !== strpos( $css, 'format("truetype")' ), true );
check( 'a woff2 gets its own format', false !== strpos( $css, 'format("woff2")' ), true );
check( 'nothing is requested from Google', preg_match( '/google|gstatic/i', $css . blueworx_design_css( $clean ) ), 0 );
check( 'the font files do not come from the theme', false === strpos( $css, 'wordpress-theme/' ), true );

// --- Replacing a file. ---
$before = $stored['file'];
blueworx_design_font_add( 'Aero Matics', 700, false, font_upload( 'wOF2' ), 'again.woff2' );
$files = blueworx_design_uploaded_fonts_list()['aero-matics']['files'];
check( 'a new file for the same weight replaces the old', count( $files ), 3 );
check( 'the replaced file is deleted', is_file( $dir . '/' . $before ), false );

// --- A stored list that was tampered with. ---
$GLOBALS['options']['blueworx_design_uploaded_fonts']['evil'] = array(
	'family' => 'Evil;}</style>',
	'files'  => array(
		array(
			'file'   => '../../wp-config.php',
			'weight' => 400,
		),
		array(
			'file'   => 'a/b.woff2',
			'weight' => 400,
		),
		array(
			'file'   => 'fine.woff2',
			'weight' => 123,
		),
	),
);
check( 'tampered entries are dropped', array_keys( blueworx_design_uploaded_fonts_list() ), array( 'aero-matics', 'rubik' ) );

// --- Removing. ---
$rubik = blueworx_design_uploaded_fonts_list()['rubik']['files'][0]['file'];
check( 'a font file is removed', blueworx_design_font_remove( 'rubik', $rubik ), true );
check( 'its file is deleted', is_file( $dir . '/' . $rubik ), false );
check( 'a family with no files left goes', array_keys( blueworx_design_uploaded_fonts_list() ), array( 'aero-matics' ) );
check( 'removing what is not there does nothing', blueworx_design_font_remove( 'rubik', $rubik )->get_error_code(), 'missing' );
check( 'a path cannot be removed', is_wp_error( blueworx_design_font_remove( 'aero-matics', '../../x.woff2' ) ), true );
check( 'a removed font is no longer chosen', blueworx_design_sanitize( array( 'body_font' => 'upload-rubik' ) )['body_font'], 'inter' );

// --- A family with only italic files cannot be chosen. ---
blueworx_design_font_add( 'Slanted', 400, true, font_upload( 'wOF2' ), 's.woff2' );
check( 'an italic-only family is not on offer', isset( blueworx_design_fonts()['upload-slanted'] ), false );
check( 'an italic-only family cannot be chosen', blueworx_design_sanitize( array( 'body_font' => 'upload-slanted' ) )['body_font'], 'inter' );
check( 'but it is still listed so it can be removed', isset( blueworx_design_uploaded_fonts_list()['slanted'] ), true );
blueworx_design_font_add( 'Slanted', 400, false, font_upload( 'wOF2' ), 's2.woff2' );
check( 'with an upright file it can be chosen', blueworx_design_sanitize( array( 'body_font' => 'upload-slanted' ) )['body_font'], 'upload-slanted' );
$slanted = blueworx_design_uploaded_fonts_list()['slanted']['files'];
foreach ( $slanted as $file ) {
	if ( ! $file['italic'] ) {
		blueworx_design_font_remove( 'slanted', $file['file'] );
	}
}
check( 'removing the upright files takes it off offer again', isset( blueworx_design_fonts()['upload-slanted'] ), false );
check( 'and a choice that used it falls back', blueworx_design_sanitize( array( 'body_font' => 'upload-slanted' ) )['body_font'], 'inter' );
foreach ( blueworx_design_uploaded_fonts_list()['slanted']['files'] as $file ) {
	blueworx_design_font_remove( 'slanted', $file['file'] );
}

// --- The limit on files. ---
$full = array();
$max  = blueworx_design_font_max_files();
for ( $i = 0; $i < $max; $i++ ) {
	$full[ 'f' . $i ] = array(
		'family' => 'F' . $i,
		'files'  => array(
			array(
				'file'   => 'f' . $i . '-400.woff2',
				'weight' => 400,
				'italic' => false,
			),
		),
	);
}
$before = $GLOBALS['options']['blueworx_design_uploaded_fonts'];
$GLOBALS['options']['blueworx_design_uploaded_fonts'] = $full;
$over = blueworx_design_font_add( 'Brand New', 400, false, font_upload( 'wOF2' ), 'n.woff2' );
check( 'at the limit a new file is refused', is_wp_error( $over ), true );
check( 'at the limit a file for a weight already held is taken', is_wp_error( blueworx_design_font_add( 'F7', 400, false, font_upload( 'wOF2' ), 'r.woff2' ) ), false );
check(
	'replacing keeps the count',
	array_sum(
		array_map(
			function ( $e ) {
				return count( $e['files'] );
			},
			blueworx_design_uploaded_fonts_list()
		)
	),
	blueworx_design_font_max_files()
);
check( 'at the limit an italic of a held family is a new file and is refused', is_wp_error( blueworx_design_font_add( 'F7', 400, true, font_upload( 'wOF2' ), 'i.woff2' ) ), true );
$GLOBALS['options']['blueworx_design_uploaded_fonts'] = $before;
foreach ( files_matching( $dir . '/f7-*' ) as $file ) {
	unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Scratch file.
}

// --- What a save of the Design screen asks of the fonts. ---
$yes = function () {
	return true;
};
$no  = function () {
	return false;
};
$up  = function ( $head, $name, $code = 0 ) {
	return array(
		'name'     => $name,
		'tmp_name' => font_upload( $head ),
		'error'    => $code,
	);
};
check( 'nothing asked, nothing said', blueworx_design_fonts_apply( array(), array( 'error' => UPLOAD_ERR_NO_FILE ), '', 0, false, $yes ), array() );
check( 'no upload array, nothing said', blueworx_design_fonts_apply( array(), array(), '', 0, false, $yes ), array() );
$res = blueworx_design_fonts_apply( array(), $up( 'wOF2', 'x.woff2' ), 'Via Save', 500, true, $yes );
check( 'an upload is added', $res, array( 'added' => 'Via Save' ) );
check( 'with the weight and style asked', array( blueworx_design_uploaded_fonts_list()['via-save']['files'][0]['weight'], blueworx_design_uploaded_fonts_list()['via-save']['files'][0]['italic'] ), array( 500, true ) );
$res = blueworx_design_fonts_apply( array(), $up( 'wOF2', 'x.woff2' ), 'Other', 400, false, $no );
check( 'a file PHP did not receive is refused', isset( $res['error'] ) && ! isset( $res['added'] ), true );
check( 'and is not stored', isset( blueworx_design_uploaded_fonts_list()['other'] ), false );
$res = blueworx_design_fonts_apply( array(), array( 'error' => UPLOAD_ERR_INI_SIZE ), 'Other', 400, false, $yes );
check( 'a file too big for the server says so', false !== strpos( $res['error'], 'too big' ), true );
$res = blueworx_design_fonts_apply(
	array(),
	array(
		'error'    => UPLOAD_ERR_PARTIAL,
		'tmp_name' => '',
	),
	'Other',
	400,
	false,
	$yes
);
check( 'a broken upload says to try again', false !== strpos( $res['error'], 'did not upload' ), true );
$res = blueworx_design_fonts_apply( array(), $up( '<?ph', 'x.woff2' ), 'Other', 400, false, $yes );
check( 'a file that is not a font gives the reason', false !== strpos( $res['error'], 'not a font' ), true );
$file = blueworx_design_uploaded_fonts_list()['via-save']['files'][0]['file'];
$res  = blueworx_design_fonts_apply( array( 'via-save|' . $file, 'via-save|' . $file, 'nope|x.woff2', 'bad', array( 'x' ) ), array( 'error' => UPLOAD_ERR_NO_FILE ), '', 0, false, $yes );
check( 'a ticked file is removed, once, and junk is ignored', $res, array( 'removed' => 1 ) );
check( 'the family went with its last file', isset( blueworx_design_uploaded_fonts_list()['via-save'] ), false );
$res  = blueworx_design_fonts_apply( array(), $up( 'wOF2', 'y.woff2' ), 'Both', 400, false, $yes );
$file = blueworx_design_uploaded_fonts_list()['both']['files'][0]['file'];
$res  = blueworx_design_fonts_apply( array( 'both|' . $file ), $up( 'wOF2', 'z.woff2' ), 'Both', 700, false, $yes );
check(
	'removing and adding in one save says both',
	$res,
	array(
		'removed' => 1,
		'added'   => 'Both',
	)
);

// --- Truncated and damaged files. ---
$good = font_fixture_bytes( 'wOF2' );
$cut  = $scratch . '/cut.woff2';
file_put_contents( $cut, substr( $good, 0, 70 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Scratch file.
check( 'a cut-short woff2 is not a font', blueworx_design_font_detect( $cut ), '' );
foreach ( array(
	'wOFF'             => 'woff',
	"\x00\x01\x00\x00" => 'ttf',
	'OTTO'             => 'otf',
) as $sig => $label ) {
	file_put_contents( $cut, substr( font_fixture_bytes( $sig ), 0, 50 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Scratch file.
	check( "a cut-short $label is not a font", blueworx_design_font_detect( $cut ), '' );
}
file_put_contents( $cut, 'wOF2' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Scratch file.
check( 'four bytes are not a font', blueworx_design_font_detect( $cut ), '' );

blueworx_design_font_add( 'Keep Me', 400, false, font_upload( 'wOF2' ), 'k.woff2' );
$keep = blueworx_design_uploaded_fonts_list()['keep-me']['files'][0]['file'];
file_put_contents( $cut, substr( $good, 0, 70 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Scratch file.
$res = blueworx_design_font_add( 'Keep Me', 400, false, $cut, 'k2.woff2' );
check( 'a damaged file is refused with its own message', is_wp_error( $res ) && 'damaged' === $res->get_error_code(), true );
check( 'the working file it would have replaced is untouched', array( is_file( $dir . '/' . $keep ), blueworx_design_uploaded_fonts_list()['keep-me']['files'][0]['file'] ), array( true, $keep ) );

// --- A list that cannot be saved. ---
$GLOBALS['update_option_fails'] = true;
$res                            = blueworx_design_font_add( 'Keep Me', 400, false, font_upload( 'wOF2' ), 'k3.woff2' );
unset( $GLOBALS['update_option_fails'] );
check( 'a failed save is reported', is_wp_error( $res ) && 'save' === $res->get_error_code(), true );
check( 'the old file is kept when the list could not be saved', is_file( $dir . '/' . $keep ), true );
check( 'and no copy of the new one is left behind', count( glob( $dir . '/keep-me-*' ) ), 1 );

// --- A file that cannot be deleted stays listed. ---
$GLOBALS['delete_fails'] = true;
check( 'removing a file that cannot be deleted fails, saying so', blueworx_design_font_remove( 'keep-me', $keep )->get_error_code(), 'delete' );
check( 'and it stays listed so it can be tried again', isset( blueworx_design_uploaded_fonts_list()['keep-me'] ), true );
$res = blueworx_design_fonts_apply( array( 'keep-me|' . $keep ), array( 'error' => UPLOAD_ERR_NO_FILE ), '', 0, false, $yes );
check( 'the save says it could not delete it', isset( $res['error'] ) && ! isset( $res['removed'] ), true );
unset( $GLOBALS['delete_fails'] );
check( 'tried again, it goes', blueworx_design_font_remove( 'keep-me', $keep ), true );

// --- A rollback keeps what someone else saved meanwhile. ---
blueworx_design_font_add( 'Mine', 400, false, font_upload( 'wOF2' ), 'm.woff2' );
$mine                     = blueworx_design_uploaded_fonts_list()['mine']['files'][0]['file'];
$GLOBALS['delete_fails']  = true;
$GLOBALS['during_delete'] = function () {
	unset( $GLOBALS['during_delete'] );
	// Someone who got in while the lock was not held, as after a lock taken over as stale.
	blueworx_design_fonts_unlock();
	blueworx_design_font_add( 'Theirs', 400, false, font_upload( 'wOF2', 'theirs.bin' ), 't.woff2' );
	blueworx_design_fonts_lock();
};
check( 'a removal that cannot delete the file fails', is_wp_error( blueworx_design_font_remove( 'mine', $mine ) ), true );
unset( $GLOBALS['delete_fails'] );
check( 'the list is read afresh before a failed removal is put back', in_array( 'options:blueworx_design_uploaded_fonts', $GLOBALS['cache_deleted'], true ), true );
check( 'the font whose file would not go is listed again', isset( blueworx_design_uploaded_fonts_list()['mine'] ), true );
check( 'and the font added by someone else in the meantime is still there', isset( blueworx_design_uploaded_fonts_list()['theirs'] ), true );
blueworx_design_font_remove( 'mine', $mine );

// If someone uploads the same weight and style while the old file will not delete, theirs stays.
blueworx_design_font_add( 'Mine', 400, false, font_upload( 'wOF2' ), 'm.woff2' );
$mine                     = blueworx_design_uploaded_fonts_list()['mine']['files'][0]['file'];
$GLOBALS['delete_fails']  = true;
$GLOBALS['during_delete'] = function () {
	unset( $GLOBALS['during_delete'] );
	blueworx_design_fonts_unlock();
	blueworx_design_font_add( 'Mine', 400, false, font_upload( 'wOF2', 'newer.bin' ), 'newer.woff2' );
	blueworx_design_fonts_lock();
};
blueworx_design_font_remove( 'mine', $mine );
unset( $GLOBALS['delete_fails'] );
$now = blueworx_design_uploaded_fonts_list()['mine']['files'];
check( 'a newer file for the same weight stays the one in use', array( count( $now ), $now[0]['file'] === $mine, $now[0]['stale'] ), array( 2, false, false ) );
check( 'and the old one that would not delete is still listed, as an old copy', array( $now[1]['file'], $now[1]['stale'] ), array( $mine, true ) );
check( 'so it is not served', false === strpos( implode( ' ', blueworx_design_fonts()['upload-mine']['files'] ), $mine ), true );
blueworx_design_font_remove( 'mine', $now[1]['file'] );
blueworx_design_font_remove( 'mine', $now[0]['file'] );
blueworx_design_font_remove( 'theirs', blueworx_design_uploaded_fonts_list()['theirs']['files'][0]['file'] );

// --- Changes take turns. ---
check( 'the lock is let go after a font is added', array_key_exists( 'blueworx_design_fonts_lock', $GLOBALS['options'] ), false );
$GLOBALS['options']['blueworx_design_fonts_lock']          = time();
$GLOBALS['filters']['blueworx_design_fonts_lock_attempts'] = function () {
	return 2;
};
$res = blueworx_design_font_add( 'Waiting', 400, false, font_upload( 'wOF2' ), 'w.woff2' );
check( 'while someone else is changing the fonts, a change asks to try again', is_wp_error( $res ) && 'busy' === $res->get_error_code(), true );
check( 'and a removal does not go ahead, saying why', blueworx_design_font_remove( 'aero-matics', blueworx_design_uploaded_fonts_list()['aero-matics']['files'][0]['file'] )->get_error_code(), 'busy' );
$GLOBALS['options']['blueworx_design_fonts_lock'] = time() - 100;
check( 'a lock left behind by a request that died is taken over', is_wp_error( blueworx_design_font_add( 'Waiting', 400, false, font_upload( 'wOF2' ), 'w.woff2' ) ), false );
unset( $GLOBALS['filters']['blueworx_design_fonts_lock_attempts'] );
check( 'and let go again', array_key_exists( 'blueworx_design_fonts_lock', $GLOBALS['options'] ), false );
blueworx_design_font_remove( 'waiting', blueworx_design_uploaded_fonts_list()['waiting']['files'][0]['file'] );

// --- An old file that will not delete stays visible. ---
blueworx_design_font_add( 'Replaced', 400, false, font_upload( 'wOF2' ), 'r.woff2' );
$old                     = blueworx_design_uploaded_fonts_list()['replaced']['files'][0]['file'];
$GLOBALS['delete_fails'] = true;
$res                     = blueworx_design_font_add( 'Replaced', 400, false, font_upload( 'wOF2' ), 'r2.woff2' );
unset( $GLOBALS['delete_fails'] );
check( 'a replacement whose old file will not delete says so', is_wp_error( $res ) && 'cleanup' === $res->get_error_code(), true );
$held = blueworx_design_uploaded_fonts_list()['replaced']['files'];
check( 'the old file is still listed, as an old copy', array( count( $held ), $held[1]['file'], $held[1]['stale'] ), array( 2, $old, true ) );
check( 'only the new file is served', count( blueworx_design_fonts()['upload-replaced']['files'] ), 1 );
check( 'and it is not the old one', false === strpos( blueworx_design_fonts()['upload-replaced']['files'][400], $old ), true );
check( 'the old copy can be removed when the folder allows it', blueworx_design_font_remove( 'replaced', $old ), true );
check( 'leaving the new file', count( blueworx_design_uploaded_fonts_list()['replaced']['files'] ), 1 );
blueworx_design_font_remove( 'replaced', blueworx_design_uploaded_fonts_list()['replaced']['files'][0]['file'] );

// --- Who may upload, and the site's own upload rules. ---
$GLOBALS['cannot'] = array( 'upload_files' );
$res               = blueworx_design_font_add( 'Nope', 400, false, font_upload( 'wOF2' ), 'n.woff2' );
unset( $GLOBALS['cannot'] );
check( 'someone who may not upload files cannot add a font', is_wp_error( $res ) && 'cap' === $res->get_error_code(), true );
$GLOBALS['filters']['wp_handle_upload_prefilter'] = function ( $file ) {
	$file['error'] = 'Not enough space left on this site.';
	return $file;
};
$res = blueworx_design_font_add( 'Nope', 400, false, font_upload( 'wOF2' ), 'n.woff2' );
unset( $GLOBALS['filters']['wp_handle_upload_prefilter'] );
check( 'the site\'s upload rules can refuse a font, with their reason', is_wp_error( $res ) ? $res->get_error_message() : '', 'Not enough space left on this site.' );
check( 'nothing is stored for a refused upload', isset( blueworx_design_uploaded_fonts_list()['nope'] ), false );

// --- A name that is only digits. ---
check( 'a numeric name is added', blueworx_design_font_add( '3270', 400, false, font_upload( 'wOF2' ), 'd.woff2' ), '3270' );
check( 'and read back', isset( blueworx_design_uploaded_fonts_list()['3270'] ), true );
check( 'and offered', isset( blueworx_design_fonts()['upload-3270'] ), true );
$digits = blueworx_design_uploaded_fonts_list()['3270']['files'][0]['file'];
check( 'and can be removed', blueworx_design_font_remove( '3270', $digits ), true );
check( 'with its family gone', isset( blueworx_design_uploaded_fonts_list()['3270'] ), false );

// --- An upload that shares a family name with another font. ---
blueworx_design_font_add( 'Inter', 400, false, font_upload( 'wOF2' ), 'i.woff2' );
$all = blueworx_design_fonts();
check( 'the upload keeps its label', $all['upload-inter']['label'], 'Inter' );
check( 'the upload is told apart from the built-in family in the browser', $all['upload-inter']['family'], 'Inter Uploaded' );
check( 'and in its stack', 0 === strpos( $all['upload-inter']['stack'], '"Inter Uploaded"' ), true );
check( 'the built-in Inter is unchanged', $all['inter']['family'], 'Inter' );
$both = blueworx_design_font_face_css( with_fonts( array( 'heading_font' => 'upload-inter' ) ) );
check( 'the page declares the upload under its own name', false !== strpos( $both, 'font-family:"Inter Uploaded"' ), true );
check( 'and the built-in under its own', false !== strpos( $both, 'font-family:"Inter"' ), true );
$GLOBALS['filters']['blueworx_design_fonts'] = function ( $fonts ) {
	$fonts['plugin-syne'] = array(
		'label'  => 'Syne',
		'family' => 'syne',
		'stack'  => '"syne", sans-serif',
		'files'  => array( 400 => 'https://club.test/s.woff2' ),
	);
	return $fonts;
};
blueworx_design_font_add( 'Syne', 400, false, font_upload( 'wOF2' ), 's.woff2' );
check( 'a plugin font with the same name in another case is told apart too', blueworx_design_fonts()['upload-syne']['family'], 'Syne Uploaded' );
unset( $GLOBALS['filters']['blueworx_design_fonts'] );
check( 'with no other font of that name, the upload keeps it', blueworx_design_fonts()['upload-syne']['family'], 'Syne' );

// --- Names that would be mixed up. ---
blueworx_design_font_add( 'Aero Matics', 700, false, font_upload( 'wOF2' ), 'a.woff2' );
$held = count( blueworx_design_uploaded_fonts_list()['aero-matics']['files'] );
$res  = blueworx_design_font_add( 'Aero-Matics', 700, false, font_upload( 'wOF2' ), 'a.woff2' );
check( 'a name that shares a slug with another is refused, naming the other', is_wp_error( $res ) && 'name' === $res->get_error_code() && false !== strpos( $res->get_error_message(), 'Aero Matics' ), true );
check( 'so the first font is untouched', count( blueworx_design_uploaded_fonts_list()['aero-matics']['files'] ), $held );
check( 'the same name in another case adds to it', is_wp_error( blueworx_design_font_add( 'AERO MATICS', 400, false, font_upload( 'wOF2' ), 'a.woff2' ) ), false );

// --- Browser names stay unique among uploads too. ---
blueworx_design_font_add( 'Inter Uploaded', 400, false, font_upload( 'wOF2' ), 'u.woff2' );
$names = array_column( blueworx_design_fonts(), 'family' );
$lc    = array_map( 'strtolower', array_filter( $names ) );
check( 'an upload named like a built-in and another upload still get different browser names', array_diff_key( $lc, array_unique( $lc ) ), array() );
check( 'the upload that does not clash keeps its name', blueworx_design_fonts()['upload-inter-uploaded']['family'], 'Inter Uploaded' );
check( 'the one that does is moved on to a free name', blueworx_design_fonts()['upload-inter']['family'], 'Inter Uploaded Uploaded' );

// --- Secure pages. ---
$GLOBALS['baseurl'] = 'http://site.test/wp-content/uploads';
check( 'on a plain page an http uploads address is left alone', 0 === strpos( blueworx_design_fonts()['upload-rubik']['files'][400] ?? blueworx_design_fonts()['upload-aero-matics']['files'][400], 'http://' ), true );
$GLOBALS['ssl'] = true;
check( 'on a secure page the font is asked for over https', 0 === strpos( blueworx_design_fonts()['upload-aero-matics']['files'][400], 'https://' ), true );
unset( $GLOBALS['ssl'], $GLOBALS['baseurl'] );

// --- WordPress's storage count. ---
$GLOBALS['dirsize_cleaned'] = array();
blueworx_design_font_add( 'Counted', 400, false, font_upload( 'wOF2' ), 'c.woff2' );
check( 'adding a font tells WordPress the folder changed', count( $GLOBALS['dirsize_cleaned'] ), 1 );
$counted = blueworx_design_uploaded_fonts_list()['counted']['files'][0]['file'];
blueworx_design_font_remove( 'counted', $counted );
check( 'and so does removing one', count( $GLOBALS['dirsize_cleaned'] ), 2 );

// --- A removal whose list cannot be saved leaves the font whole. ---
blueworx_design_font_add( 'Stays', 400, false, font_upload( 'wOF2' ), 's.woff2' );
$stays                          = blueworx_design_uploaded_fonts_list()['stays']['files'][0]['file'];
$GLOBALS['update_option_fails'] = true;
$res                            = blueworx_design_font_remove( 'stays', $stays );
unset( $GLOBALS['update_option_fails'] );
check( 'a removal that cannot be saved fails', is_wp_error( $res ) ? $res->get_error_code() : $res, 'save' );
check( 'and the file is still there', is_file( $dir . '/' . $stays ), true );
check( 'and still listed', isset( blueworx_design_uploaded_fonts_list()['stays'] ), true );

// --- A woff2 whose own header does not add up. ---
$broken = font_fixture_bytes( 'wOF2' );
file_put_contents( $cut, substr( $broken, 0, 20 ) . pack( 'N', 9999999 ) . substr( $broken, 24 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Scratch file.
check( 'a woff2 whose data runs past its end is not a font', blueworx_design_font_detect( $cut ), '' );

// --- A woff2 damaged in the middle is refused by the server. ---
blueworx_design_font_add( 'Whole', 400, false, font_upload( 'wOF2' ), 'w.woff2' );
$whole   = blueworx_design_uploaded_fonts_list()['whole']['files'][0]['file'];
$damaged = font_fixture_bytes( 'wOF2' );
file_put_contents( $cut, substr( $damaged, 0, 50 ) . str_repeat( "\0", strlen( $damaged ) - 50 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Scratch file.
check( 'a woff2 damaged in the middle keeps its length and header', blueworx_design_font_detect( $cut ), 'woff2' );
check( 'but does not unpack', blueworx_design_font_woff2_unpacks( $cut ), false );
$res = blueworx_design_font_add( 'Whole', 400, false, $cut, 'd.woff2' );
check( 'so the server refuses it', is_wp_error( $res ) ? $res->get_error_code() : $res, 'damaged' );
check( 'and the working file stays in use', array( is_file( $dir . '/' . $whole ), blueworx_design_uploaded_fonts_list()['whole']['files'][0]['file'] ), array( true, $whole ) );
file_put_contents( $cut, substr( $damaged, 0, 49 ) . "\x41" . substr( $damaged, 50 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Scratch file.
check( 'a woff2 whose tables unpack to the wrong size is refused', blueworx_design_font_woff2_unpacks( $cut ), false );
check( 'a whole woff2 unpacks', blueworx_design_font_woff2_unpacks( font_upload( 'wOF2' ) ), true );

// A server without brotli takes a woff2 only with the browser's checksum of that very file.
$GLOBALS['filters']['blueworx_design_font_brotli'] = function () {
	return null;
};
$file = font_upload( 'wOF2' );
check( 'without brotli the server cannot tell', blueworx_design_font_woff2_unpacks( $file ), null );
$res = blueworx_design_font_add( 'Whole', 400, false, $file, 'n.woff2' );
check( 'so a woff2 the browser did not check is refused', is_wp_error( $res ) ? $res->get_error_code() : $res, 'unchecked' );
$res = blueworx_design_font_add( 'Whole', 400, false, $file, 'n.woff2', '00000000' );
check( 'and so is one whose checksum is for another file', is_wp_error( $res ) ? $res->get_error_code() : $res, 'unchecked' );
check( 'the working file is still the one in use', blueworx_design_uploaded_fonts_list()['whole']['files'][0]['file'], $whole );
$res = blueworx_design_fonts_apply(
	array(),
	array(
		'name'     => 'ok.woff2',
		'tmp_name' => $file,
		'error'    => 0,
		'checked'  => strtoupper( hash_file( 'crc32b', $file ) ),
	),
	'Whole',
	400,
	false,
	$yes
);
check( 'one the browser read, with its checksum, is taken', $res, array( 'added' => 'Whole' ) );
check( 'other font types need no checksum', is_wp_error( blueworx_design_font_add( 'Whole', 700, false, font_upload( 'wOFF' ), 'b.woff' ) ), false );
$GLOBALS['filters']['blueworx_design_font_brotli'] = function () {
	return 'font_fixture_brotli';
};
foreach ( blueworx_design_uploaded_fonts_list()['whole']['files'] as $file ) {
	blueworx_design_font_remove( 'whole', $file['file'] );
}

// --- The list is read again once the lock is held. ---
blueworx_design_font_add( 'Cached', 400, false, font_upload( 'wOF2' ), 'c.woff2' );
$cached = blueworx_design_uploaded_fonts_list()['cached']['files'][0]['file'];
// This request read the list earlier, then another administrator added a font.
$GLOBALS['option_cache'] = array( 'blueworx_design_uploaded_fonts' => $GLOBALS['options']['blueworx_design_uploaded_fonts'] );
$GLOBALS['options']['blueworx_design_uploaded_fonts']['other-admin'] = array(
	'family' => 'Other Admin',
	'files'  => array(
		array(
			'file'   => 'other-admin-400-abc.woff2',
			'weight' => 400,
			'italic' => false,
		),
	),
);
check( 'a removal goes ahead', blueworx_design_font_remove( 'cached', $cached ), true );
check( 'and keeps the font someone else added after this request read the list', isset( $GLOBALS['options']['blueworx_design_uploaded_fonts']['other-admin'] ), true );
$GLOBALS['option_cache'] = array( 'blueworx_design_uploaded_fonts' => array() );
blueworx_design_font_add( 'Cached', 400, false, font_upload( 'wOF2' ), 'c.woff2' );
check( 'so does an upload', isset( $GLOBALS['options']['blueworx_design_uploaded_fonts']['other-admin'] ), true );
unset( $GLOBALS['option_cache'], $GLOBALS['options']['blueworx_design_uploaded_fonts']['other-admin'] );
blueworx_design_font_remove( 'cached', blueworx_design_uploaded_fonts_list()['cached']['files'][0]['file'] );

// --- Only one request holds the lock. ---
$GLOBALS['filters']['blueworx_design_fonts_lock_attempts'] = function () {
	return 2;
};

$GLOBALS['options']['blueworx_design_fonts_lock'] = time() . ':theirs';
check( 'a lock someone else holds is not taken', blueworx_design_fonts_lock(), false );
check( 'and is left as it was', $GLOBALS['options']['blueworx_design_fonts_lock'], time() . ':theirs' );
unset( $GLOBALS['options']['blueworx_design_fonts_lock'] );
blueworx_design_fonts_lock();
// This request ran so long that another took the lock over.
$GLOBALS['options']['blueworx_design_fonts_lock'] = time() . ':newer';
blueworx_design_fonts_unlock();
check( 'letting go never clears a newer request\'s lock', $GLOBALS['options']['blueworx_design_fonts_lock'], time() . ':newer' );
// Two requests find the same stale lock; the other clears it and takes the lock first.
$GLOBALS['options']['blueworx_design_fonts_lock'] = ( time() - 100 ) . ':dead';
$GLOBALS['after_lock_read']                       = function () {
	unset( $GLOBALS['after_lock_read'] );
	$GLOBALS['options']['blueworx_design_fonts_lock'] = time() . ':first';
};
check( 'a stale lock someone else has just taken over is not taken again', blueworx_design_fonts_lock(), false );
check( 'and theirs stays', $GLOBALS['options']['blueworx_design_fonts_lock'], time() . ':first' );
unset( $GLOBALS['options']['blueworx_design_fonts_lock'] );

// --- A blocked removal says why. ---
blueworx_design_font_add( 'Blocked', 400, false, font_upload( 'wOF2' ), 'b.woff2' );
$blocked = blueworx_design_uploaded_fonts_list()['blocked']['files'][0]['file'];
$GLOBALS['options']['blueworx_design_fonts_lock'] = time() . ':theirs';

$res = blueworx_design_fonts_apply( array( 'blocked|' . $blocked ), array( 'error' => UPLOAD_ERR_NO_FILE ), '', 0, false, $yes );
unset( $GLOBALS['options']['blueworx_design_fonts_lock'], $GLOBALS['filters']['blueworx_design_fonts_lock_attempts'] );
check( 'a removal blocked by another change says so', false !== strpos( $res['error'], 'Another change to the fonts' ), true );
check( 'and does not blame the folder', false === strpos( $res['error'], 'folder' ), true );
check( 'nothing was removed', isset( blueworx_design_uploaded_fonts_list()['blocked'] ), true );

// --- A file that will not delete and cannot be listed again is named. ---
$GLOBALS['delete_fails']  = true;
$GLOBALS['during_delete'] = function () {
	unset( $GLOBALS['during_delete'] );
	$GLOBALS['update_option_fails'] = true;
};

$res = blueworx_design_font_remove( 'blocked', $blocked );
unset( $GLOBALS['update_option_fails'] );
check( 'a removal that can neither delete nor relist says so', is_wp_error( $res ) ? $res->get_error_code() : $res, 'lost' );
check( 'naming the file left in the folder', false !== strpos( $res->get_error_message(), $blocked ), true );
$GLOBALS['options']['blueworx_design_uploaded_fonts']['blocked'] = array(
	'family' => 'Blocked',
	'files'  => array(
		array(
			'file'   => $blocked,
			'weight' => 400,
			'italic' => false,
		),
	),
);

$GLOBALS['during_delete'] = function () {
	unset( $GLOBALS['during_delete'] );
	$GLOBALS['update_option_fails'] = true;
};

$res = blueworx_design_font_add( 'Blocked', 400, false, font_upload( 'wOF2' ), 'b2.woff2' );
unset( $GLOBALS['update_option_fails'], $GLOBALS['delete_fails'] );
check( 'a replacement whose old file can neither go nor be listed says so', is_wp_error( $res ) ? $res->get_error_code() : $res, 'cleanup' );
check( 'without claiming the old file is listed', array( false !== strpos( $res->get_error_message(), $blocked ), false === strpos( $res->get_error_message(), 'It is listed' ) ), array( true, true ) );
foreach ( blueworx_design_uploaded_fonts_list()['blocked']['files'] as $file ) {
	blueworx_design_font_remove( 'blocked', $file['file'] );
}
unlink( $dir . '/' . $blocked ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Scratch file.

// --- What the Design screen says under a font that cannot be chosen. ---
$file = function ( $italic, $stale ) {
	return array(
		'file'   => 'x.woff2',
		'weight' => 400,
		'italic' => $italic,
		'stale'  => $stale,
	);
};
check( 'a font with an upright file in use needs no note', blueworx_design_font_family_note( array( 'files' => array( $file( false, false ), $file( false, true ) ) ) ), '' );
check( 'italic files only says so', false !== strpos( blueworx_design_font_family_note( array( 'files' => array( $file( true, false ), $file( false, true ) ) ) ), 'only italic files' ), true );
$note = blueworx_design_font_family_note( array( 'files' => array( $file( false, true ) ) ) );
check( 'only old copies says that, not italic', array( false !== strpos( $note, 'old copies' ), false === strpos( $note, 'italic' ) ), array( true, true ) );

// Tidy the scratch folder.
foreach ( files_matching( $dir . '/*' ) as $file ) {
	unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Scratch file.
}
foreach ( files_matching( $scratch . '/*' ) as $file ) {
	if ( is_file( $file ) ) {
		unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Scratch file.
	}
}
rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rmdir_rmdir -- Scratch folder.
rmdir( $scratch . '/uploads' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rmdir_rmdir -- Scratch folder.
rmdir( $scratch ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rmdir_rmdir -- Scratch folder.

finish();
