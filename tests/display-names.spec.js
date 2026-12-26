/**
 * Friendlier names for roles, and plugins left with their own names.
 *
 * The rules themselves are checked in tests/php/display-names-test.php, which
 * is text in and text out. What is checked here is the part only a running site
 * can answer: that the new role name reaches the screens people actually use,
 * that switching it off really does put the original back, and that a plugin
 * called SureCart or SureForms is shown under that name everywhere.
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { isHarness } from './test-target.js';
import {
  test,
  expect,
  isPlaceholder,
  ADMIN_USER,
  ADMIN_PASS,
  login,
  setFeature,
  saveEnhancements,
  featureIsOn,
  restoreAll,
} from './helpers.js';

const ENHANCEMENTS_PATH = '/wp-admin/admin.php?page=blueworx-labs-wordpress';
const __dirname = path.dirname(fileURLToPath(import.meta.url));
const CONTENT = path.join(__dirname, '..', '.wp-test', 'wp', 'wp-content');

/**
 * Puts stand-ins on the test site under the real plugins' names: two plugins
 * on the Plugins screen, and a "SureCart" menu with a screen of its own.
 *
 * @returns {() => void} Takes them away again.
 */
function standIns() {
  const files = [];
  const write = (file, body) => {
    fs.mkdirSync(path.dirname(file), { recursive: true });
    fs.writeFileSync(file, body);
    files.push(file);
  };
  write(path.join(CONTENT, 'plugins', 'bw-test-surecart', 'bw-test-surecart.php'), "<?php\n/**\n * Plugin Name: SureCart\n * Description: Test fixture only.\n */\n");
  write(path.join(CONTENT, 'plugins', 'bw-test-sureforms', 'bw-test-sureforms.php'), "<?php\n/**\n * Plugin Name: SureForms\n * Description: Test fixture only.\n */\n");
  write(
    path.join(CONTENT, 'mu-plugins', 'bw-test-plugin-names.php'),
    "<?php\nadd_action( 'admin_menu', static function () {\n\tadd_menu_page( 'SureCart', 'SureCart', 'manage_options', 'bw-test-surecart-menu', static function () {\n\t\techo '<div class=\"wrap\"><h1 id=\"bw-test-heading\">SureCart</h1></div>';\n\t} );\n} );\n"
  );
  return () => {
    for (const file of files) {
      fs.rmSync(file, { force: true });
      if (!file.includes('mu-plugins')) {
        fs.rmSync(path.dirname(file), { recursive: true, force: true });
      }
    }
  };
}

test.describe('Friendlier names', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );

  test('a role reads as the job it does, and switching it off puts the old name back', async ({
    page,
  }) => {
    await login(page);
    await page.goto(ENHANCEMENTS_PATH);

    const wasOn = await featureIsOn(page, 'display_names');
    const roleFilter = page.locator('#new_role');

    try {
      await setFeature(page, 'display_names', true);
      await saveEnhancements(page);

      await page.goto('/wp-admin/users.php');

      // The dropdown every site owner uses to move somebody between roles. If
      // the new name is anywhere, it is here.
      await expect(roleFilter.locator('option', { hasText: /^Site: Basic User$/ })).toHaveCount(1);
      await expect(roleFilter.locator('option', { hasText: /^Subscriber$/ })).toHaveCount(0);

      // Every role says which part of the site it belongs to first, so the list
      // groups itself and no two "Editor"s can be confused for each other.
      for (const renamed of ['Site: Editor', 'Site: Author', 'Site: Contributor']) {
        await expect(
          roleFilter.locator('option', { hasText: new RegExp(`^${renamed}$`) }),
          `${renamed} must be on offer`
        ).toHaveCount(1);
      }

      // Administrator runs everything and is left as it is.
      await expect(roleFilter.locator('option', { hasText: /^Administrator$/ })).toHaveCount(1);

      // Our own screens read the same name as core's, because both ask
      // WordPress rather than each keeping a list.
      await page.goto('/wp-admin/user-new.php');
      await expect(page.locator('.blueworx-role-choices')).toContainText('Site: Basic User');
      await expect(page.locator('.blueworx-role-choices')).not.toContainText('Subscriber');

      // Nothing was written anywhere: the slug behind the new name is still
      // the one WordPress has always used, so nobody's account moved.
      await expect(page.locator('.blueworx-role-choices input[value="subscriber"]')).toHaveCount(1);

      await page.goto(ENHANCEMENTS_PATH);
      await setFeature(page, 'display_names', false);
      await saveEnhancements(page);

      await page.goto('/wp-admin/users.php');
      await expect(roleFilter.locator('option', { hasText: /^Subscriber$/ })).toHaveCount(1);
      await expect(roleFilter.locator('option', { hasText: /^Site: Basic User$/ })).toHaveCount(0);
    } finally {
      await restoreAll([
        [
          'display_names back to how it was found',
          async () => {
            await page.goto(ENHANCEMENTS_PATH);
            await setFeature(page, 'display_names', wasOn);
            await saveEnhancements(page);
          },
        ],
      ]);
    }
  });

  test('plugins keep their own names on every screen, with the feature on', async ({ page }) => {
    test.skip(!isHarness, 'Needs to put stand-in plugins on the same machine as the site.');

    await login(page);
    await page.goto(ENHANCEMENTS_PATH);
    const wasOn = await featureIsOn(page, 'display_names');
    const removeStandIns = standIns();

    try {
      await setFeature(page, 'display_names', true);
      await saveEnhancements(page);

      // The Plugins screen.
      await page.goto('/wp-admin/plugins.php?plugin_status=all');
      await expect(page.locator('tr[data-plugin="bw-test-surecart/bw-test-surecart.php"] .plugin-title strong')).toHaveText('SureCart');
      await expect(page.locator('tr[data-plugin="bw-test-sureforms/bw-test-sureforms.php"] .plugin-title strong')).toHaveText('SureForms');
      await expect(page.locator('#the-list .plugin-title strong', { hasText: /^(Commerce|Forms Builder)$/ })).toHaveCount(0);

      // The sidebar, the plugin's own heading and the browser tab.
      await page.goto('/wp-admin/admin.php?page=bw-test-surecart-menu');
      await expect(page.locator('#adminmenu a[href*="bw-test-surecart-menu"]').first()).toContainText('SureCart');
      await expect(page.locator('#adminmenu')).not.toContainText('Commerce');
      await expect(page.locator('#bw-test-heading')).toHaveText('SureCart');
      await expect(page).toHaveTitle(/^SureCart/);

      // And the feature's own panel lists roles only.
      await page.goto(ENHANCEMENTS_PATH);
      await expect(page.locator('body')).not.toContainText('Forms Builder');
    } finally {
      removeStandIns();
      await restoreAll([
        [
          'display_names back to how it was found',
          async () => {
            await page.goto(ENHANCEMENTS_PATH);
            await setFeature(page, 'display_names', wasOn);
            await saveEnhancements(page);
          },
        ],
      ]);
    }
  });
});
