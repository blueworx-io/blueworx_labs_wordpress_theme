/**
 * What the theme does to the approved plugins: their menus go in Features,
 * their sales notices come off the dashboard, Breeze gets the standard cache
 * settings, and their MCP switches stay on for administrators only.
 *
 * The harness has none of those plugins, so tests/fixtures/approved-plugin-stand-ins.php
 * is dropped into mu-plugins for the run. It stands in for them under their
 * real class, option and filter names, and its ?bw_fake_plugins_probe= URL
 * reads back what the theme did.
 */
import { copyFileSync, rmSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import {
  test,
  expect,
  isPlaceholder,
  ADMIN_USER,
  ADMIN_PASS,
  login,
  setFeature,
  featureIsOn,
  saveEnhancements,
  baseURL,
} from './helpers.js';
import { request } from '@playwright/test';
import { isHarness } from './test-target.js';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const MU_FILE = path.join(__dirname, '..', '.wp-test', 'wp', 'wp-content', 'mu-plugins', 'bw-test-approved-plugin-stand-ins.php');

async function probe(page, as = 'admin') {
  const res = await page.request.get(`/?bw_fake_plugins_probe=1&as=${as}`);
  expect(res.ok()).toBe(true);
  return res.json();
}

test.describe('Approved plugins', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );
  test.skip(!isHarness, 'Needs the fixture on the same machine as the site.');
  test.describe.configure({ mode: 'serial' });

  test.beforeAll(() => {
    copyFileSync(path.join(__dirname, 'fixtures', 'approved-plugin-stand-ins.php'), MU_FILE);
  });

  test.afterAll(async ({ browser }) => {
    // Put the options the stand-ins wrote back to nothing, then take them away.
    const page = await browser.newPage();
    try {
      await page.request.get('/?bw_fake_plugins_probe=reset');
    } finally {
      await page.close();
      rmSync(MU_FILE, { force: true });
    }
  });

  test('a plugin screen sits under a Features heading, between Content and Site', async ({ page }) => {
    await login(page);
    await page.goto('/wp-admin/index.php');

    const labels = await page.locator('#adminmenu li.bw-group-start').evaluateAll((els) =>
      els.map((el) => window.getComputedStyle(el, '::before').content.replace(/^"|"$/g, '').trim().toUpperCase())
    );
    expect(labels).toContain('FEATURES');
    expect(labels.indexOf('FEATURES')).toBeGreaterThan(labels.indexOf('CONTENT'));
    expect(labels.indexOf('FEATURES')).toBeLessThan(labels.indexOf('SITE'));

    // The plugin's own menu heads the Features section (it is the only one).
    await expect(page.locator('#toplevel_page_bw-fake-commerce')).toHaveClass(/bw-group-start-features/);
  });

  test('sales notices are gone, real warnings stay', async ({ page }) => {
    await login(page);
    await page.goto('/wp-admin/index.php');

    await expect(page.locator('#bw-fake-error')).toBeVisible();
    await expect(page.locator('#bw-fake-review')).toHaveCount(0);
    await expect(page.locator('#bw-fake-rating')).toHaveCount(0);
    await expect(page.locator('#bw-fake-srfm')).toHaveCount(0);
  });

  test('switching "Hide plugin sales notices" off brings them back', async ({ page }) => {
    await login(page);
    await page.goto('/wp-admin/admin.php?page=blueworx-labs-wordpress');
    const wasOn = await featureIsOn(page, 'plugin_marketing');

    try {
      await setFeature(page, 'plugin_marketing', false);
      await saveEnhancements(page);
      await page.goto('/wp-admin/index.php');
      await expect(page.locator('#bw-fake-review')).toBeVisible();
      await expect(page.locator('#bw-fake-srfm')).toBeVisible();
    } finally {
      await page.goto('/wp-admin/admin.php?page=blueworx-labs-wordpress');
      await setFeature(page, 'plugin_marketing', wasOn);
      await saveEnhancements(page);
    }
  });

  test('an Upgrade menu item is gone, a real screen with Upgrade in its name stays', async ({ page }) => {
    await login(page);
    await page.goto('/wp-admin/index.php');

    const sub = page.locator('#toplevel_page_bw-fake-commerce .wp-submenu');
    await expect(sub.locator('a[href*="page=bw-fake-upgrade-groups"]')).toHaveCount(1);
    await expect(sub.locator('a[href$="page=bw-fake-upgrade"]')).toHaveCount(0);
  });

  test('Breeze gets the standard settings once, from an admin visit', async ({ page }) => {
    await login(page);
    await page.request.get('/?bw_fake_plugins_probe=reset');

    await page.goto('/wp-admin/index.php');
    const after = await probe(page);

    expect(after.breeze_basic['breeze-active']).toBe('1');
    expect(after.breeze_basic['breeze-gzip-compression']).toBe('1');
    expect(after.breeze_basic['breeze-b-ttl']).toBe(1440);
    expect(Object.values(after.breeze_basic['breeze-disable-admin']).every((v) => v === 0)).toBe(true);
    // A setting outside the standard is left as it was.
    expect(after.breeze_basic['breeze-lazy-load']).toBe('1');
    expect(after.breeze_varnish['auto-purge-varnish']).toBe('1');
    expect(after.breeze_calls).toEqual(['write', 'write_config_cache', 'toggle_caching:on']);

    // Not again on the next visit: a change made in Breeze by hand stays.
    await page.goto('/wp-admin/index.php');
    expect((await probe(page)).breeze_calls).toHaveLength(3);

    await page.goto('/wp-admin/admin.php?page=blueworx-cache');
    const setup = page.getByTestId('bw-cache-setup');
    await expect(setup).toContainText('Standard settings');
    await expect(setup).toContainText('Object Cache Pro');
    await expect(setup).toContainText('Not installed');
  });

  test('the store pages are on the Breeze never-cache list, and put back if removed', async ({ page }) => {
    await login(page);
    await page.request.get('/?bw_fake_plugins_probe=reset');

    await page.goto('/wp-admin/index.php');
    let state = await probe(page);
    // The checkout, account and order pages the test site's store set-up made (tests/global-setup.js).
    // By full address, in rules that do not end in /(.*), so /checkout-fixture/ cannot catch a page that only starts the same.
    const never = (slug) => expect.stringMatching(new RegExp(`^https?://[^/]+/${slug}/$`));
    const under = (slug) => expect.stringMatching(new RegExp(`^https?://[^/]+/${slug}/\\(\\.\\*\\)/$`));
    expect(state.breeze_advanced['breeze-exclude-urls']).toEqual(
      expect.arrayContaining([never('checkout-fixture'), under('checkout-fixture'), never('dashboard-fixture'), never('thanks-fixture')])
    );
    const calls = state.breeze_calls.length;

    // Somebody caches signed-in people again and empties the list in Breeze.
    await page.request.get('/?bw_fake_plugins_probe=drift');
    await page.goto('/wp-admin/index.php');
    state = await probe(page);
    expect(state.breeze_advanced['breeze-exclude-urls']).toEqual(expect.arrayContaining([never('checkout-fixture')]));
    expect(Object.values(state.breeze_basic['breeze-disable-admin']).every((v) => v === 0)).toBe(true);
    expect(state.breeze_calls.length).toBeGreaterThan(calls);

    // Nothing off the standard: nothing is rewritten.
    const settled = state.breeze_calls.length;
    await page.goto('/wp-admin/index.php');
    expect((await probe(page)).breeze_calls).toHaveLength(settled);
  });

  test('a page with a SureForms form is kept for an hour for a signed-out visitor, a plain page is left alone', async ({ page }) => {
    await login(page);
    await page.request.get('/?bw_fake_plugins_probe=seed_pages');

    const guest = await request.newContext({ baseURL });
    try {
      const form = await guest.get('/bw-form-page/');
      expect(form.ok()).toBe(true);
      const formControl = form.headers()['cache-control'] || '';
      // The theme's guest page cache keeps it, for one hour at most (the form's nonce lasts longer).
      expect(formControl).toMatch(/\bpublic\b/i);
      expect(formControl).toMatch(/s-maxage=3600\b/);
      expect(formControl).not.toMatch(/no-cache|no-store|private/i);

      const plain = await guest.get('/bw-plain-page/');
      expect(plain.ok()).toBe(true);
      expect(plain.headers()['cache-control'] || '').not.toMatch(/no-cache/);
    } finally {
      await guest.dispose();
    }
  });

  test("the plugins' abilities switches are on and their own MCP servers are not", async ({ page }) => {
    await login(page);
    await page.goto('/wp-admin/index.php');
    const state = await probe(page);

    expect(state.surecart_edit).toBe(true);
    expect(state.srfm_mcp_server).toBe(false);
    expect(state.srfm_grouped.srfm_abilities_api_edit).toBe(true);
    expect(state.surerank).toBe(true);
    expect(state.surerank_server).toBe(false);
    expect(state.surecookie).toBe(true);
    expect(state.latepoint).toEqual({
      latepoint_abilities_api: 'on',
      latepoint_abilities_api_edit: 'on',
      latepoint_abilities_api_delete: 'on',
    });
  });

  test("only an administrator gets through a plugin's abilities", async ({ page }) => {
    await login(page);

    const admin = await probe(page, 'admin');
    expect(admin.ability_found).toBe(true);
    expect(admin.ability_allowed).toBe(true);

    expect((await probe(page, 'member')).ability_allowed).toBe(false);
    expect((await probe(page, 'visitor')).ability_allowed).toBe(false);
  });
});
