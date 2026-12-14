/**
 * Fails a local run early, and in English, when the harness is not running.
 *
 * The suite now defaults to the local harness, so the commonest way to get
 * nothing useful is to run it before starting one. Without this the first spec
 * dies on ECONNREFUSED partway through a navigation, which reads like a bug in
 * the test rather than a machine that has nothing listening on the port.
 *
 * Scoped to localhost on purpose. A staging or CI URL that does not answer is a
 * real failure and is left to report itself as one.
 *
 * Once the harness answers, the store-page fixtures are seeded (see below).
 */

import { spawnSync } from 'node:child_process';
import { existsSync, mkdirSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

import { removeFakeStore } from './fake-store.js';
import { baseURL, isHarness } from './test-target.js';

const REPO = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const WP_ROOT = join(REPO, '.wp-test', 'wp');
const WP_LOAD = join(WP_ROOT, 'wp-load.php');
const MU_PLUGINS = join(WP_ROOT, 'wp-content', 'mu-plugins');
const TEST_HOOKS = join(MU_PLUGINS, 'blueworx-store-test-hooks.php');
const TEST_SPECTRA = join(MU_PLUGINS, 'blueworx-fake-spectra-headers.php');
const TEST_PLUGIN = join(WP_ROOT, 'wp-content', 'plugins', 'blueworx-test-plugin', 'blueworx-test-plugin.php');

/**
 * The mu-plugin the dashboard specs rely on: exercises the store pages' five
 * filters the way another plugin would.
 */
const TEST_HOOKS_PHP = `<?php
/**
 * Plugin Name: BlueWorx store pages test hooks
 * Description: Exercises the store pages and Source column filters the way another plugin would. Test fixture only.
 */

// Listens for the theme's ready signal the way a client plugin would, and
// prints what it heard, so tests/theme-skeleton.spec.js can read it off a page.
add_action( 'blueworx_theme_ready', static function ( $version ) {
	$GLOBALS['bw_test_ready'][] = array( $version, function_exists( 'blueworx_store_dashboard_screen' ) );
} );

add_action( 'wp_head', static function () {
	$heard = isset( $GLOBALS['bw_test_ready'] ) ? $GLOBALS['bw_test_ready'] : array();
	if ( ! $heard ) {
		echo '<!-- blueworx_theme_ready: never -->';
		return;
	}
	printf( '<!-- blueworx_theme_ready: %s, store loaded: %s, times: %d -->', esc_html( $heard[0][0] ), $heard[0][1] ? 'yes' : 'no', count( $heard ) );
} );

add_shortcode( 'bw_store_test_panel', static function () {
	return '<p id="test-panel">TEST PANEL</p>';
} );

// Draws a list the way SureCart's Component does: a fixed id, props through
// surecart/components/props, then a footer script that finds the list by id
// and fills it. Two on one page is what the customer dashboard does with
// the subscriptions list, for tests/store-dashboard.spec.js.
if ( ! class_exists( 'Bw_Test_Sc_Component' ) ) {
	class Bw_Test_Sc_Component {
		protected $id = '';
		public function __call( $method, $params ) {
			return call_user_func_array( array( $this, $method ), $params );
		}
		protected function id( $id ) {
			$this->id = $id;
			return $this;
		}
		protected function with( $data ) {
			apply_filters( 'surecart/components/props', $data, 'bw-test-sc-list', $this );
			return $this;
		}
		protected function render() {
			$id = $this->id;
			add_action( 'wp_footer', static function () use ( $id ) {
				echo '<script>(function(){var c=document.querySelector("#' . esc_js( $id ) . '");if(c){c.textContent="FILLED";}})();</script>';
			} );
			return '<div class="bw-test-sc-list" id="' . esc_attr( $id ) . '"></div>';
		}
	}
}
add_shortcode( 'bw_test_sc_list', static function () {
	return ( new Bw_Test_Sc_Component() )->id( 'bw-test-sc-list' )->with( array() )->render();
} );

add_filter( 'blueworx_store_views', static function ( $views ) {
	$views[] = array(
		'key'       => 'club',
		'label'     => 'Club',
		'title'     => 'Your club',
		'lede'      => 'A view another plugin added.',
		'icon'      => 'calendar',
		'where'     => 'both',
		'shortcode' => 'bw_store_test_panel',
	);
	return $views;
} );

add_filter( 'blueworx_store_panel', static function ( $html, $key ) {
	return 'dashboard' === $key ? '<p id="test-welcome">WELCOME</p>' . $html : $html;
}, 10, 2 );

add_filter( 'blueworx_store_context', static function ( $context ) {
	$context['site_name']  = 'Fixture Club';
	$context['home_label'] = 'Back to Fixture Club';
	return $context;
} );

add_filter( 'blueworx_store_checkout_links', static function ( $links ) {
	$links[] = array( 'label' => 'Fixture terms', 'href' => home_url( '/terms-fixture/' ) );
	return $links;
} );

// Names a page in the Pages list's Source column, the way a plugin that
// built one would.
add_filter( 'blueworx_page_source', static function ( $label, $post_id ) {
	$page = get_post( $post_id );
	return $page && 'claimed-fixture' === $page->post_name ? 'Fixture page' : $label;
}, 10, 2 );

// Answers the approved plugins list's download here, instead of letting it go to
// GitHub. The filter below swaps the list's contents, but the theme still
// fetches the real file first (on the first admin screen after the daily cache
// is empty, and on every "Check again"), so a slow or unreachable GitHub added
// up to five seconds to those requests and made tests/plugin-check.spec.js time
// out at random. A fetch that succeeds at once also gives the screen a real
// "last fetched" time to show.
add_filter( 'pre_http_request', static function ( $pre, $args, $url ) {
	if ( false === strpos( (string) $url, 'approved-plugins.json' ) ) {
		return $pre;
	}
	return array(
		'headers'  => array(),
		'body'     => '{"plugins":{}}',
		'response' => array( 'code' => 200, 'message' => 'OK' ),
		'cookies'  => array(),
		'filename' => null,
	);
}, 10, 3 );

// Stands in for the approved plugins list: 'none' approves nothing, anything
// else approves everything installed. Driven by tests/fixtures/plugin-check.php.
// The real list is never used here: once the harness could fetch it, the
// plugins it installs were flagged and the notice landed on every admin screen.
add_filter( 'blueworx_approved_plugins', static function ( $list ) {
	$mode = get_option( 'bw_test_approved_mode' );
	if ( 'none' === $mode || 'prefix' === $mode ) {
		return array();
	}
	// 'baseline' is the list as the theme builds it from an empty fetch: only
	// what it always carries, SureRank and SureForms Pro.
	if ( 'baseline' === $mode ) {
		return blueworx_plugin_check_with_baseline( array() );
	}
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$all = array();
	foreach ( array_keys( get_plugins() ) as $file ) {
		$all[ false !== strpos( $file, '/' ) ? strtok( $file, '/' ) : basename( $file, '.php' ) ] = array();
	}
	// 'missing' adds two approved plugins that are not installed: one the
	// screen can install, and one that has to be installed by hand.
	if ( 'missing' === $mode ) {
		$all['bw-test-installable'] = array( 'name' => 'BW Test Installable', 'install' => 'wordpress.org' );
		$all['bw-test-by-hand']     = array( 'name' => 'BW Test By Hand' );
	}
	return $all;
} );

// The list's prefix rules: none, unless 'prefix' approves the bw-test- stand-ins
// by their name alone. The real list's rules are never used here.
add_filter( 'blueworx_approved_plugin_rules', static function () {
	$prefix = 'prefix' === get_option( 'bw_test_approved_mode' );
	return array( 'prefixes' => $prefix ? array( 'bw-test-' ) : array(), 'blocked' => array() );
} );

// Installs the stand-in from a zip in the theme's fixtures, never wordpress.org.
add_filter( 'blueworx_plugin_check_package', static function ( $url, $slug ) {
	return 'bw-test-installable' === $slug ? get_template_directory() . '/tests/fixtures/bw-test-installable.zip' : $url;
}, 10, 2 );

// Claims the dashboard address only when the request asks it to, so the same
// site can prove both "dressed here" and "redirected there".
add_filter( 'blueworx_store_dashboard_url', static function ( $url ) {
	return isset( $_GET['bw_claim'] ) ? home_url( '/claimed-fixture/' ) : $url; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
} );

// Supplies a design preset and a font the way Clubhouse V2 supplies its skins,
// and reads the named styles back the way any plugin would, for
// tests/design-system.spec.js.
add_filter( 'blueworx_design_fonts', static function ( $fonts ) {
	$fonts['fixture-mono'] = array( 'label' => 'Fixture Mono', 'family' => 'Fixture Mono', 'stack' => '"Fixture Mono", monospace', 'files' => array() );
	return $fonts;
} );

add_filter( 'blueworx_design_presets', static function ( $presets ) {
	$presets['fixture'] = array(
		'label'       => 'Fixture preset',
		'description' => 'A preset another plugin added.',
		'settings'    => array( 'primary' => '#c6f24e', 'heading_font' => 'fixture-mono', 'corners' => 'square' ),
	);
	return $presets;
} );

add_action( 'wp_head', static function () {
	if ( function_exists( 'blueworx_design_tokens' ) ) {
		$tokens = blueworx_design_tokens();
		printf( '<!-- design tokens seen: %d, primary: %s -->', count( $tokens ), esc_html( $tokens['--color-primary'] ) );
	}
} );

// Hands whoever is signed in a download nonce of their own, so
// tests/design-download.spec.js can prove a member holding a valid one is
// still refused — the only way to reach the capability check.
add_action( 'wp_head', static function () {
	if ( is_user_logged_in() ) {
		printf( '<!-- design download nonce: %s -->', esc_html( wp_create_nonce( 'blueworx_download_design' ) ) );
	}
} );

// Stray buffered output before the download handler runs, as a noisy plugin or
// a displayed notice would make, when the request asks for it.
add_action( 'admin_init', static function () {
	if ( isset( $_GET['bw_noise'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		ob_start();
		echo 'NOISE';
	}
} );

// Reads the signed-in user's role every way another plugin might, for
// tests/view-as-role.spec.js: off the current user, off a fresh get_userdata(),
// and by asking current_user_can() for a role by name.
$bw_test_roles = static function () {
	if ( ! is_user_logged_in() ) {
		return;
	}
	$user = wp_get_current_user();
	printf( '<!-- bw_test_roles: %s -->', esc_html( implode( ',', (array) $user->roles ) ) );
	printf( '<!-- bw_test_userdata_roles: %s -->', esc_html( implode( ',', (array) get_userdata( $user->ID )->roles ) ) );
	printf( '<!-- bw_test_can: subscriber=%d administrator=%d -->', current_user_can( 'subscriber' ) ? 1 : 0, current_user_can( 'administrator' ) ? 1 : 0 );
};
add_action( 'admin_footer', $bw_test_roles );
add_action( 'wp_footer', $bw_test_roles );

// Writes the signed-in user's roles back the way a careless plugin would, from
// the user object it was handed, when the request asks it to.
add_action( 'admin_init', static function () {
	$how = isset( $_GET['bw_test_role_write'] ) ? sanitize_key( $_GET['bw_test_role_write'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$user = wp_get_current_user();
	if ( 'remove' === $how && $user->roles ) {
		$user->remove_role( $user->roles[0] );
	} elseif ( 'meta' === $how ) {
		update_user_meta( $user->ID, $user->cap_key, $user->caps );
	}
} );

// A plugin stylesheet that depends on the design system, as docs/design-system.md
// tells plugins to write one. WordPress drops it wherever that handle is missing.
add_action( 'admin_enqueue_scripts', static function () {
	wp_enqueue_style( 'bw-test-design-dep', home_url( '/?bw-test-design-dep=1' ), array( 'blueworx-design' ), '1' );
} );
`;

/**
 * A stand-in for Spectra Blocks Pro's header builder: the spectra_header post
 * type, and a callback on wp_body_open that prints the default header (the post
 * flagged _spectra_header_is_default), the way the real plugin does. It prints
 * only when the address asks (?bw_fake_spectra=1), so no other spec sees it, and
 * ?bw_frame_off=1 switches the theme's frame off the way a plugin with a page
 * of its own does. Test fixture only.
 */
const TEST_SPECTRA_PHP = `<?php
/**
 * Plugin Name: BlueWorx fake Spectra headers
 * Description: Stands in for Spectra Blocks Pro's header builder. Test fixture only.
 */
namespace SpectraBlocksPro\\Extensions {
	class AdvancedMenu {
		public function render_frontend_header() {
			$ids = get_posts( array( 'post_type' => 'spectra_header', 'post_status' => 'publish', 'posts_per_page' => 1, 'fields' => 'ids', 'meta_key' => '_spectra_header_is_default', 'meta_value' => '1' ) );
			if ( $ids ) {
				echo '<div class="fake-spectra-header">' . do_blocks( get_post( $ids[0] )->post_content ) . '</div>';
			}
		}
	}
}

namespace {
add_action( 'init', static function () {
	register_post_type( 'spectra_header', array( 'public' => false, 'show_ui' => false ) );
}, 5 );

if ( isset( $_GET['bw_fake_spectra'] ) ) {
	// The same class and method names as Spectra Blocks Pro 1.0.9, hooked the
	// same way (an object, on wp_body_open at priority 1), so the theme's
	// name match is tested against what the real plugin adds.
	$bw_fake_spectra_menu = new \\SpectraBlocksPro\\Extensions\\AdvancedMenu();
	add_action( 'wp_body_open', array( $bw_fake_spectra_menu, 'render_frontend_header' ), 1 );
}

if ( isset( $_GET['bw_frame_off'] ) ) {
	add_filter( 'blueworx_site_frame', '__return_false' );
}
}
`;

export default async function globalSetup() {
  // A stand-in store a crashed earlier run left behind does not outlive it.
  removeFakeStore();

  if (!isHarness) {
    return;
  }

  try {
    // Any answer at all is enough — a redirect or even a 500 proves something is
    // listening. Only a connection failure means "no harness".
    await fetch(baseURL, { method: 'HEAD' });
  } catch {
    throw new Error(
      [
        `No WordPress is answering at ${baseURL}.`,
        '',
        'The suite defaults to the local harness, which serves this working tree.',
        'Start it with:',
        '',
        '  node ../bluegroup_core_foundation/scripts/wp-test-env.mjs up --theme . --theme-slug blueworx',
        '',
        'To test a deployed site instead, set PLAYWRIGHT_BASE_URL (plus WP_ADMIN_USER,',
        'WP_ADMIN_PASS and WP_LOGIN_PATH) in .env or on the command line.',
      ].join('\n')
    );
  }

  if (!existsSync(WP_LOAD)) {
    return;
  }

  seedStoreFixtures();
}

/**
 * Seeds the pages the store specs drive, by running PHP against the harness.
 *
 * Stand-ins for the pages SureCart seeds. CI has no SureCart; the stored id IS
 * the contract, so a page the option names is the honest fixture. Also a member
 * who is not an administrator, for the dashboard specs, and the test-hooks
 * mu-plugin those specs rely on.
 */
function seedStoreFixtures() {
  // The hooks the dashboard specs register from inside WordPress, and the fake
  // Spectra header builder. Written on every run so a harness rebuilt from
  // scratch still has them, and BEFORE the PHP below runs, so that PHP already
  // sees the fake header post type.
  mkdirSync(MU_PLUGINS, { recursive: true });
  writeFileSync(TEST_HOOKS, TEST_HOOKS_PHP);
  writeFileSync(TEST_SPECTRA, TEST_SPECTRA_PHP);

  // A plugin that does nothing, switched on by the PHP below. The theme is no
  // longer a plugin, so without this the test site has none active, and the
  // specs that check what an account can do on the Plugins screen have nothing
  // to try it on.
  mkdirSync(dirname(TEST_PLUGIN), { recursive: true });
  writeFileSync(
    TEST_PLUGIN,
    [
      '<?php',
      '/**',
      ' * Plugin Name: BlueWorx test plugin',
      ' * Description: Does nothing. Gives the test site one active plugin. Test fixture only.',
      ' */',
      '',
    ].join('\n')
  );

  const php = join(tmpdir(), 'blueworx-store-global-setup.php');
  writeFileSync(
    php,
    `<?php
require_once ${JSON.stringify(WP_LOAD)};

function bw_fixture_page( $slug, $title, $content ) {
	$existing = get_page_by_path( $slug );
	if ( $existing instanceof WP_Post ) {
		wp_update_post( array( 'ID' => $existing->ID, 'post_status' => 'publish' ) );
		return $existing->ID;
	}
	return (int) wp_insert_post( array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_name'    => $slug,
		'post_title'   => $title,
		'post_content' => $content,
	) );
}

// Stand-ins for the pages SureCart seeds. CI has no SureCart; the stored id IS
// the contract, so a page the option names is the honest fixture. The option
// names are SureCart's own (surecart_<page>_page_id, hyphen and all).
update_option( 'surecart_checkout_page_id', bw_fixture_page( 'checkout-fixture', 'Checkout fixture', '<p id="shop-content">SHOP CONTENT</p>' ) );
update_option( 'surecart_order-confirmation_page_id', bw_fixture_page( 'thanks-fixture', 'Thank you fixture', '<p id="shop-content">THANKS CONTENT</p>' ) );
update_option( 'surecart_dashboard_page_id', bw_fixture_page( 'dashboard-fixture', 'Dashboard fixture', '<p id="foreign-content">FOREIGN</p>' ) );
bw_fixture_page( 'empty-confirmation-fixture', 'Empty confirmation fixture', '<!-- wp:surecart/order-confirmation --> <!-- /wp:surecart/order-confirmation -->' );
bw_fixture_page( 'component-ids-fixture', 'Component ids fixture', '[bw_test_sc_list][bw_test_sc_list]' );
bw_fixture_page( 'claimed-fixture', 'Claimed dashboard fixture', '<p id="claimed-content">CLAIMED</p>' );
bw_fixture_page( 'design-colour-fixture', 'Colour fixture', '<p class="has-text-color" id="custom-colour" style="color:#ff0000">Red text</p>' );

// A member who is not an administrator, for the dashboard specs.
if ( ! get_user_by( 'login', 'member' ) ) {
	wp_insert_user( array( 'user_login' => 'member', 'user_pass' => 'wptest-member-pw', 'user_email' => 'member@example.com', 'display_name' => 'Pat Member', 'role' => 'subscriber' ) );
}

// One active plugin for the Plugins screen specs, written just before this ran.
require_once ABSPATH . 'wp-admin/includes/plugin.php';
if ( file_exists( WP_PLUGIN_DIR . '/blueworx-test-plugin/blueworx-test-plugin.php' ) ) {
	activate_plugin( 'blueworx-test-plugin/blueworx-test-plugin.php' );
}

// The fake Spectra header builder (a mu-plugin) is there: have the theme make its
// headers afresh, with Site styles counted as on whatever state an earlier run left,
// so the header spec never depends on what the site was doing when it was first set up.
if ( post_type_exists( 'spectra_header' ) ) {
	foreach ( get_posts( array( 'post_type' => 'spectra_header', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $bw_header_id ) {
		wp_delete_post( $bw_header_id, true );
	}
	delete_option( 'blueworx_spectra_headers' );
	delete_option( 'blueworx_default_spectra_header' );
	$bw_legacy = get_option( 'blueworx_frame_legacy', null );
	if ( is_array( $bw_legacy ) ) {
		$bw_legacy['frame_on'] = true;
		update_option( 'blueworx_frame_legacy', $bw_legacy );
	}
	blueworx_spectra_headers_maybe_install();
}

echo (int) get_option( 'surecart_checkout_page_id' ) > 0 ? 'seeded' : 'failed';
`
  );
  const res = spawnSync('php', [php], { encoding: 'utf8' });
  rmSync(php, { force: true });

  if (res.status !== 0 || res.stdout.trim() !== 'seeded') {
    // Fail loudly. Continuing would produce a wall of store-spec failures whose
    // cause is this, not the plugin.
    throw new Error(
      `global-setup: could not seed the store fixture pages (exit ${res.status}). ` +
        `stdout=${res.stdout?.trim()} stderr=${res.stderr?.trim()}`
    );
  }

  console.log('global-setup: store fixture pages seeded.');
}
