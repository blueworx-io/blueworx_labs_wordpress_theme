/**
 * A site's own fonts, uploaded on the Design screen.
 *
 * The PHP checks cover what a file must be and how the list is kept. This
 * covers what only a real site shows: a real font can be uploaded, italic
 * included, chosen for headings, body and intro text, and then loads in the
 * browser from the site itself on every public page and in the block editor,
 * with nothing asked of Google.
 *
 * Safe to point at a site that already has fonts: every font made here has a
 * name of its own, and only those are removed afterwards. The font choices the
 * site had are put back.
 */

import fs from 'node:fs';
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

// Real fonts, read from the theme's own files (open licence), never copied into the tests.
const themeFont = (name) => fs.readFileSync(new URL(`../assets/fonts/${name}`, import.meta.url));

// A name for this run, so nothing here is ever mistaken for a font the site already holds.
const RUN = Date.now().toString(36);
let counter = 0;

/** A family name no other run or site will have, and the id the site gives it. */
function newFamily(label) {
  counter += 1;
  const name = `PWT ${RUN} ${counter} ${label}`;
  return { name, id: `upload-${name.toLowerCase().replace(/[^a-z0-9]+/g, '-')}` };
}

let created = [];
let original = {};

/**
 * Uploads one font file and saves the screen.
 */
async function uploadFont(page, { family, weight = '400', italic = false, name = 'font.woff2', buffer, skipBrowserCheck = false }) {
  if (!created.includes(family)) created.push(family);
  await page.goto(DESIGN_PATH);
  await page.fill('#blueworx_font_family', family);
  await page.selectOption('#blueworx_font_weight', weight);
  if (italic) await page.locator('label.bw-check', { hasText: 'This file is the italic' }).click();
  await page.setInputFiles('#blueworx_font_file', { name, mimeType: 'application/octet-stream', buffer });
  // The screen asks the browser to read a font before sending it. Tests of what the server
  // does with a bad file say the browser has already looked, so the file still reaches it.
  if (skipBrowserCheck) await page.evaluate(() => { document.getElementById('blueworx_font_file').form.dataset.blueworxFontChecked = '1'; });
  await save(page);
}

/**
 * Saves the screen as it stands, and waits until the page that follows has loaded.
 *
 * Waits for the navigation itself, not only for "loaded": with a font file in the form the
 * browser reads it before sending, so the page can still be the old one for a moment, and
 * moving on then would cut the upload short.
 */
async function save(page) {
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
    page.locator('.bw-savebar button[type="submit"]').click(),
  ]);
}

/** The font choices the site has right now. */
async function readChoices(page) {
  await page.goto(DESIGN_PATH);
  const choices = {};
  for (const key of ['heading_font', 'body_font', 'label_font', 'intro_font']) {
    choices[key] = await page.inputValue(`#blueworx_design_${key}`);
  }
  return choices;
}

/**
 * Removes only the fonts this test made, and puts the site's own font choices back.
 */
async function cleanUp(page) {
  await page.goto(DESIGN_PATH);
  for (const [key, value] of Object.entries(original)) {
    await page.selectOption(`#blueworx_design_${key}`, value);
  }
  for (const family of created) {
    const labels = page.locator('label.bw-check', { hasText: `Remove ${family},` });
    for (let i = 0, n = await labels.count(); i < n; i++) {
      await labels.nth(i).click();
    }
  }
  await save(page);
  // A font that was in use when it was removed has been put back to its default; the
  // choices the site had are not any of ours, so they are set again.
  await page.goto(DESIGN_PATH);
  for (const [key, value] of Object.entries(original)) {
    if ((await page.inputValue(`#blueworx_design_${key}`)) !== value) {
      await page.selectOption(`#blueworx_design_${key}`, value);
    }
  }
  await save(page);
}

/** The home page as a visitor's browser receives it. */
async function homeHtml(page) {
  return (await page.request.get(cacheBust('/'))).text();
}

test.describe('BlueWorx > Design: the site\'s own fonts', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );

  test.beforeEach(async ({ page }) => {
    created = [];
    await login(page);
    original = await readChoices(page);
  });

  test.afterEach(async ({ page }) => {
    await restoreAll([['the site\'s own fonts and choices', () => cleanUp(page)]]);
  });

  test('uploaded fonts, italic included, are chosen, load in the browser and come from the site', async ({ page }) => {
    const aero = newFamily('Aero');
    const exo = newFamily('Exo');

    await uploadFont(page, { family: aero.name, weight: '700', name: 'aero-bold.woff2', buffer: themeFont('sora-700.woff2') });
    await expect(page.locator('.bw-notice--success')).toContainText(`${aero.name} is added`);

    // A family with only an italic file cannot be chosen: all its text would come out italic.
    await uploadFont(page, { family: exo.name, weight: '400', italic: true, name: 'exo-italic.woff2', buffer: themeFont('inter-500.woff2') });
    await expect(page.locator('#blueworx_design_body_font option', { hasText: exo.name })).toHaveCount(0);
    await expect(page.locator('body')).toContainText('only italic files');
    await uploadFont(page, { family: exo.name, weight: '400', name: 'exo-upright.woff2', buffer: themeFont('inter-400.woff2') });

    // Both are on offer for all three choices.
    for (const select of ['heading_font', 'body_font', 'intro_font']) {
      await expect(page.locator(`#blueworx_design_${select} option`, { hasText: aero.name })).toHaveCount(1);
      await expect(page.locator(`#blueworx_design_${select} option`, { hasText: exo.name })).toHaveCount(1);
    }

    await page.selectOption('#blueworx_design_heading_font', aero.id);
    await page.selectOption('#blueworx_design_body_font', aero.id);
    await page.selectOption('#blueworx_design_intro_font', exo.id);
    await save(page);
    await expect(page.locator('#blueworx_design_intro_font')).toHaveValue(exo.id);

    const html = await homeHtml(page);
    expect(html).toContain(`--font-heading:"${aero.name}"`);
    expect(html).toContain(`--font-intro:"${exo.name}"`);
    // Named for the base styles only because an intro font was chosen.
    expect(html).toContain(`--font-intro-chosen:"${exo.name}"`);

    const faces = html.match(/@font-face\{[^}]+\}/g) || [];
    const aeroFace = faces.find((face) => face.includes(`"${aero.name}"`));
    const exoItalic = faces.find((face) => face.includes(`"${exo.name}"`) && face.includes('font-style:italic'));
    expect(aeroFace, 'a face for the upright font').toContain('font-style:normal;font-weight:700');
    expect(exoItalic, 'a face for the italic font').toContain('font-weight:400');
    expect(exoItalic).toContain('format("woff2")');

    // From the site's own uploads, never the theme and never Google.
    const url = exoItalic.match(/url\(([^)]+)\)/)[1];
    expect(url).toContain('/uploads/blueworx-fonts/');
    expect(url).not.toContain('/themes/');
    expect(html).not.toMatch(/fonts\.(googleapis|gstatic)\.com/);
    expect((await page.request.get(url)).status()).toBe(200);

    // The browser loads them: a real font, not just a file that downloads.
    await page.goto(cacheBust('/'));
    const loaded = await page.evaluate(async ([upright, italic]) => {
      const one = await document.fonts.load(`700 16px "${upright}"`);
      const two = await document.fonts.load(`italic 400 16px "${italic}"`);
      return { upright: one.map((f) => f.status), italic: two.map((f) => f.status) };
    }, [aero.name, exo.name]);
    expect(loaded.upright).toEqual(['loaded']);
    expect(loaded.italic).toEqual(['loaded']);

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
    expect(css).toContain(`font-family:"${exo.name}";font-style:italic`);
    expect(css).toContain(`--font-intro:"${exo.name}"`);
  });

  test('intro text keeps the font it inherits until an intro font is picked', async ({ page }) => {
    await page.goto(DESIGN_PATH);
    await page.selectOption('#blueworx_design_body_font', 'serif');
    await page.selectOption('#blueworx_design_intro_font', '');
    await save(page);

    const html = await homeHtml(page);
    const body = html.match(/--font-body:([^;]+);/);
    const intro = html.match(/--font-intro:([^;]+);/);
    expect(intro, 'the intro font style').not.toBeNull();
    expect(intro[1]).toBe(body[1]);
    // Nothing tells the base styles to change inherited fonts yet.
    expect(html).not.toContain('--font-intro-chosen');
  });

  test('a file that is not a font, or is cut short, is refused', async ({ page }) => {
    const bad = newFamily('Bad');
    await uploadFont(page, {
      family: bad.name,
      name: 'trick.woff2',
      buffer: Buffer.from('<?php echo 1; ?> not a font at all'),
      skipBrowserCheck: true,
    });
    await expect(page.locator('.bw-notice--danger')).toContainText('The font was not added');
    await expect(page.locator('.bw-notice--danger')).toContainText('Everything else was saved');

    const whole = themeFont('inter-400.woff2');
    await uploadFont(page, { family: bad.name, name: 'cut.woff2', buffer: whole.subarray(0, Math.floor(whole.length / 2)), skipBrowserCheck: true });
    await expect(page.locator('.bw-notice--danger')).toContainText('damaged or cut short');
    await expect(page.locator('#blueworx_design_heading_font option', { hasText: bad.name })).toHaveCount(0);

    // A cut-short file never replaces one that works.
    const keep = newFamily('Keep');
    await uploadFont(page, { family: keep.name, name: 'good.woff2', buffer: whole });
    await uploadFont(page, { family: keep.name, name: 'cut.woff2', buffer: whole.subarray(0, 100), skipBrowserCheck: true });
    await expect(page.locator('.bw-notice--danger')).toContainText('damaged or cut short');
    await expect(page.locator('#blueworx_design_heading_font option', { hasText: keep.name })).toHaveCount(1);
  });

  test('a font damaged in the middle is caught by the browser before it is sent', async ({ page }) => {
    const keep = newFamily('Intact');
    const whole = themeFont('inter-400.woff2');
    await uploadFont(page, { family: keep.name, name: 'good.woff2', buffer: whole });
    await expect(page.locator('.bw-notice--success')).toContainText(`${keep.name} is added`);

    // The same length, the same header, but the compressed data in the middle is gone.
    const damaged = Buffer.from(whole);
    damaged.fill(0, 200, whole.length - 100);

    await page.goto(DESIGN_PATH);
    await page.fill('#blueworx_font_family', keep.name);
    await page.setInputFiles('#blueworx_font_file', { name: 'damaged.woff2', mimeType: 'application/octet-stream', buffer: damaged });
    await page.locator('.bw-savebar button[type="submit"]').click();

    await expect.poll(() => page.evaluate(() => document.getElementById('blueworx_font_file').validationMessage)).toContain('could not read that file as a font');
    // Nothing was sent: the screen is still the one that was filled in.
    await expect(page.locator('#blueworx_font_family')).toHaveValue(keep.name);
    await page.goto(DESIGN_PATH);
    await expect(page.locator('label.bw-check', { hasText: `Remove ${keep.name},` })).toHaveCount(1);
  });

  test('a font damaged in the middle is refused by the server when the browser check is skipped', async ({ page }) => {
    const keep = newFamily('Served');
    const whole = themeFont('inter-400.woff2');
    await uploadFont(page, { family: keep.name, name: 'good.woff2', buffer: whole });
    await expect(page.locator('.bw-notice--success')).toContainText(`${keep.name} is added`);

    const damaged = Buffer.from(whole);
    damaged.fill(0, 200, whole.length - 100);
    await uploadFont(page, { family: keep.name, name: 'damaged.woff2', buffer: damaged, skipBrowserCheck: true });
    await expect(page.locator('.bw-notice--danger')).toContainText('The font was not added');
    await expect(page.locator('#blueworx_design_heading_font option', { hasText: keep.name })).toHaveCount(1);
  });

  test('a request bigger than the server takes says so and saves nothing', async ({ page }) => {
    const big = newFamily('Big');
    const before = await readChoices(page);

    // Past PHP's post_max_size the whole form is dropped; past our own limit it is refused with a reason.
    await uploadFont(page, { family: big.name, name: 'huge.woff2', buffer: Buffer.concat([Buffer.from('wOF2'), Buffer.alloc(12 * 1024 * 1024)]), skipBrowserCheck: true });
    await expect(page.locator('.bw-notice--danger')).toContainText(/Nothing was saved|too big/);
    await expect(page.locator('#blueworx_design_heading_font option', { hasText: big.name })).toHaveCount(0);
    expect(await readChoices(page)).toEqual(before);
  });

  test('a removed font goes, and what used it goes back to the default', async ({ page }) => {
    const short = newFamily('Short');
    await uploadFont(page, { family: short.name, name: 'short.woff2', buffer: themeFont('inter-600.woff2') });
    await page.selectOption('#blueworx_design_heading_font', short.id);
    await save(page);

    const html = await homeHtml(page);
    const url = html.match(new RegExp(`"${short.name}";[^}]*url\\(([^)]+)\\)`))[1];
    expect((await page.request.get(url)).status()).toBe(200);

    await page.locator('label.bw-check', { hasText: `Remove ${short.name},` }).click();
    await save(page);

    await expect(page.locator('.bw-notice--success')).toContainText('removed');
    await expect(page.locator('#blueworx_design_heading_font')).toHaveValue('sora');
    expect((await page.request.get(url)).status()).toBe(404);
    expect(await homeHtml(page)).not.toContain(short.name);
  });
});
