import {
  test,
  expect,
  baseURL,
  isPlaceholder,
  ADMIN_USER,
  ADMIN_PASS,
  login,
  restoreAll,
  openSectionFor,
  setFeature,
  featureIsOn,
  saveEnhancements,
} from './helpers.js';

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

// Settings this file has changed and not yet put back. A test that runs out of
// time can have its page closed under it before its own clean-up saves, so the
// afterEach hook below puts these back from a page of its own.
const pending = [];

// One restore at a time. A test that times out leaves its own clean-up running
// beside the afterEach hook's, and each save writes the whole settings form, so
// two at once could put a setting back the wrong way round.
let restoring = Promise.resolve();

// How long a save whose confirmation never came is given to land.
const SETTLE_MS = 30_000;

/**
 * Saves the Enhancements form, then waits until a fresh load of the screen
 * shows the feature as wanted.
 *
 * The confirmation is not proof enough on its own: if waiting for it times
 * out, WordPress can still be writing the save. Each save writes the whole
 * form, so a second save started then could be written over by the first one
 * finishing late. Reading the value back from a fresh load means the save has
 * landed, so nothing after this can race it.
 */
async function saveAndSettle(page, feature, wanted) {
  try {
    await saveEnhancements(page);
  } catch {
    // The read-back below decides whether the save landed.
  }

  await expect
    .poll(
      async () => {
        await page.goto(SCREENS[0][1]);
        await openSectionFor(page, feature);
        return featureIsOn(page, feature);
      },
      { timeout: SETTLE_MS, message: `the saved ${feature} setting never read back as ${wanted}` }
    )
    .toBe(wanted);
}

function putBack(page, feature, original) {
  const run = restoring.then(async () => {
    await page.goto(SCREENS[0][1]);
    await openSectionFor(page, feature);

    // Already back as it was: nothing to save.
    if ((await featureIsOn(page, feature)) === original) {
      return;
    }

    await setFeature(page, feature, original);
    await saveAndSettle(page, feature, original);
  });

  restoring = run.catch(() => {});

  return run;
}

/**
 * Runs a check with one feature forced on or off, then puts it back as it was.
 *
 * Restores from the state it found, not from a fixed value, and does so even
 * when the check throws or the save's confirmation never arrives.
 */
async function withFeature(page, feature, wanted, check) {
  await page.goto(SCREENS[0][1]);
  await openSectionFor(page, feature);
  const original = await featureIsOn(page, feature);

  if (original === wanted) {
    await check();
    return;
  }

  const entry = { feature, original };
  pending.push(entry);

  try {
    await setFeature(page, feature, wanted);
    // Settled, so this save cannot land after the restore and undo it.
    await saveAndSettle(page, feature, wanted);
    await check();
  } finally {
    await putBack(page, feature, original);
    if (pending.includes(entry)) {
      pending.splice(pending.indexOf(entry), 1);
    }
  }
}

test.describe('the BlueWorx sub header', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );

  test.afterEach(async ({ browser }) => {
    if (!pending.length) {
      return;
    }

    const context = await browser.newContext({ baseURL });
    const page = await context.newPage();

    try {
      await page.emulateMedia({ reducedMotion: 'reduce' });
      await login(page);

      // Last changed, first put back; and every one is tried even if an earlier
      // one fails, so one stuck setting cannot leave another off.
      const stuck = pending.splice(0).reverse();

      await restoreAll(stuck.map(({ feature, original }) => [feature, () => putBack(page, feature, original)]));
    } finally {
      await context.close();
    }
  });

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

  test('the sub header runs edge to edge on every screen, so it stays put between tabs', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await login(page);

    const slugs = ['design', 'design-system', 'cache', 'consent', 'tracking', 'email-log', 'support'];
    const paths = [
      ...SCREENS.map(([, path]) => path),
      ...slugs.map((slug) => `/wp-admin/admin.php?page=blueworx-${slug}`),
    ];

    let top = null;

    for (const path of paths) {
      await page.goto(path);

      const gaps = await page.evaluate(() => {
        const bar = document.querySelector('.bw-page > .bw-subhead').getBoundingClientRect();
        const area = document.querySelector('#wpcontent').getBoundingClientRect();
        return { left: bar.left - area.left, right: area.right - bar.right, top: bar.top - area.top };
      });

      expect.soft(Math.abs(gaps.left), `${path} is inset on the left`).toBeLessThanOrEqual(1);
      expect.soft(Math.abs(gaps.right), `${path} is inset on the right`).toBeLessThanOrEqual(1);
      top = top === null ? gaps.top : top;
      expect.soft(gaps.top, `${path} starts at a different height from the first screen`).toBeCloseTo(top, 0);
    }
  });

  test('the tabs read in normal case, not capitals', async ({ page }) => {
    await login(page);
    await page.goto(SCREENS[0][1]);

    const tab = page.locator('.bw-subhead .bw-tab').first();
    await expect(tab).toHaveCSS('text-transform', 'none');
    await expect(tab).toHaveCSS('letter-spacing', 'normal');
    await expect(tab).toHaveCSS('font-size', '14px');
  });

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

  test('a screen the menu does not list still names itself in its tab', async ({ page }) => {
    await login(page);

    // Only a screen with no menu row has to name itself: with Tracking codes on,
    // the menu's own title would pass this by itself.
    await withFeature(page, 'tracking_codes', false, async () => {
      await page.goto('/wp-admin/admin.php?page=blueworx-tracking');

      const tabs = page.locator('.bw-subhead .bw-tab');
      await expect(page.locator('#adminmenu a[href$="page=blueworx-tracking"]')).toHaveCount(0);
      await expect(tabs).toHaveCount(1);
      await expect(tabs.first()).toHaveText(/tracking codes/i);
      await expect(tabs.first()).toHaveClass(/is-active/);
    });
  });

  test('on a phone the active tab is scrolled into view', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await login(page);
    await page.goto(SCREENS[4][1]);

    const inView = await page.evaluate(() => {
      const strip = document.querySelector('.bw-subhead__tabs');
      const tab = strip.querySelector('.bw-tab.is-active').getBoundingClientRect();
      const box = strip.getBoundingClientRect();
      return { scrolls: strip.scrollWidth > strip.clientWidth, visible: tab.left >= box.left - 1 && tab.right <= box.right + 1 };
    });

    expect(inView.scrolls, 'the strip should be wider than a phone').toBe(true);
    expect(inView.visible, 'the active tab is off the edge of the strip').toBe(true);
  });

  test('the sub header is laid out when the admin theme is switched off', async ({ page }) => {
    await login(page);

    // View as role loads the design system's stylesheet on every screen by
    // itself, which would hide a screen that does not load its own.
    await withFeature(page, 'view_as_role', false, () => withFeature(page, 'admin_theme', false, async () => {
      // Two screens, so one screen's own assets cannot stand in for the rest.
      for (const path of [SCREENS[0][1], SCREENS[2][1]]) {
        await page.goto(path);
        // The re-skin's own stylesheet is not on the page, only the sub header's.
        await expect(page.locator('link#blueworx-admin-theme-css')).toHaveCount(0);
        await expect(page.locator('link#blueworx-admin-additions-css')).toHaveCount(1);
        const head = page.locator('.bw-page > .bw-subhead');
        await expect(head).toBeVisible();
        expect(await head.evaluate((el) => getComputedStyle(el).display)).toBe('flex');
        await expect(head.locator('.bw-tab.is-active')).toHaveCSS('border-bottom-width', '2px');
      }
    }));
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
