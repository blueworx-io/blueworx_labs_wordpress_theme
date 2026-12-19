/**
 * The admin on a phone.
 *
 * WordPress's own lists and edit screens, and every BlueWorx screen, fit a
 * phone: the page never scrolls sideways, and nothing runs off the right edge
 * unless it sits in a strip or table made to scroll by itself.
 */

import { test, expect, isPlaceholder, ADMIN_USER, ADMIN_PASS, login } from './helpers.js';

const SCREENS = [
  'index.php',
  'edit.php',
  'edit.php?post_type=page',
  'upload.php?mode=list',
  'users.php',
  'plugins.php',
  'options-general.php',
  'profile.php',
  'admin.php?page=blueworx-labs-wordpress',
  'admin.php?page=blueworx-edit-menu',
  'admin.php?page=blueworx-plugin-check',
  'admin.php?page=blueworx-embedded',
  'admin.php?page=blueworx-additions',
  'admin.php?page=blueworx-design',
  'admin.php?page=blueworx-design-system',
  'admin.php?page=blueworx-guides',
  'admin.php?page=blueworx-support',
  'admin.php?page=blueworx-mcp',
];

test.describe('the admin on a phone', () => {
  test.skip(isPlaceholder || !ADMIN_USER || !ADMIN_PASS, 'No site credentials are set.');

  test('every screen fits, with nothing off the right edge', async ({ page }) => {
    test.setTimeout(300_000);
    await page.setViewportSize({ width: 390, height: 844 });
    await login(page);

    for (const screen of SCREENS) {
      await page.goto(`/wp-admin/${screen}`);
      const found = await page.evaluate(() => {
        const width = document.documentElement.clientWidth;
        const scrolls = (el) => {
          for (let up = el.parentElement; up && up.id !== 'wpbody-content'; up = up.parentElement) {
            if (/auto|scroll|hidden|clip/.test(getComputedStyle(up).overflowX)) return true;
          }
          return false;
        };
        const off = [...document.querySelectorAll('#wpbody-content *')].filter((el) => {
          const box = el.getBoundingClientRect();
          return box.width > 1 && box.height > 1 && box.left < width && box.right > width + 1 && !scrolls(el);
        });
        const head = document.querySelector('.bw-pagehead');
        const parts = head ? [...head.children].map((el) => el.getBoundingClientRect()).filter((box) => box.height) : [];
        // The room a part takes beyond what is in it.
        const empty = head ? [...head.children].map((el) => {
          const last = [...el.children].reduce((low, child) => Math.max(low, child.getBoundingClientRect().bottom), 0);
          return last ? Math.round(el.getBoundingClientRect().bottom - last) : 0;
        }) : [];
        return {
          sideways: document.documentElement.scrollWidth > width,
          off: off.slice(0, 3).map((el) => `${el.tagName.toLowerCase()}.${String(el.className.baseVal ?? el.className).trim().split(/\s+/)[0]}`),
          gap: Math.max(0, ...empty, ...parts.slice(1).map((box, i) => Math.round(box.top - parts[i].bottom))),
        };
      });
      expect.soft(found.sideways, `${screen} scrolls sideways`).toBe(false);
      expect.soft(found.off, `${screen} runs off the edge`).toEqual([]);
      expect.soft(found.gap, `${screen} has an empty gap in its header`).toBeLessThan(60);
    }
  });
});
