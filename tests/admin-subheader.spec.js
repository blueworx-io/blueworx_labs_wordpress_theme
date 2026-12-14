import { test, expect, isPlaceholder, ADMIN_USER, ADMIN_PASS, login } from './helpers.js';

// Every BlueWorx screen opens with the same sub header: the screen's icon on the
// left, tabs with a purple underline on the one you are on, and a version badge
// and a help icon on the right — the way Spectra Blocks lays its own out.

const SCREENS = [
  ['Enhancements', '/wp-admin/admin.php?page=blueworx-labs-wordpress'],
  ['Edit Menu', '/wp-admin/admin.php?page=blueworx-edit-menu'],
  ['Plugin check', '/wp-admin/admin.php?page=blueworx-plugin-check'],
  ['Embedded controls', '/wp-admin/admin.php?page=blueworx-embedded'],
  ['System additions', '/wp-admin/admin.php?page=blueworx-additions'],
  ['Guides', '/wp-admin/admin.php?page=blueworx-guides'],
];

test.describe('the BlueWorx sub header', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );

  for (const [name, path] of SCREENS) {
    test(`${name} shows icon, tabs, badge and help`, async ({ page }) => {
      await page.setViewportSize({ width: 1440, height: 900 });
      await login(page);
      await page.goto(path);

      const head = page.locator('.bw-page > .bw-subhead');
      await expect(head).toHaveCount(1);

      // The icon sits on the left, before the tabs; badge and help after them.
      const icon = head.locator('.bw-subhead__icon');
      await expect(icon).toBeVisible();
      await expect(icon.locator('svg')).toHaveCount(1);

      const active = head.locator('.bw-tab.is-active');
      await expect(active).toHaveCount(1);
      await expect(active).toHaveAttribute('aria-current', 'page');

      const badge = head.locator('.bw-subhead__tools .bw-badge');
      await expect(badge).toHaveText(/^v\d+\.\d+\.\d+/);

      const help = head.locator('.bw-subhead__tools a[aria-label]');
      await expect(help).toBeVisible();
      await expect(help).toHaveAttribute('href', /page=blueworx-guides/);

      const placed = await page.evaluate(() => {
        const q = (s) => document.querySelector('.bw-subhead ' + s).getBoundingClientRect();
        const bar = document.querySelector('.bw-subhead').getBoundingClientRect();
        const active = document.querySelector('.bw-subhead .bw-tab.is-active');
        return {
          iconLeft: q('.bw-subhead__icon').left - bar.left,
          iconBeforeTabs: q('.bw-subhead__icon').right <= q('.bw-subhead__tabs').left + 1,
          toolsAfterTabs: q('.bw-subhead__tools').left >= q('.bw-subhead__tabs').right - 1,
          toolsFromRight: bar.right - q('.bw-subhead__tools').right,
          // The underline is the active tab's own bottom border, in the brand colour.
          underline: getComputedStyle(active).borderBottomColor,
          underlineWidth: getComputedStyle(active).borderBottomWidth,
          brand: getComputedStyle(document.querySelector('.bw-page')).getPropertyValue('--bw-brand').trim(),
          onTop: bar.top - document.querySelector('.bw-page').getBoundingClientRect().top <= 1,
        };
      });

      expect(placed.onTop, 'the sub header is the first thing in the screen').toBe(true);
      expect(placed.iconBeforeTabs).toBe(true);
      expect(placed.toolsAfterTabs).toBe(true);
      expect(placed.toolsFromRight, 'badge and help sit hard right, inside the gutter').toBeLessThanOrEqual(30);
      expect(placed.underlineWidth).toBe('2px');
      // #4F46E5, the design system's one accent.
      expect(placed.underline).toBe('rgb(79, 70, 229)');
      expect(placed.brand.toLowerCase()).toBe('#4f46e5');
    });
  }

  test('the tabs are the BlueWorx screens, and clicking one goes there', async ({ page }) => {
    await login(page);
    await page.goto(SCREENS[0][1]);

    const tabs = page.locator('.bw-subhead .bw-tab');
    await expect(tabs.first()).toHaveText('Enhancements');
    await expect(page.locator('.bw-subhead .bw-tab.is-active')).toHaveText('Enhancements');

    await page.locator('.bw-subhead .bw-tab', { hasText: 'Edit Menu' }).click();
    await expect(page).toHaveURL(/page=blueworx-edit-menu/);
    await expect(page.locator('.bw-subhead .bw-tab.is-active')).toHaveText('Edit Menu');
  });

  test('Enhancements keeps its sections and its saved settings', async ({ page }) => {
    await login(page);
    await page.goto(SCREENS[0][1]);

    // The section switcher is untouched by the sub header.
    const nav = page.locator('.bw-secnav__item');
    const count = await nav.count();
    expect(count).toBeGreaterThan(2);
    await nav.nth(1).click();
    await expect(nav.nth(1)).toHaveClass(/is-active/);

    // One form, with its nonce and every switch still in it: nothing was moved
    // out of the form to make room for the bar.
    await expect(page.locator('form.bw-page__form input[name="_wpnonce"]')).toHaveCount(1);
    expect(await page.locator('form.bw-page__form input[type="checkbox"]').count()).toBeGreaterThan(10);
  });

  test('Guides topic tabs still switch', async ({ page }) => {
    await login(page);
    await page.goto(SCREENS[5][1]);

    const topics = page.locator('[data-blueworx-guide-tabs] .bw-tab');
    expect(await topics.count()).toBeGreaterThan(1);
    await topics.nth(1).click();
    await expect(topics.nth(1)).toHaveClass(/is-active/);
  });

  test('on a phone the tabs scroll and the badge and help stay in reach', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await login(page);
    await page.goto(SCREENS[0][1]);

    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(overflow, 'the page scrolls sideways').toBeLessThanOrEqual(1);
    await expect(page.locator('.bw-subhead__tools a[aria-label]')).toBeVisible();
  });
});
