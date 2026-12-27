/**
 * Moves a BlueWorx screen's own controls up into the top bar.
 *
 * The bar is printed before the screen runs, so a screen prints its controls in
 * a row at the top of the page instead (blueworx_ds_topbar_carry()). On a wide
 * window this moves each group up into its place in the bar; on a phone the bar
 * has no room, so they go back to the row. Crossing the width moves them again.
 *
 * Degrades to the row: with this file absent the controls stay where they were
 * printed and still work.
 */
(function () {
  'use strict';

  var bar = document.querySelector('.bw-topbar');
  var carriers = document.querySelectorAll('[data-bw-topbar-carry]');

  if (!bar || !carriers.length) {
    return;
  }

  // The same width the drawer takes over at, where the bar is the phone's.
  var wide = window.matchMedia('(min-width: 901px)');
  var groups = [];

  Array.prototype.forEach.call(carriers, function (carrier) {
    Array.prototype.forEach.call(carrier.querySelectorAll('[data-bw-topbar-slot]'), function (group) {
      groups.push({ el: group, home: carrier, slot: group.getAttribute('data-bw-topbar-slot') });
    });
  });

  /**
   * Puts every group where it belongs at the current width.
   */
  function place() {
    groups.forEach(function (group) {
      var dock = wide.matches ? bar.querySelector('[data-bw-topbar-dock="' + group.slot + '"]') : null;
      var target = dock || group.home;

      if (group.el.parentNode !== target) {
        target.appendChild(group.el);
      }
    });

    Array.prototype.forEach.call(carriers, function (carrier) {
      carrier.classList.toggle('is-empty', !carrier.querySelector('[data-bw-topbar-slot]'));
    });

    bar.classList.toggle('has-page-controls', wide.matches && groups.length > 0);
  }

  // WordPress leaves its own title empty for a screen with no menu entry, which
  // is what a screen whose function is switched off is. The screen knows its
  // name, so the bar borrows it.
  var here = bar.querySelector('.bw-topbar-here');
  var title = carriers[0].getAttribute('data-bw-topbar-title');

  if (here && '' === here.textContent.trim() && title) {
    here.textContent = title;
  }

  place();

  if (wide.addEventListener) {
    wide.addEventListener('change', place);
  } else if (wide.addListener) {
    wide.addListener(place);
  }

  /* ─── The page access panel ───
     A native disclosure opens and closes itself. What it cannot do is close when
     you click elsewhere or press Escape, which every other menu in the bar does. */
  document.addEventListener('click', function (event) {
    Array.prototype.forEach.call(document.querySelectorAll('[data-bw-access][open]'), function (details) {
      if (!details.contains(event.target)) {
        details.open = false;
      }
    });
  });

  document.addEventListener('keydown', function (event) {
    if ('Escape' !== event.key) {
      return;
    }

    Array.prototype.forEach.call(document.querySelectorAll('[data-bw-access][open]'), function (details) {
      details.open = false;
      details.querySelector('summary').focus();
    });
  });
})();
