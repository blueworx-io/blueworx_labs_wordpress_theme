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
 * Only the page cache basics are set. Breeze's minify and script-delay options
 * are left as they are: they break pages on some sites and need checking one
 * site at a time.
 *
 * Object Cache Pro: its settings live in wp-config.php and need a licence token
 * and Redis on the server, neither of which a theme can supply. So nothing is
 * written for it; the Cache screen says what is missing.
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
	return 1;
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
 * @param bool  $installed Whether the plugin is installed.
 * @param mixed $config    The WP_REDIS_CONFIG array from wp-config.php, or null.
 * @param bool  $running   Whether Object Cache Pro is the object cache in use.
 * @return string 'missing', 'needs_licence', 'off' or 'on'.
 */
function blueworx_object_cache_pro_state( $installed, $config, $running ) {
	if ( ! $installed ) {
		return 'missing';
	}

	if ( ! is_array( $config ) || empty( $config['token'] ) ) {
		return 'needs_licence';
	}

	return $running ? 'on' : 'off';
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
	if ( is_multisite() || wp_doing_ajax() || ! current_user_can( 'manage_options' ) ) {
		return;
	}

	if ( ! function_exists( 'blueworx_is_breeze_active' ) || ! blueworx_cache_setup_is_due( blueworx_is_breeze_active(), get_option( BLUEWORX_CACHE_SETUP_OPTION ) ) ) {
		return;
	}

	$roles = function_exists( 'breeze_all_wp_user_roles' ) ? breeze_all_wp_user_roles() : array_keys( wp_roles()->get_names() );

	update_option( 'breeze_basic_settings', blueworx_breeze_standard_basic( get_option( 'breeze_basic_settings', array() ), $roles ) );
	update_option( 'breeze_varnish_cache', blueworx_breeze_standard_varnish( get_option( 'breeze_varnish_cache', array() ) ) );

	// What Breeze does itself when its settings are saved: rebuild its cache
	// files and make sure WordPress loads its page cache.
	if ( class_exists( 'Breeze_ConfigCache' ) && method_exists( 'Breeze_ConfigCache', 'factory' ) ) {
		$config = Breeze_ConfigCache::factory();
		$config->write();
		$config->write_config_cache();
		$config->toggle_caching( true );
	}

	do_action( 'breeze_clear_all_cache' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Breeze's own hook.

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
						__( 'Set to the BlueWorx standard %s ago: page cache on, nothing cached for anyone signed in, Varnish cleared with it. Minify and script delay are left as they were.', 'blueworx-labs-wordpress' ),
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
		'missing'       => array( __( 'Not installed', 'blueworx-labs-wordpress' ), 'neutral', __( 'Object Cache Pro is a paid plugin. Once installed, it needs a licence token and Redis on the server.', 'blueworx-labs-wordpress' ) ),
		'needs_licence' => array( __( 'Needs a licence', 'blueworx-labs-wordpress' ), 'warning', __( 'Installed, but wp-config.php has no WP_REDIS_CONFIG with a licence token. Add it, with Redis switched on for this server.', 'blueworx-labs-wordpress' ) ),
		'off'           => array( __( 'Not running', 'blueworx-labs-wordpress' ), 'warning', __( 'Licensed, but the object cache is not switched on. Enable it from the Object Cache Pro screen.', 'blueworx-labs-wordpress' ) ),
		'on'            => array( __( 'Running', 'blueworx-labs-wordpress' ), 'success', __( 'Object Cache Pro is serving the object cache.', 'blueworx-labs-wordpress' ) ),
	);
	$state    = $messages[ blueworx_object_cache_pro_site_state() ];
	$ocp      = blueworx_ds_badge( $state[0], $state[1], true ) . '<p class="bw-field__help">' . esc_html( $state[2] ) . '</p>';

	$rows = array();

	$rows[ __( 'Breeze', 'blueworx-labs-wordpress' ) ]           = $breeze;
	$rows[ __( 'Object Cache Pro', 'blueworx-labs-wordpress' ) ] = $ocp;

	return $rows;
}

if ( blueworx_feature_enabled( 'cache_setup' ) ) {
	add_action( 'admin_init', 'blueworx_apply_cache_setup' );
}
