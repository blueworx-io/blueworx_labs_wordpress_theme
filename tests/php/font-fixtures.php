<?php
/**
 * Font files for the checks, built by hand.
 *
 * Just whole enough to pass the checks on a font's own header: the right
 * signature, a length that matches, and tables that sit inside the file. They
 * are not fonts a browser could draw; the Playwright spec uses a real one.
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals

/**
 * The bytes of a pretend font file.
 *
 * @param string $head What it starts with: a font signature (wOF2, wOFF, OTTO or the TrueType one) gives a whole file of that type; anything else is returned as it is, padded.
 * @return string
 */
function font_fixture_bytes( $head ) {
	$body = str_repeat( 'x', 64 );

	if ( 'wOF2' === $head ) {
		// Signature, flavour, length, one table, reserved, sizes, then version and notes (none).
		$header = 'wOF2OTTO' . pack( 'N', 48 + 64 ) . pack( 'n', 1 ) . pack( 'n', 0 ) . pack( 'N', 64 ) . pack( 'N', 64 ) . str_repeat( "\0", 24 );

		return $header . $body;
	}

	if ( 'wOFF' === $head ) {
		// 44-byte header, one 20-byte table entry, then the table.
		$total  = 44 + 20 + 64;
		$header = 'wOFFOTTO' . pack( 'N', $total ) . pack( 'n', 1 ) . str_repeat( "\0", 30 );
		$entry  = 'head' . pack( 'N', 64 ) . pack( 'N', 64 ) . pack( 'N', 64 ) . pack( 'N', 0 );

		return $header . $entry . $body;
	}

	if ( "\x00\x01\x00\x00" === $head || 'OTTO' === $head ) {
		// 12-byte header, one 16-byte table entry, then the table.
		$header = $head . pack( 'n', 1 ) . str_repeat( "\0", 6 );
		$entry  = 'head' . pack( 'N', 0 ) . pack( 'N', 28 ) . pack( 'N', 64 );

		return $header . $entry . $body;
	}

	return $head . $body;
}
