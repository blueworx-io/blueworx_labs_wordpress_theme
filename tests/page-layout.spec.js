/**
 * How a page built from blocks is laid out.
 *
 * Text keeps to a reading column; wide and full blocks reach past it; a grid
 * is only as tall as its cards. Checked with a real scrollbar showing, as on
 * Windows, because a full-width block that counts the scrollbar scrolls the
 * page sideways there and nowhere else.
 */

import { test, expect, login, cacheBust, setFeature, featureIsOn, saveEnhancements, restoreAll } from './helpers.js';

// Headless Chrome hides scrollbars. This has to be set for the whole file.
test.use({ launchOptions: { ignoreDefaultArgs: ['--hide-scrollbars'] } });

const SETTINGS_PATH = '/wp-admin/admin.php?page=blueworx-labs-wordpress';

async function switchSiteStyles(page, on) {
  await page.goto(SETTINGS_PATH);
  await setFeature(page, 'site_styles', on);
  await saveEnhancements(page);
}

async function restNonce(page) {
  return (await (await page.request.get('/wp-admin/admin-ajax.php?action=rest-nonce')).text()).trim();
}

test.describe('Page layout', () => {
  // Text sits in a reading column, but a block set to wide width must be
  // wider than it, and one set to full width must reach both edges of the
  // window. The reading column once applied to the page's own content
  // wrapper too, which held every wide block to the text's width.
  test('wide and full blocks reach past the reading column on a page', async ({ page }) => {
    test.setTimeout(240_000);
    await page.setViewportSize({ width: 1440, height: 900 });
    await login(page);
    await page.goto(SETTINGS_PATH);
    const wasOn = await featureIsOn(page, 'site_styles');
    const nonce = await restNonce(page);
    let pageId = 0;

    try {
      if (!wasOn) await switchSiteStyles(page, true);

      const content = [
        '<!-- wp:paragraph {"className":"check-text"} --><p class="check-text">Text in the reading column.</p><!-- /wp:paragraph -->',
        '<!-- wp:group {"align":"wide","backgroundColor":"surface","className":"check-wide"} --><div class="wp-block-group alignwide check-wide has-surface-background-color has-background"><!-- wp:paragraph --><p>A wide band.</p><!-- /wp:paragraph --></div><!-- /wp:group -->',
        '<!-- wp:group {"align":"full","backgroundColor":"surface","className":"check-full"} --><div class="wp-block-group alignfull check-full has-surface-background-color has-background"><!-- wp:paragraph --><p>A full band.</p><!-- /wp:paragraph --></div><!-- /wp:group -->',
        // A grid of short cards in a stack in a column: it once grew hundreds
        // of pixels taller than its cards.
        '<!-- wp:columns {"align":"wide"} --><div class="wp-block-columns alignwide">',
        '<!-- wp:column {"width":"63%"} --><div class="wp-block-column" style="flex-basis:63%">',
        '<!-- wp:group {"className":"check-stack","layout":{"type":"flex","orientation":"vertical","justifyContent":"stretch"}} --><div class="wp-block-group check-stack">',
        // Padded, as a grid with a background is: it must still fit its stack.
        '<!-- wp:group {"className":"check-grid","style":{"spacing":{"padding":{"left":"40px","right":"40px"}}},"layout":{"type":"grid","minimumColumnWidth":"240px"}} --><div class="wp-block-group check-grid" style="padding-right:40px;padding-left:40px">',
        ...['One', 'Two', 'Three', 'Four', 'Five', 'Six'].map((label) => `<!-- wp:group {"layout":{"type":"flex","orientation":"vertical"}} --><div class="wp-block-group"><!-- wp:paragraph --><p>${label}</p><!-- /wp:paragraph --></div><!-- /wp:group -->`),
        '</div><!-- /wp:group -->',
        '</div><!-- /wp:group -->',
        '</div><!-- /wp:column -->',
        '<!-- wp:column --><div class="wp-block-column"><!-- wp:paragraph --><p>Beside it.</p><!-- /wp:paragraph --></div><!-- /wp:column -->',
        '</div><!-- /wp:columns -->',
        // Enough to scroll, so the window has a scrollbar.
        '<!-- wp:spacer {"height":"1500px"} --><div style="height:1500px" aria-hidden="true" class="wp-block-spacer"></div><!-- /wp:spacer -->',
      ].join('');

      const created = await page.request.post('/wp-json/wp/v2/pages', {
        headers: { 'X-WP-Nonce': nonce },
        data: { title: 'Wide blocks check', status: 'publish', content },
      });
      expect(created.ok(), await created.text()).toBe(true);
      const post = await created.json();
      pageId = post.id;

      await page.goto(cacheBust(post.link));
      await expect(page.locator('.check-wide')).toBeVisible();

      const widths = await page.evaluate(() => {
        const box = (selector) => document.querySelector(selector).getBoundingClientRect();
        const reading = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--width-reading'));
        return {
          reading,
          text: box('.check-text').width,
          wide: box('.check-wide').width,
          full: box('.check-full'),
          stack: box('.check-stack').width,
          stackBox: box('.check-stack'),
          grid: box('.check-grid'),
          window: document.documentElement.clientWidth,
          scrollbar: window.innerWidth - document.documentElement.clientWidth,
          pageWidth: document.documentElement.scrollWidth,
        };
      });

      expect(widths.reading).toBeGreaterThan(0);
      expect(widths.text).toBeLessThanOrEqual(widths.reading + 1);
      expect(widths.wide).toBeGreaterThan(widths.reading + 100);
      // Full width reaches both edges, and the page never scrolls sideways.
      expect(widths.scrollbar).toBeGreaterThan(0);
      expect(widths.full.left).toBeLessThanOrEqual(1);
      expect(widths.full.right).toBeGreaterThanOrEqual(widths.window - 1);
      expect(widths.pageWidth).toBeLessThanOrEqual(widths.window);
      // The grid fills its stack and is only as tall as its cards.
      expect(widths.grid.width).toBeGreaterThan(widths.stack - 2);
      // Padding stays inside it: the grid does not stick out of its stack.
      expect(widths.grid.right).toBeLessThanOrEqual(widths.stackBox.right + 1);
      expect(widths.grid.height).toBeLessThan(200);
    } finally {
      await restoreAll([
        ['the test page', async () => {
          if (pageId) await page.request.delete(`/wp-json/wp/v2/pages/${pageId}?force=true`, { headers: { 'X-WP-Nonce': nonce } });
        }],
        ['site styles', async () => { if (!wasOn) await switchSiteStyles(page, false); }],
      ]);
    }
  });
});
