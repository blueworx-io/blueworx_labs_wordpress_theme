/**
 * The admin menu stays on screen while a page or post is being edited: the
 * block editor no longer opens full-screen, even for someone whose saved
 * preference says it should.
 */
/* global wp */
import { test, expect, isPlaceholder, ADMIN_USER, ADMIN_PASS, login } from './helpers.js';

async function openEditor(page) {
  await page.goto('/wp-admin/post-new.php?post_type=page');
  await page.waitForFunction(() => window.wp && wp.data && wp.data.select('core/editor') && wp.data.select('core/preferences'));
}

test.describe('Admin menu while editing', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );

  test('the page editor opens with the admin menu showing', async ({ page }) => {
    await login(page);
    await openEditor(page);

    await expect(page.locator('body')).not.toHaveClass(/is-fullscreen-mode/);
    await expect(page.locator('#adminmenu')).toBeVisible();
  });

  test('switching full-screen on does not hide the menu', async ({ page }) => {
    await login(page);
    await openEditor(page);

    await page.evaluate(() => wp.data.dispatch('core/preferences').set('core/edit-post', 'fullscreenMode', true));

    await expect(page.locator('body')).not.toHaveClass(/is-fullscreen-mode/);
    await expect(page.locator('#adminmenu')).toBeVisible();
    expect(await page.evaluate(() => wp.data.select('core/preferences').get('core/edit-post', 'fullscreenMode'))).toBe(false);
  });
});
