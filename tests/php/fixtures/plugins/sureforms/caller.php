<?php
/**
 * Stands in for SureForms asking WordPress for no-cache headers: the theme reads
 * which plugin folder the call came from.
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals

/**
 * Passes the headers through the theme's filter from a file in the plugin's folder.
 *
 * @param array $headers Headers.
 * @return array
 */
function sureforms_stand_in_nocache( $headers ) {
	return blueworx_guest_cache_on_nocache_headers( $headers );
}
