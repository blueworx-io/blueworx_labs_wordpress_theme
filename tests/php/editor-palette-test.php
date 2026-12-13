<?php
/**
 * The block editor's colour picker: every site colour, and the soft tints of
 * the third and fourth colours.
 *
 * Run with: php tests/php/editor-palette-test.php
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter

require __DIR__ . '/stubs.php';

function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {}
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {}
function blueworx_feature_enabled( $key ) {
	return true;
}
/**
 * Each named style's value is its own name, so the test can see which one a
 * colour reads.
 */
function blueworx_design_tokens() {
	return new class() implements ArrayAccess {
		public function offsetExists( $key ): bool {
			return true;
		}
		public function offsetGet( $key ): mixed {
			return $key;
		}
		public function offsetSet( $key, $value ): void {}
		public function offsetUnset( $key ): void {}
	};
}
$GLOBALS['supports'] = array();
function add_theme_support( $feature, $value ) {
	$GLOBALS['supports'][ $feature ] = $value;
}

require __DIR__ . '/../../includes/design/output.php';

blueworx_design_editor_supports();

$palette = array_column( $GLOBALS['supports']['editor-color-palette'], 'color', 'slug' );

echo "The colour picker\n";
check( 'main colour', $palette['primary'] ?? null, '--color-primary' );
check( 'third colour', $palette['third'] ?? null, '--color-third' );
check( 'fourth colour', $palette['fourth'] ?? null, '--color-fourth' );
check( 'third colour, tint', $palette['third-tint'] ?? null, '--color-third-tint' );
check( 'fourth colour, tint', $palette['fourth-tint'] ?? null, '--color-fourth-tint' );

finish();
