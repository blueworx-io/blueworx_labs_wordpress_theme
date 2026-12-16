<?php
/**
 * Existing comments are saved to a file, then removed, once.
 *
 * Run with: php tests/php/comments-removal-test.php
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter

require __DIR__ . '/stubs.php';


function blueworx_feature_enabled( $key ) {
	return true;
}
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {}
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['registered'][ $hook ] = $callback;
}
function get_post_type( $post = null ) {
	return false;
}
function current_user_can( $cap ) {
	return ! empty( $GLOBALS['admin'] );
}
function wp_update_comment_count_now( $post_id ) {
	$GLOBALS['recounted'][] = $post_id;
}
function wp_raise_memory_limit( $context = 'admin' ) {
	return false;
}
function wp_doing_ajax() {
	return ! empty( $GLOBALS['ajax'] );
}
function wp_doing_cron() {
	return false;
}
function add_option( $name, $value = '', $deprecated = '', $autoload = true ) {
	if ( array_key_exists( $name, $GLOBALS['options'] ) ) {
		return false;
	}
	$GLOBALS['options'][ $name ] = $value;
	return true;
}
function delete_option( $name ) {
	unset( $GLOBALS['options'][ $name ] );
	return true;
}
function wp_mkdir_p( $dir ) {
	return is_dir( $dir ) || @mkdir( $dir, 0777, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A check makes this fail on purpose.
}
function wp_upload_dir( $time = null, $create = true ) {
	return array( 'basedir' => $GLOBALS['uploads'] );
}
function wp_delete_file( $path ) {
	unlink( $path );
}
function clean_comment_cache( $ids ) {
	$GLOBALS['cleaned'] = array_merge( $GLOBALS['cleaned'], (array) $ids );
}
function wp_cache_delete( $key, $group = '' ) {}
function _n( $single, $plural, $number, $domain = '' ) {
	return 1 === $number ? $single : $plural;
}
function maybe_serialize( $value ) {
	return is_array( $value ) || is_object( $value ) ? serialize( $value ) : (string) $value; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
}
function maybe_unserialize( $value ) {
	return is_string( $value ) && preg_match( '/^[aOs]:\d+:/', $value ) ? unserialize( $value ) : $value; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
}
if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}
function number_format_i18n( $n ) {
	return (string) $n;
}

/**
 * A database holding comments, answering only the queries the code makes.
 */
class Fake_Wpdb {
	/**
	 * Comments table name.
	 *
	 * @var string
	 */
	public $comments = 'wp_comments';
	/**
	 * Comment meta table name.
	 *
	 * @var string
	 */
	public $commentmeta = 'wp_commentmeta';
	/**
	 * Posts table name.
	 *
	 * @var string
	 */
	public $posts = 'wp_posts';
	/**
	 * Options table name.
	 *
	 * @var string
	 */
	public $options = 'wp_options';
	/**
	 * Queries run.
	 *
	 * @var array
	 */
	public $log = array();
	/**
	 * Comment rows by id.
	 *
	 * @var array
	 */
	public $rows = array();
	/**
	 * The last database error, as the real one keeps it.
	 *
	 * @var string
	 */
	public $last_error = '';
	/**
	 * Comment meta rows by comment id.
	 *
	 * @var array
	 */
	public $meta = array();

	public function prepare( $sql, ...$args ) {
		// Like the real one: a list of values, or the values one after another.
		return array( $sql, ( 1 === count( $args ) && is_array( $args[0] ) ) ? $args[0] : $args );
	}
	public function get_var( $q ) {
		$this->last_error = '';
		if ( ! empty( $GLOBALS['fail_count'] ) && false === strpos( $q[0], 'SELECT option_value' ) ) {
			$this->last_error = 'Lost connection';
			return null;
		}
		if ( false !== strpos( $q[0], 'SELECT option_value' ) ) {
			// A check sets this to show a write that did not reach the database.
			if ( isset( $GLOBALS['db_option_frozen'] ) && array_key_exists( $q[1][0], $GLOBALS['db_option_frozen'] ) ) {
				return $GLOBALS['db_option_frozen'][ $q[1][0] ];
			}
			return array_key_exists( $q[1][0], $GLOBALS['options'] ) ? maybe_serialize( $GLOBALS['options'][ $q[1][0] ] ) : null;
		}
		return count( $this->in_scope( 0 ) );
	}
	public function get_results( $q, $output = OBJECT ) {
		$this->last_error = '';
		$id               = $q[1][0];
		return isset( $this->meta[ $id ] ) ? $this->meta[ $id ] : array();
	}
	public function get_col( $q ) {
		$this->last_error = '';
		if ( ! empty( $GLOBALS['fail_list'] ) && false !== strpos( $q[0], 'SELECT c.comment_ID' ) ) {
			$this->last_error = 'Lost connection';
			return array();
		}
		if ( false !== strpos( $q[0], 'SELECT ID FROM wp_posts' ) ) {
			return array_values( array_filter( array( 7, 8 ), static fn( $id ) => $id > $q[1][0] ) );
		}
		$ids = array_map( static fn( $row ) => $row->comment_ID, $this->in_scope( $q[1][0] ) );
		return array_slice( $ids, 0, blueworx_comments_removal_batch_size() );
	}
	public function get_row( $q ) {
		$this->last_error = '';
		if ( isset( $GLOBALS['fail_read'] ) && $GLOBALS['fail_read'] === $q[1][0] ) {
			$this->last_error = 'Lost connection';
			return null;
		}
		return isset( $this->rows[ $q[1][0] ] ) ? $this->rows[ $q[1][0] ] : null;
	}
	public function esc_like( $text ) {
		return addcslashes( $text, '_%' . chr( 92 ) );
	}
	public function query( $q ) {
		$this->log[] = $q;
		// The options table, which holds the lock: each statement is one atomic step.
		if ( is_array( $q ) && 0 === strpos( $q[0], 'INSERT IGNORE INTO wp_options' ) ) {
			if ( array_key_exists( $q[1][0], $GLOBALS['options'] ) ) {
				return 0;
			}
			$GLOBALS['options'][ $q[1][0] ] = $q[1][1];
			return 1;
		}
		if ( is_array( $q ) && 0 === strpos( $q[0], 'UPDATE wp_options SET option_value = %s WHERE option_name = %s AND option_value = %s' ) ) {
			if ( isset( $GLOBALS['options'][ $q[1][1] ] ) && (string) $GLOBALS['options'][ $q[1][1] ] === (string) $q[1][2] ) {
				$GLOBALS['options'][ $q[1][1] ] = $q[1][0];
				return 1;
			}
			return 0;
		}
		if ( is_array( $q ) && 0 === strpos( $q[0], 'UPDATE wp_options SET option_value = %s WHERE option_name = %s AND option_value LIKE' ) ) {
			if ( isset( $GLOBALS['options'][ $q[1][1] ] ) && substr( (string) $GLOBALS['options'][ $q[1][1] ], -strlen( stripslashes( substr( $q[1][2], 1 ) ) ) ) === stripslashes( substr( $q[1][2], 1 ) ) ) {
				$GLOBALS['options'][ $q[1][1] ] = $q[1][0];
				return 1;
			}
			return 0;
		}
		if ( is_array( $q ) && 0 === strpos( $q[0], 'DELETE FROM wp_options' ) ) {
			$tail = stripslashes( substr( $q[1][1], 1 ) );
			if ( isset( $GLOBALS['options'][ $q[1][0] ] ) && substr( (string) $GLOBALS['options'][ $q[1][0] ], -strlen( $tail ) ) === $tail ) {
				unset( $GLOBALS['options'][ $q[1][0] ] );
				return 1;
			}
			return 0;
		}
		if ( ! empty( $GLOBALS['die_on_delete'] ) && is_array( $q ) && 0 === strpos( $q[0], 'DELETE FROM wp_comments' ) ) {
			$GLOBALS['die_on_delete'] = false;
			throw new RuntimeException( 'the request died' );
		}
		if ( ! empty( $GLOBALS['fail_delete'] ) && is_array( $q ) && 0 === strpos( $q[0], 'DELETE FROM wp_comments' ) ) {
			return false;
		}
		if ( is_array( $q ) && 0 === strpos( $q[0], 'DELETE FROM wp_comments' ) ) {
			foreach ( $q[1] as $id ) {
				unset( $this->rows[ $id ] );
			}
		}
		return 0;
	}
	/**
	 * Comments past $after that are plain comments on a post type that is not kept.
	 *
	 * @param int $after Last comment id seen.
	 * @return array
	 */
	private function in_scope( $after ) {
		$out    = array();
		$kept   = blueworx_comments_removal_keep_post_types();
		$sorted = $this->rows;
		ksort( $sorted );
		foreach ( $sorted as $id => $row ) { // The real query orders by id.
			if ( $id > $after && in_array( $row->comment_type, blueworx_comments_removal_types(), true ) && ! in_array( $row->post_type, $kept, true ) ) {
				$out[] = $row;
			}
		}
		return $out;
	}
}

function comment_row( $id, $type, $content, $extra = array() ) {
	return (object) array_merge(
		array(
			'comment_ID'           => $id,
			'post_ID'              => 7,
			'post_title'           => 'A post',
			'post_type'            => $type,
			'comment_type'         => 'comment',
			'comment_approved'     => '1',
			'comment_date'         => '2026-01-01 10:00:00',
			'comment_author'       => 'Ann',
			'comment_author_email' => 'ann@example.com',
			'comment_author_url'   => '',
			'comment_author_IP'    => '203.0.113.9',
			'comment_parent'       => 0,
			'comment_content'      => $content,
		),
		$extra
	);
}

$GLOBALS['uploads']   = sys_get_temp_dir() . '/bw-comments-test-' . getmypid();
$GLOBALS['cleaned']   = array();
$GLOBALS['recounted'] = array();
$GLOBALS['admin']     = true;

require __DIR__ . '/../../includes/disable-comments.php';
require __DIR__ . '/../../includes/comments-removal.php';

echo "A spreadsheet cannot run a comment as a formula\n";
check( 'plain text is left alone', blueworx_comments_removal_cell( 'Hello' ), 'Hello' );
check( '= gets an apostrophe', blueworx_comments_removal_cell( '=HYPERLINK("x")' ), "'=HYPERLINK(\"x\")" );
check( '+ gets an apostrophe', blueworx_comments_removal_cell( '+1' ), "'+1" );
check( '- gets an apostrophe', blueworx_comments_removal_cell( '-1' ), "'-1" );
check( '@ gets an apostrophe', blueworx_comments_removal_cell( '@sum' ), "'@sum" );
check( 'empty stays empty', blueworx_comments_removal_cell( '' ), '' );

echo "\nOne line of the file\n";
$line = blueworx_comments_removal_line( comment_row( 3, 'post', "Line one,\n\"quoted\"" ) );
check( 'commas, quotes and new lines stay inside one cell', str_getcsv( $line, ',', '"', '' )[11], "Line one,\n\"quoted\"" );
check( 'the email is in the file', in_array( 'ann@example.com', str_getcsv( $line, ',', '"', '' ), true ), true );

echo "\nThe download only ever serves a file this code made\n";
check( 'a made-up name', blueworx_comments_removal_path( '../../wp-config.php' ), '' );
check( 'a name with the wrong shape', blueworx_comments_removal_path( 'comments-x.csv' ), '' );
check( 'a plain .csv name is not ours', blueworx_comments_removal_path( 'comments-2026-01-01-000000-abcdefghijklmnop.csv' ), '' );
check( 'not a string', blueworx_comments_removal_path( array() ), '' );

echo "\nThe removal\n";
$wpdb = new Fake_Wpdb();

// phpcs:disable WordPress.DB.SlowDBQuery -- Rows of a stand-in comment meta table, not a query.
$wpdb->meta[2] = array(
	array(
		'meta_key'   => 'rating',
		'meta_value' => '5',
	),
);
// phpcs:enable WordPress.DB.SlowDBQuery

$wpdb->rows = array(
	1 => comment_row( 1, 'post', 'first', array( 'user_id' => 12 ) ),
	2 => comment_row( 2, 'page', '=cmd|calc' ),
	3 => comment_row( 3, 'portal', 'SureDash space comment' ),
	4 => comment_row( 4, 'post', 'spam one', array( 'comment_approved' => 'spam' ) ),
	5 => comment_row( 5, 'shop_order', 'Order paid by card', array( 'comment_type' => 'order_note' ) ),
	6 => comment_row( 6, 'product', 'Great product, five stars' ),
	7 => comment_row( 7, 'post', 'a review someone else stores', array( 'comment_type' => 'review' ) ),
);

echo 'What the removal covers
';
$scope = blueworx_comments_removal_scope();
check( 'plain comments, pings and trackbacks only', array_slice( $scope[1], 0, 4 ), array( 'comment', 'pingback', 'trackback', '' ) );
check( 'the shop and SureDash post types are kept', array_slice( $scope[1], 4, 3 ), array( 'portal', 'community-post', 'community-content' ) );
check( 'orders are kept', in_array( 'shop_order', $scope[1], true ), true );
check( 'products are kept', in_array( 'product', $scope[1], true ), true );
$GLOBALS['filters']['blueworx_comments_removal_keep_post_types'] = static function ( $types ) {
	return array_merge( $types, array( 'event' ) );
};
check( 'a plugin can keep another post type', in_array( 'event', blueworx_comments_removal_keep_post_types(), true ), true );
unset( $GLOBALS['filters']['blueworx_comments_removal_keep_post_types'] );

echo '
A second request cannot run it at the same time
';
$GLOBALS['options'][ BLUEWORX_COMMENTS_REMOVAL_LOCK ] = time();
blueworx_comments_removal_maybe_run();
check( 'a held lock stops it', count( $wpdb->rows ), 7 );
$GLOBALS['options'][ BLUEWORX_COMMENTS_REMOVAL_LOCK ] = time() - 3600;
$GLOBALS['ajax']                                      = true;
blueworx_comments_removal_maybe_run();
check( 'a background request never starts it', count( $wpdb->rows ), 7 );
$GLOBALS['ajax'] = false;
echo '
A lock left by a request that died is taken over
';

blueworx_comments_removal_maybe_run();

$record = get_option( BLUEWORX_COMMENTS_REMOVED_OPTION );
check( 'it counts the comments removed', $record['count'], 3 );
check( 'the shop comments are not in the cache clean', $GLOBALS['cleaned'], array( 1, 2, 4 ) );
check( 'only what belongs to SureDash and the shop is left', array_keys( $wpdb->rows ), array( 3, 5, 6, 7 ) );
check( 'the removed ones are cleared from the cache', $GLOBALS['cleaned'], array( 1, 2, 4 ) );
check( 'the notice is not dismissed yet', $record['dismissed'], false );
check(
	'the posts keep their own comment setting, so turning the switch off puts them back',
	(bool) array_filter(
		$wpdb->log,
		static function ( $q ) {
			return is_array( $q ) && false !== strpos( $q[0], 'UPDATE wp_posts' );
		}
	),
	false
);
check( 'WordPress recounts each post that had comments', $GLOBALS['recounted'], array( 7, 8 ) );

$saved = $GLOBALS['uploads'] . '/blueworx-comments-backup/' . $record['file'];
check( 'the file exists', is_file( $saved ), true );
$csv = (string) file_get_contents( $saved );
check( 'it holds a guard line, a header and all three comments', substr_count( $csv, "\n" ), 5 );
check( 'the file starts with the PHP guard line, so a web server never sends it', 0 === strpos( $csv, BLUEWORX_COMMENTS_REMOVAL_GUARD ), true );
check( 'the guard stops PHP before any comment', 0 === strpos( $csv, '<?php __halt_compiler();' ), true );
check( 'the saved file name ends in .php', '.csv.php' === substr( $record['file'], -8 ), true );
check( 'it holds the comment text', false !== strpos( $csv, 'first' ), true );
check( 'it holds the spam comment too', false !== strpos( $csv, 'spam one' ), true );
check( 'the user the comment belonged to is in the file', false !== strpos( $csv, ',12,' ), true );
check( 'the comment meta is in the file', false !== strpos( $csv, 'rating' ), true );
check( 'the formula is made safe', false !== strpos( $csv, "'=cmd|calc" ), true );
check( 'it does not hold the SureDash comment', false === strpos( $csv, 'SureDash space comment' ), true );
check( 'nor the order note or the review', false === strpos( $csv, 'Order paid' ) && false === strpos( $csv, 'five stars' ), true );
check( 'the lock is let go', array_key_exists( BLUEWORX_COMMENTS_REMOVAL_LOCK, $GLOBALS['options'] ), false );
check( 'the folder is closed to direct web access', is_file( $GLOBALS['uploads'] . '/blueworx-comments-backup/.htaccess' ), true );
check( 'and has an index file', is_file( $GLOBALS['uploads'] . '/blueworx-comments-backup/index.php' ), true );

echo "\nThe notice\n";
$message = blueworx_comments_removal_message( $record );
check( 'says how many', 0 === strpos( $message, '3 comments were removed' ), true );
check( 'says where the copy is', false !== strpos( $message, 'uploads/blueworx-comments-backup/' . $record['file'] ), true );
check(
	'one comment reads in the singular',
	0 === strpos(
		blueworx_comments_removal_message(
			array(
				'count' => 1,
				'file'  => 'f.csv',
			)
		),
		'1 comment was removed'
	),
	true
);

echo "\nIt never happens twice\n";
$wpdb->rows[9] = comment_row( 9, 'post', 'a later comment' );
$before        = $record;
blueworx_comments_removal_maybe_run();
check( 'a later admin visit deletes nothing', isset( $wpdb->rows[9] ), true );
check( 'and the record is unchanged', get_option( BLUEWORX_COMMENTS_REMOVED_OPTION ), $before );

echo "\nA request that dies part way carries on later, into the same file\n";
$uploads_dir              = $GLOBALS['uploads'];
$GLOBALS['options']       = array();
$wpdb->rows               = array(
	21 => comment_row( 21, 'post', 'one-before-dying' ),
	22 => comment_row( 22, 'page', 'two-before-dying' ),
);
$GLOBALS['die_on_delete'] = true;
try {
	blueworx_comments_removal_run();
} catch ( RuntimeException $e ) {
	$died = $e->getMessage();
}
$half = get_option( BLUEWORX_COMMENTS_REMOVED_OPTION );
check( 'it died after the file was written', $died, 'the request died' );
check( 'the record is kept, not complete', array( $half['complete'], $half['count'], $half['pending'] ), array( false, 2, array( 21, 22 ) ) );
check( 'so it is not counted as done', blueworx_comments_removal_done(), false );
check( 'the comments were not deleted yet', array_keys( $wpdb->rows ), array( 21, 22 ) );
$half_file = $uploads_dir . '/blueworx-comments-backup/' . $half['file'];
check( 'and they are already in the file', false !== strpos( (string) file_get_contents( $half_file ), 'two-before-dying' ), true );

// A half-written row, as a request that died mid-write would leave behind.
file_put_contents( $half_file, 'half-written-row,"never', FILE_APPEND ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
$GLOBALS['filters']['blueworx_comments_removal_batch_size'] = static function () {
	return 1;
};

// The stand-in password has characters a real one never has; give the file a real-looking name.
$real_name = 'comments-2026-01-01-000000-abcdefghijklmnop.csv.php';
rename( $half_file, $uploads_dir . '/blueworx-comments-backup/' . $real_name ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
$half['file'] = $real_name;
$GLOBALS['options'][ BLUEWORX_COMMENTS_REMOVED_OPTION ] = $half;
$wpdb->rows[23] = comment_row( 23, 'post', 'arrived-after' );
// A comment with a lower id that only now falls in scope (its post type stopped being kept) is not mistaken for one already saved.
$wpdb->rows[10] = comment_row( 10, 'post', 'older-newly-eligible' );

$done = blueworx_comments_removal_run();
$text = (string) file_get_contents( $uploads_dir . '/blueworx-comments-backup/' . $real_name );
check( 'the next run finishes', $done['complete'], true );
check( 'in the same file', $done['file'], $real_name );
check( 'every comment is removed', $wpdb->rows, array() );
check( 'none is written twice', substr_count( $text, 'one-before-dying' ), 1 );
check( 'the one that arrived later is in the file too', substr_count( $text, 'arrived-after' ), 1 );
check( 'the half-written tail was cut off', false === strpos( $text, 'half-written-row' ), true );
check( 'one header only', substr_count( $text, 'comment_ID' ), 1 );
check( 'the older comment that became eligible is saved too', substr_count( $text, 'older-newly-eligible' ), 1 );
check( 'the count covers them all', $done['count'], 4 );
check( 'nothing is left pending', isset( $done['pending'] ), false );
check( 'and now it counts as done', blueworx_comments_removal_done(), true );
unlink( $uploads_dir . '/blueworx-comments-backup/' . $real_name );
unset( $GLOBALS['filters']['blueworx_comments_removal_batch_size'] );
$GLOBALS['options'] = array();
$GLOBALS['cleaned'] = array();
$wpdb->rows         = array();

echo "\nAn earlier finished removal is not run again by an update\n";
$GLOBALS['options'] = array(
	BLUEWORX_COMMENTS_REMOVED_OPTION => array(
		'count'     => 5,
		'file'      => 'comments-2026-01-01-000000-abcdefghijklmnop.csv.php',
		'time'      => 1,
		'dismissed' => false,
	),
);
$wpdb->rows         = array( 1 => comment_row( 1, 'post', 'added since' ) );
blueworx_comments_removal_maybe_run();
check( 'a record without the new flag counts as finished', blueworx_comments_removal_done(), true );
check( 'a later comment is left alone', array_keys( $wpdb->rows ), array( 1 ) );

echo "\nA backup that cannot be found right now keeps its record\n";
$record_before      = array(
	'count'     => 2,
	'file'      => 'comments-2026-01-01-000000-abcdefghijklmnop.csv.php',
	'time'      => 1,
	'dismissed' => false,
	'complete'  => false,
	'pending'   => array( 1 ),
);
$GLOBALS['options'] = array( BLUEWORX_COMMENTS_REMOVED_OPTION => $record_before );
$answer             = blueworx_comments_removal_run();
check( 'it stops with a reason', is_wp_error( $answer ) ? $answer->get_error_code() : null, 'file_missing' );
check( 'the record is as it was', get_option( BLUEWORX_COMMENTS_REMOVED_OPTION ), $record_before );
check( 'and nothing was deleted', array_keys( $wpdb->rows ), array( 1 ) );

echo "\nA request that lost the lock stops\n";
$GLOBALS['options'] = array( BLUEWORX_COMMENTS_REMOVAL_LOCK => time() . ':someone-else' );
$answer             = blueworx_comments_removal_run( 'my-token' );
check( 'it stops with lock_lost', is_wp_error( $answer ) ? $answer->get_error_code() : null, 'lock_lost' );
check( 'and deletes nothing', array_keys( $wpdb->rows ), array( 1 ) );
blueworx_comments_removal_unlock( 'my-token' );
check( 'it cannot release a lock that is not its own', array_key_exists( BLUEWORX_COMMENTS_REMOVAL_LOCK, $GLOBALS['options'] ), true );
blueworx_comments_removal_unlock( 'someone-else' );
check( 'the owner can', array_key_exists( BLUEWORX_COMMENTS_REMOVAL_LOCK, $GLOBALS['options'] ), false );


/**
 * Sets up a fresh removal of three comments, and returns the folder it saves to.
 *
 * @param object $wpdb The fake database.
 * @return string
 */
function fresh_removal( $wpdb ) {
	$GLOBALS['options'] = array();
	$GLOBALS['cleaned'] = array();
	$wpdb->rows         = array(
		31 => comment_row( 31, 'post', 'safe-one' ),
		32 => comment_row( 32, 'post', 'safe-two' ),
		33 => comment_row( 33, 'post', 'safe-three' ),
	);
	foreach ( (array) glob( $GLOBALS['uploads'] . '/blueworx-comments-backup/comments-*' ) as $f ) {
		unlink( $f );
	}
	return $GLOBALS['uploads'] . '/blueworx-comments-backup/';
}

/**
 * Gives the saved file a name the download accepts (the stand-in password has characters a real one never has).
 *
 * @param int $n A digit to keep names apart.
 * @return array The record, now naming the renamed file.
 */
function legit_file( $n ) {
	$rec  = get_option( BLUEWORX_COMMENTS_REMOVED_OPTION );
	$dir  = $GLOBALS['uploads'] . '/blueworx-comments-backup/';
	$name = 'comments-2026-01-0' . $n . '-000000-abcdefghijklmnop.csv.php';
	rename( $dir . $rec['file'], $dir . $name ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
	$rec['file'] = $name;
	update_option( BLUEWORX_COMMENTS_REMOVED_OPTION, $rec );
	return $rec;
}

echo "\nA comment that cannot be read is never deleted\n";
$GLOBALS['uploads'] = $uploads_dir;
fresh_removal( $wpdb );
$GLOBALS['fail_read'] = 32;
$answer               = blueworx_comments_removal_run();
unset( $GLOBALS['fail_read'] );
check( 'it stops with a reason', is_wp_error( $answer ) ? $answer->get_error_code() : null, 'not_read' );
check( 'every comment is still in the database', array_keys( $wpdb->rows ), array( 31, 32, 33 ) );
check( 'nothing is recorded as done', blueworx_comments_removal_done(), false );
$answer = blueworx_comments_removal_run();
check( 'the next try, with the database back, finishes', is_wp_error( $answer ) ? 'error' : $answer['complete'], true );
check( 'all three are in the file', substr_count( (string) file_get_contents( $uploads_dir . '/blueworx-comments-backup/' . $answer['file'] ), 'safe-' ), 3 );
check( 'and gone from the database', $wpdb->rows, array() );

echo "\nNothing is deleted unless the record is shown to be saved\n";
fresh_removal( $wpdb );
$first = blueworx_comments_removal_run(); // Start the record.
// Make a run whose saved record never reaches the database.
fresh_removal( $wpdb );
$GLOBALS['db_option_frozen'] = array( BLUEWORX_COMMENTS_REMOVED_OPTION => null );
$answer                      = blueworx_comments_removal_run();
unset( $GLOBALS['db_option_frozen'] );
check( 'it stops when the record cannot be confirmed', is_wp_error( $answer ) ? $answer->get_error_code() : null, 'not_saved' );
check( 'and deleted nothing', array_keys( $wpdb->rows ), array( 31, 32, 33 ) );

echo "\nA failed delete keeps the batch for the next visit\n";
fresh_removal( $wpdb );
$GLOBALS['fail_delete'] = true;
$answer                 = blueworx_comments_removal_run();
$kept                   = legit_file( 1 );
unset( $GLOBALS['fail_delete'] );
check( 'it stops with a reason', is_wp_error( $answer ) ? $answer->get_error_code() : null, 'not_deleted' );
check( 'it is not marked complete', $kept['complete'], false );
check( 'the batch is still pending', $kept['pending'], array( 31, 32, 33 ) );
$answer = blueworx_comments_removal_run();
check( 'the next visit finishes it', is_wp_error( $answer ) ? 'error' : $answer['complete'], true );
check( 'the comments are gone', $wpdb->rows, array() );
check( 'each is in the file once', substr_count( (string) file_get_contents( $uploads_dir . '/blueworx-comments-backup/' . $answer['file'] ), 'safe-two' ), 1 );

echo "\nA copy that has lost part of itself stops the removal\n";
fresh_removal( $wpdb );
$GLOBALS['fail_delete'] = true;
$answer                 = blueworx_comments_removal_run();
unset( $GLOBALS['fail_delete'] );
$kept = legit_file( 2 );
$copy = $uploads_dir . '/blueworx-comments-backup/' . $kept['file'];
file_put_contents( $copy, substr( (string) file_get_contents( $copy ), 0, 120 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
$answer = blueworx_comments_removal_run();
check( 'it stops with a reason', is_wp_error( $answer ) ? $answer->get_error_code() : null, 'file_short' );
check( 'and deletes nothing', array_keys( $wpdb->rows ), array( 31, 32, 33 ) );

echo "\nA request that waited for the lock does not run it again\n";
fresh_removal( $wpdb );
$GLOBALS['option_cache'] = array( BLUEWORX_COMMENTS_REMOVED_OPTION => false ); // This request read the record earlier, when there was none.

$GLOBALS['options'][ BLUEWORX_COMMENTS_REMOVED_OPTION ] = array(
	'count'     => 5,
	'file'      => '',
	'time'      => 1,
	'dismissed' => false,
	'complete'  => true,
);
check( 'the stale read says not done', blueworx_comments_removal_done(), false );
blueworx_comments_removal_maybe_run();
check( 'the database says done, so nothing is deleted', array_keys( $wpdb->rows ), array( 31, 32, 33 ) );
unset( $GLOBALS['option_cache'] );
$GLOBALS['options'] = array();

echo "\nA saved copy that was replaced by another of the same size is not trusted\n";
fresh_removal( $wpdb );
$GLOBALS['fail_delete'] = true;
blueworx_comments_removal_run();
$kept = legit_file( 3 );
unset( $GLOBALS['fail_delete'] );
$copy = $uploads_dir . '/blueworx-comments-backup/' . $kept['file'];
$text = (string) file_get_contents( $copy );
file_put_contents( $copy, str_replace( 'safe-two', 'xxxx-two', $text ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
check( 'the file is the same size', strlen( $text ), filesize( $copy ) );
$answer = blueworx_comments_removal_run();
check( 'it stops with a reason', is_wp_error( $answer ) ? $answer->get_error_code() : null, 'file_bad' );
check( 'and deletes nothing', array_keys( $wpdb->rows ), array( 31, 32, 33 ) );

echo "\nA damaged start of the file stops the removal\n";
fresh_removal( $wpdb );
$GLOBALS['fail_delete'] = true;
blueworx_comments_removal_run();
$kept = legit_file( 4 );
unset( $GLOBALS['fail_delete'] );
$copy = $uploads_dir . '/blueworx-comments-backup/' . $kept['file'];
$text = (string) file_get_contents( $copy );
file_put_contents( $copy, str_replace( 'comment_ID', 'comment_XX', $text ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
$answer = blueworx_comments_removal_run();
check( 'it stops with a reason', is_wp_error( $answer ) ? $answer->get_error_code() : null, 'file_bad' );
check( 'and deletes nothing', array_keys( $wpdb->rows ), array( 31, 32, 33 ) );

echo "\nA list or a count that cannot be read is not an empty one\n";
fresh_removal( $wpdb );
$GLOBALS['fail_count'] = true;
$answer                = blueworx_comments_removal_run();
unset( $GLOBALS['fail_count'] );
check( 'a count that fails stops with a reason', is_wp_error( $answer ) ? $answer->get_error_code() : null, 'not_read' );
check( 'and the removal is not marked done', blueworx_comments_removal_done(), false );
$GLOBALS['fail_list'] = true;
$answer               = blueworx_comments_removal_run();
unset( $GLOBALS['fail_list'] );
check( 'a list that fails stops with a reason', is_wp_error( $answer ) ? $answer->get_error_code() : null, 'not_read' );
check( 'and the removal is not marked done either', blueworx_comments_removal_done(), false );
check( 'the comments are still there', array_keys( $wpdb->rows ), array( 31, 32, 33 ) );

echo "\nA site with no comments\n";
$GLOBALS['options'] = array();
$wpdb->rows         = array( 3 => comment_row( 3, 'portal', 'kept' ) );
blueworx_comments_removal_maybe_run();
$none = get_option( BLUEWORX_COMMENTS_REMOVED_OPTION );
check( 'is marked done with a count of nothing', $none['count'], 0 );
check( 'with no file made', $none['file'], '' );

echo "\nOnly an administrator triggers it\n";
$GLOBALS['options'] = array();
$GLOBALS['admin']   = false;
$wpdb->rows         = array( 1 => comment_row( 1, 'post', 'x' ) );
blueworx_comments_removal_maybe_run();
check( 'a visitor who is not an administrator deletes nothing', array_keys( $wpdb->rows ), array( 1 ) );
check( 'and nothing is recorded', blueworx_comments_removal_done(), false );

echo "\nIf the file cannot be saved, nothing is deleted\n";
$GLOBALS['admin']   = true;
$GLOBALS['uploads'] = $GLOBALS['uploads'] . '/blueworx-comments-backup/index.php/nope'; // A folder under a file: cannot be made.
blueworx_comments_removal_maybe_run();
check( 'the comment is still there', array_keys( $wpdb->rows ), array( 1 ) );
check( 'nothing is recorded, so it tries again', blueworx_comments_removal_done(), false );
check( 'the error is kept for the notice', is_string( get_transient( BLUEWORX_COMMENTS_REMOVAL_ERROR ) ), true );

echo "\nThe handlers are registered\n";
check( 'the first admin visit runs it', $GLOBALS['registered']['admin_init'], 'blueworx_comments_removal_maybe_run' );
check( 'the notice is shown', $GLOBALS['registered']['admin_notices'], 'blueworx_comments_removal_notice' );
check( 'the download is registered', $GLOBALS['registered']['admin_post_blueworx_comments_backup_download'], 'blueworx_comments_removal_download' );

echo "\nA read-only support account never starts the removal\n";
$GLOBALS['options'] = array();
$GLOBALS['admin']   = true;
$GLOBALS['uploads'] = $uploads_dir;
$wpdb->rows         = array( 31 => comment_row( 31, 'post', 'safe-one' ) );
if ( ! function_exists( 'blueworx_readonly_current_user' ) ) {
	/**
	 * A read-only support account; defined here, when this check runs, so the earlier ones see an ordinary administrator.
	 *
	 * @return object
	 */
	function blueworx_readonly_current_user() {
		return (object) array( 'ID' => 5 );
	}
}
blueworx_comments_removal_maybe_run();
check( 'it deletes nothing', array_keys( $wpdb->rows ), array( 31 ) );
check( 'and records nothing', blueworx_comments_removal_done(), false );

// Tidy the temp folder.
$base = sys_get_temp_dir() . '/bw-comments-test-' . getmypid();
foreach ( (array) glob( $base . '/blueworx-comments-backup/{,.}*', GLOB_BRACE ) as $f ) {
	if ( is_file( $f ) ) {
		unlink( $f );
	}
}
rmdir( $base . '/blueworx-comments-backup' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
rmdir( $base ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir

finish();
