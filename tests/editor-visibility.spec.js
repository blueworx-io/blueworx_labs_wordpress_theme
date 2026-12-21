/**
 * One show/hide switch for clients.
 *
 * A client uses WordPress's own "Hide" on a section of a locked page. The
 * section leaves the live page but stays in the editor, the page lock lets the
 * save through, and an administrator can show it again. Spectra's own "Hide on
 * Desktop / Tablet / Mobile" switches stay with BlueWorx staff.
 *
 * Spectra itself is not installed here: its switches are asked about through
 * the filter it provides, with a stand-in block that is added to the page and
 * registered the way Spectra does it (see the second test).
 */
/* global wp, window */
import { randomBytes } from 'node:crypto';
import { test, expect, isPlaceholder, ADMIN_USER, ADMIN_PASS, LOGIN_PATH, login, cacheBust } from './helpers.js';

const FIRST = 'First section text';
const SECOND = 'Second section text';
const CONTENT =
  `<!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p>${FIRST}</p><!-- /wp:paragraph --></div><!-- /wp:group -->` +
  `<!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p>${SECOND}</p><!-- /wp:paragraph --></div><!-- /wp:group -->`;

async function restNonce(page) {
  return (await (await page.request.get('/wp-admin/admin-ajax.php?action=rest-nonce')).text()).trim();
}

async function signIn(page, user, pass) {
  await page.goto(cacheBust(LOGIN_PATH));
  await page.fill('#user_login', user);
  await page.fill('#user_pass', pass);
  await page.click('#wp-submit', { timeout: 90_000 });
  await expect(page.locator('body')).toHaveClass(/wp-admin|wp-core-ui/);
}

/** Waits for the editor's blocks. */
async function blocksReady(page) {
  await page.waitForFunction(
    () => window.wp && wp.data && wp.data.select('core/block-editor') && wp.data.select('core/block-editor').getBlocks().length > 0,
    null,
    { timeout: 90_000 }
  );
}

/** Opens the page in the editor, taking the page over if someone else had it open. */
async function openEditor(page, id) {
  await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);
  await blocksReady(page);
  const takeOver = page.locator('.editor-post-locked-modal').getByRole('link', { name: 'Take over' });
  if (await takeOver.waitFor({ state: 'visible', timeout: 5000 }).then(() => true, () => false)) {
    await takeOver.click();
    await blocksReady(page);
  }
  await page.evaluate(() => {
    const preferences = wp.data.dispatch('core/preferences');
    if (preferences) preferences.set('core/edit-post', 'welcomeGuide', false);
  });
}

/**
 * Saves the page and says what WordPress answered.
 *
 * The local test site is one PHP process that now and then drops a connection;
 * only that (the browser's "could not get a valid response") is tried again. An
 * answer from WordPress, a refusal from the page lock included, is returned.
 */
async function save(page) {
  let answer = '';
  for (let attempt = 0; attempt < 3; attempt++) {
    answer = await page.evaluate(async () => {
      await wp.data.dispatch('core/editor').savePost();
      const error = wp.data.select('core').getLastEntitySaveError('postType', 'page', wp.data.select('core/editor').getCurrentPostId());
      return error ? String(error.message || error.code) : '';
    });
    if (!/valid response from the server/i.test(answer)) break;
  }
  return answer;
}

/** What the first section is, as the editor holds it. */
function firstSection(page) {
  return page.evaluate(() => {
    const block = wp.data.select('core/block-editor').getBlocks()[0];
    return { count: wp.data.select('core/block-editor').getBlocks().length, visibility: block.attributes.metadata?.blockVisibility ?? null };
  });
}

/** Picks the first section and opens the hide window from its options menu. */
async function openHideWindow(page, label) {
  await page.evaluate(() => {
    const editor = wp.data.select('core/block-editor');
    wp.data.dispatch('core/block-editor').selectBlock(editor.getBlocks()[0].clientId);
  });
  const tools = page.getByRole('toolbar', { name: 'Block tools' });
  await tools.getByRole('button', { name: 'Options' }).click();
  // The item's name ends with its keyboard shortcut.
  await page.getByRole('menuitem', { name: new RegExp(`^${label}\\b`) }).click();
  const modal = page.locator('.block-editor-block-visibility-modal');
  await expect(modal).toBeVisible();
  return modal;
}

test.describe('One show/hide switch for clients', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );
  test.describe.configure({ mode: 'serial' });

  let headers = {};
  let pageId = 0;
  let pageLink = '';
  let userId = 0;
  let userName = '';
  let userPass = '';

  test.beforeAll(async ({ browser }) => {
    const admin = await browser.newPage();
    try {
      await login(admin);
      headers = { 'X-WP-Nonce': await restNonce(admin) };
      // A new page starts locked.
      const created = await admin.request.post('/wp-json/wp/v2/pages', {
        headers,
        data: { title: `Hide a section ${Date.now()}`, status: 'publish', content: CONTENT },
      });
      expect(created.ok(), await created.text()).toBe(true);
      const made = await created.json();
      pageId = made.id;
      pageLink = made.link;
      expect(made.meta._blueworx_page_lock, 'the page is locked').toBeTruthy();

      userName = `pw-hide-${Date.now()}`;
      userPass = `${randomBytes(18).toString('base64url')}!Aa1`;
      const user = await admin.request.post('/wp-json/wp/v2/users', {
        headers,
        data: { username: userName, email: `${userName}@example.test`, password: userPass, roles: ['editor'] },
      });
      expect(user.ok(), await user.text()).toBe(true);
      userId = (await user.json()).id;
    } finally {
      await admin.close();
    }
  });

  test.afterAll(async ({ browser }) => {
    const admin = await browser.newPage();
    try {
      await login(admin);
      headers = { 'X-WP-Nonce': await restNonce(admin) };
      if (pageId) await admin.request.delete(`/wp-json/wp/v2/pages/${pageId}?force=true`, { headers });
      if (userId) await admin.request.delete(`/wp-json/wp/v2/users/${userId}?force=true&reassign=1`, { headers });
    } finally {
      await admin.close();
    }
  });

  /** The live page, as a visitor who is not signed in sees it. */
  async function livePage(browser) {
    const visitor = await browser.newContext({ storageState: undefined });
    try {
      const response = await visitor.request.get(cacheBust(pageLink));
      expect(response.ok()).toBe(true);
      return await response.text();
    } finally {
      await visitor.close();
    }
  }

  test('a client hides a section: it leaves the live page, stays in the editor, and an admin shows it again', async ({ page, browser }) => {
    test.setTimeout(900_000);
    await login(page);

    expect(await livePage(browser)).toContain(FIRST);

    const context = await browser.newContext({ storageState: undefined });
    const client = await context.newPage();
    try {
      await client.emulateMedia({ reducedMotion: 'reduce' });
      await signIn(client, userName, userPass);
      await openEditor(client, pageId);
      expect(await client.evaluate(() => wp.data.select('core/editor').getEditorSettings().templateLock), 'the page is locked for the client').toBe('all');

      const modal = await openHideWindow(client, 'Hide');
      await modal.getByLabel('Omit from published content').check();
      // The plain line, not WordPress's "hidden in the editor".
      await expect(modal).toContainText('A hidden section stays in the editor, but it does not show on the live page.');
      await expect(modal).not.toContainText('Block will be hidden in the editor');
      await modal.getByRole('button', { name: 'Apply' }).click();
      await expect(modal).toBeHidden();

      expect(await save(client), 'the page lock lets the save through').toBe('');
    } finally {
      await context.close();
    }

    // Gone from the live page, still in the page itself.
    const live = await livePage(browser);
    expect(live).not.toContain(FIRST);
    expect(live).toContain(SECOND);
    const saved = await (await page.request.get(`/wp-json/wp/v2/pages/${pageId}?context=edit`, { headers: { 'X-WP-Nonce': await restNonce(page) } })).json();
    expect(saved.content.raw).toContain(FIRST);
    expect(saved.content.raw).toContain('"blockVisibility":false');

    // An administrator opens the page: the section is still there, hidden, and can be shown.
    await openEditor(page, pageId);
    expect(await firstSection(page)).toEqual({ count: 2, visibility: false });
    const modal = await openHideWindow(page, 'Show');
    await modal.getByLabel('Omit from published content').uncheck();
    await modal.getByRole('button', { name: 'Apply' }).click();
    await expect(modal).toBeHidden();
    expect(await save(page)).toBe('');

    expect(await livePage(browser)).toContain(FIRST);
    expect(await firstSection(page)).toEqual({ count: 2, visibility: null });
  });

  /**
   * Asks the editor what Spectra would be told, the way Spectra asks it: once
   * when a block is registered (to add its setting), then each time its
   * switches are drawn. The stand-in block is registered the way Spectra's
   * filter registers real ones.
   */
  function askLikeSpectra(page) {
    return page.evaluate(() => {
      const ASK = 'spectra.excludedResponsiveConditionsBlocks';
      const excluded = (name) => wp.hooks.applyFilters(ASK, [], name).includes(name);
      wp.hooks.addFilter('blocks.registerBlockType', 'test/spectra-like', (settings, name) => {
        if (name !== 'test/spectra-like' || excluded(name)) return settings;
        return { ...settings, attributes: { ...settings.attributes, responsiveConditions: { type: 'object', default: {} } } };
      });
      wp.blocks.registerBlockType('test/spectra-like', { title: 'Spectra-like', category: 'design', attributes: {}, edit: () => wp.element.createElement('p', null, 'Spectra-like block'), save: () => null });
      const keptAtFirst = !!wp.blocks.getBlockType('test/spectra-like').attributes.responsiveConditions;
      // The editor runs every block's filters again once it has started; so does a plugin that asks for it.
      wp.hooks.addFilter('blocks.registerBlockType', 'test/another-plugin', (settings) => settings);
      wp.data.dispatch('core/blocks').reapplyBlockTypeFilters();
      return {
        settingKept: keptAtFirst && !!wp.blocks.getBlockType('test/spectra-like').attributes.responsiveConditions,
        switchesTakenAway: excluded('test/spectra-like'),
        noName: wp.hooks.applyFilters(ASK, ['core/image']),
      };
    });
  }

  test("Spectra's device switches are taken away from a client and kept for an administrator", async ({ page, browser }) => {
    test.setTimeout(900_000);
    await login(page);

    const context = await browser.newContext({ storageState: undefined });
    const client = await context.newPage();
    try {
      await client.emulateMedia({ reducedMotion: 'reduce' });
      await signIn(client, userName, userPass);
      await openEditor(client, pageId);
      const seen = await askLikeSpectra(client);
      expect(seen.settingKept, 'the setting is on the block, and stays when WordPress registers it again').toBe(true);
      expect(seen.switchesTakenAway, 'the switches are taken away from a client').toBe(true);
      expect(seen.noName, "Spectra's own list is left as it was").toEqual(['core/image']);

      // A block staff hid on mobile still shows as hidden in the mobile preview.
      await client.evaluate(() => {
        const block = wp.blocks.createBlock('test/spectra-like', { responsiveConditions: { hideOnDesktop: false, hideOnTablet: false, hideOnMobile: true } });
        wp.data.dispatch('core/block-editor').resetBlocks([block]);
        wp.data.dispatch('core/editor').setDeviceType('Mobile');
      });
      // Looked up each time: the editor may draw the block in a new frame when the device changes.
      const stand = async () =>
        ((await client.locator('iframe[name="editor-canvas"]').count()) ? client.frameLocator('iframe[name="editor-canvas"]') : client).locator('[data-type="test/spectra-like"]');
      await expect(await stand()).toHaveClass(/spectra-responsive-hidden/, { timeout: 30_000 });
      await client.evaluate(() => wp.data.dispatch('core/editor').setDeviceType('Desktop'));
      await expect(async () => {
        await expect(await stand()).not.toHaveClass(/spectra-responsive-hidden/, { timeout: 2000 });
      }).toPass({ timeout: 30_000 });
    } finally {
      await context.close();
    }

    await openEditor(page, pageId);
    const seen = await askLikeSpectra(page);
    expect(seen.settingKept).toBe(true);
    expect(seen.switchesTakenAway, 'an administrator keeps the switches').toBe(false);
  });
});
