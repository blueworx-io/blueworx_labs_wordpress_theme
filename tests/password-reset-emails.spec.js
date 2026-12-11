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

  // What the site had saved before the run: "1", "0", or null when nothing was
  // saved and the switch followed its default. Stays undefined if setup failed
  // before reading it, in which case cleanup leaves the setting alone.
  let saved;
  let shippedDefaultOn;

  async function probe(request, query) {
    const res = await request.get(`/?bw_password_reset_probe=${query}`);
    expect(res.ok()).toBe(true);

    return res.json();
  }

  test.beforeAll(async ({ browser }) => {
    copyFileSync(path.join(__dirname, 'fixtures', 'password-reset-mail.php'), MU_FILE);
    const context = await browser.newContext();
    const page = await context.newPage();
    saved = (await probe(page.request, 'state')).saved;

    // Nothing saved, so the screen shows what the theme ships with.
    await probe(page.request, 'restore&saved=none');
    await login(page);
    await page.goto(ENHANCEMENTS);
    await openSectionFor(page, 'password_reset_emails');
    shippedDefaultOn = await featureIsOn(page, 'password_reset_emails');
    await context.close();
  });

  test.afterAll(async ({ browser }) => {
    // Put the setting back exactly as it was (saved on, saved off, or nothing
    // saved), remove the test account, then remove the helper. Runs after a
    // failed check too.
    const keep = saved === undefined ? 'keep' : saved === null ? 'none' : saved;
    try {
      const context = await browser.newContext();
      try {
        await probe(context.request, `restore&saved=${keep}`);
      } finally {
        await context.close();
      }
    } finally {
      // The helper goes whatever happened above.
      rmSync(MU_FILE, { force: true });
    }
  });

  test('it is a switch in Notifications & Cleanup, and ships on', async () => {
    expect(shippedDefaultOn).toBe(true);
  });

  test('on: finishing a reset sends the admin no Password Changed email', async ({ request }) => {
    const subjects = await resetSubjects(request);
    expect(subjects.filter((s) => /Password Changed/i.test(s))).toHaveLength(0);
  });

  test('on: the person asking for a reset still gets their reset link', async ({ request }) => {
    const { ok, login, email, mails } = await probe(request, 'link');
    expect(ok).toBe(true);
    expect(mails).toHaveLength(1);
    expect(mails[0].to).toBe(email);
    expect(mails[0].message).toMatch(/[?&]key=[A-Za-z0-9]+/);
    expect(mails[0].message).toContain('action=rp');
    expect(mails[0].message).toContain(`login=${login}`);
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
