/**
 * The page editor's Page tab.
 *
 * A client keeps the title, featured image, excerpt and publish settings
 * (status and date). The template, discussion, author, slug and page order are
 * for administrators, who still see all of them.
 *
 * Hiding goes by WordPress's own names for these controls (see
 * includes/page-tab.php). The lists here are what a person sees on the screen,
 * deliberately NOT the names the theme uses: if WordPress renames one, the
 * control comes back for the client, or goes missing for the admin, and this
 * test fails.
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

// What the Page tab lists, in order, for a page on the test site.
const CLIENT_SEES = ['Featured Image', 'Excerpt', 'Status', 'Date'];
const ADMIN_ALSO_SEES = ['Slug', 'Author', 'Template', 'Parent'];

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

/**
 * Opens a page in the block editor, clears WordPress's own pop-ups, and opens
 * the page card so every field it lists is on screen. Returns the field names.
 */
async function pageTabFields(page, id) {
  await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);
  await expect(page.frameLocator('iframe[name="editor-canvas"]').locator('.editor-styles-wrapper')).toBeVisible({ timeout: 60_000 });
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
        // The admin had the page open a moment ago; the client takes it over.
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

  // The Page tab opens on the page's card; its fields show once it is opened.
  const card = page.locator('.editor-post-card-panel');
  await expect(card).toBeVisible();
  await card.click();
  await expect(page.locator('.editor-sidebar .dataforms-layouts-panel__field-label').first()).toBeVisible();
  return page.evaluate(() =>
    [...document.querySelectorAll('.editor-sidebar .dataforms-layouts-panel__field-label, .editor-sidebar legend')].map((el) =>
      el.textContent.trim()
    )
  );
}

test.describe('The Page tab in the editor', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );

  test('a client sees the title, image, excerpt and publish settings, and an admin still sees everything', async ({ page, browser }) => {
    test.setTimeout(300_000);
    await login(page);
    const headers = { 'X-WP-Nonce': await restNonce(page) };
    const stamp = Date.now();
    let pageId = 0;
    let userId = 0;
    let context = null;

    try {
      const created = await page.request.post('/wp-json/wp/v2/pages', {
        headers,
        data: { title: `Page tab ${stamp}`, status: 'publish', content: '<!-- wp:paragraph --><p>Words.</p><!-- /wp:paragraph -->' },
      });
      expect(created.ok(), await created.text()).toBe(true);
      pageId = (await created.json()).id;

      // The admin first, so WordPress's edit lock passes to the client after.
      const adminFields = await pageTabFields(page, pageId);
      expect(adminFields).toEqual([...CLIENT_SEES, ...ADMIN_ALSO_SEES]);
      await page.goto('/wp-admin/edit.php?post_type=page');

      const username = `pw-tab-${stamp}`;
      const password = `pw-tab-${stamp}!Aa`;
      const user = await page.request.post('/wp-json/wp/v2/users', {
        headers,
        data: { username, email: `${username}@example.test`, password, roles: ['editor'] },
      });
      expect(user.ok(), await user.text()).toBe(true);
      userId = (await user.json()).id;

      context = await browser.newContext({ storageState: undefined });
      const client = await context.newPage();
      // See helpers.js: without this the first link click freezes headless
      // Chromium's rendering and every click after it hangs.
      await client.emulateMedia({ reducedMotion: 'reduce' });
      await signIn(client, username, password);

      const clientFields = await pageTabFields(client, pageId);
      expect(clientFields).toEqual(CLIENT_SEES);
      for (const hidden of ADMIN_ALSO_SEES) {
        expect(clientFields).not.toContain(hidden);
      }

      // The old per-panel editors also draw by panel name: the panels are
      // taken out for the client and are still there for the admin.
      const removed = await client.evaluate(() => {
        const editor = wp.data.select('core/editor');
        return ['template', 'discussion-panel', 'post-link', 'page-attributes'].map((name) => editor.isEditorPanelRemoved(name));
      });
      expect(removed).toEqual([true, true, true, true]);
    } finally {
      if (context) {
        await context.close();
      }
      if (pageId) {
        await page.request.delete(`/wp-json/wp/v2/pages/${pageId}?force=true`, { headers });
      }
      if (userId) {
        await page.request.delete(`/wp-json/wp/v2/users/${userId}?force=true&reassign=1`, { headers });
      }
    }
  });
});
