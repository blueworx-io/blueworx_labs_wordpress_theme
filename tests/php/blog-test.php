<?php
/**
 * Blog and post pages: every piece of markup, built pure.
 *
 * Run with: php tests/php/blog-test.php
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter

require __DIR__ . '/stubs.php';

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {}
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {}

function wp_strip_all_tags( $text ) {
	return strip_tags( (string) $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Stands in for the core function.
}

function _n( $single, $plural, $number, $domain = '' ) {
	return 1 === $number ? $single : $plural;
}

require __DIR__ . '/../../includes/frame.php';
require __DIR__ . '/../../includes/blog.php';

/**
 * A yes-or-no check.
 *
 * @param string $label What is being checked.
 * @param bool   $cond  Whether it held.
 * @return void
 */
function ok( $label, $cond ) {
	check( $label, (bool) $cond, true );
}

// The heading of a list page.
check(
	'the posts page is named after its page',
	'News',
	blueworx_blog_list_title(
		array(
			'is_home'          => true,
			'posts_page_title' => 'News',
		)
	)
);
check(
	'a missing page says so, whatever else is true',
	'Page not found',
	blueworx_blog_list_title(
		array(
			'is_404'           => true,
			'is_home'          => true,
			'posts_page_title' => 'News',
		)
	)
);
ok( 'and the empty text says so too', false !== strpos( blueworx_blog_empty_html( false, true ), 'never existed' ) );
check( 'a front page of posts is called Blog', 'Blog', blueworx_blog_list_title( array( 'is_home' => true ) ) );
check(
	'an archive is named after itself',
	'Fixtures',
	blueworx_blog_list_title(
		array(
			'is_archive'    => true,
			'archive_title' => 'Fixtures',
		)
	)
);
check(
	'an archive with no name falls back to Blog',
	'Blog',
	blueworx_blog_list_title(
		array(
			'is_archive'    => true,
			'archive_title' => '',
		)
	)
);
check(
	'a search says what was searched for',
	'Search results for “rackets”',
	blueworx_blog_list_title(
		array(
			'is_search'    => true,
			'search_query' => ' rackets ',
		)
	)
);
check( 'the archive prefix is dropped', '', blueworx_blog_archive_title_prefix() );

// The by-line.
$meta = blueworx_blog_meta_html(
	array(
		'date_iso'   => '2026-11-08T10:00:00+00:00',
		'date_text'  => '8 November 2026',
		'author'     => 'Pat & Co',
		'author_url' => 'http://x/author/pat/',
		'categories' => array(
			array(
				'label' => 'News',
				'href'  => 'http://x/category/news/',
			),
			array(
				'label' => '',
				'href'  => 'http://x/category/empty/',
			),
		),
	)
);
ok( 'the date is a time element', false !== strpos( $meta, '<time class="blueworx-post__date" datetime="2026-11-08T10:00:00+00:00">8 November 2026</time>' ) );
ok( 'the author links to their posts, escaped', false !== strpos( $meta, '<span class="blueworx-post__author"><a href="http://x/author/pat/">Pat &amp; Co</a></span>' ) );
ok( 'categories are links', false !== strpos( $meta, '<span class="blueworx-post__categories"><a class="blueworx-post__category" href="http://x/category/news/">News</a></span>' ) );
ok( 'a category with no label is skipped', false === strpos( $meta, 'empty' ) );
ok( 'an author with no address is plain text', false !== strpos( blueworx_blog_meta_html( array( 'author' => 'Pat' ) ), '<span class="blueworx-post__author">Pat</span>' ) );
check( 'nothing to say means no by-line', '', blueworx_blog_meta_html( array() ) );

// Read time.
check( 'no text, no read time', 0, blueworx_blog_read_minutes( '' ) );
check( 'tags alone, no read time', 0, blueworx_blog_read_minutes( '<p> </p>' ) );
check( 'a few words is one minute', 1, blueworx_blog_read_minutes( '<p>Just a few words.</p>' ) );
check( '200 words is one minute', 1, blueworx_blog_read_minutes( str_repeat( 'word ', 200 ) ) );
check( '201 words is two minutes', 2, blueworx_blog_read_minutes( str_repeat( 'word ', 201 ) ) );
check( '800 words is four minutes', 4, blueworx_blog_read_minutes( '<p>' . str_repeat( 'word ', 800 ) . '</p>' ) );
ok( 'one minute reads "1 min read"', false !== strpos( blueworx_blog_meta_html( array( 'read_minutes' => 1 ) ), '<span class="blueworx-post__read">1 min read</span>' ) );
ok( 'four minutes reads "4 min read"', false !== strpos( blueworx_blog_meta_html( array( 'read_minutes' => 4 ) ), '>4 min read<' ) );
check( 'zero minutes draws nothing', '', blueworx_blog_meta_html( array( 'read_minutes' => 0 ) ) );

// A card.
$card = blueworx_blog_card_html(
	array(
		'title'    => 'Strings & grips',
		'href'     => 'http://x/strings/',
		'excerpt'  => 'All about <them>',
		'image'    => '<img src="http://x/a.jpg">',
		'meta'     => '<p class="blueworx-post__meta">META</p>',
		'category' => array(
			'label' => 'Tips & tricks',
			'href'  => 'http://x/category/tips/',
		),
	)
);
ok( 'the image links to the post and is skipped by readers', false !== strpos( $card, '<a class="blueworx-card__image" href="http://x/strings/" tabindex="-1" aria-hidden="true"><img src="http://x/a.jpg"></a>' ) );
ok( 'the category label comes first, then the title', false !== strpos( $card, '<div class="blueworx-card__body"><a class="blueworx-card__category" href="http://x/category/tips/">Tips &amp; tricks</a><h2 class="blueworx-card__title"><a href="http://x/strings/">Strings &amp; grips</a></h2>' ) );
ok( 'the by-line comes last, after the excerpt', false !== strpos( $card, '</p><p class="blueworx-post__meta">META</p></div></article>' ) );
ok( 'the excerpt is escaped', false !== strpos( $card, '<p class="blueworx-card__excerpt">All about &lt;them&gt;</p>' ) );
$bare = blueworx_blog_card_html( array( 'href' => 'http://x/' ) );
ok( 'no image means no image link', false === strpos( $bare, 'blueworx-card__image' ) );
ok( 'no category means no label', false === strpos( $bare, 'blueworx-card__category' ) );
ok( 'a category with no address is not drawn', false === strpos( blueworx_blog_card_html( array( 'category' => array( 'label' => 'News' ) ) ), 'blueworx-card__category' ) );
ok( 'no excerpt means no excerpt', false === strpos( $bare, 'blueworx-card__excerpt' ) );
ok( 'an untitled post is still a link', false !== strpos( $bare, '>(Untitled)</a>' ) );

// The standfirst under a post's title.
check( 'a written summary is shown, escaped', '<p class="blueworx-post__standfirst">Sand &amp; &lt;sea&gt;</p>', blueworx_blog_standfirst_html( 'Sand & <sea>' ) );
check( 'no summary, no standfirst', '', blueworx_blog_standfirst_html( '' ) );
check( 'a blank summary draws nothing', '', blueworx_blog_standfirst_html( "  \n " ) );

// The list head and the empty state.
check( 'a list head with no description', '<header class="blueworx-page__head blueworx-list__head"><h1 class="blueworx-page__title">Blog</h1></header>', blueworx_blog_list_head_html( 'Blog' ) );
ok( 'a description is passed through as HTML', false !== strpos( blueworx_blog_list_head_html( 'News', '<p>All the news.</p>' ), '<div class="blueworx-list__description"><p>All the news.</p></div>' ) );
ok( 'an empty search says so', false !== strpos( blueworx_blog_empty_html( true ), 'Nothing matched that search' ) );
ok( 'an empty list says so', false !== strpos( blueworx_blog_empty_html( false ), 'No posts yet.' ) );

finish();
