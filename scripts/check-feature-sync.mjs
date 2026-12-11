#!/usr/bin/env node
/**
 * Fails when the Labs plugin has a feature this theme is missing.
 *
 * The theme and the plugin are the same code under the same names. Work goes one
 * way: everything in the plugin must also be in the theme, but the theme may have
 * features of its own that never go back to the plugin. blueworx.io runs the theme
 * and a speed feature went into the plugin only; this check is what stops that
 * happening twice.
 *
 * "Feature list" is the registry in includes/features.php: every key in
 * blueworx_get_feature_definitions(), and whether the key is on or off by
 * default. The plugin's copy is read from its main branch on GitHub.
 *
 * A feature in both must also be on or off by default in both. Deliberate
 * differences (a plugin feature the theme leaves out, a different default) are
 * written down, with the reason, in feature-sync-allowed.json. An entry that is
 * no longer a difference fails too, so the list cannot go stale. Features only in
 * the theme need no entry.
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
 * Splits PHP source into the pieces the registry is read from.
 *
 * Strings are kept whole and comments are dropped, the way PHP reads them, so a
 * comment mark inside a string (a description that mentions /docs/*) is just
 * text, and a comment of any length, anywhere, hides nothing.
 *
 * @param {string} php PHP source.
 * @returns {Array<{type: string, value: string, raw?: string, plain?: boolean}>} Strings, the marks ( ) [ ] { } , => and everything else as words.
 */
function tokenize(php) {
  const tokens = [];
  const stop = /[\s()[\]{},'"#]/;
  let i = 0;

  while (i < php.length) {
    const c = php[i];

    if (/\s/.test(c)) {
      i += 1;
    } else if (php.startsWith('/*', i)) {
      const close = php.indexOf('*/', i + 2);

      if (close < 0) {
        throw new Error('a block comment in features.php is never closed');
      }

      i = close + 2;
    } else if (php.startsWith('//', i) || c === '#') {
      const close = php.indexOf('\n', i);

      i = close < 0 ? php.length : close + 1;
    } else if (c === "'" || c === '"') {
      let j = i + 1;
      let value = '';
      // A double-quoted string with a $ in it is filled in when PHP runs.
      let plain = true;

      while (j < php.length && php[j] !== c) {
        if (php[j] === '\\' && j + 1 < php.length) {
          const next = php[j + 1];
          const kept = c === "'" ? next === "'" || next === '\\' : next === '"' || next === '\\' || next === '$';

          value += kept ? next : `\\${next}`;
          j += 2;
        } else {
          plain = plain && !(c === '"' && php[j] === '$');
          value += php[j];
          j += 1;
        }
      }

      if (j >= php.length) {
        throw new Error('a string in features.php is never closed');
      }

      tokens.push({ type: 'string', value, plain, raw: php.slice(i, j + 1) });
      i = j + 1;
    } else if (php.startsWith('=>', i)) {
      tokens.push({ type: 'mark', value: '=>' });
      i += 2;
    } else if ('()[]{},'.includes(c)) {
      tokens.push({ type: 'mark', value: c });
      i += 1;
    } else {
      if (php.startsWith('<<<', i)) {
        throw new Error('features.php has a heredoc, which this check cannot read');
      }

      let j = i + 1;

      while (j < php.length && !stop.test(php[j]) && !php.startsWith('=>', j) && !php.startsWith('/*', j) && !php.startsWith('//', j)) {
        j += 1;
      }

      tokens.push({ type: 'word', value: php.slice(i, j) });
      i = j;
    }
  }

  return tokens;
}

const CLOSER = { '(': ')', '[': ']', '{': '}' };

/**
 * Finds where a bracket's partner is.
 *
 * @param {Array} tokens Tokens.
 * @param {number} at Index of an opening ( [ or {.
 * @returns {number} Index of the matching closer.
 */
function closing(tokens, at) {
  let depth = 0;

  for (let i = at; i < tokens.length; i += 1) {
    if (tokens[i].type === 'mark' && CLOSER[tokens[i].value]) {
      depth += 1;
    } else if (tokens[i].type === 'mark' && Object.values(CLOSER).includes(tokens[i].value)) {
      depth -= 1;

      if (depth === 0) {
        return i;
      }
    }
  }

  throw new Error('a bracket in features.php is never closed');
}

/**
 * Where an array starts at a token: array( or [.
 *
 * @param {Array} tokens Tokens.
 * @param {number} at Index.
 * @returns {number} Index of its opening bracket, or -1 when no array starts there.
 */
function arrayOpener(tokens, at) {
  const token = tokens[at];

  if (token && token.type === 'word' && token.value.toLowerCase() === 'array' && tokens[at + 1] && tokens[at + 1].value === '(') {
    return at + 1;
  }

  return token && token.type === 'mark' && token.value === '[' ? at : -1;
}

/**
 * Splits an array's contents into its entries, at the commas of its own level.
 *
 * @param {Array} tokens Tokens.
 * @param {number} open Index of the array's opening bracket.
 * @returns {Array<Array>} Each entry's tokens; an empty trailing entry is left out.
 */
function entries(tokens, open) {
  const end = closing(tokens, open);
  const list = [];
  let current = [];

  for (let i = open + 1; i < end; i += 1) {
    const token = tokens[i];

    if (token.type === 'mark' && CLOSER[token.value]) {
      const close = closing(tokens, i);

      current.push(...tokens.slice(i, close + 1));
      i = close;
    } else if (token.type === 'mark' && token.value === ',') {
      list.push(current);
      current = [];
    } else {
      current.push(token);
    }
  }

  if (current.length > 0) {
    list.push(current);
  }

  return list;
}

/**
 * Text of some tokens, for a message or for reading a default.
 *
 * @param {Array} tokens Tokens.
 * @returns {string} Their PHP text, one space apart.
 */
function text(tokens) {
  return tokens.map((token) => token.raw || token.value).join(' ');
}

/**
 * Reads the feature registry out of a features.php file.
 *
 * Reads the array blueworx_get_feature_definitions() returns the way PHP would:
 * every entry of it is a feature, whatever its layout, quotes or comments. An
 * entry that is not a plain 'name' => array( ... ) stops the check, naming it,
 * rather than being skipped: a skipped feature is a difference the check cannot see.
 *
 * @param {string} source PHP source of includes/features.php.
 * @returns {Map<string, {label: string, def: string}>} Feature key to its label and default ('1' or '0').
 */
export function parseFeatures(source) {
  const tokens = tokenize(source);
  const features = new Map();
  const named = tokens.findIndex(
    (token, i) => token.type === 'word' && token.value === 'function' && tokens[i + 1] && tokens[i + 1].value === 'blueworx_get_feature_definitions'
  );

  if (named < 0) {
    return features;
  }

  const body = tokens.findIndex((token, i) => i > named && token.value === '{');
  const bodyEnd = body < 0 ? -1 : closing(tokens, body);
  let open = -1;

  for (let i = body + 1; body >= 0 && i < bodyEnd && open < 0; i += 1) {
    open = arrayOpener(tokens, i);
  }

  if (open < 0) {
    return features;
  }

  for (const entry of entries(tokens, open)) {
    const [key, arrow] = entry;
    const valueOpen = arrayOpener(entry, 2);
    const readable = key && key.type === 'string' && key.plain && /^[a-z0-9_]+$/.test(key.value) && arrow && arrow.value === '=>' && valueOpen >= 0 && closing(entry, valueOpen) === entry.length - 1;

    if (!readable) {
      throw new Error(`the feature list has an entry this check cannot read: ${text(entry.slice(0, 4))}. Write each one as '<key>' => array( ... ), as the others are, or fix scripts/check-feature-sync.mjs.`);
    }

    let label = key.value;
    let def = '1';

    for (const field of entries(entry, valueOpen)) {
      if (field[0] && field[0].type === 'string' && field[1] && field[1].value === '=>') {
        const value = field.slice(2);

        if (field[0].value === 'default') {
          def = defaultAsWordPressReadsIt(key.value, text(value));
        } else if (field[0].value === 'label') {
          const string = value.find((token) => token.type === 'string');

          label = string ? string.value : label;
        }
      }
    }

    if (features.has(key.value)) {
      throw new Error(`the feature list has ${key.value} twice.`);
    }

    features.set(key.value, { label, def });
  }

  return features;
}

/**
 * Compares the two lists against the written list of deliberate differences.
 *
 * One way only: a feature the theme has and the plugin does not is fine.
 *
 * @param {Map} theme   The theme's features.
 * @param {Map} plugin  The plugin's features.
 * @param {object} allowed Deliberate differences: plugin_only, different_default, each key to a reason.
 * @returns {string[]} One plain sentence per problem; empty when the two are in sync.
 */
export function compareFeatures(theme, plugin, allowed = {}) {
  const problems = [];
  const pluginOnly = allowed.plugin_only || {};
  const differentDefault = allowed.different_default || {};
  const name = (map, key) => `${key} ("${map.get(key).label}")`;

  const actual = { plugin_only: new Set(), different_default: new Set() };

  for (const key of plugin.keys()) {
    if (!theme.has(key)) {
      actual.plugin_only.add(key);
    } else if (theme.get(key).def !== plugin.get(key).def) {
      actual.different_default.add(key);
    }
  }

  for (const key of actual.plugin_only) {
    if (!pluginOnly[key]) {
      problems.push(`In the plugin but missing from the theme: ${name(plugin, key)}. Copy it across, or list it under "plugin_only" in feature-sync-allowed.json with the reason.`);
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
  const lists = { plugin_only: pluginOnly, different_default: differentDefault };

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
    console.error(`feature-sync FAILED — the theme is behind the plugin (${problems.length}):`);
    problems.forEach((problem) => console.error(`  - ${problem}`));
    process.exit(1);
  }

  console.log(`feature-sync passed — the theme has all ${plugin.size} of the plugin's features (plus the deliberate differences written down).`);
}

if (process.argv[1] && resolve(fileURLToPath(import.meta.url)) === resolve(process.argv[1])) {
  await main();
}
