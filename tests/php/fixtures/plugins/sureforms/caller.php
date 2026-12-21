<?php
/**
 * Stands in for SureForms asking WordPress for no-cache headers: the theme reads
 * which plugin folder the call came from.
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals

/**
 * Asks for no-cache from a file in the plugin's folder.
 *
 * @param array $headers Headers.
 * @return array
 */
function sureforms_stand_in_nocache( $headers ) {
	nocache_headers();

	return $headers;
}
