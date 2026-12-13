<?php
/**
 * Starting section: hero.
 *
 * Standard blocks only, styled with the theme's named colours, fonts and sizes.
 * The heading is an H2 under the page's own title, or the page's H1 for the
 * front page's "home" form (the section's level, set in includes/sections.php).
 * The saved markup has to match what each block writes, or the editor shows
 * "unexpected or invalid content": tests/sections.spec.js opens every section.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$blueworx_level = 1 === (int) ( $blueworx_section['level'] ?? 2 ) ? 1 : 2;
?>
<!-- wp:group {"align":"full","backgroundColor":"surface","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull has-surface-background-color has-background"><!-- wp:paragraph {"textColor":"muted","fontSize":"small","fontFamily":"label"} -->
<p class="has-muted-color has-text-color has-label-font-family has-small-font-size"><?php echo esc_html_x( 'A short label for the page', 'Starting section text', 'blueworx-labs-wordpress' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:heading {<?php echo 1 === $blueworx_level ? '"level":1,' : ''; ?>"fontSize":"h1","fontFamily":"heading"} -->
<h<?php echo (int) $blueworx_level; ?> class="wp-block-heading has-heading-font-family has-h1-font-size"><?php echo esc_html_x( 'One clear promise for your visitor', 'Starting section text', 'blueworx-labs-wordpress' ); ?></h<?php echo (int) $blueworx_level; ?>>
<!-- /wp:heading -->

<!-- wp:paragraph {"textColor":"muted","fontSize":"lead"} -->
<p class="has-muted-color has-text-color has-lead-font-size"><?php echo esc_html_x( 'Say in a sentence or two who this is for and what they get. Keep it plain and specific.', 'Starting section text', 'blueworx-labs-wordpress' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:buttons -->
<div class="wp-block-buttons"><!-- wp:button -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button"><?php echo esc_html_x( 'Main action', 'Starting section text', 'blueworx-labs-wordpress' ); ?></a></div>
<!-- /wp:button -->

<!-- wp:button {"className":"is-style-outline"} -->
<div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button"><?php echo esc_html_x( 'Second action', 'Starting section text', 'blueworx-labs-wordpress' ); ?></a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:group -->
