<?php
/**
 * The top of every public page: the document's head, then the site header.
 *
 * The header is built in Spectra Blocks Pro's header builder. This file opens
 * the document, adds the skip link with Site styles on, and prints the site's
 * default Spectra header through its shortcode (see includes/spectra-headers.php).
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<?php if ( blueworx_frame_enabled() ) : ?>
<a class="blueworx-skip" href="#content"><?php esc_html_e( 'Skip to content', 'blueworx-labs-wordpress' ); ?></a>
<?php endif; ?>
<?php blueworx_spectra_header(); ?>
<main id="content" class="blueworx-main">
