/**
 * Content width: one setting for each screen size.
 *
 * The Design screen holds a desktop, a tablet and a phone width. Pages use
 * them, and so does the block editor. With nothing changed they stay at 1200px,
 * the width pages have always had.
 */

import { test, expect, isPlaceholder, ADMIN_USER, ADMIN_PASS, login, cacheBust, restoreAll } from './helpers.js';

const DESIGN_PATH = '/wp-admin/admin.php?page=blueworx-design';

const DESKTOP = { width: 1400, height: 900 };
const TABLET = { width: 800, height: 900 };
const PHONE = { width: 400, height: 800 };

/**
 * Types the three widths on the Design screen and saves. With skipChecks the
 * browser's own min and max are switched off, to prove the server holds them too.
 */
async function setWidths(page, desktop, tablet, phone, skipChecks = false) {
  await page.goto(DESIGN_PATH);
  if (skipChecks) await page.evaluate(() => document.querySelectorAll('form').forEach((form) => (form.noValidate = true)));
  await page.fill('#blueworx_design_width_desktop', String(desktop));
  await page.fill('#blueworx_design_width_tablet', String(tablet));
  await page.fill('#blueworx_design_width_phone', String(phone));
  await page.locator('.bw-savebar button[type="submit"]').click();
  await page.waitForLoadState('domcontentloaded');
}

/** What the page's content area is held to at the current window size. */
async function pageWidths(page) {
  await page.goto(cacheBust('/'));
  return page.evaluate(() => ({
    token: parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--width-page')),
    main: parseFloat(getComputedStyle(document.querySelector('main')).maxWidth),
  }));
}

test.describe('Content width', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );

  test('a fresh site keeps the 1200px every page has always had', async ({ page }) => {
    await login(page);
    await page.goto(DESIGN_PATH);
    for (const size of ['desktop', 'tablet', 'phone']) {
      await expect(page.locator(`#blueworx_design_width_${size}`)).toHaveValue('1200');
    }

    for (const viewport of [DESKTOP, TABLET, PHONE]) {
      await page.setViewportSize(viewport);
      expect(await pageWidths(page)).toEqual({ token: 1200, main: 1200 });
    }
  });

  test('each screen size uses its own width on the page and in the editor', async ({ page }) => {
    await login(page);

    try {
      await setWidths(page, 1000, 700, 360);

      await page.setViewportSize(DESKTOP);
      expect(await pageWidths(page)).toEqual({ token: 1000, main: 1000 });

      await page.setViewportSize(TABLET);
      expect(await pageWidths(page)).toEqual({ token: 700, main: 700 });

      await page.setViewportSize(PHONE);
      expect(await pageWidths(page)).toEqual({ token: 360, main: 360 });

      // The editor: WordPress's content width (what Spectra's theme-width
      // containers and constrained groups read) follows the same three. The
      // editor's canvas is the window less the menu and sidebar, and the sizes
      // follow the canvas, so the window is wide enough for a desktop canvas.
      await page.setViewportSize({ width: 1900, height: 900 });
      await page.goto('/wp-admin/post-new.php?post_type=page');
      await page.waitForFunction(() => window.wp && wp.data && wp.data.select('core/editor'));
      const editorWidth = () =>
        page.evaluate(() => {
          const canvas = document.querySelector('iframe[name="editor-canvas"]');
          const doc = canvas ? canvas.contentDocument : document;
          // Not drawn yet: the poll asks again.
          if (!doc || !doc.body || !doc.body.querySelector('.is-root-container, .editor-styles-wrapper')) return -1;
          const probe = doc.createElement('div');
          probe.style.cssText = 'position:absolute;visibility:hidden;width:var(--wp--style--global--content-size)';
          doc.body.appendChild(probe);
          const width = probe.getBoundingClientRect().width;
          probe.remove();
          return width;
        });
      await expect.poll(editorWidth).toBe(1000);
    } finally {
      await restoreAll([['the widths', () => setWidths(page, 1200, 1200, 1200)]]);
    }
  });

  test('widths are held to what the screen size can sensibly take', async ({ page }) => {
    await login(page);

    try {
      await setWidths(page, 99999, 5, 3000, true);
      await page.goto(DESIGN_PATH);
      await expect(page.locator('#blueworx_design_width_desktop')).toHaveValue('2400');
      await expect(page.locator('#blueworx_design_width_tablet')).toHaveValue('320');
      await expect(page.locator('#blueworx_design_width_phone')).toHaveValue('1200');
    } finally {
      await restoreAll([['the widths', () => setWidths(page, 1200, 1200, 1200)]]);
    }
  });
});
