<?php
/**
 * Blog and post pages: the list of posts, one post, and the archives.
 *
 * The templates (home.php, archive.php, search.php, single.php and the parts
 * under parts/) stay thin and call in here, so every piece of markup is built
 * by a pure function that tests/php/blog-test.php can check without a site.
 * Styled by the "Posts" section of assets/css/frame.css, from the named
 * styles alone.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The heading of a list page.
 *
 * The posts page's own title when the site has one; the archive's name on a
 * category, tag, date or author page, without WordPress's "Category:"
 * prefix; what was searched for on a search page; and "Blog" when the front
 * page is the list of posts and nothing names it.
 *
 * @param array<string,mixed> $context is_404, is_home, is_search, is_archive, posts_page_title, archive_title, search_query.
 * @return string Plain text.
 */
function blueworx_blog_list_title( $context ) {
	if ( ! empty( $context['is_404'] ) ) {
		return __( 'Page not found', 'blueworx-labs-wordpress' );
	}

	if ( ! empty( $context['is_search'] ) ) {
		return sprintf(
			/* translators: %s: what was searched for. */
			__( 'Search results for “%s”', 'blueworx-labs-wordpress' ),
			trim( (string) ( $context['search_query'] ?? '' ) )
		);
	}

	if ( ! empty( $context['is_archive'] ) ) {
		$title = trim( (string) ( $context['archive_title'] ?? '' ) );

		if ( '' !== $title ) {
			return $title;
		}
	}

	$posts_page = trim( (string) ( $context['posts_page_title'] ?? '' ) );

	return '' !== $posts_page ? $posts_page : __( 'Blog', 'blueworx-labs-wordpress' );
}

/**
 * Takes the "Category: " and "Tag: " prefixes off archive titles.
 *
 * The page's heading already sits on a page that looks like a category, and
 * the prefix reads as a label left in by mistake.
 *
 * @return string
 */
function blueworx_blog_archive_title_prefix() {
	return '';
}
add_filter( 'get_the_archive_title_prefix', 'blueworx_blog_archive_title_prefix' );

/**
 * How many minutes a text takes to read: its words over 200, rounded up.
 *
 * Pure. Nothing to read gives 0, so nothing is drawn; any text at all gives
 * at least 1.
 *
 * @param string $text Post content, with or without tags.
 * @return int
 */
function blueworx_blog_read_minutes( $text ) {
	$words = preg_split( '/\s+/u', trim( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) ), -1, PREG_SPLIT_NO_EMPTY );
	$count = is_array( $words ) ? count( $words ) : 0;

	return 0 === $count ? 0 : max( 1, (int) ceil( $count / 200 ) );
}

/**
 * A post's by-line: when, by whom, how long to read, and in which categories.
 *
 * Pure. Every part is drawn only when it has a value.
 *
 * @param array<string,mixed> $meta date_iso, date_text, author, author_url, read_minutes, categories (each a label and an href).
 * @return string
 */
function blueworx_blog_meta_html( $meta ) {
	$date_iso   = trim( (string) ( $meta['date_iso'] ?? '' ) );
	$date_text  = trim( (string) ( $meta['date_text'] ?? '' ) );
	$author     = trim( (string) ( $meta['author'] ?? '' ) );
	$author_url = trim( (string) ( $meta['author_url'] ?? '' ) );
	$minutes    = (int) ( $meta['read_minutes'] ?? 0 );
	$categories = is_array( $meta['categories'] ?? null ) ? $meta['categories'] : array();

	$parts = array();

	if ( '' !== $date_text ) {
		$parts[] = '<time class="blueworx-post__date" datetime="' . blueworx_frame_e( $date_iso ) . '">' . blueworx_frame_e( $date_text ) . '</time>';
	}

	if ( '' !== $author ) {
		$name    = '' !== $author_url
			? '<a href="' . blueworx_frame_e( $author_url ) . '">' . blueworx_frame_e( $author ) . '</a>'
			: blueworx_frame_e( $author );
		$parts[] = '<span class="blueworx-post__author">' . $name . '</span>';
	}

	if ( $minutes > 0 ) {
		$parts[] = '<span class="blueworx-post__read">' . blueworx_frame_e(
			sprintf(
				/* translators: %d: minutes to read. */
				_n( '%d min read', '%d min read', $minutes, 'blueworx-labs-wordpress' ),
				$minutes
			)
		) . '</span>';
	}

	$cats = '';

	foreach ( $categories as $category ) {
		$label = trim( (string) ( $category['label'] ?? '' ) );
		$href  = trim( (string) ( $category['href'] ?? '' ) );

		if ( '' === $label || '' === $href ) {
			continue;
		}

		$cats .= '<a class="blueworx-post__category" href="' . blueworx_frame_e( $href ) . '">' . blueworx_frame_e( $label ) . '</a>';
	}

	if ( '' !== $cats ) {
		$parts[] = '<span class="blueworx-post__categories">' . $cats . '</span>';
	}

	if ( array() === $parts ) {
		return '';
	}

	return '<p class="blueworx-post__meta">' . implode( '', $parts ) . '</p>';
}

/**
 * One post in a list. Pure.
 *
 * In order: the picture, the first category as a label, the title, the
 * excerpt, then the by-line. The image, when there is one, links to the post like the title does, so a
 * reader can tap either. Its alt text is empty on purpose: the title beside
 * it says what the post is, and a reader would otherwise hear it twice.
 *
 * @param array<string,mixed> $card title, href, excerpt, image (HTML, or ''), category (a label and an href, or empty), meta (HTML from blueworx_blog_meta_html()).
 * @return string
 */
function blueworx_blog_card_html( $card ) {
	$title   = trim( (string) ( $card['title'] ?? '' ) );
	$href    = trim( (string) ( $card['href'] ?? '' ) );
	$excerpt = trim( (string) ( $card['excerpt'] ?? '' ) );
	$image   = trim( (string) ( $card['image'] ?? '' ) );
	$meta    = (string) ( $card['meta'] ?? '' );
	$cat     = is_array( $card['category'] ?? null ) ? $card['category'] : array();
	$cat_lbl = trim( (string) ( $cat['label'] ?? '' ) );
	$cat_url = trim( (string) ( $cat['href'] ?? '' ) );

	if ( '' === $title ) {
		$title = __( '(Untitled)', 'blueworx-labs-wordpress' );
	}

	$out = '<article class="blueworx-card">';

	if ( '' !== $image ) {
		$out .= '<a class="blueworx-card__image" href="' . blueworx_frame_e( $href ) . '" tabindex="-1" aria-hidden="true">' . $image . '</a>';
	}

	$out .= '<div class="blueworx-card__body">';

	if ( '' !== $cat_lbl && '' !== $cat_url ) {
		$out .= '<a class="blueworx-card__category" href="' . blueworx_frame_e( $cat_url ) . '">' . blueworx_frame_e( $cat_lbl ) . '</a>';
	}

	$out .= '<h2 class="blueworx-card__title"><a href="' . blueworx_frame_e( $href ) . '">' . blueworx_frame_e( $title ) . '</a></h2>';

	if ( '' !== $excerpt ) {
		$out .= '<p class="blueworx-card__excerpt">' . blueworx_frame_e( $excerpt ) . '</p>';
	}

	return $out . $meta . '</div></article>';
}

/**
 * The head of a list page: its title and, when there is one, a description.
 *
 * @param string $title       Plain text title.
 * @param string $description Description, already safe HTML (term descriptions are).
 * @return string
 */
function blueworx_blog_list_head_html( $title, $description = '' ) {
	$out = '<header class="blueworx-page__head blueworx-list__head"><h1 class="blueworx-page__title">' . blueworx_frame_e( $title ) . '</h1>';

	if ( '' !== trim( (string) $description ) ) {
		$out .= '<div class="blueworx-list__description">' . $description . '</div>';
	}

	return $out . '</header>';
}

/**
 * A post's standfirst: the short summary written for it, shown under its title.
 *
 * Pure. Only a summary someone wrote counts; the caller passes '' when the
 * post has none, so nothing is drawn rather than the post's first words twice.
 *
 * @param string $excerpt Plain text summary, or ''.
 * @return string
 */
function blueworx_blog_standfirst_html( $excerpt ) {
	$excerpt = trim( (string) $excerpt );

	return '' === $excerpt ? '' : '<p class="blueworx-post__standfirst">' . blueworx_frame_e( $excerpt ) . '</p>';
}

/**
 * The current post's standfirst, built from WordPress: its hand-written
 * excerpt, or nothing.
 *
 * @return string
 */
function blueworx_blog_current_standfirst() {
	return blueworx_blog_standfirst_html( has_excerpt() ? wp_strip_all_tags( get_the_excerpt() ) : '' );
}

/**
 * Minutes to read the current post, as shown on its card.
 *
 * A site can count differently with the blueworx_blog_read_minutes filter,
 * which gets the theme's count and the post's content.
 *
 * @return int
 */
function blueworx_blog_current_read_minutes() {
	$content = get_the_content();

	return max( 0, (int) apply_filters( 'blueworx_blog_read_minutes', blueworx_blog_read_minutes( $content ), $content ) );
}

/**
 * What a list page says when it has nothing to list.
 *
 * @param bool $is_search Whether this was a search.
 * @param bool $is_404    Whether nothing lives at this address at all.
 * @return string
 */
function blueworx_blog_empty_html( $is_search, $is_404 = false ) {
	if ( $is_404 ) {
		$text = __( 'That page has moved or never existed.', 'blueworx-labs-wordpress' );
	} else {
		$text = $is_search
			? __( 'Nothing matched that search. Try a different word.', 'blueworx-labs-wordpress' )
			: __( 'No posts yet.', 'blueworx-labs-wordpress' );
	}

	return '<p class="blueworx-list__empty">' . blueworx_frame_e( $text ) . '</p>';
}

/**
 * The current post's by-line, built from WordPress.
 *
 * @return string
 */
function blueworx_blog_current_meta() {
	$categories = array();

	foreach ( (array) get_the_category() as $category ) {
		$categories[] = array(
			'label' => (string) $category->name,
			'href'  => (string) get_category_link( $category ),
		);
	}

	return blueworx_blog_meta_html(
		array(
			'date_iso'   => (string) get_the_date( DATE_W3C ),
			'date_text'  => (string) get_the_date(),
			'author'     => (string) get_the_author(),
			'author_url' => (string) get_author_posts_url( (int) get_the_author_meta( 'ID' ) ),
			'categories' => $categories,
		)
	);
}

/**
 * The current post as a card, built from WordPress.
 *
 * @return string
 */
function blueworx_blog_current_card() {
	$categories = (array) get_the_category();
	$first      = reset( $categories );

	return blueworx_blog_card_html(
		array(
			'title'    => get_the_title(),
			'href'     => get_permalink(),
			'excerpt'  => has_excerpt() ? get_the_excerpt() : wp_trim_words( wp_strip_all_tags( strip_shortcodes( get_the_content() ) ), 32 ),
			'image'    => has_post_thumbnail() ? get_the_post_thumbnail( null, 'large', array( 'alt' => '' ) ) : '',
			'category' => $first ? array(
				'label' => (string) $first->name,
				'href'  => (string) get_category_link( $first ),
			) : array(),
			'meta'     => blueworx_blog_meta_html(
				array(
					'date_iso'     => (string) get_the_date( DATE_W3C ),
					'date_text'    => (string) get_the_date(),
					'author'       => (string) get_the_author(),
					'read_minutes' => blueworx_blog_current_read_minutes(),
				)
			),
		)
	);
}

/**
 * The heading of the list page being viewed, built from WordPress.
 *
 * @return string
 */
function blueworx_blog_current_list_title() {
	$posts_page = (int) get_option( 'page_for_posts', 0 );

	return blueworx_blog_list_title(
		array(
			'is_404'           => is_404(),
			'is_home'          => is_home(),
			'is_search'        => is_search(),
			'is_archive'       => is_archive(),
			'posts_page_title' => is_home() && $posts_page > 0 ? get_the_title( $posts_page ) : '',
			'archive_title'    => is_archive() ? wp_strip_all_tags( get_the_archive_title() ) : '',
			'search_query'     => get_search_query(),
		)
	);
}

/**
 * Prints the pagination under a list, in the theme's classes.
 *
 * @return void
 */
function blueworx_blog_pagination() {
	the_posts_pagination(
		array(
			'mid_size'           => 1,
			'prev_text'          => __( 'Newer', 'blueworx-labs-wordpress' ),
			'next_text'          => __( 'Older', 'blueworx-labs-wordpress' ),
			'class'              => 'blueworx-pagination',
			'screen_reader_text' => __( 'Posts', 'blueworx-labs-wordpress' ),
		)
	);
}

/**
 * Loads the reading progress bar on a single post.
 *
 * Only on posts, and only while the frame is drawn, so no other page carries
 * the script. The bar is added by the script itself and hidden from assistive
 * technology (aria-hidden): it repeats what the scroll position already tells
 * a reader, so announcing it would only be noise.
 *
 * @return void
 */
function blueworx_blog_enqueue_progress() {
	if ( ! is_singular( 'post' ) || ! blueworx_frame_enabled() ) {
		return;
	}

	wp_enqueue_script(
		'blueworx-reading-progress',
		BLUEWORX_LABS_URL . 'assets/js/reading-progress.js',
		array(),
		blueworx_get_admin_asset_version( 'assets/js/reading-progress.js' ),
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);
}
add_action( 'wp_enqueue_scripts', 'blueworx_blog_enqueue_progress', 20 );
