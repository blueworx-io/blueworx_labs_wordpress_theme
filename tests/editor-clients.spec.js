/**
 * Administrators keep the code editor and the Custom HTML block. Client logins
 * lose both (that side is covered by tests/php/editor-clients-test.php).
 */
/* global wp */
import { test, expect, isPlaceholder, ADMIN_USER, ADMIN_PASS, login } from './helpers.js';

test.describe('Code view and Custom HTML for administrators', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );

  for (const type of ['page', 'post']) {
    test(`an administrator keeps both on a ${type}`, async ({ page }) => {
      await login(page);
      await page.goto(`/wp-admin/post-new.php?post_type=${type}`);
      await page.waitForFunction(() => window.wp && wp.data && wp.data.select('core/block-editor'));

      const result = await page.evaluate(() => ({
        code: wp.data.select('core/block-editor').getSettings().codeEditingEnabled,
        html: wp.data.select('core/blocks').getBlockType('core/html') !== undefined
          && wp.data.select('core/block-editor').canInsertBlockType('core/html'),
      }));

      expect(result.code).not.toBe(false);
      expect(result.html).toBe(true);
    });
  }
});
