/**
 * Locked pages.
 *
 * An administrator locks a page; a client can then change its words but not
 * its blocks, and cannot clear the lock. The lock has to hold where a client
 * actually edits — the block editor — and where a connected tool does: the
 * REST API. Both are driven here, as the client, against a page the admin
 * owns, and the admin unlocks it at the end to show that still works.
 */

import {
  test,
  expect,
  isPlaceholder,
  ADMIN_USER,
  ADMIN_PASS,
  LOGIN_PATH,
  login,
  cacheBust,
} from './helpers.js';

const PARAGRAPH = (text) => `<!-- wp:paragraph --><p>${text}</p><!-- /wp:paragraph -->`;
const CONTENT = PARAGRAPH('First words.') + PARAGRAPH('Second words.');

async function restNonce(page) {
  return (await (await page.request.get('/wp-admin/admin-ajax.php?action=rest-nonce')).text()).trim();
}

/**
 * Opens a page in the block editor and gets the welcome tour out of the way.
 * The tour appears a moment after the canvas does, so it is looked for after.
 */
async function openEditor(page, id) {
  await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);
  await expect(page.frameLocator('iframe[name="editor-canvas"]').locator('.editor-styles-wrapper')).toBeVisible({ timeout: 60_000 });
  // Two of WordPress's own pop-ups can sit over the editor: the welcome tour
  // for a first visit, and "someone else is editing" when the other person
  // opened the page moments ago. Neither is ours. They appear a little after
  // the canvas does, so keep clearing them until the screen stays clear.
  const overlay = page.locator('.components-modal__screen-overlay');
  const deadline = Date.now() + 30000;
  let clearFor = 0;
  while (Date.now() < deadline && clearFor < 2) {
    if (await overlay.count()) {
      clearFor = 0;
      const dialog = page.getByRole('dialog').first();
      // "Take over" is drawn as a link to the take-over address, not a button.
      const takeOver = dialog.getByRole('link', { name: /take over/i }).or(dialog.getByRole('button', { name: /take over/i }));
      const close = dialog.getByRole('button', { name: /^close$/i }).first();
      if (await takeOver.count()) {
        await takeOver.first().click();
        await page.waitForLoadState('domcontentloaded');
        await expect(page.frameLocator('iframe[name="editor-canvas"]').locator('.editor-styles-wrapper')).toBeVisible({ timeout: 60_000 });
      } else if (await close.count()) {
        await close.click();
      } else {
        throw new Error('An unexpected pop-up is over the editor: ' + (await dialog.innerText()).slice(0, 400));
      }
      await overlay.first().waitFor({ state: 'hidden', timeout: 5000 }).catch(() => {});
    } else {
      clearFor += 1;
    }
    await page.waitForTimeout(1000);
  }
  await expect(overlay).toHaveCount(0);
}

async function signIn(page, user, pass) {
  await page.goto(cacheBust(LOGIN_PATH));
  await page.fill('#user_login', user);
  await page.fill('#user_pass', pass);
  await page.click('#wp-submit');
  await expect(page.locator('body')).toHaveClass(/wp-admin|wp-core-ui/);
}

test.describe('Locked pages', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );

  test('a client can change the words on a locked page, and nothing else, until an admin unlocks it', async ({ page, browser }) => {
    test.setTimeout(300_000);
    await login(page);
    const nonce = await restNonce(page);
    const headers = { 'X-WP-Nonce': nonce };
    const stamp = Date.now();
    let pageId = 0;
    let userId = 0;
    let freshId = 0;
    let lookalikeId = 0;

    try {
      // The admin makes a page and locks it.
      const created = await page.request.post('/wp-json/wp/v2/pages', {
        headers,
        data: { title: `Locked page ${stamp}`, status: 'publish', content: CONTENT, meta: { _blueworx_page_lock: true } },
      });
      expect(created.ok(), await created.text()).toBe(true);
      const post = await created.json();
      pageId = post.id;
      expect(post.meta._blueworx_page_lock).toBe(true);

      // Searched by its own title: on a busy site the list runs to several screens.
      await page.goto(`/wp-admin/edit.php?post_type=page&s=${encodeURIComponent(`Locked page ${stamp}`)}`);
      await expect(page.locator(`#post-${pageId} .post-state`)).toContainText('Locked');

      // The admin's own panel carries the switch, and it is on. Done before
      // the client opens the page, so WordPress's edit lock passes from the
      // admin to the client rather than the other way round.
      await openEditor(page, pageId);
      const adminPanel = page.locator('.blueworx-page-lock');
      await expect(adminPanel).toBeVisible();
      if ((await adminPanel.locator('.components-panel__body-toggle').getAttribute('aria-expanded')) === 'false') {
        await adminPanel.locator('.components-panel__body-toggle').click();
      }
      await expect(adminPanel.locator('input[type="checkbox"]')).toBeChecked();
      // An administrator is not given the client's hint: wait for the Block tab, then look.
      await page.frameLocator('iframe[name="editor-canvas"]').locator('.wp-block-paragraph').first().click();
      await expect(page.locator('.block-editor-block-inspector')).toBeVisible();
      await expect(page.locator('.blueworx-block-hint')).toHaveCount(0);
      // Leave the editor so the admin is not still "editing" while the client is.
      await page.goto('/wp-admin/edit.php?post_type=page');

      // A client account: an editor, which is as much as any client gets.
      const login = `pw-client-${stamp}`;
      const password = `pw-client-${stamp}!Aa`;
      const user = await page.request.post('/wp-json/wp/v2/users', {
        headers,
        data: { username: login, email: `${login}@example.test`, password, roles: ['editor'] },
      });
      expect(user.ok(), await user.text()).toBe(true);
      userId = (await user.json()).id;

      const context = await browser.newContext({ storageState: undefined });
      const client = await context.newPage();
      // See helpers.js: without this, the first link click freezes headless
      // Chromium's rendering and every click after it hangs.
      await client.emulateMedia({ reducedMotion: 'reduce' });
      await signIn(client, login, password);
      const clientNonce = await restNonce(client);
      const clientHeaders = { 'X-WP-Nonce': clientNonce };

      // Through the API: words yes, blocks no, lock never.
      const reworded = await client.request.post(`/wp-json/wp/v2/pages/${pageId}`, {
        headers: clientHeaders,
        data: { content: PARAGRAPH('First words, reworded.') + PARAGRAPH('Second words.') },
      });
      expect(reworded.ok(), await reworded.text()).toBe(true);

      const added = await client.request.post(`/wp-json/wp/v2/pages/${pageId}`, {
        headers: clientHeaders,
        data: { content: CONTENT + PARAGRAPH('A third block.') },
      });
      expect(added.status()).toBe(403);
      expect((await added.json()).message).toContain('locked');

      const unlockAttempt = await client.request.post(`/wp-json/wp/v2/pages/${pageId}`, {
        headers: clientHeaders,
        data: { meta: { _blueworx_page_lock: false } },
      });
      expect(unlockAttempt.ok()).toBe(false);

      // The words got through and the block did not.
      await page.goto(cacheBust(post.link));
      await expect(page.locator('body')).toContainText('First words, reworded.');
      await expect(page.locator('body')).not.toContainText('A third block.');

      // In the editor: no inserter, and told why.
      await openEditor(client, pageId);
      // The inserter button itself stays drawn in this WordPress; what the
      // editor will actually allow is the thing to check.
      const allowed = await client.evaluate(() => {
        const editor = wp.data.select('core/block-editor');
        return {
          lock: editor.getTemplateLock(),
          canInsert: editor.canInsertBlockType('core/paragraph'),
          canRemove: editor.canRemoveBlock(editor.getBlockOrder()[0]),
          canMove: editor.canMoveBlock(editor.getBlockOrder()[0]),
        };
      });
      expect(allowed).toEqual({ lock: 'all', canInsert: false, canRemove: false, canMove: false });
      // The panel sits on the Page tab, which is what the editor opens on;
      // selecting a block switches the sidebar to the Block tab, so read the
      // panel first.
      const panel = client.locator('.blueworx-page-lock');
      await expect(panel).toBeVisible();
      if ((await panel.locator('.components-panel__body-toggle').getAttribute('aria-expanded')) === 'false') {
        await panel.locator('.components-panel__body-toggle').click();
      }
      await expect(panel).toContainText('This page is locked');
      await expect(panel.locator('input[type="checkbox"]')).toHaveCount(0);
      // The Block tab carries one plain line telling a client what to do, and
      // it is there before any block is picked.
      const hint = client.locator('.blueworx-block-hint');
      await client.getByRole('tab', { name: 'Block', exact: true }).click();
      await expect(client.locator('.block-editor-block-inspector__no-blocks')).toBeVisible();
      await expect(hint).toBeVisible();
      await expect(hint).toContainText('Pick a section in the list on the left');
      await expect(hint).toContainText('Document Overview');
      await expect(hint).toContainText('on the page itself');

      // Picking a block leaves the line in place, and the first click puts the
      // cursor in the text: typing straight away lands in the block.
      const canvas = client.frameLocator('iframe[name="editor-canvas"]');
      await canvas.locator('.wp-block-paragraph').first().click();
      await expect(client.getByRole('button', { name: 'Move up' })).toHaveCount(0);
      await expect(hint).toBeVisible();
      await client.keyboard.type('Typed at once. ');
      await expect(canvas.locator('.wp-block-paragraph').first()).toContainText('Typed at once.');
      await expect(client.locator('.blueworx-block-hint')).toHaveCount(1);

      // A new page is locked from the start but has no sections yet, so the
      // client is still adding them: no hint about picking one from the list.
      const fresh = await client.request.post('/wp-json/wp/v2/pages', {
        headers: clientHeaders,
        data: { title: `New client page ${stamp}`, status: 'draft' },
      });
      expect(fresh.ok(), await fresh.text()).toBe(true);
      const freshPost = await fresh.json();
      freshId = freshPost.id;
      expect(freshPost.meta._blueworx_page_lock).toBe(true);
      // Text that only looks like a block comment is not a section, so the page lock's own check finds none.
      const hintFor = async (id) => (await (await client.request.get(`/wp-json/wp/v2/pages/${id}?context=edit&_fields=blueworx_page_hint`, { headers: clientHeaders })).json()).blueworx_page_hint;
      expect(await hintFor(freshId)).toBe(false);
      const lookalike = await client.request.post('/wp-json/wp/v2/pages', {
        headers: clientHeaders,
        data: { title: `Look-alike page ${stamp}`, status: 'draft', content: 'Plain words <!-- wp:Notes -->' },
      });
      expect(lookalike.ok(), await lookalike.text()).toBe(true);
      lookalikeId = (await lookalike.json()).id;
      expect(await hintFor(lookalikeId)).toBe(false);
      expect(await hintFor(pageId)).toBe(true);
      const second = await context.newPage();
      await second.emulateMedia({ reducedMotion: 'reduce' });
      await openEditor(second, freshId);
      // A section block the page lock offers this client: the theme's own header
      // block when the site has it, otherwise the first one on offer.
      const inserted = await second.evaluate(() => {
        const editor = wp.data.select('core/block-editor');
        const offered = editor.getInserterItems().map((item) => item.name);
        const name = offered.includes('blueworx/header-actions') ? 'blueworx/header-actions' : offered[0];
        if (!name) return '';
        wp.data.dispatch('core/block-editor').insertBlock(wp.blocks.createBlock(name));
        return name;
      });
      expect(inserted, 'the page lock offers this client at least one section block').not.toBe('');
      await second.getByRole('tab', { name: 'Block', exact: true }).click();
      await expect(second.locator('.block-editor-block-inspector')).toBeVisible();
      await expect(second.locator('.blueworx-block-hint')).toHaveCount(0);
      await second.close();

      // The admin unlocks, in their own session, while the client has the page
      // open. The client's open editor asks the server again, so the line goes
      // without a reload.
      const unlocked = await page.request.post(`/wp-json/wp/v2/pages/${pageId}`, {
        headers,
        data: { meta: { _blueworx_page_lock: false } },
      });
      expect(unlocked.ok(), await unlocked.text()).toBe(true);
      expect((await unlocked.json()).meta._blueworx_page_lock).toBe(false);
      await expect(hint).toHaveCount(0, { timeout: 60_000 });

      const addedNow = await client.request.post(`/wp-json/wp/v2/pages/${pageId}`, {
        headers: clientHeaders,
        data: { content: CONTENT + PARAGRAPH('A third block.') },
      });
      expect(addedNow.ok(), await addedNow.text()).toBe(true);
      await context.close();
    } finally {
      if (pageId) await page.request.delete(`/wp-json/wp/v2/pages/${pageId}?force=true`, { headers });
      if (lookalikeId) await page.request.delete(`/wp-json/wp/v2/pages/${lookalikeId}?force=true`, { headers });
      if (freshId) await page.request.delete(`/wp-json/wp/v2/pages/${freshId}?force=true`, { headers });
      if (userId) await page.request.delete(`/wp-json/wp/v2/users/${userId}?force=true&reassign=1`, { headers });
    }
  });
});

test.describe('Locked pages with Spectra blocks', () => {
  test.skip(isPlaceholder || !ADMIN_USER || !ADMIN_PASS, 'No site credentials are set.');

  const SPECTRA = (attrs) => `<!-- wp:spectra/content ${JSON.stringify(attrs)} /-->`;

  test('a client can change the words of a Spectra block on a locked page, but not its colour', async ({ page, browser }) => {
    test.setTimeout(240_000);
    await login(page);
    const headers = { 'X-WP-Nonce': await restNonce(page) };
    const stamp = Date.now();
    let pageId = 0;
    let userId = 0;

    try {
      const created = await page.request.post('/wp-json/wp/v2/pages', {
        headers,
        data: {
          title: `Locked Spectra page ${stamp}`,
          status: 'publish',
          content: SPECTRA({ text: 'Original words', textColor: '#111111' }),
          meta: { _blueworx_page_lock: true },
        },
      });
      expect(created.ok(), await created.text()).toBe(true);
      pageId = (await created.json()).id;

      const login = `pw-spectra-${stamp}`;
      const password = `pw-spectra-${stamp}!Aa`;
      const user = await page.request.post('/wp-json/wp/v2/users', {
        headers,
        data: { username: login, email: `${login}@example.test`, password, roles: ['editor'] },
      });
      expect(user.ok(), await user.text()).toBe(true);
      userId = (await user.json()).id;

      const context = await browser.newContext({ storageState: undefined });
      const client = await context.newPage();
      await client.emulateMedia({ reducedMotion: 'reduce' });
      await signIn(client, login, password);
      const clientHeaders = { 'X-WP-Nonce': await restNonce(client) };

      // The words change.
      const reworded = await client.request.post(`/wp-json/wp/v2/pages/${pageId}`, {
        headers: clientHeaders,
        data: { content: SPECTRA({ text: 'New words', textColor: '#111111' }) },
      });
      expect(reworded.ok(), await reworded.text()).toBe(true);

      // The colour does not.
      const recoloured = await client.request.post(`/wp-json/wp/v2/pages/${pageId}`, {
        headers: clientHeaders,
        data: { content: SPECTRA({ text: 'New words', textColor: '#ff0000' }) },
      });
      expect(recoloured.status()).toBe(403);
      expect((await recoloured.json()).message).toContain('locked');

      // And a second block still cannot be added.
      const added = await client.request.post(`/wp-json/wp/v2/pages/${pageId}`, {
        headers: clientHeaders,
        data: { content: SPECTRA({ text: 'New words', textColor: '#111111' }) + SPECTRA({ text: 'Extra' }) },
      });
      expect(added.status()).toBe(403);
      await context.close();
    } finally {
      if (pageId) await page.request.delete(`/wp-json/wp/v2/pages/${pageId}?force=true`, { headers });
      if (userId) await page.request.delete(`/wp-json/wp/v2/users/${userId}?force=true&reassign=1`, { headers });
    }
  });
});
