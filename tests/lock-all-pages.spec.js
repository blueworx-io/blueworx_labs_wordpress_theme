/**
 * Lock all pages.
 *
 * Three pages that the lock never reached are made: one that was never given a
 * lock setting and two that were switched off. The admin's screen lists them
 * before anything changes (the dry run), locks them, and a client then cannot
 * move a section on any of them. The admin's undo puts every one back as it
 * was, and the client can move sections again.
 *
 * A fourth page written in the classic editor, a fifth with nothing on it
 * and a sixth with a block comment that never finishes have no blocks for the lock to hold, so the screen marks them "Can't lock yet"
 * and leaves them unlocked.
 *
 * Before it changes anything, the test proves the site answering is the one in
 * this repo's own .wp-test folder, not some other WordPress on the same host.
 */

import { test, expect, isPlaceholder, ADMIN_USER, ADMIN_PASS, LOGIN_PATH, login, cacheBust } from './helpers.js';
import { existsSync, writeFileSync, rmSync, mkdirSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { isHarness } from './test-target.js';

// A site this repo's own test harness made, with its WordPress folder next to the tests.
const wpFolder = path.join(path.dirname(fileURLToPath(import.meta.url)), '..', '.wp-test', 'wp');
const ownSite = existsSync(path.join(wpFolder, 'wp-load.php'));

const PARAGRAPH = (text) => `<!-- wp:paragraph --><p>${text}</p><!-- /wp:paragraph -->`;
const ONE = PARAGRAPH('Alpha words.');
// A heading and a paragraph: swapping two of the same kind only trades words, but these are different sections.
const TWO = '<!-- wp:heading --><h2 class="wp-block-heading">Beta words.</h2><!-- /wp:heading -->';
const SCREEN = '/wp-admin/edit.php?post_type=page&page=blueworx-lock-all-pages';

async function restNonce(page) {
  return (await (await page.request.get('/wp-admin/admin-ajax.php?action=rest-nonce')).text()).trim();
}

async function signIn(page, user, pass) {
  await page.goto(cacheBust(LOGIN_PATH));
  await page.fill('#user_login', user);
  await page.fill('#user_pass', pass);
  await page.click('#wp-submit');
  await expect(page.locator('body')).toHaveClass(/wp-admin|wp-core-ui/);
}

test.describe('Lock all pages', () => {
  test.skip(isPlaceholder || !ADMIN_USER || !ADMIN_PASS, 'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.');
  // The screen locks every unlocked page on the site, so it only runs on the disposable local test site.
  test.skip(!isHarness || !ownSite, 'Locks every unlocked page on the site: runs only on the test site this repo made for itself.');

  test('lists the pages first, locks three, stops a client moving a section, then undoes it', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const stamp = Date.now();
    const ids = [];
    let userId = 0;
    let context = null;
    // Set just before the lock button is pressed: the test checks no undo record exists before that, so any record left later is this test's.
    let lockPressed = false;
    // Which run that was, as the undo record names it.
    let ourRun = '';
    // The three pages with blocks that the run locks.
    let blockIds = [];
    const marker = path.join(wpFolder, 'wp-content', `bw-lock-all-marker-${stamp}.txt`);
    const probeFile = path.join(wpFolder, 'wp-content', 'mu-plugins', `bw-lock-all-probe-${stamp}.php`);

    let headers = {};
    const undoRecord = async () => (await page.request.get(`/?bw_lock_probe=${stamp}&id=0&mode=record`)).json();

    try {
      // Before signing in or changing anything: a file only this repo's own site can serve.
      // If it does not come back, this is somebody else's site, and it never sees the password.
      writeFileSync(marker, String(stamp));
      mkdirSync(path.dirname(probeFile), { recursive: true });
      writeFileSync(
        probeFile,
        `<?php
add_action( 'init', function () {
	if ( ! isset( $_GET['bw_lock_probe'] ) || '${stamp}' !== $_GET['bw_lock_probe'] ) {
		return;
	}
	$id   = (int) $_GET['id'];
	$mode = (string) $_GET['mode'];
	$key  = '_blueworx_page_lock';
	// The one-at-a-time claim, set up by hand: another run holding it, one that has gone quiet for 200 seconds, or none.
	if ( 'hold' === $mode || 'drop' === $mode || 'stale' === $mode ) {
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name = 'blueworx_lock_all_running'" );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		if ( 'hold' === $mode ) {
			blueworx_lock_all_claim( 'another-run|' . time() );
			echo 'claim held';
		} elseif ( 'stale' === $mode ) {
			blueworx_lock_all_claim( 'another-run|' . ( time() - 200 ) );
			$took = blueworx_lock_all_acquire();
			echo ( $took && 0 === strpos( (string) blueworx_lock_all_flag(), blueworx_lock_all_owner() . '|' ) ? 'taken over' : 'not taken over' );
			blueworx_lock_all_release();
		} else {
			echo 'claim dropped';
		}
		exit;
	}
	// What Undo would put back now: which run, which pages, and the fingerprint the Undo button sends for it.
	if ( 'record' === $mode ) {
		$record = blueworx_lock_all_undo_record();
		echo wp_json_encode( array( 'run' => isset( $record['run'] ) ? $record['run'] : '', 'pages' => array_keys( isset( $record['pages'] ) ? $record['pages'] : array() ), 'token' => $record ? blueworx_lock_all_record_token( $record ) : '' ) );
		exit;
	}
	if ( 'refused-update' === $mode || 'refused-delete' === $mode ) {
		wp_set_current_user( 0 );
	} else {
		$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
		wp_set_current_user( (int) $admins[0] );
	}
	// Another plugin gives a page that is already there its first lock as it is saved, while a run goes on.
	if ( 'save-hook' === $mode ) {
		delete_post_meta( $id, $key );
		blueworx_lock_all_claim( 'another-run|' . time() );
		add_action( 'wp_insert_post', function ( $saved ) use ( $id, $key ) {
			if ( (int) $saved === $id ) {
				update_post_meta( $id, $key, '1' );
			}
		} );
		wp_update_post( array( 'ID' => $id ) );
		echo metadata_exists( 'post', $id, $key ) ? 'locked in the middle of the run' : 'left alone';
		exit;
	}
	// Another plugin locks a page as it is made, while a run goes on. Only the page lock's own automatic lock may skip the wait, so this one waits and is refused.
	if ( 'new-hook' === $mode ) {
		blueworx_lock_all_claim( 'another-run|' . time() );
		add_filter( 'blueworx_page_lock_new_pages', '__return_false' );
		add_action( 'wp_insert_post', function ( $saved, $post, $update ) use ( $key ) {
			if ( ! $update && 'page' === $post->post_type ) {
				update_post_meta( $saved, $key, '1' );
			}
		}, 10, 3 );
		$made = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Lock-all hook ${stamp}' ) );
		echo $made && metadata_exists( 'post', $made, $key ) ? 'locked in the middle of the run' : 'left alone';
		if ( $made ) {
			wp_delete_post( $made, true );
		}
		exit;
	}
	if ( 'refused-update' === $mode ) {
		update_post_meta( $id, $key, false );
	} elseif ( 'refused-delete' === $mode ) {
		delete_post_meta( $id, $key );
	} elseif ( 'same' === $mode ) {
		update_post_meta( $id, $key, '1' );
	} elseif ( 'same-true' === $mode ) {
		update_post_meta( $id, $key, true );
	} else {
		delete_post_meta( $id, $key, 'no-such-value' );
	}
	// The one-at-a-time claim must already be let go of, not held until the request ends.
	echo 'probe done' . ( blueworx_lock_all_flag() ? ' still holding the claim' : '' );
	exit;
}, 99 );
`
      );
      const seen = await page.request.get(`/wp-content/bw-lock-all-marker-${stamp}.txt`);
      expect(await seen.text(), 'the site answering is not the test site this repo made: nothing was changed').toBe(String(stamp));

      await login(page);
      headers = { 'X-WP-Nonce': await restNonce(page) };

      // Pages the lock never reached. New pages are locked as they are made,
      // so the lock is taken off again to stand in for an older page: removed
      // altogether for the first, switched off for the other two.
      const titles = [];
      for (let i = 0; i < 3; i += 1) {
        const title = `Lock-all page ${stamp}-${i}`;
        titles.push(title);
        const created = await page.request.post('/wp-json/wp/v2/pages', {
          headers,
          data: { title, status: 'publish', content: ONE + TWO },
        });
        expect(created.ok(), await created.text()).toBe(true);
        ids.push((await created.json()).id);
      }
      for (let i = 0; i < 3; i += 1) {
        const off = await page.request.post(`/wp-json/wp/v2/pages/${ids[i]}`, {
          headers,
          data: { meta: { _blueworx_page_lock: i === 0 ? null : false } },
        });
        expect(off.ok(), await off.text()).toBe(true);
      }

      // A page with no blocks: the lock has nothing to hold, so it must be left alone.
      const classicTitle = `Lock-all classic ${stamp}`;
      const classic = await page.request.post('/wp-json/wp/v2/pages', {
        headers,
        data: { title: classicTitle, status: 'publish', content: '<p>Old classic words.</p>' },
      });
      expect(classic.ok(), await classic.text()).toBe(true);
      const classicId = (await classic.json()).id;
      ids.push(classicId);
      const classicOff = await page.request.post(`/wp-json/wp/v2/pages/${classicId}`, { headers, data: { meta: { _blueworx_page_lock: false } } });
      expect(classicOff.ok(), await classicOff.text()).toBe(true);

      // A page with nothing on it: no blocks for the lock to find, so it too must be left alone.
      const emptyTitle = `Lock-all empty ${stamp}`;
      const empty = await page.request.post('/wp-json/wp/v2/pages', { headers, data: { title: emptyTitle, status: 'publish', content: '' } });
      expect(empty.ok(), await empty.text()).toBe(true);
      const emptyId = (await empty.json()).id;
      ids.push(emptyId);
      const emptyOff = await page.request.post(`/wp-json/wp/v2/pages/${emptyId}`, { headers, data: { meta: { _blueworx_page_lock: false } } });
      expect(emptyOff.ok(), await emptyOff.text()).toBe(true);

      // A block comment that never finishes: it looks like blocks, but the lock can read none, so it must be left alone too.
      const brokenTitle = `Lock-all broken ${stamp}`;
      const broken = await page.request.post('/wp-json/wp/v2/pages', { headers, data: { title: brokenTitle, status: 'publish', content: '<!-- wp:paragraph <p>Broken words.</p>' } });
      expect(broken.ok(), await broken.text()).toBe(true);
      const brokenId = (await broken.json()).id;
      ids.push(brokenId);
      const brokenOff = await page.request.post(`/wp-json/wp/v2/pages/${brokenId}`, { headers, data: { meta: { _blueworx_page_lock: false } } });
      expect(brokenOff.ok(), await brokenOff.text()).toBe(true);
      // Blocks with loose classic text between them: the lock cannot hold that text, so it must be left alone too.
      const mixedTitle = `Lock-all mixed ${stamp}`;
      const mixed = await page.request.post('/wp-json/wp/v2/pages', { headers, data: { title: mixedTitle, status: 'publish', content: ONE + '<p>Loose classic words.</p>' + TWO } });
      expect(mixed.ok(), await mixed.text()).toBe(true);
      const mixedId = (await mixed.json()).id;
      ids.push(mixedId);
      const mixedOff = await page.request.post(`/wp-json/wp/v2/pages/${mixedId}`, { headers, data: { meta: { _blueworx_page_lock: false } } });
      expect(mixedOff.ok(), await mixedOff.text()).toBe(true);
      const waiting = [classicId, emptyId, brokenId, mixedId];
      blockIds = ids.slice(0, 3);

      // A client account: an editor, which is as much as any client gets.
      const clientName = `pw-lockall-${stamp}`;
      const password = `pw-lockall-${stamp}!Aa`;
      const user = await page.request.post('/wp-json/wp/v2/users', {
        headers,
        data: { username: clientName, email: `${clientName}@example.test`, password, roles: ['editor'] },
      });
      expect(user.ok(), await user.text()).toBe(true);
      userId = (await user.json()).id;

      context = await browser.newContext({ storageState: undefined });
      const client = await context.newPage();
      await client.emulateMedia({ reducedMotion: 'reduce' });
      await signIn(client, clientName, password);
      const clientHeaders = { 'X-WP-Nonce': await restNonce(client) };

      // The client has no way into the screen.
      const denied = await client.goto(SCREEN);
      expect(denied.status()).toBeGreaterThanOrEqual(400);

      const move = (id) => client.request.post(`/wp-json/wp/v2/pages/${id}`, { headers: clientHeaders, data: { content: TWO + ONE } });
      const putBack = (id) => client.request.post(`/wp-json/wp/v2/pages/${id}`, { headers: clientHeaders, data: { content: ONE + TWO } });

      // Before: nothing stops a client moving a section.
      for (const id of blockIds) {
        const moved = await move(id);
        expect(moved.ok(), await moved.text()).toBe(true);
        expect((await putBack(id)).ok()).toBe(true);
      }

      // The dry run lists the three and changes nothing.
      await page.goto(SCREEN);
      // Undo reverses everything the screen has locked, so start with nothing waiting to be undone.
      await expect(page.getByRole('button', { name: 'Undo these locks' }), 'an earlier run left locks to undo: clear them first').toHaveCount(0);
      const list = page.locator('[data-blueworx-lock-all-list]');
      for (const id of blockIds) {
        await expect(list.locator(`[data-blueworx-lock-all-row="${id}"]`)).toContainText('Will lock');
      }
      await expect(list.locator(`[data-blueworx-lock-all-row="${classicId}"]`)).toContainText(classicTitle);
      for (const id of waiting) {
        await expect(list.locator(`[data-blueworx-lock-all-row="${id}"]`)).toContainText("Can't lock yet");
      }
      await expect(page.getByRole('button', { name: /^Lock \d+ pages?$/ })).toBeVisible();
      for (const id of ids) {
        const read = await page.request.get(`/wp-json/wp/v2/pages/${id}?context=edit`, { headers });
        expect((await read.json()).meta._blueworx_page_lock).toBe(false);
      }

      // Locking.
      lockPressed = true;
      await page.getByRole('button', { name: /^Lock \d+ pages?$/ }).click();
      // Note which run this was as soon as the screen is back, before anything else can fail.
      await expect(page.locator('.bw-notice').first()).toBeVisible();
      ourRun = (await undoRecord()).run;
      expect(ourRun, 'the undo record names the run').not.toBe('');
      await expect(page.locator('.bw-notice').first()).toContainText(/Locked \d+ pages?/);
      await expect(page.getByRole('button', { name: 'Undo these locks' })).toBeVisible();
      for (const id of ids) {
        const read = await page.request.get(`/wp-json/wp/v2/pages/${id}?context=edit`, { headers });
        expect((await read.json()).meta._blueworx_page_lock).toBe(!waiting.includes(id));
      }

      // A client cannot move a section on any of them, but can change words.
      for (const id of blockIds) {
        const moved = await move(id);
        expect(moved.status()).toBe(403);
        expect((await moved.json()).message).toContain('locked');
        const reworded = await client.request.post(`/wp-json/wp/v2/pages/${id}`, {
          headers: clientHeaders,
          data: { content: PARAGRAPH('Alpha words, reworded.') + TWO },
        });
        expect(reworded.ok(), await reworded.text()).toBe(true);
      }

      // Everything that could be is locked now, so the screen lists only the ones that cannot be, still waiting.
      await page.goto(SCREEN);
      for (const title of titles) {
        await expect(page.getByText(title)).toHaveCount(0);
      }
      for (const id of waiting) {
        await expect(page.locator(`[data-blueworx-lock-all-row="${id}"]`)).toContainText("Can't lock yet");
      }

      // Lock changes that do not happen must leave the page in the undo record. The REST route stops
      // early on a value that has not changed, so these go straight to update_post_meta() and
      // delete_post_meta() through a small probe file that lives only as long as this test:
      // as somebody the page lock refuses, with the same value as stored ('1', and true, which the database writes as '1' too), and deleting a value that is not there.
      for (const mode of ['refused-update', 'refused-delete', 'same', 'same-true', 'missing-delete']) {
        const probe = await page.request.get(`/?bw_lock_probe=${stamp}&id=${ids[0]}&mode=${mode}`);
        expect(await probe.text(), `probe ${mode}`).toBe('probe done');
        const still = await page.request.get(`/wp-json/wp/v2/pages/${ids[0]}?context=edit`, { headers });
        expect((await still.json()).meta._blueworx_page_lock, `still locked after ${mode}`).toBe(true);
      }

      // One run at a time. While another run holds the claim, a second run is refused and a hand change is
      // refused (the page stays locked and in the record); a claim not renewed for 200 seconds is taken over.
      const probeAs = async (mode) => (await page.request.get(`/?bw_lock_probe=${stamp}&id=${ids[0]}&mode=${mode}`)).text();
      expect(await probeAs('hold')).toBe('claim held');
      await page.goto(SCREEN);
      await page.getByRole('button', { name: 'Undo these locks' }).click();
      await expect(page.locator('.bw-notice').first()).toContainText('Another lock or undo is running');
      const handDuring = await page.request.post(`/wp-json/wp/v2/pages/${ids[0]}`, { headers, data: { meta: { _blueworx_page_lock: false } } });
      expect(handDuring.ok(), 'a hand change during a run is refused').toBe(false);
      const heldRead = await page.request.get(`/wp-json/wp/v2/pages/${ids[0]}?context=edit`, { headers });
      expect((await heldRead.json()).meta._blueworx_page_lock, 'still locked after the refused hand change').toBe(true);
      // A page made while a run goes on still takes its automatic lock.
      const madeDuring = await page.request.post('/wp-json/wp/v2/pages', { headers, data: { title: `Lock-all new ${stamp}`, status: 'publish', content: ONE + TWO } });
      expect(madeDuring.ok(), await madeDuring.text()).toBe(true);
      const madeId = (await madeDuring.json()).id;
      ids.push(madeId);
      const madeRead = await page.request.get(`/wp-json/wp/v2/pages/${madeId}?context=edit`, { headers });
      expect((await madeRead.json()).meta._blueworx_page_lock, 'a page made during a run is locked').toBe(true);
      expect(await probeAs('stale')).toBe('taken over');
      expect(await probeAs('drop')).toBe('claim dropped');
      // Only a page being made may skip the wait: one that is already there may be on the run's list.
      expect(await (await page.request.get(`/?bw_lock_probe=${stamp}&id=${ids[1]}&mode=save-hook`)).text()).toBe('left alone');
      expect(await probeAs('drop')).toBe('claim dropped');
      // Nor may another plugin's lock on a page being made: only the page lock's own automatic lock skips it.
      expect(await probeAs('new-hook')).toBe('left alone');
      expect(await probeAs('drop')).toBe('claim dropped');

      // The admin changes one page's lock by hand: unlocked, then locked again.
      // It is theirs now, so Undo must leave it locked.
      for (const lock of [false, true]) {
        const manual = await page.request.post(`/wp-json/wp/v2/pages/${ids[1]}`, { headers, data: { meta: { _blueworx_page_lock: lock } } });
        expect(manual.ok(), await manual.text()).toBe(true);
      }

      // Undo puts the other two back as they were.
      await page.goto(SCREEN);
      await page.getByRole('button', { name: 'Undo these locks' }).click();
      await expect(page.locator('.bw-notice').first()).toContainText(/back as/);
      // The test's own run is undone: whatever fails after this, cleanup must not go looking for an Undo to press.
      lockPressed = false;
      for (const id of blockIds) {
        const handLocked = id === ids[1];
        const read = await page.request.get(`/wp-json/wp/v2/pages/${id}?context=edit`, { headers });
        expect((await read.json()).meta._blueworx_page_lock).toBe(handLocked);
        const moved = await client.request.post(`/wp-json/wp/v2/pages/${id}`, {
          headers: clientHeaders,
          data: { content: TWO + PARAGRAPH('Alpha words, reworded.') },
        });
        expect(moved.ok(), await moved.text()).toBe(!handLocked);
      }
      await page.goto(SCREEN);
      await expect(page.getByRole('button', { name: 'Undo these locks' })).toHaveCount(0);
    } finally {
      // Never leave a pretend run holding the claim.
      if (ids.length) await page.request.get(`/?bw_lock_probe=${stamp}&id=${ids[0]}&mode=drop`).catch(() => {});
      if (context) await context.close();
      // If the test stopped half-way, put back what the screen locked, so the site is as it was.
      if (lockPressed) {
        // Only this test's own run: the one it noted or, if it stopped before noting it, one that still holds all three of its pages.
        // Whether a page is locked proves nothing, since the test also locks one by hand.
        const record = await undoRecord().catch(() => null);
        const ours = !!record && !!record.token && (ourRun
          ? record.run === ourRun
          : blockIds.length > 0 && blockIds.every((id) => record.pages.map(Number).includes(id)));
        if (ours) {
          await page.goto(SCREEN).catch(() => {});
          // The button undoes the record the screen shows. Press it only if that is the record just checked.
          const shown = await page.locator('input[name="record"]').first().inputValue().catch(() => '');
          const undo = page.getByRole('button', { name: 'Undo these locks' });
          if (shown === record.token && (await undo.count())) await undo.click().catch(() => {});
        }
      }
      rmSync(marker, { force: true });
      rmSync(probeFile, { force: true });
      for (const id of ids) await page.request.delete(`/wp-json/wp/v2/pages/${id}?force=true`, { headers });
      if (userId) await page.request.delete(`/wp-json/wp/v2/users/${userId}?force=true&reassign=1`, { headers });
    }
  });
});
