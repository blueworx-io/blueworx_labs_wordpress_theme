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

function wp_upload_dir( $time = null, $create = true ) {
	return array(
		'basedir' => $GLOBALS['scratch'] . '/uploads',
		'baseurl' => 'https://site.test/wp-content/uploads',
		'error'   => false,
	);
}

function wp_mkdir_p( $dir ) {
	return is_dir( $dir ) || mkdir( $dir, 0777, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Stub.
}

function wp_delete_file( $path ) {
	unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Stub.
}

// phpcs:enable Squiz.Commenting.FunctionComment.Missing

$GLOBALS['scratch'] = $scratch;

require dirname( __DIR__, 2 ) . '/includes/design/color.php';
require dirname( __DIR__, 2 ) . '/includes/design/fonts.php';
require dirname( __DIR__, 2 ) . '/includes/design/settings.php';
require dirname( __DIR__, 2 ) . '/includes/design/tokens.php';

/**
 * Writes a pretend upload and returns its path.
 *
 * @param string $head First bytes.
 * @param string $name File name.
 * @return string Path.
 */
function font_upload( $head, $name = 'upload.bin' ) {
	$path = $GLOBALS['scratch'] . '/' . $name;
	file_put_contents( $path, $head . str_repeat( 'x', 64 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Scratch file.
	return $path;
}

$dir = $scratch . '/uploads/blueworx-fonts';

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
check( 'removing what is not there does nothing', blueworx_design_font_remove( 'rubik', $rubik ), false );
check( 'a path cannot be removed', blueworx_design_font_remove( 'aero-matics', '../../x.woff2' ), false );
check( 'a removed font is no longer chosen', blueworx_design_sanitize( array( 'body_font' => 'upload-rubik' ) )['body_font'], 'inter' );

// Tidy the scratch folder.
foreach ( glob( $dir . '/*' ) ?: array() as $file ) {
	unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Scratch file.
}
foreach ( glob( $scratch . '/*' ) ?: array() as $file ) {
	if ( is_file( $file ) ) {
		unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Scratch file.
	}
}
rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rmdir_rmdir -- Scratch folder.
rmdir( $scratch . '/uploads' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rmdir_rmdir -- Scratch folder.
rmdir( $scratch ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rmdir_rmdir -- Scratch folder.

finish();
