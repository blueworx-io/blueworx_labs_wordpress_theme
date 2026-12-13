<?php
/**
 * Starting sections.
 *
 * Five tested pieces a page is built from: hero, card grid, FAQs, call to
 * action and logo strip. Each is a block pattern, so it shows in the block
 * editor's pattern list under "BlueWorx sections", and Claude can list and
 * insert them (includes/mcp/sections.php).
 *
 * Built in the foundation's order: standard blocks first, Spectra blocks only
 * where a standard block cannot do the job, Spectra Pro after that, and CSS
 * last. All five are standard blocks, so a section opens the same whether or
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
 * The starting sections, in the order they are offered.
 *
 * @return array[] Keyed by slug: title, description and the markup file's name.
 */
function blueworx_sections() {
	return array(
		'hero'           => array(
			'title'       => __( 'Hero', 'blueworx-labs-wordpress' ),
			'description' => __( 'The top of a page: a small label, the main heading, a short promise and two buttons. Use it once, first on the page, because it carries the page\'s one main heading.', 'blueworx-labs-wordpress' ),
		),
		'card-grid'      => array(
			'title'       => __( 'Card grid', 'blueworx-labs-wordpress' ),
			'description' => __( 'A heading and a line of introduction over three cards, each with a small heading and a few words.', 'blueworx-labs-wordpress' ),
		),
		'faqs'           => array(
			'title'       => __( 'FAQs', 'blueworx-labs-wordpress' ),
			'description' => __( 'A heading over four questions that open to show their answers.', 'blueworx-labs-wordpress' ),
		),
		'call-to-action' => array(
			'title'       => __( 'Call to action', 'blueworx-labs-wordpress' ),
			'description' => __( 'A dark band with a heading, one sentence and a button, to end a page on the next step.', 'blueworx-labs-wordpress' ),
		),
		'logo-strip'     => array(
			'title'       => __( 'Logo strip', 'blueworx-labs-wordpress' ),
			'description' => __( 'A "Trusted by" line over a row of five grey placeholder logos, to swap for client or partner logos (set each one\'s alt text to the company\'s name).', 'blueworx-labs-wordpress' ),
		),
	);
}

/**
 * One section's block markup.
 *
 * @param string $slug Section slug, e.g. "hero".
 * @return string The markup, or an empty string for a slug that is not a section.
 */
function blueworx_section_markup( $slug ) {
	$slug = (string) $slug;

	if ( ! isset( blueworx_sections()[ $slug ] ) ) {
		return '';
	}

	ob_start();
	include BLUEWORX_LABS_PATH . 'includes/sections/markup/' . $slug . '.php';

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

	register_block_pattern_category(
		'blueworx-sections',
		array(
			'label'       => __( 'BlueWorx sections', 'blueworx-labs-wordpress' ),
			'description' => __( 'Starting sections for a page, in the site\'s own colours, fonts and sizes.', 'blueworx-labs-wordpress' ),
		)
	);

	foreach ( blueworx_sections() as $slug => $section ) {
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
add_action( 'init', 'blueworx_sections_register' );
