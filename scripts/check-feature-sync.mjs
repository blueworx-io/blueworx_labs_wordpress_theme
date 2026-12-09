#!/usr/bin/env node
/**
 * Fails when this theme's feature list differs from the Labs plugin's.
 *
 * The theme and the plugin are the same code under the same names, so a feature
 * in one and not the other is a site that behaves differently depending on which
 * of the two it runs. blueworx.io runs the theme and a speed feature went into
 * the plugin only; this check is what stops that happening twice.
 *
 * "Feature list" is the registry in includes/features.php: every key in
 * blueworx_get_feature_definitions(), and whether the key is on or off by
 * default. The plugin's copy is read from its main branch on GitHub.
 *
 * Deliberate differences are written down, with the reason, in
 * feature-sync-allowed.json. An entry that is no longer a difference fails too,
 * so the list cannot go stale.
 *
 * Usage:
 *   node scripts/check-feature-sync.mjs
 *   node scripts/check-feature-sync.mjs --plugin-file path/to/features.php
 *
 * Options:
 *   --plugin-file  Read the plugin's includes/features.php from this file, not GitHub.
 *   --theme-file   The theme's includes/features.php (default: includes/features.php).
 *   --allowed      The list of deliberate differences (default: feature-sync-allowed.json).
 *
 * Exit codes: 0 in sync, 1 the lists differ, 2 the plugin's list could not be read.
 */
import { readFileSync, existsSync } from 'node:fs';
import { resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const PLUGIN_URL =
  process.env.BLUEWORX_PLUGIN_FEATURES_URL ||
  'https://raw.githubusercontent.com/blueworx-io/blueworx_labs_wordpress/main/includes/features.php';

/**
 * Reads a feature's 'default' the way blueworx_get_feature_default() does.
 *
 * WordPress turns it into a string and treats exactly '0' as off, so '0', "0" and
 * a bare 0 are all off, and everything else is on. A value that cannot be read the
 * same way (a constant, a function call, a sum) is refused rather than guessed.
 *
 * @param {string} key Feature key, for the message.
 * @param {string} raw The PHP text after 'default' =>.
 * @returns {string} '1' for on, '0' for off.
 */
function defaultAsWordPressReadsIt(key, raw) {
  const text = raw.trim();
  let value;

  const quoted = /^'([^'\\]*)'$|^"([^"\\$]*)"$/.exec(text);

  if (quoted) {
    value = quoted[1] !== undefined ? quoted[1] : quoted[2];
  } else if (/^-?\d+$/.test(text)) {
    value = String(Number(text));
  } else if (/^(false|null)$/i.test(text)) {
    value = '';
  } else if (/^true$/i.test(text)) {
    value = '1';
  } else {
    throw new Error(`the default of "${key}" is written as ${text}, which this check cannot read. Write it as '0' or '1'.`);
  }

  return value === '0' ? '0' : '1';
}

/**
 * Reads the feature registry out of a features.php file.
 *
 * @param {string} source PHP source of includes/features.php.
 * @returns {Map<string, {label: string, def: string}>} Feature key to its label and default ('1' or '0').
 */
export function parseFeatures(source) {
  const start = source.indexOf('function blueworx_get_feature_definitions');
  const end = source.indexOf('function blueworx_get_feature_default');
  // Block comments are taken out first, however many lines they run over and wherever
  // they sit (in front of a name, between it and the arrow), so what is left is what PHP runs.
  const body = (start >= 0 ? source.slice(start, end > start ? end : undefined) : '').replace(/\/\*[\s\S]*?\*\//g, '');
  const features = new Map();
  // Each feature opens on a line of exactly two tabs: 'key' => array(  (a comment may follow).
  const opener = /^\t\t *'([a-z0-9_]+)'\s*=>\s*array\([ \t]*(?:(?:\/\/|#)[^\n]*|\/\*[^\n]*\*\/[ \t]*)?$/gm;
  const found = [...body.matchAll(opener)];

  // Anything at that level that starts a key but was not read above is a feature this
  // check would silently skip, and a skipped feature is a difference it cannot see.
  // So it stops and names it, rather than pass.
  // Not tied to what follows the name: a comment between it and => is still an entry.
  // A name may be in either kind of quotes.
  const keyed = [...body.matchAll(/^(?:\t\t| {8}) *(?:'([^']+)'|"([^"]+)")/gm)].map((match) => match[1] || match[2]);
  const read = new Set(found.map((match) => match[1]));
  const unread = keyed.filter((key) => !read.has(key));

  if (unread.length > 0) {
    throw new Error(`the feature list has an entry this check cannot read: ${unread.join(', ')}. Write each one as '<key>' => array( on a line of its own (two tabs in), as the others are, or fix scripts/check-feature-sync.mjs.`);
  }

  found.forEach((match, i) => {
    const block = body.slice(match.index, i + 1 < found.length ? found[i + 1].index : undefined);
    const def = /^\t\t\t'default'\s*=>\s*(.+?)\s*,?\s*$/m.exec(block);
    const label = /'label'\s*=>\s*__\(\s*'((?:[^'\\]|\\.)*)'/.exec(block);

    features.set(match[1], {
      label: label ? label[1].replace(/\\'/g, "'") : match[1],
      def: def ? defaultAsWordPressReadsIt(match[1], def[1]) : '1',
    });
  });

  return features;
}

/**
 * Compares the two lists against the written list of deliberate differences.
 *
 * @param {Map} theme   The theme's features.
 * @param {Map} plugin  The plugin's features.
 * @param {object} allowed Deliberate differences: theme_only, plugin_only, different_default, each key to a reason.
 * @returns {string[]} One plain sentence per problem; empty when the two are in sync.
 */
export function compareFeatures(theme, plugin, allowed = {}) {
  const problems = [];
  const themeOnly = allowed.theme_only || {};
  const pluginOnly = allowed.plugin_only || {};
  const differentDefault = allowed.different_default || {};
  const name = (map, key) => `${key} ("${map.get(key).label}")`;

  const actual = { theme_only: new Set(), plugin_only: new Set(), different_default: new Set() };

  for (const key of plugin.keys()) {
    if (!theme.has(key)) {
      actual.plugin_only.add(key);
    } else if (theme.get(key).def !== plugin.get(key).def) {
      actual.different_default.add(key);
    }
  }

  for (const key of theme.keys()) {
    if (!plugin.has(key)) {
      actual.theme_only.add(key);
    }
  }

  for (const key of actual.plugin_only) {
    if (!pluginOnly[key]) {
      problems.push(`In the plugin but missing from the theme: ${name(plugin, key)}. Copy it across, or list it under "plugin_only" in feature-sync-allowed.json with the reason.`);
    }
  }

  for (const key of actual.theme_only) {
    if (!themeOnly[key]) {
      problems.push(`In the theme but missing from the plugin: ${name(theme, key)}. Add it to the plugin, or list it under "theme_only" in feature-sync-allowed.json with the reason.`);
    }
  }

  for (const key of actual.different_default) {
    if (!differentDefault[key]) {
      problems.push(
        `On by default in one and off in the other: ${name(theme, key)} is ${theme.get(key).def === '1' ? 'on' : 'off'} in the theme and ${plugin.get(key).def === '1' ? 'on' : 'off'} in the plugin. Make them match, or list it under "different_default" in feature-sync-allowed.json with the reason.`
      );
    }
  }

  // An entry that no longer describes a real difference is clutter that hides the
  // next real one, so it fails until it is taken out.
  const lists = { theme_only: themeOnly, plugin_only: pluginOnly, different_default: differentDefault };

  for (const [list, entries] of Object.entries(lists)) {
    for (const [key, reason] of Object.entries(entries)) {
      if (typeof reason !== 'string' || reason.trim() === '') {
        problems.push(`feature-sync-allowed.json lists ${key} under "${list}" without a reason. Say why the difference is deliberate.`);
      } else if (!actual[list].has(key)) {
        problems.push(`feature-sync-allowed.json lists ${key} under "${list}", but that is no longer a difference. Take it out of the list.`);
      }
    }
  }

  return problems;
}

function option(args, flag, fallback) {
  const at = args.indexOf(flag);

  return at >= 0 && args[at + 1] ? args[at + 1] : fallback;
}

async function main() {
  const args = process.argv.slice(2);
  const themeFile = option(args, '--theme-file', 'includes/features.php');
  const allowedFile = option(args, '--allowed', 'feature-sync-allowed.json');
  const pluginFile = option(args, '--plugin-file', '');

  let pluginSource;

  try {
    if (pluginFile) {
      pluginSource = readFileSync(pluginFile, 'utf8');
    } else {
      // A dropped connection is not a difference between the two lists: ask again, twice.
      for (let attempt = 1; ; attempt += 1) {
        try {
          const response = await fetch(PLUGIN_URL);

          if (!response.ok) {
            throw new Error(`GitHub answered ${response.status}`);
          }

          pluginSource = await response.text();
          break;
        } catch (error) {
          if (attempt >= 3) {
            throw error;
          }

          await new Promise((done) => setTimeout(done, attempt * 1500));
        }
      }
    }
  } catch (error) {
    console.error(`feature-sync could not read the plugin's feature list (${pluginFile || PLUGIN_URL}): ${error.message}`);
    process.exit(2);
  }

  let plugin;
  let theme;

  try {
    plugin = parseFeatures(pluginSource);
    theme = parseFeatures(readFileSync(themeFile, 'utf8'));
  } catch (error) {
    console.error(`feature-sync could not read a feature list: ${error.message}`);
    process.exit(2);
  }

  if (plugin.size === 0 || theme.size === 0) {
    console.error(`feature-sync read no features (plugin: ${plugin.size}, theme: ${theme.size}). The registry's layout may have changed; fix scripts/check-feature-sync.mjs.`);
    process.exit(2);
  }

  const allowed = existsSync(allowedFile) ? JSON.parse(readFileSync(allowedFile, 'utf8')) : {};
  const problems = compareFeatures(theme, plugin, allowed);

  if (problems.length > 0) {
    console.error(`feature-sync FAILED — the theme and the plugin do not have the same features (${problems.length}):`);
    problems.forEach((problem) => console.error(`  - ${problem}`));
    process.exit(1);
  }

  console.log(`feature-sync passed — the theme and the plugin have the same ${plugin.size} features (plus the deliberate differences written down).`);
}

if (process.argv[1] && resolve(fileURLToPath(import.meta.url)) === resolve(process.argv[1])) {
  await main();
}
