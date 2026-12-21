<?php
/**
 * Pages with a form or a person's own details are never kept by a page cache.
 *
 * Run with: php tests/php/cache-never-test.php
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter

require __DIR__ . '/stubs.php';

function blueworx_feature_enabled( $key ) {
	return true;
}
function absint( $value ) {
	return abs( (int) $value );
}
function get_post_meta( $id, $key, $single = false ) {
	return isset( $GLOBALS['meta'][ $id ][ $key ] ) ? $GLOBALS['meta'][ $id ][ $key ] : '';
}
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {}
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {}

require __DIR__ . '/../../includes/cache-never.php';

echo "Blocks\n";
check( 'a SureForms form block', blueworx_cache_never_block( 'srfm/form' ), true );
check( 'a SureForms field block', blueworx_cache_never_block( 'srfm/input' ), true );
check( 'the SureCart checkout form', blueworx_cache_never_block( 'surecart/checkout-form' ), true );
check( 'the SureCart customer dashboard', blueworx_cache_never_block( 'surecart/customer-dashboard' ), true );
check( 'a saved SureCart form', blueworx_cache_never_block( 'surecart/form' ), true );
check( 'a plain paragraph', blueworx_cache_never_block( 'core/paragraph' ), false );
check( 'a SureCart product list stays cacheable', blueworx_cache_never_block( 'surecart/product-list' ), false );
check( 'no block name', blueworx_cache_never_block( null ), false );

echo "\nShortcodes\n";
check( 'SureForms shortcode', blueworx_cache_never_shortcode( 'sureforms' ), true );
check( 'LatePoint booking form', blueworx_cache_never_shortcode( 'latepoint_book_form' ), true );
check( 'SureCart saved-form shortcode', blueworx_cache_never_shortcode( 'sc_form' ), true );
check( 'gallery', blueworx_cache_never_shortcode( 'gallery' ), false );

echo "\nA page's own content\n";
check( 'form block in content', blueworx_cache_never_content( "<!-- wp:paragraph --><p>Hi</p><!-- /wp:paragraph -->\n<!-- wp:srfm/form {\"id\":12} /-->" ), true );
check( 'shortcode in content', blueworx_cache_never_content( 'Book now [latepoint_book_form] today' ), true );
check( 'SureCart form shortcode in content', blueworx_cache_never_content( 'Buy now [sc_form id="5"]' ), true );
check( 'plain content', blueworx_cache_never_content( '<!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->' ), false );
check( 'empty content', blueworx_cache_never_content( '' ), false );

echo "\nA SureForms form with a schedule or an entry limit\n";
$GLOBALS['meta'] = array(
	10 => array( '_srfm_form_restriction' => '{"status":false,"schedulingStatus":false,"maxEntries":0}' ),
	11 => array( '_srfm_form_restriction' => '{"status":false,"schedulingStatus":true,"startDate":"2026-12-24"}' ),
	12 => array( '_srfm_form_restriction' => '{"status":true,"maxEntries":50}' ),
	13 => array( '_srfm_form_restriction' => 'not json' ),
);
check( 'a form with nothing saved is not restricted', blueworx_cache_never_form_restricted( 99 ), false );
check( 'a form with both switched off is not', blueworx_cache_never_form_restricted( 10 ), false );
check( 'a scheduled form is', blueworx_cache_never_form_restricted( 11 ), true );
check( 'one with an entry limit is', blueworx_cache_never_form_restricted( 12 ), true );
check( 'one whose setting cannot be read is', blueworx_cache_never_form_restricted( 13 ), true );
check( 'a form whose id is not known is', blueworx_cache_never_form_restricted( 0 ), true );
check( 'the block id is read', blueworx_cache_never_guest_form_ids( '<!-- wp:srfm/form {"id":10,"x":1} /-->' ), array( 10 ) );
check( 'the shortcode id is read', blueworx_cache_never_guest_form_ids( '[sureforms id="11"]' ), array( 11 ) );
check( 'a block with no id counts as unknown', blueworx_cache_never_guest_form_ids( '<!-- wp:srfm/form /-->' ), array( 0 ) );
check( 'a field block names its form with formId', blueworx_cache_never_guest_form_ids( '<!-- wp:srfm/input {"formId":10} /-->' ), array( 10 ) );
check( 'a field block with no form id is left to its form', blueworx_cache_never_guest_form_ids( '<!-- wp:srfm/input {"block_id":"abc"} /-->' ), array() );
check( 'a plain form page may be kept', blueworx_cache_never_guest_forms_ok( '<!-- wp:srfm/form {"id":10} /-->' ), true );
check( 'a page with a scheduled form may not', blueworx_cache_never_guest_forms_ok( '<!-- wp:srfm/form {"id":10} /-->[sureforms id=11]' ), false );
check( 'a page whose form id cannot be read may not', blueworx_cache_never_guest_forms_ok( '[sureforms]' ), false );

echo "\nForms a signed-out visitor's page may be kept with\n";
check( 'a SureForms block is one', blueworx_cache_never_guest_block( 'srfm/form' ), true );
check( 'a LatePoint shortcode is not', blueworx_cache_never_guest_shortcode( 'latepoint_book_form' ), false );
check( 'the SureForms shortcode is one', blueworx_cache_never_guest_shortcode( 'sureforms' ), true );
check( 'the SureCart checkout is not', blueworx_cache_never_guest_block( 'surecart/checkout-form' ), false );
$sureforms = '<!-- wp:srfm/form {"id":12} /-->';
check( 'a SureForms page still counts as a form page', blueworx_cache_never_content( $sureforms ), true );
check( 'but not once the keepable forms are left out', blueworx_cache_never_content( $sureforms, true ), false );
check( 'the SureForms shortcode is left out too', blueworx_cache_never_content( '[sureforms id="3"]', true ), false );
check( 'a LatePoint form stays, whatever else is left out', blueworx_cache_never_content( $sureforms . '[latepoint_book_form]', true ), true );
check( 'a SureCart checkout block stays', blueworx_cache_never_content( $sureforms . '<!-- wp:surecart/checkout-form /-->', true ), true );
check( 'a SureForms older than 2.14.3 does not protect per-visitor values', blueworx_cache_never_sureforms_cache_safe( '2.14.2' ), false );
check( '2.14.3 does', blueworx_cache_never_sureforms_cache_safe( '2.14.3' ), true );
check( 'a newer one does', blueworx_cache_never_sureforms_cache_safe( '2.15.0' ), true );
check( 'with SureForms not running there is nothing to leak', blueworx_cache_never_sureforms_cache_safe(), true );
check( 'no page is a form page until one is found', blueworx_cache_never_guest_form_page(), false );
check( 'without the guest cache loaded, no page is kept', blueworx_cache_never_guest_keepable(), false );
blueworx_cache_never_guest_form_page( true );
check( 'once found, it is remembered', blueworx_cache_never_guest_form_page(), true );

finish();
