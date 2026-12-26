import { test, expect, isPlaceholder, ADMIN_USER, ADMIN_PASS, login } from './helpers.js';

/**
 * The bottom bar on a phone (includes/admin-mobile-bar.php).
 *
 * SureForms | SureRank | Dashboard | Guides | Support access, icons only, in
 * that order. An item whose plugin is not running is left out, so the order is
 * checked on whichever of them are there.
 */

const ORDER = ['sureforms_menu', 'surerank', 'index.php', 'blueworx-guides', 'blueworx-support'];
const PHONE = { width: 372, height: 800 };
const DESKTOP = { width: 1280, height: 800 };
const BAR = '[data-testid="bw-mobilebar"]';

test.describe('the bottom bar on a phone', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );

  test('a desktop never shows it', async ({ page }) => {
    await page.setViewportSize(DESKTOP);
    await login(page);
    await page.goto('/wp-admin/index.php');

    await expect(page.locator(BAR)).toBeHidden();
  });

  test('a phone shows it: icons only, named, in order, and only for what is there', async ({ page }) => {
    await page.setViewportSize(PHONE);
    await login(page);
    await page.goto('/wp-admin/index.php');

    const bar = page.locator(BAR);
    await expect(bar).toBeVisible();

    const items = await bar.locator('[data-bw-mobilebar-item]').evaluateAll((links) =>
      links.map((a) => ({
        slug: a.getAttribute('data-bw-mobilebar-item'),
        label: a.getAttribute('aria-label'),
        text: a.innerText.trim(),
        icon: !!a.querySelector('.blueworx-mobilebar__glyph'),
        href: a.getAttribute('href'),
      }))
    );

    const slugs = items.map((item) => item.slug);

    // Dashboard, Guides and Support access are the theme's own and always
    // there for an administrator.
    for (const slug of ['index.php', 'blueworx-guides', 'blueworx-support']) {
      expect(slugs, `${slug} is missing`).toContain(slug);
    }

    // Whatever is there is in the order asked for, and nothing else is.
    expect(slugs).toEqual(ORDER.filter((slug) => slugs.includes(slug)));

    for (const item of items) {
      expect(item.label, `${item.slug} has no name`).toBeTruthy();
      expect(item.text, `${item.slug} shows words, not just an icon`).toBe('');
      expect(item.icon, `${item.slug} has no icon`).toBe(true);
    }

    // A plugin's item is there exactly when its row is in the sidebar.
    for (const slug of ['sureforms_menu', 'surerank']) {
      const inSidebar = (await page.locator(`#adminmenu a[href="admin.php?page=${slug}"].menu-top`).count()) > 0;
      expect(slugs.includes(slug), `${slug} is in the sidebar (${inSidebar}) but not the bar, or the other way round`).toBe(inSidebar);
    }

    // The Dashboard is the screen we are on.
    const dashboard = bar.locator('[data-bw-mobilebar-item="index.php"]');
    await expect(dashboard).toHaveAttribute('aria-current', 'page');
    await expect(dashboard).toHaveClass(/is-active/);
    await expect(bar.locator('[aria-current="page"]')).toHaveCount(1);
  });

  test('choosing an item opens it and marks it as the current one', async ({ page }) => {
    await page.setViewportSize(PHONE);
    await login(page);
    await page.goto('/wp-admin/index.php');

    await page.locator(`${BAR} [data-bw-mobilebar-item="blueworx-guides"]`).click();
    await expect(page).toHaveURL(/page=blueworx-guides/);

    const guides = page.locator(`${BAR} [data-bw-mobilebar-item="blueworx-guides"]`);
    await expect(guides).toHaveAttribute('aria-current', 'page');
    await expect(page.locator(`${BAR} [data-bw-mobilebar-item="index.php"]`)).not.toHaveAttribute(
      'aria-current',
      'page'
    );
  });

  test('nothing on the page ends up hidden behind it', async ({ page }) => {
    await page.setViewportSize(PHONE);
    await login(page);

    for (const url of ['/wp-admin/admin.php?page=blueworx-guides', '/wp-admin/index.php']) {
      await page.goto(url);
      await expect(page.locator(BAR)).toBeVisible();

      const clear = await page.evaluate(async () => {
        window.scrollTo(0, document.documentElement.scrollHeight);
        await new Promise((resolve) => setTimeout(resolve, 50));

        const bar = document.querySelector('[data-testid="bw-mobilebar"]').getBoundingClientRect();
        const content = document.getElementById('wpbody-content');
        let bottom = 0;

        for (const el of content.querySelectorAll('*')) {
          const rect = el.getBoundingClientRect();
          const style = getComputedStyle(el);

          if (rect.height > 0 && style.position !== 'fixed' && style.visibility !== 'hidden') {
            bottom = Math.max(bottom, rect.bottom);
          }
        }

        return { bottom, barTop: bar.top };
      });

      expect(clear.bottom, `${url}: the foot of the page is under the bar`).toBeLessThanOrEqual(clear.barTop + 1);
    }
  });
});
