<?php
/**
 * Lock all pages.
 *
 * The page lock locks every page made after it was switched on. Pages made
 * before that are not locked, so a site that gains the lock later needs a way
 * to catch them up. This is it: an administrator-only screen under Pages that
 * first lists the pages it would lock (a dry run, nothing changes), marking
 * any page not built from blocks as one it cannot lock yet, then locks exactly
 * the rest, and keeps each page's previous state so the whole run can be
 * put back.
 *
 * It is run by hand, once per site. Nothing here runs on its own, on an update
 * or at any other time.
 *
 * The lock itself is the shared page lock's (blueworx-page-lock/). This file
 * only reads and writes its flag, the same way an administrator's switch in the
 * editor does.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The option holding the last run's previous states, so it can be undone.
 *
 * @return string Option name.
 */
function blueworx_lock_all_option() {
	return 'blueworx_lock_all_pages_undo';
}

/**
 * Whether the current person may use the screen: a full administrator, never a
 * read-only account, and only while the page lock is on and loaded.
 *
 * @return bool
 */
function blueworx_lock_all_allowed() {
	return blueworx_feature_enabled( 'page_lock' )
		&& class_exists( '\Blueworx\PageLock\v1\Lock' )
		&& \Blueworx\PageLock\v1\Lock::can_manage()
		&& null === blueworx_readonly_current_user();
}

/**
 * The screen's address.
 *
 * @param array $args Query arguments to add.
 * @return string URL.
 */
function blueworx_lock_all_url( $args = array() ) {
	return add_query_arg( $args, admin_url( 'edit.php?post_type=page&page=blueworx-lock-all-pages' ) );
}

/**
 * Where a page stands now: 'none' when it has never been given a lock setting,
 * 'off' when someone switched the lock off, 'on' when it is locked.
 *
 * @param int $post_id Page ID.
 * @return string 'none', 'off' or 'on'.
 */
function blueworx_lock_all_state( $post_id ) {
	if ( \Blueworx\PageLock\v1\Lock::is_locked( $post_id ) ) {
		return 'on';
	}

	return metadata_exists( 'post', (int) $post_id, \Blueworx\PageLock\v1\Lock::META ) ? 'off' : 'none';
}

/**
 * Why a page cannot be locked yet, or '' when it can.
 *
 * The lock holds a page's blocks in place. A page whose layout is not made of
 * blocks gives it nothing to hold, so a client could still replace the whole
 * page. Those pages are listed but left alone until they are rebuilt in blocks.
 *
 * @param int $post_id Page ID.
 * @return string Plain reason, or '' when the page can be locked.
 */
function blueworx_lock_all_blocker( $post_id ) {
	$post = get_post( $post_id );

	if ( ! $post ) {
		return '';
	}

	// Only while Elementor is still there to draw the page: a leftover flag on a page rebuilt in blocks means nothing.
	if ( ( defined( 'ELEMENTOR_VERSION' ) || did_action( 'elementor/loaded' ) ) && 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true ) ) {
		return __( 'Built with Elementor. Rebuild it in blocks first.', 'blueworx-labs-wordpress' );
	}

	$content = (string) $post->post_content;

	// Nothing on it yet: the lock has no blocks to find, so a client could still save the first layout.
	if ( '' === trim( $content ) ) {
		return __( 'Has nothing on it yet. Build it in blocks first.', 'blueworx-labs-wordpress' );
	}

	if ( ! has_blocks( $content ) ) {
		return __( 'Written in the classic editor. Rebuild it in blocks first.', 'blueworx-labs-wordpress' );
	}

	if ( has_block( 'core/freeform', $content ) ) {
		return __( 'Has a classic block. Convert it to blocks first.', 'blueworx-labs-wordpress' );
	}

	// Loose text between blocks is classic content with no block around it: the lock cannot hold it.
	foreach ( parse_blocks( $content ) as $block ) {
		if ( empty( $block['blockName'] ) && '' !== trim( (string) $block['innerHTML'] ) ) {
			return __( 'Has classic text between its blocks. Convert it to blocks first.', 'blueworx-labs-wordpress' );
		}
	}

	// Ask the lock itself: a broken block comment passes has_blocks() but gives the lock nothing to hold.
	if ( ! \Blueworx\PageLock\v1\Lock::shape( $content ) ) {
		return __( 'Its blocks cannot be read. Rebuild it in blocks first.', 'blueworx-labs-wordpress' );
	}

	return '';
}

/**
 * Every page status a run covers: all of them, custom ones too, except the ones that are not live pages.
 *
 * The run itself leaves out the same three, so what is listed is what can be locked.
 *
 * @return string[]
 */
function blueworx_lock_all_statuses() {
	return array_values( array_diff( get_post_stati(), array( 'trash', 'auto-draft', 'inherit' ) ) );
}

/**
 * The pages a run would lock: every covered page that is not locked yet.
 *
 * Trash and auto-drafts are left out. Reads only, so this is the dry run.
 *
 * @return int[] Page IDs, in title order.
 */
function blueworx_lock_all_unlocked_pages() {
	$ids = get_posts(
		array(
			'post_type'              => \Blueworx\PageLock\v1\Lock::post_types(),
			'post_status'            => blueworx_lock_all_statuses(),
			'posts_per_page'         => -1,
			'orderby'                => 'title',
			'order'                  => 'ASC',
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'suppress_filters'       => true,
		)
	);

	// Lock settings for every page in one query, then the full pages only for the ones that are listed.
	$ids = array_map( 'intval', $ids );
	update_meta_cache( 'post', $ids );

	$unlocked = array_values(
		array_filter(
			$ids,
			function ( $id ) {
				return 'on' !== blueworx_lock_all_state( $id );
			}
		)
	);

	_prime_post_caches( $unlocked, false, false );

	return $unlocked;
}

/**
 * Whether this screen is writing the lock flag itself right now.
 *
 * Lets the hook that notices a hand-made change tell this screen's own writes
 * from an administrator's.
 *
 * @param bool|null $set Pass a value to change it; null to read it.
 * @return bool
 */
function blueworx_lock_all_busy( $set = null ) {
	static $busy = false;

	if ( null !== $set ) {
		$busy = (bool) $set;
	}

	return $busy;
}

/**
 * The record of the pages this screen has locked and can still put back.
 *
 * @return array{time:int,user:int,pages:array<int,string>}|array Empty when nothing can be undone.
 */
function blueworx_lock_all_undo_record() {
	$record = get_option( blueworx_lock_all_option(), array() );

	if ( ! is_array( $record ) || empty( $record['pages'] ) || ! is_array( $record['pages'] ) ) {
		return array();
	}

	return $record;
}

/**
 * Keeps the record, or removes it when no page is left in it.
 *
 * @param array<int,string> $pages   Page ID => state before the lock ('none' or 'off').
 * @param int               $user_id Who ran the last lock.
 * @param int               $time    When the last lock ran.
 * @param string            $run     Which run this is; every lock makes a new one.
 * @return bool Whether what is stored now is what was asked for, read back from the database.
 */
function blueworx_lock_all_save_record( $pages, $user_id, $time, $run ) {
	$name = blueworx_lock_all_option();

	if ( ! $pages ) {
		delete_option( $name );
	} else {
		update_option(
			$name,
			array(
				'time'  => (int) $time,
				'user'  => (int) $user_id,
				'pages' => $pages,
				'run'   => (string) $run,
			),
			false
		);
	}

	// Read it back from the database, not from the cache this request just filled.
	wp_cache_delete( $name, 'options' );
	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( 'notoptions', 'options' );

	$expected = $pages ? array(
		'pages' => $pages,
		'run'   => (string) $run,
	) : array();

	return blueworx_lock_all_record_token( blueworx_lock_all_undo_record() ) === blueworx_lock_all_record_token( $expected );
}

/**
 * A short fingerprint of which run a record is and which pages it holds, to tell whether it is still the one a person saw.
 *
 * @param array $record From blueworx_lock_all_undo_record().
 * @return string Fingerprint; changes with every new run, even one locking the same pages.
 */
function blueworx_lock_all_record_token( $record ) {
	$pages = isset( $record['pages'] ) && is_array( $record['pages'] ) ? $record['pages'] : array();
	ksort( $pages );

	return md5( wp_json_encode( $pages ) . '|' . ( isset( $record['run'] ) ? (string) $record['run'] : '' ) );
}

/**
 * The raw value of the running flag, read past the cache.
 *
 * @return string|null Empty when nobody holds it.
 */
function blueworx_lock_all_flag() {
	global $wpdb;

	return $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'blueworx_lock_all_running' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Must see another request's write at once, which the options cache cannot.
}

/**
 * This request's claim on the running flag.
 *
 * @return string
 */
function blueworx_lock_all_owner() {
	static $owner = '';

	if ( '' === $owner ) {
		$owner = wp_generate_password( 16, false );
	}

	return $owner;
}

/**
 * Writes the running flag only if nobody has it, in one statement the database
 * settles, so two requests that start together cannot both succeed.
 *
 * @param string $value Owner and time.
 * @return bool Whether this request now holds it.
 */
function blueworx_lock_all_claim( $value ) {
	global $wpdb;

	$done = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One atomic insert; the options API cannot promise that.
		$wpdb->prepare(
			"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
			'blueworx_lock_all_running',
			$value
		)
	);

	wp_cache_delete( 'blueworx_lock_all_running', 'options' );
	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( 'notoptions', 'options' );

	return 1 === (int) $done;
}

/**
 * Whether a lock or undo is running now: the claim is held and was renewed in the last two minutes.
 *
 * @return bool
 */
function blueworx_lock_all_running_now() {
	return blueworx_lock_all_claim_is_fresh( (string) blueworx_lock_all_flag() );
}

/**
 * Whether a value read from the running flag is a claim renewed in the last two minutes.
 *
 * @param string $held The flag's value, or '' when nobody holds it.
 * @return bool
 */
function blueworx_lock_all_claim_is_fresh( $held ) {
	$when = (int) substr( $held, (int) strrpos( $held, '|' ) + 1 );

	return '' !== $held && $when >= time() - 120;
}

/**
 * Takes the claim, waiting a few seconds for a run that is going on to finish.
 *
 * @return bool False when it is still held after the wait.
 */
function blueworx_lock_all_acquire_waiting() {
	for ( $try = 0; $try < 10; $try++ ) {
		if ( blueworx_lock_all_acquire() ) {
			return true;
		}

		usleep( 500000 );
	}

	return false;
}

/**
 * Takes the one place at a time that a lock or an undo may run, so two
 * administrators cannot overlap.
 *
 * The flag holds who has it and when it was last renewed. A run renews it as it
 * goes (blueworx_lock_all_renew()), and one not renewed for two minutes is taken
 * to have died. Taking over a dead one deletes only that exact value, so two
 * requests that both find it dead cannot both end up holding it.
 *
 * @return bool False when another run holds it.
 */
function blueworx_lock_all_acquire() {
	global $wpdb;

	$name  = 'blueworx_lock_all_running';
	$mine  = blueworx_lock_all_owner() . '|' . time();
	$clear = function () use ( $name ) {
		wp_cache_delete( $name, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	};

	$clear();
	if ( blueworx_lock_all_claim( $mine ) ) {
		return true;
	}

	// One read, used for both the check and the delete, so what is deleted is exactly what was found dead.
	$held = (string) blueworx_lock_all_flag();

	if ( blueworx_lock_all_claim_is_fresh( $held ) ) {
		return false;
	}

	if ( '' !== $held ) {
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $name, $held ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Removes only the exact dead claim seen above.
	}

	$clear();

	return blueworx_lock_all_claim( $mine );
}

/**
 * Renews this request's claim, so a long run is not taken for a dead one.
 *
 * @return bool False when the claim is no longer this request's.
 */
function blueworx_lock_all_renew() {
	global $wpdb;

	$now  = time();
	$done = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Must change the stored value now, past the cache.
		$wpdb->prepare(
			"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value LIKE %s",
			blueworx_lock_all_owner() . '|' . $now,
			'blueworx_lock_all_running',
			$wpdb->esc_like( blueworx_lock_all_owner() . '|' ) . '%'
		)
	);

	// A database error is a lost claim: it was not renewed and may expire.
	if ( false === $done ) {
		return false;
	}

	// Nothing changed when it was already written this second; it is still ours if it still carries our name.
	return (bool) $done || 0 === strpos( (string) blueworx_lock_all_flag(), blueworx_lock_all_owner() . '|' );
}

/**
 * Lets the next run start, if the claim is still this request's.
 *
 * @return void
 */
function blueworx_lock_all_release() {
	global $wpdb;

	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Must remove only this request's own claim, past the cache.
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value LIKE %s",
			'blueworx_lock_all_running',
			$wpdb->esc_like( blueworx_lock_all_owner() . '|' ) . '%'
		)
	);
	wp_cache_delete( 'blueworx_lock_all_running', 'options' );
	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( 'notoptions', 'options' );
}

/**
 * Stops a hand change to a page's lock from colliding with a lock or undo.
 *
 * A page this screen has locked is in the undo record. If an administrator
 * changes its lock by hand, the change takes the same one-at-a-time claim a lock
 * or undo takes, so the two can never write at once, and the page comes out of
 * the record: it is theirs now, and Undo leaves it alone. While a lock or undo is
 * running the hand change is refused, and the administrator tries again.
 *
 * The record is changed before the write so that, if it cannot be saved, the
 * change is refused. If the change then does not happen (another filter refuses
 * it, or the value is the same), the record is put back as it was when the
 * request ends, so the page can still be undone.
 *
 * @param mixed  $check      Short-circuit value; null to carry on.
 * @param int    $post_id    Page ID.
 * @param string $meta_key   Meta key.
 * @param mixed  $meta_value The value being saved.
 * @return mixed Null to let the change through, false to refuse it.
 */
function blueworx_lock_all_guard( $check, $post_id, $meta_key, $meta_value = null ) {
	if ( null !== $check || blueworx_lock_all_busy() || ! class_exists( '\Blueworx\PageLock\v1\Lock' ) || \Blueworx\PageLock\v1\Lock::META !== $meta_key ) {
		return $check;
	}

	$id    = (int) $post_id;
	$state = blueworx_lock_all_hand_state();

	// WordPress turns an update of a page with no lock setting into an add: the same change, so the claim it holds is kept.
	if ( $state && $id === $state['id'] && empty( $state['written'] ) && 'add_post_metadata' === current_filter() ) {
		return $check;
	}

	// An earlier change in this request that was never written: put its page back before going on.
	blueworx_lock_all_hand_finish();

	// Every lock change holds the claim until it is written, so it cannot land in the middle of a run.
	// A change made while a run is going waits a few seconds for it, so a page made meanwhile is still locked.
	// A page being made takes its automatic lock even while a long run goes on, without waiting: no run has it on its list.
	$new = blueworx_lock_all_is_new_page_lock( $id, $meta_value );

	if ( ! ( $new ? blueworx_lock_all_acquire() : blueworx_lock_all_acquire_waiting() ) ) {
		return $new ? $check : false;
	}

	// Read the record now that nobody else can change it.
	wp_cache_delete( blueworx_lock_all_option(), 'options' );
	$record  = blueworx_lock_all_undo_record();
	$changed = isset( $record['pages'][ $id ] );
	$pages   = isset( $record['pages'] ) ? $record['pages'] : array();
	unset( $pages[ $id ] );

	$user = isset( $record['user'] ) ? $record['user'] : 0;
	$time = isset( $record['time'] ) ? $record['time'] : time();
	$run  = isset( $record['run'] ) ? $record['run'] : '';

	// If the record cannot be kept straight, the change does not go ahead.
	if ( $changed && ! blueworx_lock_all_save_record( $pages, $user, $time, $run ) ) {
		blueworx_lock_all_save_record( $record['pages'], $user, $time, $run );
		blueworx_lock_all_release();
		return false;
	}

	blueworx_lock_all_hand_state(
		array(
			'id'      => $id,
			'record'  => $record,
			'changed' => $changed,
			'written' => false,
		)
	);

	// Let go once this change is written, or at the end of the request, whichever comes first.
	add_action( 'shutdown', 'blueworx_lock_all_hand_finish' );

	return $check;
}

/**
 * Whether this is the page lock's own automatic lock on a page being made right now: no lock setting yet and nothing in the undo record.
 *
 * Any other lock change, even one another plugin makes while a page is being made, waits for a run like a hand change does.
 *
 * @param int   $post_id    Page ID.
 * @param mixed $meta_value The value being saved.
 * @return bool
 */
function blueworx_lock_all_is_new_page_lock( $post_id, $meta_value ) {
	// Only while WordPress is making the page (where the page lock locks a new one); no run has a page that is still being made on its list.
	return blueworx_lock_all_being_made( $post_id )
		&& blueworx_lock_all_auto_lock( $post_id )
		&& 'delete_post_metadata' !== current_filter()
		&& ! empty( $meta_value )
		&& ! metadata_exists( 'post', $post_id, \Blueworx\PageLock\v1\Lock::META )
		&& ! isset( blueworx_lock_all_undo_record()['pages'][ (int) $post_id ] );
}

/**
 * Whether WordPress is making this page right now, as against saving one that is already there.
 *
 * The same hook runs for both, so the page is noted as the hook starts and forgotten as it ends.
 *
 * @param int       $post_id Page ID.
 * @param bool|null $set     True as making starts, false as it ends, null to read.
 * @return bool
 */
function blueworx_lock_all_being_made( $post_id, $set = null ) {
	static $making = array();

	if ( null !== $set ) {
		$making[ (int) $post_id ] = $set;
	}

	return ! empty( $making[ (int) $post_id ] );
}

/**
 * Notes a page as being made, before anything else hears about it.
 *
 * @param int     $post_id Page ID.
 * @param WP_Post $post    The page.
 * @param bool    $update  Whether the page was already there.
 * @return void
 */
function blueworx_lock_all_making_starts( $post_id, $post, $update ) {
	if ( ! $update ) {
		blueworx_lock_all_being_made( $post_id, true );
	}
}

/**
 * Forgets a page noted as being made, after everything else has heard about it.
 *
 * @param int     $post_id Page ID.
 * @param WP_Post $post    The page.
 * @param bool    $update  Whether the page was already there.
 * @return void
 */
function blueworx_lock_all_making_ends( $post_id, $post, $update ) {
	if ( ! $update ) {
		blueworx_lock_all_being_made( $post_id, false );
		blueworx_lock_all_auto_lock( $post_id, false );
	}
}

/**
 * Whether the page lock is giving this page its automatic lock right now.
 *
 * @param int       $post_id Page ID.
 * @param bool|null $set     True as the page lock is about to lock it, false once written, null to read.
 * @return bool
 */
function blueworx_lock_all_auto_lock( $post_id, $set = null ) {
	static $locking = array();

	if ( null !== $set ) {
		$locking[ (int) $post_id ] = $set;
	}

	return ! empty( $locking[ (int) $post_id ] );
}

/**
 * Notes the page lock's automatic lock on a new page.
 *
 * The page lock asks this filter straight before it writes that lock, and asks
 * it nowhere else, so the note marks that one write and no other.
 *
 * @param bool    $lock Whether the new page is to be locked.
 * @param WP_Post $post The page.
 * @return bool Unchanged.
 */
function blueworx_lock_all_auto_lock_starts( $lock, $post ) {
	if ( $lock && $post instanceof WP_Post ) {
		blueworx_lock_all_auto_lock( $post->ID, true );
	}

	return $lock;
}

/**
 * The hand change this request is holding the claim for, if any.
 *
 * @param array|false|null $set A change to hold; false to clear; null to read.
 * @return array Empty when none.
 */
function blueworx_lock_all_hand_state( $set = null ) {
	static $state = array();

	if ( false === $set ) {
		$state = array();
	} elseif ( null !== $set ) {
		$state = $set;
	}

	return $state;
}

/**
 * Ends a hand change: if it was never written, puts the page back in the record, then lets go.
 *
 * @return void
 */
function blueworx_lock_all_hand_finish() {
	$state = blueworx_lock_all_hand_state();

	if ( ! $state ) {
		return;
	}

	blueworx_lock_all_hand_state( false );

	// Only while the claim is still ours: after two minutes another run may have taken over and saved its own record.
	if ( empty( $state['written'] ) && ! empty( $state['changed'] ) ) {
		$kept = false;

		if ( blueworx_lock_all_renew() ) {
			$record = $state['record'];
			$kept   = blueworx_lock_all_save_record( $record['pages'], isset( $record['user'] ) ? $record['user'] : 0, isset( $record['time'] ) ? $record['time'] : time(), isset( $record['run'] ) ? $record['run'] : '' );
		}

		// Still locked, but no longer in the record: say so on the screen, so it is not lost quietly.
		if ( ! $kept ) {
			blueworx_lock_all_note_unrecorded( $state['id'] );
		}
	}

	blueworx_lock_all_release();
}

/**
 * Runs after every other filter on a lock change: if one of them refused it, ends the hand change at once.
 *
 * So the claim is held only as long as the change is really going ahead.
 *
 * @param mixed  $check    Short-circuit value; null if nothing refused it.
 * @param int    $post_id  Page ID.
 * @param string $meta_key Meta key.
 * @param mixed  $meta_value The value.
 * @param mixed  $extra      The value to replace, or the delete-all flag.
 * @return mixed Unchanged.
 */
function blueworx_lock_all_guard_late( $check, $post_id, $meta_key, $meta_value = null, $extra = null ) {
	$state = blueworx_lock_all_hand_state();

	if ( ! $state || (int) $post_id !== $state['id'] || ! class_exists( '\Blueworx\PageLock\v1\Lock' ) || \Blueworx\PageLock\v1\Lock::META !== $meta_key ) {
		return $check;
	}

	if ( null !== $check || blueworx_lock_all_change_is_nothing( current_filter(), (int) $post_id, $meta_key, $meta_value, $extra ) ) {
		blueworx_lock_all_hand_finish();
	}

	return $check;
}

/**
 * Whether WordPress is about to do nothing with a lock change, so no write will follow.
 *
 * Saving the value already stored, or deleting a value that is not there, ends
 * without a hook, so this asks the same question WordPress asks.
 *
 * @param string $hook     update_post_metadata, add_post_metadata or delete_post_metadata.
 * @param int    $post_id  Page ID.
 * @param string $meta_key Meta key.
 * @param mixed  $value    The value, as WordPress hands it to the filter.
 * @param mixed  $extra    The value to replace (update) or the delete-all flag (delete).
 * @return bool
 */
function blueworx_lock_all_change_is_nothing( $hook, $post_id, $meta_key, $value, $extra ) {
	global $wpdb;

	if ( 'update_post_metadata' === $hook ) {
		if ( ! empty( $extra ) ) {
			return false;
		}

		$old = get_metadata_raw( 'post', $post_id, $meta_key, false );

		if ( ! is_array( $old ) || 1 !== count( $old ) || ! is_scalar( $old[0] ) ) {
			return false;
		}

		// The database stores text and counts a row as unchanged when the text is the same, so true on "1" writes nothing.
		$new = maybe_serialize( $value );

		return is_scalar( $new ) && (string) $new === (string) $old[0];
	}

	if ( 'delete_post_metadata' === $hook ) {
		$sql  = "SELECT meta_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id = %d";
		$args = array( $meta_key, $post_id );

		if ( '' !== $value && null !== $value && false !== $value ) {
			$sql   .= ' AND meta_value = %s';
			$args[] = $value;
		}

		return ! $wpdb->get_col( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Asks what WordPress's own delete asks; the query is built from fixed text and prepared.
	}

	return false;
}

/**
 * Remembers a page that is locked but could not be kept in the undo record.
 *
 * @param int $post_id Page ID.
 * @return void
 */
function blueworx_lock_all_note_unrecorded( $post_id ) {
	$ids   = get_option( 'blueworx_lock_all_unrecorded', array() );
	$ids   = is_array( $ids ) ? $ids : array();
	$ids[] = (int) $post_id;

	update_option( 'blueworx_lock_all_unrecorded', array_values( array_unique( array_map( 'intval', $ids ) ) ), false );
}

/**
 * The pages that are locked but not in the undo record, for the screen to name.
 *
 * Forgets a page once it is no longer locked or is back in the record.
 *
 * @return int[]
 */
function blueworx_lock_all_unrecorded_pages() {
	$ids = get_option( 'blueworx_lock_all_unrecorded', array() );

	if ( ! is_array( $ids ) || ! $ids ) {
		return array();
	}

	$record = blueworx_lock_all_undo_record();
	$keep   = array();

	foreach ( array_map( 'intval', $ids ) as $id ) {
		if ( get_post( $id ) && 'on' === blueworx_lock_all_state( $id ) && ! isset( $record['pages'][ $id ] ) ) {
			$keep[] = $id;
		}
	}

	if ( $keep !== $ids ) {
		if ( $keep ) {
			update_option( 'blueworx_lock_all_unrecorded', $keep, false );
		} else {
			delete_option( 'blueworx_lock_all_unrecorded' );
		}
	}

	return $keep;
}

/**
 * Called after a lock setting is written: if it is the one held, the change happened, so let go.
 *
 * @param int    $meta_id  Meta ID (unused).
 * @param int    $post_id  Page ID.
 * @param string $meta_key Meta key.
 * @return void
 */
function blueworx_lock_all_hand_written( $meta_id, $post_id, $meta_key ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Part of the hook signature.
	if ( ! class_exists( '\Blueworx\PageLock\v1\Lock' ) || \Blueworx\PageLock\v1\Lock::META !== $meta_key ) {
		return;
	}

	// The automatic lock is written: any later change to this page waits for a run like any other.
	blueworx_lock_all_auto_lock( $post_id, false );

	$state = blueworx_lock_all_hand_state();

	if ( $state && (int) $post_id === $state['id'] ) {
		$state['written'] = true;
		blueworx_lock_all_hand_state( $state );
		blueworx_lock_all_hand_finish();
	}
}

/**
 * Locks the given pages, remembering how each one was.
 *
 * Only pages that are still covered and still unlocked are touched, so what
 * was listed is the most this can do. How each page was is saved before any
 * page changes, so a run that stops half-way can still be undone. A page
 * already in the record keeps the state it first had.
 *
 * @param int[] $ids     Page IDs the person was shown.
 * @param int   $user_id Who ran it.
 * @return array{locked:int,failed:int}|WP_Error Pages locked and pages that would not lock, or why nothing was.
 */
function blueworx_lock_all_run( $ids, $user_id ) {
	if ( ! blueworx_lock_all_acquire() ) {
		return new WP_Error( 'busy', __( 'Another lock or undo is running. Wait a moment, then open this screen again.', 'blueworx-labs-wordpress' ) );
	}

	$result = blueworx_lock_all_run_locked( $ids, $user_id );
	blueworx_lock_all_release();

	return $result;
}

/**
 * The work of blueworx_lock_all_run(), while it holds the one place to run.
 *
 * @param int[] $ids     Page IDs the person was shown.
 * @param int   $user_id Who ran it.
 * @return array{locked:int,failed:int,skipped:int}|WP_Error Pages locked, pages that would not lock and pages left alone because they changed, or why nothing was.
 */
function blueworx_lock_all_run_locked( $ids, $user_id ) {
	$eligible = array();
	$left     = 0;

	foreach ( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) as $id ) {
		$post = get_post( $id );

		if ( ! $post || ! \Blueworx\PageLock\v1\Lock::covers( $post->post_type ) || ! in_array( $post->post_status, blueworx_lock_all_statuses(), true ) ) {
			continue;
		}

		$state = blueworx_lock_all_state( $id );
		if ( 'on' === $state ) {
			continue;
		}

		if ( '' === blueworx_lock_all_blocker( $id ) ) {
			$eligible[ $id ] = $state;
		} else {
			// Listed as ready, but no longer: it changed since the person looked.
			++$left;
		}
	}

	if ( ! $eligible ) {
		return array(
			'locked'  => 0,
			'failed'  => 0,
			'skipped' => $left,
		);
	}

	$added = array();

	// Before any page changes, so a run that stops half-way can still be undone.
	// If it cannot be kept, nothing is locked: a lock with no way back is the one thing to avoid.
	// Checking a long list can outlast the claim; another run may hold the record now.
	if ( ! blueworx_lock_all_renew() ) {
		return new WP_Error( 'busy', __( 'Another lock or undo is running. Wait a moment, then open this screen again.', 'blueworx-labs-wordpress' ) );
	}

	$record   = blueworx_lock_all_undo_record();
	$previous = isset( $record['pages'] ) ? $record['pages'] : array();
	foreach ( $eligible as $id => $state ) {
		if ( ! isset( $previous[ $id ] ) ) {
			$previous[ $id ] = $state;
			$added[]         = $id;
		}
	}

	$run = wp_generate_password( 16, false );
	if ( ! blueworx_lock_all_save_record( $previous, $user_id, time(), $run ) ) {
		return new WP_Error( 'record', __( 'Nothing was locked, because the way to undo it could not be saved. Try again.', 'blueworx-labs-wordpress' ) );
	}

	$failed  = array();
	$skipped = array();

	blueworx_lock_all_busy( true );
	$kept = true;
	foreach ( array_keys( $eligible ) as $n => $id ) {
		// Renew the claim as it goes; if it has been lost, stop and leave the rest unlocked.
		if ( $kept && 0 === $n % 25 ) {
			$kept = blueworx_lock_all_renew();
		}
		if ( ! $kept ) {
			$failed[] = $id;
			continue;
		}

		// An administrator may have changed this page since it was listed: it is theirs, so leave it as they set it.
		wp_cache_delete( $id, 'post_meta' );
		clean_post_cache( $id );
		$now = get_post( $id );
		if ( ! $now || ! in_array( $now->post_status, blueworx_lock_all_statuses(), true ) || '' !== blueworx_lock_all_blocker( $id ) || blueworx_lock_all_state( $id ) !== $eligible[ $id ] ) {
			$skipped[] = $id;
			continue;
		}

		update_post_meta( $id, \Blueworx\PageLock\v1\Lock::META, true );

		if ( ! \Blueworx\PageLock\v1\Lock::is_locked( $id ) ) {
			$failed[] = $id;
		}
	}
	blueworx_lock_all_busy( false );

	if ( $failed || $skipped ) {
		foreach ( array_intersect( array_merge( $failed, $skipped ), $added ) as $id ) {
			unset( $previous[ $id ] );
		}
		// Only while the claim is still ours: another run may hold the record now.
		if ( blueworx_lock_all_renew() ) {
			blueworx_lock_all_save_record( $previous, $user_id, time(), $run );
		}
	}

	return array(
		'locked'  => count( $eligible ) - count( $failed ) - count( $skipped ),
		'failed'  => count( $failed ),
		'skipped' => count( $skipped ) + $left,
	);
}

/**
 * Puts every page the record holds back as it was.
 *
 * Each page is checked after it is put back. One that did not go back stays in
 * the record so Undo can be tried again; the rest are removed from it.
 *
 * @param string $token What blueworx_lock_all_record_token() gave for the list the person was looking at.
 * @return array{restored:int,failed:int}|WP_Error Pages put back, and pages that would not go back; or why nothing was.
 */
function blueworx_lock_all_undo( $token ) {
	if ( ! blueworx_lock_all_acquire() ) {
		return new WP_Error( 'busy', __( 'Another lock or undo is running. Wait a moment, then open this screen again.', 'blueworx-labs-wordpress' ) );
	}

	$record = blueworx_lock_all_undo_record();

	// Only what the person saw: a run finished since they opened the screen is not theirs to undo.
	if ( ! hash_equals( blueworx_lock_all_record_token( $record ), (string) $token ) ) {
		blueworx_lock_all_release();
		return new WP_Error( 'changed', __( 'The list changed since you opened this screen. Check it, then press the button again.', 'blueworx-labs-wordpress' ) );
	}

	$result = blueworx_lock_all_undo_locked( $record );
	blueworx_lock_all_release();

	return $result;
}

/**
 * The work of blueworx_lock_all_undo(), while it holds the one place to run.
 *
 * @param array $record From blueworx_lock_all_undo_record().
 * @return array{restored:int,failed:int}
 */
function blueworx_lock_all_undo_locked( $record ) {
	$pages    = isset( $record['pages'] ) ? $record['pages'] : array();
	$restored = 0;
	$failed   = 0;

	blueworx_lock_all_busy( true );
	$kept = true;
	$n    = -1;
	foreach ( $pages as $id => $state ) {
		$id = (int) $id;
		++$n;

		// Renew the claim as it goes; if it has been lost, stop and leave the rest in the record.
		if ( $kept && 0 === $n % 25 ) {
			$kept = blueworx_lock_all_renew();
		}
		if ( ! $kept ) {
			++$failed;
			continue;
		}

		if ( ! get_post( $id ) ) {
			unset( $pages[ $id ] );
			continue;
		}

		// Changed by hand since the run (hand changes cannot happen while this holds the claim): it is theirs, so it is left as they set it.
		wp_cache_delete( $id, 'post_meta' );
		if ( 'on' !== blueworx_lock_all_state( $id ) ) {
			unset( $pages[ $id ] );
			continue;
		}

		if ( 'off' === $state ) {
			update_post_meta( $id, \Blueworx\PageLock\v1\Lock::META, false );
		} else {
			delete_post_meta( $id, \Blueworx\PageLock\v1\Lock::META );
		}

		if ( blueworx_lock_all_state( $id ) === ( 'off' === $state ? 'off' : 'none' ) ) {
			unset( $pages[ $id ] );
			++$restored;
		} else {
			++$failed;
		}
	}
	blueworx_lock_all_busy( false );

	// Only while the claim is still ours: another run may hold the record now.
	if ( blueworx_lock_all_renew() ) {
		blueworx_lock_all_save_record( $pages, isset( $record['user'] ) ? $record['user'] : 0, isset( $record['time'] ) ? $record['time'] : time(), isset( $record['run'] ) ? $record['run'] : '' );
	}

	return array(
		'restored' => $restored,
		'failed'   => $failed,
	);
}

/**
 * Registers the screen under Pages.
 *
 * @return void
 */
function blueworx_lock_all_register_page() {
	if ( ! blueworx_lock_all_allowed() ) {
		return;
	}

	add_submenu_page(
		'edit.php?post_type=page',
		esc_html__( 'Lock all pages', 'blueworx-labs-wordpress' ),
		esc_html__( 'Lock all pages', 'blueworx-labs-wordpress' ),
		'manage_options',
		'blueworx-lock-all-pages',
		'blueworx_lock_all_render_page'
	);
}

/**
 * Keeps a message for the next page this person sees.
 *
 * @param array $notice blueworx_ds_notice() arguments.
 * @return void
 */
function blueworx_lock_all_set_notice( $notice ) {
	set_transient( 'blueworx_lock_all_notice_' . get_current_user_id(), $notice, 60 );
}

/**
 * Reads and clears the pending message.
 *
 * @return array Notice arguments, or an empty array.
 */
function blueworx_lock_all_take_notice() {
	$key    = 'blueworx_lock_all_notice_' . get_current_user_id();
	$notice = get_transient( $key );
	delete_transient( $key );

	return is_array( $notice ) ? $notice : array();
}

/**
 * Renders the screen: the dry run, and the undo for the last run.
 *
 * @return void
 */
function blueworx_lock_all_render_page() {
	if ( ! blueworx_lock_all_allowed() ) {
		wp_die( esc_html__( 'You do not have permission to lock pages.', 'blueworx-labs-wordpress' ), 403 );
	}

	blueworx_open_admin_page(
		array(
			'eyebrow' => __( 'Pages', 'blueworx-labs-wordpress' ),
			'title'   => __( 'Lock all pages', 'blueworx-labs-wordpress' ),
			'lede'    => __( 'Pages made before the lock was switched on are not locked. This lists them first, locks only the ones marked Will lock, and keeps how each one was so you can undo it. A page not built from blocks is marked Can\'t lock yet and left alone.', 'blueworx-labs-wordpress' ),
		)
	);

	$notice = blueworx_lock_all_take_notice();
	if ( $notice ) {
		echo wp_kses( blueworx_ds_notice( $notice ), blueworx_ds_allowed_html() );
	}

	$unrecorded = blueworx_lock_all_unrecorded_pages();
	if ( $unrecorded ) {
		$titles = array_map(
			function ( $id ) {
				return get_the_title( $id );
			},
			$unrecorded
		);
		echo wp_kses(
			blueworx_ds_notice(
				array(
					'tone'  => 'warning',
					'title' => __( 'Some locked pages cannot be undone from here.', 'blueworx-labs-wordpress' ),
					/* translators: %s: page titles. */
					'text'  => sprintf( __( 'These pages are locked, but the way to undo them could not be kept: %s. Unlock them by hand if you need to.', 'blueworx-labs-wordpress' ), implode( ', ', $titles ) ),
				)
			),
			blueworx_ds_allowed_html()
		);
	}

	blueworx_lock_all_render_preview();
	blueworx_lock_all_render_undo();

	blueworx_close_admin_page();
}

/**
 * The dry run: the pages that would be locked, and the button that locks them.
 *
 * @return void
 */
function blueworx_lock_all_render_preview() {
	$ids = blueworx_lock_all_unlocked_pages();

	if ( ! $ids ) {
		echo wp_kses(
			blueworx_ds_notice(
				array(
					'tone' => 'success',
					'text' => __( 'Every page is already locked. There is nothing to do.', 'blueworx-labs-wordpress' ),
				)
			),
			blueworx_ds_allowed_html()
		);
		return;
	}

	$rows    = '';
	$ready   = array();
	$waiting = 0;
	foreach ( $ids as $id ) {
		$status  = get_post_status_object( get_post_status( $id ) );
		$state   = blueworx_lock_all_state( $id );
		$title   = get_the_title( $id );
		$blocker = blueworx_lock_all_blocker( $id );

		if ( '' === $blocker ) {
			$ready[] = $id;
			$result  = blueworx_ds_badge( __( 'Will lock', 'blueworx-labs-wordpress' ), 'success', true );
		} else {
			++$waiting;
			$result = blueworx_ds_badge( __( "Can't lock yet", 'blueworx-labs-wordpress' ), 'warning', true ) . ' ' . esc_html( $blocker );
		}

		$rows .= '<tr data-blueworx-lock-all-row="' . esc_attr( $id ) . '">'
			. '<td><span class="bw-table__primary">' . esc_html( '' !== $title ? $title : __( '(no title)', 'blueworx-labs-wordpress' ) ) . '</span></td>'
			. '<td>' . esc_html( $status ? $status->label : '' ) . '</td>'
			. '<td>' . esc_html( 'off' === $state ? __( 'Unlocked', 'blueworx-labs-wordpress' ) : __( 'Never locked', 'blueworx-labs-wordpress' ) ) . '</td>'
			. '<td>' . $result . '</td>'
			. '</tr>';
	}

	$table = '<div class="bw-tablescroll"><table class="bw-table" data-blueworx-lock-all-list><thead><tr>'
		. '<th scope="col">' . esc_html__( 'Page', 'blueworx-labs-wordpress' ) . '</th>'
		. '<th scope="col">' . esc_html__( 'Status', 'blueworx-labs-wordpress' ) . '</th>'
		. '<th scope="col">' . esc_html__( 'Now', 'blueworx-labs-wordpress' ) . '</th>'
		. '<th scope="col">' . esc_html__( 'Result', 'blueworx-labs-wordpress' ) . '</th>'
		. '</tr></thead><tbody>' . $rows . '</tbody></table></div>';

	$note = __( 'Nothing has changed yet. Locking happens only when you press the button.', 'blueworx-labs-wordpress' );
	if ( $waiting ) {
		$note .= ' ' . sprintf(
			/* translators: %s: number of pages. */
			_n( "%s page can't be locked yet and is left as it is.", "%s pages can't be locked yet and are left as they are.", $waiting, 'blueworx-labs-wordpress' ),
			number_format_i18n( $waiting )
		);
	}

	$card = array(
		'eyebrow' => __( 'Dry run', 'blueworx-labs-wordpress' ),
		'title'   => sprintf(
			/* translators: %s: number of pages. */
			_n( '%s page will be locked', '%s pages will be locked', count( $ready ), 'blueworx-labs-wordpress' ),
			number_format_i18n( count( $ready ) )
		),
		'note'    => $note,
		'body'    => $table,
		'class'   => 'blueworx-lock-all__preview',
	);

	if ( ! $ready ) {
		echo blueworx_ds_card( $card ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The design system helpers escape everything they emit.
		return;
	}

	$form  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="bw-fields bw-fields--single">';
	$form .= '<input type="hidden" name="action" value="blueworx_lock_all_pages" />';
	$form .= '<input type="hidden" name="ids" value="' . esc_attr( implode( ',', $ready ) ) . '" />';
	$form .= wp_nonce_field( 'blueworx_lock_all_pages', '_wpnonce', true, false );
	$form .= blueworx_ds_notice(
		array(
			'tone' => 'info',
			'text' => __( 'Clients can still change the words, images and links on a locked page, but not add, move or remove its sections. You can unlock any page from its editor, or undo this run straight afterwards.', 'blueworx-labs-wordpress' ),
		)
	);
	$form .= '<div>' . blueworx_ds_button(
		array(
			'label'   => sprintf(
				/* translators: %s: number of pages. */
				_n( 'Lock %s page', 'Lock %s pages', count( $ready ), 'blueworx-labs-wordpress' ),
				number_format_i18n( count( $ready ) )
			),
			'variant' => 'primary',
			'type'    => 'submit',
			'icon'    => 'lock',
		)
	) . '</div></form>';

	$card['body'] .= $form;

	echo blueworx_ds_card( $card ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The design system helpers escape everything they emit.
}

/**
 * The undo for the last run, shown only while there is one.
 *
 * @return void
 */
function blueworx_lock_all_render_undo() {
	$record = blueworx_lock_all_undo_record();

	if ( ! $record ) {
		return;
	}

	$count = count( $record['pages'] );
	$user  = get_userdata( isset( $record['user'] ) ? (int) $record['user'] : 0 );

	$form  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="bw-fields bw-fields--single">';
	$form .= '<input type="hidden" name="action" value="blueworx_lock_all_pages_undo" />';
	$form .= '<input type="hidden" name="record" value="' . esc_attr( blueworx_lock_all_record_token( $record ) ) . '" />';
	$form .= wp_nonce_field( 'blueworx_lock_all_pages_undo', '_wpnonce', true, false );
	$form .= '<div>' . blueworx_ds_button(
		array(
			'label'   => __( 'Undo these locks', 'blueworx-labs-wordpress' ),
			'variant' => 'secondary',
			'type'    => 'submit',
			'icon'    => 'rotate-ccw',
		)
	) . '</div></form>';

	echo blueworx_ds_card( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The design system helpers escape everything they emit.
		array(
			'eyebrow' => __( 'Undo', 'blueworx-labs-wordpress' ),
			'title'   => sprintf(
				/* translators: %s: number of pages. */
				_n( '%s page was locked from this screen', '%s pages were locked from this screen', $count, 'blueworx-labs-wordpress' ),
				number_format_i18n( $count )
			),
			'note'    => sprintf(
				/* translators: 1: date and time, 2: username. */
				__( 'Last run on %1$s by %2$s. Undoing puts every page listed here back as it was before, including pages from earlier runs. A page whose lock you have changed by hand since is not touched.', 'blueworx-labs-wordpress' ),
				wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), isset( $record['time'] ) ? (int) $record['time'] : time() ),
				$user ? $user->user_login : __( 'someone', 'blueworx-labs-wordpress' )
			),
			'body'    => $form,
			'class'   => 'blueworx-lock-all__undo',
		)
	);
}

/**
 * Runs the lock after the person has seen the list and pressed the button.
 *
 * @return void
 */
function blueworx_lock_all_handle() {
	blueworx_require_post_request();

	if ( ! blueworx_lock_all_allowed() ) {
		wp_die( esc_html__( 'You do not have permission to lock pages.', 'blueworx-labs-wordpress' ), 403 );
	}

	check_admin_referer( 'blueworx_lock_all_pages' );

	$ids    = isset( $_POST['ids'] ) ? array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['ids'] ) ) ) ) : array();
	$locked = blueworx_lock_all_run( $ids, get_current_user_id() );

	if ( is_wp_error( $locked ) ) {
		blueworx_lock_all_set_notice(
			array(
				'tone'  => 'danger',
				'title' => __( 'No pages were locked.', 'blueworx-labs-wordpress' ),
				'text'  => $locked->get_error_message(),
			)
		);
		wp_safe_redirect( blueworx_lock_all_url() );
		exit;
	}

	$failed  = $locked['failed'];
	$skipped = isset( $locked['skipped'] ) ? $locked['skipped'] : 0;
	$locked  = $locked['locked'];

	// Pages left alone because they changed after the list was shown. One moved to Trash is no longer listed, so the note does not say where they are.
	$skipped_note = $skipped
		? sprintf(
			/* translators: %s: number of pages. */
			_n( '%s page changed or was moved to Trash after the list was shown, so it was left as it was.', '%s pages changed or were moved to Trash after the list was shown, so they were left as they were.', $skipped, 'blueworx-labs-wordpress' ),
			number_format_i18n( $skipped )
		)
		: '';

	if ( $failed ) {
		blueworx_lock_all_set_notice(
			array(
				'tone'  => 'warning',
				'title' => sprintf(
					/* translators: 1: pages locked, 2: pages that would not lock. */
					__( 'Locked %1$s, but %2$s would not lock.', 'blueworx-labs-wordpress' ),
					sprintf(
						/* translators: %s: number of pages. */
						_n( '%s page', '%s pages', $locked, 'blueworx-labs-wordpress' ),
						number_format_i18n( $locked )
					),
					sprintf(
						/* translators: %s: number of pages. */
						_n( '%s page', '%s pages', $failed, 'blueworx-labs-wordpress' ),
						number_format_i18n( $failed )
					)
				),
				'text'  => trim( __( 'The pages that would not lock are still listed below. Press the button to try again.', 'blueworx-labs-wordpress' ) . ' ' . $skipped_note ),
			)
		);
	} else {
		blueworx_lock_all_set_notice(
			array(
				'tone'  => $locked ? 'success' : 'info',
				'title' => $locked
					? sprintf(
						/* translators: %s: number of pages. */
						_n( 'Locked %s page.', 'Locked %s pages.', $locked, 'blueworx-labs-wordpress' ),
						number_format_i18n( $locked )
					)
					: __( 'No pages were locked.', 'blueworx-labs-wordpress' ),
				'text'  => $locked
					? trim( __( 'You can undo this below.', 'blueworx-labs-wordpress' ) . ' ' . $skipped_note )
					: ( $skipped
						? $skipped_note . ' ' . __( 'Any page that can still be locked is listed below.', 'blueworx-labs-wordpress' )
						: __( 'The pages listed were already locked, or no longer exist.', 'blueworx-labs-wordpress' ) ),
			)
		);
	}

	wp_safe_redirect( blueworx_lock_all_url() );
	exit;
}

/**
 * Puts the last run back.
 *
 * @return void
 */
function blueworx_lock_all_handle_undo() {
	blueworx_require_post_request();

	if ( ! blueworx_lock_all_allowed() ) {
		wp_die( esc_html__( 'You do not have permission to lock pages.', 'blueworx-labs-wordpress' ), 403 );
	}

	check_admin_referer( 'blueworx_lock_all_pages_undo' );

	$token  = isset( $_POST['record'] ) ? sanitize_text_field( wp_unslash( $_POST['record'] ) ) : '';
	$result = blueworx_lock_all_undo( $token );

	if ( is_wp_error( $result ) ) {
		blueworx_lock_all_set_notice(
			array(
				'tone'  => 'warning',
				'title' => __( 'Nothing was undone.', 'blueworx-labs-wordpress' ),
				'text'  => $result->get_error_message(),
			)
		);
		wp_safe_redirect( blueworx_lock_all_url() );
		exit;
	}

	$restored = $result['restored'];
	$failed   = $result['failed'];

	if ( $failed ) {
		blueworx_lock_all_set_notice(
			array(
				'tone'  => 'warning',
				'title' => sprintf(
					/* translators: %s: number of pages. */
					_n( '%s page would not go back.', '%s pages would not go back.', $failed, 'blueworx-labs-wordpress' ),
					number_format_i18n( $failed )
				),
				'text'  => __( 'They are still listed below. Press the button to try again.', 'blueworx-labs-wordpress' ),
			)
		);
	} else {
		blueworx_lock_all_set_notice(
			array(
				'tone'  => $restored ? 'success' : 'info',
				'title' => $restored
					? sprintf(
						/* translators: %s: number of pages. */
						_n( 'Put %s page back as it was.', 'Put %s pages back as they were.', $restored, 'blueworx-labs-wordpress' ),
						number_format_i18n( $restored )
					)
					: __( 'There was nothing to undo.', 'blueworx-labs-wordpress' ),
			)
		);
	}

	wp_safe_redirect( blueworx_lock_all_url() );
	exit;
}

if ( blueworx_feature_enabled( 'page_lock' ) ) {
	add_action( 'admin_menu', 'blueworx_lock_all_register_page' );
	add_action( 'admin_post_blueworx_lock_all_pages', 'blueworx_lock_all_handle' );
	add_action( 'admin_post_blueworx_lock_all_pages_undo', 'blueworx_lock_all_handle_undo' );
	// Ahead of the page lock's own guard (priority 10), so a refused change never reaches it.
	add_action( 'wp_insert_post', 'blueworx_lock_all_making_starts', PHP_INT_MIN, 3 );
	add_action( 'wp_insert_post', 'blueworx_lock_all_making_ends', PHP_INT_MAX, 3 );
	// Last, so it sees whether the page lock really will lock the new page.
	add_filter( 'blueworx_page_lock_new_pages', 'blueworx_lock_all_auto_lock_starts', PHP_INT_MAX, 2 );
	add_filter( 'update_post_metadata', 'blueworx_lock_all_guard', 5, 4 );
	add_filter( 'add_post_metadata', 'blueworx_lock_all_guard', 5, 4 );
	add_filter( 'delete_post_metadata', 'blueworx_lock_all_guard', 5, 4 );
	// After every other filter: if one of them refused the change, the claim is let go of straight away.
	add_filter( 'update_post_metadata', 'blueworx_lock_all_guard_late', PHP_INT_MAX, 5 );
	add_filter( 'add_post_metadata', 'blueworx_lock_all_guard_late', PHP_INT_MAX, 5 );
	add_filter( 'delete_post_metadata', 'blueworx_lock_all_guard_late', PHP_INT_MAX, 5 );
	add_action( 'updated_post_meta', 'blueworx_lock_all_hand_written', 10, 3 );
	add_action( 'added_post_meta', 'blueworx_lock_all_hand_written', 10, 3 );
	add_action( 'deleted_post_meta', 'blueworx_lock_all_hand_written', 10, 3 );
}
