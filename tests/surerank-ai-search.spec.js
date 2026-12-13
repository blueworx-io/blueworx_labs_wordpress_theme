/**
 * SureRank's AI search features (llms.txt, Markdown, AI Ready checks, Content
 * Signals): the theme switches them on once from an administrator's dashboard
 * visit, leaves them alone when its own switch is off, and never forces them back
 * on after the site owner switches them off in SureRank.
 *
 * The harness has no SureRank, so tests/fixtures/surerank-stand-in.php is dropped
 * into mu-plugins for the run. It stands in for SureRank's settings saver under
 * its real class name, and its ?bw_fake_surerank_probe= URL reads back what was
 * saved. The llms.txt file itself is served by SureRank Pro, so it is not tested.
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
} from './helpers.js';
import { isHarness } from './test-target.js';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const MU_FILE = path.join(__dirname, '..', '.wp-test', 'wp', 'wp-content', 'mu-plugins', 'bw-test-surerank-stand-in.php');

async function probe(page, action = 'read') {
  const res = await page.request.get(`/?bw_fake_surerank_probe=${action}`);
  expect(res.ok()).toBe(true);
  return res.json();
}

test.describe('SureRank AI search features', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );
  test.skip(!isHarness, 'Needs the fixture on the same machine as the site.');
  test.describe.configure({ mode: 'serial' });

  test.beforeAll(() => {
    copyFileSync(path.join(__dirname, 'fixtures', 'surerank-stand-in.php'), MU_FILE);
  });

  test.afterAll(async ({ browser }) => {
    const page = await browser.newPage();
    try {
      await page.request.get('/?bw_fake_surerank_probe=reset');
    } finally {
      await page.close();
      rmSync(MU_FILE, { force: true });
    }
  });

  test('the switch is under Enhancements and on by default', async ({ page }) => {
    await login(page);
    await page.goto('/wp-admin/admin.php?page=blueworx-labs-wordpress');

    expect(await featureIsOn(page, 'surerank_ai_search')).toBe(true);
  });

  test('they are on after an administrator opens the dashboard, saved once', async ({ page }) => {
    await login(page);
    await probe(page, 'reset');
    expect((await probe(page)).geo).toBe(false);

    await page.goto('/wp-admin/index.php');
    expect(await probe(page)).toEqual({ geo: true, saves: 1 });

    await page.goto('/wp-admin/index.php');
    expect(await probe(page)).toEqual({ geo: true, saves: 1 });
  });

  test('a site that switches them off in SureRank keeps them off', async ({ page }) => {
    await login(page);
    await probe(page, 'owner_off');
    await page.goto('/wp-admin/index.php');

    expect(await probe(page)).toEqual({ geo: false, saves: 1 });
  });

  test('with the theme switch off they stay off; switched on again they come on', async ({ page }) => {
    await login(page);
    await page.goto('/wp-admin/admin.php?page=blueworx-labs-wordpress');
    const wasOn = await featureIsOn(page, 'surerank_ai_search');

    try {
      await setFeature(page, 'surerank_ai_search', false);
      await saveEnhancements(page);
      // After the save: saving is itself an administrator's visit, and the switch still reads on when it begins.
      await probe(page, 'reset');
      await page.goto('/wp-admin/index.php');
      expect(await probe(page)).toEqual({ geo: false, saves: 0 });

      await page.goto('/wp-admin/admin.php?page=blueworx-labs-wordpress');
      await setFeature(page, 'surerank_ai_search', true);
      await saveEnhancements(page);
      expect((await probe(page)).geo).toBe(true);
    } finally {
      await page.goto('/wp-admin/admin.php?page=blueworx-labs-wordpress');
      await setFeature(page, 'surerank_ai_search', wasOn);
      await saveEnhancements(page);
    }
  });
});
