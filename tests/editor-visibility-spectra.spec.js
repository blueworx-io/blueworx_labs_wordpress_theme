/**
 * Spectra's "hide on device" switches, with Spectra Blocks itself.
 *
 * Staff hid a Spectra section on mobile. A client opens the page, sees no
 * Spectra hide switches, edits a word and saves: the setting staff made is
 * still on the section afterwards, and the live page still hides it on mobile.
 * An administrator still sees the switches.
 */
/* global wp, window */
import { execFileSync } from 'node:child_process';
import { existsSync, mkdirSync, rmSync } from 'node:fs';
import { randomBytes } from 'node:crypto';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { test, expect, isPlaceholder, ADMIN_USER, ADMIN_PASS, LOGIN_PATH, login, cacheBust } from './helpers.js';
import { isHarness } from './test-target.js';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const WP_ROOT = path.join(__dirname, '..', '.wp-test', 'wp');
const PLUGIN_DIR = path.join(WP_ROOT, 'wp-content', 'plugins', 'spectra-blocks');
const FIXTURE = path.join(__dirname, 'fixtures', 'spectra-state.php');
const ZIP_URL = 'https://downloads.wordpress.org/plugin/spectra-blocks.latest-stable.zip';

const CONTENT =
  '<!-- wp:spectra/container {"variationSelected":true,"responsiveConditions":{"hideOnDesktop":false,"hideOnTablet":false,"hideOnMobile":true}} -->' +
  '<!-- wp:paragraph --><p>Spectra section words</p><!-- /wp:paragraph -->' +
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

async function signIn(page, user, pass) {
  await page.goto(cacheBust(LOGIN_PATH), { timeout: 120_000 });
  await page.fill('#user_login', user);
  await page.fill('#user_pass', pass);
  await page.click('#wp-submit', { timeout: 90_000 });
  await expect(page.locator('body')).toHaveClass(/wp-admin|wp-core-ui/);
}

/** Opens the page, takes it over if someone else had it, and selects the Spectra section. */
async function openAndSelect(page, id) {
  await page.goto(`/wp-admin/post.php?post=${id}&action=edit`, { timeout: 180_000 });
  const ready = () =>
    page.waitForFunction(() => window.wp && wp.data && wp.data.select('core/block-editor') && wp.data.select('core/block-editor').getBlocks().length > 0, null, {
      timeout: 90_000,
    });
  await ready();
  const takeOver = page.locator('.editor-post-locked-modal').getByRole('link', { name: 'Take over' });
  if (await takeOver.waitFor({ state: 'visible', timeout: 5000 }).then(() => true, () => false)) {
    await takeOver.click();
    await ready();
  }
  await page.evaluate(() => {
    wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false);
    const block = wp.data.select('core/block-editor').getBlocks()[0];
    wp.data.dispatch('core/block-editor').selectBlock(block.clientId);
  });
  await page.waitForTimeout(2000);
}

/** What the sidebar holds for the selected section, once Spectra has drawn its settings. */
async function sidebarWords(page) {
  const sidebar = page.locator('.interface-complementary-area');
  await expect(sidebar).toContainText('ARIA', { timeout: 60_000, ignoreCase: true });
  // Everything in it, scrolled out of sight or not.
  return sidebar.evaluate((node) => node.textContent);
}

test.describe("Spectra's device switches, with Spectra Blocks", () => {
  test.skip(isPlaceholder || !ADMIN_USER || !ADMIN_PASS, 'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.');
  test.skip(!isHarness, 'Needs Spectra Blocks installed on the same machine as the site.');

  test('a client sees no hide switches and saving keeps what staff set; an administrator keeps the switches', async ({ page, browser }) => {
    test.setTimeout(900_000);
    const original = state('read');
    // Put back at the end, whatever happens: what the site had, and Spectra itself if this run fetched it.
    const installed = installSpectra();
    let pageId = 0;
    let userId = 0;
    let headers = {};
    try {
      expect(state('activate')).toBe('active');
      await login(page);
      headers = { 'X-WP-Nonce': await restNonce(page) };
      const created = await page.request.post('/wp-json/wp/v2/pages', {
        headers,
        data: { title: `Spectra hide ${Date.now()}`, status: 'publish', content: CONTENT },
      });
      expect(created.ok(), await created.text()).toBe(true);
      pageId = (await created.json()).id;

      const name = `pw-spectra-hide-${Date.now()}`;
      const pass = `${randomBytes(18).toString('base64url')}!Aa1`;
      const user = await page.request.post('/wp-json/wp/v2/users', {
        headers,
        data: { username: name, email: `${name}@example.test`, password: pass, roles: ['editor'] },
      });
      expect(user.ok(), await user.text()).toBe(true);
      userId = (await user.json()).id;

      // An administrator keeps the switches.
      await openAndSelect(page, pageId);
      expect(await sidebarWords(page), 'an administrator sees the switches').toContain('Responsive Conditions');
      // The test site is one PHP process: let go of the editor before the next sign-in.
      await page.goto('about:blank');

      const context = await browser.newContext({ storageState: undefined });
      const client = await context.newPage();
      try {
        await client.emulateMedia({ reducedMotion: 'reduce' });
        await signIn(client, name, pass);
        await openAndSelect(client, pageId);
        expect(await sidebarWords(client), 'a client sees no Spectra hide switches').not.toContain('Responsive Conditions');

        // A section staff hid on mobile is marked as hidden in the mobile preview, and not in the desktop one.
        const section = async () =>
          ((await client.locator('iframe[name="editor-canvas"]').count()) ? client.frameLocator('iframe[name="editor-canvas"]') : client)
            .locator('.wp-block-spectra-container')
            .first();
        await client.evaluate(() => wp.data.dispatch('core/editor').setDeviceType('Mobile'));
        await expect(await section()).toHaveClass(/spectra-responsive-hidden/, { timeout: 30_000 });
        await client.evaluate(() => wp.data.dispatch('core/editor').setDeviceType('Desktop'));
        // The editor may draw the section in a new frame after the switch, so it is looked up again.
        await expect(async () => {
          await expect(await section()).not.toHaveClass(/spectra-responsive-hidden/, { timeout: 2000 });
        }).toPass({ timeout: 30_000 });

        // An unrelated edit, saved.
        await client.evaluate(() => {
          const editor = wp.data.select('core/block-editor');
          const inner = editor.getBlocks()[0].innerBlocks[0];
          wp.data.dispatch('core/block-editor').updateBlockAttributes(inner.clientId, { content: 'Spectra section words, edited' });
        });
        let answer = '';
        for (let attempt = 0; attempt < 3; attempt++) {
          answer = await client.evaluate(async () => {
            await wp.data.dispatch('core/editor').savePost();
            const error = wp.data.select('core').getLastEntitySaveError('postType', 'page', wp.data.select('core/editor').getCurrentPostId());
            return error ? String(error.message || error.code) : '';
          });
          if (!/valid response from the server/i.test(answer)) break;
        }
        expect(answer).toBe('');
      } finally {
        await context.close();
      }

      headers = { 'X-WP-Nonce': await restNonce(page) };
      const saved = await (await page.request.get(`/wp-json/wp/v2/pages/${pageId}?context=edit`, { headers })).json();
      expect(saved.content.raw).toContain('edited');
      expect(saved.content.raw, 'what staff set is still on the section').toContain('"hideOnMobile":true');

      // Visitors: hidden on a phone, shown on a desktop screen.
      for (const [label, width, shown] of [['phone', 390, false], ['desktop', 1280, true]]) {
        const visitor = await browser.newContext({ storageState: undefined, viewport: { width, height: 800 } });
        try {
          const live = await visitor.newPage();
          await live.goto(cacheBust(saved.link), { timeout: 120_000 });
          const box = live.locator('.wp-block-spectra-container', { hasText: 'Spectra section words, edited' });
          if (shown) await expect(box, `shown on a ${label}`).toBeVisible();
          else await expect(box, `hidden on a ${label}`).toBeHidden();
        } finally {
          await visitor.close();
        }
      }
    } finally {
      // Each step on its own, so one that fails never stops the next.
      const attempt = async (step) => {
        try {
          await step();
        } catch {
          // Reported by the test itself when it matters.
        }
      };
      await attempt(async () => {
        headers = { 'X-WP-Nonce': await restNonce(page) };
        if (pageId) await page.request.delete(`/wp-json/wp/v2/pages/${pageId}?force=true`, { headers });
        if (userId) await page.request.delete(`/wp-json/wp/v2/users/${userId}?force=true&reassign=1`, { headers });
      });
      await attempt(async () => {
        state('restore', original);
      });
      if (installed) rmSync(PLUGIN_DIR, { recursive: true, force: true });
    }
  });
});
