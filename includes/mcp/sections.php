<?php
/**
 * BlueWorx: Connect Claude — the starting sections.
 *
 * Two tools. list_sections names the starting sections (includes/sections.php)
 * and gives the block markup of the ones asked for. insert_section puts one or
 * more of them on a page, so a page starts from tested pieces instead of
 * hand-written markup.
 *
 * insert_section saves through WordPress's own REST layer, as the connected
 * user, exactly as update_content does: the page lock, the user's own
 * permissions and every save hook apply. Someone who is not an administrator cannot
 * add sections to a locked page that already has them (a new page can be given
 * its first layout once); an administrator is not held by the lock. The change
 * is recorded in the Claude changelog.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Describes the two section tools, for tools/list.
 *
 * @return array Tool definitions.
 */
function blueworx_mcp_sections_tool_definitions() {
	// What this site can use now, so a section it would refuse is not offered.
	// With none usable (Site styles off) no names are listed, and each call says why.
	$names   = array_keys( blueworx_sections() );
	$choices = empty( $names ) ? array() : array( 'enum' => $names );
	$example = array_values( array_intersect( array( 'hero', 'card-grid', 'faqs', 'call-to-action' ), $names ) );

	return array(
		array(
			'name'        => 'list_sections',
			'title'       => 'List starting sections',
			'description' => 'Lists the starting sections a page can be built from (the list this site can use: a hero, a card grid, a call to action and so on): name, title and what each is for. Use "hero" first on a page, and "hero-home" only on the front page (a page title is its one main heading everywhere else). Give "names" to also get the block markup of those sections, ready to use as page content. They are made of standard blocks and use the site\'s named colours, fonts and sizes. Start a page from these instead of writing block markup by hand, then change the words.',
			'inputSchema' => array(
				'type'       => 'object',
				'properties' => array(
					'names' => array(
						'type'        => 'array',
						'items'       => array_merge( array( 'type' => 'string' ), $choices ),
						'description' => 'Sections whose block markup to include.',
					),
				),
			),
			'annotations' => array(
				'readOnlyHint'  => true,
				'openWorldHint' => false,
			),
		),
		array(
			'name'        => 'insert_section',
			'title'       => 'Insert starting sections',
			'description' => 'Adds one or more starting sections to a page, in the order given, then returns the page. Use list_sections to see them. The sections arrive with placeholder words: change them afterwards with update_content (replace the words, keep the blocks). One hero per page, first on the page: "hero" for every page but the front page, "hero-home" for the front page. The page lock applies as it does for the person who connected Claude: someone who is not an administrator cannot add sections to a locked page that already has them (a new page can be given its first layout once).',
			'inputSchema' => array(
				'type'       => 'object',
				'properties' => array(
					'id'       => array(
						'type'        => 'integer',
						'description' => 'ID of the page.',
					),
					'sections' => array(
						'type'        => 'array',
						'minItems'    => 1,
						'items'       => array_merge( array( 'type' => 'string' ), $choices ),
						'description' => 'Section names, in the order they should appear' . ( $example ? ', e.g. ' . wp_json_encode( $example ) : '' ) . '. list_sections gives the names.',
					),
					'position' => array(
						'type'        => 'string',
						'enum'        => array( 'end', 'start' ),
						'description' => 'Add after the page\'s existing content (end, the default) or before it (start).',
					),
				),
				'required'   => array( 'id', 'sections' ),
			),
			'annotations' => array(
				'readOnlyHint'    => false,
				'destructiveHint' => false,
				'openWorldHint'   => false,
			),
		),
	);
}

/**
 * Maps the section tools to the functions that run them.
 *
 * @return array Callables keyed by tool name.
 */
function blueworx_mcp_sections_tool_handlers() {
	return array(
		'list_sections'  => 'blueworx_mcp_tool_list_sections',
		'insert_section' => 'blueworx_mcp_tool_insert_section',
	);
}

/**
 * Checks a list of section names.
 *
 * @param mixed $names What was given.
 * @return string[]|WP_Error The names, or why they cannot be used.
 */
function blueworx_mcp_sections_resolve( $names ) {
	$blocked = blueworx_sections_blocked_reason();

	if ( '' !== $blocked ) {
		return new WP_Error( 'sections_unavailable', $blocked );
	}

	if ( ! is_array( $names ) || empty( $names ) ) {
		return new WP_Error( 'no_sections', 'Give at least one section name. list_sections shows them.' );
	}

	$known = blueworx_sections();
	$out   = array();

	foreach ( $names as $name ) {
		$name = is_scalar( $name ) ? sanitize_key( (string) $name ) : '';

		if ( ! isset( $known[ $name ] ) ) {
			return new WP_Error( 'unknown_section', 'Unknown section "' . $name . '". Available: ' . implode( ', ', array_keys( $known ) ) . '.' );
		}

		$out[] = $name;
	}

	return $out;
}

/**
 * Tool: list_sections.
 *
 * @param array $args Arguments.
 * @return array|WP_Error Result.
 */
function blueworx_mcp_tool_list_sections( $args ) {
	$wanted  = array();
	$blocked = blueworx_sections_blocked_reason();

	if ( '' !== $blocked ) {
		return new WP_Error( 'sections_unavailable', $blocked );
	}

	if ( ! empty( $args['names'] ) ) {
		$wanted = blueworx_mcp_sections_resolve( $args['names'] );

		if ( is_wp_error( $wanted ) ) {
			return $wanted;
		}
	}

	$sections = array();

	foreach ( blueworx_sections() as $slug => $section ) {
		$item = array(
			'name'        => $slug,
			'title'       => $section['title'],
			'description' => $section['description'],
		);

		if ( in_array( $slug, $wanted, true ) ) {
			$item['content'] = blueworx_section_markup( $slug );
		}

		$sections[] = $item;
	}

	return array( 'sections' => $sections );
}

/**
 * A page ID, only if it is a whole number above zero.
 *
 * Not absint() or a cast: they would turn -7 into page 7 and 7.9 into page 7,
 * and sections would go on the wrong page.
 *
 * @param mixed $raw What was given.
 * @return int The ID, or 0 when it is not one.
 */
function blueworx_mcp_sections_page_id( $raw ) {
	// A float is exact only up to 2^53; past that, or past what an integer holds,
	// a cast lands on a different number.
	if ( is_float( $raw ) ) {
		$raw = floor( $raw ) === $raw && abs( $raw ) < 9007199254740992.0 ? (int) $raw : 0;
	}

	if ( is_string( $raw ) ) {
		$raw   = ltrim( trim( $raw ), '0' );
		$whole = 1 === preg_match( '/^[0-9]+$/', $raw );

		// A number too big for an integer would be cut down to PHP_INT_MAX.
		$raw = $whole && (string) (int) $raw === $raw ? (int) $raw : 0;
	}

	return is_int( $raw ) && $raw > 0 ? $raw : 0;
}

/**
 * Whether a page's title is drawn above its content, as its main heading.
 *
 * The same answer page.php gives: every page but the front page. The Legal
 * page template draws its title on every page, the front page too.
 *
 * @param int $id Page ID.
 * @return bool
 */
function blueworx_mcp_sections_page_shows_title( $id ) {
	if ( BLUEWORX_LEGAL_TEMPLATE === get_page_template_slug( $id ) ) {
		return true;
	}

	$is_front = 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front', 0 ) === (int) $id;

	return blueworx_frame_shows_title( $is_front );
}

/**
 * Tool: insert_section.
 *
 * @param array $args Arguments.
 * @return array|WP_Error Result.
 */
function blueworx_mcp_tool_insert_section( $args ) {
	$id = blueworx_mcp_sections_page_id( $args['id'] ?? 0 );

	if ( 0 === $id ) {
		return new WP_Error( 'invalid_id', 'Give the page ID, a whole number above zero.' );
	}

	$names = blueworx_mcp_sections_resolve( $args['sections'] ?? array() );

	if ( is_wp_error( $names ) ) {
		return $names;
	}

	// A page that shows its title already has its one main heading, and a page
	// that does not has none: the hero is chosen to match.
	// One hero, in either form: two would be two main headings or two page tops.
	if ( count( array_intersect( $names, array( 'hero', 'hero-home' ) ) ) > 1 ) {
		return new WP_Error( 'one_hero', 'A page has one hero. Name "hero" or "hero-home" once, not both and not twice.' );
	}

	$shows_title = blueworx_mcp_sections_page_shows_title( $id );
	$position    = isset( $args['position'] ) && 'start' === $args['position'] ? 'start' : 'end';
	$locked      = blueworx_mcp_surecart_page_locked_error( $id );

	if ( $locked ) {
		return $locked;
	}

	$page = blueworx_mcp_rest( 'GET', '/wp/v2/pages/' . $id, array( 'context' => 'edit' ) );

	if ( is_wp_error( $page ) ) {
		return $page;
	}

	$existing = isset( $page['content']['raw'] ) ? trim( (string) $page['content']['raw'] ) : '';
	$added    = array();

	// A page has one main heading: its title where that is shown, or one already
	// in its content. The hero is chosen to match.
	$has_main = $shows_title || 1 === preg_match( '/<h1[\s>]/i', $existing );

	if ( $has_main && in_array( 'hero-home', $names, true ) ) {
		return new WP_Error( 'hero_home_not_here', 'This page already has its main heading (its title, or a heading in its content), so "hero-home" would give it a second one. Use "hero" instead; "hero-home" is for a front page with no main heading yet.' );
	}

	if ( ! $has_main && in_array( 'hero', $names, true ) ) {
		return new WP_Error( 'hero_needs_home', 'This page does not show its title and has no main heading, so "hero" would leave it without one. Use "hero-home" instead.' );
	}

	foreach ( $names as $name ) {
		$added[] = blueworx_section_markup( $name );
	}

	$added   = implode( "\n\n", $added );
	$content = '' === $existing ? $added : ( 'start' === $position ? $added . "\n\n" . $existing : $existing . "\n\n" . $added );

	$saved = blueworx_mcp_rest(
		'POST',
		'/wp/v2/pages/' . $id,
		array(
			'content' => $content,
			'context' => 'edit',
		)
	);

	if ( is_wp_error( $saved ) ) {
		return $saved;
	}

	$out             = blueworx_mcp_shape_item( $saved, false );
	$out['inserted'] = $names;

	if ( 'builder' === get_post_meta( $id, '_elementor_edit_mode', true ) ) {
		$out['warning'] = 'This page is built with Elementor, so the sections are saved but will not show on the live page. Build the page in Elementor instead.';
	}

	$out['_log'] = array( 'updated', 'page #' . $out['id'] . ' ' . $out['title'] . ' (added ' . implode( ', ', $names ) . ')' );

	return $out;
}
