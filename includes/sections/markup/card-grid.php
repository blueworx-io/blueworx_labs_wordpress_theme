<?php
/**
 * Starting section: card grid.
 *
 * Standard blocks only, styled with the theme's named colours, fonts and sizes.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$blueworx_cards = array(
	array( _x( 'First point', 'Starting section text', 'blueworx-labs-wordpress' ), _x( 'One or two sentences about this point. Keep every card about the same length.', 'Starting section text', 'blueworx-labs-wordpress' ) ),
	array( _x( 'Second point', 'Starting section text', 'blueworx-labs-wordpress' ), _x( 'One or two sentences about this point. Keep every card about the same length.', 'Starting section text', 'blueworx-labs-wordpress' ) ),
	array( _x( 'Third point', 'Starting section text', 'blueworx-labs-wordpress' ), _x( 'One or two sentences about this point. Keep every card about the same length.', 'Starting section text', 'blueworx-labs-wordpress' ) ),
);
?>
<!-- wp:group {"align":"full","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull"><!-- wp:heading {"fontSize":"h2","fontFamily":"heading"} -->
<h2 class="wp-block-heading has-heading-font-family has-h2-font-size"><?php echo esc_html_x( 'What you get', 'Starting section text', 'blueworx-labs-wordpress' ); ?></h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"textColor":"muted","fontSize":"lead"} -->
<p class="has-muted-color has-text-color has-lead-font-size"><?php echo esc_html_x( 'A line that introduces the cards below.', 'Starting section text', 'blueworx-labs-wordpress' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:columns -->
<div class="wp-block-columns">
<?php foreach ( $blueworx_cards as $blueworx_card ) : ?>
<!-- wp:column -->
<div class="wp-block-column"><!-- wp:group {"backgroundColor":"surface","layout":{"type":"constrained"}} -->
<div class="wp-block-group has-surface-background-color has-background"><!-- wp:heading {"level":3,"fontSize":"h3","fontFamily":"heading"} -->
<h3 class="wp-block-heading has-heading-font-family has-h3-font-size"><?php echo esc_html( $blueworx_card[0] ); ?></h3>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p><?php echo esc_html( $blueworx_card[1] ); ?></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group --></div>
<!-- /wp:column -->
<?php endforeach; ?>
</div>
<!-- /wp:columns --></div>
<!-- /wp:group -->
