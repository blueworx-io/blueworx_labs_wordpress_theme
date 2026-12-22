/**
 * BlueWorx > Design.
 *
 * Two jobs. Keeps each colour picker and its hex box in step, so either can be
 * used; the hex box is the one the form sends, and it may be left empty where
 * that means "work it out". And opens WordPress's media library for the logo
 * pickers, writing the chosen image's id into the hidden field beside it.
 *
 * A third: before a font file is sent, the browser is asked to read it as a
 * font. A file damaged in the middle can keep its length and its header, which
 * a server without PHP's brotli cannot tell from a good one (a woff2's data is
 * compressed); the browser can, because it is the one that has to draw with
 * it. It sends the file's checksum with it, and such a server refuses a .woff2
 * that arrives without one.
 *
 * Without this script the hex boxes still work and the logos keep what they
 * have, so nothing here is needed to save the screen.
 */
(function () {
  'use strict';

  var HEX = /^#[0-9a-f]{6}$/i;

  document.querySelectorAll('input[type="color"][data-blueworx-color-for]').forEach(function (picker) {
    var box = document.getElementById(picker.getAttribute('data-blueworx-color-for'));

    if (!box) {
      return;
    }

    picker.addEventListener('input', function () {
      box.value = picker.value;
    });

    box.addEventListener('input', function () {
      var value = box.value.trim();

      if (/^[0-9a-f]{6}$/i.test(value)) {
        value = '#' + value;
      }

      if (HEX.test(value)) {
        picker.value = value.toLowerCase();
      }
    });
  });

  /**
   * Shows an image, or the empty placeholder, in a picker's preview.
   *
   * @param {string} id  The hidden field's id.
   * @param {string} url The image, or '' for none.
   */
  function showPreview(id, url) {
    var preview = document.getElementById(id + '_preview');

    if (!preview) {
      return;
    }

    if (url) {
      var img = document.createElement('img');
      img.className = 'bw-media__img';
      img.id = id + '_preview';
      img.alt = '';
      img.src = url;
      preview.replaceWith(img);
      return;
    }

    if ('IMG' === preview.tagName) {
      var empty = document.createElement('span');
      empty.className = 'bw-media__empty';
      empty.id = id + '_preview';
      preview.replaceWith(empty);
    }
  }

  document.querySelectorAll('[data-blueworx-media]').forEach(function (button) {
    var id = button.getAttribute('data-blueworx-media');
    var field = document.getElementById(id);
    var frame = null;

    if (!field || !window.wp || !wp.media) {
      return;
    }

    button.addEventListener('click', function (event) {
      event.preventDefault();

      if (!frame) {
        var labels = window.blueworxDesignScreen || {};

        frame = wp.media({
          title: labels.choose,
          button: { text: labels.use },
          library: { type: 'image' },
          multiple: false,
        });

        frame.on('select', function () {
          var image = frame.state().get('selection').first().toJSON();
          var sizes = image.sizes || {};

          field.value = image.id;
          showPreview(id, (sizes.medium || sizes.full || image).url);
        });
      }

      frame.open();
    });
  });

  var fontInput = document.getElementById('blueworx_font_file');
  var fontForm = fontInput ? fontInput.form : null;
  var fontChecked = document.getElementById('blueworx_font_checked');

  // The file's CRC-32, as PHP's hash('crc32b') writes it. Sent with a font the
  // browser has read, so a server that cannot check a .woff2 itself knows the
  // check ran on this very file.
  function crc32(bytes) {
    var crc = -1;

    for (var i = 0; i < bytes.length; i++) {
      crc ^= bytes[i];

      for (var k = 0; k < 8; k++) {
        crc = (crc >>> 1) ^ (0xedb88320 & -(crc & 1));
      }
    }

    return ('0000000' + ((crc ^ -1) >>> 0).toString(16)).slice(-8);
  }

  if (fontInput && fontForm && window.FontFace && window.File && File.prototype.arrayBuffer) {
    fontInput.addEventListener('change', function () {
      fontInput.setCustomValidity('');
      delete fontForm.dataset.blueworxFontChecked;
      if (fontChecked) fontChecked.value = '';
    });

    fontForm.addEventListener('submit', function (event) {
      var file = fontInput.files && fontInput.files[0];

      // Nothing to check, or already checked: let the form go.
      if (!file || fontForm.dataset.blueworxFontChecked) {
        return;
      }

      event.preventDefault();

      var sum = '';

      file
        .arrayBuffer()
        .then(function (bytes) {
          sum = crc32(new Uint8Array(bytes));

          return new FontFace('blueworx-upload-check', bytes).load();
        })
        .then(function () {
          // A different file was picked while this one was being read: the form
          // would send that one, which has not been looked at. Pressing Save
          // again checks it.
          if (fontInput.files[0] !== file) {
            return;
          }

          fontInput.setCustomValidity('');
          if (fontChecked) fontChecked.value = sum;
          fontForm.dataset.blueworxFontChecked = '1';
          fontForm.submit();
        })
        .catch(function () {
          var labels = window.blueworxDesignScreen || {};

          if (fontInput.files[0] !== file) {
            return;
          }

          fontInput.setCustomValidity(labels.fontBad || 'That file could not be read as a font.');
          fontInput.reportValidity();
        });
    });
  }

  document.querySelectorAll('[data-blueworx-clear]').forEach(function (button) {
    button.addEventListener('click', function (event) {
      var id = button.getAttribute('data-blueworx-clear');
      var field = document.getElementById(id);

      event.preventDefault();

      if (field) {
        field.value = '';
        showPreview(id, '');
      }
    });
  });
})();
