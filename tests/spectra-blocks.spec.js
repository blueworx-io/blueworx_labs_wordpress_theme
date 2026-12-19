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
  LOGIN_PATH,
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
  let original = '';
  let wasOn = true;
  let pageId = 0;
  let pageLink = '';

  test.beforeAll(async ({ browser }) => {
    installed = installSpectra();
    // What a reused test site had, to put back afterwards.
    original = state('read');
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
        ['site styles', async () => {
          if (!wasOn) {
            await page.goto(SETTINGS_PATH);
            await setFeature(page, 'site_styles', false);
            await saveEnhancements(page);
          }
        }],
        ["the site's design and Spectra's settings", async () => { state('restore', original); }],
        ['Spectra Blocks', async () => {
          if (installed) rmSync(PLUGIN_DIR, { recursive: true, force: true });
        }],
      ]);
    } finally {
      await page.close();
    }
  });

  test('a block set to Main colour changes colour when the main colour does', async ({ page }) => {
    state('main', '#2255cc');
    await page.goto(cacheBust(pageLink));
    const before = await page.evaluate(readContainer, await page.evaluateHandle(() => document));
    expect(before).toBe(hexToRgb('#2255cc'));

    state('main', MAIN);
    await page.goto(cacheBust(pageLink));
    const after = await page.evaluate(readContainer, await page.evaluateHandle(() => document));
    expect(after).toBe(hexToRgb(MAIN));
    expect(after).not.toBe(before);
  });

  test('a Style Guide saved before the theme took over does not repaint it', async ({ page }) => {
    state('main', MAIN);
    state('guide-save', '#00aa00');
    await page.goto(cacheBust(pageLink));
    const live = await page.evaluate(readContainer, await page.evaluateHandle(() => document));
    expect(live).toBe(hexToRgb(MAIN));
    const preset = await page.evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--wp--preset--color--primary').trim());
    expect(preset.toLowerCase()).toBe(MAIN);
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

  test("the Container's own controls take only the site's colours", async ({ page }) => {
    test.setTimeout(240_000);
    await login(page);
    await page.goto(`/wp-admin/post.php?post=${pageId}&action=edit`);
    await closeWelcome(page);
    const block = page.frameLocator('iframe[name="editor-canvas"]').locator('.wp-block-spectra-container').first();
    await expect(block).toBeVisible({ timeout: 60_000 });
    await block.click({ position: { x: 5, y: 5 } });
    await page.getByRole('tab', { name: /styles/i }).click();

    // The colour boxes list the theme's colours and nothing else.
    await page.getByRole('button', { name: 'Background', exact: true }).first().click();
    const popover = page.locator('.components-popover').last();
    await expect(popover.getByRole('option')).toHaveCount(10);
    await expect(popover.locator('.components-color-picker')).toHaveCount(0);
    await page.keyboard.press('Escape');

    // Spectra's own switches for custom gradients, and its custom colour button, are gone.
    await expect(page.getByLabel('Enable Advanced Gradients')).toBeHidden();
    await expect(page.getByRole('button', { name: 'Custom color picker' })).toBeHidden();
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

    // An import still saves what is not a colour or a font, and drops what is.
    const imported = await page.request.post('/wp-json/spectra-blocks/v1/global-styles/save', {
      headers,
      data: {
        scope: 'global',
        replace: true,
        reset_classes: true,
        payload: {
          v: '1',
          keyframes: { 'bw-spectra-fade': { css: '0%{opacity:0}100%{opacity:1}' } },
          presetLock: { '--wp--preset--color--primary': '#ff00ff' },
          variables: { '--brand-font': 'Comic Sans MS' },
        },
      },
    });
    expect(imported.ok(), await imported.text()).toBe(true);
    const stored = await (await page.request.get('/wp-json/spectra-blocks/v1/global-styles/save?scope=global', { headers })).json();
    const buckets = Object.keys(stored.payload || stored);
    expect(buckets).toContain('keyframes');
    expect(buckets).not.toContain('presetLock');
    expect(buckets).not.toContain('variables');

    const after = await (await page.request.get('/wp-json/spectra-blocks/v1/global-styles/custom-vars', { headers })).json();
    expect(Object.keys(after.variables || {})).toEqual([]);
  });

  test("a client hides a section with WordPress's own switch, and an admin shows it again", async ({ page, browser }) => {
    test.setTimeout(300_000);
    const stamp = Date.now();
    const SECTION = (words, settings = {}) =>
      `<!-- wp:spectra/container ${JSON.stringify({ variationSelected: true, ...settings })} -->` +
      `<!-- wp:spectra/content ${JSON.stringify({ text: words })} /-->` +
      '<!-- /wp:spectra/container -->';
    const container = (who) => who.frameLocator('iframe[name="editor-canvas"]').locator('.wp-block-spectra-container');
    /** Switches off the welcome tour and "someone else is editing", which can appear late and cover the editor. */
    const clearPopUps = async (who) => {
      await who.evaluate(() => {
        window.wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false);
        window.wp.data.dispatch('core/editor').updatePostLock({ isLocked: false });
      });
      await expect(who.getByRole('dialog')).toHaveCount(0);
    };
    /** Opens WordPress's "Hide" window ("Show" when it is hidden) for the first section. */
    const openHide = async (who, hide) => {
      await who.evaluate(() => {
        const editor = window.wp.data.select('core/block-editor');
        return window.wp.data.dispatch('core/block-editor').selectBlock(editor.getBlockOrder()[0]);
      });
      // A hidden section has no toolbar of its own on the page, so the list of sections is used for both.
      const list = who.getByRole('treegrid', { name: /block navigation structure/i });
      if (!(await list.count())) await who.getByRole('button', { name: 'Document Overview' }).click();
      await list.getByRole('button', { name: /^Options/ }).first().click();
      await who.getByRole('menuitem', { name: hide ? /^Hide/ : /^Show/ }).click();
      return who.getByRole('dialog', { name: 'Hide block' });
    };
    const save = async (who) => {
      await who.getByRole('button', { name: 'Save', exact: true }).click();
      await expect.poll(() => who.evaluate(() => {
        const editor = window.wp.data.select('core/editor');
        return [editor.isSavingPost(), editor.isEditedPostDirty(), editor.didPostSaveRequestFail()].join();
      }), { timeout: 60_000 }).toBe('false,false,false');
    };

    await login(page);
    const headers = { 'X-WP-Nonce': await restNonce(page) };
    let id = 0;
    let userId = 0;
    let context;
    try {
      const created = await page.request.post('/wp-json/wp/v2/pages', {
        headers,
        data: {
          title: `Show and hide ${stamp}`,
          status: 'publish',
          content: SECTION('Summer offer words') + SECTION('Words that stay', { responsiveConditions: { hideOnMobile: true } }),
          meta: { _blueworx_page_lock: true },
        },
      });
      expect(created.ok(), await created.text()).toBe(true);
      const post = await created.json();
      id = post.id;
      const raw = async () => (await (await page.request.get(`/wp-json/wp/v2/pages/${id}?context=edit`, { headers })).json()).content.raw;

      const name = `pw-hide-${stamp}`;
      const password = `${name}!Aa`;
      const user = await page.request.post('/wp-json/wp/v2/users', {
        headers,
        data: { username: name, email: `${name}@example.test`, password, roles: ['editor'] },
      });
      expect(user.ok(), await user.text()).toBe(true);
      userId = (await user.json()).id;

      context = await browser.newContext({ storageState: undefined });
      const client = await context.newPage();
      await client.emulateMedia({ reducedMotion: 'reduce' });
      await client.goto(cacheBust(LOGIN_PATH));
      await client.fill('#user_login', name);
      await client.fill('#user_pass', password);
      await client.click('#wp-submit');
      await client.waitForURL(/wp-admin/);

      await client.goto(`/wp-admin/post.php?post=${id}&action=edit`);
      await expect(container(client).first()).toBeVisible({ timeout: 60_000 });
      await clearPopUps(client);

      // Spectra's device options are not offered; WordPress's own switch is, in plain words.
      const dialog = await openHide(client, true);
      await expect(client.locator('.blueworx-page-lock-visibility').filter({ visible: true })).toHaveCount(0);
      await expect(dialog).toContainText('stays here in the editor, but visitors do not see it on the live page');
      await dialog.getByLabel('Hide on the live page').check();
      await dialog.getByRole('button', { name: 'Apply' }).click();
      await save(client);

      // Off the live page, still in the editor's copy, and the other section untouched.
      await page.goto(cacheBust(post.link));
      await expect(page.locator('body')).toContainText('Words that stay');
      await expect(page.locator('body')).not.toContainText('Summer offer words');
      expect(await raw()).toContain('Summer offer words');
      expect(await raw()).toContain('"hideOnMobile":true');

      // A device option set any other way is refused too.
      const clientHeaders = { 'X-WP-Nonce': await restNonce(client) };
      const device = await client.request.post(`/wp-json/wp/v2/pages/${id}`, {
        headers: clientHeaders,
        data: { content: (await raw()).replace('"hideOnMobile":true', '"hideOnMobile":false') },
      });
      expect(device.status()).toBe(403);
      // Out of the editor first, so the admin is not told somebody else is editing.
      await client.goto('/wp-admin/index.php');
      await context.close();
      context = null;

      // The admin keeps WordPress's own wording, and shows the section again.
      await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);
      await expect(container(page).last()).toBeVisible({ timeout: 60_000 });
      await clearPopUps(page);
      const own = await openHide(page, false);
      await own.getByLabel('Omit from published content').uncheck();
      await own.getByRole('button', { name: 'Apply' }).click();
      await save(page);
      await page.goto(cacheBust(post.link));
      await expect(page.locator('body')).toContainText('Summer offer words');
    } finally {
      if (context) await context.close();
      if (id) await page.request.delete(`/wp-json/wp/v2/pages/${id}?force=true`, { headers });
      if (userId) await page.request.delete(`/wp-json/wp/v2/users/${userId}?force=true&reassign=1`, { headers });
    }
  });
});
