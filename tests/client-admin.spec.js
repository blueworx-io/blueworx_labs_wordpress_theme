/**
 * The Client Admin role.
 *
 * BlueWorx staff keep Administrator. A client gets Client Admin: everything on
 * the CAN list works, everything on the CANNOT list is refused, and the same
 * holds when the client connects Claude, because Claude then works with the
 * client's rights and nothing more. The browser plays the administrator, and
 * a second signed-in browser plays the client.
 */
import { createHash, randomBytes } from 'node:crypto';
import { copyFileSync, rmSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import {
  test,
  expect,
  isPlaceholder,
  ADMIN_USER,
  ADMIN_PASS,
  baseURL,
  LOGIN_PATH,
  login,
  cacheBust,
} from './helpers.js';
import { isHarness } from './test-target.js';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const MU_FILE = path.join(__dirname, '..', '.wp-test', 'wp', 'wp-content', 'mu-plugins', 'bw-test-ability-delete-stand-ins.php');
const MCP = `${baseURL}/blueworx-mcp`;
const CONNECT = '/wp-admin/admin.php?page=blueworx-mcp';
const REDIRECT = 'https://mcp-client.invalid/callback';

const PARAGRAPH = (text) => `<!-- wp:paragraph --><p>${text}</p><!-- /wp:paragraph -->`;
const CONTENT = PARAGRAPH('First words.') + PARAGRAPH('Second words.');

// A page with the things WordPress cleans out of a Client Admin's save: a highlight, a drawing, a map,
// a script and a Spectra block's own CSS. Only the words given change.
const ATTRS = (attrs) => JSON.stringify(attrs).replace(/</g, '\\u003c').replace(/>/g, '\\u003e').replace(/&/g, '\\u0026').replace(/\\"/g, '\\u0022');
const HIGHLIGHT = '<mark style="background-color:rgba(0, 0, 0, 0);color:#ff0000" class="has-inline-color">red</mark>';
const DESIGNED = (words, spectraWords = 'Spectra words') =>
  PARAGRAPH(`${words} ${HIGHLIGHT}`) +
  `<!-- wp:spectra/content ${ATTRS({ text: `${spectraWords} ${HIGHLIGHT}`, spectraCustomCSS: 'a > b{color:red}' })} /-->` +
  '<!-- wp:html --><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24"><path d="M1 1h2" fill="currentColor"/></svg><iframe src="https://example.test/map?a=1&b=2"></iframe><script>var bwTest = 1;</script><!-- /wp:html -->';

const b64url = (buf) => buf.toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');

function fixture(script, ...args) {
  const wpLoad = path.join(__dirname, '..', '.wp-test', 'wp', 'wp-load.php');
  return execFileSync('php', [path.join(__dirname, 'fixtures', script), wpLoad, ...args], { encoding: 'utf8' });
}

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

/** Opens a page in the block editor and clears WordPress's own pop-ups. */
async function openEditor(page, id) {
  await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);
  await expect(page.frameLocator('iframe[name="editor-canvas"]').locator('.editor-styles-wrapper')).toBeVisible({ timeout: 60_000 });
  const overlay = page.locator('.components-modal__screen-overlay');
  const deadline = Date.now() + 20000;
  let clearFor = 0;
  while (Date.now() < deadline && clearFor < 2) {
    if (await overlay.count()) {
      clearFor = 0;
      const close = page.getByRole('dialog').first().getByRole('button', { name: /^close$/i }).first();
      if (await close.count()) {
        await close.click();
      }
      await overlay.first().waitFor({ state: 'hidden', timeout: 5000 }).catch(() => {});
    } else {
      clearFor += 1;
    }
    await page.waitForTimeout(1000);
  }
}

async function callTool(request, token, name, args) {
  const response = await request.post(MCP, {
    headers: { Authorization: `Bearer ${token}`, Accept: 'application/json, text/event-stream' },
    data: { jsonrpc: '2.0', id: 1, method: 'tools/call', params: { name, arguments: args } },
  });
  return (await response.json()).result;
}

/** Connects Claude as whoever is signed in on `page`, and returns the access token. */
async function connect(page, request, clientName) {
  const registration = await request.post(`${baseURL}/blueworx-oauth/register`, {
    data: { client_name: clientName, redirect_uris: [REDIRECT], token_endpoint_auth_method: 'none' },
  });
  expect(registration.status()).toBe(201);
  const clientId = (await registration.json()).client_id;

  const verifier = b64url(randomBytes(40));
  const url = new URL(`${baseURL}/blueworx-oauth/authorize`);
  Object.entries({
    response_type: 'code',
    client_id: clientId,
    redirect_uri: REDIRECT,
    code_challenge: b64url(createHash('sha256').update(verifier).digest()),
    code_challenge_method: 'S256',
    state: 'client-admin-state',
    resource: MCP,
  }).forEach(([key, value]) => url.searchParams.set(key, value));

  let callback = '';
  const watch = (req) => {
    if (req.url().startsWith(REDIRECT)) {
      callback = req.url();
    }
  };
  page.on('request', watch);
  await page.goto(url.toString());
  await page.locator('[data-testid="bw-mcp-allow"]').click();
  await expect.poll(() => callback).toContain('code=');
  page.off('request', watch);

  const token = await request.post(`${baseURL}/blueworx-oauth/token`, {
    form: {
      grant_type: 'authorization_code',
      code: new URL(callback).searchParams.get('code'),
      redirect_uri: REDIRECT,
      client_id: clientId,
      code_verifier: verifier,
    },
  });
  expect(token.status()).toBe(200);
  return (await token.json()).access_token;
}

async function setClaudeSwitch(page, on) {
  await page.goto(CONNECT);
  const box = page.locator('[data-testid="bw-mcp-feature"]');
  if ((await box.isChecked()) !== on) {
    await page.locator('label.bw-switch:has([data-testid="bw-mcp-feature"])').click();
    await page.locator('[data-testid="bw-mcp-save"]').click();
    await page.waitForURL(/page=blueworx-mcp/);
  }
}

test.describe('Client Admin', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );

  test.describe.configure({ mode: 'serial' });
  test.setTimeout(240_000);

  const stamp = Date.now();
  const made = []; // user ids to remove at the end
  const pages = []; // page ids to remove at the end
  let admin; // { page, headers }
  let adminId = 0;
  let client; // { page, headers, id }
  let peerId = 0;
  let editorId = 0;
  let context;

  /** A signed-in browser for a user, with its REST header. */
  async function browserFor(browser, user, pass) {
    const ctx = await browser.newContext({ storageState: undefined });
    const page = await ctx.newPage();
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await signIn(page, user, pass);
    return { ctx, page, headers: { 'X-WP-Nonce': await restNonce(page) } };
  }

  async function makeUser(role, name) {
    const login = `bw-ca-${name}-${stamp}`;
    const password = `${login}!Aa9`;
    const response = await admin.page.request.post('/wp-json/wp/v2/users', {
      headers: admin.headers,
      data: { username: login, email: `${login}@example.test`, password, roles: [role] },
    });
    expect(response.ok(), await response.text()).toBe(true);
    const id = (await response.json()).id;
    made.push(id);
    return { id, login, password };
  }

  test.beforeAll(async ({ browser }) => {
    context = await browser.newContext({ storageState: undefined });
    const page = await context.newPage();
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await login(page);
    admin = { page, headers: { 'X-WP-Nonce': await restNonce(page) } };

    const me = await page.request.get('/wp-json/wp/v2/users/me?context=edit', { headers: admin.headers });
    adminId = (await me.json()).id;

    const ca = await makeUser('blueworx_client_admin', 'client');
    const peer = await makeUser('blueworx_client_admin', 'peer');
    const editor = await makeUser('editor', 'editor');
    peerId = peer.id;
    editorId = editor.id;
    client = { ...(await browserFor(browser, ca.login, ca.password)), id: ca.id };
  });

  test.afterAll(async () => {
    for (const id of pages) {
      await admin.page.request.delete(`/wp-json/wp/v2/pages/${id}?force=true`, { headers: admin.headers });
    }
    for (const id of made) {
      await admin.page.request.delete(`/wp-json/wp/v2/users/${id}?force=true&reassign=${adminId}`, { headers: admin.headers });
    }
    await client?.ctx.close();
    await context?.close();
  });

  test('staff are unchanged, and nobody was switched by itself', async () => {
    const me = await admin.page.request.get('/wp-json/wp/v2/users/me?context=edit', { headers: admin.headers });
    expect((await me.json()).roles).toContain('administrator');

    // Everything a Client Admin is turned away from, an Administrator still opens.
    for (const screen of [
      'plugins.php',
      'plugin-install.php',
      'themes.php',
      'theme-editor.php',
      'tools.php',
      'export.php',
      'site-health.php',
      'options-permalink.php',
      'options-writing.php',
      'options.php',
      'admin.php?page=blueworx-labs-wordpress',
      'admin.php?page=blueworx-support',
      'admin.php?page=blueworx-plugin-check',
      'admin.php?page=blueworx-design',
    ]) {
      const response = await admin.page.request.get(`/wp-admin/${screen}`, { timeout: 90_000 });
      expect(response.status(), screen).toBe(200);
    }

    const plugins = await admin.page.request.get('/wp-json/wp/v2/plugins', { headers: admin.headers });
    expect(plugins.ok()).toBe(true);
  });

  test('the role exists and shows in the role list, after Administrator and before Contributor', async () => {
    await admin.page.goto('/wp-admin/user-new.php');
    await expect(admin.page.locator('input[name="blueworx_user_roles[]"][value="blueworx_client_admin"]')).toHaveCount(1);
    await expect(admin.page.locator('.blueworx-role-choices')).toContainText('Client Admin');
  });

  test('CAN: edit pages, posts and media', async () => {
    const page = await client.page.request.post('/wp-json/wp/v2/pages', {
      headers: client.headers,
      data: { title: `Client page ${stamp}`, status: 'publish', content: CONTENT },
    });
    expect(page.ok(), await page.text()).toBe(true);
    const pageId = (await page.json()).id;
    pages.push(pageId);

    const edited = await client.page.request.post(`/wp-json/wp/v2/pages/${pageId}`, {
      headers: client.headers,
      // Pages a client makes are locked by the page lock, so the words change and the blocks stay.
      data: { content: PARAGRAPH('First words, reworded.') + PARAGRAPH('Second words.') },
    });
    expect(edited.ok(), await edited.text()).toBe(true);

    const post = await client.page.request.post('/wp-json/wp/v2/posts', {
      headers: client.headers,
      data: { title: `Client post ${stamp}`, status: 'publish', content: CONTENT },
    });
    expect(post.ok(), await post.text()).toBe(true);
    const postId = (await post.json()).id;

    const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGP4z8DwHwAFAAH/q842iQAAAABJRU5ErkJggg==', 'base64');
    const media = await client.page.request.post('/wp-json/wp/v2/media', {
      headers: { ...client.headers, 'Content-Disposition': `attachment; filename="client-${stamp}.png"`, 'Content-Type': 'image/png' },
      data: png,
    });
    expect(media.ok(), await media.text()).toBe(true);
    const mediaId = (await media.json()).id;

    await client.page.request.delete(`/wp-json/wp/v2/media/${mediaId}?force=true`, { headers: client.headers });
    await client.page.request.delete(`/wp-json/wp/v2/posts/${postId}?force=true`, { headers: client.headers });
  });

  test('CAN: change menus', async () => {
    // The theme's menus are block menus (the Navigation block), which WordPress keeps
    // as "navigation" posts and asks for edit_theme_options to change.
    const menu = await client.page.request.post('/wp-json/wp/v2/navigation', {
      headers: client.headers,
      data: { title: `Client menu ${stamp}`, status: 'publish', content: '<!-- wp:navigation-link {"label":"Home","url":"/"} /-->' },
    });
    expect(menu.ok(), await menu.text()).toBe(true);
    const id = (await menu.json()).id;

    const changed = await client.page.request.post(`/wp-json/wp/v2/navigation/${id}`, {
      headers: client.headers,
      data: { content: '<!-- wp:navigation-link {"label":"Start","url":"/"} /-->' },
    });
    expect(changed.ok(), await changed.text()).toBe(true);
    await client.page.request.delete(`/wp-json/wp/v2/navigation/${id}?force=true`, { headers: client.headers });
  });

  test('CAN: change the title and tagline, and open Reading and Discussion; CANNOT: permalinks or the other settings', async () => {
    await client.page.goto('/wp-admin/options-general.php');
    const title = await client.page.inputValue('#blogname');
    await client.page.fill('#blogname', `${title} CA`);
    await client.page.click('#submit');
    await expect(client.page.locator('#setting-error-settings_updated, .notice-success')).toBeVisible();
    await expect(client.page.locator('#blogname')).toHaveValue(`${title} CA`);
    await client.page.fill('#blogname', title);
    await client.page.click('#submit');
    await expect(client.page.locator('#blogname')).toHaveValue(title);

    expect((await client.page.request.get('/wp-admin/options-reading.php')).status()).toBe(200);
    expect((await client.page.request.get('/wp-admin/options-discussion.php')).status()).toBe(200);

    for (const screen of ['options-permalink.php', 'options-writing.php', 'options-media.php', 'options-privacy.php', 'options.php']) {
      expect((await client.page.request.get(`/wp-admin/${screen}`)).status(), screen).toBe(403);
    }

    // The new-user role on the General screen offers only roles a Client Admin may give.
    await client.page.goto('/wp-admin/options-general.php');
    const offered = await client.page.locator('#default_role option').evaluateAll((options) => options.map((option) => option.value));
    expect(offered).not.toContain('administrator');
    expect(offered).not.toContain('blueworx_client_admin');
    expect(offered).toContain('subscriber');

    // A hand-made post to a settings group that is not theirs is refused.
    const nonce = await client.page.locator('input[name="_wpnonce"]').first().inputValue();
    const forged = await client.page.request.post('/wp-admin/options.php', {
      form: { option_page: 'permalink', action: 'update', _wpnonce: nonce, permalink_structure: '/%postname%/' },
      maxRedirects: 0,
    });
    expect(forged.status()).not.toBe(302);
    const permalink = await admin.page.request.get('/wp-json/wp/v2/settings', { headers: admin.headers });
    expect(permalink.ok()).toBe(true);
  });

  test('CANNOT: plugins, themes, their files, tools and the rest', async () => {
    for (const screen of [
      'plugins.php',
      'plugin-install.php',
      'plugin-editor.php',
      'themes.php',
      'theme-install.php',
      'theme-editor.php',
      'customize.php',
      'widgets.php',
      'site-editor.php',
      'update-core.php',
      'tools.php',
      'import.php',
      'export.php',
      'site-health.php',
      'export-personal-data.php',
      'erase-personal-data.php',
    ]) {
      expect((await client.page.request.get(`/wp-admin/${screen}`)).status(), screen).toBe(403);
    }

    // The menu does not offer them either.
    await client.page.goto('/wp-admin/index.php');
    const menu = client.page.locator('#adminmenu');
    for (const gone of ['a[href="plugins.php"]', 'a[href="tools.php"]', 'a[href="options-permalink.php"]', 'a[href="theme-editor.php"]']) {
      await expect(menu.locator(gone)).toHaveCount(0);
    }
    await expect(menu.locator('a[href="options-general.php"]').first()).toBeAttached();
    await expect(menu.locator('a[href="edit.php"]').first()).toBeAttached();

    // The API says the same.
    for (const [method, route] of [
      ['get', '/wp-json/wp/v2/plugins'],
      ['post', '/wp-json/wp/v2/plugins'],
      ['get', '/wp-json/wp/v2/themes'],
    ]) {
      const response = await client.page.request[method](route, { headers: client.headers, data: method === 'post' ? { slug: 'hello-dolly' } : undefined });
      expect(response.ok(), `${method} ${route}`).toBe(false);
    }
  });

  test('CANNOT: the theme settings, Support access or Plugin check', async () => {
    for (const screen of [
      'blueworx-labs-wordpress',
      'blueworx-support',
      'blueworx-plugin-check',
      'blueworx-design',
      'blueworx-seo',
      'blueworx-cache',
      'blueworx-sso',
    ]) {
      const response = await client.page.request.get(`/wp-admin/admin.php?page=${screen}`);
      // 403 where the screen is there and not theirs; 404 where WordPress does not even list it for them.
      expect([403, 404], screen).toContain(response.status());
      expect(await response.text(), screen).not.toContain('wp-block-heading bw-');
    }

    await client.page.goto('/wp-admin/index.php');
    const menu = client.page.locator('#adminmenu');
    for (const gone of ['blueworx-labs-wordpress', 'blueworx-support', 'blueworx-plugin-check', 'blueworx-design', 'blueworx-seo']) {
      await expect(menu.locator(`a[href$="page=${gone}"]`)).toHaveCount(0);
    }

    // An action posted by hand is refused as well, in the words of the permission check
    // (and not by something else that also happens to fail, such as a missing nonce).
    for (const action of ['blueworx_save_feature_settings', 'blueworx_toggle_support_feature', 'blueworx_save_consent', 'blueworx_save_admin_menu_order']) {
      const response = await client.page.request.post('/wp-admin/admin-post.php', { form: { action }, maxRedirects: 0 });
      expect(response.ok(), action).toBe(false);
      expect(await response.text(), action).toContain('do not have sufficient permissions');
    }
  });

  test('CAN: Tracking codes, Translation, Email logs, the Google speed check and Connect Claude', async () => {
    for (const screen of ['blueworx-tracking', 'blueworx-translation', 'blueworx-email-log', 'blueworx-speed-check', 'blueworx-mcp', 'blueworx-mcp-changelog']) {
      const response = await client.page.request.get(`/wp-admin/admin.php?page=${screen}`);
      expect(response.status(), screen).toBe(200);
      expect(await response.text(), screen).not.toContain('you are not allowed');
    }
  });

  test('CANNOT: code, custom HTML or unfiltered HTML', async () => {
    const markup = `${PARAGRAPH('Fine words.')}<!-- wp:html --><script id="ca-script">window.caRan = 1;</script><!-- /wp:html -->`;

    const mine = await client.page.request.post('/wp-json/wp/v2/pages', {
      headers: client.headers,
      data: { title: `Client code ${stamp}`, status: 'draft', content: markup },
    });
    expect(mine.ok(), await mine.text()).toBe(true);
    const body = await mine.json();
    pages.push(body.id);
    const stored = await client.page.request.get(`/wp-json/wp/v2/pages/${body.id}?context=edit`, { headers: client.headers });
    expect((await stored.json()).content.raw).not.toContain('<script');

    const staff = await admin.page.request.post('/wp-json/wp/v2/pages', {
      headers: admin.headers,
      data: { title: `Staff code ${stamp}`, status: 'draft', content: markup },
    });
    expect(staff.ok(), await staff.text()).toBe(true);
    const staffBody = await staff.json();
    pages.push(staffBody.id);
    const staffStored = await admin.page.request.get(`/wp-json/wp/v2/pages/${staffBody.id}?context=edit`, { headers: admin.headers });
    expect((await staffStored.json()).content.raw).toContain('<script');

    // In the editor: no Custom HTML block, and no code view. A post, because the page lock
    // would hold a page the client made and shut every block, paragraphs too.
    const draft = await client.page.request.post('/wp-json/wp/v2/posts', {
      headers: client.headers,
      data: { title: `Client editor ${stamp}`, status: 'draft', content: PARAGRAPH('Words.') },
    });
    const draftId = (await draft.json()).id;
    await openEditor(client.page, draftId);
    const editor = await client.page.evaluate(() => {
      const data = wp.data.select('core/block-editor');
      return {
        html: data.getInserterItems().some((item) => item.name === 'core/html'),
        paragraph: data.canInsertBlockType('core/paragraph'),
        code: data.getSettings().codeEditingEnabled,
      };
    });
    expect(editor).toEqual({ html: false, paragraph: true, code: false });
    await client.page.request.delete(`/wp-json/wp/v2/posts/${draftId}?force=true`, { headers: client.headers });
  });

  test('CAN: add and edit users with roles below Administrator; CANNOT: touch an Administrator or a Client Admin', async () => {
    const make = (role, name) =>
      client.page.request.post('/wp-json/wp/v2/users', {
        headers: client.headers,
        data: { username: `${name}-${stamp}`, email: `${name}-${stamp}@example.test`, password: `${name}-${stamp}!Aa9`, roles: [role] },
      });

    const subscriber = await make('subscriber', 'bw-ca-sub');
    expect(subscriber.ok(), await subscriber.text()).toBe(true);
    const subId = (await subscriber.json()).id;
    made.push(subId);

    const edited = await client.page.request.post(`/wp-json/wp/v2/users/${subId}`, { headers: client.headers, data: { name: 'Edited by client' } });
    expect(edited.ok(), await edited.text()).toBe(true);

    const promoted = await client.page.request.post(`/wp-json/wp/v2/users/${subId}`, { headers: client.headers, data: { roles: ['author'] } });
    expect(promoted.ok(), await promoted.text()).toBe(true);
    expect((await promoted.json()).roles).toEqual(['author']);

    // The Users screens offer a Client Admin no Administrator and no Client Admin.
    await client.page.goto('/wp-admin/user-new.php');
    await expect(client.page.locator('input[name="blueworx_user_roles[]"][value="subscriber"]')).toHaveCount(1);
    await expect(client.page.locator('input[name="blueworx_user_roles[]"][value="administrator"]')).toHaveCount(0);
    await expect(client.page.locator('input[name="blueworx_user_roles[]"][value="blueworx_client_admin"]')).toHaveCount(0);

    // Creating, or promoting to, an Administrator or a Client Admin.
    // Nor to an Editor (who can post raw HTML) or BlueWorx's own support and external-viewer roles.
    for (const role of ['administrator', 'blueworx_client_admin', 'editor', 'blueworx_support', 'blueworx_external']) {
      const created = await make(role, `bw-ca-bad-${role}`);
      expect(created.ok(), `create ${role}`).toBe(false);
      const raised = await client.page.request.post(`/wp-json/wp/v2/users/${subId}`, { headers: client.headers, data: { roles: [role] } });
      expect(raised.ok(), `promote to ${role}`).toBe(false);
    }

    // Editing, deleting or demoting an Administrator, another Client Admin or an Editor.
    for (const target of [adminId, peerId, editorId]) {
      const change = await client.page.request.post(`/wp-json/wp/v2/users/${target}`, { headers: client.headers, data: { name: 'Hijacked' } });
      expect(change.ok(), `edit ${target}`).toBe(false);
      const demote = await client.page.request.post(`/wp-json/wp/v2/users/${target}`, { headers: client.headers, data: { roles: ['subscriber'] } });
      expect(demote.ok(), `demote ${target}`).toBe(false);
      const remove = await client.page.request.delete(`/wp-json/wp/v2/users/${target}?force=true&reassign=${client.id}`, { headers: client.headers });
      expect(remove.ok(), `delete ${target}`).toBe(false);
      const screen = await client.page.request.get(`/wp-admin/user-edit.php?user_id=${target}`);
      expect(screen.ok(), `screen ${target}`).toBe(false);
      expect(await screen.text(), `screen ${target}`).toContain('not allowed to edit this user');
    }

    // Their own rights cannot be raised from their own profile either.
    const self = await client.page.request.post(`/wp-json/wp/v2/users/${client.id}`, { headers: client.headers, data: { roles: ['administrator'] } });
    expect(self.ok()).toBe(false);

    // Both accounts are still what they were.
    const check = await admin.page.request.get(`/wp-json/wp/v2/users/${peerId}?context=edit`, { headers: admin.headers });
    expect((await check.json()).roles).toEqual(['blueworx_client_admin']);

    const gone = await client.page.request.delete(`/wp-json/wp/v2/users/${subId}?force=true&reassign=${client.id}`, { headers: client.headers });
    expect(gone.ok(), await gone.text()).toBe(true);
    made.splice(made.indexOf(subId), 1);
    expect(editorId).toBeGreaterThan(0);
  });

  test('CANNOT: change the settings the Settings screens do not offer, through the REST API', async () => {
    const read = await admin.page.request.get('/wp-json/wp/v2/settings', { headers: admin.headers });
    const before = await read.json();

    const own = await client.page.request.post('/wp-json/wp/v2/settings', { headers: client.headers, data: { description: before.description } });
    expect(own.ok(), await own.text()).toBe(true);

    for (const change of [{ email: 'client-changed@example.test' }, { default_category: 1 }, { use_smilies: !before.use_smilies }, { title: before.title, default_post_format: 'aside' }]) {
      const refused = await client.page.request.post('/wp-json/wp/v2/settings', { headers: client.headers, data: change });
      expect(refused.status(), JSON.stringify(change)).toBe(403);
    }

    // The route in another case is the same route to WordPress, and is guarded the same.
    for (const route of ['/wp-json/wp/v2/Settings', '/wp-json/WP/V2/SETTINGS/']) {
      const cased = await client.page.request.post(route, { headers: client.headers, data: { email: 'client-changed@example.test' } });
      expect(cased.status(), route).toBe(403);
    }

    // The admin email is staff's on the General screen too: saving it changes nothing and sends no confirmation.
    await client.page.goto('/wp-admin/options-general.php');
    await client.page.fill('#new_admin_email', 'client-changed@example.test');
    await client.page.click('#submit');
    await expect(client.page.locator('#new_admin_email')).toHaveValue(before.email);
    await expect(client.page.getByText('pending change of the admin email')).toHaveCount(0);

    const after = await (await admin.page.request.get('/wp-json/wp/v2/settings', { headers: admin.headers })).json();
    expect(after.email).toBe(before.email);
    expect(after.use_smilies).toBe(before.use_smilies);
    expect(after.default_post_format).toBe(before.default_post_format);
  });

  test('a locked page stays locked for a Client Admin', async () => {
    const created = await admin.page.request.post('/wp-json/wp/v2/pages', {
      headers: admin.headers,
      data: { title: `Locked for client ${stamp}`, status: 'publish', content: CONTENT, meta: { _blueworx_page_lock: true } },
    });
    expect(created.ok(), await created.text()).toBe(true);
    const id = (await created.json()).id;
    pages.push(id);

    const reworded = await client.page.request.post(`/wp-json/wp/v2/pages/${id}`, {
      headers: client.headers,
      data: { content: PARAGRAPH('First words, reworded.') + PARAGRAPH('Second words.') },
    });
    expect(reworded.ok(), await reworded.text()).toBe(true);

    const added = await client.page.request.post(`/wp-json/wp/v2/pages/${id}`, {
      headers: client.headers,
      data: { content: CONTENT + PARAGRAPH('A third block.') },
    });
    expect(added.status()).toBe(403);
    expect((await added.json()).message).toContain('locked');

    const unlock = await client.page.request.post(`/wp-json/wp/v2/pages/${id}`, { headers: client.headers, data: { meta: { _blueworx_page_lock: false } } });
    expect(unlock.ok()).toBe(false);

    const state = await admin.page.request.get(`/wp-json/wp/v2/pages/${id}?context=edit`, { headers: admin.headers });
    expect((await state.json()).meta._blueworx_page_lock).toBe(true);
  });

  test('changing words on a locked page saves them, and leaves the design and code an Administrator built', async () => {
    const created = await admin.page.request.post('/wp-json/wp/v2/pages', {
      headers: admin.headers,
      data: { title: `Designed for client ${stamp}`, status: 'publish', content: DESIGNED('First words.'), meta: { _blueworx_page_lock: true } },
    });
    expect(created.ok(), await created.text()).toBe(true);
    const id = (await created.json()).id;
    pages.push(id);
    const stored = async () => {
      const response = await admin.page.request.get(`/wp-json/wp/v2/pages/${id}?context=edit`, { headers: admin.headers });
      return (await response.json()).content.raw;
    };
    const save = (content) => client.page.request.post(`/wp-json/wp/v2/pages/${id}`, { headers: client.headers, data: { content } });
    expect(await stored()).toBe(DESIGNED('First words.'));

    const reworded = await save(DESIGNED('New words.', 'New Spectra words'));
    expect(reworded.ok(), await reworded.text()).toBe(true);
    expect(await stored()).toBe(DESIGNED('New words.', 'New Spectra words'));

    // A formula from the editor's Math button leaves the rest as it was.
    const formula = await save(DESIGNED('Sum <math><mi>x</mi><mo>+</mo><mn>1</mn></math>', 'New Spectra words'));
    expect(formula.ok(), await formula.text()).toBe(true);
    expect((await stored()).split('<!-- /wp:paragraph -->')[1]).toBe(DESIGNED('', 'New Spectra words').split('<!-- /wp:paragraph -->')[1]);

    // Code of their own is still taken out, or the save is refused.
    await save(DESIGNED('Evil <script>bwEvil()</script><b onclick="bwEvil()">x</b>', 'New Spectra words'));
    expect(await stored()).not.toMatch(/<script>bwEvil|onclick/);
    expect(await stored()).toContain('<script>var bwTest = 1;</script>');
  });

  test('changing words in the editor on a locked page keeps a highlight as built', async () => {
    const highlighted = (words) => PARAGRAPH(`${words} ${HIGHLIGHT}`) + PARAGRAPH('Plain words.');
    const created = await admin.page.request.post('/wp-json/wp/v2/pages', {
      headers: admin.headers,
      data: { title: `Highlight for client ${stamp}`, status: 'publish', content: highlighted('Kept'), meta: { _blueworx_page_lock: true } },
    });
    expect(created.ok(), await created.text()).toBe(true);
    const id = (await created.json()).id;
    pages.push(id);

    await openEditor(client.page, id);
    const plain = client.page.frameLocator('iframe[name="editor-canvas"]').getByText('Plain words.');
    await plain.click();
    await client.page.keyboard.press('End');
    await client.page.keyboard.type(' And more.');
    const saved = client.page.waitForResponse((response) => response.url().includes(`/wp/v2/pages/${id}`) && response.request().method() === 'POST');
    await client.page.keyboard.press('ControlOrMeta+S');
    expect((await saved).status()).toBe(200);

    const response = await admin.page.request.get(`/wp-json/wp/v2/pages/${id}?context=edit`, { headers: admin.headers });
    const raw = (await response.json()).content.raw;
    expect(raw).toContain('Plain words. And more.');
    expect(raw).toContain(HIGHLIGHT);
  });

  test('the shop, forms, SEO and popup rights follow the Administrator, and nothing else does', async () => {
    test.skip(!isHarness, 'Needs the fixture on the same machine as the site.');

    fixture('client-admin-plugin-caps.php', 'add');
    try {
      const me = await client.page.request.get('/wp-json/wp/v2/users/me?context=edit', { headers: client.headers });
      const caps = (await me.json()).capabilities;

      for (const cap of ['edit_sc_bwtest_products', 'read_sc_bwtest_orders', 'bwtest_surerank_settings', 'bwtest_sureforms_entries', 'bwtest_spectra_popups']) {
        expect(caps[cap], cap).toBe(true);
      }
      expect(caps.bwtest_not_theirs).toBeFalsy();
      for (const cap of ['install_plugins', 'activate_plugins', 'update_plugins', 'delete_plugins', 'edit_plugins', 'install_themes', 'switch_themes', 'edit_themes', 'update_core', 'unfiltered_html', 'import', 'export']) {
        expect(caps[cap], cap).toBeFalsy();
      }
    } finally {
      fixture('client-admin-plugin-caps.php', 'remove');
    }
  });

  test('staff switch a user between Administrator and Client Admin from the Users list', async () => {
    const target = await makeUser('administrator', 'switch');

    await admin.page.goto(`/wp-admin/users.php?s=${encodeURIComponent(target.login)}`);
    const row = admin.page.locator('tr', { hasText: target.login }).first();
    await row.hover();
    await row.locator('[data-testid="bw-switch-client-admin"]').click();
    await expect(admin.page.locator('#message')).toContainText(/changed roles/i);

    let roles = (await (await admin.page.request.get(`/wp-json/wp/v2/users/${target.id}?context=edit`, { headers: admin.headers })).json()).roles;
    expect(roles).toEqual(['blueworx_client_admin']);

    await admin.page.goto(`/wp-admin/users.php?s=${encodeURIComponent(target.login)}`);
    const again = admin.page.locator('tr', { hasText: target.login }).first();
    await again.hover();
    await again.locator('[data-testid="bw-switch-administrator"]').click();
    await expect(admin.page.locator('#message')).toContainText(/changed roles/i);

    roles = (await (await admin.page.request.get(`/wp-json/wp/v2/users/${target.id}?context=edit`, { headers: admin.headers })).json()).roles;
    expect(roles).toEqual(['administrator']);

    // A Client Admin is not offered the switch, and cannot make it by hand.
    await client.page.goto('/wp-admin/users.php');
    await expect(client.page.locator('[data-testid^="bw-switch-"]')).toHaveCount(0);
    const forged = await client.page.request.get(`/wp-admin/admin-post.php?action=blueworx_client_admin_switch&user=${client.id}&to=administrator`);
    expect(forged.ok()).toBe(false);
    const still = await admin.page.request.get(`/wp-json/wp/v2/users/${client.id}?context=edit`, { headers: admin.headers });
    expect((await still.json()).roles).toEqual(['blueworx_client_admin']);
  });

  test.describe('through Claude Connect', () => {
    test.skip(!isHarness, 'Needs the fixture on the same machine as the site.');

    test.beforeAll(() => {
      copyFileSync(path.join(__dirname, 'fixtures', 'approved-plugin-stand-ins.php'), MU_FILE);
    });

    test.afterAll(() => {
      rmSync(MU_FILE, { force: true });
    });

    test('Claude has only the Client Admin\'s rights, no deletes, the page lock, and every change is logged', async ({ request }) => {
      await setClaudeSwitch(admin.page, true);

      try {
        // The client's own Connect Claude screen has no switch and no "disconnect all".
        await client.page.goto(CONNECT);
        await expect(client.page.locator('[data-testid="bw-mcp-feature"]')).toHaveCount(0);
        await expect(client.page.locator('[data-testid="bw-mcp-revoke-all"]')).toHaveCount(0);

        const token = await connect(client.page, request, `Client Admin ${stamp}`);

        // What a Client Admin can do, Claude can: here, add a page.
        const title = `Claude for client ${stamp}`;
        const added = await callTool(request, token, 'create_content', { type: 'page', title, content: CONTENT, status: 'draft' });
        expect(added.isError, JSON.stringify(added)).not.toBe(true);
        const addedId = JSON.parse(added.content[0].text).id;
        pages.push(addedId);

        // The page lock holds for Claude as it does for the client.
        const locked = await admin.page.request.post('/wp-json/wp/v2/pages', {
          headers: admin.headers,
          data: { title: `Locked for Claude ${stamp}`, status: 'publish', content: CONTENT, meta: { _blueworx_page_lock: true } },
        });
        const lockedId = (await locked.json()).id;
        pages.push(lockedId);
        const blocked = await callTool(request, token, 'update_content', { type: 'page', id: lockedId, content: CONTENT + PARAGRAPH('A third block.') });
        expect(blocked.isError).toBe(true);
        expect(blocked.content[0].text).toContain('locked');

        // Claude's change of words is saved, and the design round them stays as built.
        const designed = await admin.page.request.post('/wp-json/wp/v2/pages', {
          headers: admin.headers,
          data: { title: `Designed for Claude ${stamp}`, status: 'publish', content: DESIGNED('First words.'), meta: { _blueworx_page_lock: true } },
        });
        const designedId = (await designed.json()).id;
        pages.push(designedId);
        const reworded = await callTool(request, token, 'update_content', { type: 'page', id: designedId, content: DESIGNED('Words from Claude.') });
        expect(reworded.isError, JSON.stringify(reworded)).not.toBe(true);
        const designedNow = await admin.page.request.get(`/wp-json/wp/v2/pages/${designedId}?context=edit`, { headers: admin.headers });
        expect((await designedNow.json()).content.raw).toBe(DESIGNED('Words from Claude.'));

        // Deleting is for Administrators: the bin tool, a DELETE route, and a delete ability.
        const binned = await callTool(request, token, 'trash_content', { type: 'page', id: addedId });
        expect(binned.isError).toBe(true);
        expect(binned.content[0].text).toContain('Client Admin');
        const removed = await callTool(request, token, 'site_request', { method: 'DELETE', path: `/wp/v2/pages/${addedId}`, query: { force: true } });
        expect(removed.isError).toBe(true);
        const ability = await callTool(request, token, 'site_request', {
          method: 'DELETE',
          path: '/wp-abilities/v1/abilities/surecart/bw-fake-delete-thing/run',
          query: { input: { id: `thing_${stamp}` } },
        });
        expect(ability.isError).toBe(true);
        const stillThere = await admin.page.request.get(`/wp-json/wp/v2/pages/${addedId}?context=edit`, { headers: admin.headers });
        expect((await stillThere.json()).status).toBe('draft');

        // The CANNOT list: plugins, themes, users and permalinks are refused.
        const plugin = await callTool(request, token, 'site_request', { method: 'POST', path: '/wp/v2/plugins', body: { slug: 'hello-dolly' } });
        expect(plugin.isError).toBe(true);
        const plugins = await callTool(request, token, 'site_request', { method: 'GET', path: '/wp/v2/plugins' });
        expect(plugins.isError).toBe(true);
        const theme = await callTool(request, token, 'site_request', { method: 'POST', path: '/wp/v2/themes/twentytwentyfive', body: { status: 'active' } });
        expect(theme.isError).toBe(true);
        const raise = await callTool(request, token, 'site_request', { method: 'POST', path: `/wp/v2/users/${client.id}`, body: { roles: ['administrator'] } });
        expect(raise.isError).toBe(true);
        const settings = await callTool(request, token, 'site_request', { method: 'POST', path: '/wp/v2/settings', body: { permalink_structure: '/%postname%/' } });
        expect(JSON.stringify(settings)).not.toContain('postname');
        const adminRole = await admin.page.request.get(`/wp-json/wp/v2/users/${adminId}?context=edit`, { headers: admin.headers });
        expect((await adminRole.json()).roles).toContain('administrator');

        // The switch on the Connect Claude screen is not theirs, even by hand.
        await client.page.goto(CONNECT);
        const nonce = await client.page.locator('input[name="_wpnonce"]').first().inputValue();
        await client.page.request.post('/wp-admin/admin-post.php', {
          form: { action: 'blueworx_mcp_screen', _wpnonce: nonce, blueworx_mcp_do: 'toggle' },
          maxRedirects: 0,
        });
        await admin.page.goto(CONNECT);
        await expect(admin.page.locator('[data-testid="bw-mcp-feature"]')).toBeChecked();

        // Every change Claude made is in the Claude changelog.
        await admin.page.goto('/wp-admin/admin.php?page=blueworx-mcp-changelog');
        await expect(admin.page.locator('[data-testid="bw-mcp-changelog-row"]', { hasText: title }).first()).toBeVisible();
      } finally {
        await setClaudeSwitch(admin.page, false);
      }
    });
  });
});
