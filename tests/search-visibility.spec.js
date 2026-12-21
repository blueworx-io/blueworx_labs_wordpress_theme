/**
 * Private and thank-you pages stay out of Google.
 *
 * The PHP check covers which pages count and what the filters return. This
 * covers what only a real site shows: the robots tag in a page's source, the
 * sitemap, and the "Google" panel in the editor's sidebar.
 */

import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { isHarness } from './test-target.js';
import { test, expect, isPlaceholder, ADMIN_USER, ADMIN_PASS, login, cacheBust, restoreAll } from './helpers.js';

const __dirname = path.dirname(fileURLToPath(import.meta.url));

/**
 * Runs the PHP fixture against the local harness and returns its last line.
 */
function fixture(command, arg) {
  const file = path.join(__dirname, 'fixtures', 'search-visibility.php');
  const wpLoad = path.join(__dirname, '..', '.wp-test', 'wp', 'wp-load.php');
  const args = [file, wpLoad, command];
  if (arg !== undefined) {
    args.push(typeof arg === 'string' ? arg : JSON.stringify(arg));
  }
  const out = execFileSync('php', args, { encoding: 'utf8' }).trim();
  return JSON.parse(out.split('\n').pop());
}

/**
 * The robots tag a visitor's copy of the page carries, or null when it has none.
 */
async function robots(requests, url) {
  const html = await (await requests.get(cacheBust(url))).text();
  const match = html.match(/<meta name=['"]robots['"] content=['"]([^'"]*)['"]/i);
  return match ? match[1] : null;
}

/**
 * Opens a page in the block editor and gets WordPress's own pop-ups out of
 * the way. See tests/page-lock.spec.js for why this loops.
 */
async function openEditor(page, id) {
  await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);
  await expect(page.frameLocator('iframe[name="editor-canvas"]').locator('.editor-styles-wrapper')).toBeVisible({ timeout: 60_000 });
  const overlay = page.locator('.components-modal__screen-overlay');
  const deadline = Date.now() + 30000;
  let clearFor = 0;
  while (Date.now() < deadline && clearFor < 2) {
    if (await overlay.count()) {
      clearFor = 0;
      const dialog = page.getByRole('dialog').first();
      const takeOver = dialog.getByRole('link', { name: /take over/i }).or(dialog.getByRole('button', { name: /take over/i }));
      const close = dialog.getByRole('button', { name: /^close$/i }).first();
      if (await takeOver.count()) {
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
}

test.describe('Hide private pages from Google', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );
  test.skip(!isHarness, 'Needs the fixture on the same machine as the site.');
  test.describe.configure({ mode: 'serial' });

  let pages;

  test.beforeAll(() => {
    pages = fixture('setup');
  });

  test.afterAll(async () => {
    await restoreAll([['remove the fixture', async () => fixture('cleanup')]]);
  });

  test('the store pages are noindex by themselves, an ordinary page is not', async ({ request }) => {
    expect(await robots(request, pages.plain.path), 'an ordinary page is left alone').not.toMatch(/noindex/);
    expect(await robots(request, pages.checkout.path), 'checkout').toMatch(/noindex/);
    expect(await robots(request, pages.thankyou.path), 'order confirmation').toMatch(/noindex/);
    expect(await robots(request, pages.account.path), 'customer account').toMatch(/noindex/);
    expect(await robots(request, pages.accountchild.path), 'a page below the account').toMatch(/noindex/);
  });

  test('a marked page is noindex until it is shown again', async ({ request }) => {
    expect(await robots(request, pages.marked.path)).not.toMatch(/noindex/);

    fixture('mark', { id: pages.marked.id, value: 'hide' });
    expect(await robots(request, pages.marked.path), 'Hide from Google').toMatch(/noindex/);

    fixture('mark', { id: pages.marked.id, value: 'thank-you' });
    expect(await robots(request, pages.marked.path), 'thank-you page').toMatch(/noindex/);

    fixture('mark', { id: pages.marked.id, value: '' });
    expect(await robots(request, pages.marked.path), 'shown again').not.toMatch(/noindex/);
  });

  test('the sitemaps leave the hidden pages out and keep the rest', async () => {
    fixture('mark', { id: pages.marked.id, value: 'hide' });

    // WordPress's own sitemap, read from the code that builds it.
    const { urls } = fixture('coresitemap');
    expect(urls, 'an ordinary page is listed').toContain(pages.plain.url);
    for (const key of ['checkout', 'thankyou', 'account', 'accountchild', 'marked']) {
      expect(urls, `${key} is not listed`).not.toContain(pages[key].url);
    }

    // SureRank asks one filter for the pages to leave out of its sitemap.
    const { excluded } = fixture('surerank');
    for (const key of ['checkout', 'thankyou', 'account', 'accountchild', 'marked']) {
      expect(excluded, `${key} is excluded from SureRank's sitemap`).toContain(pages[key].id);
    }
    expect(excluded).not.toContain(pages.plain.id);

    fixture('mark', { id: pages.marked.id, value: '' });
  });

  test('the editor panel saves the choice with the page and says when a page is hidden by itself', async ({ page, request }) => {
    test.setTimeout(180_000);

    await login(page);
    await openEditor(page, pages.plain.id);

    const panel = page.locator('.blueworx-search-visibility');
    await expect(panel).toBeVisible();
    if ((await panel.locator('.components-panel__body-toggle').getAttribute('aria-expanded')) === 'false') {
      await panel.locator('.components-panel__body-toggle').click();
    }

    await expect(panel.getByLabel('Show in Google')).toBeChecked();
    await panel.getByLabel('Hide from Google').check();
    await page.keyboard.press('Control+s');
    await expect(page.locator('.components-snackbar, .components-notice').filter({ hasText: /updated|saved/i }).first()).toBeVisible({ timeout: 30_000 });

    expect(await robots(request, pages.plain.path), 'the choice reached the page').toMatch(/noindex/);

    fixture('mark', { id: pages.plain.id, value: '' });

    await openEditor(page, pages.checkout.id);
    const auto = page.locator('.blueworx-search-visibility');
    await expect(auto).toBeVisible();
    if ((await auto.locator('.components-panel__body-toggle').getAttribute('aria-expanded')) === 'false') {
      await auto.locator('.components-panel__body-toggle').click();
    }
    await expect(auto).toContainText('always hidden from Google');
  });
});
