// Runs every PHP check in tests/php, one after another, and says which failed.
//
// `npm run test:php` used to be a hand-written chain of `php tests/php/x-test.php &&`
// that fell behind the folder, and the Playwright spec kept a second list that
// fell behind differently. Both now read the folder, so a new check is run
// everywhere the moment its file exists.
import { execFileSync } from 'node:child_process';
import { readdirSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

// Found from this script, so it works whichever folder it is started from.
const PHP_DIR = fileURLToPath(new URL('../tests/php/', import.meta.url));
const ROOT = fileURLToPath(new URL('../', import.meta.url));

const checks = readdirSync(PHP_DIR)
  .filter((name) => name.endsWith('-test.php'))
  .sort();
const failed = [];

for (const check of checks) {
  try {
    const output = execFileSync('php', [join(PHP_DIR, check)], { encoding: 'utf8', cwd: ROOT });

    if (!output.includes('All checks passed.')) {
      failed.push(check);
      console.log(`FAIL ${check}\n${output}`);
    }
  } catch (error) {
    failed.push(check);
    console.log(`FAIL ${check}\n${error.stdout || ''}${error.stderr || ''}`);
  }
}

console.log(`${checks.length - failed.length} of ${checks.length} PHP checks passed.`);
process.exit(failed.length ? 1 : 0);
