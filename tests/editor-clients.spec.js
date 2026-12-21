/**
 * Code view and the Custom HTML block.
 *
 * Client logins (an editor, which is as much as any client gets) have neither
 * on an unlocked page or on a blog post, but a Custom HTML block already on a
 * page still shows. Administrators keep both.
 */
/* global wp */
import { randomBytes } from 'node:crypto';
import { test, expect, isPlaceholder, ADMIN_USER, ADMIN_PASS, LOGIN_PATH, login, cacheBust } from './helpers.js';

const EXISTING =
  '<!-- wp:html --><div class="already-here">Old custom HTML</div><!-- /wp:html -->' +
  '<!-- wp:paragraph --><p>Keep me</p><!-- /wp:paragraph -->';

async function restNonce(page) {
  return (await (await page.request.get('/wp-admin/admin-ajax.php?action=rest-nonce')).text()).trim();
}

async function signIn(page, user, pass) {
  await page.goto(cacheBust(LOGIN_PATH));
  await page.fill('#user_login', user);
  await page.fill('#user_pass', pass);
  await page.click('#wp-submit');
  await expect(page.locator('body')).toHaveClass(/wp-admin|wp-core-ui/);
}

/** Opens the editor and reads what it offers the person in it. */
async function whatTheEditorOffers(page, id) {
  await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);
  await page.waitForFunction(
    () => window.wp && wp.data && wp.data.select('core/block-editor') && wp.data.select('core/block-editor').getBlocks().length > 0,
    null,
    { timeout: 60_000 }
  );
  return page.evaluate(() => {
    const editor = wp.data.select('core/block-editor');
    const existing = editor.getBlocks().find((block) => block.name === 'core/html');
    return {
      codeEditing: editor.getSettings().codeEditingEnabled,
      offersHtml: editor.getInserterItems().some((item) => item.name === 'core/html'),
      offersParagraph: editor.getInserterItems().some((item) => item.name === 'core/paragraph'),
      existingHtml: existing ? existing.isValid && String(existing.originalContent).includes('Old custom HTML') : null,
    };
  });
}

test.describe('Code view and Custom HTML', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );

  test('an administrator keeps both, a client login has neither', async ({ page, browser }) => {
    test.setTimeout(300_000);
    await login(page);
    const headers = { 'X-WP-Nonce': await restNonce(page) };
    const stamp = Date.now();
    const made = { page: 0, post: 0 };
    let userId = 0;
    let adminId = 1;

    try {
      for (const [type, route] of [['page', 'pages'], ['post', 'posts']]) {
        const created = await page.request.post(`/wp-json/wp/v2/${route}`, {
          headers,
          data: {
            title: `Code view ${type} ${stamp}`,
            status: 'draft',
            content: EXISTING,
            // New pages start locked; this one is the unlocked kind.
            ...('page' === type ? { meta: { _blueworx_page_lock: false } } : {}),
          },
        });
        expect(created.ok(), await created.text()).toBe(true);
        made[type] = (await created.json()).id;
      }

      const me = await page.request.get('/wp-json/wp/v2/users/me', { headers });
      expect(me.ok(), await me.text()).toBe(true);
      adminId = (await me.json()).id;
      expect(Number.isInteger(adminId)).toBe(true);
      const login_name = `pw-code-${stamp}`;
      const password = `${randomBytes(18).toString('base64url')}!Aa1`;
      const user = await page.request.post('/wp-json/wp/v2/users', {
        headers,
        data: { username: login_name, email: `${login_name}@example.test`, password, roles: ['editor'] },
      });
      expect(user.ok(), await user.text()).toBe(true);
      userId = (await user.json()).id;

      // The administrator first, so the edit lock passes to the client after.
      for (const type of ['page', 'post']) {
        const offered = await whatTheEditorOffers(page, made[type]);
        expect(offered.codeEditing, `admin code editor on a ${type}`).not.toBe(false);
        expect(offered.offersHtml, `admin Custom HTML on a ${type}`).toBe(true);
        await page.goto('/wp-admin/index.php');
      }

      const context = await browser.newContext({ storageState: undefined });
      const client = await context.newPage();
      await client.emulateMedia({ reducedMotion: 'reduce' });
      await signIn(client, login_name, password);

      for (const type of ['page', 'post']) {
        const offered = await whatTheEditorOffers(client, made[type]);
        expect(offered.offersParagraph, `client still gets other blocks on a ${type}`).toBe(true);
        expect(offered.codeEditing, `client code editor on a ${type}`).toBe(false);
        expect(offered.offersHtml, `client Custom HTML on a ${type}`).toBe(false);
        expect(offered.existingHtml, `existing Custom HTML on a ${type} still loads`).toBe(true);

        // The existing block draws its HTML in the editor, read-only (the
        // editor canvas is a frame on some setups and the page itself on others).
        const canvas = (await client.locator('iframe[name="editor-canvas"]').count())
          ? client.frameLocator('iframe[name="editor-canvas"]')
          : client;
        const shown = canvas.locator('[data-type="core/html"].blueworx-custom-html-read-only').first();
        await expect(shown).toBeVisible({ timeout: 60_000 });
        await expect(shown.frameLocator('iframe').first().locator('.already-here')).toHaveText('Old custom HTML', {
          timeout: 30_000,
        });

        // Each change runs on the page as it opened, and reports what is left.
        const after = async (change) => {
          await client.evaluate(change);
          await client.waitForTimeout(1500);
          return client.evaluate(() => {
            const all = wp.data.select('core/block-editor').getClientIdsWithDescendants();
            const names = all.map((id) => wp.data.select('core/block-editor').getBlockName(id));
            const content = wp.data.select('core/editor').getEditedPostContent();
            return {
              html: names.filter((name) => name === 'core/html').length,
              keep: content.includes('Keep me'),
              old: content.includes('Old custom HTML'),
              grouped: names.includes('core/group'),
            };
          });
        };
        const htmlId = 'wp.data.select("core/block-editor").getClientIdsWithDescendants().find((id) => wp.data.select("core/block-editor").getBlockName(id) === "core/html")';

        // Duplicate, Duplicate of a locked one, and adding one outright are undone.
        let state = await after(`wp.data.dispatch('core/block-editor').duplicateBlocks([${htmlId}])`);
        expect(state, `duplicate refused on a ${type}`).toMatchObject({ html: 1, keep: true, old: true });
        state = await after(`(() => {
          const id = ${htmlId};
          wp.data.dispatch('core/block-editor').updateBlockAttributes(id, { lock: { remove: true } });
          wp.data.dispatch('core/block-editor').duplicateBlocks([id]);
        })()`);
        expect(state, `locked duplicate refused on a ${type}`).toMatchObject({ html: 1, keep: true, old: true });
        state = await after(`wp.data.dispatch('core/block-editor').insertBlock(wp.blocks.createBlock('core/html', { content: '<p>New</p>' }))`);
        expect(state, `new Custom HTML refused on a ${type}`).toMatchObject({ html: 1, keep: true, old: true });

        // Pasting a copy over other blocks keeps the blocks it would have replaced.
        state = await after(`(() => {
          const editor = wp.data.select('core/block-editor');
          const keep = editor.getBlocks().find((block) => block.name === 'core/paragraph').clientId;
          const copy = wp.blocks.parse(wp.blocks.serialize(editor.getBlock(${htmlId})));
          wp.data.dispatch('core/block-editor').replaceBlocks([keep], copy);
        })()`);
        expect(state, `paste over a paragraph refused, paragraph kept on a ${type}`).toMatchObject({ html: 1, keep: true, old: true });

        // A Group holding a copy is refused too.
        state = await after(`(() => {
          const editor = wp.data.select('core/block-editor');
          const copy = wp.blocks.parse(wp.blocks.serialize(editor.getBlock(${htmlId})));
          wp.data.dispatch('core/block-editor').insertBlock(wp.blocks.createBlock('core/group', {}, copy));
        })()`);
        expect(state, `Group with a copy refused on a ${type}`).toMatchObject({ html: 1, grouped: false });

        // Cut and paste moves the existing block rather than losing it.
        state = await after(`(() => {
          const editor = wp.data.select('core/block-editor');
          const id = ${htmlId};
          const copy = wp.blocks.parse(wp.blocks.serialize(editor.getBlock(id)));
          wp.data.dispatch('core/block-editor').updateBlockAttributes(id, { lock: undefined });
          wp.data.dispatch('core/block-editor').removeBlocks([id], false);
          wp.data.dispatch('core/block-editor').insertBlocks(copy, 0);
        })()`);
        expect(state, `cut and paste keeps it on a ${type}`).toMatchObject({ html: 1, keep: true, old: true });

        // Restoring the browser's backup of the page keeps it too.
        state = await after(`wp.data.dispatch('core/editor').resetEditorBlocks(
          wp.blocks.parse(wp.data.select('core/editor').getCurrentPostAttribute('content'))
        )`);
        expect(state, `backup restore keeps it on a ${type}`).toMatchObject({ html: 1, keep: true, old: true });

        await client.goto('/wp-admin/index.php');
      }
      await context.close();
    } finally {
      for (const [type, route] of [['page', 'pages'], ['post', 'posts']]) {
        if (made[type]) await page.request.delete(`/wp-json/wp/v2/${route}/${made[type]}?force=true`, { headers });
      }
      if (userId) {
        const removed = await page.request.delete(`/wp-json/wp/v2/users/${userId}?force=true&reassign=${adminId}`, { headers });
        expect(removed.ok(), await removed.text()).toBe(true);
      }
    }
  });

  test('a refused backup or older version leaves the page as it was, every time it is tried', async ({ page, browser }) => {
    test.setTimeout(240_000);
    await login(page);
    const headers = { 'X-WP-Nonce': await restNonce(page) };
    const stamp = Date.now();
    const pages = [];
    let userId = 0;
    let adminId = 1;
    let context = null;

    try {
      for (const content of [EXISTING, '<!-- wp:paragraph --><p>Another page</p><!-- /wp:paragraph -->']) {
        const created = await page.request.post('/wp-json/wp/v2/pages', {
          headers,
          data: { title: `Backup ${stamp}`, status: 'draft', content, meta: { _blueworx_page_lock: false } },
        });
        expect(created.ok(), await created.text()).toBe(true);
        pages.push((await created.json()).id);
      }
      const [id, other] = pages;
      const changed = await page.request.post(`/wp-json/wp/v2/pages/${id}`, { headers, data: { title: `Backup saved ${stamp}` } });
      expect(changed.ok(), await changed.text()).toBe(true);
      const listed = await page.request.get(`/wp-json/wp/v2/pages/${id}/revisions?context=edit`, { headers });
      expect(listed.ok(), await listed.text()).toBe(true);
      const older = (await listed.json()).find((revision) => revision.content.raw.includes('Old custom HTML'));
      expect(older, 'the page has an older version with the Custom HTML in it').toBeTruthy();

      adminId = (await (await page.request.get('/wp-json/wp/v2/users/me', { headers })).json()).id;
      const name = `pw-backup-${stamp}`;
      const password = `${randomBytes(18).toString('base64url')}!Aa1`;
      const user = await page.request.post('/wp-json/wp/v2/users', {
        headers,
        data: { username: name, email: `${name}@example.test`, password, roles: ['editor'] },
      });
      expect(user.ok(), await user.text()).toBe(true);
      userId = (await user.json()).id;

      context = await browser.newContext({ storageState: undefined });
      const client = await context.newPage();
      await client.emulateMedia({ reducedMotion: 'reduce' });
      await signIn(client, name, password);

      // A backup holding Custom HTML the page never had, there before the page opens.
      await client.evaluate((post) => {
        window.sessionStorage.setItem(
          `wp-autosave-block-editor-post-${post}`,
          JSON.stringify({ post_title: 'Backup', excerpt: '', content: '<!-- wp:html --><p>Never on the page</p><!-- /wp:html -->' })
        );
      }, id);
      await whatTheEditorOffers(client, id);

      const backup = await client.evaluate(async ([post, away]) => {
        const editor = wp.data.dispatch('core/editor');
        const title = () => wp.data.select('core/editor').getEditedPostAttribute('title');
        // The first thing the editor does when it restores a backup.
        const restore = async (to) => {
          try { await editor.editPost({ title: to, excerpt: '' }); } catch { /* A refusal. */ }
          return title() === to;
        };
        const wordsOnly = () => window.sessionStorage.setItem(
          `wp-autosave-block-editor-post-${post}`,
          JSON.stringify({ post_title: 'Backup', excerpt: '', content: '<!-- wp:paragraph --><p>Only words</p><!-- /wp:paragraph -->' })
        );
        // The editor's offer to restore the backup, and waiting for a new one to go up.
        const offer = () => wp.data.select('core/notices').getNotices().find((notice) => 'wpEditorAutosaveRestore' === notice.id);
        const newOffer = async (than) => {
          for (let tries = 0; tries < 100; tries++) {
            const now = offer();
            if (now && now !== than) return true;
            await new Promise((resolve) => setTimeout(resolve, 100));
          }
          return false;
        };
        const offered = await newOffer(undefined);
        const asOpened = await restore('First');
        // A later backup takes its place in storage, but the editor still offers the first.
        wordsOnly();
        const replaced = await restore('Second');
        // Leaving for another page and coming back makes the editor look again.
        const before = offer();
        await wp.data.resolveSelect('core').getEntityRecord('postType', 'page', away);
        editor.setEditedPost('page', away);
        await new Promise((resolve) => setTimeout(resolve, 500));
        wordsOnly();
        editor.setEditedPost('page', post);
        const offeredAgain = await newOffer(before);
        const cameBack = await restore('Third');
        return { offered, asOpened, replaced, offeredAgain, cameBack };
      }, [id, other]);
      expect.soft(backup, 'only the backup the editor is offering is judged').toEqual({
        offered: true,
        asOpened: false,
        replaced: false,
        offeredAgain: true,
        cameBack: true,
      });

      // The older version goes back in while the page still has its Custom HTML. Once
      // that is deleted and saved, the same version is refused, although the editor
      // has it already, and the words not saved yet are neither lost nor saved.
      await whatTheEditorOffers(client, id);
      const version = await client.evaluate(async (revision) => {
        const { unlock } = wp.privateApis.__dangerousOptInToUnstableAPIsOnlyForCoreModules(
          'I acknowledge private features are not for use in themes or plugins and doing so will break in the next version of WordPress.',
          '@wordpress/editor'
        );
        const editor = wp.data.dispatch('core/editor');
        const select = wp.data.select('core/editor');
        const restoreRevision = unlock(editor).restoreRevision;
        if (!restoreRevision) { return null; }
        const restore = async () => {
          try { await restoreRevision(revision); return 'restored'; } catch { return 'refused'; }
        };
        const first = await restore();
        const blocks = wp.data.select('core/block-editor').getBlocks();
        wp.data.dispatch('core/block-editor').removeBlocks(blocks.filter((block) => 'core/html' === block.name).map((block) => block.clientId), false);
        await editor.savePost();
        const savedWithout = !select.getCurrentPostAttribute('content').includes('Old custom HTML');
        await editor.editPost({ title: 'Not saved yet' });
        const second = await restore();
        return {
          first,
          savedWithout,
          second,
          saved: 'Not saved yet' === select.getCurrentPostAttribute('title'),
          kept: 'Not saved yet' === select.getEditedPostAttribute('title'),
          html: select.getEditedPostContent().includes('Old custom HTML'),
        };
      }, older.id);
      // Editors before this way of restoring have the older screen, which PHP guards.
      if (version) {
        expect(version).toEqual({ first: 'restored', savedWithout: true, second: 'refused', saved: false, kept: true, html: false });
      }
    } finally {
      if (context) await context.close();
      for (const made of pages) await page.request.delete(`/wp-json/wp/v2/pages/${made}?force=true`, { headers });
      if (userId) {
        const removed = await page.request.delete(`/wp-json/wp/v2/users/${userId}?force=true&reassign=${adminId}`, { headers });
        expect(removed.ok(), await removed.text()).toBe(true);
      }
    }
  });
});
