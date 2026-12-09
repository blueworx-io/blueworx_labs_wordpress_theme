/**
 * The page frame: the header and footer around every public page.
 *
 * With Site styles on, every page the theme draws gets the same header and
 * footer, on a desktop and on a phone. With it off, nothing is drawn, so a
 * site that has not chosen the theme's look sees no change. The store's own
 * pages serve their own document and never get the frame.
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
const HEADER_PATH = '/wp-admin/admin.php?page=blueworx-header';
const FOOTER_PATH = '/wp-admin/admin.php?page=blueworx-footer';
const PAGE = '/sample-page/';
const CHECKOUT = '/checkout-fixture/';
const DESKTOP = { width: 1440, height: 900 };
const PHONE = { width: 390, height: 844 };

async function switchSiteStyles(page, on) {
  await page.goto(SETTINGS_PATH);
  await setFeature(page, 'site_styles', on);
  await saveEnhancements(page);
}

/**
 * Fills in Theme > Header or Theme > Footer and saves.
 *
 * @param {import('@playwright/test').Page} page Playwright page.
 * @param {'header'|'footer'} part Which screen.
 * @param {Object<string, string|boolean>} values Selects and boxes by setting
 *   name; true or false ticks or clears a checkbox.
 */
async function saveFrame(page, part, values) {
  await page.goto(part === 'header' ? HEADER_PATH : FOOTER_PATH);
  for (const [key, value] of Object.entries(values)) {
    if (typeof value === 'boolean') {
      await page.locator(`input[name="blueworx_frame[${key}]"]`).setChecked(value);
    } else if (await page.locator(`select#blueworx_frame_${key}`).count()) {
      await page.selectOption(`#blueworx_frame_${key}`, value);
    } else {
      await page.fill(`#blueworx_frame_${key}`, value);
    }
  }
  await page.locator('.bw-savebar button[type="submit"]').click();
  await page.waitForLoadState('domcontentloaded');
  await expect(page.locator('.bw-notice').first()).toContainText('Saved');
}

test.describe('The page frame', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );

  test('every page gets the header and footer, on a desktop and on a phone', async ({ page, context }) => {
    test.setTimeout(240_000);
    await login(page);
    await page.goto(SETTINGS_PATH);
    const wasOn = await featureIsOn(page, 'site_styles');

    try {
      if (!wasOn) await switchSiteStyles(page, true);

      // Logged out, so the admin bar is not in the way of the sticky header.
      await context.clearCookies();
      await page.setViewportSize(DESKTOP);
      await page.goto(cacheBust(PAGE));

      await expect(page.locator('body')).toHaveClass(/blueworx-frame/);
      await expect(page.locator('.blueworx-skip')).toHaveAttribute('href', '#content');

      const header = page.locator('header.blueworx-header');
      await expect(header).toBeVisible();
      await expect(header.locator('.blueworx-brand')).toHaveAttribute('rel', 'home');
      const home = new URL('/', page.url()).href;
      await expect(header.locator('.blueworx-brand')).toHaveAttribute('href', home);

      // The menu: the site has none set, so its pages stand in, with the page
      // being read marked as current.
      const nav = header.locator('.blueworx-header__nav .blueworx-nav');
      await expect(nav).toBeVisible();
      await expect(nav.locator('.current-menu-item > a')).toHaveText('Sample Page');
      await expect(nav.locator('.current-menu-item > a')).toHaveAttribute('aria-current', 'page');
      // The store's pages are never offered as places to browse to.
      await expect(nav.locator('a[href*="checkout-fixture"]')).toHaveCount(0);

      // The phone menu is for phones.
      await expect(header.locator('.blueworx-menu')).toBeHidden();

      // The header is sticky at the top, and the footer carries the copyright.
      const box = await header.boundingBox();
      expect(box.y).toBeCloseTo(0, 0);
      const footer = page.locator('footer.blueworx-footer');
      await expect(footer).toBeVisible();
      await expect(footer.locator('.blueworx-footer__copyright')).toHaveText(
        new RegExp(`© ${new Date().getFullYear()} .+`)
      );
      await expect(footer.locator('.blueworx-footer__menu .blueworx-nav a', { hasText: 'Sample Page' })).toHaveCount(1);

      // A phone: the bar's menu folds into a drawer behind a button, which
      // opens, lists the same pages, and closes on Escape.
      await page.setViewportSize(PHONE);
      await page.goto(cacheBust(PAGE));
      await expect(page.locator('.blueworx-header__nav')).toBeHidden();
      const button = page.locator('.blueworx-menu__button');
      await expect(button).toBeVisible();
      await expect(button).toHaveAttribute('aria-expanded', 'false');
      await button.click();
      await expect(button).toHaveAttribute('aria-expanded', 'true');
      const drawer = page.locator('.blueworx-menu__drawer');
      await expect(drawer).toBeVisible();
      await expect(drawer.locator('.blueworx-nav a', { hasText: 'Sample Page' })).toBeVisible();
      await page.keyboard.press('Escape');
      await expect(drawer).toBeHidden();
      await expect(button).toHaveAttribute('aria-expanded', 'false');

      // Nothing pushes a phone sideways.
      const overflow = await page.evaluate(
        () => document.documentElement.scrollWidth - document.documentElement.clientWidth
      );
      expect(overflow).toBeLessThanOrEqual(0);

      // The checkout serves its own document: no frame around a payment page.
      await page.goto(cacheBust(CHECKOUT));
      await expect(page.locator('header.blueworx-header')).toHaveCount(0);
      await expect(page.locator('footer.blueworx-footer')).toHaveCount(0);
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

  test('the bold header and the big logo footer, set on Theme > Header and Theme > Footer', async ({ page, context }) => {
    test.setTimeout(240_000);
    await login(page);
    await page.goto(SETTINGS_PATH);
    const wasOn = await featureIsOn(page, 'site_styles');

    try {
      if (!wasOn) await switchSiteStyles(page, true);

      // Both screens are listed under Theme.
      const themeMenu = page.locator('#toplevel_page_blueworx-theme');
      await expect(themeMenu.locator('a[href$="page=blueworx-header"]')).toHaveCount(1);
      await expect(themeMenu.locator('a[href$="page=blueworx-footer"]')).toHaveCount(1);

      await saveFrame(page, 'header', {
        header: 'bold',
        header_photo: 'home',
        button_label: 'Book now',
        button_url: 'https://example.com/book',
      });
      await saveFrame(page, 'footer', { footer: 'logo' });

      // The screens show what was saved.
      await page.goto(HEADER_PATH);
      await expect(page.locator('#blueworx_frame_header')).toHaveValue('bold');
      await expect(page.locator('#blueworx_frame_button_label')).toHaveValue('Book now');

      await context.clearCookies();
      await page.setViewportSize(DESKTOP);

      // The home page: the header lies over the top of the page, see-through,
      // and the page's own top space is gone so its photo reaches the top.
      await page.goto(cacheBust('/'));
      const header = page.locator('header.blueworx-header');
      await expect(header).toHaveClass(/blueworx-header--bold/);
      await expect(header).toHaveClass(/blueworx-header--photo/);
      await expect(page.locator('body')).toHaveClass(/blueworx-header-over-photo/);
      expect(await header.evaluate((el) => getComputedStyle(el).position)).toBe('absolute');
      expect(await page.locator('main#content').evaluate((el) => getComputedStyle(el).paddingTop)).toBe('0px');
      const link = header.locator('.blueworx-header__nav .blueworx-nav__list > li > a').first();
      expect(await link.evaluate((el) => getComputedStyle(el).color)).toBe('rgb(255, 255, 255)');
      const button = header.locator('.blueworx-header__actions > .blueworx-btn--primary');
      await expect(button).toHaveText('Book now');
      await expect(button).toHaveAttribute('href', 'https://example.com/book');

      // Any other page: the same bold header as a solid bar, in its place.
      await page.goto(cacheBust(PAGE));
      await expect(header).toHaveClass(/blueworx-header--bold/);
      await expect(header).not.toHaveClass(/blueworx-header--photo/);
      await expect(page.locator('body')).not.toHaveClass(/blueworx-header-over-photo/);
      expect(await header.evaluate((el) => getComputedStyle(el).position)).toBe('sticky');
      expect(await link.evaluate((el) => getComputedStyle(el).textTransform)).toBe('uppercase');

      // The footer: the logo band, one line under a rule, no menus.
      const footer = page.locator('footer.blueworx-footer');
      await expect(footer).toHaveClass(/blueworx-footer--logo/);
      await expect(footer.locator('.blueworx-footer__logo .blueworx-brand')).toHaveAttribute('rel', 'home');
      await expect(footer.locator('.blueworx-footer__copyright')).toHaveText(
        new RegExp(`© ${new Date().getFullYear()} .+\\. All rights reserved\\.`)
      );
      await expect(footer.locator('.blueworx-footer__credit')).toHaveAttribute('href', 'https://blueworx.io/');
      await expect(footer.locator('.blueworx-footer__menu')).toHaveCount(0);

      // The credit can be switched off.
      await login(page);
      await saveFrame(page, 'footer', { credit: false });
      await context.clearCookies();
      await page.goto(cacheBust(PAGE));
      await expect(footer.locator('.blueworx-footer__credit')).toHaveCount(0);

      // A phone: the menu button is a plain button, not a boxed panel.
      await page.setViewportSize(PHONE);
      await page.goto(cacheBust('/'));
      const menu = page.locator('.blueworx-menu');
      await expect(menu).toBeVisible();
      expect(await menu.evaluate((el) => getComputedStyle(el).paddingTop)).toBe('0px');
      await page.locator('.blueworx-menu__button').click();
      await expect(page.locator('.blueworx-menu__drawer .blueworx-nav')).toBeVisible();
      const overflow = await page.evaluate(
        () => document.documentElement.scrollWidth - document.documentElement.clientWidth
      );
      expect(overflow).toBeLessThanOrEqual(0);
    } finally {
      await restoreAll([
        [
          'layouts',
          async () => {
            await login(page);
            await saveFrame(page, 'header', { header: 'standard', header_photo: 'never', button_label: '', button_url: '' });
            await saveFrame(page, 'footer', { footer: 'standard', credit: true });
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

  test('with Site styles off, no header or footer is drawn', async ({ page, context }) => {
    test.setTimeout(240_000);
    await login(page);
    await page.goto(SETTINGS_PATH);
    const wasOn = await featureIsOn(page, 'site_styles');

    try {
      if (wasOn) await switchSiteStyles(page, false);

      await context.clearCookies();
      await page.goto(cacheBust(PAGE));
      await expect(page.locator('main#content')).toBeVisible();
      await expect(page.locator('header.blueworx-header')).toHaveCount(0);
      await expect(page.locator('footer.blueworx-footer')).toHaveCount(0);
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
