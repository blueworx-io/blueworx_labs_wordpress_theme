/**
 * The page editing screen carries no stray "Meta Box" panel.
 *
 * WordPress shows its legacy meta box area only when something registers a
 * classic box. The theme registers one, "Link to another site", and only when
 * the external links tool is switched on. With it off, nothing is registered, so
 * no panel shows on a page; with it on, that one box is expected and nothing
 * else. Nothing in the theme is called "Meta Box".
 */

import { test, expect, isPlaceholder, login } from './helpers.js';

test.describe('Page editing has no stray Meta Box panel', () => {
  test.skip(isPlaceholder, 'No real site configured');

  test('no classic meta box but the one the theme adds is on a page', async ({ page }) => {
    test.setTimeout(240_000);
    await login(page);
    await page.goto('/wp-admin/edit.php?post_type=page');
    const href = await page.locator('a.row-title').first().getAttribute('href');
    await page.goto(href);
    await page.locator('.editor-post-publish-button, .editor-post-publish-panel__toggle, .edit-post-header, .editor-header').first().waitFor();

    const boxes = await page.evaluate(() => ({
      postboxes: document.querySelectorAll('.edit-post-meta-boxes-area .postbox').length,
      titles: [...document.querySelectorAll('.edit-post-meta-boxes-area .postbox .hndle, .edit-post-meta-boxes-area .postbox h2')].map((e) => e.textContent.trim()),
      text: document.body.innerText.toLowerCase().includes('meta box'),
    }));

    // "Link to another site" is the theme's one box, there when External Links is on. Anything else is stray.
    const stray = boxes.titles.filter((title) => title !== 'Link to another site');
    expect(stray).toEqual([]);
    expect(boxes.postboxes).toBeLessThanOrEqual(1);
    expect(boxes.text).toBe(false);
  });
});
