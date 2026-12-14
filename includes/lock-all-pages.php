<?php
/**
 * Lock all pages.
 *
 * The page lock locks every page made after it was switched on. Pages made
 * before that are not locked, so a site that gains the lock later needs a way
 * to catch them up. This is it: an administrator-only screen under Pages that
 * first lists the pages it would lock (a dry run, nothing changes), then locks
 * exactly those, and keeps each page's previous state so the whole run can be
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
			'post_status'            => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page'         => -1,
			'orderby'                => 'title',
			'order'                  => 'ASC',
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'suppress_filters'       => true,
		)
	);

	return array_values(
		array_filter(
			array_map( 'intval', $ids ),
			function ( $id ) {
				return 'on' !== blueworx_lock_all_state( $id );
			}
		)
	);
}

/**
 * The record of the last run, if there is one still to undo.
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
 * Locks the given pages, remembering how each one was.
 *
 * Only pages that are still covered and still unlocked are touched, so what
 * was listed is the most this can do. A page already in the undo record keeps
 * the state it first had, so running twice never loses the original.
 *
 * @param int[] $ids     Page IDs the person was shown.
 * @param int   $user_id Who ran it.
 * @return int How many pages were locked.
 */
function blueworx_lock_all_run( $ids, $user_id ) {
	$record   = blueworx_lock_all_undo_record();
	$previous = isset( $record['pages'] ) ? $record['pages'] : array();
	$locked   = 0;

	foreach ( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) as $id ) {
		$post = get_post( $id );

		if ( ! $post || ! \Blueworx\PageLock\v1\Lock::covers( $post->post_type ) || in_array( $post->post_status, array( 'trash', 'auto-draft', 'inherit' ), true ) ) {
			continue;
		}

		$state = blueworx_lock_all_state( $id );
		if ( 'on' === $state ) {
			continue;
		}

		if ( ! update_post_meta( $id, \Blueworx\PageLock\v1\Lock::META, true ) && ! \Blueworx\PageLock\v1\Lock::is_locked( $id ) ) {
			continue;
		}

		if ( ! isset( $previous[ $id ] ) ) {
			$previous[ $id ] = $state;
		}
		++$locked;
	}

	if ( $locked ) {
		update_option(
			blueworx_lock_all_option(),
			array(
				'time'  => time(),
				'user'  => (int) $user_id,
				'pages' => $previous,
			),
			false
		);
	}

	return $locked;
}

/**
 * Puts every page the last run locked back as it was, then forgets the record.
 *
 * @return int How many pages were put back.
 */
function blueworx_lock_all_undo() {
	$record = blueworx_lock_all_undo_record();
	$count  = 0;

	$pages = isset( $record['pages'] ) ? $record['pages'] : array();

	foreach ( $pages as $id => $state ) {
		$id = (int) $id;

		if ( ! get_post( $id ) ) {
			continue;
		}

		if ( 'off' === $state ) {
			update_post_meta( $id, \Blueworx\PageLock\v1\Lock::META, false );
		} else {
			delete_post_meta( $id, \Blueworx\PageLock\v1\Lock::META );
		}
		++$count;
	}

	delete_option( blueworx_lock_all_option() );

	return $count;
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
			'lede'    => __( 'Pages made before the lock was switched on are not locked. This lists them first, locks only the ones you see, and keeps how each one was so you can undo it.', 'blueworx-labs-wordpress' ),
		)
	);

	$notice = blueworx_lock_all_take_notice();
	if ( $notice ) {
		echo wp_kses( blueworx_ds_notice( $notice ), blueworx_ds_allowed_html() );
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

	$shown = 200;
	$rows  = '';
	foreach ( array_slice( $ids, 0, $shown ) as $id ) {
		$status = get_post_status_object( get_post_status( $id ) );
		$state  = blueworx_lock_all_state( $id );
		$title  = get_the_title( $id );

		$rows .= '<tr>'
			. '<td><span class="bw-table__primary">' . esc_html( '' !== $title ? $title : __( '(no title)', 'blueworx-labs-wordpress' ) ) . '</span></td>'
			. '<td>' . esc_html( $status ? $status->label : '' ) . '</td>'
			. '<td>' . esc_html( 'off' === $state ? __( 'Unlocked', 'blueworx-labs-wordpress' ) : __( 'Never locked', 'blueworx-labs-wordpress' ) ) . '</td>'
			. '</tr>';
	}

	$table = '<div class="bw-tablescroll"><table class="bw-table" data-blueworx-lock-all-list><thead><tr>'
		. '<th scope="col">' . esc_html__( 'Page', 'blueworx-labs-wordpress' ) . '</th>'
		. '<th scope="col">' . esc_html__( 'Status', 'blueworx-labs-wordpress' ) . '</th>'
		. '<th scope="col">' . esc_html__( 'Now', 'blueworx-labs-wordpress' ) . '</th>'
		. '</tr></thead><tbody>' . $rows . '</tbody></table></div>';

	if ( count( $ids ) > $shown ) {
		/* translators: %d: number of pages not listed. */
		$table .= '<p class="bw-field__help">' . esc_html( sprintf( _n( 'And %d more page.', 'And %d more pages.', count( $ids ) - $shown, 'blueworx-labs-wordpress' ), count( $ids ) - $shown ) ) . '</p>';
	}

	$form  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="bw-fields bw-fields--single">';
	$form .= '<input type="hidden" name="action" value="blueworx_lock_all_pages" />';
	$form .= '<input type="hidden" name="ids" value="' . esc_attr( implode( ',', $ids ) ) . '" />';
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
				_n( 'Lock %s page', 'Lock %s pages', count( $ids ), 'blueworx-labs-wordpress' ),
				number_format_i18n( count( $ids ) )
			),
			'variant' => 'primary',
			'type'    => 'submit',
			'icon'    => 'lock',
		)
	) . '</div></form>';

	echo blueworx_ds_card( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The design system helpers escape everything they emit.
		array(
			'eyebrow' => __( 'Dry run', 'blueworx-labs-wordpress' ),
			'title'   => sprintf(
				/* translators: %s: number of pages. */
				_n( '%s page would be locked', '%s pages would be locked', count( $ids ), 'blueworx-labs-wordpress' ),
				number_format_i18n( count( $ids ) )
			),
			'note'    => __( 'Nothing has changed yet. Locking happens only when you press the button.', 'blueworx-labs-wordpress' ),
			'body'    => $table . $form,
			'class'   => 'blueworx-lock-all__preview',
		)
	);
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
	$form .= wp_nonce_field( 'blueworx_lock_all_pages_undo', '_wpnonce', true, false );
	$form .= '<div>' . blueworx_ds_button(
		array(
			'label'   => __( 'Undo the last lock', 'blueworx-labs-wordpress' ),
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
				_n( '%s page was locked by the last run', '%s pages were locked by the last run', $count, 'blueworx-labs-wordpress' ),
				number_format_i18n( $count )
			),
			'note'    => sprintf(
				/* translators: 1: date and time, 2: username. */
				__( 'Run on %1$s by %2$s. Undoing puts each of these pages back as it was before, locked or not. Pages you locked yourself are not touched.', 'blueworx-labs-wordpress' ),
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
	if ( ! blueworx_lock_all_allowed() ) {
		wp_die( esc_html__( 'You do not have permission to lock pages.', 'blueworx-labs-wordpress' ), 403 );
	}

	check_admin_referer( 'blueworx_lock_all_pages' );

	$ids    = isset( $_POST['ids'] ) ? array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['ids'] ) ) ) ) : array();
	$locked = blueworx_lock_all_run( $ids, get_current_user_id() );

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
				? __( 'You can undo this below.', 'blueworx-labs-wordpress' )
				: __( 'The pages listed were already locked, or no longer exist.', 'blueworx-labs-wordpress' ),
		)
	);

	wp_safe_redirect( blueworx_lock_all_url() );
	exit;
}

/**
 * Puts the last run back.
 *
 * @return void
 */
function blueworx_lock_all_handle_undo() {
	if ( ! blueworx_lock_all_allowed() ) {
		wp_die( esc_html__( 'You do not have permission to lock pages.', 'blueworx-labs-wordpress' ), 403 );
	}

	check_admin_referer( 'blueworx_lock_all_pages_undo' );

	$restored = blueworx_lock_all_undo();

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

	wp_safe_redirect( blueworx_lock_all_url() );
	exit;
}

if ( blueworx_feature_enabled( 'page_lock' ) ) {
	add_action( 'admin_menu', 'blueworx_lock_all_register_page' );
	add_action( 'admin_post_blueworx_lock_all_pages', 'blueworx_lock_all_handle' );
	add_action( 'admin_post_blueworx_lock_all_pages_undo', 'blueworx_lock_all_handle_undo' );
}
