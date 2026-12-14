<?php
/**
 * Starting section: FAQs.
 *
 * Standard blocks only (a Details block for each question), styled with the
 * theme's named colours, fonts and sizes.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$blueworx_questions = array(
	_x( 'First question your visitors ask?', 'Starting section text', 'blueworx-labs-wordpress' ),
	_x( 'Second question your visitors ask?', 'Starting section text', 'blueworx-labs-wordpress' ),
	_x( 'Third question your visitors ask?', 'Starting section text', 'blueworx-labs-wordpress' ),
	_x( 'Fourth question your visitors ask?', 'Starting section text', 'blueworx-labs-wordpress' ),
);
?>
<!-- wp:group {"align":"full","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull"><!-- wp:heading {"fontSize":"h2","fontFamily":"heading"} -->
<h2 class="wp-block-heading has-heading-font-family has-h2-font-size"><?php echo esc_html_x( 'Questions and answers', 'Starting section text', 'blueworx-labs-wordpress' ); ?></h2>
<!-- /wp:heading -->
<?php foreach ( $blueworx_questions as $blueworx_question ) : ?>

<!-- wp:details -->
<details class="wp-block-details"><summary><?php echo esc_html( $blueworx_question ); ?></summary><!-- wp:paragraph -->
<p><?php echo esc_html_x( 'Answer in a few plain sentences. Say the thing the visitor needs to know first.', 'Starting section text', 'blueworx-labs-wordpress' ); ?></p>
<!-- /wp:paragraph --></details>
<!-- /wp:details -->
<?php endforeach; ?></div>
<!-- /wp:group -->
