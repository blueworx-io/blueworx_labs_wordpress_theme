/**
 * The page editing screen carries no stray "Meta Box" panel.
 *
 * WordPress shows its legacy meta box area only when something registers a
 * classic box. The theme registers one, "Link to another site", and only when
 * the external links tool is switched on. With it off, nothing is registered, so
 * no panel shows on a page. Nothing in the theme is called "Meta Box" and
 * nothing uses one.
 */

import { test, expect, isPlaceholder, login } from './helpers.js';

test.describe('Page editing has no stray Meta Box panel', () => {
  test.skip(isPlaceholder, 'No real site configured');

  test('no classic meta boxes are registered on a page', async ({ page }) => {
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

    expect(boxes.postboxes).toBe(0);
    expect(boxes.titles).toEqual([]);
    expect(boxes.text).toBe(false);
  });
});
