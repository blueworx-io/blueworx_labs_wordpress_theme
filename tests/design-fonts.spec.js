/**
 * A site's own fonts, uploaded on the Design screen.
 *
 * The PHP checks cover what a file must be and how the list is kept. This
 * covers what only a real site shows: a font can be uploaded, italic included,
 * chosen for headings, body and intro text, and then reaches every public page
 * and the block editor from the site itself, with nothing asked of Google.
 */

import {
  test,
  expect,
  isPlaceholder,
  ADMIN_USER,
  ADMIN_PASS,
  login,
  cacheBust,
  restoreAll,
} from './helpers.js';

const DESIGN_PATH = '/wp-admin/admin.php?page=blueworx-design';

// A woff2 starts with these four bytes; the rest is padding. Enough to be judged a font.
const woff2 = (extra = 'x') => Buffer.concat([Buffer.from('wOF2'), Buffer.from(extra.repeat(64))]);

/**
 * Uploads one font file and saves the screen.
 */
async function uploadFont(page, { family, weight = '400', italic = false, name = 'font.woff2', buffer = woff2() }) {
  await page.goto(DESIGN_PATH);
  await page.fill('#blueworx_font_family', family);
  await page.selectOption('#blueworx_font_weight', weight);
  if (italic) await page.locator('label.bw-check', { hasText: 'This file is the italic' }).click();
  await page.setInputFiles('#blueworx_font_file', { name, mimeType: 'application/octet-stream', buffer });
  await page.locator('.bw-savebar button[type="submit"]').click();
  await page.waitForLoadState('domcontentloaded');
}

/**
 * Removes every uploaded font file and puts the default fonts back.
 */
async function resetFonts(page) {
  await page.goto(DESIGN_PATH);
  await page.selectOption('#blueworx_design_heading_font', 'sora');
  await page.selectOption('#blueworx_design_body_font', 'inter');
  await page.selectOption('#blueworx_design_intro_font', '');
  const labels = page.locator('label.bw-check:has(input[name="blueworx_font_remove[]"])');
  for (let i = 0, n = await labels.count(); i < n; i++) {
    await labels.nth(i).click();
  }
  await page.locator('.bw-savebar button[type="submit"]').click();
  await page.waitForLoadState('domcontentloaded');
}

test.describe('BlueWorx > Design: the site\'s own fonts', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );

  test.beforeEach(async ({ page }) => {
    await login(page);
  });

  test.afterEach(async ({ page }) => {
    await restoreAll([['default fonts', () => resetFonts(page)]]);
  });

  test('uploaded fonts, italic included, are chosen and load from the site on every page', async ({ page }) => {
    await uploadFont(page, { family: 'Aero Matics', weight: '700', name: 'aero-bold.woff2' });
    await expect(page.locator('.bw-notice--success')).toContainText('Aero Matics is added');
    await uploadFont(page, { family: 'Exo Test', weight: '400', italic: true, name: 'exo-italic.woff2' });
    await expect(page.locator('.bw-notice--success')).toContainText('Exo Test is added');

    // A family with only an italic file cannot be chosen: all its text would come out italic.
    await expect(page.locator('#blueworx_design_body_font option', { hasText: 'Exo Test' })).toHaveCount(0);
    await expect(page.locator('body')).toContainText('only italic files');
    await uploadFont(page, { family: 'Exo Test', weight: '400', name: 'exo-upright.woff2' });

    // Both are on offer for all three choices.
    for (const select of ['heading_font', 'body_font', 'intro_font']) {
      await expect(page.locator(`#blueworx_design_${select} option`, { hasText: 'Aero Matics' })).toHaveCount(1);
      await expect(page.locator(`#blueworx_design_${select} option`, { hasText: 'Exo Test' })).toHaveCount(1);
    }
    await expect(page.locator('[data-testid="blueworx-font-files"]').first()).toContainText('Remove');

    await page.selectOption('#blueworx_design_heading_font', 'upload-aero-matics');
    await page.selectOption('#blueworx_design_body_font', 'upload-aero-matics');
    await page.selectOption('#blueworx_design_intro_font', 'upload-exo-test');
    await page.locator('.bw-savebar button[type="submit"]').click();
    await page.waitForLoadState('domcontentloaded');
    await expect(page.locator('#blueworx_design_intro_font')).toHaveValue('upload-exo-test');

    const html = await (await page.request.get(cacheBust('/'))).text();
    expect(html).toContain('--font-heading:"Aero Matics"');
    expect(html).toContain('--font-intro:"Exo Test"');

    const faces = html.match(/@font-face\{[^}]+\}/g) || [];
    const aero = faces.find((face) => face.includes('"Aero Matics"'));
    const exo = faces.find((face) => face.includes('"Exo Test"') && face.includes('font-style:italic'));
    expect(aero, 'a face for the upright font').toContain('font-style:normal;font-weight:700');
    expect(exo, 'a face for the italic font').toContain('font-style:italic;font-weight:400');
    expect(exo).toContain('format("woff2")');

    // From the site's own uploads, never the theme and never Google.
    const url = exo.match(/url\(([^)]+)\)/)[1];
    expect(url).toContain('/uploads/blueworx-fonts/');
    expect(url).not.toContain('/themes/');
    expect(html).not.toMatch(/fonts\.(googleapis|gstatic)\.com/);
    const file = await page.request.get(url);
    expect(file.status()).toBe(200);

    // And the block editor gets the same faces and the intro font.
    await page.goto('/wp-admin/post-new.php?post_type=page');
    await page.waitForFunction(() => window.wp?.data?.select('core/block-editor'));
    const css = await page.evaluate(() =>
      wp.data
        .select('core/block-editor')
        .getSettings()
        .styles.map((style) => style.css || '')
        .join('\n')
    );
    expect(css).toContain('font-family:"Exo Test";font-style:italic');
    expect(css).toContain('--font-intro:"Exo Test"');
  });

  test('the intro font follows the body font until one is picked', async ({ page }) => {
    await page.goto(DESIGN_PATH);
    await page.selectOption('#blueworx_design_body_font', 'serif');
    await page.selectOption('#blueworx_design_intro_font', '');
    await page.locator('.bw-savebar button[type="submit"]').click();
    await page.waitForLoadState('domcontentloaded');

    const html = await (await page.request.get(cacheBust('/'))).text();
    const body = html.match(/--font-body:([^;]+);/);
    const intro = html.match(/--font-intro:([^;]+);/);
    expect(intro, 'the intro font style').not.toBeNull();
    expect(intro[1]).toBe(body[1]);
  });

  test('a file that is not a font is refused and nothing else is lost', async ({ page }) => {
    await uploadFont(page, {
      family: 'Not A Font',
      name: 'trick.woff2',
      buffer: Buffer.from('<?php echo 1; ?> not a font at all'),
    });

    await expect(page.locator('.bw-notice--danger')).toContainText('The font was not added');
    await expect(page.locator('.bw-notice--danger')).toContainText('Everything else was saved');
    await expect(page.locator('#blueworx_design_heading_font option', { hasText: 'Not A Font' })).toHaveCount(0);
  });

  test('a removed font goes, and what used it goes back to the default', async ({ page }) => {
    await uploadFont(page, { family: 'Short Lived', name: 'short.woff2' });
    await page.selectOption('#blueworx_design_heading_font', 'upload-short-lived');
    await page.locator('.bw-savebar button[type="submit"]').click();
    await page.waitForLoadState('domcontentloaded');

    const html = await (await page.request.get(cacheBust('/'))).text();
    const url = html.match(/"Short Lived";[^}]*url\(([^)]+)\)/)[1];
    expect((await page.request.get(url)).status()).toBe(200);

    await page.locator('label.bw-check', { hasText: 'Remove Short Lived' }).click();
    await page.locator('.bw-savebar button[type="submit"]').click();
    await page.waitForLoadState('domcontentloaded');

    await expect(page.locator('.bw-notice--success')).toContainText('removed');
    await expect(page.locator('#blueworx_design_heading_font')).toHaveValue('sora');
    expect((await page.request.get(url)).status()).toBe(404);
    expect(await (await page.request.get(cacheBust('/'))).text()).not.toContain('Short Lived');
  });
});
