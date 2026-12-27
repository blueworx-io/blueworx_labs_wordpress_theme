<?php
/**
 * The Pages list's Source column and the protection a source brings.
 *
 * Run with: php tests/php/page-sources-test.php
 *
 * @package BlueWorxLabs
 */

// The shared WordPress stand-ins.
require __DIR__ . '/stubs.php';

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter

function blueworx_feature_enabled( $key ) {
	return true;
}
$GLOBALS['hooks'] = array();
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['hooks'][] = $hook;
}
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['hooks'][] = $hook;
}
function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}
function esc_attr__( $text, $domain = '' ) {
	return esc_attr( $text );
}
function esc_html__( $text, $domain = '' ) {
	return esc_html( $text );
}
function get_post_meta( $post_id, $key = '', $single = false ) {
	return isset( $GLOBALS['meta'][ $post_id ][ $key ] ) ? $GLOBALS['meta'][ $post_id ][ $key ] : '';
}
function wp_die( $message, $title = '', $args = array() ) {
	throw new RuntimeException( $message . '|' . $title . '|' . $args['response'] );
}

require __DIR__ . '/../../includes/page-sources.php';
require __DIR__ . '/../../includes/store/pages.php';

echo "The column\n";
$columns = blueworx_page_sources_columns(
	array(
		'cb'     => 'x',
		'title'  => 'Title',
		'author' => 'Author',
		'date'   => 'Date',
	)
);
check( 'Source sits right after Title', array_keys( $columns ), array( 'cb', 'title', 'blueworx_page_source', 'author', 'date' ) );
check( 'and is called Source', $columns['blueworx_page_source'], 'Source' );
check( 'with no Title column it goes last', array_keys( blueworx_page_sources_columns( array( 'cb' => 'x' ) ) ), array( 'cb', 'blueworx_page_source' ) );

echo "\nWho built a page\n";
check( 'nobody, by default', blueworx_page_source( 7 ), '' );
check( 'nothing for a bad id', blueworx_page_source( 0 ), '' );
$GLOBALS['filters']['blueworx_page_source'] = static function ( $label, $post_id ) {
	return 7 === $post_id ? '  Club page ' : $label;
};
check( 'a plugin answers through the filter, trimmed', blueworx_page_source( 7 ), 'Club page' );
check( 'and only for its own pages', blueworx_page_source( 8 ), '' );
$GLOBALS['filters']['blueworx_page_source'] = static function () {
	return array( 'junk' );
};
check( 'a non-string answer counts as no answer', blueworx_page_source( 7 ), '' );
unset( $GLOBALS['filters']['blueworx_page_source'] );

echo "\nEvery page has a source\n";
$choices = blueworx_page_source_choices();
check( 'an ordinary page can be a Site page', $choices, array( 'site' => 'Site page' ) );
check( 'and that is the default', isset( $choices[ blueworx_page_source_default() ] ), true );
check( 'a known choice is kept', blueworx_page_source_clean( ' site ' ), 'site' );
check( 'an unknown one is dropped', blueworx_page_source_clean( 'shop' ), '' );
check( 'and so is junk', blueworx_page_source_clean( array( 'site' ) ), '' );
check( 'a plugin claim wins over a chosen source', blueworx_page_source_label_for( 'Legal page', 'site', $choices ), 'Legal page' );
check( 'a chosen source reads as its label', blueworx_page_source_label_for( '', 'site', $choices ), 'Site page' );
check( 'a choice no longer offered counts as none', blueworx_page_source_label_for( '', 'gone', $choices ), '' );
check( 'nothing at all is no source', blueworx_page_source_label_for( '', '', $choices ), '' );
$GLOBALS['meta'][9][ BLUEWORX_PAGE_SOURCE_META ] = 'site';
check( 'a page with a chosen source reads it', blueworx_page_source_label( 9 ), 'Site page' );
check( 'but a chosen source does not protect the page', blueworx_page_source( 9 ), '' );
check( 'a page with none reads empty', blueworx_page_source_label( 10 ), '' );
check( 'the column names the source', blueworx_page_sources_cell( 'Site page' ), 'Site page' );
check( 'and warns when there is none', false !== strpos( blueworx_page_sources_cell( '' ), 'bw-badge--warning' ) && false !== strpos( blueworx_page_sources_cell( '' ), 'No source' ), true );

echo "\nA page published with no source gets the default\n";
check( 'a new page going live', blueworx_page_source_needs_default( 'page', 'publish', '', false ), true );
check( 'a draft going live', blueworx_page_source_needs_default( 'page', 'publish', 'draft', false ), true );
check( 'a page scheduled', blueworx_page_source_needs_default( 'page', 'future', 'draft', false ), true );
check( 'not a draft', blueworx_page_source_needs_default( 'page', 'draft', '', false ), false );
check( 'not a page that has one', blueworx_page_source_needs_default( 'page', 'publish', 'draft', true ), false );
check( 'not a page that was live already', blueworx_page_source_needs_default( 'page', 'publish', 'publish', false ), false );
check( 'not a post', blueworx_page_source_needs_default( 'post', 'publish', '', false ), false );

echo "\nRow actions\n";
$offered = array(
	'edit'                 => 'E',
	'inline hide-if-no-js' => 'Q',
	'trash'                => 'T',
	'view'                 => 'V',
	'clone'                => 'C',
);
check(
	'a page with a source keeps view and edit only',
	blueworx_page_sources_row_actions( $offered, true ),
	array(
		'edit' => 'E',
		'view' => 'V',
	)
);
check( 'any other page keeps everything', blueworx_page_sources_row_actions( $offered, false ), $offered );
check( 'junk in is an empty list out', blueworx_page_sources_row_actions( 'nope', true ), array() );

echo "\nDeletion\n";
$GLOBALS['filters']['blueworx_page_source'] = static function ( $label, $post_id ) {
	return 7 === $post_id ? 'SureCart page' : $label;
};
$refused                                    = '';
try {
	blueworx_page_sources_refuse_deletion( 7 );
} catch ( RuntimeException $e ) {
	$refused = $e->getMessage();
}
check( 'a page with a source is refused, with a 403 and its own name', $refused, 'This is a SureCart page. The site is served from it, so it cannot be deleted. Open it to edit it instead.|SureCart page|403' );
$refused = '';
try {
	blueworx_page_sources_refuse_deletion( 8 );
} catch ( RuntimeException $e ) {
	$refused = $e->getMessage();
}
check( 'any other page goes quietly', $refused, '' );
unset( $GLOBALS['filters']['blueworx_page_source'] );

echo "\nA source mid-sentence\n";
check( 'an ordinary word drops its capital', blueworx_page_source_in_sentence( 'Legal page' ), 'legal page' );
check( 'a product name keeps its spelling', blueworx_page_source_in_sentence( 'SureCart page' ), 'SureCart page' );

echo "\nThe store names its pages\n";
$GLOBALS['options']['surecart_checkout_page_id']           = 21;
$GLOBALS['options']['surecart_order-confirmation_page_id'] = 22;
$GLOBALS['options']['surecart_dashboard_page_id']          = 23;
$GLOBALS['options']['surecart_shop_page_id']               = '24';
check( 'checkout', blueworx_store_page_source( '', 21 ), 'SureCart page' );
check( 'thank you', blueworx_store_page_source( '', 22 ), 'SureCart page' );
check( 'dashboard', blueworx_store_page_source( '', 23 ), 'SureCart page' );
check( 'shop, even stored as a string', blueworx_store_page_source( '', 24 ), 'SureCart page' );
check( 'any other page is not', blueworx_store_page_source( '', 25 ), '' );
check( 'a label another plugin gave first is kept', blueworx_store_page_source( 'Club page', 21 ), 'Club page' );

echo "\nHooked\n";
foreach ( array( 'manage_pages_columns', 'manage_pages_custom_column', 'page_row_actions', 'wp_trash_post', 'before_delete_post', 'blueworx_page_source', 'wp_after_insert_post', 'enqueue_block_editor_assets' ) as $hook ) {
	check( $hook, in_array( $hook, $GLOBALS['hooks'], true ), true );
}

finish();
