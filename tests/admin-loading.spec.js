import { test, expect, isPlaceholder, ADMIN_USER, ADMIN_PASS, login } from './helpers.js';

/**
 * The loading placeholder on the BlueWorx screens (includes/admin-loading.php).
 *
 * It covers the content area until the page has loaded, then goes. What
 * matters most is that it always goes: a placeholder that sticks is a screen
 * nobody can use.
 */

const SCREENS = [
  ['/wp-admin/admin.php?page=blueworx-labs-wordpress', 'Enhancements'],
  ['/wp-admin/admin.php?page=blueworx-design-system', 'Design System'],
  ['/wp-admin/admin.php?page=blueworx-guides', 'Guides'],
  ['/wp-admin/admin.php?page=blueworx-plugin-check', 'Plugin check'],
];

const DESIGN_SYSTEM = '/wp-admin/admin.php?page=blueworx-design-system';

test.describe('the loading placeholder on the BlueWorx screens', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );

  test('it is gone once each screen has loaded, and the screen is showing', async ({ page }) => {
    test.slow();

    await login(page);

    for (const [url, name] of SCREENS) {
      await page.goto(url);

      await expect(page.locator('html.bw-is-loading'), `${name} is still loading`).toHaveCount(0);
      await expect(page.locator('html'), `${name} never finished`).toHaveAttribute('data-bw-loaded', 'true');
      await expect(page.locator('#blueworx-admin-loading'), `${name} kept its placeholder`).toHaveCount(0);
      await expect(page.locator('.bw-page').first(), `${name} is hidden`).toBeVisible();
    }
  });

  test('it shows while the page is still loading, and only over the content', async ({ page }) => {
    await login(page);

    // Hold the Design System's frame back, so the page has not finished
    // loading while we look.
    let release;
    const held = new Promise((resolve) => {
      release = resolve;
    });
    await page.route(/blueworx-embed=1/, async (route) => {
      await held;
      await route.continue();
    });

    await page.goto(DESIGN_SYSTEM, { waitUntil: 'domcontentloaded' });

    await expect(page.locator('html.bw-is-loading')).toHaveCount(1);
    await expect(page.locator('#blueworx-admin-loading')).toBeVisible();
    await expect(page.locator('.bw-page').first()).toBeHidden();

    // The sidebar and the top bar are not covered: you can still leave.
    await expect(page.locator('#adminmenu')).toBeVisible();

    release();

    await expect(page.locator('html.bw-is-loading')).toHaveCount(0);
    await expect(page.locator('.bw-page').first()).toBeVisible();
  });

  test('it never sticks, even when part of the page never arrives', async ({ page }) => {
    await login(page);

    // The frame never answers, so the page never finishes loading.
    await page.route(/blueworx-embed=1/, () => {});

    await page.goto(DESIGN_SYSTEM, { waitUntil: 'domcontentloaded' });

    // Three seconds after the page has been read, whatever else is going on.
    await expect(page.locator('html.bw-is-loading')).toHaveCount(0, { timeout: 8_000 });
    await expect(page.locator('.bw-page').first()).toBeVisible();
    await expect(page.locator('#blueworx-admin-loading')).toHaveCount(0);
  });

  test('without JavaScript it never shows', async ({ browser }) => {
    const context = await browser.newContext({ javaScriptEnabled: false });
    const page = await context.newPage();

    try {
      await login(page);
      await page.goto('/wp-admin/admin.php?page=blueworx-labs-wordpress');

      await expect(page.locator('html.bw-is-loading')).toHaveCount(0);
      await expect(page.locator('#blueworx-admin-loading')).toBeHidden();
      await expect(page.locator('.bw-page').first()).toBeVisible();
    } finally {
      await context.close();
    }
  });

  test('WordPress screens do not get it', async ({ page }) => {
    await login(page);
    await page.goto('/wp-admin/edit.php');

    await expect(page.locator('#blueworx-admin-loading')).toHaveCount(0);
    await expect(page.locator('#blueworx-admin-loading-js')).toHaveCount(0);
  });
});
