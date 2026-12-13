<?php
/**
 * The top of every public page: the document's head, then the site header.
 *
 * The header is built in Spectra Blocks Pro's header builder, which prints it on
 * wp_body_open. The skip link goes out first on that same hook, with Site styles
 * on (see includes/frame.php). This file only opens the document.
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
<?php blueworx_frame_arm_skip_link(); ?>
<?php wp_body_open(); ?>
<main id="content" class="blueworx-main">
