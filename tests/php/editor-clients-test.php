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
$GLOBALS['inline']  = array();

function blueworx_staff_capability() {
	return 'blueworx_manage_site';
}
function current_user_can( $cap ) {
	if ( ! empty( $GLOBALS['client_admin'] ) ) {
		return 'manage_options' === $cap;
	}
	return $GLOBALS['admin'] && blueworx_staff_capability() === $cap;
}
/**
 * A stand-in for core's: the block's name, its attributes, its HTML and its inner blocks.
 *
 * @param array $block Parsed block.
 * @return string
 */
function serialize_block( $block ) {
	$out = '<!-- ' . $block['blockName'] . ' ' . wp_json_encode( $block['attrs'] ?? array() ) . ' -->' . $block['innerHTML'];
	foreach ( $block['innerBlocks'] ?? array() as $inner ) {
		$out .= serialize_block( $inner );
	}
	return $out;
}
function wp_add_inline_script( $handle, $script ) {
	$GLOBALS['inline'][] = array( $handle, $script );
	return true;
}
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['filters'][ $hook ][] = array( $callback, $priority );
}
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['actions'][ $hook ][] = $callback;
}
function apply_test_filter( $hook, $value, $context = null ) {
	foreach ( $GLOBALS['filters'][ $hook ] ?? array() as $entry ) {
		$value = call_user_func( $entry[0], $value, $context );
	}
	return $value;
}
function editor_for( $type ) {
	return (object) array( 'post' => (object) array( 'post_type' => $type ) );
}

require __DIR__ . '/../../includes/editor-clients.php';

$page = editor_for( 'page' );
$post = editor_for( 'post' );

echo "Hooked on the editor's settings and allowed blocks\n";
check( 'settings filter added', isset( $GLOBALS['filters']['block_editor_settings_all'] ), true );
check( 'blocks filter added', isset( $GLOBALS['filters']['allowed_block_types_all'] ), true );

echo "\nWith block insertion switched off, the guard is still added\n";
check( 'the list stays false', apply_test_filter( 'allowed_block_types_all', false, $page ), false );
check( 'the guard is added by that very first call', count( $GLOBALS['inline'] ), 1 );

echo "\nA client login on a page and a post\n";
$both = array(
	'page' => $page,
	'post' => $post,
);
foreach ( $both as $type => $context ) {
	check( "$type: no code editor", apply_test_filter( 'block_editor_settings_all', array( 'codeEditingEnabled' => true ), $context )['codeEditingEnabled'], false );
	check( "$type: other settings kept", apply_test_filter( 'block_editor_settings_all', array( 'a' => 1 ), $context )['a'], 1 );
	check( "$type: the site's list is kept, so an existing block can be pasted back", apply_test_filter( 'allowed_block_types_all', array( 'core/html', 'acme/hero' ), $context ), array( 'core/html', 'acme/hero' ) );
	check( "$type: a list without it is unchanged", apply_test_filter( 'allowed_block_types_all', array( 'acme/hero' ), $context ), array( 'acme/hero' ) );
	check( "$type: no blocks allowed stays none", apply_test_filter( 'allowed_block_types_all', false, $context ), false );
}

echo "\nWhen every block is allowed\n";
check( 'the list is left alone, so browser-only blocks stay', apply_test_filter( 'allowed_block_types_all', true, $page ), true );
check( 'the browser guard is added once, to the blocks script', count( $GLOBALS['inline'] ), 1 );
$guard = $GLOBALS['inline'][0][1];
check( 'it hides only Custom HTML', strpos( $guard, "'core/html' !== name" ) !== false && 'wp-blocks' === $GLOBALS['inline'][0][0], true );
check( 'existing Custom HTML shows with nothing to edit', strpos( $guard, "'editor.BlockEdit'" ) !== false && strpos( $guard, "el( 'iframe'" ) !== false, true );
check( 'new Custom HTML is undone without a step in Undo', strpos( $guard, 'undoIgnore: true' ) !== false, true );
check( 'a Custom HTML block is counted whatever its text', strpos( $guard, 'new Map()' ) !== false && strpos( $guard, 'tally( edits.blocks, {} )' ) === false, true );
check( 'the preview frame is allowed no scripts', strpos( $guard, "sandbox: 'allow-same-origin'" ) !== false && strpos( $guard, 'allow-scripts' ) === false && strpos( $guard, 'wp.components.SandBox' ) === false, true );
check( 'Undo checks a revision that arrived as text', strpos( $guard, 'function editedBlocks( post )' ) !== false && strpos( $guard, 'var now = editedBlocks( post );' ) !== false, true );
check( 'the browser backup is checked before the title and excerpt go in', strpos( $guard, 'backupAddsHtml( post )' ) !== false && strpos( $guard, "'title' in edits && 'excerpt' in edits" ) !== false, true );
check( 'the preview keeps the saved CSS of a block and takes no clicks', strpos( $guard, "querySelectorAll( 'style' )" ) !== false && strpos( $guard, "getAttribute( 'media' )" ) !== false && strpos( $guard, "pointerEvents: 'none'" ) !== false && strpos( $guard, 'tabIndex: -1' ) !== false, true );
check( 'a revision is checked as the editor reads it, already loaded or not, before anything is saved', strpos( $guard, 'core.getRevision = guardedRead' ) !== false && strpos( $guard, 'apiFetch' ) === false, true );
check( 'a new-post browser backup is read from where the editor keeps it', strpos( $guard, "'auto-draft'" ) !== false, true );
check( 'the backup the editor offers is the one checked, read each time an offer goes up', strpos( $guard, "var OFFER = 'wpEditorAutosaveRestore';" ) !== false && strpos( $guard, 'offer !== backup.offer' ) !== false && strpos( $guard, 'backup.content = found.content' ) !== false, true );
check( 'a style tag that is not CSS is left out of the preview', strpos( $guard, "'text/css' === type.toLowerCase()" ) !== false, true );
check( 'the preview gets the editor styles', strpos( $guard, 'transformStyles' ) !== false, true );
check( 'a refused change is stopped before WordPress records it', strpos( $guard, 'core.editEntityRecord = guarded' ) !== false && strpos( $guard, 'wp.data.subscribe( function () {' ) !== false, true );
check( 'a restored older version is checked as text', strpos( $guard, "'string' === typeof edits.content" ) !== false && strpos( $guard, 'throw new Error( ' ) !== false, true );
check( 'HTML deleted and saved is no longer allowed', strpos( $guard, 'content !== saved' ) !== false, true );
check( 'putting the editor back adds no content edit', strpos( $guard, '{ blocks: before.slice() }, { undoIgnore: true }' ) !== false, true );
check( 'the preview runs no scripts or embedded pages', strpos( $guard, 'wp.dom.safeHTML' ) !== false && strpos( $guard, 'iframe, frame' ) !== false, true );
check( 'Undo and Redo are watched', strpos( $guard, 'core[ pair[ 0 ] ] = function' ) !== false && strpos( $guard, 'inHistory' ) !== false, true );
check( 'blocks the server draws get a plain note, not a second preview', strpos( $guard, 'blueworx-custom-html-read-only__note' ) !== false && strpos( $guard, 'wp.blockEditor.BlockPreview' ) === false && strpos( $guard, 'NOTE_TEXT' ) === false, true );
check( 'what other people add counts as already on the page', strpos( $guard, 'allowed.set( key, count )' ) !== false, true );
check( 'no after-the-fact undo of what the person did', strpos( $guard, 'getPostEdits().blocks' ) !== false && strpos( $guard, 'sharedEditing' ) === false, true );
check( 'the notice text is filled in', strpos( $guard, 'NOTICE' ) === false && strpos( $guard, 'that change was undone' ) !== false, true );

echo "\nThe classic restore screen\n";
check( 'it is checked before core restores', $GLOBALS['actions']['load-revision.php'] ?? array(), array( 'blueworx_editor_clients_classic_restore' ) );
$html_block = static function ( $html ) {
	return array(
		'blockName'    => 'core/html',
		'innerHTML'    => $html,
		'innerContent' => array( $html ),
		'innerBlocks'  => array(),
	);
};
$group      = array(
	'blockName'    => 'core/group',
	'innerHTML'    => '',
	'innerContent' => array(),
	'innerBlocks'  => array( $html_block( '<p>A</p>' ) ),
);
$now        = blueworx_editor_clients_html_counts( array( $html_block( '<p>A</p>' ) ) );
check( 'Custom HTML is counted inside a Group', array_sum( blueworx_editor_clients_html_counts( array( $group ) ) ), 1 );
check( 'an older version with the same HTML is fine', blueworx_editor_clients_restore_adds_html( blueworx_editor_clients_html_counts( array( $group ) ), $now ), false );
check( 'an older version with more is refused', blueworx_editor_clients_restore_adds_html( blueworx_editor_clients_html_counts( array( $group, $html_block( '<p>A</p>' ) ) ), $now ), true );
check( 'an older version with HTML that was deleted is refused', blueworx_editor_clients_restore_adds_html( blueworx_editor_clients_html_counts( array( $html_block( '<p>B</p>' ) ) ), $now ), true );
$with_nested = static function ( $category ) use ( $html_block ) {
	$block                = $html_block( '<p>A</p>' );
	$block['innerBlocks'] = array(
		array(
			'blockName'    => 'core/latest-posts',
			'attrs'        => array( 'categories' => $category ),
			'innerHTML'    => '',
			'innerContent' => array(),
			'innerBlocks'  => array(),
		),
	);
	return $block;
};
check( 'a block nested in the Custom HTML counts: a changed one is refused', blueworx_editor_clients_restore_adds_html( blueworx_editor_clients_html_counts( array( $with_nested( 2 ) ) ), blueworx_editor_clients_html_counts( array( $with_nested( 1 ) ) ) ), true );
check( 'a block nested in the Custom HTML counts: the same one is fine', blueworx_editor_clients_restore_adds_html( blueworx_editor_clients_html_counts( array( $with_nested( 1 ) ) ), blueworx_editor_clients_html_counts( array( $with_nested( 1 ) ) ) ), false );
$renamed          = $html_block( '<p>A</p>' );
$renamed['attrs'] = array( 'metadata' => array( 'name' => 'Promo' ) );
check( 'a block only renamed or locked since is still the same HTML', blueworx_editor_clients_restore_adds_html( blueworx_editor_clients_html_counts( array( $renamed ) ), $now ), false );
check( 'an older version with none is fine', blueworx_editor_clients_restore_adds_html( array(), $now ), false );

echo "\nOther editors are left alone\n";
$pattern = editor_for( 'wp_block' );
check( 'synced pattern: code editor kept', apply_test_filter( 'block_editor_settings_all', array( 'codeEditingEnabled' => true ), $pattern )['codeEditingEnabled'], true );
check( 'synced pattern: list kept', apply_test_filter( 'allowed_block_types_all', array( 'core/html' ), $pattern ), array( 'core/html' ) );
check( 'no post (site editor): code editor kept', apply_test_filter( 'block_editor_settings_all', array( 'codeEditingEnabled' => true ), (object) array( 'post' => null ) )['codeEditingEnabled'], true );

echo "\nA Client Admin holds manage_options but is not staff, so it is covered\n";
$GLOBALS['client_admin'] = true;
check( 'page: no code editor', apply_test_filter( 'block_editor_settings_all', array( 'codeEditingEnabled' => true ), $page )['codeEditingEnabled'], false );
check( 'post: the rules apply', blueworx_editor_clients_apply( $post ), true );
$GLOBALS['client_admin'] = false;

echo "\nAn administrator\n";
$GLOBALS['admin']  = true;
$GLOBALS['inline'] = array();
check( 'keeps the code editor', apply_test_filter( 'block_editor_settings_all', array( 'codeEditingEnabled' => true ), $page )['codeEditingEnabled'], true );
check( 'keeps every block', apply_test_filter( 'allowed_block_types_all', true, $page ), true );
check( 'no inserter hide added', $GLOBALS['inline'], array() );
check( 'keeps a list as it is', apply_test_filter( 'allowed_block_types_all', array( 'core/html' ), $page ), array( 'core/html' ) );

finish();
