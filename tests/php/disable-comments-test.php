<?php
/**
 * Comments stay off site-wide, except on SureDash's community content.
 *
 * Run with: php tests/php/disable-comments-test.php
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
$GLOBALS['hooks'] = array();
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['hooks'][ $hook ] = $args;
}
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['hooks'][ $hook ] = $args;
}
$GLOBALS['post_types'] = array(
	1 => 'post',
	2 => 'page',
	3 => 'portal',
	4 => 'community-post',
	5 => 'community-content',
);
function get_post( $id ) {
	return (object) array(
		'comment_status' => 'open',
		'ping_status'    => 'closed',
	);
}
function get_post_type( $post = null ) {
	return isset( $GLOBALS['post_types'][ $post ] ) ? $GLOBALS['post_types'][ $post ] : false;
}
$GLOBALS['supports'] = array();
/**
 * A REST request stand-in.
 */
class WP_REST_Request {
	public function __construct( $method, $route, $params = array() ) {
		$this->method = $method;
		$this->route  = $route;
		$this->params = $params;
	}
	public function get_route() {
		return $this->route;
	}
	public function get_method() {
		return $this->method;
	}
	public function get_param( $key ) {
		return isset( $this->params[ $key ] ) ? $this->params[ $key ] : null;
	}
}
function get_comment( $id ) {
	if ( 9 === $id ) {
		return (object) array(
			'comment_post_ID' => 1,
			'comment_type'    => 'note',
		);
	}
	return (object) array(
		'comment_post_ID' => 1 === $id ? 1 : 3,
		'comment_type'    => 'comment',
	);
}
function get_post_types() {
	return array( 'post', 'page', 'portal', 'community-post', 'community-content', 'product' );
}
function post_type_supports( $post_type, $feature ) {
	return ! in_array( $post_type . ':' . $feature, $GLOBALS['supports'], true );
}
function remove_post_type_support( $post_type, $feature ) {
	$GLOBALS['supports'][] = $post_type . ':' . $feature;
}

require __DIR__ . '/../../includes/disable-comments.php';

echo "Is the comment open?\n";
check( 'a blog post: no, even when its own setting says yes', blueworx_disable_comments_status( true, 1 ), false );
check( 'a page: no', blueworx_disable_comments_status( true, 2 ), false );
check( 'a SureDash space: its own setting decides (on)', blueworx_disable_comments_status( true, 3 ), true );
check( 'a SureDash space: its own setting decides (off)', blueworx_disable_comments_status( false, 3 ), false );
check( 'a SureDash feed post: its own setting decides', blueworx_disable_comments_status( true, 4 ), true );
check( 'SureDash lesson content: its own setting decides', blueworx_disable_comments_status( true, 5 ), true );
check( 'no post at all: no', blueworx_disable_comments_status( true, 0 ), false );
check( 'the post id is asked for', $GLOBALS['hooks']['comments_open'], 2 );

echo "\nExisting comments\n";
$some = array( 'a', 'b' );
check( 'hidden on a blog post', blueworx_disable_comments_hide_existing( $some, 1 ), array() );
check( 'shown on a SureDash space', blueworx_disable_comments_hide_existing( $some, 3 ), $some );
check( 'the post id is asked for', $GLOBALS['hooks']['comments_array'], 2 );

echo "\nOther plugins can add their own\n";
$GLOBALS['filters']['blueworx_comments_allowed_post_types'] = static function ( $types ) {
	return array_merge( $types, array( 'page' ) );
};
check( 'a page opens once a plugin names it', blueworx_disable_comments_status( true, 2 ), true );
unset( $GLOBALS['filters']['blueworx_comments_allowed_post_types'] );

echo "\nPost type support\n";
blueworx_disable_comments_post_types_support();
check( 'removed from ordinary types only, never from SureDash or the shop', $GLOBALS['supports'], array( 'post:comments', 'post:trackbacks', 'page:comments', 'page:trackbacks' ) );

echo "\nNew posts start with comments closed\n";
check( 'a new post: closed', blueworx_disable_comments_default_status( 'open', 'post' ), 'closed' );
check( 'a new page: closed', blueworx_disable_comments_default_status( 'open', 'page' ), 'closed' );
check( 'a new SureDash space keeps its default', blueworx_disable_comments_default_status( 'open', 'portal' ), 'open' );
check( 'a new product keeps its default, so its reviews are not closed before it is saved', blueworx_disable_comments_default_status( 'open', 'product' ), 'open' );
check( 'the default is set on the filter WordPress asks, with the post type and the kind of comment', $GLOBALS['hooks']['get_default_comment_status'], 2 );
check( 'and not on a name WordPress never uses', isset( $GLOBALS['hooks']['default_comment_status'] ), false );
$saved = blueworx_disable_comments_close_on_save(
	array(
		'post_type'      => 'post',
		'comment_status' => 'open',
		'ping_status'    => 'open',
	)
);
check( 'a post saved as open is closed', array( $saved['comment_status'], $saved['ping_status'] ), array( 'closed', 'closed' ) );
$existing = blueworx_disable_comments_close_on_save(
	array(
		'post_type'      => 'post',
		'comment_status' => 'open',
		'ping_status'    => 'open',
	),
	array( 'ID' => 44 )
);
check( 'a deliberate change to an existing post stands', array( $existing['comment_status'], $existing['ping_status'] ), array( 'open', 'open' ) );
$_REQUEST['action'] = 'inline-save';
$quick              = blueworx_disable_comments_close_on_save(
	array(
		'post_type'      => 'post',
		'comment_status' => 'closed',
		'ping_status'    => 'closed',
	),
	array( 'ID' => 44 )
);
check( 'Quick Edit gives a post back the setting it had', array( $quick['comment_status'], $quick['ping_status'] ), array( 'open', 'closed' ) );
$quick_product = blueworx_disable_comments_close_on_save(
	array(
		'post_type'      => 'product',
		'comment_status' => 'closed',
		'ping_status'    => 'closed',
	),
	array( 'ID' => 45 )
);
check( 'but a product keeps the review setting chosen in Quick Edit, where its checkbox is shown', array( $quick_product['comment_status'], $quick_product['ping_status'] ), array( 'closed', 'closed' ) );
// A shop with reviews switched off storewide: the product has no review field in Quick Edit.
$GLOBALS['supports'][] = 'product:comments';
$GLOBALS['supports'][] = 'product:trackbacks';
$quick_price           = blueworx_disable_comments_close_on_save(
	array(
		'post_type'      => 'product',
		'comment_status' => 'closed',
		'ping_status'    => 'closed',
	),
	array( 'ID' => 45 )
);
check( 'a product whose review field is hidden gets its own setting back, so a change of price keeps its reviews', array( $quick_price['comment_status'], $quick_price['ping_status'] ), array( 'open', 'closed' ) );
array_splice( $GLOBALS['supports'], -2 );
$quick_space = blueworx_disable_comments_close_on_save(
	array(
		'post_type'      => 'portal',
		'comment_status' => 'closed',
		'ping_status'    => 'closed',
	),
	array( 'ID' => 46 )
);
check( 'Quick Edit on a SureDash space saves what was chosen there', array( $quick_space['comment_status'], $quick_space['ping_status'] ), array( 'closed', 'closed' ) );
$GLOBALS['filters']['blueworx_comments_allowed_post_types'] = static function ( $types ) {
	return array_merge( $types, array( 'event' ) );
};
$quick_event = blueworx_disable_comments_close_on_save(
	array(
		'post_type'      => 'event',
		'comment_status' => 'closed',
		'ping_status'    => 'closed',
	),
	array( 'ID' => 47 )
);
check( 'and so does a post type a plugin named as left alone', array( $quick_event['comment_status'], $quick_event['ping_status'] ), array( 'closed', 'closed' ) );
unset( $GLOBALS['filters']['blueworx_comments_allowed_post_types'] );
unset( $_REQUEST['action'] );
$_REQUEST['action'] = 'editpost';
$plain_save         = blueworx_disable_comments_close_on_save(
	array(
		'post_type'      => 'page',
		'comment_status' => 'open',
		'ping_status'    => 'open',
	),
	array( 'ID' => 48 )
);
check( 'saving a page in the editor does not rewrite its setting', array( $plain_save['comment_status'], $plain_save['ping_status'] ), array( 'open', 'open' ) );
unset( $_REQUEST['action'] );
$kept = blueworx_disable_comments_close_on_save(
	array(
		'post_type'      => 'community-post',
		'comment_status' => 'open',
		'ping_status'    => 'closed',
	)
);
check( 'a SureDash post keeps its own setting', array( $kept['comment_status'], $kept['ping_status'] ), array( 'open', 'closed' ) );
$product = blueworx_disable_comments_close_on_save(
	array(
		'post_type'      => 'product',
		'comment_status' => 'open',
		'ping_status'    => 'closed',
	)
);
check( 'a shop product keeps its own review setting', array( $product['comment_status'], $product['ping_status'] ), array( 'open', 'closed' ) );

echo "\nThe comment methods are gone from XML-RPC\n";
$methods = blueworx_disable_comments_xmlrpc(
	array(
		'wp.newComment'    => 'a',
		'pingback.ping'    => 'b',
		'wp.getUsersBlogs' => 'c',
	)
);
check( 'only the unrelated method is left', array_keys( $methods ), array( 'wp.getUsersBlogs' ) );

echo "\nThe REST list is narrowed to what is left alone\n";
$query = blueworx_disable_comments_rest_query( array( 'post' => array( 1 ) ) );
check( 'only the left-alone post types are listed', $query['post_type'], array( 'portal', 'community-post', 'community-content' ) );

echo '
The REST API, whatever the letter case of the address
';
foreach ( array( '/wp/v2/comments/1', '/wp/v2/Comments/1', '/wp/v2/COMMENTS/1' ) as $route ) {
	$answer = blueworx_disable_comments_rest_guard( null, null, new WP_REST_Request( 'GET', $route ) );
	check( "a comment on a post is not found: $route", is_wp_error( $answer ) ? $answer->get_error_code() : null, 'rest_comment_invalid_id' );
}
check( 'a comment on a SureDash space is left to SureDash', blueworx_disable_comments_rest_guard( null, null, new WP_REST_Request( 'GET', '/wp/v2/comments/2' ) ), null );
$posted = blueworx_disable_comments_rest_guard( null, null, new WP_REST_Request( 'POST', '/wp/v2/Comments', array( 'post' => 1 ) ) );
check( 'posting on a post is refused, even in capitals', is_wp_error( $posted ) ? $posted->get_error_code() : null, 'rest_comment_closed' );
echo "
The block editor's private notes keep working
";
check(
	'a note can be written on a post',
	blueworx_disable_comments_rest_guard(
		null,
		null,
		new WP_REST_Request(
			'POST',
			'/wp/v2/comments',
			array(
				'post' => 1,
				'type' => 'note',
			)
		)
	),
	null
);
check(
	'a reaction to a note too',
	blueworx_disable_comments_rest_guard(
		null,
		null,
		new WP_REST_Request(
			'POST',
			'/wp/v2/comments',
			array(
				'post' => 1,
				'type' => 'reaction',
			)
		)
	),
	null
);
check(
	'the notes on a post can be listed',
	blueworx_disable_comments_rest_guard(
		null,
		null,
		new WP_REST_Request(
			'GET',
			'/wp/v2/comments',
			array(
				'post' => 1,
				'type' => 'note',
			)
		)
	),
	null
);
check( 'one note can be read, changed or removed', blueworx_disable_comments_rest_guard( null, null, new WP_REST_Request( 'GET', '/wp/v2/comments/9' ) ), null );
check(
	'a list of notes is not narrowed to the left-alone post types',
	blueworx_disable_comments_rest_query(
		array(
			'type' => 'note',
			'post' => array( 1 ),
		)
	),
	array(
		'type' => 'note',
		'post' => array( 1 ),
	)
);
check( 'a list of notes and reactions is not either', blueworx_disable_comments_rest_query( array( 'type' => array( 'note', 'reaction' ) ) ), array( 'type' => array( 'note', 'reaction' ) ) );
$mixed = blueworx_disable_comments_rest_query( array( 'type' => array( 'note', 'comment' ) ) );
check( 'a list that also asks for comments is', $mixed['post_type'], array( 'portal', 'community-post', 'community-content' ) );
$wrong_type = blueworx_disable_comments_rest_guard(
	null,
	null,
	new WP_REST_Request(
		'POST',
		'/wp/v2/comments',
		array(
			'post' => 1,
			'type' => 'comment',
		)
	)
);
check( 'but a comment of type comment is still refused', is_wp_error( $wrong_type ) ? $wrong_type->get_error_code() : null, 'rest_comment_closed' );
check( 'other routes are left alone', blueworx_disable_comments_rest_guard( null, null, new WP_REST_Request( 'GET', '/wp/v2/posts/1' ) ), null );

finish();
