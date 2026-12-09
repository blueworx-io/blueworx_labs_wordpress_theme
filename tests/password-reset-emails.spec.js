/**
 * Password reset admin emails: when somebody finishes resetting a password,
 * core emails the site admin a "Password Changed" notice. The switch under
 * Enhancements > Notifications & Cleanup stops that one email.
 *
 * The harness has no mail server, so tests/fixtures/password-reset-mail.php is
 * dropped into mu-plugins for the run. Visiting its URL finishes a reset with
 * sending intercepted and reports what would have gone.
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
  openSectionFor,
} from './helpers.js';
import { isHarness } from './test-target.js';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const ENHANCEMENTS = '/wp-admin/admin.php?page=blueworx-labs-wordpress';

const MU_FILE = path.join(
  __dirname,
  '..',
  '.wp-test',
  'wp',
  'wp-content',
  'mu-plugins',
  'bw-test-password-reset-mail.php'
);

async function resetSubjects(request) {
  const res = await request.get('/?bw_password_reset_probe=1');
  expect(res.ok()).toBe(true);

  return (await res.json()).subjects;
}

test.describe('Password reset admin emails', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );
  test.skip(!isHarness, 'Needs the fixture on the same machine as the site.');
  test.describe.configure({ mode: 'serial' });

  let original = true;

  test.beforeAll(async ({ browser }) => {
    copyFileSync(path.join(__dirname, 'fixtures', 'password-reset-mail.php'), MU_FILE);
    const page = await browser.newPage();
    await login(page);
    await page.goto(ENHANCEMENTS);
    await openSectionFor(page, 'password_reset_emails');
    original = await featureIsOn(page, 'password_reset_emails');
    await setFeature(page, 'password_reset_emails', true);
    await saveEnhancements(page);
    await page.close();
  });

  test.afterAll(async ({ browser }) => {
    rmSync(MU_FILE, { force: true });
    // Put the switch back the way the site had it, even after a failed check.
    const page = await browser.newPage();
    await login(page);
    await page.goto(ENHANCEMENTS);
    await setFeature(page, 'password_reset_emails', original);
    await saveEnhancements(page);
    await page.close();
  });

  // That the switch ships on is checked in tests/php/feature-defaults-test.php,
  // which sees a site with nothing saved. Here it has just been switched on.
  test('it is a switch in Notifications & Cleanup', async ({ page }) => {
    await login(page);
    await page.goto(ENHANCEMENTS);
    await expect(
      page.locator('input.blueworx-feature-toggle[data-blueworx-feature="password_reset_emails"]')
    ).toHaveCount(1);
    expect(await featureIsOn(page, 'password_reset_emails')).toBe(true);
  });

  test('on: finishing a reset sends the admin no Password Changed email', async ({ request }) => {
    const subjects = await resetSubjects(request);
    expect(subjects.filter((s) => /Password Changed/i.test(s))).toHaveLength(0);
  });

  test('on: the person asking for a reset still gets their reset link', async ({ request }) => {
    const res = await request.get('/?bw_password_reset_probe=link');
    expect(res.ok()).toBe(true);

    const { ok, mails } = await res.json();
    expect(ok).toBe(true);
    expect(mails).toHaveLength(1);
    expect(mails[0].to).toBe('reset-link-probe@example.invalid');
    expect(mails[0].message).toMatch(/[?&]key=[A-Za-z0-9]+/);
    expect(mails[0].message).toContain('action=rp');
    expect(mails[0].message).toContain('login=reset-link-probe');
  });

  test('off: core sends the admin its Password Changed email again', async ({ page, request }) => {
    await login(page);
    await page.goto(ENHANCEMENTS);
    await setFeature(page, 'password_reset_emails', false);
    await saveEnhancements(page);

    const subjects = await resetSubjects(request);
    expect(subjects.filter((s) => /Password Changed/i.test(s))).toHaveLength(1);
  });
});
