<?php
/**
 * The functions with a row of their own draw the same line icons as the rest
 * of the sidebar.
 *
 * Without an entry in the icon map a row keeps its dashicon, a filled glyph
 * drawn bigger than the line icons round it.
 *
 * Run with: php tests/php/feature-page-icons-test.php
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals

require __DIR__ . '/stubs.php';

require __DIR__ . '/../../includes/admin-menu-icons.php';

echo "Every function with a row of its own has a line icon\n";
foreach ( array( 'blueworx-support', 'blueworx-speed-check', 'blueworx-mcp', 'blueworx-tracking', 'blueworx-translation', 'blueworx-email-log' ) as $slug ) {
	$icon = blueworx_get_admin_menu_icon( $slug );
	check( $slug . ' has one', '' !== $icon, true );
	$drawn_alike = false !== strpos( $icon, 'class="bw-menu-icon"' );
	$drawn_alike = $drawn_alike && false !== strpos( $icon, 'width="19" height="19"' );
	check( $slug . ' is drawn like the rest', $drawn_alike, true );
}

echo "\nThe icons asked for\n";
check( 'Support access is bot-minus', false !== strpos( blueworx_get_admin_menu_icon( 'blueworx-support' ), 'M22 19h-6' ), true );
check( 'Google speed check is circle-gauge', false !== strpos( blueworx_get_admin_menu_icon( 'blueworx-speed-check' ), 'M15.6 2.7a10 10 0 1 0 5.7 5.7' ), true );

finish();
