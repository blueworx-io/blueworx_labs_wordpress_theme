/**
 * Pages with a SureForms form can be kept by the server's page cache (Varnish).
 *
 * A signed-out visitor's page with a SureForms form is sent the public header,
 * kept for one hour at most so the form's nonce is still good. A signed-in user,
 * and a page with a form that is not SureForms (LatePoint), are still sent the
 * usual no-cache headers.
 *
 * SureForms itself is not on the test site: the page's own content names its
 * block, which is what the theme reads before the page is drawn.
 */

import fs from 'node:fs';
import path from 'node:path';
import { request } from '@playwright/test';
import { test, expect, baseURL, isPlaceholder, ADMIN_USER, ADMIN_PASS, login, restoreAll } from './helpers.js';
import { MU_DIR, standInMustLoad } from './fake-store.js';

const NOCACHE_FILE = path.join(MU_DIR, 'blueworx-test-other-nocache.php');

async function restNonce(page) {
  return (await (await page.request.get('/wp-admin/admin-ajax.php?action=rest-nonce')).text()).trim();
}

async function createPost(page, nonce, title, content) {
  const created = await page.request.post('/wp-json/wp/v2/posts', {
    headers: { 'X-WP-Nonce': nonce },
    data: { title, status: 'publish', content },
  });
  expect(created.ok(), await created.text()).toBe(true);
  return created.json();
}

/** Whether a response tells the server's page cache it may keep the page. */
function isCacheable(res) {
  const cc = res.headers()['cache-control'] || '';
  return /\bpublic\b/.test(cc) && /s-maxage=\d+/.test(cc) && !/no-store|no-cache|private/.test(cc);
}

test.describe('SureForms pages and the page cache', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );

  test('a signed-out visitor gets the public header, a signed-in user and other forms do not', async ({ page }) => {
    await login(page);
    const nonce = await restNonce(page);
    const ids = [];
    const guest = await request.newContext({ baseURL });

    try {
      const sure = await createPost(page, nonce, 'Cache check: SureForms block', '<!-- wp:srfm/form {"id":123} /-->\n<!-- wp:paragraph --><p>Sign up.</p><!-- /wp:paragraph -->');
      ids.push(sure.id);
      const short = await createPost(page, nonce, 'Cache check: SureForms shortcode', '[sureforms id="123"]');
      ids.push(short.id);
      const latepoint = await createPost(page, nonce, 'Cache check: LatePoint', '[latepoint_book_form]');
      ids.push(latepoint.id);
      const mixed = await createPost(page, nonce, 'Cache check: both', '<!-- wp:srfm/form {"id":123} /-->\n[latepoint_book_form]');
      ids.push(mixed.id);

      for (const post of [sure, short]) {
        for (let visit = 1; visit <= 2; visit += 1) {
          const res = await guest.get(post.link);
          expect(res.status()).toBe(200);
          const cc = res.headers()['cache-control'] || '';
          expect(isCacheable(res), `${post.link} visit ${visit}: ${cc}`).toBe(true);
          // One hour, so the form's nonce, good for twelve hours at least, is still valid.
          expect(cc).toMatch(/s-maxage=3600\b/);
          expect(res.headers()['pragma'] || '').not.toMatch(/no-cache/);
        }
      }

      // The query string rule of the guest cache still holds.
      expect(isCacheable(await guest.get(`${sure.link}${sure.link.includes('?') ? '&' : '?'}token=abc`))).toBe(false);

      // A form that is not SureForms, or a page that also has one, is never kept.
      for (const post of [latepoint, mixed]) {
        const res = await guest.get(post.link);
        expect(isCacheable(res), `${post.link}: ${res.headers()['cache-control']}`).toBe(false);
        expect(res.headers()['cache-control'] || '').toMatch(/no-cache|no-store/);
      }

      // Anybody signed in is sent the no-cache headers, as before.
      const mine = await page.request.get(sure.link);
      expect(mine.status()).toBe(200);
      expect(isCacheable(mine)).toBe(false);
      expect(mine.headers()['cache-control'] || '').toMatch(/no-cache|no-store|private/);

      // A form post is never kept.
      expect(isCacheable(await guest.post(sure.link))).toBe(false);
    } finally {
      await guest.dispose();
      await restoreAll(
        ids.map((id) => [
          `post ${id}`,
          async () => {
            await page.request.delete(`/wp-json/wp/v2/posts/${id}?force=true`, { headers: { 'X-WP-Nonce': nonce } });
          },
        ])
      );
    }
  });

  test("another plugin's no-cache on a SureForms page is left in place", async ({ page }) => {
    await login(page);
    const nonce = await restNonce(page);
    let id = 0;
    const guest = await request.newContext({ baseURL, extraHTTPHeaders: { 'X-Bw-Other-Nocache': '1' } });

    try {
      // A plugin (this stand-in is not SureForms) asks for no-cache on the page. Only for a request that says so, and not after ten minutes.
      fs.mkdirSync(MU_DIR, { recursive: true });
      fs.writeFileSync(
        NOCACHE_FILE,
        [
          '<?php',
          `if ( time() <= ${Math.floor(Date.now() / 1000 + 600)} && isset( $_SERVER['HTTP_X_BW_OTHER_NOCACHE'] ) ) {`,
          "  add_action( 'template_redirect', function () { header( 'X-Bw-Test-Nocache: loaded' ); nocache_headers(); }, 20 );",
          '}',
          '',
        ].join('\n')
      );

      const post = await createPost(page, nonce, 'Cache check: other plugin no-cache', '<!-- wp:srfm/form {"id":123} /-->');
      id = post.id;

      const res = await guest.get(post.link);
      const loaded = res.headers()['x-bw-test-nocache'] === 'loaded';
      if (standInMustLoad()) {
        expect(loaded, 'the stand-in must load').toBe(true);
      } else {
        test.skip(!loaded, 'Needs the local test site.');
      }
      expect(isCacheable(res), res.headers()['cache-control']).toBe(false);
      expect(res.headers()['cache-control'] || '').toMatch(/no-cache|no-store/);
    } finally {
      fs.rmSync(NOCACHE_FILE, { force: true });
      await guest.dispose();
      if (id) {
        await restoreAll([['post', async () => { await page.request.delete(`/wp-json/wp/v2/posts/${id}?force=true`, { headers: { 'X-WP-Nonce': nonce } }); }]]);
      }
    }
  });
});
