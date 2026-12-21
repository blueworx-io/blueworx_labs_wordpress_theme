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
	if ( isset( $GLOBALS['wpdb'] ) ) {
		$GLOBALS['wpdb']->log[] = 'CLEAN';
	}
	$GLOBALS['cleaned'] = array_merge( $GLOBALS['cleaned'], (array) $ids );
}
function wp_cache_delete( $key, $group = '' ) {}
function wp_schedule_single_event( $time, $hook ) {
	$GLOBALS['cron'][ $hook ] = $time;
	return true;
}
function wp_clear_scheduled_hook( $hook ) {
	unset( $GLOBALS['cron'][ $hook ] );
	return 1;
}
function add_management_page( $title, $menu_title, $cap, $slug, $callback = '' ) {
	$GLOBALS['menu_pages'][] = $slug;
	return $slug;
}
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
	/**
	 * What the rows and meta were when the open transaction began.
	 *
	 * @var array|null
	 */
	public $snapshot = null;
	/**
	 * The mark each connection holds in its session variable, by connection.
	 *
	 * @var array
	 */
	public $marks = array();

	public function close() {
		$this->log[]    = 'CLOSE';
		$this->snapshot = null;
		$this->marks    = array();
		return true;
	}
	public function check_connection( $allow_bail = true ) {
		$this->log[] = 'CONNECT';
		return true;
	}
	public function prepare( $sql, ...$args ) {
		// Like the real one: a list of values, or the values one after another.
		return array( $sql, ( 1 === count( $args ) && is_array( $args[0] ) ) ? $args[0] : $args );
	}
	public function get_var( $q ) {
		$this->last_error = '';
		if ( 'SELECT @blueworx_comments_removal' === $q ) {
			$GLOBALS['connection_calls'] = ( isset( $GLOBALS['connection_calls'] ) ? $GLOBALS['connection_calls'] : 0 ) + 1;
			$connection                  = $this->connection();
			return ( empty( $GLOBALS['connection_unknown'] ) && isset( $this->marks[ $connection ] ) ) ? $this->marks[ $connection ] : null;
		}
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
	/**
	 * The connection now in use.
	 *
	 * A check sets reconnect_after to show one that was replaced after that many looks.
	 *
	 * @return string
	 */
	private function connection() {
		return ( isset( $GLOBALS['reconnect_after'] ) && $GLOBALS['connection_calls'] > $GLOBALS['reconnect_after'] ) ? '8' : '7';
	}
	public function get_results( $q, $output = OBJECT ) {
		$this->last_error = '';
		$id               = $q[1][0];
		return isset( $this->meta[ $id ] ) ? $this->meta[ $id ] : array();
	}
	public function get_col( $q ) {
		$this->last_error = '';
		if ( false !== strpos( $q[0], 'information_schema' ) ) {
			return isset( $GLOBALS['engines'] ) ? $GLOBALS['engines'] : array( 'InnoDB', 'InnoDB' );
		}
		if ( false !== strpos( $q[0], 'FROM wp_commentmeta' ) ) {
			return array();
		}
		if ( ! empty( $GLOBALS['fail_list'] ) && false !== strpos( $q[0], 'SELECT c.comment_ID' ) ) {
			$this->last_error = 'Lost connection';
			return array();
		}
		if ( false !== strpos( $q[0], 'SELECT ID FROM wp_posts' ) ) {
			return array_slice( array_values( array_filter( array( 7, 8 ), static fn( $id ) => $id > $q[1][0] ) ), 0, blueworx_comments_removal_batch_size() );
		}
		// Which of some ids are in scope.
		if ( false !== strpos( $q[0], 'comment_ID IN (' ) ) {
			$asked = array_slice( $q[1], 0, substr_count( $q[0], '%d' ) );
			$scope = array_map( static fn( $row ) => $row->comment_ID, $this->in_scope( 0 ) );
			return array_values( array_intersect( $asked, $scope ) );
		}
		// The check that every comment in scope is in the file lists up to a last id, a thousand at a time.
		$checking = false !== strpos( $q[0], '<= %d' );
		$upto     = $checking ? $q[1][1] : PHP_INT_MAX;
		$ids      = array_values( array_filter( array_map( static fn( $row ) => $row->comment_ID, $this->in_scope( $q[1][0] ) ), static fn( $id ) => $id <= $upto ) );
		$ids      = array_slice( $ids, 0, $checking ? 1000 : blueworx_comments_removal_batch_size() );
		// A check uses this to change things at the moment the list runs out.
		if ( ! $ids && ! $checking && ! empty( $GLOBALS['on_list_end'] ) ) {
			( $GLOBALS['on_list_end'] )();
		}
		return $ids;
	}
	public function get_row( $q ) {
		$this->last_error = '';
		if ( isset( $GLOBALS['die_read'] ) && $GLOBALS['die_read'] === $q[1][0] ) {
			throw new RuntimeException( 'the request died' );
		}
		if ( isset( $GLOBALS['fail_read'] ) && $GLOBALS['fail_read'] === $q[1][0] ) {
			$this->last_error = 'Lost connection';
			return null;
		}
		return isset( $this->rows[ $q[1][0] ] ) ? $this->rows[ $q[1][0] ] : null;
	}
	public function suppress_errors( $suppress = true ) {
		return false;
	}
	public function esc_like( $text ) {
		return addcslashes( $text, '_%' . chr( 92 ) );
	}
	public function query( $q ) {
		$this->log[] = $q;
		// A transaction: what it changes is put back when it is rolled back.
		if ( 'START TRANSACTION' === $q ) {
			$this->snapshot = array( $this->rows, $this->meta );
			return 0;
		}
		if ( 'COMMIT' === $q ) {
			// A check sets this to show a commit that did not go through.
			if ( ! empty( $GLOBALS['fail_commit'] ) ) {
				return false;
			}
			$this->snapshot = null;
			return 0;
		}
		if ( 'ROLLBACK' === $q ) {
			// A check sets this to show a rollback that did not go through, leaving the transaction open.
			if ( ! empty( $GLOBALS['fail_rollback'] ) ) {
				return false;
			}
			if ( $this->snapshot ) {
				list( $this->rows, $this->meta ) = $this->snapshot;
				$this->snapshot                  = null;
			}
			return 0;
		}

		// The mark a connection is given, which only that connection holds.
		if ( is_array( $q ) && 0 === strpos( $q[0], 'SET @blueworx_comments_removal' ) ) {
			if ( empty( $GLOBALS['connection_unknown'] ) ) {
				$this->marks[ $this->connection() ] = $q[1][0];
			}
			return 0;
		}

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
		if ( ! empty( $GLOBALS['on_delete'] ) && is_array( $q ) && 0 === strpos( $q[0], 'DELETE c, m FROM wp_comments' ) ) {
			( $GLOBALS['on_delete'] )();
		}
		if ( ! empty( $GLOBALS['die_on_delete'] ) && is_array( $q ) && 0 === strpos( $q[0], 'DELETE c, m FROM wp_comments' ) ) {
			$GLOBALS['die_on_delete'] = false;
			throw new RuntimeException( 'the request died' );
		}
		if ( ! empty( $GLOBALS['fail_delete'] ) && is_array( $q ) && 0 === strpos( $q[0], 'DELETE c, m FROM wp_comments' ) ) {
			return false;
		}
		// The two plain deletes SQLite is given instead of the joined one.
		if ( is_array( $q ) && 0 === strpos( $q[0], 'DELETE FROM wp_comments' ) ) {
			foreach ( $q[1] as $id ) {
				unset( $this->rows[ $id ] );
			}
			return 1;
		}
		if ( is_array( $q ) && 0 === strpos( $q[0], 'DELETE FROM wp_commentmeta' ) ) {
			foreach ( $q[1] as $id ) {
				unset( $this->meta[ $id ] );
			}
			return 1;
		}
		if ( is_array( $q ) && 0 === strpos( $q[0], 'DELETE c, m FROM wp_comments' ) ) {
			$ids = $q[1];
			// The last value is the mark of the connection the statement may run on: on any other it matches nothing.
			$mark = array_pop( $ids );
			if ( false === strpos( $q[0], 'AND @blueworx_comments_removal = %s' ) || ! isset( $this->marks[ $this->connection() ] ) || $this->marks[ $this->connection() ] !== $mark ) {
				return 0;
			}
			// One statement takes the comments and their meta together.
			foreach ( $ids as $id ) {
				unset( $this->rows[ $id ], $this->meta[ $id ] );
			}
			// A statement that did its work and then failed, as one cut off by a lost connection does.
			if ( ! empty( $GLOBALS['fail_after_delete'] ) ) {
				return false;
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

$GLOBALS['uploads'] = sys_get_temp_dir() . '/bw-comments-test-' . getmypid();
// The website's own files, and the private folder beside them that the copy goes in.
$GLOBALS['private']                                 = sys_get_temp_dir() . '/bw-comments-private-' . getmypid();
$_SERVER['DOCUMENT_ROOT']                           = $GLOBALS['uploads'];
$GLOBALS['filters']['blueworx_comments_backup_dir'] = static function () {
	return $GLOBALS['private'] . '/blueworx-comments-backup';
};
$GLOBALS['cleaned']                                 = array();
$GLOBALS['recounted']                               = array();
$GLOBALS['admin']                                   = true;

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

$uploads_dir = $GLOBALS['uploads'];
$private_dir = $GLOBALS['private'];

/**
 * The saved files in the folder, as paths.
 *
 * @return string[]
 */
function saved_files() {
	return (array) glob( $GLOBALS['private'] . '/blueworx-comments-backup/comments-*.csv.php' );
}

/**
 * Starts from a site with three comments, no record, no lock and no saved file.
 *
 * @param object $wpdb The fake database.
 * @return void
 */
function fresh_removal( $wpdb ) {
	$GLOBALS['options'] = array();
	$GLOBALS['cleaned'] = array();
	$GLOBALS['cron']    = array();
	$wpdb->rows         = array(
		31 => comment_row( 31, 'post', 'safe-one' ),
		32 => comment_row( 32, 'post', 'safe-two' ),
		33 => comment_row( 33, 'post', 'safe-three' ),
	);
	foreach ( saved_files() as $f ) {
		unlink( $f );
	}
}

/**
 * The ids in a saved file, in order, read the way the removal reads it; false when the file is not as it should be.
 *
 * @param string $path File path.
 * @return int[]|false
 */
function file_ids( $path ) {
	if ( ! blueworx_comments_removal_head_ok( $path ) ) {
		return false;
	}
	$handle = blueworx_comments_removal_open( $path, strlen( BLUEWORX_COMMENTS_REMOVAL_GUARD ) );
	fgetcsv( $handle, 0, ',', '"', '' ); // The header row.
	$rows = blueworx_comments_removal_read_rows( $handle, PHP_INT_MAX );
	fclose( $handle );
	return false === $rows ? false : array_map( static fn( $cells ) => (int) $cells[0], $rows );
}

/**
 * The code of the error an attempt stopped with, or "ok".
 *
 * @param mixed $answer What the removal gave back.
 * @return string
 */
function stopped_with( $answer ) {
	return is_wp_error( $answer ) ? $answer->get_error_code() : 'ok';
}

/**
 * Whether the answer is a record that has finished.
 *
 * @param mixed $answer What the removal gave back.
 * @return bool
 */
function finished( $answer ) {
	return is_array( $answer ) && ! empty( $answer['complete'] );
}

/**
 * Keeps calling the removal, as later requests would, until it finishes or stops.
 *
 * @param string $token Lock token.
 * @return array|WP_Error
 */
function run_to_the_end( $token = '' ) {
	for ( $i = 0; $i < 200; $i++ ) {
		$answer = blueworx_comments_removal_run( $token );
		if ( is_wp_error( $answer ) || finished( $answer ) ) {
			return $answer;
		}
	}
	return new WP_Error( 'never_ends', 'it never ended' );
}

/**
 * Makes each request stop after one batch of one comment, so the work takes several.
 *
 * @return void
 */
function one_at_a_time() {
	$GLOBALS['filters']['blueworx_comments_removal_batch_size']  = static function () {
		return 1;
	};
	$GLOBALS['filters']['blueworx_comments_removal_time_budget'] = static function () {
		return 0;
	};
}

/**
 * Puts the request size and time back.
 *
 * @return void
 */
function all_at_once() {
	unset( $GLOBALS['filters']['blueworx_comments_removal_batch_size'], $GLOBALS['filters']['blueworx_comments_removal_time_budget'] );
}

$wpdb->rows = array(
	1 => comment_row( 1, 'post', 'first', array( 'user_id' => 12 ) ),
	2 => comment_row( 2, 'page', '=cmd|calc' ),
	3 => comment_row( 3, 'portal', 'SureDash space comment' ),
	4 => comment_row( 4, 'post', 'spam one', array( 'comment_approved' => 'spam' ) ),
	5 => comment_row( 5, 'shop_order', 'Order paid by card', array( 'comment_type' => 'order_note' ) ),
	6 => comment_row( 6, 'product', 'Great product, five stars' ),
	7 => comment_row( 7, 'post', 'a review someone else stores', array( 'comment_type' => 'review' ) ),
	8 => comment_row( 8, 'page', 'a private editor note', array( 'comment_type' => 'note' ) ),
);

echo 'What the removal covers
';
$scope = blueworx_comments_removal_scope();
check( 'plain comments, pings and trackbacks only', array_slice( $scope[1], 0, 4 ), array( 'comment', 'pingback', 'trackback', '' ) );
check( 'the shop and SureDash post types are kept', array_slice( $scope[1], 4, 3 ), array( 'portal', 'community-post', 'community-content' ) );
check( 'orders are kept', in_array( 'shop_order', $scope[1], true ), true );
check( 'products are kept', in_array( 'product', $scope[1], true ), true );
check( 'the block editor notes are not in it', in_array( 'note', $scope[1], true ), false );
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
check( 'a held lock stops it', count( $wpdb->rows ), 8 );
$GLOBALS['options'][ BLUEWORX_COMMENTS_REMOVAL_LOCK ] = time() - 3600;
$GLOBALS['ajax']                                      = true;
blueworx_comments_removal_maybe_run();
check( 'a background request never starts it', count( $wpdb->rows ), 8 );
$GLOBALS['ajax'] = false;
echo '
A lock left by a request that died is taken over
';

// The whole copy must be in the file, on the disk, before the first comment is deleted.
$GLOBALS['on_delete'] = static function () {
	if ( isset( $GLOBALS['at_first_delete'] ) ) {
		return;
	}
	$files                      = saved_files();
	$GLOBALS['at_first_delete'] = array(
		'text'   => $files ? (string) file_get_contents( $files[0] ) : '',
		'record' => get_option( BLUEWORX_COMMENTS_REMOVED_OPTION ),
	);
};
blueworx_comments_removal_maybe_run();
unset( $GLOBALS['on_delete'] );

$record = get_option( BLUEWORX_COMMENTS_REMOVED_OPTION );
check( 'it counts the comments removed', $record['count'], 3 );
check( 'only what belongs to SureDash, the shop and the editor is left', array_keys( $wpdb->rows ), array( 3, 5, 6, 7, 8 ) );
check( 'the removed ones are cleared from the cache', $GLOBALS['cleaned'], array( 1, 2, 4 ) );
check( 'the notice is not dismissed yet', $record['dismissed'], false );
check( 'it is marked complete, with nothing half-done kept', array( $record['complete'], isset( $record['stage'] ), isset( $record['offset'] ), isset( $record['kept'] ) ), array( true, false, false, false ) );
check( 'no scheduled task is left waiting', $GLOBALS['cron'], array() );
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

echo "\nThe copy is complete, and checked, before the first delete\n";
check( 'all three comments were in the file on the disk', 3 === substr_count( $GLOBALS['at_first_delete']['text'], 'ann@example.com' ), true );
check( 'the record already said the copy was checked and the deleting had begun', array( $GLOBALS['at_first_delete']['record']['stage'], $GLOBALS['at_first_delete']['record']['written'] ), array( 'deleting', 3 ) );
unset( $GLOBALS['at_first_delete'] );

$saved = $GLOBALS['private'] . '/blueworx-comments-backup/' . $record['file'];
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
check( 'nor the order note, the review or the editor note', false === strpos( $csv, 'Order paid' ) && false === strpos( $csv, 'five stars' ) && false === strpos( $csv, 'private editor note' ), true );
check( 'reading it back gives the ids it holds', file_ids( $saved ), array( 1, 2, 4 ) );
check( 'the lock is let go', array_key_exists( BLUEWORX_COMMENTS_REMOVAL_LOCK, $GLOBALS['options'] ), false );
check( 'the folder is closed to direct web access', is_file( $GLOBALS['private'] . '/blueworx-comments-backup/.htaccess' ), true );
check( 'and has an index file', is_file( $GLOBALS['private'] . '/blueworx-comments-backup/index.php' ), true );

echo "\nThe notice\n";
$message = blueworx_comments_removal_message( $record );
check( 'says how many', 0 === strpos( $message, '3 comments were removed' ), true );
check( 'says where the copy is, outside the website', false !== strpos( $message, str_replace( chr( 92 ), '/', $GLOBALS['private'] ) . '/blueworx-comments-backup/' . $record['file'] ), true );
check( 'and not in the uploads folder', false === strpos( $message, 'uploads' ), true );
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

echo "\nThe copy can always be downloaded\n";
check( 'the download is registered even when the switch is off', $GLOBALS['registered']['admin_post_blueworx_comments_backup_download'], 'blueworx_comments_removal_download' );
check( 'the screen that offers it is registered, apart from the notice', $GLOBALS['registered']['admin_menu'], 'blueworx_comments_removal_menu' );
check( 'a finished copy is there to offer', blueworx_comments_removal_has_copy(), true );
$GLOBALS['menu_pages'] = array();
blueworx_comments_removal_menu();
check( 'the screen is listed once there is a copy', $GLOBALS['menu_pages'], array( BLUEWORX_COMMENTS_BACKUP_PAGE ) );
$dismissed_record              = $record;
$dismissed_record['dismissed'] = true;
update_option( BLUEWORX_COMMENTS_REMOVED_OPTION, $dismissed_record );
$GLOBALS['menu_pages'] = array();
blueworx_comments_removal_menu();
check( 'and after the notice is dismissed', $GLOBALS['menu_pages'], array( BLUEWORX_COMMENTS_BACKUP_PAGE ) );
update_option( BLUEWORX_COMMENTS_REMOVED_OPTION, $record );
$GLOBALS['options'][ BLUEWORX_COMMENTS_REMOVED_OPTION ] = array(
	'count'    => 0,
	'file'     => '',
	'complete' => true,
);
$GLOBALS['menu_pages']                                  = array();
blueworx_comments_removal_menu();
check( 'a site that never had comments has no screen', $GLOBALS['menu_pages'], array() );
$GLOBALS['options'][ BLUEWORX_COMMENTS_REMOVED_OPTION ] = $record;

echo "\nIt never happens twice\n";
$wpdb->rows[9] = comment_row( 9, 'post', 'a later comment' );
$before        = $record;
blueworx_comments_removal_maybe_run();
check( 'a later admin visit deletes nothing', isset( $wpdb->rows[9] ), true );
check( 'and the record is unchanged', get_option( BLUEWORX_COMMENTS_REMOVED_OPTION ), $before );
check( 'and writes no second file', count( saved_files() ), 1 );
blueworx_comments_removal_cron();
check( 'a scheduled task does nothing either', isset( $wpdb->rows[9] ), true );

echo "\nIf the check of the copy fails, nothing is deleted\n";
fresh_removal( $wpdb );
// The last line of the file goes missing just after it is written.
$GLOBALS['on_list_end'] = static function () {
	$files = saved_files();
	$lines = file( $files[0] );
	file_put_contents( $files[0], implode( '', array_slice( $lines, 0, -1 ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
};
$answer                 = blueworx_comments_removal_run();
unset( $GLOBALS['on_list_end'] );
check( 'a copy that is missing a comment stops it', stopped_with( $answer ), 'not_verified' );
check( 'every comment is still in the database', array_keys( $wpdb->rows ), array( 31, 32, 33 ) );
check( 'the removal is not done, and the bad copy is gone', array( blueworx_comments_removal_done(), count( saved_files() ) ), array( false, 0 ) );

fresh_removal( $wpdb );
$GLOBALS['on_list_end'] = static function () {
	$files = saved_files();
	file_put_contents( $files[0], 'nothing useful' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
};
$answer                 = blueworx_comments_removal_run();
unset( $GLOBALS['on_list_end'] );
check( 'a copy that is not the file at all stops it', stopped_with( $answer ), 'not_verified' );
check( 'and nothing is deleted', array_keys( $wpdb->rows ), array( 31, 32, 33 ) );
$answer = run_to_the_end();
check( 'the next visit starts again and finishes', stopped_with( $answer ), 'ok' );
check( 'with one file, holding all three', array( count( saved_files() ), substr_count( (string) file_get_contents( saved_files()[0] ), 'safe-' ) ), array( 1, 3 ) );
check( 'and the comments gone', $wpdb->rows, array() );

fresh_removal( $wpdb );
// A comment in scope that is not in the file: one that only now falls in scope, with a lower id than the last saved.
one_at_a_time();
blueworx_comments_removal_run();
blueworx_comments_removal_run();
$wpdb->rows[30] = comment_row( 30, 'post', 'older-newly-eligible' );
$answer         = run_to_the_end();
all_at_once();
check( 'a comment that is in scope but not in the file stops it', stopped_with( $answer ), 'not_verified' );
check( 'and nothing is deleted', array_keys( $wpdb->rows ), array( 31, 32, 33, 30 ) );
$answer = run_to_the_end();
check( 'the next visit saves it too, and finishes', stopped_with( $answer ), 'ok' );
check( 'all four are in the one file', array( count( saved_files() ), substr_count( (string) file_get_contents( saved_files()[0] ), 'safe-' ) + substr_count( (string) file_get_contents( saved_files()[0] ), 'older-newly' ) ), array( 1, 4 ) );

echo "\nA request that dies while the copy is being written carries on into the same file\n";
fresh_removal( $wpdb );
$GLOBALS['filters']['blueworx_comments_removal_batch_size'] = static function () {
	return 1;
};
$GLOBALS['die_read']                                        = 32;
try {
	blueworx_comments_removal_run();
} catch ( RuntimeException $e ) {
	$died = $e->getMessage();
}
unset( $GLOBALS['die_read'] );
check( 'it died part way', $died, 'the request died' );
check( 'every comment is still there', array_keys( $wpdb->rows ), array( 31, 32, 33 ) );
$half = get_option( BLUEWORX_COMMENTS_REMOVED_OPTION );
check( 'the record says how much of the copy is whole', array( $half['stage'], $half['written'], $half['last'] ), array( 'saving', 1, 31 ) );
// The stand-in password is always the same, so the file is given a name of its own to tell it apart.
$name = 'comments-2026-01-01-000000-abcdefghijklmnop.csv.php';
$dir  = $GLOBALS['private'] . '/blueworx-comments-backup/';
rename( $dir . $half['file'], $dir . $name ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
$half['file'] = $name;
update_option( BLUEWORX_COMMENTS_REMOVED_OPTION, $half );
// A half-written row, as a request that died mid-write would leave behind.
file_put_contents( $dir . $name, 'half-written-row,"never', FILE_APPEND ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
$answer = run_to_the_end();
all_at_once();
$text = (string) file_get_contents( $dir . $name );
check( 'the next requests finish', stopped_with( $answer ), 'ok' );
check( 'in the same file', array( $answer['file'], count( saved_files() ) ), array( $name, 1 ) );
check( 'the half-written tail was cut off', false === strpos( $text, 'half-written-row' ), true );
check( 'each comment is in it once', array( substr_count( $text, 'safe-one' ), substr_count( $text, 'safe-two' ), substr_count( $text, 'safe-three' ) ), array( 1, 1, 1 ) );
check( 'one header only', substr_count( $text, 'comment_ID' ), 1 );
check( 'and the comments are gone', $wpdb->rows, array() );

echo "\nA copy that is shorter than the record says is begun again, and nothing is deleted meanwhile\n";
fresh_removal( $wpdb );
one_at_a_time();
blueworx_comments_removal_run();
blueworx_comments_removal_run();
$part = get_option( BLUEWORX_COMMENTS_REMOVED_OPTION );
$dir  = $GLOBALS['private'] . '/blueworx-comments-backup/';
file_put_contents( $dir . $part['file'], 'cut' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
$answer = run_to_the_end();
all_at_once();
check( 'it finishes with a whole new copy', stopped_with( $answer ), 'ok' );
check( 'one file, holding all three', array( count( saved_files() ), substr_count( (string) file_get_contents( saved_files()[0] ), 'safe-' ) ), array( 1, 3 ) );
check( 'and the comments are gone', $wpdb->rows, array() );

echo "\nEach request does a short piece, and nothing is deleted until the whole copy is checked\n";
fresh_removal( $wpdb );
one_at_a_time();
$first = blueworx_comments_removal_run();
check( 'the first request stops after one comment, still saving', array( finished( $first ), $first['stage'], $first['written'] ), array( false, 'saving', 1 ) );
check( 'nothing is deleted', array_keys( $wpdb->rows ), array( 31, 32, 33 ) );
$second = blueworx_comments_removal_run();
check( 'the second saves one more', array( $second['stage'], $second['written'] ), array( 'saving', 2 ) );
$third = blueworx_comments_removal_run();
check( 'the third saves the last', array( $third['stage'], $third['written'] ), array( 'saving', 3 ) );
check( 'still nothing is deleted', array_keys( $wpdb->rows ), array( 31, 32, 33 ) );
$fourth = blueworx_comments_removal_run();
check( 'the next reads the copy back from the disk, and has checked all three', array( $fourth['stage'], $fourth['verified'], count( $wpdb->rows ) ), array( 'verifying', 3, 3 ) );
check( 'all three were in the file by then', substr_count( (string) file_get_contents( saved_files()[0] ), 'safe-' ), 3 );
$fifth = blueworx_comments_removal_run();
check( 'the one after reaches the end of the file, and only then begins deleting, one at a time', array( $fifth['stage'], count( $wpdb->rows ) ), array( 'deleting', 2 ) );
$answer = run_to_the_end();
all_at_once();
check( 'and the last requests finish it', array( stopped_with( $answer ), $answer['count'], $wpdb->rows ), array( 'ok', 3, array() ) );

echo "\nA scheduled task carries on in between\n";
fresh_removal( $wpdb );
one_at_a_time();
blueworx_comments_removal_maybe_run();
check( 'a request that did not finish leaves one scheduled', isset( $GLOBALS['cron'][ BLUEWORX_COMMENTS_REMOVAL_CRON ] ), true );
check( 'and the comments are not all gone', count( $wpdb->rows ), 3 );
for ( $i = 0; $i < 20 && isset( $GLOBALS['cron'][ BLUEWORX_COMMENTS_REMOVAL_CRON ] ); $i++ ) {
	blueworx_comments_removal_cron();
}
all_at_once();
check( 'the scheduled tasks finish it', array( blueworx_comments_removal_done(), $wpdb->rows ), array( true, array() ) );
check( 'and none is left scheduled', isset( $GLOBALS['cron'][ BLUEWORX_COMMENTS_REMOVAL_CRON ] ), false );
$GLOBALS['options'] = array();
blueworx_comments_removal_cron();
check( 'a scheduled task never starts one on its own', array( count( saved_files() ), get_option( BLUEWORX_COMMENTS_REMOVED_OPTION, false ) ), array( 1, false ) );
fresh_removal( $wpdb );
$GLOBALS['fail_list'] = true;
blueworx_comments_removal_maybe_run();
unset( $GLOBALS['fail_list'] );
check( 'a request that fails does not leave a task to try again in a minute', isset( $GLOBALS['cron'][ BLUEWORX_COMMENTS_REMOVAL_CRON ] ), false );
check( 'it keeps the reason for the notice', is_string( get_transient( BLUEWORX_COMMENTS_REMOVAL_ERROR ) ), true );
delete_transient( BLUEWORX_COMMENTS_REMOVAL_ERROR );

echo "\nA comment that changed after the copy was made is left alone\n";
fresh_removal( $wpdb );
one_at_a_time();
for ( $i = 0; $i < 4; $i++ ) {
	blueworx_comments_removal_run(); // Saving, then checking.
}
$now = blueworx_comments_removal_run(); // Reaches the end of the copy, deletes the first.
check( 'the copy is checked and the deleting has begun', array( $now['stage'], array_keys( $wpdb->rows ) ), array( 'deleting', array( 32, 33 ) ) );
$wpdb->rows[32]->comment_content = 'edited after the copy';
$wpdb->rows[33]->post_type       = 'product'; // Moved to a post type that is kept.
$answer                          = run_to_the_end();
all_at_once();
check( 'it finishes', stopped_with( $answer ), 'ok' );
check( 'the edited comment and the one that left the scope are still there', array_keys( $wpdb->rows ), array( 32, 33 ) );
check( 'only the one that still matched the file was removed', $answer['count'], 1 );
check( 'the edit is not in the file, so it was not thrown away', false === strpos( (string) file_get_contents( saved_files()[0] ), 'edited after' ), true );
fresh_removal( $wpdb );
one_at_a_time();
for ( $i = 0; $i < 5; $i++ ) {
	blueworx_comments_removal_run();
}
// phpcs:disable WordPress.DB.SlowDBQuery -- Rows of a stand-in comment meta table, not a query.
$wpdb->meta[32] = array(
	array(
		'meta_key'   => 'akismet',
		'meta_value' => 'later',
	),
);
// phpcs:enable WordPress.DB.SlowDBQuery
$answer = run_to_the_end();
all_at_once();
unset( $wpdb->meta[32] );
check( 'meta added after the copy keeps the comment too', array( stopped_with( $answer ), array_keys( $wpdb->rows ) ), array( 'ok', array( 32 ) ) );

// A comment that read the same in the spreadsheet, but is not the same comment.
fresh_removal( $wpdb );
$wpdb->rows[32]->comment_content = '-draft';
one_at_a_time();
for ( $i = 0; $i < 5; $i++ ) {
	blueworx_comments_removal_run();
}
$wpdb->rows[32]->comment_content = "'-draft";
$answer                          = run_to_the_end();
all_at_once();
check( 'the spreadsheet-safe text is the same in the file, yet that comment is left', array( stopped_with( $answer ), array_keys( $wpdb->rows ) ), array( 'ok', array( 32 ) ) );

echo "\nChecking and deleting a batch is one transaction\n";
fresh_removal( $wpdb );
$wpdb->log = array();
blueworx_comments_removal_run();
$sql = array_map(
	static function ( $q ) {
		return is_array( $q ) ? $q[0] : $q;
	},
	$wpdb->log
);
check( 'it is begun, then the comments are deleted, then it is made final', array_values( array_filter( $sql, static fn( $q ) => in_array( $q, array( 'START TRANSACTION', 'COMMIT', 'ROLLBACK' ), true ) || 0 === strpos( $q, 'DELETE c, m FROM wp_comments' ) ) ), array( 'START TRANSACTION', 'DELETE c, m FROM wp_comments c LEFT JOIN wp_commentmeta m ON m.comment_id = c.comment_ID WHERE c.comment_ID IN (%d,%d,%d) AND @blueworx_comments_removal = %s', 'COMMIT' ) );
fresh_removal( $wpdb );
$wpdb->log              = array();
$GLOBALS['fail_delete'] = true;
blueworx_comments_removal_run();
unset( $GLOBALS['fail_delete'] );
$sql = array_map(
	static function ( $q ) {
		return is_array( $q ) ? $q[0] : $q;
	},
	$wpdb->log
);
check( 'a failed delete is taken back, not made final', array( in_array( 'ROLLBACK', $sql, true ), in_array( 'COMMIT', $sql, true ) ), array( true, false ) );
check( 'and the batch is still there to try again', array_keys( $wpdb->rows ), array( 31, 32, 33 ) );

echo "\nA copy that is cut short is not a finished one\n";
fresh_removal( $wpdb );
$GLOBALS['fail_delete'] = true;
blueworx_comments_removal_run();
unset( $GLOBALS['fail_delete'] );
$copy  = saved_files()[0];
$whole = (string) file_get_contents( $copy );
$lines = explode( "\n", rtrim( $whole, "\n" ) );
file_put_contents( $copy, implode( "\n", array_slice( $lines, 0, -1 ) ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
$answer = blueworx_comments_removal_run();
check( 'a copy that lost its last comment stops the removal', stopped_with( $answer ), 'not_verified' );
check( 'nothing is deleted and it is not reported as done', array( array_keys( $wpdb->rows ), blueworx_comments_removal_done() ), array( array( 31, 32, 33 ), false ) );
file_put_contents( $copy, $whole ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
$answer = blueworx_comments_removal_run();
check( 'the whole copy back, it finishes', array( stopped_with( $answer ), $wpdb->rows ), array( 'ok', array() ) );
// Cut short between two batches of one: the early end is not taken for the end.
fresh_removal( $wpdb );
one_at_a_time();
for ( $i = 0; $i < 5; $i++ ) {
	blueworx_comments_removal_run();
}
$copy  = saved_files()[0];
$whole = (string) file_get_contents( $copy );
$lines = explode( "\n", rtrim( $whole, "\n" ) );
file_put_contents( $copy, implode( "\n", array_slice( $lines, 0, -1 ) ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
$answer = run_to_the_end();
all_at_once();
check( 'the file is not as long as it was checked to be, so it does not finish', array( stopped_with( $answer ), blueworx_comments_removal_done() ), array( 'not_verified', false ) );
check( 'and the comments it never reached are still there', array_keys( $wpdb->rows ), array( 32, 33 ) );

echo "\nChecking the copy and recounting the posts take their turns, a few at a time\n";
fresh_removal( $wpdb );
one_at_a_time();
$GLOBALS['recounted'] = array();
$stages               = array();
for ( $i = 0; $i < 40; $i++ ) {
	$answer = blueworx_comments_removal_run();
	if ( is_wp_error( $answer ) || finished( $answer ) ) {
		break;
	}
	$stages[] = $answer['stage'];
}
all_at_once();
check( 'it goes through saving, checking, deleting and recounting, each in as many requests as it needs', array_values( array_unique( $stages ) ), array( 'saving', 'verifying', 'deleting', 'recounting' ) );
check( 'the recount took more than one request, picking up where it left off', array( count( array_keys( $stages, 'recounting', true ) ) >= 1, $GLOBALS['recounted'] ), array( true, array( 7, 8 ) ) );
check( 'and it finished', array( finished( $answer ), $answer['count'] ), array( true, 3 ) );

echo "\nA failed delete puts the meta back too\n";
fresh_removal( $wpdb );
// phpcs:disable WordPress.DB.SlowDBQuery -- Rows of a stand-in comment meta table, not a query.
$wpdb->meta[31] = array(
	array(
		'meta_key'   => 'rating',
		'meta_value' => '4',
	),
);
// phpcs:enable WordPress.DB.SlowDBQuery
// The delete did its work, comments and meta, and then failed: both are put back.
$GLOBALS['fail_after_delete'] = true;
$answer                       = blueworx_comments_removal_run();
unset( $GLOBALS['fail_after_delete'] );
check( 'the batch stops with a reason', stopped_with( $answer ), 'not_deleted' );
check( 'the comments that were deleted before the failure are back', array_keys( $wpdb->rows ), array( 31, 32, 33 ) );
check( 'and so is their meta, after it had been deleted', isset( $wpdb->meta[31] ), true );
$answer = blueworx_comments_removal_run();
check( 'the next visit finishes it, meta and all', array( stopped_with( $answer ), $wpdb->rows, isset( $wpdb->meta[31] ) ), array( 'ok', array(), false ) );

// The commit itself fails after the delete.
fresh_removal( $wpdb );
// phpcs:disable WordPress.DB.SlowDBQuery -- Rows of a stand-in comment meta table, not a query.
$wpdb->meta[32] = array(
	array(
		'meta_key'   => 'rating',
		'meta_value' => '2',
	),
);
// phpcs:enable WordPress.DB.SlowDBQuery
$GLOBALS['fail_commit'] = true;
$answer                 = blueworx_comments_removal_run();
unset( $GLOBALS['fail_commit'] );
check( 'a commit that fails stops it', stopped_with( $answer ), 'not_deleted' );
check( 'and the comments and their meta are back', array( array_keys( $wpdb->rows ), isset( $wpdb->meta[32] ) ), array( array( 31, 32, 33 ), true ) );
check( 'the comments are taken out of the cache all the same, as the reply may have been lost after the commit held', $GLOBALS['cleaned'], array( 31, 32, 33 ) );

// The commit goes through, and the connection is found replaced just after.
fresh_removal( $wpdb );
$GLOBALS['connection_calls'] = 0;
$GLOBALS['reconnect_after']  = 2;
$answer                      = blueworx_comments_removal_run();
unset( $GLOBALS['reconnect_after'] );
check( 'it stops, to look at the batch again at the next visit', stopped_with( $answer ), 'not_deleted' );
check( 'the comments were still taken out of the cache, in case the commit held', $GLOBALS['cleaned'], array( 31, 32, 33 ) );
$answer = blueworx_comments_removal_run();
check( 'the next visit finishes, passing over any that are already gone', array( stopped_with( $answer ), $wpdb->rows ), array( 'ok', array() ) );

echo "\nThe delete is final before the cache is cleared\n";
fresh_removal( $wpdb );
$wpdb->log = array();
blueworx_comments_removal_run();
$marks = array_values( array_filter( $wpdb->log, static fn( $q ) => 'COMMIT' === $q || 'CLEAN' === $q ) );
check( 'the comments leave the cache after the commit, never before', $marks, array( 'COMMIT', 'CLEAN' ) );

echo "\nOn SQLite the comment and its meta go in two statements, in the transaction\n";
fresh_removal( $wpdb );
$GLOBALS['filters']['blueworx_comments_removal_is_sqlite'] = static function () {
	return true;
};
$GLOBALS['engines']                                        = array( 'MyISAM', 'MyISAM' ); // Nothing to say on SQLite: the engine is not asked.
$wpdb->log = array();
$answer    = blueworx_comments_removal_run();
unset( $GLOBALS['filters']['blueworx_comments_removal_is_sqlite'], $GLOBALS['engines'] );
$sql = array_map(
	static function ( $q ) {
		return is_array( $q ) ? $q[0] : $q;
	},
	$wpdb->log
);
check( 'it finishes', array( stopped_with( $answer ), $wpdb->rows ), array( 'ok', array() ) );
check( 'with no joined delete, which some SQLite drivers cannot do', (bool) array_filter( $sql, static fn( $q ) => 0 === strpos( $q, 'DELETE c, m' ) ), false );
check( 'a plain delete of the comments and of their meta, between the begin and the commit', array_values( array_filter( $sql, static fn( $q ) => 'START TRANSACTION' === $q || 'COMMIT' === $q || 0 === strpos( $q, 'DELETE FROM' ) ) ), array( 'START TRANSACTION', 'DELETE FROM wp_comments WHERE comment_ID IN (%d,%d,%d)', 'DELETE FROM wp_commentmeta WHERE comment_id IN (%d,%d,%d)', 'COMMIT' ) );
check( 'a database that only has an SQLite file left over is not taken for SQLite', blueworx_comments_removal_is_sqlite(), false );

echo "\nA delete WordPress runs again on a new connection deletes nothing\n";
fresh_removal( $wpdb );
$all                  = array( $wpdb->rows, $wpdb->meta );
$GLOBALS['on_delete'] = static function () {
	// The connection drops as the delete is sent. The locks and the transaction go with it.
	$GLOBALS['reconnect_after'] = 0;
	$GLOBALS['wpdb']->snapshot  = null;
};
$answer               = blueworx_comments_removal_run();
check( 'it stops', stopped_with( $answer ), 'not_deleted' );
check( 'every comment and its meta are still there', array( $wpdb->rows, $wpdb->meta ), $all );
unset( $GLOBALS['on_delete'], $GLOBALS['reconnect_after'] );
$answer = blueworx_comments_removal_run();
check( 'the next visit finishes', array( stopped_with( $answer ), $wpdb->rows ), array( 'ok', array() ) );

echo "\nA database that does not say which connection this is deletes nothing\n";
fresh_removal( $wpdb );
$all                           = $wpdb->rows;
$GLOBALS['connection_unknown'] = true;
$answer                        = blueworx_comments_removal_run();
check( 'it stops, with every comment there', array( stopped_with( $answer ), $wpdb->rows ), array( 'not_deleted', $all ) );
unset( $GLOBALS['connection_unknown'] );

echo "\nA commit that fails is taken back before the cache is cleared\n";
fresh_removal( $wpdb );
$wpdb->log              = array();
$GLOBALS['fail_commit'] = true;
blueworx_comments_removal_run();
unset( $GLOBALS['fail_commit'] );
check( 'rolled back, then cleared', array_values( array_filter( $wpdb->log, static fn( $q ) => in_array( $q, array( 'COMMIT', 'ROLLBACK', 'CLEAN' ), true ) ) ), array( 'COMMIT', 'ROLLBACK', 'CLEAN' ) );

echo "\nA connection that was replaced part way deletes nothing\n";
fresh_removal( $wpdb );
$GLOBALS['connection_calls'] = 0;
$GLOBALS['reconnect_after']  = 1;
$answer                      = blueworx_comments_removal_run();
unset( $GLOBALS['reconnect_after'] );
check( 'it stops with a reason', stopped_with( $answer ), 'not_deleted' );
check( 'and every comment is still there', array_keys( $wpdb->rows ), array( 31, 32, 33 ) );
$answer = blueworx_comments_removal_run();
check( 'on a steady connection it finishes', array( stopped_with( $answer ), $wpdb->rows ), array( 'ok', array() ) );

echo "\nTables that cannot take a change back are not deleted from\n";
fresh_removal( $wpdb );
$GLOBALS['engines'] = array( 'MyISAM', 'InnoDB' );
$answer             = blueworx_comments_removal_run();
check( 'it stops with a reason', stopped_with( $answer ), 'not_safe' );
check( 'nothing is deleted, and the copy is kept', array( array_keys( $wpdb->rows ), count( saved_files() ) ), array( array( 31, 32, 33 ), 1 ) );
// A check that does not name both tables is not a yes.
foreach ( array(
	'only one table named' => array( 'InnoDB' ),
	'no table named'       => array(),
) as $what => $engines ) {
	$GLOBALS['engines'] = $engines;
	$answer             = blueworx_comments_removal_run();
	check( "it stops when the check finds $what", array( stopped_with( $answer ), array_keys( $wpdb->rows ) ), array( 'not_safe', array( 31, 32, 33 ) ) );
}
unset( $GLOBALS['engines'] );
$answer = blueworx_comments_removal_run();
check( 'on InnoDB tables it finishes', array( stopped_with( $answer ), $wpdb->rows ), array( 'ok', array() ) );

echo "\nA copy cut short while the posts are being recounted is not reported as finished\n";
fresh_removal( $wpdb );
one_at_a_time();
for ( $i = 0; $i < 40; $i++ ) {
	$answer = blueworx_comments_removal_run();
	if ( is_wp_error( $answer ) || 'recounting' === $answer['stage'] ) {
		break;
	}
}
check( 'it has got as far as the recount', $answer['stage'], 'recounting' );
$copy = saved_files()[0];
file_put_contents( $copy, substr( (string) file_get_contents( $copy ), 0, -10 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
$answer = run_to_the_end();
all_at_once();
check( 'it stops with a reason', stopped_with( $answer ), 'not_verified' );
check( 'and is not marked done, so no incomplete copy is offered', array( blueworx_comments_removal_done(), blueworx_comments_removal_has_copy() ), array( false, false ) );

echo "\nChecking the copy reads one row at a time\n";
$GLOBALS['uploads'] = $uploads_dir;
$GLOBALS['private'] = $private_dir;
fresh_removal( $wpdb );
$GLOBALS['fail_delete'] = true;
blueworx_comments_removal_run();
unset( $GLOBALS['fail_delete'] );
$handle = blueworx_comments_removal_open( saved_files()[0], (int) get_option( BLUEWORX_COMMENTS_REMOVED_OPTION )['start'] );
check( 'the ids come back without the rows', blueworx_comments_removal_read_ids( $handle, 1000 ), array( 31, 32, 33 ) );
fclose( $handle );

echo "\nA failed delete keeps the checked copy for the next visit\n";
fresh_removal( $wpdb );
$GLOBALS['fail_delete'] = true;
$answer                 = blueworx_comments_removal_run();
unset( $GLOBALS['fail_delete'] );
$kept = get_option( BLUEWORX_COMMENTS_REMOVED_OPTION );
check( 'it stops with a reason', stopped_with( $answer ), 'not_deleted' );
check( 'it is not marked complete, and the copy is checked', array( $kept['complete'], $kept['stage'] ), array( false, 'deleting' ) );
$answer = blueworx_comments_removal_run();
check( 'the next visit finishes it', stopped_with( $answer ), 'ok' );
check( 'the comments are gone', $wpdb->rows, array() );
check( 'from the same one file', array( count( saved_files() ), $answer['file'] ), array( 1, $kept['file'] ) );
check( 'the count is of what went', $answer['count'], 3 );

echo "\nA copy that has changed since it was checked does not make a comment go\n";
fresh_removal( $wpdb );
$GLOBALS['fail_delete'] = true;
blueworx_comments_removal_run();
unset( $GLOBALS['fail_delete'] );
$copy = saved_files()[0];
file_put_contents( $copy, str_replace( 'safe-two', 'xxxx-two', (string) file_get_contents( $copy ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
$answer = blueworx_comments_removal_run();
check( 'the comment that no longer matches the file is kept', array( stopped_with( $answer ), array_keys( $wpdb->rows ) ), array( 'ok', array( 32 ) ) );
fresh_removal( $wpdb );
$GLOBALS['fail_delete'] = true;
blueworx_comments_removal_run();
unset( $GLOBALS['fail_delete'] );
unlink( saved_files()[0] );
$answer = blueworx_comments_removal_run();
check( 'a copy that has gone stops it', stopped_with( $answer ), 'not_verified' );
check( 'and deletes nothing', array_keys( $wpdb->rows ), array( 31, 32, 33 ) );

echo "\nA request that lost the lock stops\n";
fresh_removal( $wpdb );
$GLOBALS['options'][ BLUEWORX_COMMENTS_REMOVAL_LOCK ] = time() . ':someone-else';
$answer = blueworx_comments_removal_run( 'my-token' );
check( 'it stops with lock_lost', stopped_with( $answer ), 'lock_lost' );
check( 'and deletes nothing', array_keys( $wpdb->rows ), array( 31, 32, 33 ) );
blueworx_comments_removal_unlock( 'my-token' );
check( 'it cannot release a lock that is not its own', array_key_exists( BLUEWORX_COMMENTS_REMOVAL_LOCK, $GLOBALS['options'] ), true );
blueworx_comments_removal_unlock( 'someone-else' );
check( 'the owner can', array_key_exists( BLUEWORX_COMMENTS_REMOVAL_LOCK, $GLOBALS['options'] ), false );

echo "\nRenewing the lock is the check that it is still held\n";
$GLOBALS['options'] = array();
$token              = blueworx_comments_removal_lock();
check( 'the owner renews it', blueworx_comments_removal_still_mine( $token ), true );
$value_one = $GLOBALS['options'][ BLUEWORX_COMMENTS_REMOVAL_LOCK ];
check( 'again at once, and still its own', blueworx_comments_removal_still_mine( $token ), true );
check( 'each renewal gives the lock a new value, so a change is always seen', $value_one !== $GLOBALS['options'][ BLUEWORX_COMMENTS_REMOVAL_LOCK ], true );
// A second request takes the lock over, as it may once it has gone quiet for long enough.
$GLOBALS['options'][ BLUEWORX_COMMENTS_REMOVAL_LOCK ] = time() . ':newer-request';
check( 'the stalled one cannot renew it', blueworx_comments_removal_still_mine( $token ), false );
check( 'and the newer one is not disturbed', blueworx_comments_removal_still_mine( 'newer-request' ), true );
check( 'nor can the stalled one take it back by asking', blueworx_comments_removal_lock(), false );

echo "\nA request that stalled and had its lock taken over cannot carry on\n";
fresh_removal( $wpdb );
$token = blueworx_comments_removal_lock();
check( 'it holds the lock', is_string( $token ), true );
// While it is saving, a newer request takes the lock over.
$GLOBALS['on_list_end'] = static function () {
	$GLOBALS['options'][ BLUEWORX_COMMENTS_REMOVAL_LOCK ] = time() . ':newer-request';
};
$answer                 = blueworx_comments_removal_run( $token );
unset( $GLOBALS['on_list_end'] );
check( 'it stops once it sees the lock is not its own', stopped_with( $answer ), 'lock_lost' );
check( 'and deletes nothing', array_keys( $wpdb->rows ), array( 31, 32, 33 ) );
check( 'the newer request still holds the lock', substr( $GLOBALS['options'][ BLUEWORX_COMMENTS_REMOVAL_LOCK ], -strlen( 'newer-request' ) ), 'newer-request' );

// The same, part way through deleting: the batch in hand finishes, no more are started.
fresh_removal( $wpdb );
one_at_a_time();
$GLOBALS['filters']['blueworx_comments_removal_time_budget'] = static function () {
	return 1000;
};
$token                = blueworx_comments_removal_lock();
$GLOBALS['on_delete'] = static function () {
	$GLOBALS['options'][ BLUEWORX_COMMENTS_REMOVAL_LOCK ] = time() . ':newer-request';
};
$answer               = blueworx_comments_removal_run( $token );
unset( $GLOBALS['on_delete'] );
all_at_once();
check( 'it stops part way through deleting', stopped_with( $answer ), 'lock_lost' );
check( 'only the batch in hand went', array_keys( $wpdb->rows ), array( 32, 33 ) );
check( 'and the record still says where it had got to, for the newer request', get_option( BLUEWORX_COMMENTS_REMOVED_OPTION )['stage'], 'deleting' );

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

echo "\nA comment that cannot be read is never deleted\n";
fresh_removal( $wpdb );
$GLOBALS['fail_read'] = 32;
$answer               = blueworx_comments_removal_run();
unset( $GLOBALS['fail_read'] );
check( 'it stops with a reason', stopped_with( $answer ), 'not_read' );
check( 'every comment is still in the database', array_keys( $wpdb->rows ), array( 31, 32, 33 ) );
check( 'nothing is recorded as done', blueworx_comments_removal_done(), false );
$answer = run_to_the_end();
check( 'the next try, with the database back, finishes', stopped_with( $answer ), 'ok' );
check( 'all three are in the one file', array( count( saved_files() ), substr_count( (string) file_get_contents( saved_files()[0] ), 'safe-' ) ), array( 1, 3 ) );
check( 'and gone from the database', $wpdb->rows, array() );

echo "\nNothing is deleted unless the record is shown to be saved\n";
fresh_removal( $wpdb );
$GLOBALS['db_option_frozen'] = array( BLUEWORX_COMMENTS_REMOVED_OPTION => null );
$answer                      = blueworx_comments_removal_run();
unset( $GLOBALS['db_option_frozen'] );
check( 'it stops when the record cannot be confirmed', stopped_with( $answer ), 'not_saved' );
check( 'and deleted nothing', array_keys( $wpdb->rows ), array( 31, 32, 33 ) );
check( 'and wrote no file', count( saved_files() ), 0 );

echo "\nA list or a count that cannot be read is not an empty one\n";
fresh_removal( $wpdb );
$GLOBALS['fail_count'] = true;
$answer                = blueworx_comments_removal_run();
unset( $GLOBALS['fail_count'] );
check( 'a count that fails stops with a reason', stopped_with( $answer ), 'not_read' );
check( 'and the removal is not marked done', blueworx_comments_removal_done(), false );
$GLOBALS['fail_list'] = true;
$answer               = blueworx_comments_removal_run();
unset( $GLOBALS['fail_list'] );
check( 'a list that fails stops with a reason', stopped_with( $answer ), 'not_read' );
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
$GLOBALS['private'] = $GLOBALS['private'] . '/blueworx-comments-backup/index.php/nope'; // A folder under a file: cannot be made.
blueworx_comments_removal_maybe_run();
check( 'the comment is still there', array_keys( $wpdb->rows ), array( 1 ) );
check( 'nothing is recorded, so it tries again', blueworx_comments_removal_done(), false );
check( 'the error is kept for the notice', is_string( get_transient( BLUEWORX_COMMENTS_REMOVAL_ERROR ) ), true );

echo "\nThe handlers are registered\n";
check( 'the first admin visit runs it', $GLOBALS['registered']['admin_init'], 'blueworx_comments_removal_maybe_run' );
check( 'the notice is shown', $GLOBALS['registered']['admin_notices'], 'blueworx_comments_removal_notice' );
check( 'the scheduled task carries it on', $GLOBALS['registered'][ BLUEWORX_COMMENTS_REMOVAL_CRON ], 'blueworx_comments_removal_cron' );

echo "\nA read-only support account never starts the removal\n";
$GLOBALS['options'] = array();
$GLOBALS['admin']   = true;
$GLOBALS['uploads'] = $uploads_dir;
$GLOBALS['private'] = $private_dir;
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

echo "\nThe copy is kept outside the website\n";
fresh_removal( $wpdb );
$answer = blueworx_comments_removal_run();
check( 'it finishes', stopped_with( $answer ), 'ok' );
check( 'the copy is in the private folder', is_file( $GLOBALS['private'] . '/blueworx-comments-backup/' . $answer['file'] ), true );
check( 'and nothing is in the uploads folder', glob( $GLOBALS['uploads'] . '/blueworx-comments-backup/comments-*' ), array() );
foreach ( array(
	'in the uploads folder'                  => static fn() => $GLOBALS['uploads'] . '/blueworx-comments-backup',
	'in the document root'                   => static fn() => $GLOBALS['uploads'] . '/private',
	'the document root itself'               => static fn() => $GLOBALS['uploads'],
	'in WordPress\'s own folder'             => static fn() => ABSPATH . '/backups',
	'reached through a ../ that ends inside' => static fn() => $GLOBALS['private'] . '/../' . basename( $GLOBALS['uploads'] ) . '/x',
) as $what => $folder ) {
	fresh_removal( $wpdb );
	$GLOBALS['filters']['blueworx_comments_backup_dir'] = $folder;
	$answer = blueworx_comments_removal_run();
	check( "a folder $what is refused, and nothing is deleted", array( stopped_with( $answer ), array_keys( $wpdb->rows ), saved_files() ), array( 'no_folder', array( 31, 32, 33 ), array() ) );
}
$GLOBALS['filters']['blueworx_comments_backup_dir'] = static fn() => $GLOBALS['private'] . '/blueworx-comments-backup';
// A command-line run cannot tell what the web server serves.
fresh_removal( $wpdb );
$docroot = $GLOBALS['uploads'];
unset( $_SERVER['DOCUMENT_ROOT'] );
$answer                   = blueworx_comments_removal_run();
$_SERVER['DOCUMENT_ROOT'] = $docroot;
check( 'with no document root known, no new copy is begun', array( stopped_with( $answer ), array_keys( $wpdb->rows ) ), array( 'no_folder', array( 31, 32, 33 ) ) );
check( 'the folder name is found the same way every time', blueworx_comments_removal_folder(), str_replace( '\\', '/', $GLOBALS['private'] ) . '/blueworx-comments-backup' );

echo "\nA copy an earlier version left in the uploads folder is moved out of it\n";
fresh_removal( $wpdb );
$name   = 'comments-2026-01-01-000000-abcdefghijklmnop.csv.php';
$legacy = $GLOBALS['uploads'] . '/blueworx-comments-backup';
wp_mkdir_p( $legacy );
file_put_contents( $legacy . '/' . $name, BLUEWORX_COMMENTS_REMOVAL_GUARD . "old copy\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
update_option(
	BLUEWORX_COMMENTS_REMOVED_OPTION,
	array(
		'count'    => 2,
		'file'     => $name,
		'complete' => true,
	)
);
check( 'the copy is still on offer', blueworx_comments_removal_has_copy(), true );
check( 'it is now in the private folder, whole', (string) @file_get_contents( $GLOBALS['private'] . '/blueworx-comments-backup/' . $name ), BLUEWORX_COMMENTS_REMOVAL_GUARD . "old copy\n" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
check( 'and gone from the uploads folder', is_file( $legacy . '/' . $name ), false );
check( 'with no half-moved file left behind', glob( $GLOBALS['private'] . '/blueworx-comments-backup/.*.part' ), array() );
unlink( $GLOBALS['private'] . '/blueworx-comments-backup/' . $name );

/**
 * Writes a copy the way the version before the fingerprint column did, and records its deleting as begun.
 *
 * @param object $wpdb   The fake database.
 * @param array  $extra  More of the record.
 * @return string The copy's path.
 */
function legacy_copy( $wpdb, $extra = array() ) {
	$name    = 'comments-2026-01-02-000000-abcdefghijklmnop.csv.php';
	$path    = $GLOBALS['private'] . '/blueworx-comments-backup/' . $name;
	$columns = array_slice( blueworx_comments_removal_columns(), 0, -1 );
	$head    = BLUEWORX_COMMENTS_REMOVAL_GUARD . "\xEF\xBB\xBF" . blueworx_comments_removal_csv( $columns );
	$body    = '';
	foreach ( array_keys( $wpdb->rows ) as $id ) {
		$body .= blueworx_comments_removal_csv( array_slice( blueworx_comments_removal_cells( blueworx_comments_removal_fetch( $id ) ), 0, -1 ) );
	}
	file_put_contents( $path, $head . $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	update_option(
		BLUEWORX_COMMENTS_REMOVED_OPTION,
		array_merge(
			array(
				'count'     => 0,
				'file'      => $name,
				'time'      => 1,
				'dismissed' => false,
				'complete'  => false,
				'stage'     => 'deleting',
				'start'     => strlen( $head ),
				'offset'    => strlen( $head ),
				'bytes'     => strlen( $head . $body ),
				'last'      => 33,
				'written'   => count( $wpdb->rows ),
				'kept'      => 0,
			),
			$extra
		)
	);
	return $path;
}

echo "\nA removal begun with a copy that has no fingerprint column carries on\n";
fresh_removal( $wpdb );
// Its spreadsheet-safe cell reads the same as "'-draft" would: it cannot be shown unchanged, so it is left.
$wpdb->rows[33]->comment_content = '-draft';
legacy_copy( $wpdb );
$answer = run_to_the_end();
check( 'it finishes, not stuck', array( stopped_with( $answer ), finished( $answer ) ), array( 'ok', true ) );
check( 'the comments shown to be unchanged are deleted, and the one that cannot be is left', array_keys( $wpdb->rows ), array( 33 ) );
check( 'it counts the ones removed', $answer['count'], 2 );
fresh_removal( $wpdb );
legacy_copy( $wpdb );
$wpdb->rows[32]->comment_content = 'edited since';
$answer                          = run_to_the_end();
check( 'a comment edited since that copy is left', array( stopped_with( $answer ), array_keys( $wpdb->rows ) ), array( 'ok', array( 32 ) ) );
// The first version: no steps, a record marked saved with the file's fingerprint.
fresh_removal( $wpdb );
$path = legacy_copy( $wpdb );
update_option(
	BLUEWORX_COMMENTS_REMOVED_OPTION,
	array(
		'count'     => 3,
		'file'      => basename( $path ),
		'time'      => 1,
		'dismissed' => false,
		'complete'  => false,
		'saved'     => true,
		'hash'      => hash_file( 'sha256', $path ),
	)
);
unset( $wpdb->rows[31] ); // That version had already deleted one.
$answer = run_to_the_end();
check( 'a removal the first version began is carried on to the end', array( stopped_with( $answer ), finished( $answer ), $wpdb->rows ), array( 'ok', true, array() ) );
check( 'counting every comment in its copy', $answer['count'], 3 );
check( 'and its copy is kept', is_file( $path ), true );
fresh_removal( $wpdb );
$path = legacy_copy( $wpdb );
update_option(
	BLUEWORX_COMMENTS_REMOVED_OPTION,
	array(
		'count'    => 3,
		'file'     => basename( $path ),
		'complete' => false,
		'saved'    => true,
		'hash'     => 'not-its-fingerprint',
	)
);
$answer = blueworx_comments_removal_run();
check( 'its copy changed since: nothing more is deleted, and the copy is kept', array( stopped_with( $answer ), array_keys( $wpdb->rows ), is_file( $path ) ), array( 'not_verified', array( 31, 32, 33 ), true ) );
unlink( $path );

echo "\nA new connection that the server gives the same number deletes nothing\n";
fresh_removal( $wpdb );
$all                  = array( $wpdb->rows, $wpdb->meta );
$GLOBALS['on_delete'] = static function () {
	// Dropped as the delete is sent, and WordPress runs it again on a new connection with the old number.
	$GLOBALS['wpdb']->marks    = array();
	$GLOBALS['wpdb']->snapshot = null;
};
$answer               = blueworx_comments_removal_run();
unset( $GLOBALS['on_delete'] );
check( 'it stops, with every comment and its meta still there', array( stopped_with( $answer ), array( $wpdb->rows, $wpdb->meta ) ), array( 'not_deleted', $all ) );
$answer = blueworx_comments_removal_run();
check( 'the next visit finishes', array( stopped_with( $answer ), $wpdb->rows ), array( 'ok', array() ) );

echo "\nA rollback that fails ends the connection before the cache is cleared\n";
fresh_removal( $wpdb );
$wpdb->log                = array();
$GLOBALS['fail_commit']   = true;
$GLOBALS['fail_rollback'] = true;
$answer                   = blueworx_comments_removal_run();
check( 'the connection is closed, which ends the transaction, and opened again before the cache is cleared', array_values( array_filter( $wpdb->log, static fn( $q ) => in_array( $q, array( 'COMMIT', 'ROLLBACK', 'CLOSE', 'CONNECT', 'CLEAN' ), true ) ) ), array( 'COMMIT', 'ROLLBACK', 'CLOSE', 'CONNECT', 'CLEAN' ) );
check( 'it stops', stopped_with( $answer ), 'not_deleted' );
fresh_removal( $wpdb );
$wpdb->log = array();
$GLOBALS['filters']['blueworx_comments_removal_is_sqlite'] = static fn() => true;
$answer = blueworx_comments_removal_run();
unset( $GLOBALS['filters']['blueworx_comments_removal_is_sqlite'], $GLOBALS['fail_commit'], $GLOBALS['fail_rollback'] );
check( 'on SQLite, with no connection to close, the cache is left alone while the transaction may be open', in_array( 'CLEAN', $wpdb->log, true ), false );
$wpdb->snapshot = null;

// Tidy the temp folders.
foreach ( array( $uploads_dir, $private_dir ) as $base ) {
	foreach ( (array) glob( $base . '/blueworx-comments-backup/{,.}*', GLOB_BRACE ) as $f ) {
		if ( is_file( $f ) ) {
			unlink( $f );
		}
	}
	foreach ( array( $base . '/blueworx-comments-backup', $base ) as $folder ) {
		if ( is_dir( $folder ) ) {
			rmdir( $folder ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}
	}
}

finish();
