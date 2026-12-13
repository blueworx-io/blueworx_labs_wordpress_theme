/**
 * Spectra Blocks uses the site's colours, fonts and sizes.
 *
 * Runs with Spectra Blocks (free) on the local test site. Proves a block set
 * to "Main colour" follows the Design screen, that Spectra's pickers show only
 * the theme's colours, fonts and sizes, that Spectra loads no fonts of its
 * own, that its Global Styles cannot add colours or fonts, and that the editor
 * matches the live page. Spectra Blocks Pro is checked by hand.
 */

import { execFileSync } from 'node:child_process';
import { existsSync, mkdirSync, rmSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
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
import { isHarness } from './test-target.js';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const WP_ROOT = path.join(__dirname, '..', '.wp-test', 'wp');
const PLUGIN_DIR = path.join(WP_ROOT, 'wp-content', 'plugins', 'spectra-blocks');
const FIXTURE = path.join(__dirname, 'fixtures', 'spectra-state.php');
const SETTINGS_PATH = '/wp-admin/admin.php?page=blueworx-labs-wordpress';
const ZIP_URL = 'https://downloads.wordpress.org/plugin/spectra-blocks.latest-stable.zip';

const MAIN = '#aa1133';

// What the editor saves for a Spectra container set to Main colour. The block
// renders on the server, so nothing but its inner blocks is saved.
const PRIMARY = 'var(\\u002d\\u002dwp\\u002d\\u002dpreset\\u002d\\u002dcolor\\u002d\\u002dprimary)';
const CONTENT =
  `<!-- wp:spectra/container {"background":{"type":"color","color":"${PRIMARY}"},"backgroundColor":"${PRIMARY}","variationSelected":true} -->` +
  '<!-- wp:paragraph --><p>Inside a Spectra container.</p><!-- /wp:paragraph -->' +
  '<!-- /wp:spectra/container -->';

function state(command, value = '') {
  return execFileSync('php', [FIXTURE, path.join(WP_ROOT, 'wp-load.php'), command, value], { encoding: 'utf8' }).trim();
}

/** Puts Spectra Blocks in the test site's plugins folder when it is not there. */
function installSpectra() {
  if (existsSync(PLUGIN_DIR)) return false;
  const work = path.join(__dirname, '..', '.wp-test', 'spectra-download');
  rmSync(work, { recursive: true, force: true });
  mkdirSync(work, { recursive: true });
  const zip = path.join(work, 'spectra-blocks.zip');
  execFileSync('curl', ['-sSL', '--fail', '-o', zip, ZIP_URL]);
  try {
    execFileSync('unzip', ['-q', '-o', zip, '-d', path.dirname(PLUGIN_DIR)]);
  } catch {
    // Windows has no unzip; its tar reads zip files.
    execFileSync('tar', ['-xf', zip, '-C', path.dirname(PLUGIN_DIR)]);
  }
  rmSync(work, { recursive: true, force: true });
  return true;
}

async function restNonce(page) {
  return (await (await page.request.get('/wp-admin/admin-ajax.php?action=rest-nonce')).text()).trim();
}

function hexToRgb(hex) {
  const n = parseInt(hex.replace('#', ''), 16);
  return `rgb(${(n >> 16) & 255}, ${(n >> 8) & 255}, ${n & 255})`;
}

/** The container's background (Spectra paints it on the block's ::before), read inside whichever document it is given. */
function readContainer(doc) {
  const box = doc.querySelector('.wp-block-spectra-container');
  return box && getComputedStyle(box, '::before').backgroundColor;
}

async function closeWelcome(page) {
  const guide = page.getByRole('dialog', { name: /welcome/i });
  await guide.waitFor({ state: 'visible', timeout: 5000 }).catch(() => {});
  if (await guide.isVisible()) await guide.getByRole('button', { name: /close/i }).click();
}

test.describe('Spectra Blocks and the site design', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );
  test.skip(!isHarness, 'Needs Spectra Blocks installed on the same machine as the site.');
  test.describe.configure({ mode: 'serial' });

  let installed = false;
  let wasOn = true;
  let pageId = 0;
  let pageLink = '';

  test.beforeAll(async ({ browser }) => {
    installed = installSpectra();
    expect(state('activate')).toBe('active');

    const page = await browser.newPage();
    try {
      await login(page);
      await page.goto(SETTINGS_PATH);
      wasOn = await featureIsOn(page, 'site_styles');
      if (!wasOn) {
        await setFeature(page, 'site_styles', true);
        await saveEnhancements(page);
      }
      const nonce = await restNonce(page);
      const created = await page.request.post('/wp-json/wp/v2/pages', {
        headers: { 'X-WP-Nonce': nonce },
        data: { title: 'Spectra design check', status: 'publish', content: CONTENT },
      });
      expect(created.ok(), await created.text()).toBe(true);
      const post = await created.json();
      pageId = post.id;
      pageLink = post.link;
    } finally {
      await page.close();
    }
  });

  test.afterAll(async ({ browser }) => {
    const page = await browser.newPage();
    try {
      await login(page);
      const nonce = await restNonce(page);
      await restoreAll([
        ['the test page', async () => {
          if (pageId) await page.request.delete(`/wp-json/wp/v2/pages/${pageId}?force=true`, { headers: { 'X-WP-Nonce': nonce } });
        }],
        ['the main colour', async () => { state('main-reset'); }],
        ['site styles', async () => {
          if (!wasOn) {
            await page.goto(SETTINGS_PATH);
            await setFeature(page, 'site_styles', false);
            await saveEnhancements(page);
          }
        }],
        ['Spectra Blocks', async () => {
          state('deactivate');
          if (installed) rmSync(PLUGIN_DIR, { recursive: true, force: true });
        }],
      ]);
    } finally {
      await page.close();
    }
  });

  test('a block set to Main colour changes colour when the main colour does', async ({ page }) => {
    state('main-reset');
    await page.goto(cacheBust(pageLink));
    const before = await page.evaluate(readContainer, await page.evaluateHandle(() => document));
    const defaultMain = await page.evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--color-primary').trim());
    expect(before).toBe(hexToRgb(defaultMain));

    state('main', MAIN);
    await page.goto(cacheBust(pageLink));
    const after = await page.evaluate(readContainer, await page.evaluateHandle(() => document));
    expect(after).toBe(hexToRgb(MAIN));
    expect(after).not.toBe(before);
  });

  test('the editor shows the same colour as the live page', async ({ page }) => {
    test.setTimeout(240_000);
    state('main', MAIN);
    await login(page);
    await page.goto(cacheBust(pageLink));
    const live = await page.evaluate(readContainer, await page.evaluateHandle(() => document));

    await page.goto(`/wp-admin/post.php?post=${pageId}&action=edit`);
    await closeWelcome(page);
    const canvas = page.frameLocator('iframe[name="editor-canvas"]');
    await expect(canvas.locator('.wp-block-spectra-container')).toBeVisible({ timeout: 60_000 });
    const frame = page.frame({ name: 'editor-canvas' });
    const editor = await frame.evaluate(readContainer, await frame.evaluateHandle(() => document));
    expect(editor).toBe(live);
    expect(editor).toBe(hexToRgb(MAIN));
  });

  test("Spectra's pickers offer only the theme's colours, fonts and sizes", async ({ page }) => {
    test.setTimeout(240_000);
    await login(page);
    await page.goto(`/wp-admin/post.php?post=${pageId}&action=edit`);
    await closeWelcome(page);
    await expect(page.frameLocator('iframe[name="editor-canvas"]').locator('.wp-block-spectra-container')).toBeVisible({ timeout: 60_000 });

    const offered = await page.evaluate(() => {
      const settings = window.wp.data.select('core/block-editor').getSettings();
      const features = settings.__experimentalFeatures || {};
      const slugs = (origins) => Object.entries(origins || {}).map(([origin, list]) => [origin, (list || []).map((item) => item.slug)]);
      // WordPress keeps its own lists in the data and hides them with these switches.
      const off = (value) => value === false;
      return {
        defaultsOff: [
          features.color && features.color.defaultPalette,
          features.color && features.color.defaultGradients,
          features.typography && features.typography.defaultFontSizes,
          features.spacing && features.spacing.defaultSpacingSizes,
        ].every(off),
        flatColors: (settings.colors || []).map((item) => item.slug),
        colors: slugs(features.color && features.color.palette),
        gradients: slugs(features.color && features.color.gradients),
        fonts: slugs(features.typography && features.typography.fontFamilies),
        textSizes: slugs(features.typography && features.typography.fontSizes),
        spacing: slugs(features.spacing && features.spacing.spacingSizes),
        customColors: !settings.disableCustomColors,
        customSizes: !settings.disableCustomFontSizes,
        customSpacing: !settings.disableCustomSpacingSizes,
      };
    });

    // What the pickers list: the theme's own, plus whatever WordPress keeps for itself
    // when its switch is on. Only the theme's lists may have anything in them.
    const nonEmpty = (pairs) => pairs.filter(([origin, list]) => list.length > 0 && (origin === 'theme' || origin === 'custom'));

    expect(offered.defaultsOff).toBe(true);
    expect(offered.flatColors).toEqual(['primary', 'accent', 'third', 'fourth', 'third-tint', 'fourth-tint', 'ink', 'muted', 'surface', 'bg']);

    expect(nonEmpty(offered.colors)).toEqual([
      ['theme', ['primary', 'accent', 'third', 'fourth', 'third-tint', 'fourth-tint', 'ink', 'muted', 'surface', 'bg']],
    ]);
    expect(nonEmpty(offered.gradients)).toEqual([]);
    expect(nonEmpty(offered.fonts)).toEqual([['theme', ['heading', 'body', 'label']]]);
    expect(nonEmpty(offered.textSizes)).toEqual([['theme', ['small', 'body', 'lead', 'h3', 'h2', 'h1']]]);
    expect(nonEmpty(offered.spacing)).toEqual([['theme', ['1', '2', '3', '4', '6', '8', '12', '16', '24']]]);
    expect(offered.customColors).toBe(false);
    expect(offered.customSizes).toBe(false);
    expect(offered.customSpacing).toBe(false);
  });

  test('Spectra loads no fonts of its own', async ({ page }) => {
    state('font-pick');
    const res = await page.request.get(cacheBust(pageLink));
    const html = await res.text();
    expect(html).not.toContain('fonts.googleapis.com');
    expect(html).not.toContain('spectra-blocks/assets/fonts');
    // Inter is one of the site's own fonts; Cardo only ever comes from Spectra.
    expect(html).not.toContain('Cardo');

    await login(page);
    await page.goto(`/wp-admin/post.php?post=${pageId}&action=edit`);
    const hasOwnFonts = await page.evaluate(async () => {
      await new Promise((resolve) => setTimeout(resolve, 3000));
      const settings = window.wp.data.select('core/block-editor').getSettings();
      const fonts = (settings.__experimentalFeatures?.typography?.fontFamilies) || {};
      return Object.keys(fonts).filter((origin) => origin !== 'theme' && fonts[origin].length > 0);
    });
    expect(hasOwnFonts).toEqual([]);
  });

  test("Spectra's Global Styles cannot add colours or fonts", async ({ page }) => {
    await login(page);
    const nonce = await restNonce(page);
    const headers = { 'X-WP-Nonce': nonce };

    // Reading still works, so Spectra's own screens load.
    const read = await page.request.get('/wp-json/spectra-blocks/v1/global-styles/custom-vars', { headers });
    expect(read.ok(), await read.text()).toBe(true);

    const vars = await page.request.post('/wp-json/spectra-blocks/v1/global-styles/custom-vars', {
      headers,
      data: { variables: { '--brand': '#ff00ff', '--brand-font': 'Comic Sans MS' } },
    });
    expect(vars.status()).toBe(403);
    expect((await vars.json()).code).toBe('blueworx_spectra_locked');

    const colour = await page.request.post('/wp-json/spectra-blocks/v1/style-guide/config', {
      headers,
      data: { custom_colors: { brand: { hex: '#ff00ff', name: 'Brand' } } },
    });
    expect(colour.status()).toBe(403);

    const after = await (await page.request.get('/wp-json/spectra-blocks/v1/global-styles/custom-vars', { headers })).json();
    expect(Object.keys(after.variables || {})).toEqual([]);
  });
});
