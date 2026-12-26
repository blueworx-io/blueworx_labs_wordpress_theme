/**
 * Reading progress bar for a single post.
 *
 * A thin bar fixed at the top of the page that fills as the reader scrolls
 * through the post's content. Hidden from assistive technology: it repeats
 * what the scroll position already tells a reader. The bar's movement is
 * animated in CSS only when the reader has not asked for reduced motion.
 */
( function () {
	'use strict';

	var content = document.querySelector( '.blueworx-post .entry-content' );

	if ( ! content ) {
		return;
	}

	var bar = document.createElement( 'div' );
	bar.className = 'blueworx-progress';
	bar.setAttribute( 'aria-hidden', 'true' );
	document.body.appendChild( bar );

	var queued = false;

	function update() {
		queued = false;

		var rect = content.getBoundingClientRect();
		var top = rect.top + window.pageYOffset;
		var distance = rect.height - window.innerHeight;
		var done = window.pageYOffset - top;
		var ratio = distance > 0 ? done / distance : ( done > 0 ? 1 : 0 );

		bar.style.transform = 'scaleX(' + Math.min( 1, Math.max( 0, ratio ) ) + ')';
	}

	function queue() {
		if ( ! queued ) {
			queued = true;
			window.requestAnimationFrame( update );
		}
	}

	window.addEventListener( 'scroll', queue, { passive: true } );
	window.addEventListener( 'resize', queue );
	update();
}() );
