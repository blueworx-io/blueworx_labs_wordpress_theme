import { test, expect, isPlaceholder, ADMIN_USER, ADMIN_PASS, login } from './helpers.js';

/**
 * The top bar after the Pastel review.
 *
 * BlueWorx screens no longer open with a header band: the top bar names the
 * screen, and what the header carried — who can open the screen, its own
 * buttons and badges, the Guides sections — sits in the bar instead. On a phone
 * the bar has no room for them, so they stay in a compact row at the top of the
 * page. The bar itself was tidied too: the screen's name is the size of the
 * site's name beside it, View Site is an icon on a phone, Screen Options hangs
 * from the bar on a phone, and the brand block says Enhance.
 */

const DESKTOP = { width: 1690, height: 713 };
const PHONE = { width: 372, height: 668 };

const ENHANCEMENTS = '/wp-admin/admin.php?page=blueworx-labs-wordpress';
const GUIDES = '/wp-admin/admin.php?page=blueworx-guides';
const EDIT_MENU = '/wp-admin/admin.php?page=blueworx-edit-menu';

test.describe('top bar after the Pastel review', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );

  test('the screen name is the same size as the site name', async ({ page }) => {
    await page.setViewportSize(DESKTOP);
    await login(page);
    await page.goto('/wp-admin/index.php');

    const sizes = await page.evaluate(() => ({
      crumb: getComputedStyle(document.querySelector('.bw-topbar-crumb')).fontSize,
      here: getComputedStyle(document.querySelector('.bw-topbar-here')).fontSize,
    }));

    expect(sizes.here).toBe(sizes.crumb);
  });

  test('the brand block says Enhance', async ({ page }) => {
    await page.setViewportSize(DESKTOP);
    await login(page);
    await page.goto('/wp-admin/index.php');

    await expect(page.locator('.bw-brand-sub')).toHaveText('Enhance');
  });

  test('BlueWorx screens have no header band, only a hidden heading', async ({ page }) => {
    await page.setViewportSize(DESKTOP);
    await login(page);

    for (const url of [ENHANCEMENTS, GUIDES, EDIT_MENU]) {
      await page.goto(url);

      await expect(page.locator('.bw-pagehead')).toHaveCount(0);
      await expect(page.locator('.bw-pagehead__lede')).toHaveCount(0);
      // A screen reader still lands on the screen's name.
      await expect(page.locator('h1.bw-page__title')).toHaveCount(1);
      await expect(page.locator('h1.bw-page__title')).toHaveClass(/screen-reader-text/);
    }
  });

  test('page access is a control in the top bar that lists the roles', async ({ page }) => {
    await page.setViewportSize(DESKTOP);
    await login(page);
    await page.goto(GUIDES);

    const access = page.locator('.bw-topbar [data-bw-access]');
    await expect(access).toHaveCount(1);
    await expect(access.locator('.bw-access__panel')).toBeHidden();

    await access.locator('summary').click();
    const panel = access.locator('.bw-access__panel');
    await expect(panel).toBeVisible();
    await expect(panel).toContainText('Who can open this screen');
    await expect(panel.locator('.bw-rolepill', { hasText: 'Administrator' })).toBeVisible();

    // The panel stays on the screen.
    const box = await panel.boundingBox();
    expect(box.x).toBeGreaterThanOrEqual(0);
    expect(box.x + box.width).toBeLessThanOrEqual(DESKTOP.width);

    // Escape closes it, as the other menus do.
    await page.keyboard.press('Escape');
    await expect(panel).toBeHidden();

    // Opened again, a click elsewhere closes it.
    await access.locator('summary').click();
    await expect(panel).toBeVisible();
    await page.locator('.bw-topbar-crumb').first().click();
    await expect(panel).toBeHidden();
  });

  test('no page access control on a WordPress screen', async ({ page }) => {
    await page.setViewportSize(DESKTOP);
    await login(page);
    await page.goto('/wp-admin/edit.php');

    await expect(page.locator('[data-bw-access]')).toHaveCount(0);
  });

  test('the screen buttons move up into the top bar', async ({ page }) => {
    await page.setViewportSize(DESKTOP);
    await login(page);

    await page.goto(ENHANCEMENTS);
    const guides = page.locator('.bw-topbar').getByRole('link', { name: 'Read the guides' });
    await expect(guides).toBeVisible();

    // Compact: the small control height, not the page's full-size button.
    const height = await guides.evaluate((el) => el.getBoundingClientRect().height);
    expect(height).toBeLessThanOrEqual(34);

    // The row they were printed in is not on screen at this width.
    await expect(page.locator('.bw-pagebar')).toBeHidden();

    await page.goto(EDIT_MENU);
    await expect(page.locator('.bw-topbar').getByRole('link', { name: 'Reset to WordPress order' })).toBeVisible();
  });

  test('the Guides sections sit in the top bar', async ({ page }) => {
    await page.setViewportSize(DESKTOP);
    await login(page);
    await page.goto(GUIDES);

    const sections = page.locator('.bw-topbar [data-blueworx-guide-products]');
    await expect(sections).toBeVisible();
    await expect(sections.locator('.bw-prodtab.is-active')).toBeVisible();

    // Inside the bar's own height.
    const bar = await page.locator('.bw-topbar').boundingBox();
    const box = await sections.boundingBox();
    expect(box.y).toBeGreaterThanOrEqual(bar.y);
    expect(box.y + box.height).toBeLessThanOrEqual(bar.y + bar.height);
  });

  test('the Guides sub header carries the topics, and there is no second tab row', async ({ page }) => {
    await page.setViewportSize(DESKTOP);
    await login(page);
    await page.goto(GUIDES);

    const tabs = page.locator('.bw-subhead__tabs[data-blueworx-guide-tabs] .bw-tab');
    expect(await tabs.count()).toBeGreaterThan(1);
    await expect(tabs.first()).toHaveAttribute('data-blueworx-guide-tab', /.+/);
    await expect(page.locator('.bw-subhead__tabs .bw-tab', { hasText: /^Guides$/ })).toHaveCount(0);

    // One tab list only: the separate topic row under the header is gone.
    await expect(page.locator('[data-blueworx-guide-tabs]')).toHaveCount(1);
    await expect(page.locator('.bw-guidebar')).toHaveCount(0);

    // Switching topic still swaps the cards without a page load.
    const second = tabs.nth(1);
    const topic = await second.getAttribute('data-blueworx-guide-tab');
    await page.evaluate(() => {
      window.__bwSamePage = true;
    });
    await second.click();
    await expect(second).toHaveClass(/is-active/);
    await expect(page.locator(`[data-blueworx-guide-panel="${topic}"]`)).toBeVisible();
    expect(await page.evaluate(() => window.__bwSamePage)).toBe(true);
  });

  test('on a phone the controls stay in a row at the top of the page', async ({ page }) => {
    await page.setViewportSize(PHONE);
    await login(page);
    await page.goto(ENHANCEMENTS);

    const row = page.locator('.bw-pagebar');
    await expect(row).toBeVisible();
    await expect(row.locator('[data-bw-access]')).toBeVisible();
    await expect(row.getByRole('link', { name: 'Read the guides' })).toBeVisible();
    await expect(page.locator('.bw-topbar [data-bw-access]')).toHaveCount(0);

    // Nothing pushes the page sideways.
    const wide = await page.evaluate(() => document.documentElement.scrollWidth);
    expect(wide).toBeLessThanOrEqual(PHONE.width);
  });

  test('View Site is an icon alone on a phone, and keeps its name', async ({ page }) => {
    await page.setViewportSize(PHONE);
    await login(page);
    await page.goto('/wp-admin/index.php');

    const site = page.locator('.bw-topbar-site');
    await expect(site).toBeVisible();

    const box = await site.boundingBox();
    expect(box.width).toBeLessThanOrEqual(40);

    // The word is not drawn, but a screen reader still hears it.
    const label = site.locator('.bw-topbar-site__label');
    const drawn = await label.evaluate((el) => el.getBoundingClientRect().width);
    expect(drawn).toBeLessThanOrEqual(1);
    await expect(page.getByRole('link', { name: /View Site/ })).toHaveCount(1);
  });

  test('the screen name is smaller on a phone than the old title', async ({ page }) => {
    await page.setViewportSize(PHONE);
    await login(page);
    await page.goto('/wp-admin/index.php');

    const size = await page.locator('.bw-topbar-here').evaluate((el) => parseFloat(getComputedStyle(el).fontSize));

    // It was the 18px heading size; now it is body text.
    expect(size).toBeLessThanOrEqual(14);
  });

  test('Screen Options hangs from the bar on a phone', async ({ page }) => {
    await page.setViewportSize(PHONE);
    await login(page);
    await page.goto('/wp-admin/index.php');

    const links = page.locator('#screen-meta-links');
    await expect(links).toBeVisible();

    const bar = await page.locator('.bw-topbar').boundingBox();
    const box = await links.boundingBox();

    expect(Math.abs(box.y - (bar.y + bar.height))).toBeLessThanOrEqual(2);
  });
});

test.describe('plugin headers are not covered by the top bar', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );

  test('a plugin that zeroes #wpcontent padding still sits below the bar', async ({ page }) => {
    await page.setViewportSize(DESKTOP);
    await login(page);
    await page.goto('/wp-admin/edit.php');

    // What SureForms does on its own screens: a class-and-id rule clearing
    // #wpcontent's padding, meant for the left gutter.
    await page.evaluate(() => {
      document.body.classList.add('bw-test-flush');
      const style = document.createElement('style');
      style.textContent = '.bw-test-flush #wpcontent { padding: 0; }';
      document.head.appendChild(style);
    });

    const bar = await page.locator('.bw-topbar').boundingBox();
    const body = await page.locator('#wpbody').boundingBox();

    expect(body.y).toBeGreaterThanOrEqual(bar.y + bar.height - 1);
  });

  test('SureForms keeps its own menu in view', async ({ page }) => {
    test.slow();
    await page.setViewportSize(DESKTOP);
    await login(page);
    const response = await page.goto('/wp-admin/admin.php?page=sureforms_forms', { timeout: 120000 });

    test.skip(!response || 200 !== response.status() || !(await page.locator('#srfm-forms-root').count()), 'SureForms is not active on this site.');

    const bar = await page.locator('.bw-topbar').boundingBox();
    const root = await page.locator('#srfm-forms-root').boundingBox();

    expect(root.y).toBeGreaterThanOrEqual(bar.y + bar.height - 1);
  });
});
