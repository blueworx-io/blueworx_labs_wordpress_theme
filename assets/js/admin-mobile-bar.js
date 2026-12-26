/**
 * Gives the phone's bottom bar the icons it could not draw by itself.
 *
 * Most rows hand WordPress their icon, and includes/admin-mobile-bar.php draws
 * those straight into the bar. A few plugins draw theirs with a stylesheet of
 * their own instead (SureRank masks its logo onto the sidebar row), which
 * leaves the server nothing to read. For those the bar carries a plain
 * placeholder icon and a pointer to the sidebar row; this copies whatever the
 * row is actually showing.
 *
 * Without this script the placeholder stays, which is still a working link.
 */
(function () {
  'use strict';

  /**
   * A url(...) value, or an empty string.
   *
   * @param {string} value A computed style value.
   * @return {string} The value when it is an image address.
   */
  function imageValue(value) {
    return value && value !== 'none' && value.indexOf('url(') === 0 ? value : '';
  }

  /**
   * Copies the sidebar row's icon into one of the bar's glyphs.
   *
   * @param {HTMLElement} glyph The bar's icon element.
   */
  function copyIcon(glyph) {
    var row = document.getElementById(glyph.getAttribute('data-bw-copy-icon') || '');
    var slot = row ? row.querySelector('.wp-menu-image') : null;

    if (!slot) {
      return;
    }

    // An inline icon the theme or the plugin put into the row.
    var svg = slot.querySelector('svg');
    if (svg) {
      glyph.textContent = '';
      glyph.appendChild(svg.cloneNode(true));
      return;
    }

    var before = window.getComputedStyle(slot, '::before');
    var image =
      imageValue(before.webkitMaskImage || before.maskImage) ||
      imageValue(window.getComputedStyle(slot).backgroundImage);

    if (image) {
      glyph.textContent = '';
      glyph.classList.add('blueworx-mobilebar__glyph--mask');
      glyph.style.setProperty('--blueworx-mobilebar-mask', image);
      return;
    }

    // A glyph from an icon font, drawn as the row's ::before content.
    var content = before.content;
    if (content && content !== 'none' && content !== 'normal' && content !== '""') {
      glyph.textContent = content.replace(/^["']|["']$/g, '');
      glyph.style.fontFamily = before.fontFamily;
      glyph.style.fontSize = '22px';
      glyph.style.lineHeight = '22px';
    }
  }

  function start() {
    var glyphs = document.querySelectorAll('.blueworx-mobilebar [data-bw-copy-icon]');

    for (var i = 0; i < glyphs.length; i++) {
      copyIcon(glyphs[i]);
    }
  }

  // Enqueued in the footer, but the bar itself is printed after the scripts
  // there, so wait for the document rather than assuming it is in place.
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
  } else {
    start();
  }
})();
