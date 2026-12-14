/**
 * Plugins and themes have "Enable auto-updates" switched on by themselves.
 *
 * The PHP check covers what gets switched on and what is left alone. This
 * covers what only a running site shows: that opening the admin writes the
 * same lists WordPress's own links write, so the Plugins screen says so, and
 * that turning one off by hand sticks.
 */

import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { test, expect, isPlaceholder, ADMIN_USER, ADMIN_PASS, login } from './helpers.js';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PLUGIN = 'bw-test-auto-update/bw-test-auto-update.php';

/**
 * Runs a command of the fixture and returns the two lists it prints.
 */
function fixture(command) {
  const file = path.join(__dirname, 'fixtures', 'auto-updates.php');
  const wpLoad = path.join(__dirname, '..', '.wp-test', 'wp', 'wp-load.php');
  const out = execFileSync('php', [file, wpLoad, command], { encoding: 'utf8' });
  return JSON.parse(out.trim().split('\n').pop());
}

test.describe('Auto-updates are on by themselves', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );
  test.describe.configure({ mode: 'serial' });

  test.afterAll(() => {
    fixture('remove');
  });

  test('a new plugin, and every theme, get auto-updates switched on when the admin opens', async ({ page }) => {
    // Once to let it note what is already installed, then something new arrives.
    await login(page);
    await page.goto('/wp-admin/plugins.php');
    fixture('add');
    await page.goto('/wp-admin/plugins.php');

    const state = fixture('state');
    expect(state.plugins).toContain(PLUGIN);
    expect(state.themes).toContain('blueworx-labs-wordpress-theme');
  });

  test('one turned off by hand stays off, and nothing else is changed', async ({ page }) => {
    const before = fixture('disable');
    expect(before.plugins).not.toContain(PLUGIN);

    await login(page);
    await page.goto('/wp-admin/plugins.php');
    await page.goto('/wp-admin/index.php');

    const after = fixture('state');
    expect(after.plugins).not.toContain(PLUGIN);
    // Everything else that was on is still on.
    expect(after.themes).toEqual(before.themes);

  });
});
