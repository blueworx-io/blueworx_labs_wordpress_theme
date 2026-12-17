// `test` comes from helpers.js, not '@playwright/test': it carries the fixture
// that opts out of core's wp-admin view transitions.
import { createHash, randomBytes } from 'node:crypto';

import { test, expect, isPlaceholder, ADMIN_USER, ADMIN_PASS, baseURL, login } from './helpers.js';

/**
 * Starting sections: hero, card grid, FAQs, call to action and logo strip.
 *
 * Each one has to open in the block editor with no "unexpected or invalid
 * content" warning, use only the theme's named colours, fonts and sizes, and be
 * something Claude can list and insert through the Connect Claude connection.
 */

// The five sections, and the hero's second form, with the page's main heading.
const SECTIONS = ['hero', 'hero-home', 'card-grid', 'faqs', 'call-to-action', 'logo-strip'];
const FIVE = ['hero-home', 'card-grid', 'faqs', 'call-to-action', 'logo-strip'];
const CONNECT = '/wp-admin/admin.php?page=blueworx-mcp';
const MCP = `${baseURL}/blueworx-mcp`;
const REDIRECT = 'https://mcp-client.invalid/callback';

// The theme's named colours, fonts and sizes (includes/design/output.php).
const NAMED_COLOURS = ['primary', 'accent', 'third', 'fourth', 'third-tint', 'fourth-tint', 'ink', 'muted', 'surface', 'bg'];
const NAMED_FONTS = ['heading', 'body', 'label'];
const NAMED_SIZES = ['small', 'body', 'lead', 'h3', 'h2', 'h1'];

const b64url = (buf) => buf.toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');

async function restNonce(page) {
  return (await (await page.request.get('/wp-admin/admin-ajax.php?action=rest-nonce')).text()).trim();
}

/** The registered starting sections, as the block editor is offered them. */
async function patterns(page, headers) {
  const response = await page.request.get('/wp-json/wp/v2/block-patterns/patterns', { headers });
  expect(response.ok(), await response.text()).toBe(true);
  const all = await response.json();
  return Object.fromEntries(
    all.filter((pattern) => pattern.name.startsWith('blueworx/section-')).map((pattern) => [pattern.name.replace('blueworx/section-', ''), pattern])
  );
}

/**
 * Opens a page in the block editor, clears WordPress's own pop-ups, and says
 * which blocks the editor could not read as they were saved.
 */
async function invalidBlocks(page, id) {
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

  const blocks = await page.evaluate(() => {
    const found = [];
    const walk = (list) =>
      list.forEach((block) => {
        found.push({ name: block.name, isValid: block.isValid });
        walk(block.innerBlocks);
      });
    walk(window.wp.data.select('core/block-editor').getBlocks());
    return found;
  });
  const warnings = await page.frameLocator('iframe[name="editor-canvas"]').locator('.block-editor-warning').count();
  return { blocks, invalid: blocks.filter((block) => !block.isValid), warnings };
}

async function callTool(request, token, name, args) {
  const response = await request.post(MCP, {
    headers: { Authorization: `Bearer ${token}`, Accept: 'application/json, text/event-stream' },
    data: { jsonrpc: '2.0', id: 1, method: 'tools/call', params: { name, arguments: args } },
  });
  return (await response.json()).result;
}

async function setSwitch(page, on) {
  await page.goto(CONNECT);
  const box = page.locator('[data-testid="bw-mcp-feature"]');
  if ((await box.isChecked()) !== on) {
    await page.locator('label.bw-switch:has([data-testid="bw-mcp-feature"])').click();
    await page.locator('[data-testid="bw-mcp-save"]').click();
    await page.waitForURL(/page=blueworx-mcp/);
  }
}

/** Connects Claude to the site as the signed-in administrator. */
async function connect(page, request, clientName) {
  const server = {
    authorization_endpoint: `${baseURL}/blueworx-oauth/authorize`,
    token_endpoint: `${baseURL}/blueworx-oauth/token`,
    registration_endpoint: `${baseURL}/blueworx-oauth/register`,
  };
  const registration = await request.post(server.registration_endpoint, {
    data: { client_name: clientName, redirect_uris: [REDIRECT], token_endpoint_auth_method: 'none' },
  });
  expect(registration.status()).toBe(201);
  const clientId = (await registration.json()).client_id;

  const verifier = b64url(randomBytes(40));
  const url = new URL(server.authorization_endpoint);
  Object.entries({
    response_type: 'code',
    client_id: clientId,
    redirect_uri: REDIRECT,
    code_challenge: b64url(createHash('sha256').update(verifier).digest()),
    code_challenge_method: 'S256',
    state: 'sections-state',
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

  const token = await request.post(server.token_endpoint, {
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

test.describe('Starting sections', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );

  test('the five sections are offered in the block editor under BlueWorx sections', async ({ page }) => {
    await login(page);
    const headers = { 'X-WP-Nonce': await restNonce(page) };
    const found = await patterns(page, headers);

    expect(Object.keys(found).sort()).toEqual([...SECTIONS].sort());
    SECTIONS.forEach((name) => {
      expect(found[name].categories).toContain('blueworx-sections');
      expect(found[name].title.length).toBeGreaterThan(0);
      expect(found[name].description.length).toBeGreaterThan(0);
    });

    const categories = await (await page.request.get('/wp-json/wp/v2/block-patterns/categories', { headers })).json();
    expect(categories.map((category) => category.name)).toContain('blueworx-sections');
  });

  test('only the main heading hero carries one, so a page never gets two', async ({ page }) => {
    await login(page);
    const found = await patterns(page, { 'X-WP-Nonce': await restNonce(page) });

    SECTIONS.forEach((name) => {
      const mainHeadings = (found[name].content.match(/<h1[ >]/g) || []).length;
      expect(mainHeadings, `${name}: main headings`).toBe(name === 'hero-home' ? 1 : 0);
    });
  });

  test('every section uses only the theme\'s named colours, fonts and sizes', async ({ page }) => {
    await login(page);
    const found = await patterns(page, { 'X-WP-Nonce': await restNonce(page) });

    for (const name of SECTIONS) {
      const content = found[name].content;

      // Named ones only: a slug from the theme's own lists.
      for (const [, slug] of content.matchAll(/"(?:backgroundColor|textColor|gradient)":"([a-z0-9-]+)"/g)) {
        expect(NAMED_COLOURS, `${name}: colour "${slug}"`).toContain(slug);
      }
      for (const [, slug] of content.matchAll(/"fontFamily":"([a-z0-9-]+)"/g)) {
        expect(NAMED_FONTS, `${name}: font "${slug}"`).toContain(slug);
      }
      for (const [, slug] of content.matchAll(/"fontSize":"([a-z0-9-]+)"/g)) {
        expect(NAMED_SIZES, `${name}: size "${slug}"`).toContain(slug);
      }

      // No fixed value typed in.
      expect(content, `${name}: a colour typed in`).not.toMatch(/#[0-9a-f]{3,8}\b|rgba?\(|hsla?\(|oklch\(/i);
      expect(content, `${name}: a font or size typed in`).not.toMatch(/font-family\s*:|font-size\s*:|"fontSize":"?\d|"fontSize":\{/i);
      expect(content, `${name}: a custom colour`).not.toMatch(/"(?:customBackgroundColor|customTextColor)"|"color":\{"(?:background|text)":"(?!var\()/);
    }
  });

  test('every section opens in the block editor with no "unexpected or invalid content" warning', async ({ page }) => {
    test.setTimeout(300_000);
    await login(page);
    const headers = { 'X-WP-Nonce': await restNonce(page) };
    const found = await patterns(page, headers);
    const stamp = Date.now();
    const ids = [];

    try {
      for (const name of SECTIONS) {
        const created = await page.request.post('/wp-json/wp/v2/pages', {
          headers,
          data: { title: `Section ${name} ${stamp}`, status: 'draft', content: found[name].content },
        });
        expect(created.ok(), await created.text()).toBe(true);
        const id = (await created.json()).id;
        ids.push(id);

        const opened = await invalidBlocks(page, id);
        expect(opened.blocks.length, `${name}: the editor read no blocks`).toBeGreaterThan(1);
        expect(opened.invalid, `${name}: blocks the editor could not read`).toEqual([]);
        expect(opened.warnings, `${name}: warnings in the editor`).toBe(0);
        await page.goto('/wp-admin/edit.php?post_type=page');
      }
    } finally {
      for (const id of ids) {
        await page.request.delete(`/wp-json/wp/v2/pages/${id}?force=true`, { headers });
      }
    }
  });

  test('Claude lists the sections and inserts them into a page, and the page opens cleanly', async ({ page, request }) => {
    test.setTimeout(300_000);
    const stamp = Date.now();

    await login(page);
    await setSwitch(page, true);
    const headers = { 'X-WP-Nonce': await restNonce(page) };
    let id = 0;

    try {
      const token = await connect(page, request, `Sections session ${stamp}`);

      const tools = (await (await request.post(MCP, {
        headers: { Authorization: `Bearer ${token}`, Accept: 'application/json, text/event-stream' },
        data: { jsonrpc: '2.0', id: 1, method: 'tools/list' },
      })).json()).result.tools.map((tool) => tool.name);
      expect(tools).toEqual(expect.arrayContaining(['list_sections', 'insert_section']));

      // The list names them; markup only for the ones asked for.
      const listed = (await callTool(request, token, 'list_sections', {})).structuredContent.sections;
      expect(listed.map((section) => section.name)).toEqual(SECTIONS);
      expect(listed.every((section) => section.title && section.description && !('content' in section))).toBe(true);
      const withMarkup = (await callTool(request, token, 'list_sections', { names: ['hero'] })).structuredContent.sections;
      const heroMarkup = (await callTool(request, token, 'list_sections', { names: ['hero', 'hero-home'] })).structuredContent.sections;
      expect(heroMarkup.find((section) => section.name === 'hero-home').content).toContain('<!-- wp:heading {"level":1');
      expect(heroMarkup.find((section) => section.name === 'hero').content).not.toContain('"level":1');
      expect(withMarkup.find((section) => section.name === 'hero').content).toContain('<!-- wp:heading');
      expect(withMarkup.find((section) => section.name === 'faqs').content).toBeUndefined();
      const unknown = await callTool(request, token, 'list_sections', { names: ['carousel'] });
      expect(unknown.isError).toBe(true);

      // A new page, then the sections, in the order given.
      const created = await callTool(request, token, 'create_content', { type: 'page', title: `Built from sections ${stamp}` });
      expect(created.isError).toBeFalsy();
      id = created.structuredContent.id;

      const refused = await callTool(request, token, 'insert_section', { id, sections: ['carousel'] });
      const fractional = await callTool(request, token, 'insert_section', { id: id + 0.5, sections: ['hero'] });
      expect(fractional.isError).toBe(true);
      // A new page has no main heading, because the theme draws no title on it.
      const plainHero = await callTool(request, token, 'insert_section', { id, sections: ['hero'] });
      expect(plainHero.isError).toBe(true);
      expect(plainHero.content[0].text).toContain('no main heading');
      expect(refused.isError).toBe(true);
      expect(refused.content[0].text).toContain('Unknown section');

      const inserted = await callTool(request, token, 'insert_section', { id, sections: FIVE });
      expect(inserted.isError, JSON.stringify(inserted)).toBeFalsy();
      expect(inserted.structuredContent.inserted).toEqual(FIVE);

      // It has one now, so a second is refused.
      const secondHero = await callTool(request, token, 'insert_section', { id, sections: ['hero-home'] });
      expect(secondHero.isError).toBe(true);
      expect(secondHero.content[0].text).toContain('second one');

      // A page id that is not a plain positive number is refused, and no other page is touched.
      const negative = await callTool(request, token, 'insert_section', { id: -id, sections: ['hero'] });
      expect(negative.isError).toBe(true);

      const saved = (await callTool(request, token, 'get_content', { type: 'page', id })).structuredContent;
      const order = FIVE.map((name) => saved.content.indexOf({
        'hero-home': 'One clear promise',
        'card-grid': 'What you get',
        faqs: 'Questions and answers',
        'call-to-action': 'Ready to take the next step?',
        'logo-strip': 'Trusted by',
      }[name]));
      expect(order.every((position) => position >= 0), `sections missing from the page: ${order}`).toBe(true);
      expect([...order].sort((a, b) => a - b)).toEqual(order);


      // The page the connection built opens in the editor, every block valid.
      const opened = await invalidBlocks(page, id);
      expect(opened.invalid).toEqual([]);
      expect(opened.warnings).toBe(0);

      // The change is in the Claude changelog.
      await page.goto('/wp-admin/admin.php?page=blueworx-mcp-changelog');
      const row = page.locator('[data-testid="bw-mcp-changelog-row"][data-outcome="worked"]').filter({ hasText: `#${id}` }).first();
      await expect(row).toContainText('added hero-home, card-grid, faqs, call-to-action, logo-strip');
      await expect(row).toHaveAttribute('data-kind', 'edit');
      await expect(row).toHaveAttribute('data-outcome', 'worked');
    } finally {
      if (id) {
        await page.request.delete(`/wp-json/wp/v2/pages/${id}?force=true`, { headers });
      }
      await setSwitch(page, false);
    }
  });
});
