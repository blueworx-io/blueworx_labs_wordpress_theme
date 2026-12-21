<?php
/**
 * Test fixture — NOT part of the theme.
 *
 * Sets a test site up for the search visibility spec: some pages, and
 * SureCart's page settings pointing at them, the way a store's would.
 *
 * Usage: php search-visibility.php /absolute/path/to/wp-load.php <command> [args]
 *
 *   setup            Makes the pages, lets search engines in, and prints {plain, checkout, thankyou, account, accountchild, marked}
 *                    as {id, url, path}.
 *   mark <json>      Sets a page's choice: { id, value } ('hide', 'thank-you' or '' for shown).
 *   coresitemap      Prints the page addresses in WordPress's own sitemap.
 *   surerank         Runs the filters SureRank calls and prints what the theme returns.
 *   cleanup          Removes the pages and the settings.
 *
 * @package BlueWorxLabsTests
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals

$wp_load = isset( $argv[1] ) ? $argv[1] : null;
$command = isset( $argv[2] ) ? $argv[2] : '';
$arg     = isset( $argv[3] ) ? $argv[3] : '';

if ( ! $wp_load || ! is_file( $wp_load ) ) {
	fwrite( STDERR, "wp-load.php not found\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	exit( 1 );
}

define( 'WP_CLI', true );
define( 'WP_USE_THEMES', false );
require $wp_load;

$slugs = array(
	'plain'        => array( 'bw-sv-plain', 0 ),
	'checkout'     => array( 'bw-sv-checkout', 0 ),
	'thankyou'     => array( 'bw-sv-thank-you', 0 ),
	'account'      => array( 'bw-sv-account', 0 ),
	'accountchild' => array( 'bw-sv-account-orders', 'account' ),
	'marked'       => array( 'bw-sv-marked', 0 ),
);

/**
 * Describes a page for the spec.
 *
 * @param int $id The page.
 * @return array
 */
function bw_sv_describe( $id ) {
	$url = get_permalink( $id );

	return array(
		'id'   => $id,
		'url'  => $url,
		'path' => (string) wp_parse_url( $url, PHP_URL_PATH ) . ( wp_parse_url( $url, PHP_URL_QUERY ) ? '?' . wp_parse_url( $url, PHP_URL_QUERY ) : '' ),
	);
}

switch ( $command ) {
	case 'setup':
		$ids = array();

		foreach ( $slugs as $key => $def ) {
			$path        = $def[1] ? $slugs[ $def[1] ][0] . '/' . $def[0] : $def[0];
			$existing    = get_page_by_path( $path, OBJECT, 'page' );
			$ids[ $key ] = $existing ? $existing->ID : wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_name'    => $def[0],
					'post_title'   => 'SV ' . $key,
					'post_parent'  => $def[1] ? $ids[ $def[1] ] : 0,
					'post_content' => '<!-- wp:paragraph --><p>Page ' . $key . '.</p><!-- /wp:paragraph -->',
				)
			);
			delete_post_meta( $ids[ $key ], '_blueworx_search_visibility' );
		}

		// The harness asks search engines to stay away from the whole site, which would hide every page.
		if ( false === get_option( 'bw_sv_blog_public', false ) ) {
			update_option( 'bw_sv_blog_public', get_option( 'blog_public' ) );
		}
		update_option( 'blog_public', '1' );
		// The suite's own store pages are put back afterwards.
		if ( false === get_option( 'bw_sv_store_pages', false ) ) {
			update_option(
				'bw_sv_store_pages',
				array(
					'checkout'           => get_option( 'surecart_checkout_page_id', 0 ),
					'order-confirmation' => get_option( 'surecart_order-confirmation_page_id', 0 ),
					'dashboard'          => get_option( 'surecart_dashboard_page_id', 0 ),
				)
			);
		}
		update_option( 'surecart_checkout_page_id', $ids['checkout'] );
		update_option( 'surecart_order-confirmation_page_id', $ids['thankyou'] );
		update_option( 'surecart_dashboard_page_id', $ids['account'] );

		$out = array();
		foreach ( $ids as $key => $id ) {
			$out[ $key ] = bw_sv_describe( $id );
		}
		echo wp_json_encode( $out ) . "\n";
		break;

	case 'mark':
		$json = json_decode( $arg, true );

		if ( '' === (string) $json['value'] ) {
			delete_post_meta( (int) $json['id'], '_blueworx_search_visibility' );
		} else {
			update_post_meta( (int) $json['id'], '_blueworx_search_visibility', (string) $json['value'] );
		}
		echo wp_json_encode( array( 'ok' => true ) ) . "\n";
		break;

	case 'coresitemap':
		// The page addresses WordPress's own sitemap lists. The built-in test server cannot
		// serve a .xml address, so this asks the same code that builds the file.
		$provider = wp_sitemaps_get_server()->registry->get_provider( 'posts' );
		$urls     = array();

		foreach ( (array) $provider->get_url_list( 1, 'page' ) as $entry ) {
			$urls[] = $entry['loc'];
		}
		echo wp_json_encode( array( 'urls' => $urls ) ) . PHP_EOL;
		break;

	case 'surerank':
		echo wp_json_encode(
			array(
				'excluded' => array_values( apply_filters( 'surerank_exclude_posts_from_sitemap', array() ) ),
			)
		) . "\n";
		break;

	case 'cleanup':
		// The settings go back first: the theme refuses to delete a page the store still points at.
		foreach ( (array) get_option( 'bw_sv_store_pages', array() ) as $key => $id ) {
			if ( $id ) {
				update_option( 'surecart_' . $key . '_page_id', $id );
			} else {
				delete_option( 'surecart_' . $key . '_page_id' );
			}
		}
		delete_option( 'bw_sv_store_pages' );
		delete_option( 'blueworx_search_hidden_signature' );

		if ( false !== get_option( 'bw_sv_blog_public', false ) ) {
			update_option( 'blog_public', get_option( 'bw_sv_blog_public' ) );
			delete_option( 'bw_sv_blog_public' );
		}

		// Found by name, not by path: a page below another is only found by its whole path.
		foreach ( get_posts(
			array(
				'post_type'   => 'page',
				'post_status' => 'any',
				'numberposts' => -1,
			)
		) as $page ) {
			if ( 0 === strpos( $page->post_name, 'bw-sv-' ) ) {
				wp_delete_post( $page->ID, true );
			}
		}
		echo wp_json_encode( array( 'ok' => true ) ) . PHP_EOL;
		break;

	default:
		fwrite( STDERR, "Unknown command\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit( 1 );
}
