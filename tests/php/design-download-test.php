<?php
/**
 * Site design system: what goes in the download.
 *
 * The zip has to hold exactly what the design system page shows, never fetch
 * anything from another site, and still make sense on a site with no logo and
 * no font files of its own.
 *
 * Run with: php tests/php/design-download-test.php
 *
 * @package BlueWorxLabs
 */

// A command-line script WordPress never loads: its stubs have to carry core's
// own unprefixed names, and its working variables are never seen by a site.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals

require __DIR__ . '/stubs.php';
require __DIR__ . '/font-fixtures.php';

/**
 * Everyone may, as far as this check goes.
 *
 * @param string $capability Unused.
 * @return bool
 */
function current_user_can( $capability ) {
	return true;
}

define( 'BLUEWORX_LABS_PATH', dirname( __DIR__, 2 ) . '/' );
define( 'BLUEWORX_LABS_URL', 'https://site.test/wp-content/themes/blueworx-labs-wordpress-theme/' );
define( 'BLUEWORX_LABS_VERSION', '2.3.0' );
define( 'WP_CONTENT_DIR', dirname( __DIR__, 2 ) . '/.wp-test-none' );

$GLOBALS['theme_mods'] = array();
$GLOBALS['attached']   = array();
$GLOBALS['site_name']  = 'Fixture Site';

// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.

function add_action( $hook, $callback, $priority = 10 ) {
	return true;
}

function absint( $value ) {
	return abs( (int) $value );
}

function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- The stub stands in for it.
}

function esc_url_raw( $url ) {
	return filter_var( $url, FILTER_SANITIZE_URL );
}

function sanitize_title( $title ) {
	$title = strtr(
		(string) $title,
		array(
			'é' => 'e',
			'è' => 'e',
			'à' => 'a',
			'ç' => 'c',
		)
	);
	return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( $title ) ), '-' );
}

function get_bloginfo( $what ) {
	return 'name' === $what ? $GLOBALS['site_name'] : '';
}

function wp_specialchars_decode( $text, $quotes = 0 ) {
	return htmlspecialchars_decode( (string) $text, ENT_QUOTES );
}

function get_theme_mod( $name, $default = false ) {
	return isset( $GLOBALS['theme_mods'][ $name ] ) ? $GLOBALS['theme_mods'][ $name ] : $default;
}

function get_attached_file( $id ) {
	return isset( $GLOBALS['attached'][ $id ] ) ? $GLOBALS['attached'][ $id ] : false;
}

function trailingslashit( $value ) {
	return rtrim( $value, '/\\' ) . '/';
}

function content_url( $path = '' ) {
	return 'https://site.test/wp-content/' . ltrim( $path, '/' );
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
	return true;
}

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

function is_ssl() {
	return ! empty( $GLOBALS['ssl'] );
}

function set_url_scheme( $url, $scheme = null ) {
	return preg_replace( '#^[a-z]+://#i', $scheme . '://', $url );
}

/**
 * The uploads folder: set by the check that uses it, an error until then.
 *
 * @param mixed $time   Unused.
 * @param bool  $create Unused.
 * @return array
 */
function wp_upload_dir( $time = null, $create = true ) {
	return isset( $GLOBALS['uploads'] ) ? $GLOBALS['uploads'] : array( 'error' => 'No uploads folder.' );
}

function wp_mkdir_p( $dir ) {
	return is_dir( $dir ) || mkdir( $dir, 0777, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Stub.
}

function wp_delete_file( $path ) {
	unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Stub.
}

function wp_date( $format ) {
	return '28 October 2026';
}

// phpcs:enable Squiz.Commenting.FunctionComment.Missing

require dirname( __DIR__, 2 ) . '/includes/design/color.php';
require dirname( __DIR__, 2 ) . '/includes/design/fonts.php';
require dirname( __DIR__, 2 ) . '/includes/design/settings.php';
require dirname( __DIR__, 2 ) . '/includes/design/tokens.php';
require dirname( __DIR__, 2 ) . '/includes/design/download.php';

font_fixture_setup();

check( 'folder from the site name', blueworx_design_download_folder( 'Café & Co!' ), 'cafe-co-design-system' );
check( 'folder when the name has no letters', blueworx_design_download_folder( '!!!' ), 'site-design-system' );

$m = blueworx_design_download_manifest( blueworx_design_defaults() );

check( 'tokens.css is the same file the page shows', $m['tokens/tokens.css']['content'], blueworx_design_tokens_file( blueworx_design_defaults() ) );

$json = json_decode( $m['tokens/tokens.json']['content'], true );
check( 'tokens.json holds every named style', count( $json['root'] ), count( blueworx_design_tokens( blueworx_design_defaults() ) ) );
check( 'tokens.json holds the phone sizes', $json['phone']['--text-h1'], '34px' );
check( 'tokens.json has an empty tablet object while tablets match desktop', false !== strpos( $m['tokens/tokens.json']['content'], '"tablet":{}' ), true );
$sized = blueworx_design_download_manifest( array_merge( blueworx_design_defaults(), array( 'width_tablet' => 900 ) ) );
$json2 = json_decode( $sized['tokens/tokens.json']['content'], true );
check( 'tokens.json holds the tablet width', $json2['tablet']['--width-page'], '900px' );

$colours = json_decode( $m['tokens/colours.json']['content'], true );
check( 'colours.json has the main colour first', $colours['brand'][0]['hex'], '#2f5bea' );
check( 'colours.json says what it is for', '' !== $colours['brand'][0]['use'], true );

check( 'the heading font file is the theme\'s own', $m['fonts/sora-700.woff2']['file'], BLUEWORX_LABS_PATH . 'assets/fonts/sora-700.woff2' );
check( 'the font file exists', is_readable( $m['fonts/sora-700.woff2']['file'] ), true );
check( 'fonts.css loads the bundled file', false !== strpos( $m['fonts/fonts.css']['content'], 'url("sora-700.woff2")' ), true );
check( 'a README', isset( $m['README.md'] ), true );
check( 'logo guidance', isset( $m['logos/LOGO-USAGE.md'] ), true );
check( 'no logo file when none is set', array_values( preg_grep( '#^logos/logo\.#', array_keys( $m ) ) ), array() );
check( 'the README says no logo is set', false !== stripos( $m['README.md']['content'], 'no logo' ), true );

check( 'the README names the label font', false !== strpos( $m['README.md']['content'], '- Labels: Inter' ), true );
$mono = blueworx_design_download_manifest( array_merge( blueworx_design_defaults(), array( 'label_font' => 'jetbrains-mono' ) ) );
check( 'a chosen label font goes in', $mono['fonts/jetbrains-mono-400.woff2']['file'], BLUEWORX_LABS_PATH . 'assets/fonts/jetbrains-mono-400.woff2' );
check( 'fonts.css loads the label font', false !== strpos( $mono['fonts/fonts.css']['content'], 'font-family: "JetBrains Mono"' ), true );
check( 'the label font licence goes in with it', $mono['fonts/JetBrainsMono-OFL.txt']['file'], BLUEWORX_LABS_PATH . 'assets/fonts/JetBrainsMono-OFL.txt' );
check( 'the README names a chosen label font', false !== strpos( $mono['README.md']['content'], '- Labels: JetBrains Mono' ), true );
check( 'colours.json has the third and fourth colours', array_intersect( array( '--color-third', '--color-fourth' ), array_column( $colours['brand'], 'token' ) ), array( '--color-third', '--color-fourth' ) );

$device = blueworx_design_download_manifest(
	array_merge(
		blueworx_design_defaults(),
		array(
			'heading_font' => 'system',
			'body_font'    => 'serif',
		)
	)
);
check( 'device fonts put no font files in', array_values( preg_grep( '#^fonts/#', array_keys( $device ) ) ), array() );

$GLOBALS['theme_mods']['custom_logo'] = 7;
$GLOBALS['attached'][7]               = __FILE__;
$with_logo                            = blueworx_design_download_manifest( blueworx_design_defaults() );
check( 'an uploaded logo goes in under its own extension', $with_logo['logos/logo.php']['file'], __FILE__ );

$GLOBALS['filters']['blueworx_design_fonts'] = function ( $fonts ) {
	$fonts['remote'] = array(
		'label'  => 'Remote Sans',
		'family' => 'Remote Sans',
		'stack'  => '"Remote Sans", sans-serif',
		'files'  => array( 400 => 'https://fonts.example.com/remote.woff2' ),
	);
	return $fonts;
};
$remote                                      = blueworx_design_download_manifest( array_merge( blueworx_design_defaults(), array( 'heading_font' => 'remote' ) ) );
check( 'a font from another site is not fetched', isset( $remote['fonts/remote.woff2'] ), false );
$GLOBALS['filters']['blueworx_design_fonts'] = function ( $fonts ) {
	$fonts['sneaky'] = array(
		'label'   => 'Sneaky',
		'family'  => 'Sneaky',
		'stack'   => '"Sneaky", sans-serif',
		'files'   => array(),
		'licence' => BLUEWORX_LABS_URL . 'functions.php',
	);
	return $fonts;
};
$sneaky                                      = blueworx_design_download_manifest( array_merge( blueworx_design_defaults(), array( 'heading_font' => 'sneaky' ) ) );
check( 'a licence that is not a text file stays out', isset( $sneaky['fonts/functions.php'] ), false );
check( 'the README names a font it left out', false !== strpos( $remote['README.md']['content'], 'Remote Sans' ), true );

check( 'a theme URL maps to its file', blueworx_design_local_path( BLUEWORX_LABS_URL . 'assets/fonts/inter-400.woff2' ), BLUEWORX_LABS_PATH . 'assets/fonts/inter-400.woff2' );
check( 'a URL elsewhere maps to nothing', blueworx_design_local_path( 'https://evil.test/x.woff2' ), '' );
check( 'a path that climbs out maps to nothing', blueworx_design_local_path( BLUEWORX_LABS_URL . '../../../wp-config.php' ), '' );

// --- The site's own uploaded fonts, in the download. ---
// The uploads folder sits outside wp-content, and is served over http while content_url() says https.
unset( $GLOBALS['filters']['blueworx_design_fonts'] );
$scratch = dirname( __DIR__, 2 ) . '/.wp-test/php-download-fonts-' . getmypid();
mkdir( $scratch . '/in', 0777, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- A scratch folder for this check only.
mkdir( $scratch . '/uploads', 0777, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- As above.
$GLOBALS['uploads'] = array(
	'basedir' => $scratch . '/uploads',
	'baseurl' => 'http://site.test/files',
	'error'   => false,
);
$make               = function ( $head, $name ) use ( $scratch ) {
	file_put_contents( $scratch . '/in/' . $name, font_fixture_bytes( $head ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Scratch file.
	return $scratch . '/in/' . $name;
};
blueworx_design_font_add( 'Aero Matics', 700, false, $make( 'wOF2', 'a.woff2' ), 'a.woff2' );
blueworx_design_font_add( 'Aero Matics', 700, true, $make( 'wOFF', 'b.woff' ), 'b.woff' );
blueworx_design_font_add( 'Aero Matics', 400, false, $make( "\x00\x01\x00\x00", 'c.ttf' ), 'c.ttf' );
blueworx_design_font_add( 'Aero Matics', 400, true, $make( 'OTTO', 'd.otf' ), 'd.otf' );

$own   = blueworx_design_download_manifest(
	array_merge(
		blueworx_design_defaults(),
		array(
			'heading_font' => 'upload-aero-matics',
			'intro_font'   => 'upload-aero-matics',
		)
	)
);
$faces = $own['fonts/fonts.css']['content'];
check( 'every uploaded file goes in the zip', count( preg_grep( '#^fonts/aero-matics-#', array_keys( $own ) ) ), 4 );
check( 'the files are the ones on this site', is_file( $own[ array_values( preg_grep( '#^fonts/aero-matics-700-italic-#', array_keys( $own ) ) )[0] ]['file'] ), true );
check( 'the italic files are declared italic', substr_count( $faces, 'font-style: italic' ), 2 );
check( 'the upright files are declared normal', substr_count( $faces, 'font-style: normal' ) >= 2, true );
check( 'a woff gets its format', false !== strpos( $faces, 'format("woff")' ), true );
check( 'a truetype file gets its format', false !== strpos( $faces, 'format("truetype")' ), true );
check( 'an opentype file gets its format', false !== strpos( $faces, 'format("opentype")' ), true );
check( 'a woff2 gets its format', false !== strpos( $faces, 'format("woff2")' ), true );
check( 'the font is not reported missing', false === strpos( $own['README.md']['content'], 'Not included' ), true );
check( 'the README names the intro font', false !== strpos( $own['README.md']['content'], '- Intro text: Aero Matics' ), true );
check( 'an uploaded file is found when the address says https and the uploads say http', '' !== blueworx_design_local_path( 'https://site.test/files/blueworx-fonts/' . basename( $own[ array_values( preg_grep( '#^fonts/aero-matics-700-italic-#', array_keys( $own ) ) )[0] ]['file'] ) ), true );
check( 'a path climbing out of the uploads folder maps to nothing', blueworx_design_local_path( 'http://site.test/files/../secret.woff2' ), '' );

// Uploads that keep their public address inside wp-content but live elsewhere on disk:
// the narrower uploads address has to be tried before the wp-content one.
mkdir( $scratch . '/uploads2/a', 0777, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Scratch folder.
mkdir( $scratch . '/uploads2/b', 0777, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Scratch folder.
file_put_contents( $scratch . '/uploads2/a/font.woff2', font_fixture_bytes( 'wOF2' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Scratch file.
file_put_contents( $scratch . '/uploads2/b/font.woff2', font_fixture_bytes( 'wOF2' ) . 'italic' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Scratch file.
$GLOBALS['uploads'] = array(
	'basedir' => $scratch . '/uploads2',
	'baseurl' => 'https://site.test/wp-content/uploads',
	'error'   => false,
);
check( 'uploads outside wp-content are found by their public address', blueworx_design_local_path( 'https://site.test/wp-content/uploads/a/font.woff2' ), $scratch . '/uploads2/a/font.woff2' );

$GLOBALS['filters']['blueworx_design_fonts'] = function ( $fonts ) {
	$fonts['twin'] = array(
		'label'        => 'Twin',
		'family'       => 'Twin',
		'stack'        => '"Twin", sans-serif',
		'files'        => array( 400 => 'https://site.test/wp-content/uploads/a/font.woff2' ),
		'italic_files' => array( 400 => 'https://site.test/wp-content/uploads/b/font.woff2' ),
	);
	return $fonts;
};
$twin                                        = blueworx_design_download_manifest( array_merge( blueworx_design_defaults(), array( 'heading_font' => 'twin' ) ) );
$same                                        = array_values( preg_grep( '#^fonts/.*font.woff2$#', array_keys( $twin ) ) );
check( 'two sources with one file name both go in the zip', count( $same ), 2 );
check( 'under different names', count( array_unique( $same ) ), 2 );
check( 'each name holds its own file', array( file_get_contents( $twin[ $same[0] ]['file'] ) !== file_get_contents( $twin[ $same[1] ]['file'] ) ), array( true ) );
check(
	'fonts.css points the upright and italic faces at different files',
	2,
	count(
		array_unique(
			array_map(
				function ( $n ) use ( $twin ) {
					return false !== strpos( $twin['fonts/fonts.css']['content'], 'url("' . basename( $n ) . '")' ) ? $n : '';
				},
				$same
			)
		)
	)
);
check( 'neither is reported missing', false === strpos( $twin['README.md']['content'], 'Not included' ), true );
unset( $GLOBALS['filters']['blueworx_design_fonts'] );

// An uploads address with no http or https at the start, inside wp-content's.
$GLOBALS['uploads'] = array(
	'basedir' => $scratch . '/uploads2',
	'baseurl' => '//site.test/wp-content/cdn',
	'error'   => false,
);
check( 'a protocol-relative uploads address is found before the wider wp-content one', blueworx_design_local_path( 'https://site.test/wp-content/cdn/a/font.woff2' ), $scratch . '/uploads2/a/font.woff2' );

// Two folders at one address once the protocol is gone: the one without the file does not hide the other.
$GLOBALS['uploads'] = array(
	'basedir' => $scratch . '/uploads2',
	'baseurl' => 'http://site.test/wp-content/themes/blueworx-labs-wordpress-theme/',
	'error'   => false,
);
check( 'a folder that shares an address but lacks the file does not hide the one that has it', blueworx_design_local_path( BLUEWORX_LABS_URL . 'assets/fonts/inter-400.woff2' ), BLUEWORX_LABS_PATH . 'assets/fonts/inter-400.woff2' );

// A font missing from the folder that owns its address is missing, even if wp-content holds an old copy.
$old_dir = dirname( __DIR__, 2 ) . '/.wp-test-none/cdn';
mkdir( $old_dir, 0777, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- A scratch folder for this check only.
file_put_contents( $old_dir . '/stale.woff2', font_fixture_bytes( 'wOF2' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Scratch file.
$GLOBALS['uploads'] = array(
	'basedir' => $scratch . '/uploads2',
	'baseurl' => 'https://site.test/wp-content/cdn',
	'error'   => false,
);
check( 'an old copy under wp-content is not taken for a font missing from the uploads folder', blueworx_design_local_path( 'https://site.test/wp-content/cdn/stale.woff2' ), '' );
unlink( $old_dir . '/stale.woff2' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Scratch file.
rmdir( $old_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rmdir_rmdir -- Scratch folder.
rmdir( dirname( $old_dir ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rmdir_rmdir -- Scratch folder.

// An uploaded font missing from the uploads folder is missing, even when the
// uploads address is wp-content's own and wp-content holds an old copy.
mkdir( $scratch . '/uploads3', 0777, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Scratch folder.
mkdir( WP_CONTENT_DIR . '/blueworx-fonts', 0777, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Scratch folder.
file_put_contents( WP_CONTENT_DIR . '/blueworx-fonts/ghost-400-abc.woff2', font_fixture_bytes( 'wOF2' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Scratch file.
$GLOBALS['uploads'] = array(
	'basedir' => $scratch . '/uploads3',
	'baseurl' => 'https://site.test/wp-content',
	'error'   => false,
);
$GLOBALS['options']['blueworx_design_uploaded_fonts']['ghost'] = array(
	'family' => 'Ghost',
	'files'  => array(
		array(
			'file'   => 'ghost-400-abc.woff2',
			'weight' => 400,
			'italic' => false,
		),
	),
);
$ghost = blueworx_design_download_manifest( array_merge( blueworx_design_defaults(), array( 'heading_font' => 'upload-ghost' ) ) );
check( 'an old copy in wp-content is not exported for an uploaded font that is missing', preg_grep( '#^fonts/ghost-#', array_keys( $ghost ) ), array() );
check( 'it is reported missing instead', false !== strpos( $ghost['README.md']['content'], 'Not included, because their files are not on this site: Ghost' ), true );
unset( $GLOBALS['options']['blueworx_design_uploaded_fonts']['ghost'] );
unlink( WP_CONTENT_DIR . '/blueworx-fonts/ghost-400-abc.woff2' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Scratch file.
rmdir( WP_CONTENT_DIR . '/blueworx-fonts' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rmdir_rmdir -- Scratch folder.
rmdir( WP_CONTENT_DIR ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rmdir_rmdir -- Scratch folder.
rmdir( $scratch . '/uploads3' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rmdir_rmdir -- Scratch folder.

// An uploads address that is the whole site must not hide the theme's own files.
$GLOBALS['uploads'] = array(
	'basedir' => $scratch . '/uploads2',
	'baseurl' => 'https://site.test',
	'error'   => false,
);
check( 'the theme\'s own fonts are still found when uploads share the site address', blueworx_design_local_path( BLUEWORX_LABS_URL . 'assets/fonts/inter-400.woff2' ), BLUEWORX_LABS_PATH . 'assets/fonts/inter-400.woff2' );
unlink( $scratch . '/uploads2/a/font.woff2' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Scratch file.
unlink( $scratch . '/uploads2/b/font.woff2' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Scratch file.
rmdir( $scratch . '/uploads2/a' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rmdir_rmdir -- Scratch folder.
rmdir( $scratch . '/uploads2/b' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rmdir_rmdir -- Scratch folder.
rmdir( $scratch . '/uploads2' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rmdir_rmdir -- Scratch folder.

foreach ( array_merge( files_matching( $scratch . '/*/*' ), files_matching( $scratch . '/*/*/*' ) ) as $file ) {
	if ( is_file( $file ) ) {
		unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Scratch file.
	}
}
foreach ( files_matching( $scratch . '/uploads/blueworx-fonts' ) as $folder ) {
	rmdir( $folder ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rmdir_rmdir -- Scratch folder.
}
rmdir( $scratch . '/uploads' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rmdir_rmdir -- Scratch folder.
rmdir( $scratch . '/in' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rmdir_rmdir -- Scratch folder.
rmdir( $scratch ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rmdir_rmdir -- Scratch folder.
unset( $GLOBALS['uploads'] );

$palette = blueworx_design_palette();
check( 'the palette has its three groups', array_keys( $palette ), array( 'brand', 'neutrals', 'messages' ) );

finish();
