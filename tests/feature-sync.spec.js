/**
 * The theme and the Labs plugin must have the same features.
 *
 * scripts/check-feature-sync.mjs compares the theme's feature list
 * (includes/features.php) with the plugin's on its main branch. These tests drive
 * that script the way a pull request does:
 *
 * - against a saved copy of the plugin's list, so the rules are proved the same
 *   way every run: it passes as the repo stands, and it fails, naming the
 *   feature, when one is taken out, added, or given another default;
 * - against the plugin's real main branch, which is the check that stops the two
 *   drifting apart again.
 *
 * No browser is needed; like php-checks.spec.js this only runs a script.
 */

import { spawnSync } from 'node:child_process';
import { readFileSync, writeFileSync } from 'node:fs';
import { test, expect } from './helpers.js';

const SCRIPT = 'scripts/check-feature-sync.mjs';
const PLUGIN_COPY = 'tests/fixtures/plugin-features.php';
const THEME = 'includes/features.php';

/**
 * Runs the check.
 *
 * @param {string[]} args Command-line options.
 * @returns {{status: number, output: string}} Exit code and everything it printed.
 */
function runCheck(args) {
  const result = spawnSync('node', [SCRIPT, ...args], { encoding: 'utf8' });

  return { status: result.status, output: `${result.stdout || ''}${result.stderr || ''}` };
}

/**
 * Takes one feature's entry out of a features.php.
 *
 * @param {string} source PHP source.
 * @param {string} key Feature key to remove.
 * @returns {string} The source without that feature.
 */
function withoutFeature(source, key) {
  const start = source.indexOf(`\t\t'${key}'`);
  const next = source.indexOf('\n\t\t\'', start + 1);

  expect(start, `${key} should be in the list`).toBeGreaterThan(-1);

  return source.slice(0, start) + source.slice(next + 1);
}

test.describe('Theme and plugin feature lists', () => {
  test('are in sync as the repo stands', () => {
    const { status, output } = runCheck(['--plugin-file', PLUGIN_COPY]);

    expect(output, output).toContain('feature-sync passed');
    expect(status, output).toBe(0);
  });

  test('every one of the 12 speed switches the theme was missing is in its list', () => {
    const theme = readFileSync(THEME, 'utf8');

    for (const key of [
      'probe_block',
      'missing_page_limit',
      'crawler_rules',
      'guest_page_cache',
      'guest_cart_checks',
      'surerank_link_checks',
      'crawl_delay',
      'weekly_cleanup',
      'slow_log',
      'speed_report',
      'pagespeed',
      'pagespeed_hub',
    ]) {
      expect(theme, `${key} should be registered`).toContain(`'${key}'`);
    }
  });

  test('fail, naming the feature, when the theme loses one', ({}, testInfo) => {
    const broken = testInfo.outputPath('theme-without-slow-log.php');

    writeFileSync(broken, withoutFeature(readFileSync(THEME, 'utf8'), 'slow_log'));

    const { status, output } = runCheck(['--plugin-file', PLUGIN_COPY, '--theme-file', broken]);

    expect(status, output).toBe(1);
    expect(output).toContain('In the plugin but missing from the theme: slow_log');
    expect(output).toContain('Slow-page log');
  });

  test('pass when the theme has a feature the plugin does not: theme-only work never has to go back', ({}, testInfo) => {
    const broken = testInfo.outputPath('plugin-without-pagespeed.php');
    const allowed = testInfo.outputPath('no-theme-only-list.json');
    const base = JSON.parse(readFileSync('feature-sync-allowed.json', 'utf8'));

    delete base.theme_only;
    writeFileSync(allowed, JSON.stringify(base));
    writeFileSync(broken, withoutFeature(readFileSync(PLUGIN_COPY, 'utf8'), 'pagespeed'));

    const { status, output } = runCheck(['--plugin-file', broken, '--allowed', allowed]);

    expect(output, output).toContain('feature-sync passed');
    expect(status, output).toBe(0);
  });

  test('the theme-only features need no list of their own', () => {
    expect(JSON.parse(readFileSync('feature-sync-allowed.json', 'utf8'))).not.toHaveProperty('theme_only');
  });

  test('fail when one is on by default in the theme and off in the plugin', ({}, testInfo) => {
    const changed = testInfo.outputPath('plugin-with-another-default.php');
    const source = readFileSync(PLUGIN_COPY, 'utf8');
    const marker = "\t\t'probe_block'";
    const at = source.indexOf(marker);
    const next = source.indexOf('\n\t\t\'', at + 1);
    const block = source.slice(at, next);

    expect(block).not.toContain("'default'");

    writeFileSync(changed, source.slice(0, at) + block.replace("'guide'", "'default'     => '0',\n\t\t\t'guide'") + source.slice(next));

    const { status, output } = runCheck(['--plugin-file', changed]);

    expect(status, output).toBe(1);
    expect(output).toContain('probe_block');
    expect(output).toContain('on in the theme and off in the plugin');
  });

  /**
   * Gives the plugin copy's probe_block feature a default written the given way.
   *
   * @param {string} written PHP text for the default.
   * @param {string} file Where to write the changed copy.
   * @returns {{status: number, output: string}} The check's result.
   */
  function withProbeBlockDefault(written, file) {
    const source = readFileSync(PLUGIN_COPY, 'utf8');
    const at = source.indexOf("\t\t'probe_block'");
    const next = source.indexOf("\n\t\t'", at + 1);
    const block = source.slice(at, next);

    writeFileSync(file, source.slice(0, at) + block.replace("'guide'", `'default'     => ${written},\n\t\t\t'guide'`) + source.slice(next));

    return runCheck(['--plugin-file', file]);
  }

  test('a feature whose opening line has a comment is still read, and found missing', ({}, testInfo) => {
    const changed = testInfo.outputPath('plugin-with-a-commented-feature.php');
    const source = readFileSync(PLUGIN_COPY, 'utf8');
    const at = source.indexOf("\t\t'probe_block'");
    const added = "\t\t'brand_new_thing' => array( // A note about it.\n\t\t\t'label'   => __( 'A brand new thing', 'blueworx-labs-wordpress' ),\n\t\t\t'default' => '1',\n\t\t),\n";

    writeFileSync(changed, source.slice(0, at) + added + source.slice(at));

    const { status, output } = runCheck(['--plugin-file', changed]);

    expect(status, output).toBe(1);
    expect(output).toContain('brand_new_thing');
    expect(output).toContain('missing from the theme');
  });

  test('a feature written on one line is still read, and found missing', ({}, testInfo) => {
    const changed = testInfo.outputPath('plugin-with-an-odd-feature.php');
    const source = readFileSync(PLUGIN_COPY, 'utf8');
    const at = source.indexOf("\t\t'probe_block'");
    const added = "\t\t'odd_one' => array( 'label' => __( 'Odd', 'blueworx-labs-wordpress' ), 'default' => '1' ),\n";

    writeFileSync(changed, source.slice(0, at) + added + source.slice(at));

    const { status, output } = runCheck(['--plugin-file', changed]);

    expect(status, output).toBe(1);
    expect(output).toContain('odd_one');
    expect(output).toContain('missing from the theme');
  });

  test('an entry whose name is not plain text stops the check, and is named, instead of being skipped', ({}, testInfo) => {
    const changed = testInfo.outputPath('plugin-with-a-constant-name.php');
    const source = readFileSync(PLUGIN_COPY, 'utf8');
    const at = source.indexOf("\t\t'probe_block'");
    const added = "\t\tBLUEWORX_ODD_KEY => array(\n\t\t\t'label' => __( 'Odd', 'blueworx-labs-wordpress' ),\n\t\t),\n";

    writeFileSync(changed, source.slice(0, at) + added + source.slice(at));

    const { status, output } = runCheck(['--plugin-file', changed]);

    expect(status, output).toBe(2);
    expect(output).toContain('BLUEWORX_ODD_KEY');
    expect(output).toContain('cannot read');
  });

  /**
   * Puts a feature, written the given way, into a copy of the plugin's list and runs the check.
   *
   * @param {string} file Name for the changed copy.
   * @param {string} opening How the feature's first lines are written, up to and including "array(".
   * @param {import('@playwright/test').TestInfo} testInfo Where to write it.
   * @returns {{status: number, output: string}} The check's result.
   */
  function withAddedFeature(file, opening, testInfo) {
    const changed = testInfo.outputPath(`plugin-with-${file}.php`);
    const source = readFileSync(PLUGIN_COPY, 'utf8');
    const at = source.indexOf("\t\t'probe_block'");
    const added = `${opening}\n\t\t\t'label'   => __( 'Sneaky', 'blueworx-labs-wordpress' ),\n\t\t\t'default' => '1',\n\t\t),\n`;

    writeFileSync(changed, source.slice(0, at) + added + source.slice(at));

    return runCheck(['--plugin-file', changed]);
  }

  test('a block comment, of any length and anywhere around a feature name, does not hide the feature', ({}, testInfo) => {
    const openings = [
      ['between-name-and-arrow', "\t\t'sneaky_one' /* note */ => array("],
      ['in-front-of-the-name', "\t\t/* note */ 'sneaky_one' => array("],
      ['two-lines-in-front', "\t\t/* a note\n\t\t that runs on */ 'sneaky_one' => array("],
      ['own-doc-block', "\t\t/**\n\t\t * A note.\n\t\t */\n\t\t'sneaky_one' => array("],
      ['two-lines-then-a-tab', "\t\t/* a note\n\t\t that runs on */\t'sneaky_one' => array("],
      ['two-lines-then-a-new-line', "\t\t/* a note\n\t\t that runs on */\n\t\t\t'sneaky_one' => array("],
    ];

    for (const [file, opening] of openings) {
      const { status, output } = withAddedFeature(file, opening, testInfo);

      expect(status, `${file}: ${output}`).toBe(1);
      expect(output, file).toContain('sneaky_one');
      expect(output, file).toContain('missing from the theme');
    }
  });

  test('a name in double quotes, or with a line comment before the arrow, is still read, and found missing', ({}, testInfo) => {
    const openings = [
      ['double-quotes', "\t\t\"sneaky_two\" => array("],
      ['line-comment-before-the-arrow', "\t\t'sneaky_two' // note\n\t\t\t=> array("],
      ['hash-comment-before-the-arrow', "\t\t'sneaky_two' # note\n\t\t\t=> ["],
    ];

    for (const [file, opening] of openings) {
      const { status, output } = withAddedFeature(file, opening, testInfo);

      expect(status, `${file}: ${output}`).toBe(1);
      expect(output, file).toContain('sneaky_two');
      expect(output, file).toContain('missing from the theme');
    }
  });

  test('comment markers inside a feature\'s text are text, and hide nothing', ({}, testInfo) => {
    const changed = testInfo.outputPath('plugin-with-comment-marks-in-text.php');
    const source = readFileSync(PLUGIN_COPY, 'utf8');
    const at = source.indexOf("\t\t'probe_block'");
    const added = [
      "\t\t'first_marked' => array(",
      "\t\t\t'label'       => __( 'Marked one', 'blueworx-labs-wordpress' ),",
      "\t\t\t'description' => __( 'See /docs/* for the pages // and # are fine here too.', 'blueworx-labs-wordpress' ),",
      '\t\t),',
      "\t\t'hidden_between' => array(",
      "\t\t\t'label'   => __( 'Hidden between', 'blueworx-labs-wordpress' ),",
      "\t\t\t'default' => '1',",
      '\t\t),',
      "\t\t'second_marked' => array(",
      "\t\t\t'label'       => __( \"Marked two, it's */checkout\", 'blueworx-labs-wordpress' ),",
      '\t\t),',
      '',
    ].join('\n');

    writeFileSync(changed, source.slice(0, at) + added + source.slice(at));

    const { status, output } = runCheck(['--plugin-file', changed]);

    expect(status, output).toBe(1);

    for (const key of ['first_marked', 'hidden_between', 'second_marked']) {
      expect(output, key).toContain(key);
    }

    expect(output).toContain("Marked two, it's */checkout");
  });

  test('a default written as a bare 0 counts as off, as WordPress reads it', ({}, testInfo) => {
    const { status, output } = withProbeBlockDefault('0', testInfo.outputPath('plugin-numeric-zero.php'));

    expect(status, output).toBe(1);
    expect(output).toContain('probe_block');
    expect(output).toContain('on in the theme and off in the plugin');
  });

  test('a default written in a way that cannot be read is refused, not guessed', ({}, testInfo) => {
    const { status, output } = withProbeBlockDefault('BLUEWORX_OFF', testInfo.outputPath('plugin-constant-default.php'));

    expect(status, output).toBe(2);
    expect(output).toContain('probe_block');
    expect(output).toContain('cannot read');
  });

  test('a deliberate difference passes once it is written down with a reason, and not before', ({}, testInfo) => {
    const broken = testInfo.outputPath('theme-without-crawl-delay.php');
    const allowed = testInfo.outputPath('allowed.json');
    const base = JSON.parse(readFileSync('feature-sync-allowed.json', 'utf8'));

    writeFileSync(broken, withoutFeature(readFileSync(THEME, 'utf8'), 'crawl_delay'));

    writeFileSync(allowed, JSON.stringify({ ...base, plugin_only: { ...base.plugin_only, crawl_delay: 'Left out on purpose for this test.' } }));
    expect(runCheck(['--plugin-file', PLUGIN_COPY, '--theme-file', broken, '--allowed', allowed]).status).toBe(0);

    writeFileSync(allowed, JSON.stringify({ ...base, plugin_only: { ...base.plugin_only, crawl_delay: '' } }));
    const noReason = runCheck(['--plugin-file', PLUGIN_COPY, '--theme-file', broken, '--allowed', allowed]);

    expect(noReason.status, noReason.output).toBe(1);
    expect(noReason.output).toContain('without a reason');
  });

  test('a listed difference that is no longer one fails, so the list cannot go stale', ({}, testInfo) => {
    const allowed = testInfo.outputPath('stale.json');
    const base = JSON.parse(readFileSync('feature-sync-allowed.json', 'utf8'));

    writeFileSync(allowed, JSON.stringify({ ...base, plugin_only: { ...base.plugin_only, login: 'Not a difference at all.' } }));

    const { status, output } = runCheck(['--plugin-file', PLUGIN_COPY, '--allowed', allowed]);

    expect(status, output).toBe(1);
    expect(output).toContain('login');
    expect(output).toContain('no longer a difference');
  });

  test('match the plugin on its main branch', () => {
    const { status, output } = runCheck([]);

    // Exit 2 means GitHub could not be reached, which says nothing about the lists.
    // On a pull request that is a real failure; on a machine with no network it
    // is skipped, and the saved copy above still proves the rules.
    test.skip(status === 2 && !process.env.CI, `The plugin's list could not be fetched here: ${output}`);

    expect(output, output).toContain('feature-sync passed');
    expect(status, output).toBe(0);
  });
});
