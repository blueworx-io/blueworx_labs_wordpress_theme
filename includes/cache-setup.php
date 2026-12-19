<?php
/**
 * Sets Breeze up with the BlueWorx standard settings, and reports on Object Cache Pro.
 *
 * Breeze: the first time an administrator opens the dashboard on a site with
 * Breeze switched on, its page cache is set to our standard and Breeze is asked
 * to rebuild its own files, the same as pressing Save on its settings screen.
 * It happens once per version of the standard, so anything changed by hand in
 * Breeze afterwards is left alone until the standard itself changes.
 *
 * The standard is written down in docs/caching-standard.md. In short: page cache
 * on, nobody signed in is ever served a kept page, and the pages that belong to
 * one person (SureCart checkout, cart, account and order pages) are never kept
 * by Breeze. Pages that carry a form with its own security token are kept by
 * nobody: see cache-never.php. The never list and the signed-in rule are checked
 * on every administrator visit and put back if somebody changed them.
 *
 * Only the page cache basics are set. Breeze's minify and script-delay options
 * are left as they are: they break pages on some sites and need checking one
 * site at a time.
 *
 * Object Cache Pro: Cloudways installs and licenses it on every site, so the
 * theme does not touch its licence or its install. Its settings live in
 * wp-config.php, which a theme must not write, so nothing is written for it:
 * the Cache screen says whether it is serving the object cache and which
 * recommended settings the server leaves out.
 *
 * Single sites only. On a multisite network Breeze keeps network-wide settings
 * that a per-site change would fight with.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Option recording which standard was applied, and when.
 */
const BLUEWORX_CACHE_SETUP_OPTION = 'blueworx_cache_setup_applied';

/**
 * The version of the standard. Raise it to apply a changed standard to every site.
 *
 * @return int Version.
 */
function blueworx_cache_setup_version() {
	return 2;
}

/**
 * Breeze's page cache settings with the standard laid over them.
 *
 * @param mixed $current Saved breeze_basic_settings.
 * @param array $roles   Every role slug on the site.
 * @return array Settings to save.
 */
function blueworx_breeze_standard_basic( $current, $roles ) {
	$current = is_array( $current ) ? $current : array();

	// Despite its name, Breeze reads this as "cache pages for this signed-in
	// role". Off for every role: someone signed in sees their own admin bar,
	// cart and account, and must never be handed someone else's copy.
	$signed_in = array();
	foreach ( (array) $roles as $role ) {
		$signed_in[ (string) $role ] = 0;
	}

	return array_merge(
		$current,
		array(
			'breeze-active'           => '1',
			'breeze-gzip-compression' => '1',
			'breeze-browser-cache'    => '1',
			'breeze-desktop-cache'    => '1',
			'breeze-mobile-cache'     => '1',
			'breeze-b-ttl'            => 1440,
			'breeze-disable-admin'    => $signed_in,
		)
	);
}

/**
 * Breeze's page cache settings with only the signed-in rule put back.
 *
 * For repairing drift: a lifetime, mobile cache or lazy-load choice somebody made
 * on purpose is not touched.
 *
 * @param mixed $current Saved breeze_basic_settings.
 * @param array $roles   Every role slug on the site.
 * @return array Settings to save.
 */
function blueworx_breeze_safe_basic( $current, $roles ) {
	$current   = is_array( $current ) ? $current : array();
	$signed_in = array();

	foreach ( (array) $roles as $role ) {
		$signed_in[ (string) $role ] = 0;
	}

	$current['breeze-disable-admin'] = $signed_in;

	return $current;
}

/**
 * Breeze's Varnish settings with the standard laid over them.
 *
 * Cloudways puts Varnish in front of every site. When Breeze clears its cache
 * it should clear Varnish too, or visitors keep getting the old page from it.
 *
 * @param mixed $current Saved breeze_varnish_cache.
 * @return array Settings to save.
 */
function blueworx_breeze_standard_varnish( $current ) {
	$current = is_array( $current ) ? $current : array();

	return array_merge(
		array( 'breeze-varnish-server-ip' => '127.0.0.1' ),
		$current,
		array( 'auto-purge-varnish' => '1' )
	);
}

/**
 * Breeze never-cache entries for the SureCart pages that belong to one person.
 *
 * Breeze compares these with the whole address of the request. A rule that ends
 * in (.*) is not safe: Breeze also reads it as "starts with the text before the
 * slash", so /checkout/(.*) would catch /checkout-guide/. Nothing here ends that way.
 *
 * A site whose addresses end in a slash (the usual) lists each page in three rules:
 *
 * - the address itself, matched whole (Breeze ignores a trailing slash);
 * - the address with a query string, https://example.com/checkout/?(.*);
 * - anything under it, https://example.com/checkout/(.*)/ (pages end in a slash).
 *
 * A site whose addresses do not end in a slash lists one rule, a pattern. Breeze
 * reads a rule that starts with a slash as a pattern, so it begins with the slash
 * of the "://", then insists the address starts with http:// or https:// (so a
 * link to the page inside another address's query string is not caught), ignores
 * capital letters (a host can be written either way), and holds only the page, a
 * query string on it, and what is under it. Breeze's own settings screen trims the
 * leading slash when somebody saves it there, which turns the pattern into a plain
 * rule that matches nothing; the theme writes it back at the end of that same save.
 *
 * Nothing else is caught: not /checkout-guide/, not /blog/checkout/.
 * A page on plain permalinks (?page_id=7) is listed as it is, for an exact match.
 *
 * @param int[]    $page_ids Page IDs of the checkout, cart, account and order pages.
 * @param string[] $links    Full address of each page, keyed by page ID.
 * @return string[] Breeze never-cache entries.
 */
function blueworx_cache_never_urls( $page_ids, $links ) {
	$urls = array();

	foreach ( (array) $page_ids as $id ) {
		$link = isset( $links[ $id ] ) ? trim( (string) $links[ $id ] ) : '';

		if ( '' === $link || false !== strpos( $link, '(' ) || false !== strpos( $link, '*' ) ) {
			continue;
		}

		if ( false !== strpos( $link, '?' ) ) {
			$urls[] = $link;
			continue;
		}

		// Whatever follows the host. A page on the home address would list the whole site.
		$path = trim( (string) preg_replace( '#^[a-z][a-z0-9+.-]*://[^/]*#i', '', $link ), '/' );

		if ( '' === $path ) {
			continue;
		}

		if ( '/' === substr( $link, -1 ) ) {
			$urls[] = $link;
			$urls[] = $link . '?(.*)';
			$urls[] = $link . '(.*)/';
			continue;
		}

		// Only plain characters are put into a pattern; anything else is listed whole.
		$bare = preg_replace( '#^[a-z][a-z0-9+.-]*:#i', '', $link );

		if ( preg_match( '#^//[A-Za-z0-9.:-]+/[A-Za-z0-9._~%/-]+$#', (string) $bare ) ) {
			$urls[] = '/(?<=^https://|^http://)(?i)' . str_replace( '.', '[.]', substr( (string) $bare, 2 ) ) . '(/|[?]|$)';
		} else {
			$urls[] = $link;
		}
	}

	return array_values( array_unique( $urls ) );
}

/**
 * The SureCart pages that must never be kept: checkout, cart, account and order.
 *
 * @return int[] Page IDs that are set.
 */
function blueworx_cache_never_page_ids() {
	$ids = array();

	foreach ( array( 'checkout', 'cart', 'dashboard', 'order-confirmation' ) as $key ) {
		$id = (int) get_option( 'surecart_' . $key . '_page_id', 0 );

		if ( $id > 0 ) {
			$ids[] = $id;
		}
	}

	return array_values( array_unique( $ids ) );
}

/**
 * Breeze never-cache entries for this site's personal pages.
 *
 * @return string[] Entries, as Breeze stores them.
 */
function blueworx_cache_never_site_urls() {
	$ids = blueworx_cache_never_page_ids();

	return blueworx_cache_never_urls( $ids, blueworx_cache_never_site_links( $ids ) );
}

/**
 * Option holding the never-cache rules the theme has written into Breeze, so a
 * page that moves does not leave its old rule behind and nobody else's is touched.
 */
const BLUEWORX_CACHE_NEVER_WRITTEN_OPTION = 'blueworx_cache_never_written';

/**
 * Rules the theme wrote earlier that it no longer wants.
 *
 * @param mixed    $written Saved BLUEWORX_CACHE_NEVER_WRITTEN_OPTION.
 * @param string[] $entries Entries it wants now.
 * @return string[] Entries to take out.
 */
function blueworx_cache_never_stale( $written, $entries ) {
	return array_values( array_diff( array_map( 'strval', (array) $written ), array_map( 'strval', (array) $entries ) ) );
}

/**
 * The rules that are the theme's own: the ones it added, not ones already there.
 *
 * A rule somebody had put in Breeze before the theme wanted the same one stays
 * theirs, so it is never taken out when a page moves.
 *
 * @param mixed    $written  Saved BLUEWORX_CACHE_NEVER_WRITTEN_OPTION.
 * @param string[] $entries  Entries the theme wants now.
 * @param string[] $existing Rules in Breeze before this write.
 * @return string[] Entries the theme owns.
 */
function blueworx_cache_never_owned( $written, $entries, $existing ) {
	$owned = array();

	foreach ( (array) $entries as $entry ) {
		if ( in_array( $entry, (array) $written, true ) || ! in_array( $entry, (array) $existing, true ) ) {
			$owned[] = (string) $entry;
		}
	}

	return $owned;
}

/**
 * Puts the never-cache rules into Breeze, taking out the theme's own stale ones.
 *
 * @param string[] $entries Entries from blueworx_cache_never_site_urls().
 * @return void
 */
function blueworx_cache_never_write( $entries ) {
	$written  = get_option( BLUEWORX_CACHE_NEVER_WRITTEN_OPTION, array() );
	$advanced = get_option( 'breeze_advanced_settings', array() );
	$existing = is_array( $advanced ) && isset( $advanced['breeze-exclude-urls'] ) ? (array) $advanced['breeze-exclude-urls'] : array();

	blueworx_cache_repairing( true );
	update_option( 'breeze_advanced_settings', blueworx_breeze_standard_advanced( $advanced, $entries, blueworx_cache_never_stale( $written, $entries ) ) );
	blueworx_cache_repairing( false );
	update_option( BLUEWORX_CACHE_NEVER_WRITTEN_OPTION, blueworx_cache_never_owned( $written, $entries, $existing ), false );
}

/**
 * The full address of each of the personal pages.
 *
 * @param int[] $ids Page IDs.
 * @return string[] Address keyed by page ID, for the pages that exist.
 */
function blueworx_cache_never_site_links( $ids ) {
	$links = array();

	foreach ( $ids as $id ) {
		$link = get_permalink( $id );

		if ( $link ) {
			$links[ $id ] = (string) $link;
		}
	}

	return $links;
}

/**
 * Breeze's advanced settings with the never-cache list laid over them.
 *
 * What somebody already listed is kept; ours is added once, at the front. Older
 * Breeze versions (2.1.x) take http(s):// off the address while checking a plain
 * rule, and every rule after it is then checked against the shortened address;
 * first in the list, the theme's rules are checked before that can happen. The
 * only thing taken out is what the theme itself wrote earlier and no longer wants.
 *
 * @param mixed    $current Saved breeze_advanced_settings.
 * @param string[] $entries Entries from blueworx_cache_never_urls().
 * @param string[] $stale   Entries the theme wrote earlier for a page that has since moved; taken out.
 * @return array Settings to save.
 */
function blueworx_breeze_standard_advanced( $current, $entries, $stale = array() ) {
	$current = is_array( $current ) ? $current : array();
	$list    = isset( $current['breeze-exclude-urls'] ) ? array_values( array_filter( array_map( 'strval', (array) $current['breeze-exclude-urls'] ) ) ) : array();
	$list    = array_values( array_diff( $list, array_map( 'strval', (array) $stale ) ) );

	$current['breeze-exclude-urls'] = array_values( array_unique( array_merge( array_map( 'strval', $entries ), $list ) ) );

	return $current;
}

/**
 * Whether a safety setting has been changed away from the standard.
 *
 * Only the two settings a wrong value turns into a privacy or checkout problem
 * are watched: a kept page for somebody signed in, and a kept store page.
 * Anything else changed by hand is left alone.
 *
 * @param mixed    $basic    Saved breeze_basic_settings.
 * @param mixed    $advanced Saved breeze_advanced_settings.
 * @param string[] $roles    Every role slug on the site.
 * @param string[] $entries  Entries from blueworx_cache_never_urls().
 * @param string[] $stale    Rules the theme wrote for a page that has gone or moved.
 * @return bool True when one is off the standard.
 */
function blueworx_cache_safety_drifted( $basic, $advanced, $roles, $entries, $stale = array() ) {
	$basic = is_array( $basic ) ? $basic : array();
	$kept  = isset( $basic['breeze-disable-admin'] ) && is_array( $basic['breeze-disable-admin'] ) ? $basic['breeze-disable-admin'] : array();

	foreach ( (array) $roles as $role ) {
		if ( ! empty( $kept[ $role ] ) ) {
			return true;
		}
	}

	$have = is_array( $advanced ) && isset( $advanced['breeze-exclude-urls'] ) ? (array) $advanced['breeze-exclude-urls'] : array();

	return array() !== array_diff( (array) $entries, $have ) || array() !== array_intersect( (array) $stale, $have );
}

/**
 * Whether the standard still has to be applied.
 *
 * @param bool  $breeze_active Whether Breeze is switched on.
 * @param mixed $applied       Saved BLUEWORX_CACHE_SETUP_OPTION.
 * @return bool True when it should be applied now.
 */
function blueworx_cache_setup_is_due( $breeze_active, $applied ) {
	if ( ! $breeze_active ) {
		return false;
	}

	$version = is_array( $applied ) && isset( $applied['version'] ) ? (int) $applied['version'] : 0;

	return $version < blueworx_cache_setup_version();
}

/**
 * Where Object Cache Pro stands.
 *
 * Running is the only proof that matters: Cloudways may give it its licence
 * outside wp-config.php, so a missing token there is not a fault while it works.
 *
 * @param bool  $installed Whether the plugin is installed.
 * @param mixed $config    The WP_REDIS_CONFIG array from wp-config.php, or null.
 * @param bool  $running   Whether Object Cache Pro is the object cache in use.
 * @return string 'missing', 'needs_licence', 'off' or 'on'.
 */
function blueworx_object_cache_pro_state( $installed, $config, $running ) {
	if ( $running ) {
		return 'on';
	}

	if ( ! $installed ) {
		return 'missing';
	}

	if ( ! is_array( $config ) || empty( $config['token'] ) ) {
		return 'needs_licence';
	}

	return 'off';
}

/**
 * Recommended Object Cache Pro settings the server's wp-config.php leaves out.
 *
 * The starting point Object Cache Pro's own documentation gives for production.
 * Not written by the theme (a theme must not edit wp-config.php): the Cache
 * screen lists them so the server can be asked to add them. Serializer and
 * compression are left out on purpose: changing them needs Redis flushed first.
 *
 * @param mixed $config The WP_REDIS_CONFIG array from wp-config.php, or null.
 * @return string[] Setting names that are not switched on.
 */
function blueworx_object_cache_pro_advice( $config ) {
	if ( ! is_array( $config ) ) {
		return array();
	}

	$missing = array();

	foreach ( array( 'async_flush', 'split_alloptions', 'prefetch' ) as $key ) {
		if ( empty( $config[ $key ] ) ) {
			$missing[] = $key;
		}
	}

	return $missing;
}

/**
 * What Breeze does itself when its settings are saved.
 *
 * Rebuilds its cache files, makes sure WordPress loads its page cache (when
 * asked to), and empties the cache so no page made under the old settings is
 * served.
 *
 * @param bool $toggle Whether to also switch WordPress's page cache loading on.
 * @return void
 */
function blueworx_breeze_rebuild( $toggle ) {
	if ( class_exists( 'Breeze_ConfigCache' ) && method_exists( 'Breeze_ConfigCache', 'factory' ) ) {
		$config = Breeze_ConfigCache::factory();
		$config->write();
		$config->write_config_cache();

		if ( $toggle ) {
			$config->toggle_caching( true );
		}
	}

	do_action( 'breeze_clear_all_cache' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Breeze's own hook.
}

/**
 * Puts the two safety settings back when somebody changed them.
 *
 * Runs on an administrator's visit, once the standard has been applied. A new
 * SureCart page, or a role added later, is covered the same way.
 *
 * @return void
 */
function blueworx_keep_cache_safe() {
	if ( wp_doing_ajax() ) {
		return;
	}

	blueworx_cache_repair_now();
}

/**
 * Whether the theme is writing Breeze's settings itself, so its own save is
 * not taken for somebody else's.
 *
 * @param bool|null $set True or false to change it.
 * @return bool
 */
function blueworx_cache_repairing( $set = null ) {
	static $on = false;

	if ( null !== $set ) {
		$on = (bool) $set;
	}

	return $on;
}

/**
 * After somebody saves Breeze's Advanced tab, puts the never-cache rules right
 * at the end of that same request.
 *
 * Breeze's screen cleans each address as it saves, which spoils the pattern
 * written for a site without trailing slashes, so checkout could be cached
 * until the next dashboard visit. Breeze saves through admin-ajax, and writes
 * its own files during the save, so the repair waits for the end of the request
 * and then rebuilds them.
 *
 * @return void
 */
function blueworx_cache_repair_after_breeze_save() {
	static $queued = false;

	if ( $queued || blueworx_cache_repairing() ) {
		return;
	}

	$queued = true;
	add_action( 'shutdown', 'blueworx_cache_repair_now' );
}

/**
 * Puts the two safety settings back now, when somebody changed them.
 *
 * @return void
 */
function blueworx_cache_repair_now() {
	if ( is_multisite() || ! current_user_can( blueworx_staff_capability() ) ) {
		return;
	}

	if ( ! function_exists( 'blueworx_is_breeze_active' ) || ! blueworx_is_breeze_active() || blueworx_cache_setup_is_due( true, get_option( BLUEWORX_CACHE_SETUP_OPTION ) ) ) {
		return;
	}

	$roles   = function_exists( 'breeze_all_wp_user_roles' ) ? breeze_all_wp_user_roles() : array_keys( wp_roles()->get_names() );
	$entries = blueworx_cache_never_site_urls();
	$basic   = get_option( 'breeze_basic_settings', array() );
	$adv     = get_option( 'breeze_advanced_settings', array() );

	$stale = blueworx_cache_never_stale( get_option( BLUEWORX_CACHE_NEVER_WRITTEN_OPTION, array() ), $entries );

	if ( ! blueworx_cache_safety_drifted( $basic, $adv, $roles, $entries, $stale ) ) {
		return;
	}

	update_option( 'breeze_basic_settings', blueworx_breeze_safe_basic( $basic, $roles ) );
	blueworx_cache_never_write( $entries );
	blueworx_breeze_rebuild( false );
}

/**
 * Applies the standard to Breeze, once, from an administrator's dashboard visit.
 *
 * An admin request rather than a visitor's, because Breeze rewrites files when
 * its settings change, and that is not work to put in front of a visitor.
 *
 * @return void
 */
function blueworx_apply_cache_setup() {
	if ( is_multisite() || wp_doing_ajax() || ! current_user_can( blueworx_staff_capability() ) ) {
		return;
	}

	if ( ! function_exists( 'blueworx_is_breeze_active' ) || ! blueworx_cache_setup_is_due( blueworx_is_breeze_active(), get_option( BLUEWORX_CACHE_SETUP_OPTION ) ) ) {
		return;
	}

	$roles = function_exists( 'breeze_all_wp_user_roles' ) ? breeze_all_wp_user_roles() : array_keys( wp_roles()->get_names() );

	update_option( 'breeze_basic_settings', blueworx_breeze_standard_basic( get_option( 'breeze_basic_settings', array() ), $roles ) );
	update_option( 'breeze_varnish_cache', blueworx_breeze_standard_varnish( get_option( 'breeze_varnish_cache', array() ) ) );

	blueworx_cache_never_write( blueworx_cache_never_site_urls() );

	blueworx_breeze_rebuild( true );

	update_option(
		BLUEWORX_CACHE_SETUP_OPTION,
		array(
			'version' => blueworx_cache_setup_version(),
			'time'    => time(),
		),
		false
	);
}

/**
 * Whether Object Cache Pro is installed.
 *
 * @return bool True when its plugin folder is there.
 */
function blueworx_object_cache_pro_installed() {
	if ( class_exists( 'RedisCachePro\Plugin' ) ) {
		return true;
	}

	return defined( 'WP_PLUGIN_DIR' ) && file_exists( WP_PLUGIN_DIR . '/object-cache-pro/object-cache-pro.php' );
}

/**
 * Where Object Cache Pro stands on this site.
 *
 * @return string See blueworx_object_cache_pro_state().
 */
function blueworx_object_cache_pro_site_state() {
	global $wp_object_cache;

	$config  = defined( 'WP_REDIS_CONFIG' ) ? WP_REDIS_CONFIG : null;
	$running = is_object( $wp_object_cache ) && 0 === strpos( get_class( $wp_object_cache ), 'RedisCachePro\\' );

	return blueworx_object_cache_pro_state( blueworx_object_cache_pro_installed(), $config, $running );
}

/**
 * The Cache setup rows for the Cache screen.
 *
 * @return array Row markup keyed by label.
 */
function blueworx_cache_setup_rows() {
	$applied = get_option( BLUEWORX_CACHE_SETUP_OPTION );

	if ( function_exists( 'blueworx_is_breeze_active' ) && blueworx_is_breeze_active() ) {
		$breeze = is_array( $applied ) && ! empty( $applied['time'] )
			? blueworx_ds_badge( __( 'Standard settings', 'blueworx-labs-wordpress' ), 'success', true )
				. '<p class="bw-field__help">' . esc_html(
					sprintf(
						/* translators: %s: how long ago, e.g. "5 mins". */
						__( 'Set to the BlueWorx standard %s ago: page cache on, nothing cached for anyone signed in, checkout, cart and account pages never cached, Varnish cleared with it. Minify and script delay are left as they were.', 'blueworx-labs-wordpress' ),
						human_time_diff( (int) $applied['time'], time() )
					)
				) . '</p>'
			: blueworx_ds_badge( __( 'Waiting', 'blueworx-labs-wordpress' ), 'warning', true )
				. '<p class="bw-field__help">' . esc_html__( 'The standard settings are applied the next time an administrator opens the dashboard.', 'blueworx-labs-wordpress' ) . '</p>';
	} else {
		$breeze = blueworx_ds_badge( __( 'Not installed', 'blueworx-labs-wordpress' ), 'neutral', true )
			. '<p class="bw-field__help">' . esc_html__( 'Install and switch on Breeze and it is set up for you.', 'blueworx-labs-wordpress' ) . '</p>';
	}

	$messages = array(
		'missing'       => array( __( 'Not installed', 'blueworx-labs-wordpress' ), 'neutral', __( 'Cloudways installs and licenses Object Cache Pro on every site. It is not here: ask Cloudways to switch it on for this application.', 'blueworx-labs-wordpress' ) ),
		'needs_licence' => array( __( 'Not set up', 'blueworx-labs-wordpress' ), 'warning', __( 'Installed, but wp-config.php has no licence token for it. Ask Cloudways to finish its set-up; the theme does not handle the licence.', 'blueworx-labs-wordpress' ) ),
		'off'           => array( __( 'Not running', 'blueworx-labs-wordpress' ), 'warning', __( 'Set up, but the object cache is not switched on. Check Redis is on for this application in Cloudways, then enable it from the Object Cache Pro screen.', 'blueworx-labs-wordpress' ) ),
		'on'            => array( __( 'Running', 'blueworx-labs-wordpress' ), 'success', __( 'Object Cache Pro is serving the object cache.', 'blueworx-labs-wordpress' ) ),
	);
	$state    = $messages[ blueworx_object_cache_pro_site_state() ];
	$ocp      = blueworx_ds_badge( $state[0], $state[1], true ) . '<p class="bw-field__help">' . esc_html( $state[2] ) . '</p>';
	$advice   = 'on' === blueworx_object_cache_pro_site_state() ? blueworx_object_cache_pro_advice( defined( 'WP_REDIS_CONFIG' ) ? WP_REDIS_CONFIG : null ) : array();

	if ( $advice ) {
		$ocp .= '<p class="bw-field__help">' . esc_html(
			sprintf(
				/* translators: %s: setting names, e.g. "async_flush, prefetch". */
				__( 'Recommended settings missing from wp-config.php: %s. Ask the server to add them; the theme cannot edit wp-config.php.', 'blueworx-labs-wordpress' ),
				implode( ', ', $advice )
			)
		) . '</p>';
	}

	$rows = array();

	$rows[ __( 'Breeze', 'blueworx-labs-wordpress' ) ]           = $breeze;
	$rows[ __( 'Object Cache Pro', 'blueworx-labs-wordpress' ) ] = $ocp;

	return $rows;
}

if ( blueworx_feature_enabled( 'cache_setup' ) ) {
	add_action( 'admin_init', 'blueworx_apply_cache_setup' );
	add_action( 'admin_init', 'blueworx_keep_cache_safe', 20 );
	add_action( 'update_option_breeze_advanced_settings', 'blueworx_cache_repair_after_breeze_save' );
}
