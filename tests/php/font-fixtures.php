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
		// One table, head (flags 1), 64 bytes long (0x40), then the tables as a real
		// Brotli stream: one stored block of the 64 bytes, then an empty last block.
		$tables = "\x01\x40";
		$stream = "\xF0\x03\x10" . $body . "\x03";
		// Signature, flavour, length, one table, reserved, sizes, then version and notes (none).
		$header = 'wOF2OTTO' . pack( 'N', 48 + strlen( $tables ) + strlen( $stream ) ) . pack( 'n', 1 ) . pack( 'n', 0 ) . pack( 'N', 12 + 16 + 64 ) . pack( 'N', strlen( $stream ) ) . str_repeat( "\0", 24 );

		return $header . $tables . $stream;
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

/**
 * Unpacks a Brotli stream made only of stored (uncompressed) blocks.
 *
 * Stands in for PHP's brotli extension, which the checks cannot count on, for
 * the woff2 files above. Anything it cannot read is treated as damaged, as the
 * real thing would.
 *
 * @param string $data A Brotli stream.
 * @return string|false What it unpacks to, or false.
 */
function font_fixture_brotli( $data ) {
	$at   = 0;
	$bits = function ( $n ) use ( $data, &$at ) {
		$value = 0;

		for ( $i = 0; $i < $n; $i++, $at++ ) {
			if ( ( $at >> 3 ) >= strlen( $data ) ) {
				return null;
			}

			$value |= ( ( ord( $data[ $at >> 3 ] ) >> ( $at & 7 ) ) & 1 ) << $i;
		}

		return $value;
	};

	// A window of 16 bits only.
	if ( 0 !== $bits( 1 ) ) {
		return false;
	}

	$out = '';

	while ( true ) {
		$last = $bits( 1 );

		if ( 1 === $last ) {
			return 1 === $bits( 1 ) ? $out : false;
		}

		// Four nibbles of length, then the stored-block flag.
		$nibbles = $bits( 2 );
		$length  = $bits( 16 );

		if ( 0 !== $last || 0 !== $nibbles || null === $length || 1 !== $bits( 1 ) ) {
			return false;
		}

		$at    = ( $at + 7 ) & ~7;
		$chunk = substr( $data, $at >> 3, $length + 1 );

		if ( strlen( $chunk ) !== $length + 1 ) {
			return false;
		}

		$out .= $chunk;
		$at  += 8 * strlen( $chunk );
	}
}

/**
 * The options table, for the font lock's own queries: a row goes in only when
 * there is none, and goes only when it still holds the value given.
 */
class Fonts_Test_Wpdb {
	/**
	 * Table name.
	 *
	 * @var string
	 */
	public $options = 'wp_options';

	/**
	 * Rows the last query changed.
	 *
	 * @var int
	 */
	public $rows_affected = 0;

	/**
	 * As wpdb::prepare().
	 *
	 * @param string $query   SQL with placeholders.
	 * @param mixed  ...$args Values.
	 * @return mixed
	 */
	public function prepare( $query, ...$args ) {
		return array( $query, $args );
	}

	/**
	 * As wpdb::query().
	 *
	 * @param array $prepared From prepare().
	 * @return mixed
	 */
	public function query( $prepared ) {
		list( $sql, $args )  = $prepared;
		$this->rows_affected = 0;
		$there               = array_key_exists( $args[0], $GLOBALS['options'] );

		if ( 0 === strpos( $sql, 'INSERT IGNORE' ) && ! $there ) {
			$GLOBALS['options'][ $args[0] ] = $args[1];
			$this->rows_affected            = 1;
		}

		if ( 0 === strpos( $sql, 'DELETE' ) && $there && (string) $GLOBALS['options'][ $args[0] ] === $args[1] ) {
			unset( $GLOBALS['options'][ $args[0] ] );
			$this->rows_affected = 1;
		}

		return $this->rows_affected;
	}

	/**
	 * As wpdb::get_var().
	 *
	 * @param array $prepared From prepare().
	 * @return mixed
	 */
	public function get_var( $prepared ) {
		$value = array_key_exists( $prepared[1][0], $GLOBALS['options'] ) ? (string) $GLOBALS['options'][ $prepared[1][0] ] : null;

		// A check can make another request act between reading the lock and clearing it.
		if ( isset( $GLOBALS['after_lock_read'] ) ) {
			call_user_func( $GLOBALS['after_lock_read'] );
		}

		return $value;
	}
}

/**
 * Sets a check up for uploaded fonts: the options table the font lock uses,
 * and the stand-in for PHP's brotli extension, which the checks cannot count on.
 *
 * @return void
 */
function font_fixture_setup() {
	$GLOBALS['wpdb']                                   = new Fonts_Test_Wpdb();
	$GLOBALS['filters']['blueworx_design_font_brotli'] = function () {
		return 'font_fixture_brotli';
	};
}
