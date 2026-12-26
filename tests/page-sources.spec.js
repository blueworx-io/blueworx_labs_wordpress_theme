import { test, expect, login } from './helpers.js';

async function restNonce(page) {
  return (await (await page.request.get('/wp-admin/admin-ajax.php?action=rest-nonce')).text()).trim();
}

/**
 * Opens a page in the block editor and gets WordPress's own pop-ups out of
 * the way. See tests/page-lock.spec.js for why this loops.
 */
async function openEditor(page, id) {
  await page.goto(`/wp-admin/post.php?post=${id}&action=edit`, { waitUntil: 'domcontentloaded', timeout: 120_000 });
  await expect(page.frameLocator('iframe[name="editor-canvas"]').locator('.editor-styles-wrapper')).toBeVisible({ timeout: 60_000 });
  const overlay = page.locator('.components-modal__screen-overlay');
  const deadline = Date.now() + 30000;
  let clearFor = 0;
  while (Date.now() < deadline && clearFor < 2) {
    if (await overlay.count()) {
      clearFor = 0;
      const close = page.getByRole('dialog').first().getByRole('button', { name: /^close$/i }).first();
      if (await close.count()) {
        await close.click();
      }
      await overlay.first().waitFor({ state: 'hidden', timeout: 5000 }).catch(() => {});
    } else {
      clearFor += 1;
    }
    await page.waitForTimeout(1000);
  }
  await expect(overlay).toHaveCount(0);
}

// The Pages list's Source column: the store names its own pages, the test
// mu-plugin names one of its fixtures the way another plugin would, and a
// page with a plugin's source can only be viewed or edited from the list —
// not trashed, whichever way the request comes. Every other page is given a
// source in the editor, which will not publish it without one.
const PAGES = '/wp-admin/edit.php?post_type=page&post_status=all';

function row(page, title) {
  return page
    .locator('#the-list tr', { has: page.locator('a.row-title', { hasText: new RegExp(`^${title}$`) }) })
    .first();
}

test('the column is there, headed Source, next to Title', async ({ page }) => {
  await login(page);
  await page.goto(PAGES);
  const headings = await page.locator('thead th').allInnerTexts();
  const title = headings.findIndex((h) => h.trim() === 'Title');
  expect(headings[title + 1].trim()).toBe('Source');
});

test("the store's pages read SureCart page and keep only view and edit", async ({ page }) => {
  await login(page);
  await page.goto(PAGES);
  for (const title of ['Checkout fixture', 'Thank you fixture', 'Dashboard fixture']) {
    const r = row(page, title);
    await expect(r.locator('.column-blueworx_page_source')).toHaveText('SureCart page');
    await expect(r.locator('.row-actions .edit')).toHaveCount(1);
    await expect(r.locator('.row-actions .view')).toHaveCount(1);
    await expect(r.locator('.row-actions .inline')).toHaveCount(0);
    await expect(r.locator('.row-actions .trash')).toHaveCount(0);
  }
});

test('another plugin names its page through the filter', async ({ page }) => {
  await login(page);
  await page.goto(PAGES);
  const r = row(page, 'Claimed dashboard fixture');
  await expect(r.locator('.column-blueworx_page_source')).toHaveText('Fixture page');
  await expect(r.locator('.row-actions .trash')).toHaveCount(0);
});

test("the site's privacy policy reads Legal page", async ({ page }) => {
  await login(page);
  // Whichever page Settings > Privacy points at, whatever it is called —
  // on a site that chose one before the theme arrived it has no legal meta,
  // and it must read Legal page all the same.
  await page.goto('/wp-admin/options-privacy.php');
  const title = (await page.locator('#page_for_privacy_policy option:checked').textContent()).trim();
  expect(title).not.toBe('');
  await page.goto(`${PAGES}&s=${encodeURIComponent(title)}`);
  const r = row(page, title.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
  await expect(r.locator('.column-blueworx_page_source')).toHaveText('Legal page');
  await expect(r.locator('.row-actions .trash')).toHaveCount(0);
});

test('a page with no source says so, and can still be trashed', async ({ page }) => {
  await login(page);
  await page.goto(PAGES);
  // Sample Page was made before the theme arrived, so nobody gave it a source.
  const r = row(page, 'Sample Page');
  await expect(r.locator('.column-blueworx_page_source .blueworx-page-source-missing')).toHaveText('No source');
  await expect(r.locator('.row-actions .trash')).toHaveCount(1);
});

test('a page published with no source, outside the editor, is a Site page', async ({ page }) => {
  await login(page);
  const headers = { 'X-WP-Nonce': await restNonce(page) };
  const title = `Source default ${Date.now()}`;
  const made = await page.request.post('/wp-json/wp/v2/pages', { headers, data: { title, status: 'publish', content: '<p>Words.</p>' } });
  expect(made.ok()).toBe(true);
  const { id } = await made.json();
  try {
    await page.goto(`${PAGES}&s=${encodeURIComponent(title)}`);
    const r = row(page, title);
    await expect(r.locator('.column-blueworx_page_source')).toHaveText('Site page');
    // A chosen source is a label only: the page is not locked like a plugin's.
    await expect(r.locator('.row-actions .trash')).toHaveCount(1);
  } finally {
    await page.request.delete(`/wp-json/wp/v2/pages/${id}?force=true`, { headers });
  }
});

test('the editor will not publish a page until it has a source', async ({ page }) => {
  test.setTimeout(240_000);
  await login(page);
  const headers = { 'X-WP-Nonce': await restNonce(page) };
  const title = `Source required ${Date.now()}`;
  const made = await page.request.post('/wp-json/wp/v2/pages', {
    headers,
    data: { title, status: 'draft', content: '<!-- wp:paragraph --><p>Words.</p><!-- /wp:paragraph -->' },
  });
  expect(made.ok()).toBe(true);
  const { id } = await made.json();
  try {
    await openEditor(page, id);

    // Nothing is held back while the page is only a draft.
    const publish = page.getByRole('region', { name: 'Editor top bar' }).getByRole('button', { name: 'Publish', exact: true });
    await expect(publish).toBeEnabled();

    // Publishing is held back, and the editor says why.
    await publish.click();
    const checks = page.locator('.editor-post-publish-panel');
    await expect(checks.locator('.blueworx-page-source__required')).toContainText('Choose a source for this page before publishing.');
    const finalPublish = checks.locator('.editor-post-publish-button');
    await expect(finalPublish).toBeDisabled();

    // Choosing one lets it through.
    await checks.getByLabel('Where this page comes from').selectOption('site');
    await expect(checks.locator('.blueworx-page-source__required')).toHaveCount(0);
    await expect(finalPublish).toBeEnabled();
    await finalPublish.click();
    await expect(page.locator('.editor-post-publish-panel__header-published, .post-publish-panel__postpublish-header').first()).toBeVisible({ timeout: 60_000 });

    const saved = await (await page.request.get(`/wp-json/wp/v2/pages/${id}?context=edit`, { headers })).json();
    expect(saved.status).toBe('publish');
    expect(saved.meta._blueworx_page_source).toBe('site');
  } finally {
    await page.request.delete(`/wp-json/wp/v2/pages/${id}?force=true`, { headers });
  }
});

test('a bulk trash of a page with a source is refused', async ({ page }) => {
  await login(page);
  await page.goto(PAGES);
  await row(page, 'Checkout fixture').locator('input[type="checkbox"]').check();
  await page.selectOption('#bulk-action-selector-top', 'trash');
  await page.click('#doaction');
  await expect(page.locator('body')).toContainText('This is a SureCart page. The site is served from it, so it cannot be deleted.');
  // And it is still there.
  await page.goto(PAGES);
  await expect(row(page, 'Checkout fixture')).toHaveCount(1);
});
