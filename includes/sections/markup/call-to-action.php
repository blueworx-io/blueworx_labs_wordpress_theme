<?php
/**
 * Starting section: call to action.
 *
 * Standard blocks only. The dark band is the theme's "Text" colour, which the
 * theme's own styles turn into light-on-dark text.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!-- wp:group {"align":"full","backgroundColor":"ink","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull has-ink-background-color has-background"><!-- wp:heading {"textAlign":"center","fontSize":"h2","fontFamily":"heading"} -->
<h2 class="wp-block-heading has-text-align-center has-heading-font-family has-h2-font-size"><?php echo esc_html_x( 'Ready to take the next step?', 'Starting section text', 'blueworx-labs-wordpress' ); ?></h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"align":"center","fontSize":"lead"} -->
<p class="has-text-align-center has-lead-font-size"><?php echo esc_html_x( 'One sentence that says what happens when they click.', 'Starting section text', 'blueworx-labs-wordpress' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:buttons {"layout":{"type":"flex","justifyContent":"center"}} -->
<div class="wp-block-buttons"><!-- wp:button -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button"><?php echo esc_html_x( 'Main action', 'Starting section text', 'blueworx-labs-wordpress' ); ?></a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:group -->
