/**
 * Brings the active tab of the sub header into view.
 *
 * The tab strip scrolls sideways on a narrow screen and hides its scrollbar, so
 * a screen far along the list would open with its own tab off the edge. Scrolls
 * the strip itself, never the page.
 */
(function () {
  'use strict';

  var strip = document.querySelector('.bw-subhead__tabs');
  var active = strip ? strip.querySelector('.bw-tab.is-active') : null;

  if (!strip || !active || strip.scrollWidth <= strip.clientWidth) {
    return;
  }

  // Move by the distance between the two centres, so it works the same either
  // way round: in a right-to-left layout scrollLeft runs from 0 down into
  // negative numbers, and the browser keeps it inside the strip.
  var tab = active.getBoundingClientRect();
  var box = strip.getBoundingClientRect();

  strip.scrollLeft += tab.left + tab.width / 2 - (box.left + box.width / 2);
})();
