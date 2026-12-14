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

  // Measured from the strip, not from its offset parent: the icon and the gap
  // before the strip would otherwise be counted as part of the distance.
  var offset = active.getBoundingClientRect().left - strip.getBoundingClientRect().left + strip.scrollLeft;

  strip.scrollLeft = Math.max(0, offset - (strip.clientWidth - active.offsetWidth) / 2);
})();
