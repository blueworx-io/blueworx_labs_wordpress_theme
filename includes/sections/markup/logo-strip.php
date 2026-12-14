<?php
/**
 * Starting section: logo strip.
 *
 * Standard blocks only. The five Image blocks hold a grey placeholder, ready to
 * be swapped for each company's logo: set the alt text to the company's name
 * when the image is chosen.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$blueworx_logo = esc_url( BLUEWORX_LABS_URL . 'assets/img/logo-placeholder.svg' );
$blueworx_alt  = esc_attr_x( 'Company logo', 'Starting section text', 'blueworx-labs-wordpress' );
?>
<!-- wp:group {"align":"full","backgroundColor":"surface","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull has-surface-background-color has-background"><!-- wp:paragraph {"align":"center","textColor":"muted","fontSize":"small","fontFamily":"label"} -->
<p class="has-text-align-center has-muted-color has-text-color has-label-font-family has-small-font-size"><?php echo esc_html_x( 'Trusted by', 'Starting section text', 'blueworx-labs-wordpress' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:group {"layout":{"type":"flex","flexWrap":"wrap","justifyContent":"center"}} -->
<div class="wp-block-group">
<?php for ( $blueworx_i = 0; $blueworx_i < 5; $blueworx_i++ ) : ?>
<!-- wp:image {"sizeSlug":"full","linkDestination":"none"} -->
<figure class="wp-block-image size-full"><img src="<?php echo $blueworx_logo; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?>" alt="<?php echo $blueworx_alt; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?>"/></figure>
<!-- /wp:image -->
<?php endfor; ?>
</div>
<!-- /wp:group --></div>
<!-- /wp:group -->
