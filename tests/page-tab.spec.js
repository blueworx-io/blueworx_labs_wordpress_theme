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
  restoreAll,
  openSectionFor,
  setFeature,
  featureIsOn,
  saveEnhancements,
} from './helpers.js';

// The settings sidebar is .editor-sidebar, and .edit-post-sidebar in WordPress 6.5.
const SIDEBAR = '.editor-sidebar, .edit-post-sidebar';
const inSidebar = (selector) => `.editor-sidebar ${selector}, .edit-post-sidebar ${selector}`;

const SETTINGS_PATH = '/wp-admin/admin.php?page=blueworx-labs-wordpress';

// What the Page tab lists, in order, for a page on the test site.
const CLIENT_SEES = ['Featured Image', 'Excerpt', 'Status', 'Date'];
const ADMIN_ALSO_SEES = ['Slug', 'Author', 'Template', 'Discussion', 'Parent'];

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
 * Keeps the theme from ever recognising the Actions button, from the moment the
 * page loads until showActionsButton() runs.
 *
 * WordPress may open on the Page tab and draw the button before a test can act,
 * so the class the theme finds it by is taken off as it is drawn. This watcher is
 * set up before any script on the page, so it always runs before the theme's.
 */
async function keepActionsButtonUnseen(page) {
  await page.addInitScript(() => {
    const unname = () => {
      document.querySelectorAll('.editor-all-actions-button').forEach((button) => {
        button.classList.remove('editor-all-actions-button');
        button.setAttribute('data-test-actions-button', '');
      });
    };
    const watcher = new MutationObserver(unname);
    watcher.observe(document, { childList: true, subtree: true, attributes: true, attributeFilter: ['class'] });
    window.__showActionsButton = () => {
      watcher.disconnect();
      document.querySelectorAll('[data-test-actions-button]').forEach((button) => {
        button.classList.add('editor-all-actions-button');
        button.removeAttribute('data-test-actions-button');
      });
    };
  });
}

/**
 * Opens a page in the block editor, clears WordPress's own pop-ups, and opens
 * the page card so every field it lists is on screen. Returns the field names.
 */
async function pageTabFields(page, id) {
  await keepActionsButtonUnseen(page);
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

  // WordPress 7.1 and newer draw the Page tab as a list of fields behind the
  // page's card, which opens on a click. Earlier ones draw rows in a Summary
  // panel. Whichever is on screen is read, so the test follows the editor.
  // Some versions (7.0) draw both a card and the rows, so the card is only
  // taken for the field list when opening it shows fields.
  // The sidebar is opened on the Page tab first: WordPress remembers a closed
  // sidebar, or the Block tab, from the last time the account used the editor.
  if (!(await page.locator(SIDEBAR).count())) {
    await page.getByRole('button', { name: /^settings$/i }).first().click();
  }
  await expect(page.locator(SIDEBAR).first()).toBeVisible();
  // The Actions button is not always on screen (the Block tab, a plugin's
  // sidebar). Without it, a menu that a sidebar button has open is not taken
  // for the Actions menu. This is checked before the theme has seen the button
  // even once, with a sidebar menu opened by hand.
  const closedSidebarMenu = await page.evaluate(async () => {
    const buttonSeen = !!document.querySelector('.editor-all-actions-button');
    const sidebar = document.querySelector('.editor-sidebar, .edit-post-sidebar') || document.querySelector('.interface-complementary-area');
    const trigger = document.createElement('button');
    trigger.setAttribute('aria-haspopup', 'menu');
    trigger.setAttribute('aria-expanded', 'true');
    trigger.setAttribute('aria-controls', 'blueworx-fake-sidebar-menu');
    const menu = document.createElement('div');
    menu.id = 'blueworx-fake-sidebar-menu';
    menu.setAttribute('role', 'menu');
    const item = document.createElement('div');
    item.setAttribute('role', 'menuitem');
    item.textContent = 'Order…';
    menu.appendChild(item);
    sidebar.appendChild(trigger);
    sidebar.appendChild(menu);
    await new Promise((resolve) => setTimeout(resolve, 300));
    const hidden = item.hidden;
    trigger.remove();
    menu.remove();
    window.__showActionsButton();
    return { hidden, buttonSeen };
  });
  const pageTab = page.getByRole('tab', { name: /^(page|post)$/i });
  if (await pageTab.count()) {
    await pageTab.first().click();
  }
  await expect(page.locator(SIDEBAR).first()).toBeVisible();
  const card = page.locator('.editor-post-card-panel').first();
  const fieldLabel = page.locator(inSidebar('.dataforms-layouts-panel__field-label'));
  const rowLabel = page.locator(inSidebar('.editor-post-panel__row-label'));
  await expect(card.or(rowLabel.first()).first()).toBeVisible();
  let layout = 'rows';
  if (await card.count()) {
    await card.click();
    layout = (await fieldLabel.first().waitFor({ state: 'visible', timeout: 10_000 }).then(() => true, () => false)) ? 'fields' : 'rows';
    if (layout === 'fields') {
      await expect(fieldLabel.first()).toBeVisible();
    }
  }
  const labels = await page.evaluate(() =>
    [
      ...document.querySelectorAll(
        '.editor-sidebar .dataforms-layouts-panel__field-label, .editor-sidebar legend, .editor-sidebar .editor-post-panel__row-label, .edit-post-sidebar .dataforms-layouts-panel__field-label, .edit-post-sidebar legend, .edit-post-sidebar .editor-post-panel__row-label'
      ),
    ]
      .filter((el) => el.offsetParent !== null || el.tagName === 'LEGEND')
      .map((el) => el.textContent.trim())
  );

  // The page's actions menu, where "Order" is, on every version that has one.
  let actions = null;
  let scoping = null;
  let closedElsewhere = null;
  const actionsButton = page.getByRole('button', { name: 'Actions', exact: true });
  if (await actionsButton.count()) {
    // With no Actions menu open, a menu with an item called Order is left alone.
    closedElsewhere = await page.evaluate(async () => {
      const menu = document.createElement('div');
      menu.setAttribute('role', 'menu');
      const item = document.createElement('div');
      item.setAttribute('role', 'menuitem');
      item.textContent = 'Order…';
      menu.appendChild(item);
      document.body.appendChild(menu);
      await new Promise((resolve) => setTimeout(resolve, 300));
      const hidden = item.hidden;
      menu.remove();
      return hidden;
    });
    await actionsButton.first().click();
    // The menu fills in a moment after it opens, and "Trash" is the last item
    // WordPress adds, so wait for that before reading what else is there.
    await expect(page.getByRole('menuitem', { name: /^(move to )?trash/i })).toBeVisible({ timeout: 30_000 });
    // Items that open a dialog end in an ellipsis: "Order…".
    actions = (await page.getByRole('menuitem').allInnerTexts()).map((name) => name.replace(/(…|[.]{3})$/, '').trim());
    // The arrow keys walk the menu down to Trash ("Move to Trash" in 6.6), without stalling on an item
    // that is hidden from this person.
    let focused = '';
    for (let press = 0; press < actions.length + 2 && !/^(move to )?trash/i.test(focused); press += 1) {
      await page.keyboard.press('ArrowDown');
      focused = await page.evaluate(() => (document.activeElement && document.activeElement.getAttribute('role') === 'menuitem' ? document.activeElement.textContent.trim() : ''));
    }
    expect(focused, 'the arrow keys reach Trash').toMatch(/^(move to )?trash/i);
    // Typing in the menu is WordPress's own: the theme does not take the keys
    // that find an item by its first letters (so typing "view" is not cut
    // short, and a letter such as Á is found as WordPress finds it), nor the
    // browser's own keys such as / for Quick Find. Each key must reach the page
    // and must not be cancelled.
    // The theme steps in only when an item of the menu is hidden (WordPress 7.2
    // and newer take Order out of the menu, so one is hidden by hand for this
    // check). WordPress and the browser decide for themselves which keys they
    // cancel, so what is watched is whether the theme's script cancels or stops
    // any of the typed keys.
    await page.evaluate(() => {
      const menu = document.activeElement.closest('[role="menu"]');
      const item = [...menu.querySelectorAll('[role="menuitem"]')].reverse().find((el) => el !== document.activeElement && !/^(move to )?trash/i.test(el.textContent.trim()));
      item.setAttribute('data-blueworx-hidden', '');
      item.hidden = true;
      item.style.display = 'none';

      window.__blueworxTaken = [];
      ['preventDefault', 'stopPropagation', 'stopImmediatePropagation'].forEach((method) => {
        const original = Event.prototype[method];
        Event.prototype[method] = function () {
          if (this.type === 'keydown' && /editor-page-tab.js/.test(new Error().stack || '')) {
            window.__blueworxTaken.push(this.key + ':' + method);
          }
          return original.apply(this, arguments);
        };
      });
    });
    for (const key of ['/', 'a', 'v', 'i', 'e', 'w']) {
      await page.keyboard.press(key);
    }
    // Playwright has no key press for an accented letter, so send the event.
    await page.evaluate(() => {
      (document.activeElement || document.body).dispatchEvent(new KeyboardEvent('keydown', { key: 'Á', bubbles: true, cancelable: true }));
    });
    expect(await page.evaluate(() => window.__blueworxTaken), 'the theme leaves the typed keys alone').toEqual([]);
    // "Order" goes only from the page's Actions menu (the one the Actions button
    // has open), not from any other menu that has an item of that name, and
    // whatever else the menu holds (a new page has no Trash, for one).
    scoping = await page.evaluate(async () => {
      const button = document.querySelector('.editor-all-actions-button[aria-expanded="true"]');
      const controlled = button && document.getElementById(button.getAttribute('aria-controls'));
      const menu = controlled && (controlled.matches('[role="menu"]') ? controlled : controlled.querySelector('[role="menu"]'));
      const add = (parent, name) => {
        const item = document.createElement('div');
        item.setAttribute('role', 'menuitem');
        item.textContent = name;
        parent.appendChild(item);
        return item;
      };
      const other = document.createElement('div');
      other.setAttribute('role', 'menu');
      document.body.appendChild(other);
      const elsewhere = add(other, 'Order…');
      const inActions = menu ? add(menu, 'Order…') : null;
      await new Promise((resolve) => setTimeout(resolve, 300));
      const result = { found: !!menu, elsewhere: elsewhere.hidden, inActions: inActions ? inActions.hidden : null };
      other.remove();
      if (inActions) {
        inActions.remove();
      }
      return result;
    });
    await page.keyboard.press('Escape');
  }

  // WordPress 6.5 draws the Author row with no label of its own. The row is
  // put on the screen by hand, and must be hidden for a client only.
  const unlabelledAuthorRow = await page.evaluate(async () => {
    const sidebar = document.querySelector('.editor-sidebar, .edit-post-sidebar');
    const row = document.createElement('div');
    row.className = 'editor-post-author__panel';
    row.textContent = 'Author control';
    sidebar.appendChild(row);
    await new Promise((resolve) => setTimeout(resolve, 300));
    const hidden = row.hidden;
    row.remove();
    return hidden;
  });

  // The editor's real Author control (WordPress 6.5 has no label on it), as it
  // is on screen now, not a stand-in.
  // Only controls that can be seen count: a control the theme hides is not one.
  const authorControls = await page.evaluate(
    () => [...document.querySelectorAll('.editor-sidebar .editor-post-author__panel, .editor-sidebar .editor-post-author, .edit-post-sidebar .editor-post-author__panel, .edit-post-sidebar .editor-post-author')].filter((el) => el.offsetParent !== null).length
  );

  const text = await page.locator(SIDEBAR).first().innerText();

  return { layout, labels, actions, scoping, closedElsewhere, closedSidebarMenu, unlabelledAuthorRow, authorControls, text };
}

/** Selects the page's paragraph and reads the top of the Block tab. */
async function blockTabTop(page) {
  await page.frameLocator('iframe[name="editor-canvas"]').locator('.wp-block-paragraph').first().click();
  const card = page.locator('.editor-sidebar .block-editor-block-card').first();
  await expect(card).toBeVisible();
  return card.innerText();
}

const HINT = 'Type straight on the page to change the words.';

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
    const userIds = [];
    const contexts = [];
    let adminId = 0;
    let commentsWereOff = false;
    let excerptsWereOff = false;
    let context = null;

    try {
      // The theme switches comments off by default, which also takes the
      // Discussion field away from everyone, and Pages have no excerpt until
      // "Page excerpts" is on. Turn comments on and excerpts on for this test so
      // both are there for an admin, and the client can be shown not to get
      // Discussion but to keep Excerpt. Both are put back afterwards.
      await page.goto(SETTINGS_PATH);
      await openSectionFor(page, 'comments');
      const commentsOff = await featureIsOn(page, 'comments');
      await openSectionFor(page, 'page_excerpts');
      const excerptsOff = !(await featureIsOn(page, 'page_excerpts'));
      // Only once both are read: nothing is put back that was never changed.
      commentsWereOff = commentsOff;
      excerptsWereOff = excerptsOff;
      if (commentsWereOff || excerptsWereOff) {
        await setFeature(page, 'comments', false);
        await setFeature(page, 'page_excerpts', true);
        await saveEnhancements(page);
      }

      const me = await page.request.get('/wp-json/wp/v2/users/me?context=edit', { headers });
      expect(me.ok(), await me.text()).toBe(true);
      adminId = (await me.json()).id;

      const created = await page.request.post('/wp-json/wp/v2/pages', {
        headers,
        data: { title: `Page tab ${stamp}`, status: 'publish', comment_status: 'open', meta: { _blueworx_page_lock: true }, content: '<!-- wp:paragraph --><p>Words.</p><!-- /wp:paragraph -->' },
      });
      expect(created.ok(), await created.text()).toBe(true);
      pageId = (await created.json()).id;

      // The admin first, so WordPress's edit lock passes to the client after.
      const admin = await pageTabFields(page, pageId);
      // Which of the two answers this WordPress sends with the page: 7.1 sends
      // neither, 7.2 sends both. The theme changes nothing for an administrator.
      const adminHtml = await page.content();
      const sentWithPage = Object.fromEntries(['view-config', 'entity-actions'].map((name) => [name, new RegExp(`wp\\\\?/v2\\\\?/${name}`).test(adminHtml)]));
      const branch = adminHtml.match(/\bbranch-(\d+)-(\d+)/).slice(1).map(Number);
      if (branch[0] > 7 || (branch[0] === 7 && branch[1] >= 2)) {
        expect(sentWithPage, 'WordPress 7.2 and newer send both with the page').toEqual({ 'view-config': true, 'entity-actions': true });
      }
      if (admin.layout === 'fields') {
        expect(admin.labels).toEqual([...CLIENT_SEES, ...ADMIN_ALSO_SEES]);
      } else {
        // The Summary-panel editors: the rows an admin has are on screen.
        expect(admin.labels.length).toBeGreaterThan(0);
      }
      // Editors that have no Actions menu (6.5) draw page order elsewhere.
      if (admin.layout === 'fields') {
        expect(admin.actions, 'the page editor has an Actions menu').not.toBeNull();
      }
      // WordPress 6.6 has an Actions menu with no Order in it: the item is
      // only expected where the editor draws the field list (7.1 and newer).
      if (admin.layout === 'fields') {
        expect(admin.actions).toContain('Order');
      }
      expect(admin.unlabelledAuthorRow, 'an administrator keeps the Author row').toBe(false);
      expect(await blockTabTop(page), 'an administrator keeps the block descriptions').not.toContain(HINT);
      await page.goto('/wp-admin/edit.php?post_type=page');

      // Both kinds of client: an Editor, and the Client Admin role, which has
      // the right to manage options but is still a client, not staff.
      for (const role of ['editor', 'blueworx_client_admin']) {
        const username = `pw-tab-${role}-${stamp}`;
        const password = `pw-tab-${stamp}!Aa`;
        const user = await page.request.post('/wp-json/wp/v2/users', {
          headers,
          data: { username, email: `${username}@example.test`, password, roles: [role] },
        });
        expect(user.ok(), await user.text()).toBe(true);
        userIds.push((await user.json()).id);

        context = await browser.newContext({ storageState: undefined });
        contexts.push(context);
        const client = await context.newPage();
        // See helpers.js: without this the first link click freezes headless
        // Chromium's rendering and every click after it hangs.
        await client.emulateMedia({ reducedMotion: 'reduce' });
        await signIn(client, username, password);

        // No request gets a custom header (WordPress refuses one when the admin
        // and the REST API are on different domains); the marker is a query
        // argument, on the form and the actions only.
        const seen = [];
        client.on('request', (request) => seen.push({ url: request.url(), headers: request.headers() }));
        const clientSees = await pageTabFields(client, pageId);
        expect(seen.filter((r) => Object.keys(r.headers).some((name) => /blueworx/i.test(name))), 'no custom header is sent').toEqual([]);
        const marked = seen.filter((r) => /blueworx_page_editor=1/.test(r.url));
        expect(marked.filter((r) => !/(view-config|entity-actions)/.test(decodeURIComponent(r.url))), 'only those two are marked').toEqual([]);
        if (clientSees.layout === 'fields') {
          // WordPress 6.5 to 7.0 build the tab without these two requests, so
          // only the newer editors are expected to send them.
          // Whatever WordPress sends with the page must reach the client too, under
          // the marked address, so the editor sends no request for it.
          const html = await client.content();
          for (const [name, sent] of Object.entries(sentWithPage)) {
            if (sent) {
              expect(html, `${name} is preloaded with the marker`).toMatch(new RegExp(`${name}[^"']*blueworx_page_editor=1`));
              expect(seen.filter((r) => r.url.includes(name)).map((r) => r.url), `the preloaded ${name} is not fetched again`).toEqual([]);
            }
          }
          // A request made now is marked.
          const asked = client.waitForRequest((request) => /view-config/.test(request.url()));
          await client.evaluate(() => window.wp.apiFetch({ path: '/wp/v2/view-config?kind=postType&name=page&_fields=form&_blueworx_check=1' }));
          expect((await asked).url(), 'a form request made by the editor is marked').toMatch(/blueworx_page_editor=1/);
          // Every form or actions request that does go out carries the marker.
          const unmarked = seen.filter((r) => /(view-config|entity-actions)/.test(decodeURIComponent(r.url)) && !/blueworx_page_editor=1/.test(r.url));
          expect(unmarked.map((r) => r.url), 'nothing goes out unmarked').toEqual([]);
        }
        for (const hidden of ADMIN_ALSO_SEES) {
          expect(clientSees.labels).not.toContain(hidden);
        }
        if (clientSees.layout === 'fields') {
          expect(clientSees.labels).toEqual(CLIENT_SEES);
        } else {
          // The Summary-panel editors name the publish settings their own way.
          // Each thing a client keeps must still be on the tab.
          expect(clientSees.text).toMatch(/featured image/i);
          expect(clientSees.text).toMatch(/excerpt/i);
          expect(clientSees.labels.some((name) => /^(status|visibility)/i.test(name))).toBe(true);
          expect(clientSees.labels.some((name) => /^(publish|date)/i.test(name))).toBe(true);
        }
        // Page order is an action in the page's menu: not for a client.
        if (clientSees.layout === 'fields') {
          expect(clientSees.actions, 'the page editor has an Actions menu').not.toBeNull();
        }
        if (clientSees.actions) {
          expect(clientSees.actions.length).toBeGreaterThan(0);
          expect(clientSees.actions).not.toContain('Order');
          expect(clientSees.closedElsewhere, 'Order is left alone in a menu while the Actions menu is closed').toBe(false);
          if (clientSees.layout === 'fields') {
            expect(clientSees.scoping, 'Order is hidden in the page menu only').toEqual({ found: true, elsewhere: false, inActions: true });
          }
        }
        expect(clientSees.closedSidebarMenu.hidden, 'Order is left alone in a sidebar menu while the Actions button is off screen').toBe(false);
        expect(clientSees.closedSidebarMenu.buttonSeen, 'the theme had not seen the Actions button yet').toBe(false);
        expect(clientSees.unlabelledAuthorRow, 'the Author row with no label is hidden for a client').toBe(true);
        expect(await blockTabTop(client), 'a client on a locked page is told what they can change').toContain(HINT);
        expect(clientSees.authorControls, 'the real Author control is not on screen for a client').toBe(0);
      }
    } finally {
      // Every step is tried, even if an earlier one fails.
      await restoreAll([
        [
          'settings',
          async () => {
            if (!commentsWereOff && !excerptsWereOff) {
              return;
            }
            await page.goto(SETTINGS_PATH);
            await setFeature(page, 'comments', commentsWereOff);
            await setFeature(page, 'page_excerpts', !excerptsWereOff);
            await saveEnhancements(page);
          },
        ],
        [
          'client browser',
          async () => {
            for (const open of contexts) {
              await open.close();
            }
          },
        ],
        [
          'test page',
          async () => {
            if (pageId) {
              const removed = await page.request.delete(`/wp-json/wp/v2/pages/${pageId}?force=true`, { headers });
              expect(removed.ok(), await removed.text()).toBe(true);
            }
          },
        ],
        [
          'test accounts',
          async () => {
            for (const id of userIds) {
              // Give anything the temporary account owns to the signed-in admin.
              const removed = await page.request.delete(`/wp-json/wp/v2/users/${id}?force=true&reassign=${adminId}`, { headers });
              expect(removed.ok(), await removed.text()).toBe(true);
            }
          },
        ],
      ]);
    }
  });
});
