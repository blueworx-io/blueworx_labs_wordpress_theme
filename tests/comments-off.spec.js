/**
 * Comments are off for good, and the comments a site already had are saved to a
 * file and removed once.
 *
 * tests/fixtures/comments-state.php gives the site comments and reads back what
 * the removal did. tests/php/comments-removal-test.php covers the rules.
 */

/* global window */

import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { test, expect, isPlaceholder, login } from './helpers.js';
import { isHarness } from './test-target.js';

const __dirname = path.dirname(fileURLToPath(import.meta.url));

/**
 * Runs tests/fixtures/comments-state.php against the local harness.
 *
 * @param {string} command Fixture command.
 * @param {...(string|number)} args Extra values for the command, such as a post id.
 * @return {string} Fixture stdout.
 */
function commentsState(command, ...args) {
  const fixture = path.join(__dirname, 'fixtures', 'comments-state.php');
  const wpLoad = path.join(__dirname, '..', '.wp-test', 'wp', 'wp-load.php');
  return execFileSync('php', [fixture, wpLoad, command, ...args.map(String)], { encoding: 'utf8' }).trim();
}

test.describe('Comments are off, and old ones are removed once', () => {
  // The fixture seeds and clears comments in this repo's own .wp-test database, so it
  // is only the site under test when the target is the local harness.
  test.skip(isPlaceholder || !isHarness, 'Needs the local test site: the fixture changes its database');

  test.afterAll(() => {
    commentsState('clean');
  });

  test('saves existing comments to a file, tells the admin, and never repeats', async ({ page }) => {
    commentsState('seed');
    expect(commentsState('state')).toBe('2|none|0');

    await login(page);
    await page.goto('/wp-admin/index.php');

    const notice = page.locator('.bw-notice', { hasText: 'were removed' });
    await expect(notice).toContainText('2 comments were removed');
    await expect(notice).toContainText('outside the website');
    await expect(notice).toContainText('blueworx-comments-backup/comments-');

    // Kept outside the folders the web server serves, so no server or CDN can send it by address.
    expect(commentsState('where')).toBe('private');

    // Removed from the site, and the record and the file are there.
    expect(commentsState('state')).toBe('0|2|1');

    // The copy downloads for an administrator and holds the comments, with the
    // formula made safe.
    const href = await notice.getByRole('link', { name: 'Download the copy' }).getAttribute('href');
    const download = await page.request.get(href);
    expect(download.status()).toBe(200);
    expect(download.headers()['content-type']).toContain('text/csv');
    const body = await download.text();
    expect(body).toContain('seed-one');
    expect(body).toContain("'=seed-two");
    expect(body).toContain('fixture@example.com');
    // The guard line that keeps the stored file from being served by address is not in the download.
    expect(body).not.toContain('__halt_compiler');
    expect(download.headers()['content-disposition']).toMatch(/filename="comments-[^"]+\.csv"/);

    // Asked for where an earlier version kept it, in the uploads folder, nothing is given away.
    const stored = commentsState('file');
    const direct = await page.request.get('/wp-content/uploads/blueworx-comments-backup/' + stored);
    expect(await direct.text()).not.toContain('fixture@example.com');

    // A later comment is not deleted by a later visit: it happens once.
    commentsState('add');
    await page.goto('/wp-admin/index.php');
    expect(commentsState('state')).toBe('1|2|1');

    // Dismiss hides the notice for good.
    await notice.getByRole('link', { name: 'Dismiss' }).click();
    await page.goto('/wp-admin/index.php');
    await expect(page.locator('.bw-notice', { hasText: 'were removed' })).toHaveCount(0);

    // The copy is still on offer, with a fresh link, from its own screen under Tools.
    await page.goto('/wp-admin/tools.php?page=blueworx-comments-backup');
    await expect(page.getByRole('heading', { name: 'Comments backup' })).toBeVisible();
    const again = await page.getByRole('link', { name: 'Download the copy' }).getAttribute('href');
    const second = await page.request.get(again);
    expect(second.status()).toBe(200);
    expect(await second.text()).toContain('seed-one');
  });

  test('a visitor without admin rights cannot download the copy', async ({ page, browser }) => {
    commentsState('seed');
    await login(page);
    await page.goto('/wp-admin/index.php');
    const href = await page
      .locator('.bw-notice', { hasText: 'were removed' })
      .getByRole('link', { name: 'Download the copy' })
      .getAttribute('href');

    const anonymous = await browser.newContext();
    const response = await anonymous.request.get(href, { maxRedirects: 0 });
    expect(response.status()).not.toBe(200);
    await anonymous.close();
  });

  test('the API shows no comments and refuses new ones, while comments still exist', async ({ request }) => {
    commentsState('seed');
    // Nothing has visited the admin, so the two comments are still in the database.
    expect(commentsState('state')).toBe('2|none|0');

    const list = await request.get('/wp-json/wp/v2/comments');
    expect(list.ok()).toBe(true);
    expect(await list.json()).toEqual([]);

    const postId = Number(commentsState('post-id'));
    expect(postId).toBeGreaterThan(0);
    const post = await request.post('/wp-json/wp/v2/comments', {
      data: { post: postId, content: 'spam', author_name: 'x', author_email: 'x@example.com' },
    });
    expect(post.status()).toBe(403);
    expect((await post.json()).code).toBe('rest_comment_closed');
    expect(commentsState('state')).toBe('2|none|0');
  });

  test('the editor keeps its private notes, and the removal leaves them', async ({ page }) => {
    commentsState('seed');
    const id = commentsState('make-post');

    await login(page);
    await page.goto('/wp-admin/post.php?post=' + id + '&action=edit');
    await page.waitForFunction(() => window.wp && window.wp.apiFetch && window.wp.data);

    // What the block editor does: write a note on the post, then read the post's notes back.
    const made = await page.evaluate(async (postId) => {
      const note = await window.wp.apiFetch({
        path: '/wp/v2/comments',
        method: 'POST',
        data: { post: postId, content: 'private note to self', type: 'note', status: 'hold' },
      });
      const list = await window.wp.apiFetch({ path: '/wp/v2/comments?post=' + postId + '&type=note&status=all&per_page=100&context=edit' });
      return { id: note.id, listed: list.map((c) => c.id) };
    }, id);
    expect(made.id).toBeGreaterThan(0);
    expect(made.listed).toContain(made.id);

    // The removal runs on the next admin visit, and the note is not a comment on the page.
    await page.goto('/wp-admin/index.php');
    await expect(page.locator('.bw-notice', { hasText: 'were removed' })).toContainText('2 comments were removed');

    await page.goto('/wp-admin/post.php?post=' + id + '&action=edit');
    await page.waitForFunction(() => window.wp && window.wp.apiFetch);
    const still = await page.evaluate(async (postId) => {
      const list = await window.wp.apiFetch({ path: '/wp/v2/comments?post=' + postId + '&type=note&status=all&per_page=100&context=edit' });
      return list.map((c) => c.id);
    }, id);
    expect(still).toContain(made.id);

    // Visitors still see no comments through the public list.
    const publicList = await page.request.get('/wp-json/wp/v2/comments?post=' + id);
    expect(await publicList.json()).toEqual([]);
  });

  test('saving a post does not change its own comment setting', async () => {
    const id = commentsState('make-post');
    expect(commentsState('post-status', id)).toBe('open|closed');
    // A save that only changes the title goes through WordPress's own save.
    expect(commentsState('rename-post', id)).toBe('open|closed');
  });

  test('Quick Edit does not change a post\'s own comment setting', async ({ page }) => {
    const id = commentsState('make-post');
    expect(commentsState('post-status', id)).toBe('open|closed');

    await login(page);
    await page.goto('/wp-admin/edit.php');
    const row = page.locator('#post-' + id);
    await row.hover();
    await row.getByRole('button', { name: /Quick\s*Edit/i }).click();
    const editor = page.locator('#edit-' + id);
    await editor.locator('input[name="post_title"]').fill('Quick Edited');
    // The saved row comes back through the same request that saves it.
    await Promise.all([
      page.waitForResponse((r) => r.url().includes('admin-ajax.php') && r.request().postData()?.includes('inline-save')),
      editor.getByRole('button', { name: 'Update' }).click(),
    ]);
    await expect(page.locator('#post-' + id + ' .row-title')).toContainText('Quick Edited');

    expect(commentsState('post-status', id)).toBe('open|closed');
  });

  test('comments are gone from the menu, Settings and new pages', async ({ page }) => {
    commentsState('seed');
    await login(page);
    await page.goto('/wp-admin/index.php');

    await expect(page.locator('#adminmenu a[href="edit-comments.php"]')).toHaveCount(0);
    await expect(page.locator('#adminmenu a[href="options-discussion.php"]')).toHaveCount(0);

    // Typing the address goes back to the dashboard.
    await page.goto('/wp-admin/options-discussion.php');
    await expect(page).not.toHaveURL(/options-discussion/);
    await page.goto('/wp-admin/edit-comments.php');
    await expect(page).not.toHaveURL(/edit-comments/);

    // A new page starts closed to comments and pings.
    expect(commentsState('new-page')).toBe('closed|closed');
  });
});
