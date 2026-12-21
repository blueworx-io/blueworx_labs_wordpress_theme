/**
 * Runs the PHP check scripts as part of the normal suite.
 *
 * The scripts in tests/php cover the parts that must be right before anything
 * else matters — token forgery, replay, who gets linked to which account, what
 * an upload may carry. They need no WordPress and no browser, but the shared CI
 * workflow has no step to call them, so without this they would never run on a
 * pull request and would quietly rot. Every file named *-test.php in that
 * folder runs; adding one needs no change here.
 *
 * They are skipped rather than failed where PHP is absent, so a machine without
 * it can still run the browser suite.
 */

import { execFileSync } from 'node:child_process';
import { readdirSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { test, expect } from './helpers.js';

// Beside this spec, not wherever Playwright was started from: a run from another
// folder with --config would otherwise look for the checks in the wrong place.
const PHP_DIR = fileURLToPath(new URL('./php/', import.meta.url));
const ROOT = fileURLToPath(new URL('../', import.meta.url));

// Every check in tests/php, found rather than listed. A hand-kept list here once left
// more than fifty of them out, so they only ran for whoever remembered to run them.
const SCRIPTS = readdirSync(PHP_DIR)
  .filter((name) => name.endsWith('-test.php'))
  .sort();

let phpAvailable = true;

try {
  execFileSync('php', ['-v'], { stdio: 'ignore' });
} catch {
  phpAvailable = false;
}

test.describe('PHP checks', () => {
  test.skip(!phpAvailable, 'PHP is not on this machine.');

  for (const script of SCRIPTS) {
    test(script, () => {
      let output = '';
      let failed = false;

      try {
        output = execFileSync('php', [join(PHP_DIR, script)], { encoding: 'utf8', cwd: ROOT });
      } catch (error) {
        failed = true;
        output = `${error.stdout || ''}${error.stderr || ''}`;
      }

      // The output names every check, so a failure reads as the failing rule
      // rather than as a bare exit code.
      expect(output, output).toContain('All checks passed.');
      expect(failed, output).toBe(false);
    });
  }
});
