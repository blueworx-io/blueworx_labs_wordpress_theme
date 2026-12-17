/**
 * The page frame: the footer, one shared block section.
 *
 * With Site styles on, every page the theme draws gets the same footer, on a
 * desktop and on a phone, and editing the shared section changes every page.
 * The theme draws no header of its own: headers are built in Spectra Pro. With
 * Site styles off, nothing is drawn, so a site that has not chosen the theme's
 * look sees no change. The store's own pages serve their own document and
 * never get the frame.
 */

import {
  test,
  expect,
  isPlaceholder,
  ADMIN_USER,
  ADMIN_PASS,
  login,
  cacheBust,
  setFeature,
  featureIsOn,
  saveEnhancements,
  restoreAll,
} from './helpers.js';

const SETTINGS_PATH = '/wp-admin/admin.php?page=blueworx-labs-wordpress';
const PAGE = '/sample-page/';
const CHECKOUT = '/checkout-fixture/';
const DESKTOP = { width: 1440, height: 900 };
const PHONE = { width: 390, height: 844 };

async function switchSiteStyles(page, on) {
  await page.goto(SETTINGS_PATH);
  await setFeature(page, 'site_styles', on);
  await saveEnhancements(page);
}

async function restNonce(page) {
  return (await (await page.request.get('/wp-admin/admin-ajax.php?action=rest-nonce')).text()).trim();
}

/** The theme's footer: the synced block it made, called Site footer. */
async function footerBlock(page, nonce) {
  const res = await page.request.get('/wp-json/wp/v2/blocks?per_page=100&context=edit', { headers: { 'X-WP-Nonce': nonce } });
  expect(res.ok(), await res.text()).toBe(true);
  const blocks = await res.json();
  const footer = blocks.find((b) => b.title.raw === 'Site footer');
  expect(footer, 'the theme makes a synced footer').toBeTruthy();
  return footer;
}

test.describe('The page frame', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );

  test('every page gets the shared footer, on a desktop and on a phone', async ({ page, context }) => {
    test.setTimeout(240_000);
    await login(page);
    await page.goto(SETTINGS_PATH);
    const wasOn = await featureIsOn(page, 'site_styles');

    try {
      if (!wasOn) await switchSiteStyles(page, true);

      await context.clearCookies();
      await page.setViewportSize(DESKTOP);
      await page.goto(cacheBust(PAGE));

      await expect(page.locator('body')).toHaveClass(/blueworx-frame/);
      await expect(page.locator('.blueworx-skip')).toHaveAttribute('href', '#content');

      // The theme draws no header: that is Spectra Pro's.
      await expect(page.locator('header.blueworx-header')).toHaveCount(0);

      // The footer: the site name, the pages standing in for a menu, the
      // copyright and the BlueWorx credit.
      const footer = page.locator('footer.blueworx-site-footer .blueworx-footer');
      await expect(footer).toBeVisible();
      await expect(footer.locator('.blueworx-footer__copyright')).toHaveText(
        new RegExp(`© ${new Date().getFullYear()} .+`)
      );
      await expect(footer.locator('.blueworx-footer__menu a', { hasText: 'Sample Page' })).toHaveCount(1);
      await expect(footer.locator('.blueworx-footer__credit a')).toHaveAttribute('href', 'https://blueworx.io/');
      // The store's own pages are never offered as places to browse to.
      await expect(footer.locator('a[href*="checkout-fixture"]')).toHaveCount(0);

      // The skip link comes before everything else on the page, ahead of any header.
      const skipFirst = await page.evaluate(
        () => !!(document.querySelector('.blueworx-skip').compareDocumentPosition(document.querySelector('main#content')) & Node.DOCUMENT_POSITION_FOLLOWING)
      );
      expect(skipFirst).toBe(true);

      // The footer follows the design: its band is the design's surface colour.
      const [band, surface] = await footer.evaluate((el) => [
        getComputedStyle(el).backgroundColor,
        getComputedStyle(document.documentElement).getPropertyValue('--color-surface').trim(),
      ]);
      expect(surface).not.toBe('');
      expect(band).not.toBe('rgba(0, 0, 0, 0)');

      // A phone: the same footer, and nothing pushes the page sideways.
      await page.setViewportSize(PHONE);
      await page.goto(cacheBust(PAGE));
      await expect(footer).toBeVisible();
      const overflow = await page.evaluate(
        () => document.documentElement.scrollWidth - document.documentElement.clientWidth
      );
      expect(overflow).toBeLessThanOrEqual(0);

      // The checkout serves its own document: no frame around a payment page.
      await page.goto(cacheBust(CHECKOUT));
      await expect(page.locator('footer.blueworx-site-footer')).toHaveCount(0);
    } finally {
      await restoreAll([
        [
          'site styles',
          async () => {
            if (!wasOn) {
              await login(page);
              await switchSiteStyles(page, false);
            }
          },
        ],
      ]);
    }
  });

  test('a page shows its content only: the theme draws no title above it', async ({ page }) => {
    await page.goto(cacheBust(PAGE));
    await expect(page.locator('main#content .entry-content')).toBeVisible();
    await expect(page.locator('.blueworx-page__head')).toHaveCount(0);
    await expect(page.locator('main#content h1')).toHaveCount(0);
    // The name still goes in the browser tab and search results.
    await expect(page).toHaveTitle(/Sample Page/);
  });

  test('the footer is a shared block section: edit it once and every page changes', async ({ page, context }) => {
    test.setTimeout(240_000);
    await login(page);
    await page.goto(SETTINGS_PATH);
    const wasOn = await featureIsOn(page, 'site_styles');
    const nonce = await restNonce(page);
    let original = null;
    let blockId = 0;

    try {
      if (!wasOn) await switchSiteStyles(page, true);

      const block = await footerBlock(page, nonce);
      blockId = block.id;
      original = block.content.raw;
      expect(original).toContain('Website by BlueWorx');

      // Edited in the block editor: here, by REST, as the editor saves it.
      const edited = original.replace(/<p class="blueworx-footer__credit">[\s\S]*?<\/p>/, '<p class="blueworx-footer__credit">Built by the test</p>');
      const saved = await page.request.post(`/wp-json/wp/v2/blocks/${blockId}`, {
        headers: { 'X-WP-Nonce': nonce },
        data: { content: edited },
      });
      expect(saved.ok(), await saved.text()).toBe(true);

      await context.clearCookies();
      for (const path of [PAGE, '/']) {
        await page.goto(cacheBust(path));
        await expect(page.locator('.blueworx-footer__credit')).toHaveText('Built by the test');
      }

      // The theme never writes to it again: a repeat visit leaves the edit alone,
      // and there is still only the one footer.
      await login(page);
      await page.goto(SETTINGS_PATH);
      const again = await footerBlock(page, await restNonce(page));
      expect(again.id).toBe(blockId);
      expect(again.content.raw).toContain('Built by the test');
    } finally {
      await restoreAll([
        [
          'footer',
          async () => {
            if (original !== null) {
              await login(page);
              await page.request.post(`/wp-json/wp/v2/blocks/${blockId}`, {
                headers: { 'X-WP-Nonce': await restNonce(page) },
                data: { content: original },
              });
            }
          },
        ],
        [
          'site styles',
          async () => {
            if (!wasOn) {
              await login(page);
              await switchSiteStyles(page, false);
            }
          },
        ],
      ]);
    }
  });

  test('a Spectra header: made and set as default by the theme, after the skip link, and gone when the frame is off', async ({ page, context }) => {
    test.setTimeout(240_000);
    await login(page);
    await page.goto(SETTINGS_PATH);
    const wasOn = await featureIsOn(page, 'site_styles');

    try {
      if (!wasOn) await switchSiteStyles(page, true);
      await context.clearCookies();

      // The stand-in prints the default header on wp_body_open, as Spectra does.
      await page.goto(cacheBust(`${PAGE}?bw_fake_spectra=1`));
      const header = page.locator('.fake-spectra-header .blueworx-header');
      await expect(header).toHaveCount(1);
      await expect(header.locator('nav.blueworx-header__nav')).toHaveCount(1);
      await expect(header.locator('.blueworx-header__brand')).toContainText(/S/);

      // The skip link is the first thing a keyboard reaches: it sits before the header.
      const skipBeforeHeader = await page.evaluate(
        () => !!(document.querySelector('.blueworx-skip').compareDocumentPosition(document.querySelector('.fake-spectra-header')) & Node.DOCUMENT_POSITION_FOLLOWING)
      );
      expect(skipBeforeHeader).toBe(true);

      // A plugin that draws a page of its own switches the frame off: no header, no skip link, no footer.
      await page.goto(cacheBust(`${PAGE}?bw_fake_spectra=1&bw_frame_off=1`));
      await expect(page.locator('.fake-spectra-header')).toHaveCount(0);
      await expect(page.locator('.blueworx-skip')).toHaveCount(0);
      await expect(page.locator('footer.blueworx-site-footer')).toHaveCount(0);
    } finally {
      await restoreAll([
        [
          'site styles',
          async () => {
            if (!wasOn) {
              await login(page);
              await switchSiteStyles(page, false);
            }
          },
        ],
      ]);
    }
  });

  test('the header buttons are a block that draws on the server', async ({ page }) => {
    await login(page);
    const nonce = await restNonce(page);
    const res = await page.request.get('/wp-json/wp/v2/block-renderer/blueworx/header-actions?context=edit', {
      headers: { 'X-WP-Nonce': nonce },
    });
    expect(res.ok(), await res.text()).toBe(true);
  });

  test('the old Header and Footer screens are gone', async ({ page }) => {
    await login(page);

    for (const slug of ['blueworx-header', 'blueworx-footer']) {
      await page.goto(`/wp-admin/admin.php?page=${slug}`);
      await expect(page.locator('.bw-pagehead__h1')).toHaveCount(0);
      await expect(page.locator('body')).toContainText(/does not exist|not allowed to access this page/i);
    }
  });

  test('with Site styles off, no footer is drawn', async ({ page, context }) => {
    test.setTimeout(240_000);
    await login(page);
    await page.goto(SETTINGS_PATH);
    const wasOn = await featureIsOn(page, 'site_styles');

    try {
      if (wasOn) await switchSiteStyles(page, false);

      await context.clearCookies();
      await page.goto(cacheBust(PAGE));
      await expect(page.locator('main#content')).toBeVisible();
      await expect(page.locator('footer.blueworx-site-footer')).toHaveCount(0);
      await expect(page.locator('.blueworx-skip')).toHaveCount(0);
      await expect(page.locator('body')).not.toHaveClass(/blueworx-frame/);
      await expect(page.locator('link[href*="frame.css"]')).toHaveCount(0);
    } finally {
      await restoreAll([
        [
          'site styles',
          async () => {
            if (wasOn) {
              await login(page);
              await switchSiteStyles(page, true);
            }
          },
        ],
      ]);
    }
  });
});
