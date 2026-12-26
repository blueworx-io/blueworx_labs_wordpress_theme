/**
 * Functions with a page of their own.
 *
 * Support access, Connect Claude, Tracking codes, Translation and Email logs each
 * have their own row in the admin menu, rather than sitting under BlueWorx or
 * Theme. The Google speed check is listed under BlueWorx. They are still switched on and off from
 * BlueWorx > Enhancements. The pages' own contents are covered by the spec of
 * each function; this covers where they live and how the switch relates.
 */

import {
  test,
  expect,
  isPlaceholder,
  ADMIN_USER,
  ADMIN_PASS,
  login,
  setFeature,
  featureIsOn,
  saveEnhancements,
  restoreAll,
  openSectionFor,
} from './helpers.js';

const ENHANCEMENTS = '/wp-admin/admin.php?page=blueworx-labs-wordpress';

test.describe('Functions with a page of their own', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );

  test('Support access has a row of its own in Site, and the Google speed check is listed under BlueWorx', async ({ page }) => {
    await login(page);
    await page.goto(ENHANCEMENTS);

    // The speed check starts switched off, and has a row only while it is on.
    await openSectionFor(page, 'pagespeed');
    const speedWasOn = await featureIsOn(page, 'pagespeed');

    await restoreAll([
      [
        'check the rows',
        async () => {
          if (!speedWasOn) {
            await setFeature(page, 'pagespeed', true);
            await saveEnhancements(page);
          }

          // Support access: its own row, under the Site heading, not BlueWorx.
          await expect(page.locator('#adminmenu > li > a[href$="page=blueworx-support"]')).toHaveCount(1);
          await expect(page.locator('#toplevel_page_blueworx-labs-wordpress .wp-submenu a[href$="page=blueworx-support"]')).toHaveCount(0);
          const support = await page.evaluate(() => {
            const rows = Array.from(document.querySelectorAll('#adminmenu > li.menu-top'));
            const at = rows.findIndex((li) => li.id === 'toplevel_page_blueworx-support');
            const heading = rows
              .slice(0, at + 1)
              .reverse()
              .find((li) => li.classList.contains('bw-group-start'));
            return heading ? getComputedStyle(heading, '::before').content : '';
          });
          expect(support.toUpperCase()).toContain('SITE');

          // The speed check: under BlueWorx, and no row of its own.
          await expect(page.locator('#toplevel_page_blueworx-labs-wordpress .wp-submenu a[href$="page=blueworx-speed-check"]')).toHaveCount(1);
          await expect(page.locator('#adminmenu > li > a[href$="page=blueworx-speed-check"]')).toHaveCount(0);

          // Its page opens under BlueWorx, with the screen's own design.
          await page.goto('/wp-admin/admin.php?page=blueworx-speed-check');
          await expect(page.locator('#toplevel_page_blueworx-labs-wordpress')).toHaveClass(/wp-has-current-submenu/);
          await expect(page.getByRole('heading', { name: 'Google speed check', level: 1 })).toBeVisible();

          // Email logs left the Theme menu.
          await expect(page.locator('#toplevel_page_blueworx-theme .wp-submenu a[href$="page=blueworx-email-log"]')).toHaveCount(0);
        },
      ],
      [
        'restore',
        async () => {
          await page.goto(ENHANCEMENTS);
          await setFeature(page, 'pagespeed', speedWasOn);
          await saveEnhancements(page);
        },
      ],
    ]);
  });

  test('switched off, a function has no row, its page still explains itself, and Enhancements switches it back on', async ({ page }) => {
    await login(page);
    await page.goto(ENHANCEMENTS);
    await openSectionFor(page, 'translate');
    await setFeature(page, 'translate', false);
    await page.getByRole('button', { name: 'Save Changes', exact: true }).click();
    await expect(page.locator('.bw-notice--success').first()).toContainText('Settings saved');

    await expect(page.locator('#adminmenu a[href$="page=blueworx-translation"]')).toHaveCount(0);

    await page.goto('/wp-admin/admin.php?page=blueworx-translation');
    await expect(page.getByRole('heading', { name: 'Translation', level: 1 })).toBeVisible();
    await expect(page.locator('.bw-notice').first()).toContainText('switched off');
    await expect(page.locator('[data-blueworx-detail="translate"] select[name="blueworx_translate_position"]')).toHaveCount(1);

    // The switch is on Enhancements.
    await page.goto(ENHANCEMENTS);
    await openSectionFor(page, 'translate');
    await expect(page.locator('input.blueworx-feature-toggle[data-blueworx-feature="translate"]')).not.toBeChecked();
  });

  test('saving Enhancements leaves the Translation settings as they were', async ({ page }) => {
    await login(page);
    await page.goto('/wp-admin/admin.php?page=blueworx-translation');
    await page.locator('select[name="blueworx_translate_position"]').selectOption('top-left');
    await page.getByRole('button', { name: 'Save Changes', exact: true }).click();
    await expect(page.locator('.bw-notice--success').first()).toContainText('Settings saved');

    try {
      // Save the Enhancements screen, which no longer carries those fields.
      await page.goto(ENHANCEMENTS);
      await page.getByRole('button', { name: 'Save Changes', exact: true }).click();
      await expect(page.locator('.bw-notice--success').first()).toContainText('Settings saved');

      await page.goto('/wp-admin/admin.php?page=blueworx-translation');
      await expect(page.locator('select[name="blueworx_translate_position"]')).toHaveValue('top-left');
    } finally {
      await page.goto('/wp-admin/admin.php?page=blueworx-translation');
      await page.locator('select[name="blueworx_translate_position"]').selectOption('bottom-right');
      await page.getByRole('button', { name: 'Save Changes', exact: true }).click();
    }
  });

  test('Connect Claude opens the Claude changelog', async ({ page }) => {
    await login(page);
    await page.goto('/wp-admin/admin.php?page=blueworx-mcp');
    await page.getByRole('link', { name: 'Claude changelog' }).click();
    await expect(page).toHaveURL(/page=blueworx-mcp-changelog/);
    await expect(page.getByRole('heading', { name: 'Claude changelog', level: 1 })).toBeVisible();
  });

  test("Support access draws the sidebar's own line icon, the same size as the rest", async ({ page }) => {
    await login(page);
    await page.goto('/wp-admin/index.php');

    const icons = await page.evaluate(() => {
      const read = (id) => {
        const slot = document.querySelector(`#${id} .wp-menu-image`);
        const svg = slot && slot.querySelector('svg.bw-menu-icon');
        return {
          svg: Boolean(svg),
          width: svg ? svg.getBoundingClientRect().width : 0,
          height: svg ? svg.getBoundingClientRect().height : 0,
          dashicon: slot ? /dashicons-(?!before)/.test(slot.className) : true,
          glyph: slot ? getComputedStyle(slot, '::before').content : '',
        };
      };
      return { dashboard: read('menu-dashboard'), support: read('toplevel_page_blueworx-support') };
    });

    // bot-minus, not the dashicon life ring.
    await expect(page.locator('#toplevel_page_blueworx-support svg.bw-menu-icon path[d="M22 19h-6"]')).toHaveCount(1);
    expect(icons.support.svg).toBe(true);
    expect(icons.support.dashicon).toBe(false);
    expect(['none', 'normal', '""']).toContain(icons.support.glyph);
    expect(icons.support.width).toBe(icons.dashboard.width);
    expect(icons.support.height).toBe(icons.dashboard.height);
  });
});
