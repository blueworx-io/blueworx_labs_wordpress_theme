<?php
/**
 * Breeze gets our standard settings once; Object Cache Pro is reported, not guessed.
 *
 * Run with: php tests/php/cache-setup-test.php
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
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {}
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['actions'][] = array( $hook, $callback );
}

require __DIR__ . '/../../includes/cache-setup.php';

echo "Breeze page cache settings\n";
$current = array(
	'breeze-active'        => '0',
	'breeze-b-ttl'         => 60,
	'breeze-lazy-load'     => '1',
	'breeze-disable-admin' => array(
		'administrator' => 1,
		'editor'        => 1,
	),
);
$basic   = blueworx_breeze_standard_basic( $current, array( 'administrator', 'editor', 'subscriber' ) );
check( 'page cache on', $basic['breeze-active'], '1' );
check( 'compression on', $basic['breeze-gzip-compression'], '1' );
check( 'browser cache on', $basic['breeze-browser-cache'], '1' );
check( 'desktop and phone pages cached', $basic['breeze-desktop-cache'] . $basic['breeze-mobile-cache'], '11' );
check( 'pages kept for a day', $basic['breeze-b-ttl'], 1440 );
$nobody = array(
	'administrator' => 0,
	'editor'        => 0,
	'subscriber'    => 0,
);
check( 'nobody signed in is ever served a cached page', $basic['breeze-disable-admin'], $nobody );
check( 'a setting the standard does not cover is kept', $basic['breeze-lazy-load'], '1' );

echo "\nBreeze and Cloudways Varnish\n";
$varnish = blueworx_breeze_standard_varnish(
	array(
		'auto-purge-varnish'       => '0',
		'breeze-varnish-server-ip' => '10.0.0.1',
	)
);
check( 'Breeze clears Varnish when it clears', $varnish['auto-purge-varnish'], '1' );
check( 'a custom Varnish address is kept', $varnish['breeze-varnish-server-ip'], '10.0.0.1' );
check( 'an empty setting gets the usual address', blueworx_breeze_standard_varnish( '' )['breeze-varnish-server-ip'], '127.0.0.1' );

/**
 * Whether Breeze 2.6.7 would leave this address out of its cache, for a list of
 * never-cache rules. A copy of the two passes in Breeze's execute-cache.php
 * (is_excluded_page), so the rules are tested against how Breeze reads them.
 *
 * @param string   $url   Full address of the request.
 * @param string[] $rules Breeze's never-cache list.
 * @return bool True when Breeze does not cache it.
 */
function breeze_would_skip( $url, $rules ) {
	foreach ( $rules as $rule ) {
		if ( false !== strpos( $rule, '(.*)' ) && preg_match( '/' . str_replace( 'REG_EXP_ALL', '(.*)', preg_quote( str_replace( '(.*)', 'REG_EXP_ALL', $rule ), '/' ) ) . '/', $url ) ) {
			return true;
		}
	}

	foreach ( $rules as $rule ) {
		$rule = trim( $rule );

		if ( preg_match( '/(\&?\/?\(\.?\*\)|\/\*|\*)$/', $rule, $m ) ) {
			$pattern = substr( $rule, 0, strpos( $rule, $m[0] ) );

			if ( '' !== $pattern && ( '/' === $rule[0] ? preg_match( '@' . $pattern . '@', $url ) : false !== strpos( $url, $pattern ) ) ) {
				return true;
			}
		} elseif ( '/' === $rule[0] ) {
			if ( preg_match( '@' . $rule . '@', $url ) ) {
				return true;
			}
		} elseif ( strtolower( ltrim( $rule, 'https:' ) ) === strtolower( ltrim( $url, 'https:' ) ) || strtolower( rtrim( ltrim( $rule, 'https:' ), '/' ) ) === strtolower( rtrim( ltrim( $url, 'https:' ), '/' ) ) ) {
			return true;
		}
	}

	return false;
}

echo "\nStore pages are never kept by Breeze\n";
$never = blueworx_cache_never_urls(
	array( 7, 8, 9, 10, 11 ),
	array(
		7  => 'https://example.com/checkout/',
		8  => 'https://example.com/my-account',
		9  => 'https://example.com/',
		10 => 'https://example.com/shop/cart/',
		11 => 'https://example.com/?page_id=11',
	)
);
check(
	'checkout: the page, with a query and underneath; home page not; plain permalink as it is',
	array_slice( $never, 0, 3 ),
	array( 'https://example.com/checkout/', 'https://example.com/checkout/?(.*)', 'https://example.com/checkout/(.*)/' )
);
check( 'plain permalink listed as it is', in_array( 'https://example.com/?page_id=11', $never, true ), true );
check( 'the home page is not listed', in_array( 'https://example.com/', $never, true ), false );
check( 'the page itself is skipped by Breeze', breeze_would_skip( 'https://example.com/checkout/', $never ), true );
check( 'the page without its slash is skipped', breeze_would_skip( 'https://example.com/checkout', $never ), true );
check( 'the page with a query is skipped', breeze_would_skip( 'https://example.com/checkout/?sc_product=1', $never ), true );
check( 'a page under it is skipped', breeze_would_skip( 'https://example.com/my-account/orders/12/', $never ), true );
check( 'a nested cart is skipped', breeze_would_skip( 'https://example.com/shop/cart/', $never ), true );
check( 'a page that only starts the same stays cached', breeze_would_skip( 'https://example.com/checkout-guide/', $never ), false );
check( 'a page of the same name deeper down stays cached', breeze_would_skip( 'https://example.com/blog/checkout/', $never ), false );
check( 'an ordinary page stays cached', breeze_would_skip( 'https://example.com/about/', $never ), false );
check( 'the home page stays cached', breeze_would_skip( 'https://example.com/', $never ), false );
check( 'a page with no address is skipped', blueworx_cache_never_urls( array( 1 ), array() ), array() );

$slashless = blueworx_cache_never_urls(
	array( 1, 2, 3 ),
	array(
		1 => 'https://example.com/checkout',
		2 => 'https://example.com/',
		3 => 'https://example.com/odd page',
	)
);
check( 'a site without trailing slashes lists one pattern, and a page it cannot pattern whole', $slashless, array( '/(?<=^https://|^http://)(?i)example[.]com/checkout(/|[?]|$)', 'https://example.com/odd page' ) );
check( 'slashless: the page is skipped', breeze_would_skip( 'https://example.com/checkout', $slashless ), true );
check( 'slashless: a query on it is skipped', breeze_would_skip( 'https://example.com/checkout?currency=USD', $slashless ), true );
check( 'slashless: a page under it is skipped', breeze_would_skip( 'https://example.com/checkout/step-two', $slashless ), true );
check( 'slashless: a page that only starts the same stays cached', breeze_would_skip( 'https://example.com/checkout-guide', $slashless ), false );
check( 'slashless: a page of the same name deeper down stays cached', breeze_would_skip( 'https://example.com/blog/checkout', $slashless ), false );
check( 'slashless: a capital letter in the host is still skipped', breeze_would_skip( 'https://EXAMPLE.com/Checkout/step-two', $slashless ), true );
check( 'slashless: a link to the page inside another address stays cached', breeze_would_skip( 'https://example.com/products?next=https://example.com/checkout', $slashless ), false );
check( 'slashless: an address on another host stays cached', breeze_would_skip( 'https://other.example.org/checkout', $slashless ), false );

$written = $never;
$moved   = blueworx_cache_never_urls( array( 7 ), array( 7 => 'https://example.com/new-checkout/' ) );
check( 'a page that moved: its old rules are stale', blueworx_cache_never_stale( $written, $moved ), array_values( array_diff( $never, $moved ) ) );
check( 'a rule the owner already had is not for the theme to remove', blueworx_cache_never_owned( array(), array( 'a', 'b' ), array( 'a', 'x' ) ), array( 'b' ) );
check( 'a rule the theme wrote stays its own', blueworx_cache_never_owned( array( 'a' ), array( 'a', 'b' ), array( 'a' ) ), array( 'a', 'b' ) );
check( 'a store page removed: its rules are drift', blueworx_cache_safety_drifted( array( 'breeze-disable-admin' => array() ), array( 'breeze-exclude-urls' => array( 'a', 'b' ) ), array(), array( 'a' ), array( 'b' ) ), true );
check( 'a store page removed and its rules already gone: no drift', blueworx_cache_safety_drifted( array( 'breeze-disable-admin' => array() ), array( 'breeze-exclude-urls' => array( 'a' ) ), array(), array( 'a' ), array( 'b' ) ), false );
check( 'nothing moved: nothing stale', blueworx_cache_never_stale( $never, $never ), array() );
$adv_moved = blueworx_breeze_standard_advanced(
	array(
		'breeze-exclude-urls' => array_merge( array( 'thank-you/(.*)', 'checkout/(.*)' ), $never ),
		'breeze-wp-emoji'     => '1',
	),
	$moved,
	blueworx_cache_never_stale( $written, $moved )
);
check( 'the theme\'s rules come first, so older Breeze reads them before any other rule', array_slice( $adv_moved['breeze-exclude-urls'], 0, count( $moved ) ), $moved );
check( 'rules the site owner added are kept, even one that looks like a store rule', array_slice( $adv_moved['breeze-exclude-urls'], count( $moved ) ), array( 'thank-you/(.*)', 'checkout/(.*)' ) );
check( 'another advanced setting kept', $adv_moved['breeze-wp-emoji'], '1' );
check( 'an empty setting is fine', blueworx_breeze_standard_advanced( '', $never )['breeze-exclude-urls'], $never );
$adv = blueworx_breeze_standard_advanced( '', $never );

/**
 * Whether Breeze 2.1.18 would leave this address out of its cache. That version
 * takes http(s):// off the address itself when it checks a plain rule, so every
 * rule after that one is checked against the shortened address.
 *
 * @param string   $url   Full address of the request.
 * @param string[] $rules Breeze's never-cache list.
 * @return bool True when Breeze does not cache it.
 */
function breeze_2118_would_skip( $url, $rules ) {
	foreach ( $rules as $rule ) {
		if ( '/' === $rule[0] ) {
			if ( preg_match( '@' . $rule . '@', $url ) ) {
				return true;
			}
			continue;
		}
		$url = preg_replace( '#^https?://#', '', $url );
		if ( rtrim( preg_replace( '#^https?://#', '', $rule ), '/' ) === rtrim( $url, '/' ) ) {
			return true;
		}
	}
	return false;
}
$with_owner = blueworx_breeze_standard_advanced( array( 'breeze-exclude-urls' => array( 'https://example.com/contact' ) ), $slashless );
check( 'older Breeze: checkout still skipped when the owner has a plain rule', breeze_2118_would_skip( 'https://example.com/checkout', $with_owner['breeze-exclude-urls'] ), true );
check( 'older Breeze: the owner\'s own rule still works', breeze_2118_would_skip( 'https://example.com/contact', $with_owner['breeze-exclude-urls'] ), true );

echo "\nA save on Breeze's own screen is put right straight away\n";
$GLOBALS['actions'] = array();
blueworx_cache_repair_after_breeze_save();
blueworx_cache_repair_after_breeze_save();
$later = array_values(
	array_filter(
		$GLOBALS['actions'],
		function ( $a ) {
			return 'shutdown' === $a[0];
		}
	)
);
check( 'the repair runs once, at the end of the save request', count( $later ), 1 );
check( 'it is the repair', $later[0][1], 'blueworx_cache_repair_now' );

echo "\nPutting the safety settings back\n";
$kept = blueworx_breeze_safe_basic(
	array(
		'breeze-b-ttl'         => 60,
		'breeze-mobile-cache'  => '0',
		'breeze-disable-admin' => array( 'subscriber' => 1 ),
	),
	array( 'administrator', 'subscriber' )
);
check(
	'only the signed-in rule is put back',
	array( $kept['breeze-b-ttl'], $kept['breeze-mobile-cache'], $kept['breeze-disable-admin'] ),
	array(
		60,
		'0',
		array(
			'administrator' => 0,
			'subscriber'    => 0,
		),
	)
);
$roles = array( 'administrator', 'subscriber' );
$good  = array(
	'breeze-disable-admin' => array(
		'administrator' => 0,
		'subscriber'    => 0,
	),
);
check( 'as the standard: no change', blueworx_cache_safety_drifted( $good, $adv, $roles, $never ), false );
check( 'a role cached again', blueworx_cache_safety_drifted( array( 'breeze-disable-admin' => array( 'subscriber' => 1 ) ), $adv, $roles, $never ), true );
check( 'a store page dropped from the list', blueworx_cache_safety_drifted( $good, array( 'breeze-exclude-urls' => array( 'https://example.com/checkout/' ) ), $roles, $never ), true );
check( 'nothing saved yet, store pages missing', blueworx_cache_safety_drifted( '', '', $roles, $never ), true );
check( 'nothing saved yet, no store pages', blueworx_cache_safety_drifted( '', '', $roles, array() ), false );
check( 'a lazy-load change by hand is not our business', blueworx_cache_safety_drifted( $good + array( 'breeze-lazy-load' => '0' ), $adv, $roles, $never ), false );

echo "\nWhen the standard is applied\n";
check( 'Breeze on, never applied', blueworx_cache_setup_is_due( true, false ), true );
check( 'Breeze on, applied already', blueworx_cache_setup_is_due( true, array( 'version' => blueworx_cache_setup_version() ) ), false );
check( 'Breeze on, an older standard', blueworx_cache_setup_is_due( true, array( 'version' => 0 ) ), true );
check( 'no Breeze', blueworx_cache_setup_is_due( false, false ), false );

echo "\nObject Cache Pro\n";
check( 'not installed', blueworx_object_cache_pro_state( false, null, false ), 'missing' );
check( 'installed, no settings in wp-config', blueworx_object_cache_pro_state( true, null, false ), 'needs_licence' );
check( 'installed, settings but no licence token', blueworx_object_cache_pro_state( true, array( 'host' => '127.0.0.1' ), false ), 'needs_licence' );
check( 'licensed, cache not switched on yet', blueworx_object_cache_pro_state( true, array( 'token' => 'abc' ), false ), 'off' );
check( 'licensed and running', blueworx_object_cache_pro_state( true, array( 'token' => 'abc' ), true ), 'on' );
check( 'running with its licence kept outside wp-config', blueworx_object_cache_pro_state( true, null, true ), 'on' );
check( 'running is enough, even if the folder is somewhere else', blueworx_object_cache_pro_state( false, null, true ), 'on' );
$all = array(
	'async_flush'      => true,
	'split_alloptions' => true,
	'prefetch'         => true,
);
check( 'nothing recommended missing', blueworx_object_cache_pro_advice( $all ), array() );
$some = array(
	'token'    => 'abc',
	'prefetch' => true,
);
check( 'recommended settings left out are named', blueworx_object_cache_pro_advice( $some ), array( 'async_flush', 'split_alloptions' ) );
check( 'no config to read, no advice', blueworx_object_cache_pro_advice( null ), array() );

finish();
