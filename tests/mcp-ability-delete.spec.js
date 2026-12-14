// `test` comes from helpers.js, not '@playwright/test': it carries the fixture
// that opts out of core's wp-admin view transitions.
import { createHash, randomBytes } from 'node:crypto';
import { copyFileSync, rmSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { test, expect, isPlaceholder, ADMIN_USER, ADMIN_PASS, baseURL, login } from './helpers.js';
import { isHarness } from './test-target.js';

/**
 * A delete made through a plugin's own ability (the WordPress abilities API)
 * is recorded in the Claude changelog, once. The browser plays the
 * administrator; `request` plays Claude. The ability is a stand-in for
 * SureCart's, from tests/fixtures/approved-plugin-stand-ins.php.
 */

const CONNECT = '/wp-admin/admin.php?page=blueworx-mcp';
const SCREEN = '/wp-admin/admin.php?page=blueworx-mcp-changelog';
const MCP = `${baseURL}/blueworx-mcp`;
const REDIRECT = 'https://mcp-client.invalid/callback';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const MU_FILE = path.join(__dirname, '..', '.wp-test', 'wp', 'wp-content', 'mu-plugins', 'bw-test-ability-delete-stand-ins.php');

const b64url = (buf) => buf.toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');

async function setSwitch(page, on) {
  await page.goto(CONNECT);
  const box = page.locator('[data-testid="bw-mcp-feature"]');
  if ((await box.isChecked()) !== on) {
    await page.locator('label.bw-switch:has([data-testid="bw-mcp-feature"])').click();
    await page.locator('[data-testid="bw-mcp-save"]').click();
    await page.waitForURL(/page=blueworx-mcp/);
  }
}

async function callTool(request, token, name, args) {
  const response = await request.post(MCP, {
    headers: { Authorization: `Bearer ${token}`, Accept: 'application/json, text/event-stream' },
    data: { jsonrpc: '2.0', id: 1, method: 'tools/call', params: { name, arguments: args } },
  });
  return (await response.json()).result;
}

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
    state: 'ability-delete-state',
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

test.describe('A delete through a plugin ability', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );
  test.skip(!isHarness, 'Needs the fixture on the same machine as the site.');

  test.beforeAll(() => {
    copyFileSync(path.join(__dirname, 'fixtures', 'approved-plugin-stand-ins.php'), MU_FILE);
  });

  test.afterAll(() => {
    rmSync(MU_FILE, { force: true });
  });

  test('shows in the Claude changelog, once', async ({ page, request }) => {
    const stamp = `thing_${Date.now()}`;

    await login(page);
    await setSwitch(page, true);

    try {
      const token = await connect(page, request, `Ability delete ${stamp}`);

      const done = await callTool(request, token, 'site_request', {
        method: 'DELETE',
        path: '/wp-abilities/v1/abilities/surecart/bw-fake-delete-thing/run',
        query: { input: { id: stamp } },
      });
      expect(done.isError).not.toBe(true);

      await page.goto(SCREEN);
      const rows = page.locator('[data-testid="bw-mcp-changelog-row"]', { hasText: stamp });
      await expect(rows).toHaveCount(1);
      await expect(rows.first()).toHaveAttribute('data-kind', 'delete');
      await expect(rows.first()).toHaveAttribute('data-outcome', 'worked');
      await expect(rows.first()).toContainText('surecart/bw-fake-delete-thing');
    } finally {
      await setSwitch(page, false);
    }
  });
});
