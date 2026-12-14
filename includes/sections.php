<?php
/**
 * Starting sections.
 *
 * Five tested pieces a page is built from: hero, card grid, FAQs, call to
 * action and logo strip. Each is a block pattern, so it shows in the block
 * editor's pattern list under "BlueWorx sections", and Claude can list and
 * insert them (includes/mcp/sections.php).
 *
 * The hero comes in two forms. A page's title is drawn above its content as the
 * page's one main heading (H1) on every page but the front page, so "Hero"
 * carries an H2. "Hero (home page)" carries the H1, for the front page, where
 * the title is not drawn.
 *
 * The sections use the site's named colours, fonts and sizes, which the block
 * editor offers only while Site styles is on (Design screen). With it off they
 * are not offered, and Claude is told why. The FAQs need the Details block
 * (WordPress 6.3 and later) and are left out without it.
 *
 * Built in the foundation's order: standard blocks first, Spectra blocks only
 * where a standard block cannot do the job, Spectra Pro after that, and CSS
 * last. All of them are standard blocks, so a section opens the same whether or
 * not Spectra is on. Colours, fonts and sizes are the theme's named ones
 * (slugs such as "surface", "heading" and "h2"), never fixed values.
 *
 * The markup lives in includes/sections/markup/. tests/sections.spec.js opens
 * every section in the block editor and fails on any "unexpected or invalid
 * content" warning.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every starting section there is, whether or not this site can use it now.
 *
 * Each has a title, a description, the markup file's name, a heading level
 * where it matters, and the blocks it needs.
 *
 * @return array[] Keyed by slug.
 */
function blueworx_sections_all() {
	return array(
		'hero'           => array(
			'title'       => __( 'Hero', 'blueworx-labs-wordpress' ),
			'description' => __( 'The top of a page: a small label, a big heading, a short promise and two buttons. Use it first on any page except the front page: the page title above it is the page\'s one main heading, so this heading is a second-level one.', 'blueworx-labs-wordpress' ),
			'file'        => 'hero',
			'level'       => 2,
		),
		'hero-home'      => array(
			'title'       => __( 'Hero (home page)', 'blueworx-labs-wordpress' ),
			'description' => __( 'The same hero with the page\'s one main heading (H1), for the front page, where the page title is not shown above the content. Use it on the front page only.', 'blueworx-labs-wordpress' ),
			'file'        => 'hero',
			'level'       => 1,
		),
		'card-grid'      => array(
			'title'       => __( 'Card grid', 'blueworx-labs-wordpress' ),
			'description' => __( 'A heading and a line of introduction over three cards, each with a small heading and a few words.', 'blueworx-labs-wordpress' ),
			'file'        => 'card-grid',
		),
		'faqs'           => array(
			'title'       => __( 'FAQs', 'blueworx-labs-wordpress' ),
			'description' => __( 'A heading over four questions that open to show their answers.', 'blueworx-labs-wordpress' ),
			'file'        => 'faqs',
			'requires'    => array( 'core/details' ),
		),
		'call-to-action' => array(
			'title'       => __( 'Call to action', 'blueworx-labs-wordpress' ),
			'description' => __( 'A dark band with a heading, one sentence and a button, to end a page on the next step.', 'blueworx-labs-wordpress' ),
			'file'        => 'call-to-action',
		),
		'logo-strip'     => array(
			'title'       => __( 'Logo strip', 'blueworx-labs-wordpress' ),
			'description' => __( 'A "Trusted by" line over a row of five grey placeholder logos, to swap for client or partner logos (set each one\'s alt text to the company\'s name).', 'blueworx-labs-wordpress' ),
			'file'        => 'logo-strip',
		),
	);
}

/**
 * Whether the block editor has every block a section is made of.
 *
 * @param array $section A section from blueworx_sections_all().
 * @return bool
 */
function blueworx_section_blocks_exist( $section ) {
	foreach ( (array) ( $section['requires'] ?? array() ) as $block ) {
		if ( ! WP_Block_Type_Registry::get_instance()->is_registered( $block ) ) {
			return false;
		}
	}

	return true;
}

/**
 * Why the sections cannot be used on this site, or an empty string when they can.
 *
 * They are made with the site's named colours, fonts and sizes, which exist
 * only while Site styles is on.
 *
 * @return string
 */
function blueworx_sections_blocked_reason() {
	if ( ! blueworx_feature_enabled( 'site_styles' ) ) {
		return __( 'The starting sections use the site\'s own colours, fonts and sizes, which are offered only while Site styles is on. An administrator can switch it on at Enhancements > Appearance.', 'blueworx-labs-wordpress' );
	}

	return '';
}

/**
 * The starting sections this site can use now, in the order they are offered.
 *
 * Empty while Site styles is off. A section whose blocks this WordPress does
 * not have is left out.
 *
 * @return array[] Keyed by slug.
 */
function blueworx_sections() {
	if ( '' !== blueworx_sections_blocked_reason() ) {
		return array();
	}

	return array_filter( blueworx_sections_all(), 'blueworx_section_blocks_exist' );
}

/**
 * One section's block markup.
 *
 * @param string $slug Section slug, e.g. "hero".
 * @return string The markup, or an empty string for a slug that is not a section this site can use.
 */
function blueworx_section_markup( $slug ) {
	$slug     = (string) $slug;
	$sections = blueworx_sections();

	if ( ! isset( $sections[ $slug ] ) ) {
		return '';
	}

	$blueworx_section = $sections[ $slug ];

	ob_start();
	include BLUEWORX_LABS_PATH . 'includes/sections/markup/' . $blueworx_section['file'] . '.php';

	return trim( (string) ob_get_clean() );
}

/**
 * Offers the sections in the block editor's pattern list.
 *
 * @return void
 */
function blueworx_sections_register() {
	if ( ! function_exists( 'register_block_pattern' ) ) {
		return;
	}

	$sections = blueworx_sections();

	if ( empty( $sections ) ) {
		return;
	}

	register_block_pattern_category(
		'blueworx-sections',
		array(
			'label'       => __( 'BlueWorx sections', 'blueworx-labs-wordpress' ),
			'description' => __( 'Starting sections for a page, in the site\'s own colours, fonts and sizes.', 'blueworx-labs-wordpress' ),
		)
	);

	foreach ( $sections as $slug => $section ) {
		register_block_pattern(
			'blueworx/section-' . $slug,
			array(
				'title'       => $section['title'],
				'description' => $section['description'],
				'categories'  => array( 'blueworx-sections' ),
				'keywords'    => array( 'section', $slug ),
				'postTypes'   => array( 'page' ),
				'content'     => blueworx_section_markup( $slug ),
			)
		);
	}
}
// After core registers its blocks, so a section can tell which ones exist.
add_action( 'init', 'blueworx_sections_register', 20 );
