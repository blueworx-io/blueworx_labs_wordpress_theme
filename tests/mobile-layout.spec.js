import { test, expect, isPlaceholder, ADMIN_USER, ADMIN_PASS, login } from './helpers.js';

/**
 * Every screen the plugin renders from the design system.
 *
 * All four share one layout wrapper, so a layout bug in that wrapper is a bug
 * on all four at once — which is how the section nav kept a 220px column on a
 * phone and squeezed the panels beside it down to about 76px.
 */
const SCREENS = [
  ['/wp-admin/admin.php?page=blueworx-labs-wordpress', 'Enhancements'],
  ['/wp-admin/admin.php?page=blueworx-guides', 'Guides'],
  ['/wp-admin/admin.php?page=blueworx-cache', 'Cache'],
  ['/wp-admin/admin.php?page=blueworx-edit-menu', 'Edit Menu'],
];

/** A small phone, a large phone, and the last width before the desktop layout. */
const WIDTHS = [390, 430, 782];

test.describe('the screens fit on a phone', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );

  test('nothing pushes the page sideways at any phone width', async ({ page }) => {
    test.slow();

    await login(page);

    for (const width of WIDTHS) {
      await page.setViewportSize({ width, height: 844 });

      for (const [url, name] of SCREENS) {
        await page.goto(url);

        // A horizontally scrolling admin screen is the whole of what "mobile
        // does not work" means in practice: the save bar drifts off to the
        // right, and half the controls go with it.
        const overflow = await page.evaluate(() => {
          const root = document.documentElement;
          return root.scrollWidth - root.clientWidth;
        });

        expect(overflow, `${name} scrolls sideways at ${width}px`).toBeLessThanOrEqual(1);
      }
    }
  });

  test('a wide tab strip scrolls inside itself rather than stretching the page', async ({
    page,
  }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await login(page);
    await page.goto('/wp-admin/admin.php?page=blueworx-guides');

    // The Guides topics, which are the sub header's tabs since the Pastel review.
    const tabs = page.locator('[data-blueworx-guide-tabs]');
    await expect(tabs).toBeVisible();

    // The strip is allowed to be wider than the screen — that is what its own
    // overflow is for. What it may not do is make its container wider, which
    // is what happens if the layout lets a flex child size to its content.
    const fits = await tabs.evaluate((el) => el.clientWidth <= document.documentElement.clientWidth);

    expect(fits, 'the tab strip is wider than the screen').toBe(true);
  });

  test('nothing is cut off at the right edge, on our screens or the WordPress ones', async ({
    page,
  }) => {
    test.slow();

    await page.setViewportSize({ width: 390, height: 844 });
    await login(page);

    // The admin shell clips anything wider than the screen, so the page-level
    // check above reads zero even when a control is sliced off. Look at the
    // controls themselves instead.
    const SCREENS_TO_CHECK = [
      ['/wp-admin/index.php', 'Dashboard'],
      ['/wp-admin/admin.php?page=blueworx-labs-wordpress', 'Enhancements'],
      ['/wp-admin/admin.php?page=blueworx-plugin-check', 'Plugin check'],
      ['/wp-admin/admin.php?page=blueworx-design', 'Design'],
      ['/wp-admin/edit.php?post_type=page', 'Pages list'],
      ['/wp-admin/users.php', 'Users list'],
      ['/wp-admin/plugins.php', 'Plugins list'],
      ['/wp-admin/profile.php', 'Profile'],
    ];

    for (const [url, name] of SCREENS_TO_CHECK) {
      await page.goto(url);

      const cutOff = await page.evaluate(() => {
        const width = window.innerWidth;
        const found = [];

        for (const el of document.querySelectorAll('#wpbody-content *')) {
          const style = getComputedStyle(el);
          if (style.display === 'none' || style.visibility === 'hidden' || style.position === 'fixed') {
            continue;
          }

          const rect = el.getBoundingClientRect();
          // Zero-size elements, and the off-screen text WordPress hides on purpose.
          if (!rect.width || !rect.height || rect.left < -1000) {
            continue;
          }
          if (rect.right <= width + 1 && rect.left >= -1) {
            continue;
          }

          // Inside a box that scrolls on its own (a wide table, the tab strip)
          // is allowed to be wider than the screen.
          let scrolls = false;
          for (let a = el.parentElement; a && a.id !== 'wpbody-content'; a = a.parentElement) {
            const overflow = getComputedStyle(a).overflowX;
            if (overflow === 'auto' || overflow === 'scroll') {
              scrolls = true;
              break;
            }
          }

          if (!scrolls) {
            found.push(el.tagName.toLowerCase() + (el.className ? '.' + String(el.className).trim().split(/\s+/)[0] : ''));
          }
        }

        return found.slice(0, 5);
      });

      expect(cutOff, `${name} has content past the edge of a 390px screen`).toEqual([]);
    }
  });

  test('the top row of list controls stays hidden on a phone, as WordPress has it', async ({
    page,
  }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await login(page);

    for (const url of ['/wp-admin/users.php', '/wp-admin/edit.php?post_type=page']) {
      await page.goto(url);

      const display = await page.evaluate(() => ({
        top: [...document.querySelectorAll('.tablenav.top .actions')].map(
          (el) => getComputedStyle(el).display
        ),
        bottom: [...document.querySelectorAll('.tablenav.bottom .actions')].map(
          (el) => getComputedStyle(el).display
        ),
      }));

      // Core hides the top row on a phone; the wrapping rules must not bring it back.
      expect(display.top.length, `${url} has a top row`).toBeGreaterThan(0);
      expect(display.top.every((d) => d === 'none'), `${url} top row: ${display.top}`).toBe(true);
      expect(display.bottom.every((d) => d !== 'none'), `${url} bottom row: ${display.bottom}`).toBe(true);
    }
  });

  test('a shut menu drawer casts no shadow and cannot be tabbed into', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await login(page);
    await page.goto('/wp-admin/admin.php?page=blueworx-labs-wordpress');
    await expect(page.locator('html.bw-drawer-ready')).toHaveCount(1);

    const shut = await page.locator('#adminmenumain').evaluate((el) => {
      const style = getComputedStyle(el);
      return { visibility: style.visibility, shadow: style.boxShadow };
    });

    // The drawer is parked off-screen, but its shadow reaches 50px past its own
    // edge: left on, it smears down the left of every phone screen.
    expect(shut.visibility).toBe('hidden');
    expect(shut.shadow).toBe('none');

    await page.locator('[data-blueworx-drawer-toggle]').click();
    await expect(page.locator('#adminmenumain')).toBeVisible();
  });
});
