<?php
/**
 * Plugin check: which installed plugins are flagged, and how the list is kept.
 *
 * Run with: php tests/php/plugin-check-test.php
 *
 * @package BlueWorxLabs
 */

// A command-line script WordPress never loads: its stubs carry core's own
// unprefixed names, and its working variables are never seen by a site.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.

require __DIR__ . '/stubs.php';

function add_action( $hook, $callback ) {
	return true;
}

function _n( $single, $plural, $number ) {
	return 1 === $number ? $single : $plural;
}

function blueworx_ds_notice( $args ) {
	return '[' . $args['title'] . '|' . $args['actions'] . ']';
}

function blueworx_ds_button( $args ) {
	return '<a href="' . $args['href'] . '">' . $args['label'] . '</a>';
}

require dirname( __DIR__, 2 ) . '/includes/plugin-check.php';

$url = blueworx_plugin_check_url();
check( 'the list is read from the foundation v1 tag', $url, 'https://raw.githubusercontent.com/blueworx-io/bluegroup_core_foundation/v1/approved-plugins.json' );

// Slugs.
check( 'slug is the folder', blueworx_plugin_check_slug( 'surecart/surecart.php' ), 'surecart' );
check( 'slug of a single-file plugin is the file name', blueworx_plugin_check_slug( 'hello.php' ), 'hello' );

// Parsing.
check( 'garbage is not a list', blueworx_plugin_check_parse( 'nope' ), null );
check( 'missing plugins key is not a list', blueworx_plugin_check_parse( '{"updated":"x"}' ), null );
$parsed = blueworx_plugin_check_parse( '{"updated":"x","plugins":{"surecart":{"name":"SureCart"}}}' );
check( 'a list parses to slug => entry', array_keys( $parsed ), array( 'surecart' ) );

// Flagging.
$installed = array(
	'surecart/surecart.php'                               => array( 'Name' => 'SureCart' ),
	'blueworx-labs-clubhouse/blueworx-labs-clubhouse.php' => array( 'Name' => 'Clubhouse V1' ),
	'hello.php'                                           => array( 'Name' => 'Hello' ),
);
$approved  = array(
	'surecart'              => array(),
	'blueworx-clubhouse-v2' => array(),
);
check(
	'unlisted plugins are flagged, listed ones are not',
	array_keys( blueworx_plugin_check_flagged( $installed, $approved ) ),
	array( 'blueworx-labs-clubhouse/blueworx-labs-clubhouse.php', 'hello.php' )
);
check( 'an empty list flags everything', count( blueworx_plugin_check_flagged( $installed, array() ) ), 3 );
check( 'nothing installed, nothing flagged', blueworx_plugin_check_flagged( array(), $approved ), array() );

// Rules beyond the named plugins: a prefix that approves our own, and named
// plugins that stay unapproved whatever the prefix says.
$rules_json = '{"approved_prefixes":{"blueworx-":"Ours."},"not_approved":{"blueworx-labs-clubhouse":"Clubhouse V1."},"plugins":{}}';
$rules      = blueworx_plugin_check_parse_rules( $rules_json );
check( 'prefixes are read', $rules['prefixes'], array( 'blueworx-' ) );
check( 'not approved plugins are read', $rules['blocked'], array( 'blueworx-labs-clubhouse' ) );
check(
	'a list with no rules has none',
	blueworx_plugin_check_parse_rules( '{"plugins":{}}' ),
	array(
		'prefixes' => array(),
		'blocked'  => array(),
	)
);
check(
	'garbage has no rules',
	blueworx_plugin_check_parse_rules( 'nope' ),
	array(
		'prefixes' => array(),
		'blocked'  => array(),
	)
);

check( 'a named plugin is approved', blueworx_plugin_check_is_approved( 'surecart', $approved, $rules ), true );
check( 'a plugin of ours is approved by its prefix', blueworx_plugin_check_is_approved( 'blueworx-forge-client', $approved, $rules ), true );
check( 'Clubhouse V1 stays unapproved despite the prefix', blueworx_plugin_check_is_approved( 'blueworx-labs-clubhouse', $approved, $rules ), false );
check( 'the prefix needs its dash', blueworx_plugin_check_is_approved( 'blueworxish', $approved, $rules ), false );
check( 'with no rules only named plugins are approved', blueworx_plugin_check_is_approved( 'blueworx-forge-client', $approved, array() ), false );

$ours = array(
	'blueworx-forge-client/blueworx-forge-client.php'     => array(),
	'blueworx-labs-clubhouse/blueworx-labs-clubhouse.php' => array(),
	'hello.php'                                           => array(),
);
check(
	'flagging follows the rules',
	array_keys( blueworx_plugin_check_flagged( $ours, $approved, $rules ) ),
	array( 'blueworx-labs-clubhouse/blueworx-labs-clubhouse.php', 'hello.php' )
);

// Fetching and keeping the list.
$GLOBALS['http'][ $url ] = array(
	'updated'           => 'now',
	'approved_prefixes' => array( 'blueworx-' => 'Ours.' ),
	'plugins'           => array( 'surecart' => array( 'name' => 'SureCart' ) ),
);
$list                    = blueworx_plugin_check_list();
check( 'a fetch gives the list, with SureRank, SureForms Pro and Forge always on it', array_keys( $list['plugins'] ), array( 'surecart', 'surerank', 'sureforms-pro', 'blueworx-forge', 'blueworx-forge-client' ) );
check( 'a fetch gives the rules', $list['rules']['prefixes'], array( 'blueworx-' ) );
check( 'a fetch is stamped', $list['fetched'] > 0, true );

$last = get_option( 'blueworx_approved_plugins_last_good' );
check( 'the last good list is kept', isset( $last['plugins']['surecart'] ), true );

$calls = $GLOBALS['calls'];
blueworx_plugin_check_list();
check( 'a second look in the same day does not fetch again', $GLOBALS['calls'], $calls );

// A failed fetch keeps the last good list and its date.
$stamp = $list['fetched'];
unset( $GLOBALS['http'][ $url ] );
$kept = blueworx_plugin_check_list( true );
check( 'a failed fetch keeps the last good list', array_keys( $kept['plugins'] ), array( 'surecart', 'surerank', 'sureforms-pro', 'blueworx-forge', 'blueworx-forge-client' ) );
check( 'a failed fetch keeps the old date', $kept['fetched'], $stamp );
check( 'a failed fetch keeps the rules', $kept['rules']['prefixes'], array( 'blueworx-' ) );

// No list ever: nothing to compare against.
$GLOBALS['options']    = array();
$GLOBALS['transients'] = array();
$none                  = blueworx_plugin_check_list( true );
check( 'no list known gives null, not an empty list', $none['plugins'], null );

// The filter supplies a list.
$GLOBALS['filters']['blueworx_approved_plugins'] = static function () {
	return array( 'hello' => array() );
};
$supplied                                        = blueworx_plugin_check_list();
check( 'the filter can supply the list', array_keys( $supplied['plugins'] ), array( 'hello' ) );

// Approved plugins that are not installed yet.
$approved_full = array(
	'surecart'         => array(
		'name'    => 'SureCart',
		'install' => 'wordpress.org',
	),
	'breeze'           => array(
		'name'    => 'Breeze',
		'install' => 'wordpress.org',
	),
	'object-cache-pro' => array( 'name' => 'Object Cache Pro' ),
);
check(
	'approved plugins not installed are missing, installed ones are not',
	array_keys( blueworx_plugin_check_missing( $installed, $approved_full ) ),
	array( 'breeze', 'object-cache-pro' )
);
check( 'a single-file plugin counts as installed', blueworx_plugin_check_missing( array( 'hello.php' => array() ), array( 'hello' => array() ) ), array() );

check( 'a wordpress.org plugin can be installed from here', blueworx_plugin_check_installable( $approved_full['breeze'] ), true );
check( 'a plugin with no source cannot', blueworx_plugin_check_installable( $approved_full['object-cache-pro'] ), false );
check( 'a plugin from elsewhere cannot', blueworx_plugin_check_installable( array( 'install' => 'github' ) ), false );

$missing = blueworx_plugin_check_missing( $installed, $approved_full );
check(
	'only ticked plugins that are missing and installable are installed',
	blueworx_plugin_check_install_request( array( 'breeze', 'object-cache-pro', 'surecart', 'evil-plugin', '../x' ), $missing ),
	array( 'breeze' )
);
check( 'a request that is not a list installs nothing', blueworx_plugin_check_install_request( 'breeze', $missing ), array() );
check( 'nothing ticked installs nothing', blueworx_plugin_check_install_request( null, $missing ), array() );

check( 'the package comes from wordpress.org', blueworx_plugin_check_package( 'breeze' ), 'https://downloads.wordpress.org/plugin/breeze.latest-stable.zip' );

// Hello Dolly.
$with_hello = array(
	'hello.php'             => array(),
	'surecart/surecart.php' => array(),
);
check( 'Hello Dolly is removed when nothing uses it', blueworx_plugin_check_hello_files( $with_hello, array( 'surecart/surecart.php' ) ), array( 'hello.php' ) );
check( 'the wordpress.org copy of Hello Dolly is removed too', blueworx_plugin_check_hello_files( array( 'hello-dolly/hello.php' => array() ), array() ), array( 'hello-dolly/hello.php' ) );
check( 'Hello Dolly is kept while it is switched on', blueworx_plugin_check_hello_files( array( 'hello.php' => array() ), array( 'hello.php' ) ), array() );
check( 'nothing to remove when it is gone', blueworx_plugin_check_hello_files( array( 'surecart/surecart.php' => array() ), array() ), array() );

// SureRank, SureForms Pro and Forge are always on the list.
$merged = blueworx_plugin_check_with_baseline( array( 'surecart' => array( 'name' => 'SureCart' ) ) );
check( 'SureRank, SureForms Pro and Forge join a fetched list', array_keys( $merged ), array( 'surecart', 'surerank', 'sureforms-pro', 'blueworx-forge', 'blueworx-forge-client' ) );
check( 'SureRank installs from wordpress.org', blueworx_plugin_check_installable( $merged['surerank'] ), true );
check( 'SureForms Pro is paid, so it is installed by hand', blueworx_plugin_check_installable( $merged['sureforms-pro'] ), false );
$have_both = array(
	'surerank/surerank.php'           => array(),
	'sureforms-pro/sureforms-pro.php' => array(),
);
check( 'Forge is ours, so it is installed by hand', blueworx_plugin_check_installable( $merged['blueworx-forge'] ), false );
check( 'and so is the Forge client', blueworx_plugin_check_installable( $merged['blueworx-forge-client'] ), false );
check(
	'Forge and its client are approved by name, even with no prefix rule',
	array_keys(
		blueworx_plugin_check_flagged(
			array(
				'blueworx-forge/blueworx-forge.php' => array(),
				'blueworx-forge-client/blueworx-forge-client.php' => array(),
			),
			$merged
		)
	),
	array()
);
check( 'both are approved, not flagged', array_keys( blueworx_plugin_check_flagged( $have_both, $merged ) ), array() );
check( 'all show as missing when not installed', array_keys( blueworx_plugin_check_missing( array(), $merged ) ), array( 'surecart', 'surerank', 'sureforms-pro', 'blueworx-forge', 'blueworx-forge-client' ) );
$named = blueworx_plugin_check_with_baseline( array( 'surerank' => array( 'name' => 'SureRank SEO' ) ) );
check( 'the fetched list wins on the name', $named['surerank']['name'], 'SureRank SEO' );
check( 'and the baseline fills in how to install', $named['surerank']['install'], 'wordpress.org' );
check( 'no list known stays no list', blueworx_plugin_check_with_baseline( null ), null );

// The notice.
check( 'no notice when nothing is flagged', blueworx_plugin_check_notice_html( 0, 'u' ), '' );
check( 'one plugin reads singular', false !== strpos( blueworx_plugin_check_notice_html( 1, 'u' ), '1 plugin not on' ), true );
check( 'several read plural', false !== strpos( blueworx_plugin_check_notice_html( 3, 'u' ), '3 plugins not on' ), true );

finish();
