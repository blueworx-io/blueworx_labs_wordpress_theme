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

  strip.scrollLeft = active.offsetLeft - (strip.clientWidth - active.offsetWidth) / 2;
})();
