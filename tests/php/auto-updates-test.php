<?php
/**
 * The rule that makes this theme update itself.
 *
 * The filter has to answer for exactly one theme and leave every other theme's
 * answer alone — including a deliberate "no" set elsewhere, which this must
 * never overturn. That is text in, text out, so it runs here rather than in a
 * browser. What only a running site can show is that WordPress reads the answer
 * as "forced on", and tests/admin-theme.spec.js covers that.
 *
 * Run with: php tests/php/auto-updates-test.php
 *
 * @package BlueWorxLabs
 */

// The shared WordPress stand-ins. Kept apart from the docblock above, which
// phpcs otherwise reads as this statement's rather than the file's.
require __DIR__ . '/stubs.php';

// This script stands in for WordPress rather than being loaded into it, so its
// stubs have to carry core's names.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter -- Same: the hook arguments are part of the signature.

function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {}
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {}

$GLOBALS['site_options'] = array();

function get_site_option( $name, $fallback = false ) {
	return array_key_exists( $name, $GLOBALS['site_options'] ) ? $GLOBALS['site_options'][ $name ] : $fallback;
}

function update_site_option( $name, $value ) {
	$GLOBALS['site_options'][ $name ] = $value;
}

define( 'BLUEWORX_THEME_SLUG', 'blueworx-labs-wordpress-theme' );

require __DIR__ . '/../../includes/auto-updates.php';

$ours  = (object) array( 'theme' => 'blueworx-labs-wordpress-theme' );
$other = (object) array( 'theme' => 'twentytwentyfive' );
$child = (object) array( 'theme' => 'blueworx-child' );

echo "This theme answers only for itself\n";

check( 'it updates itself', blueworx_force_own_auto_update( null, $ours ), true );
check( 'and says so even where the site has said no', blueworx_force_own_auto_update( false, $ours ), true );

echo "\nAnd never speaks for anyone else\n";

check( 'another theme keeps its own answer', blueworx_force_own_auto_update( null, $other ), null );
check( 'including a deliberate no', blueworx_force_own_auto_update( false, $other ), false );
check( 'and a yes', blueworx_force_own_auto_update( true, $other ), true );
check( 'a child theme of this one is left alone', blueworx_force_own_auto_update( null, $child ), null );

echo "\nAnd it survives being handed something odd\n";

// WordPress hands plugin and translation items through other filters, but a
// stray one here carries no `theme` property at all.
check( 'a plugin item', blueworx_force_own_auto_update( null, (object) array( 'plugin' => 'blueworx-labs-wordpress/blueworx-labs-wordpress.php' ) ), null );
check( 'an item with no theme name', blueworx_force_own_auto_update( null, (object) array() ), null );
check( 'and no item at all', blueworx_force_own_auto_update( null, null ), null );

echo "\nPlugins and themes switch auto-updates on by themselves\n";

$first = blueworx_auto_update_plan( array( 'a/a.php', 'b/b.php' ), array(), array() );
check( 'the first time, everything installed is switched on', $first['enabled'], array( 'a/a.php', 'b/b.php' ) );
check( 'and remembered as seen', $first['seen'], array( 'a/a.php', 'b/b.php' ) );

$later = blueworx_auto_update_plan( array( 'a/a.php', 'b/b.php' ), array( 'a/a.php' ), array( 'a/a.php', 'b/b.php' ) );
check( 'one switched off by hand stays off', $later['enabled'], array( 'a/a.php' ) );

$added = blueworx_auto_update_plan( array( 'a/a.php', 'c/c.php' ), array( 'a/a.php' ), array( 'a/a.php', 'b/b.php' ) );
check( 'a newly installed one is switched on', $added['enabled'], array( 'a/a.php', 'c/c.php' ) );
check( 'one that goes missing for a moment is not forgotten, so it is not switched on again', $added['seen'], array( 'a/a.php', 'b/b.php', 'c/c.php' ) );

$kept = blueworx_auto_update_plan( array( 'a/a.php' ), array( 'a/a.php', 'gone/gone.php' ), array( 'a/a.php' ) );
check( 'existing settings are kept, even for something no longer installed', $kept['enabled'], array( 'a/a.php', 'gone/gone.php' ) );

$again = blueworx_auto_update_plan( array( 'a/a.php', 'b/b.php' ), $first['enabled'], $first['seen'] );
check( 'running again changes nothing', $again, $first );

$prior = blueworx_auto_update_plan( array( 'a/a.php', 'b/b.php' ), array( 'a/a.php' ), array(), true );
check( 'a site that already had its own list gets nothing switched on the first time', $prior['enabled'], array( 'a/a.php' ) );
check( 'but what is installed is noted', $prior['seen'], array( 'a/a.php', 'b/b.php' ) );

$after = blueworx_auto_update_plan( array( 'a/a.php', 'b/b.php', 'c/c.php' ), $prior['enabled'], $prior['seen'], false );
check( 'and what is installed afterwards is switched on', $after['enabled'], array( 'a/a.php', 'c/c.php' ) );

$gone = blueworx_auto_update_forget( array( 'a/a.php', 'b/b.php' ), 'b/b.php' );
check( 'a deleted plugin is forgotten', $gone, array( 'a/a.php' ) );
$back = blueworx_auto_update_plan( array( 'a/a.php', 'b/b.php' ), array( 'a/a.php' ), $gone );
check( 'and switched on again when it is installed again', $back['enabled'], array( 'a/a.php', 'b/b.php' ) );

$empty = blueworx_auto_update_plan( array( 'a/a.php' ), array(), array(), false );
check( 'with nothing seen after the last plugin was deleted, a new one is still switched on', $empty['enabled'], array( 'a/a.php' ) );

// Deleting a plugin before the first look must not write the seen list.
blueworx_auto_update_forget_plugin( 'a/a.php', true );
check( 'a delete before the first look leaves the seen list unwritten', array_key_exists( 'blueworx_auto_update_seen_plugins', $GLOBALS['site_options'] ), false );

$GLOBALS['site_options']['blueworx_auto_update_seen_plugins'] = array( 'a/a.php', 'b/b.php' );
blueworx_auto_update_forget_plugin( 'a/a.php', true );
check( 'once it exists, a delete takes the plugin off it', $GLOBALS['site_options']['blueworx_auto_update_seen_plugins'], array( 'b/b.php' ) );
blueworx_auto_update_forget_plugin( 'b/b.php', false );
check( 'a delete that failed changes nothing', $GLOBALS['site_options']['blueworx_auto_update_seen_plugins'], array( 'b/b.php' ) );

finish();
