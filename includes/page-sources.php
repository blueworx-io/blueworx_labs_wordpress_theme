<?php
/**
 * The Pages list's Source column: which plugin built each page, and the
 * protection that comes with being built by one.
 *
 * Plugins make pages the site is served from — a shop's checkout, a club's
 * rules page — and they turn up in WordPress's Pages list looking like any
 * other. This column says whose they are, and any page with a source is
 * read-only from the list: View and Edit are the only row actions offered,
 * and trashing or deleting it is refused whichever way the request comes.
 *
 * A plugin names its pages through one filter:
 *
 *     add_filter( 'blueworx_page_source', function ( $label, $post_id ) {
 *         return my_plugin_owns( $post_id ) ? 'Club page' : $label;
 *     }, 10, 2 );
 *
 * Every page needs a source. A page no plugin claims is given one in the
 * editor's Source panel — "Site page" for an ordinary page of the site — and
 * the editor will not publish it until it has one. A source chosen there is a
 * label only: it does not make the page read-only the way a plugin's does. A
 * page published some other way (the REST API, a connector, a script) with no
 * source is given the default, and a page that has none shows "No source" in
 * the list so somebody can choose one.
 *
 * Always on.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The list column's key. */
define( 'BLUEWORX_PAGE_SOURCE_COLUMN', 'blueworx_page_source' );

/** The meta key a source chosen in the editor is kept in. */
const BLUEWORX_PAGE_SOURCE_META = '_blueworx_page_source';

/**
 * The sources a page can be given in the editor, key => label.
 *
 * @return array<string,string>
 */
function blueworx_page_source_choices() {
	$choices = array(
		'site' => __( 'Site page', 'blueworx-labs-wordpress' ),
	);

	/**
	 * The sources a page can be given in the editor's Source panel.
	 *
	 * @param array<string,string> $choices Label keyed by the value saved.
	 */
	$choices = apply_filters( 'blueworx_page_source_choices', $choices );

	return is_array( $choices ) ? $choices : array();
}

/**
 * The source an ordinary page is given when nobody chose one.
 *
 * @return string A key of blueworx_page_source_choices().
 */
function blueworx_page_source_default() {
	return 'site';
}

/**
 * Tidies a chosen source: one of the known keys, or empty.
 *
 * @param mixed $value What was sent.
 * @return string
 */
function blueworx_page_source_clean( $value ) {
	$value = is_string( $value ) ? trim( $value ) : '';

	return isset( blueworx_page_source_choices()[ $value ] ) ? $value : '';
}

/**
 * What a page is called in the Source column. Pure.
 *
 * A plugin's claim comes first; a source chosen in the editor is only a
 * fallback, so a store page that was once marked "Site page" by hand still
 * reads as the store's.
 *
 * @param string               $claimed  What a plugin calls the page, '' for none.
 * @param string               $assigned The source chosen in the editor, '' for none.
 * @param array<string,string> $choices  From blueworx_page_source_choices().
 * @return string '' when the page has no source.
 */
function blueworx_page_source_label_for( $claimed, $assigned, $choices ) {
	if ( '' !== (string) $claimed ) {
		return (string) $claimed;
	}

	return isset( $choices[ (string) $assigned ] ) ? (string) $choices[ (string) $assigned ] : '';
}

/**
 * What the Source column calls a page: a plugin's name for it, else the
 * source chosen in the editor, else ''.
 *
 * @param int $post_id The page.
 * @return string
 */
function blueworx_page_source_label( $post_id ) {
	$post_id = (int) $post_id;

	if ( $post_id <= 0 ) {
		return '';
	}

	return blueworx_page_source_label_for(
		blueworx_page_source( $post_id ),
		(string) get_post_meta( $post_id, BLUEWORX_PAGE_SOURCE_META, true ),
		blueworx_page_source_choices()
	);
}

/**
 * Whether a page being saved should be given the default source. Pure.
 *
 * Only when it goes live with no source at all — a page published through
 * the REST API, a connector or a script, where nobody saw the Source panel.
 * A page that was live already is left as it is, so the list keeps showing
 * "No source" until somebody chooses one.
 *
 * @param string $post_type  The post's type.
 * @param string $new_status Its status now.
 * @param string $old_status Its status before the save, '' for a new post.
 * @param bool   $has_source Whether it has a source already.
 * @return bool
 */
function blueworx_page_source_needs_default( $post_type, $new_status, $old_status, $has_source ) {
	$live = array( 'publish', 'future', 'private' );

	return 'page' === $post_type
		&& ! $has_source
		&& in_array( $new_status, $live, true )
		&& ! in_array( $old_status, $live, true );
}

/**
 * Who built a page, or '' when no plugin claims it.
 *
 * @param int $post_id The page.
 * @return string
 */
function blueworx_page_source( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id <= 0 ) {
		return '';
	}
	$label = apply_filters( 'blueworx_page_source', '', $post_id );
	return is_string( $label ) ? trim( $label ) : '';
}

/**
 * The Pages list's columns with Source beside the title, where it is read.
 * Pure.
 *
 * @param array<string,string> $columns WordPress's columns.
 * @return array<string,string>
 */
function blueworx_page_sources_columns( $columns ) {
	$out = array();
	foreach ( (array) $columns as $key => $label ) {
		$out[ $key ] = $label;
		if ( 'title' === $key ) {
			$out[ BLUEWORX_PAGE_SOURCE_COLUMN ] = 'Source';
		}
	}
	if ( ! isset( $out[ BLUEWORX_PAGE_SOURCE_COLUMN ] ) ) {
		$out[ BLUEWORX_PAGE_SOURCE_COLUMN ] = 'Source';
	}
	return $out;
}

/**
 * The row actions a page keeps. Pure.
 *
 * An allowlist rather than a list of removals: another plugin can add a row
 * action of its own, and anything not thought about should not be offered on
 * a page the site depends on.
 *
 * @param array<string,string> $actions   What WordPress offered.
 * @param bool                 $has_source Whether the page has a source.
 * @return array<string,string>
 */
function blueworx_page_sources_row_actions( $actions, $has_source ) {
	$actions = is_array( $actions ) ? $actions : array();
	if ( ! $has_source ) {
		return $actions;
	}
	return array_intersect_key( $actions, array_flip( array( 'edit', 'view' ) ) );
}

/**
 * Prints the column on a row.
 *
 * @param string $column  Which column is being printed.
 * @param int    $post_id The page the row is for.
 * @return void
 */
function blueworx_page_sources_column( $column, $post_id ) {
	if ( BLUEWORX_PAGE_SOURCE_COLUMN !== $column ) {
		return;
	}
	echo wp_kses_post( blueworx_page_sources_cell( blueworx_page_source_label( $post_id ) ) );
}

/**
 * The column's text for a page. Pure.
 *
 * @param string $label What the page is called, '' when it has no source.
 * @return string HTML.
 */
function blueworx_page_sources_cell( $label ) {
	if ( '' !== (string) $label ) {
		return esc_html( $label );
	}

	return sprintf(
		'<span class="bw-badge bw-badge--warning blueworx-page-source-missing" title="%1$s"><span class="bw-badge__dot"></span>%2$s</span>',
		esc_attr__( 'Open the page and choose a source in the Source panel.', 'blueworx-labs-wordpress' ),
		esc_html__( 'No source', 'blueworx-labs-wordpress' )
	);
}

/**
 * The row-actions filter: a page with a source keeps only View and Edit.
 *
 * @param array<string,string> $actions What WordPress offered.
 * @param WP_Post|int          $post    The page the row is for.
 * @return array<string,string>
 */
function blueworx_page_sources_filter_row_actions( $actions, $post = null ) {
	$post_id = is_object( $post ) && isset( $post->ID ) ? (int) $post->ID : (int) $post;
	return blueworx_page_sources_row_actions( $actions, blueworx_page_source( $post_id ) !== '' );
}

/**
 * A source label as it reads mid-sentence. Pure.
 *
 * Ordinary words drop their capital ("Legal page" reads "legal page"), but a
 * product's name keeps its own spelling: "SureCart page" stays as it is.
 *
 * @param string $label What the Source column calls the page.
 * @return string
 */
function blueworx_page_source_in_sentence( $label ) {
	return (string) preg_replace_callback(
		'/\b[A-Z][a-z]+\b/',
		static function ( $word ) {
			return strtolower( $word[0] );
		},
		(string) $label
	);
}

/**
 * Refuses to trash or delete a page a plugin built, whoever asked.
 *
 * Both hooks fire before WordPress does the deed, so stopping the request
 * here stops the deletion — from the list, a bulk action, the REST API or
 * another plugin. Blunt, deliberately: there is no right way to carry on
 * once a page the site routes through has gone.
 *
 * @param int $post_id The page about to go.
 * @return void
 */
function blueworx_page_sources_refuse_deletion( $post_id ) {
	$source = blueworx_page_source( $post_id );
	if ( '' === $source ) {
		return;
	}
	wp_die(
		esc_html(
			sprintf(
				/* translators: %s: what the Source column calls the page, e.g. "legal page". */
				__( 'This is a %s. The site is served from it, so it cannot be deleted. Open it to edit it instead.', 'blueworx-labs-wordpress' ),
				blueworx_page_source_in_sentence( $source )
			)
		),
		esc_html( $source ),
		array( 'response' => 403 )
	);
}

/**
 * Gives a page published with no source the default one.
 *
 * Runs after WordPress has saved the page's meta, so a source sent with the
 * same request is already there to be seen.
 *
 * @param int          $post_id     The page.
 * @param WP_Post      $post        The page as saved.
 * @param bool         $update      Whether it already existed.
 * @param WP_Post|null $post_before The page before the save, null for a new one.
 * @return void
 */
function blueworx_page_sources_apply_default( $post_id, $post, $update, $post_before ) {
	if ( ! is_object( $post ) || ! isset( $post->post_type, $post->post_status ) ) {
		return;
	}

	$old = is_object( $post_before ) && isset( $post_before->post_status ) ? (string) $post_before->post_status : '';

	$has_source = '' !== blueworx_page_source_label( $post_id );
	if ( blueworx_page_source_needs_default( (string) $post->post_type, (string) $post->post_status, $old, $has_source ) ) {
		update_post_meta( (int) $post_id, BLUEWORX_PAGE_SOURCE_META, blueworx_page_source_default() );
	}
}

/**
 * Registers the chosen source, so the editor can read and save it.
 *
 * @return void
 */
function blueworx_page_sources_register_meta() {
	register_post_meta(
		'page',
		BLUEWORX_PAGE_SOURCE_META,
		array(
			'type'              => 'string',
			'single'            => true,
			'default'           => '',
			'show_in_rest'      => true,
			'sanitize_callback' => 'blueworx_page_source_clean',
			'auth_callback'     => 'blueworx_page_sources_can_edit',
		)
	);
}

/**
 * Whether the current user may choose a page's source: whoever can edit it.
 *
 * @param bool   $allowed  Whether the user can change the meta.
 * @param string $meta_key The meta key.
 * @param int    $post_id  The page.
 * @return bool
 */
function blueworx_page_sources_can_edit( $allowed, $meta_key, $post_id ) {
	return current_user_can( 'edit_post', (int) $post_id );
}

/**
 * Adds the Source panel to the page editor, and holds back publishing until
 * the page has a source.
 *
 * @return void
 */
function blueworx_page_sources_editor_assets() {
	$post = get_post();

	if ( ! $post || 'page' !== $post->post_type ) {
		return;
	}

	$choices = array();
	foreach ( blueworx_page_source_choices() as $value => $label ) {
		$choices[] = array(
			'value' => (string) $value,
			'label' => (string) $label,
		);
	}

	wp_enqueue_script(
		'blueworx-page-source',
		BLUEWORX_LABS_URL . 'assets/js/page-source.js',
		array( 'wp-plugins', 'wp-editor', 'wp-components', 'wp-data', 'wp-element', 'wp-notices' ),
		BLUEWORX_LABS_VERSION,
		true
	);
	wp_localize_script(
		'blueworx-page-source',
		'blueworxPageSource',
		array(
			'metaKey'    => BLUEWORX_PAGE_SOURCE_META,
			'claimed'    => blueworx_page_source( (int) $post->ID ),
			'choices'    => $choices,
			'defaultKey' => blueworx_page_source_default(),
			'copy'       => array(
				'title'    => __( 'Source', 'blueworx-labs-wordpress' ),
				'label'    => __( 'Where this page comes from', 'blueworx-labs-wordpress' ),
				'choose'   => __( 'Choose a source', 'blueworx-labs-wordpress' ),
				'help'     => __( 'Every page needs a source. Most pages are Site pages.', 'blueworx-labs-wordpress' ),
				/* translators: %s: what a plugin calls the page, e.g. "Legal page". */
				'claimed'  => __( 'This is a %s. Its source is set for it.', 'blueworx-labs-wordpress' ),
				'required' => __( 'Choose a source for this page before publishing. Most pages are Site pages.', 'blueworx-labs-wordpress' ),
				/* translators: %s: the default source, e.g. "Site page". */
				'useIt'    => __( 'Use %s', 'blueworx-labs-wordpress' ),
			),
		)
	);
}

add_action( 'init', 'blueworx_page_sources_register_meta', 20 );
add_action( 'enqueue_block_editor_assets', 'blueworx_page_sources_editor_assets' );
add_action( 'wp_after_insert_post', 'blueworx_page_sources_apply_default', 10, 4 );
add_filter( 'manage_pages_columns', 'blueworx_page_sources_columns' );
add_action( 'manage_pages_custom_column', 'blueworx_page_sources_column', 10, 2 );
add_filter( 'page_row_actions', 'blueworx_page_sources_filter_row_actions', 10, 2 );
add_action( 'wp_trash_post', 'blueworx_page_sources_refuse_deletion' );
add_action( 'before_delete_post', 'blueworx_page_sources_refuse_deletion' );
