<?php
/**
 * Client logins get no code view and no Custom HTML block in the editor.
 *
 * Run with: php tests/php/editor-clients-test.php
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter
// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound

require __DIR__ . '/stubs.php';

$GLOBALS['admin']   = false;
$GLOBALS['filters'] = array();

function current_user_can( $cap ) {
	return $GLOBALS['admin'] && 'manage_options' === $cap;
}
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['filters'][ $hook ][] = array( $callback, $priority );
}
function apply_test_filter( $hook, $value ) {
	foreach ( $GLOBALS['filters'][ $hook ] ?? array() as $entry ) {
		$value = call_user_func( $entry[0], $value );
	}
	return $value;
}

class WP_Block_Type_Registry {
	public static function get_instance() {
		return new self();
	}
	public function get_all_registered() {
		return array(
			'core/paragraph' => 1,
			'core/html'      => 1,
			'acme/hero'      => 1,
		);
	}
}

require __DIR__ . '/../../includes/editor-clients.php';

echo "Hooked on the editor's settings and allowed blocks\n";
check( 'settings filter added', isset( $GLOBALS['filters']['block_editor_settings_all'] ), true );
check( 'blocks filter added', isset( $GLOBALS['filters']['allowed_block_types_all'] ), true );

echo "\nA client login\n";
$settings = apply_test_filter( 'block_editor_settings_all', array( 'codeEditingEnabled' => true ) );
check( 'has no code editor', $settings['codeEditingEnabled'], false );
check( 'other settings kept', apply_test_filter( 'block_editor_settings_all', array( 'a' => 1 ) )['a'], 1 );
check( 'every block but Custom HTML when all were allowed', apply_test_filter( 'allowed_block_types_all', true ), array( 'core/paragraph', 'acme/hero' ) );
check( 'Custom HTML taken from a list', apply_test_filter( 'allowed_block_types_all', array( 'core/html', 'acme/hero' ) ), array( 'acme/hero' ) );
check( 'a list without it is unchanged', apply_test_filter( 'allowed_block_types_all', array( 'acme/hero' ) ), array( 'acme/hero' ) );
check( 'no blocks allowed stays none', apply_test_filter( 'allowed_block_types_all', false ), false );

echo "\nAn administrator\n";
$GLOBALS['admin'] = true;
$settings         = apply_test_filter( 'block_editor_settings_all', array( 'codeEditingEnabled' => true ) );
check( 'keeps the code editor', $settings['codeEditingEnabled'], true );
check( 'keeps every block', apply_test_filter( 'allowed_block_types_all', true ), true );
check( 'keeps a list as it is', apply_test_filter( 'allowed_block_types_all', array( 'core/html' ) ), array( 'core/html' ) );

finish();
