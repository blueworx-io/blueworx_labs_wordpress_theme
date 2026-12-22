/**
 * The site design system.
 *
 * The PHP checks cover the maths: every named style exists, follows the
 * choices and reads. This covers what only a real site shows: the named styles
 * and the chosen fonts reach every public page and the block editor, the base
 * styles follow their switch, and the team can change the design from
 * BlueWorx > Design and see the whole site follow.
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

/**
 * The home page's HTML, as a visitor's browser receives it.
 */
async function homeHtml(page) {
  const response = await page.request.get(cacheBust('/'));
  return response.text();
}

/**
 * Switches the base site styles on or off from Enhancements.
 */
async function switchSiteStyles(page, on) {
  await page.goto(SETTINGS_PATH);
  await setFeature(page, 'site_styles', on);
  await saveEnhancements(page);
}

test.describe('Site design system on public pages', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );

  test('named styles are on every public page', async ({ page }) => {
    const html = await homeHtml(page);
    const block = html.match(/<style id="blueworx-design-inline-css">([\s\S]*?)<\/style>/);

    expect(block, 'the design system style block').not.toBeNull();
    expect(block[1]).toContain('--color-primary:#2f5bea;');
    expect(block[1]).toContain('--text-h1:48px;');

    await page.goto(cacheBust('/'));
    const primary = await page.evaluate(() =>
      getComputedStyle(document.documentElement).getPropertyValue('--color-primary').trim()
    );
    expect(primary).toBe('#2f5bea');
  });

  test('fonts load from the site, not Google', async ({ page }) => {
    const html = await homeHtml(page);

    expect(html).toContain('/assets/fonts/sora-700.woff2');
    expect(html).toContain('/assets/fonts/inter-400.woff2');
    // The label font follows the body font until one is picked, so nothing more loads.
    expect(html).not.toContain('jetbrains-mono');
    expect(html).not.toContain('fonts.googleapis.com');
  });

  test('base site styles follow their switch', async ({ page }) => {
    await login(page);
    await page.goto(SETTINGS_PATH);
    const wasOn = await featureIsOn(page, 'site_styles');

    try {
      await switchSiteStyles(page, true);
      await page.goto(cacheBust('/'));
      await expect(page.locator('link#blueworx-site-css')).toHaveCount(1);
      const font = await page.evaluate(() => getComputedStyle(document.querySelector('h1')).fontFamily);
      expect(font).toContain('Sora');

      await switchSiteStyles(page, false);
      expect(await homeHtml(page)).not.toContain('blueworx-site-css');
      // The named styles stay: plugins still read them.
      expect(await homeHtml(page)).toContain('blueworx-design-inline-css');
    } finally {
      await restoreAll([['site styles', () => switchSiteStyles(page, wasOn)]]);
    }
  });

  test('the editor uses the same colours', async ({ page }) => {
    await login(page);
    await page.goto('/wp-admin/post-new.php?post_type=page');

    // The content area is a frame of its own, added once the editor has loaded.
    const wrapper = page.frameLocator('iframe[name="editor-canvas"]').locator('.editor-styles-wrapper');

    await expect(wrapper).toBeVisible({ timeout: 30_000 });
    const primary = await wrapper.evaluate((el) =>
      getComputedStyle(el).getPropertyValue('--color-primary').trim()
    );
    expect(primary).toBe('#2f5bea');
  });
});

const DESIGN_PATH = '/wp-admin/admin.php?page=blueworx-design';

const DEFAULT_LOOK = {
  primary: '#2f5bea',
  accent: '#f08a2c',
  third: '',
  fourth: '',
  background: '#ffffff',
  text: '#16181d',
};

/**
 * Fills the given boxes on the Design screen and saves.
 *
 * @param {import('@playwright/test').Page} page Playwright page.
 * @param {Object<string, string>} colors Colour boxes to fill, by setting name.
 * @param {Object<string, string>} selects Selects to set, by setting name.
 */
async function saveDesign(page, colors = {}, selects = {}) {
  await page.goto(DESIGN_PATH);
  for (const [key, value] of Object.entries(colors)) {
    await page.fill(`#blueworx_design_${key}_hex`, value);
  }
  for (const [key, value] of Object.entries(selects)) {
    await page.selectOption(`#blueworx_design_${key}`, value);
  }
  await page.locator('.bw-savebar button[type="submit"]').click();
  await page.waitForLoadState('domcontentloaded');
}

/**
 * Puts the default look back.
 */
async function resetDesign(page) {
  await saveDesign(page, DEFAULT_LOOK, {
    heading_font: 'sora',
    body_font: 'inter',
    label_font: '',
    type_scale: 'standard',
    spacing: 'standard',
    corners: 'rounded',
    buttons: 'rounded',
  });
}

test.describe('BlueWorx > Design', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );

  test.beforeEach(async ({ page }) => {
    await login(page);
  });

  test.afterEach(async ({ page }) => {
    await restoreAll([['default look', () => resetDesign(page)]]);
  });

  test('the team changes the main colour and the whole site follows', async ({ page }) => {
    await page.goto(DESIGN_PATH);
    await expect(page.getByRole('heading', { name: 'Design System', level: 1 })).toBeVisible();
    await expect(page.locator('#adminmenu .wp-submenu a[href$="page=blueworx-design"]')).toHaveText('Design System');

    await saveDesign(page, { primary: '#0A7D5C' });
    await expect(page.locator('.bw-notice--success')).toContainText('Saved');
    await expect(page.locator('#blueworx_design_primary_hex')).toHaveValue('#0a7d5c');

    const html = await homeHtml(page);
    expect(html).toContain('--color-primary:#0a7d5c;');
    expect(html).toContain('primary: #0a7d5c -->');
  });

  test('a hard-to-read colour is flagged but saved', async ({ page }) => {
    await saveDesign(page, { text: '#d0d0d0' });

    const warning = page.locator('.bw-notice--warning');
    await expect(warning).toContainText('Hard to read');
    await expect(warning).toContainText('Body text on the background');
    expect(await homeHtml(page)).toContain('--color-text:#d0d0d0;');
  });

  test('a bad colour never reaches the page', async ({ page }) => {
    await saveDesign(page, { primary: 'javascript:alert(1)' });

    const html = await homeHtml(page);
    expect(html).toContain('--color-primary:#2f5bea;');
    expect(html).not.toContain('javascript:alert');
  });

  test('the second colour can be left to be worked out', async ({ page }) => {
    await saveDesign(page, { accent: '' });

    await expect(page.locator('#blueworx_design_accent_hex')).toHaveValue('');
    const accent = (await homeHtml(page)).match(/--color-accent:(#[0-9a-f]{6});/);
    expect(accent).not.toBeNull();
    expect(accent[1]).not.toBe('#f08a2c');
  });

  test('the third and fourth colours and the label font reach the page', async ({ page }) => {
    await saveDesign(page, { third: '#0A7D5C', fourth: '' }, { label_font: 'jetbrains-mono' });

    await expect(page.locator('#blueworx_design_third_hex')).toHaveValue('#0a7d5c');
    await expect(page.locator('#blueworx_design_fourth_hex')).toHaveValue('');
    await expect(page.locator('#blueworx_design_label_font')).toHaveValue('jetbrains-mono');

    const html = await homeHtml(page);
    expect(html).toContain('--color-third:#0a7d5c;');
    expect(html).toMatch(/--color-third-tint:#[0-9a-f]{6};/);
    // Left empty, the fourth is worked out rather than missing.
    expect(html).toMatch(/--color-fourth:#[0-9a-f]{6};/);
    expect(html).toContain('--font-label:"JetBrains Mono"');
    expect(html).toContain('/assets/fonts/jetbrains-mono-400.woff2');
  });

  test('the label font follows the body font until one is picked', async ({ page }) => {
    await saveDesign(page, {}, { body_font: 'serif', label_font: '' });

    const html = await homeHtml(page);
    const body = html.match(/--font-body:([^;]+);/);
    const label = html.match(/--font-label:([^;]+);/);
    expect(label, 'the label font style').not.toBeNull();
    expect(label[1]).toBe(body[1]);
    expect(label[1]).toContain('Georgia');
  });

  test('a plugin preset restyles the site', async ({ page }) => {
    await page.goto(DESIGN_PATH);
    await page.selectOption('#blueworx_design_preset', 'fixture');
    await page.getByRole('button', { name: 'Use this preset' }).click();
    await page.waitForLoadState('domcontentloaded');

    await expect(page.locator('.bw-notice--success')).toContainText('Fixture preset');
    await expect(page.locator('#blueworx_design_primary_hex')).toHaveValue('#c6f24e');

    const html = await homeHtml(page);
    expect(html).toContain('--color-primary:#c6f24e;');
    expect(html).toContain('--font-heading:"Fixture Mono", monospace;');
    expect(html).toContain('--radius-md:0px;');
  });

  test('a plugin reads every named style', async ({ page }) => {
    // The contract in docs/design-system.md: 84 named styles.
    expect(await homeHtml(page)).toContain('<!-- design tokens seen: 84,');
  });

  test('site name and social links save', async ({ page }) => {
    await page.goto(DESIGN_PATH);
    const name = await page.inputValue('#blueworx_design_site_name');

    try {
      await page.fill('#blueworx_design_site_name', 'Fixture Site');
      await page.fill('#blueworx_design_social_facebook', 'https://facebook.com/fixture');
      await page.fill('#blueworx_design_social_x', 'javascript:alert(1)');
      await page.locator('.bw-savebar button[type="submit"]').click();
      await page.waitForLoadState('domcontentloaded');

      await expect(page.locator('#blueworx_design_site_name')).toHaveValue('Fixture Site');
      await expect(page.locator('#blueworx_design_social_facebook')).toHaveValue('https://facebook.com/fixture');
      await expect(page.locator('#blueworx_design_social_x')).toHaveValue('');
      expect(await homeHtml(page)).toContain('Fixture Site');
    } finally {
      await restoreAll([
        [
          'site name and links',
          async () => {
            await page.goto(DESIGN_PATH);
            await page.fill('#blueworx_design_site_name', name);
            await page.fill('#blueworx_design_social_facebook', '');
            await page.locator('.bw-savebar button[type="submit"]').click();
            await page.waitForLoadState('domcontentloaded');
          },
        ],
      ]);
    }
  });
});

test.describe('Site design system alongside existing content and plugins', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );

  test('text keeps the colour picked for it, with site styles on or off', async ({ page }) => {
    await login(page);
    await page.goto(SETTINGS_PATH);
    const wasOn = await featureIsOn(page, 'site_styles');

    try {
      for (const on of [false, true]) {
        await switchSiteStyles(page, on);
        await page.goto(cacheBust('/design-colour-fixture/'));
        const color = await page.locator('#custom-colour').evaluate((el) => getComputedStyle(el).color);
        expect(color, `site styles ${on ? 'on' : 'off'}`).toBe('rgb(255, 0, 0)');
      }
    } finally {
      await restoreAll([['site styles', () => switchSiteStyles(page, wasOn)]]);
    }
  });

  test('the editor palette only changes once site styles are on', async ({ page }) => {
    await login(page);
    await page.goto(SETTINGS_PATH);
    const wasOn = await featureIsOn(page, 'site_styles');

    /**
     * The colour slugs the block editor offers.
     */
    async function paletteSlugs() {
      await page.goto('/wp-admin/post-new.php?post_type=page');
      await page.waitForFunction(() => window.wp && wp.data && wp.data.select('core/block-editor'));
      return page.evaluate(() =>
        (wp.data.select('core/block-editor').getSettings().colors || []).map((color) => color.slug)
      );
    }

    try {
      await switchSiteStyles(page, false);
      expect(await paletteSlugs()).not.toContain('primary');

      await switchSiteStyles(page, true);
      const slugs = await paletteSlugs();
      expect(slugs).toContain('primary');
      expect(slugs).toEqual(expect.arrayContaining(['accent', 'third', 'fourth']));

      // The site's fonts are in the editor's font picker, each following the Design screen.
      const fonts = await page.evaluate(() => {
        const settings = wp.data.select('core/block-editor').getSettings();
        const families = settings.__experimentalFeatures?.typography?.fontFamilies?.theme || [];
        return families.map((font) => [font.slug, font.fontFamily]);
      });
      expect(fonts).toEqual(
        expect.arrayContaining([
          ['heading', 'var(--font-heading)'],
          ['body', 'var(--font-body)'],
          ['label', 'var(--font-label)'],
          ['intro', 'var(--font-intro)'],
        ])
      );
      // "text" would collide with core's has-text-color class on every coloured block.
      expect(slugs).not.toContain('text');
    } finally {
      await restoreAll([['site styles', () => switchSiteStyles(page, wasOn)]]);
    }
  });

  test('a plugin stylesheet that depends on the design system loads in the admin too', async ({ page }) => {
    await login(page);
    await page.goto('/wp-admin/index.php');
    await expect(page.locator('link#bw-test-design-dep-css')).toHaveCount(1);
  });

  test('pressing Enter on the Design screen saves, and never applies a preset', async ({ page }) => {
    await login(page);

    try {
      await page.goto(DESIGN_PATH);
      await page.fill('#blueworx_design_primary_hex', '#0a7d5c');
      await page.press('#blueworx_design_primary_hex', 'Enter');
      await page.waitForLoadState('domcontentloaded');

      await expect(page.locator('.bw-notice--success')).toContainText('Every public page');
      await expect(page.locator('#blueworx_design_primary_hex')).toHaveValue('#0a7d5c');
    } finally {
      await restoreAll([['default look', () => resetDesign(page)]]);
    }
  });
});
