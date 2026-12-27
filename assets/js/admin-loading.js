/**
 * Turns the BlueWorx screens' loading placeholder on, and off again.
 *
 * Printed inline in the head by includes/admin-loading.php, so it runs before
 * the body is drawn. It adds one class to <html>; the inline rules beside it
 * hide the content area and show the placeholder while that class is there.
 *
 * The class comes off when the page has loaded (every stylesheet, script and
 * frame). It also comes off AFTER_DOM milliseconds after the page has been read,
 * and LIMIT milliseconds after it started, whichever is first, so a slow image
 * or a frame that never answers cannot leave the screen hidden.
 */
(function () {
  'use strict';

  var CLASS = 'bw-is-loading';
  var AFTER_DOM = 3000;
  var LIMIT = 15000;
  var root = document.documentElement;
  var done = false;

  // Already loaded (printed late, or restored from the back-forward cache):
  // nothing to wait for, so nothing to show.
  if (document.readyState === 'complete') {
    return;
  }

  /**
   * Takes the placeholder out of the page once its job is done, so a script or
   * a check looking for the screen's first card never finds its card instead.
   */
  function removePlaceholder() {
    var placeholder = document.getElementById('blueworx-admin-loading');

    if (placeholder && placeholder.parentNode) {
      placeholder.parentNode.removeChild(placeholder);
    }
  }

  /**
   * Shows the screen. Safe to call more than once.
   */
  function finish() {
    if (done) {
      return;
    }

    done = true;
    root.classList.remove(CLASS);
    root.setAttribute('data-bw-loaded', 'true');
    window.removeEventListener('load', finish);

    // Stopped by the time limit before the content had arrived: the placeholder
    // is not in the page yet, so take it out once it is.
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', removePlaceholder);
    } else {
      removePlaceholder();
    }
  }

  root.classList.add(CLASS);

  window.addEventListener('load', finish);
  window.addEventListener('pageshow', function (event) {
    if (event.persisted) {
      finish();
    }
  });
  document.addEventListener('DOMContentLoaded', function () {
    window.setTimeout(finish, AFTER_DOM);
  });
  window.setTimeout(finish, LIMIT);

  // For a screen script that wants to show its screen as soon as it has built
  // it, rather than waiting for the rest of the page.
  window.blueworxAdminLoaded = finish;
})();
