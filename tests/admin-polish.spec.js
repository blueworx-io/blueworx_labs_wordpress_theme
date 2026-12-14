/**
 * Admin polish: the Plugin check button, the dashboard link on the brand block,
 * the filter links above lists, a tall menu fly-out, and the site icon.
 *
 * Each is a small thing, and each broke for a plain reason, so each has one
 * check that fails without its fix.
 */

import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { test, expect, isPlaceholder, ADMIN_USER, ADMIN_PASS, login } from './helpers.js';
import { isHarness } from './test-target.js';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const WP_LOAD = path.join(__dirname, '..', '.wp-test', 'wp', 'wp-load.php');

/**
 * Runs one of the fixture scripts and returns what it printed.
 */
function fixture(file, ...args) {
  return execFileSync('php', [path.join(__dirname, 'fixtures', file), WP_LOAD, ...args], {
    encoding: 'utf8',
  }).trim();
}

test.describe('Admin polish', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );
  test.describe.configure({ mode: 'serial' });

  // The fixtures change the WordPress on this machine, so only the tests that
  // need one are held back when the run points somewhere else.
  test.afterAll(() => {
    if (isHarness) {
      fixture('plugin-check.php', 'off');
    }
  });

  test('the brand block goes back to the dashboard', async ({ page }) => {
    await login(page);
    await page.setViewportSize({ width: 1400, height: 800 });
    await page.goto('/wp-admin/edit.php');

    const brand = page.locator('a.bw-brand');
    await expect(brand).toBeVisible();
    await expect(brand).toHaveAttribute('href', /\/wp-admin\/index\.php$/);

    // It is a link that does not look like one.
    const look = await brand.evaluate((el) => {
      const styles = window.getComputedStyle(el);
      return { underline: styles.textDecorationLine, cursor: styles.cursor };
    });
    expect(look.underline).toBe('none');

    await brand.click();
    await expect(page).toHaveURL(/\/wp-admin\/(index\.php)?$/);
    await expect(page.locator('body.index-php')).toHaveCount(1);
  });

  test('the Plugin check button is readable, not blue on blue', async ({ page }) => {
    test.skip(!isHarness, 'Needs the fixture on the same machine as the site.');
    fixture('plugin-check.php', 'none');
    await login(page);
    await page.setViewportSize({ width: 1400, height: 800 });
    await page.goto('/wp-admin/edit.php');

    const button = page.locator('.blueworx-plugin-check-notice a.bw-btn--primary');
    await expect(button).toHaveText('Open Plugin check');

    const colours = await button.evaluate((el) => {
      const styles = window.getComputedStyle(el);
      return { text: styles.color, fill: styles.backgroundColor, underline: styles.textDecorationLine };
    });

    // The text is the design system's own "on primary" colour, not core's link
    // blue, and it is not the fill's colour.
    const onPrimary = await button.evaluate((el) =>
      window.getComputedStyle(el).getPropertyValue('--bw-primary-text').trim()
    );
    expect(onPrimary).not.toBe('');
    expect(colours.text).not.toBe(colours.fill);
    expect(colours.text).toBe('rgb(255, 255, 255)');
    expect(colours.underline).toBe('none');
  });

  test('the filter links above a list are tight and have no mixed-colour dividers', async ({ page }) => {
    await login(page);
    await page.setViewportSize({ width: 1400, height: 800 });
    await page.goto('/wp-admin/plugins.php');

    const list = page.locator('.subsubsub');
    await expect(list.locator('li')).not.toHaveCount(0);

    const measure = await list.evaluate((ul) => {
      const li = ul.querySelector('li');
      const link = li.querySelector('a');
      const styles = window.getComputedStyle(link);
      return {
        // The " | " after each link is drawn in the li's own text, which is
        // switched off; only the link and its count draw text.
        liFontSize: window.getComputedStyle(li).fontSize,
        linkFontSize: styles.fontSize,
        padTop: parseFloat(styles.paddingTop),
        padLeft: parseFloat(styles.paddingLeft),
      };
    });

    expect(measure.liFontSize).toBe('0px');
    expect(parseFloat(measure.linkFontSize)).toBeGreaterThan(10);
    expect(measure.padTop).toBeLessThanOrEqual(4);
    expect(measure.padLeft).toBeLessThanOrEqual(10);

    // Nothing but the links and their counts has any width to draw a divider.
    const loose = await list.evaluate((ul) =>
      [...ul.querySelectorAll('li')]
        .map((li) => {
          const range = document.createRange();
          let width = 0;
          li.childNodes.forEach((node) => {
            if (node.nodeType === Node.TEXT_NODE && node.textContent.trim() !== '') {
              range.selectNodeContents(node);
              width += range.getBoundingClientRect().width;
            }
          });
          return width;
        })
        .reduce((sum, width) => sum + width, 0)
    );
    expect(loose).toBe(0);
  });

  test('a menu fly-out taller than the window scrolls inside itself', async ({ page }) => {
    await login(page);
    await page.setViewportSize({ width: 1400, height: 520 });
    await page.goto('/wp-admin/index.php');

    // Grow a real fly-out the way SureCart's grows: more items than the window
    // is tall. Settings is a parent that is not the current one on this screen.
    const item = page.locator('#adminmenu > li#menu-posts');
    await item.evaluate((li) => {
      const list = li.querySelector('.wp-submenu');
      for (let i = 0; i < 40; i += 1) {
        const row = document.createElement('li');
        row.innerHTML = '<a href="edit.php?filler=' + i + '">Filler item ' + i + '</a>';
        list.appendChild(row);
      }
    });

    await item.locator('> a.menu-top').hover();
    const flyout = item.locator('> .wp-submenu');
    await expect(flyout).toBeVisible();
    await expect(flyout).toHaveClass(/bw-flyout-scrolls/);

    const fit = await flyout.evaluate((el) => {
      const box = el.getBoundingClientRect();
      return { top: box.top, bottom: box.bottom, inner: window.innerHeight, scrolls: el.scrollHeight > el.clientHeight };
    });
    expect(fit.bottom).toBeLessThanOrEqual(fit.inner);
    expect(fit.top).toBeGreaterThanOrEqual(64);
    expect(fit.scrolls).toBe(true);

    // The wheel over it moves the fly-out, and the last item can be reached.
    const box = await flyout.boundingBox();
    await page.mouse.move(box.x + 40, box.y + 80);
    await page.mouse.wheel(0, 3000);
    await expect
      .poll(() => flyout.evaluate((el) => el.scrollTop))
      .toBeGreaterThan(0);
    await expect(flyout.getByRole('link', { name: 'Filler item 39' })).toBeInViewport();
  });

  test('the site icon follows the design when none is set', async ({ page, request }) => {
    test.skip(!isHarness, 'Needs the fixture on the same machine as the site.');

    // Whatever icon and small mark the site had are put back at the end.
    const before = fixture('site-icon-state.php', 'save').match(/{.*}/)[0];
    const mark = fixture('make-attachment.php', 'create');
    const icon = fixture('make-attachment.php', 'create');

    try {
      const iconLink = async () => {
        const response = await request.get('/?bw_icon=' + Date.now());
        const html = await response.text();
        const match = html.match(/<link rel="icon" href="([^"]+)"/);
        return match ? match[1] : '';
      };

      // Neither set: nothing, as before.
      fixture('site-icon-state.php', 'clear');
      expect(await iconLink()).toBe('');

      // Only the design's small mark: it stands in for the icon.
      fixture('site-icon-state.php', 'mark', mark);
      const fromMark = await iconLink();
      expect(fromMark).toContain('blueworx-replace-fixture-');

      // Settings > General still treats the site as having no saved icon, so it
      // does not offer to remove one that was never saved.
      await login(page);
      await page.goto('/wp-admin/options-general.php');
      // The controls are on the page (not an error page or a redirect), they
      // offer to choose an icon, and the remove button is there but hidden.
      await expect(page.locator('#js-remove-site-icon')).toHaveCount(1);
      await expect(page.getByRole('button', { name: 'Choose a Site Icon' })).toBeVisible();
      await expect(page.locator('#js-remove-site-icon')).toBeHidden();
      // The tab icon in the page's own head still follows the design.
      await expect(page.locator('head link[rel="icon"]').first()).toHaveAttribute('href', /blueworx-replace-fixture-/);

      // An icon set under Settings > General wins over the small mark.
      fixture('site-icon-state.php', 'icon', icon);
      const fromIcon = await iconLink();
      expect(fromIcon).toContain('blueworx-replace-fixture-');
      expect(fromIcon).not.toBe(fromMark);

      // And the Design screen says so.
      await page.goto('/wp-admin/admin.php?page=blueworx-design');
      await expect(page.getByText('Until you set one, the small mark above is used.')).toBeVisible();
    } finally {
      fixture('site-icon-state.php', 'restore', before);
      fixture('make-attachment.php', 'delete', mark);
      fixture('make-attachment.php', 'delete', icon);
    }
  });
});
