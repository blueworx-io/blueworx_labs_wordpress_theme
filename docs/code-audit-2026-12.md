# Code audit — December 2026

Version audited: 2.54.0. Fixes from this audit are in 2.60.0.

The audit looked for four things: bad or slow code, security risks, settings
and rules that contradict each other, and anything that is empty or does
nothing. It covered the whole theme (`includes/`, `assets/js/`, `parts/`, the
templates, the shared page lock, the build and test scripts, CI and the repo's
own rules). It did not cover `plugin-update-checker/` (vendored, as published
upstream), the copied design-system files in `.claude/skills/`, or other plugins.

## How it was done

- The code checker (PHP CodeSniffer, WordPress rules) was run for output
  escaping, nonces, input sanitising, SQL, redirects, discouraged functions and
  file calls. It reports nothing. The repo already passes it, so what matters
  is every place the code switches a rule off (about 400 of them). Each was
  listed with its written reason, and the ones that guard something (nonce
  skipped, redirect off-site, SQL built with the table name, a request saved
  without a nonce check in the same function) were read against the code around
  them. None was found to be wrong.
- Every `admin-post` and `ajax` handler (34) was checked for a permission check
  and a nonce. The four a script flagged do both inside a helper function.
- Every REST route that lets anybody in without signing in was read: three
  (the Klaviyo product feed, the Klaviyo form catcher and the SureCart webhook),
  each protected by something else (a secret in the address, a rate limit and a
  connected-form check, a signed request).
- Searched for `eval`, `unserialize`, `extract`, shell calls, raw `curl`, raw
  `$_REQUEST`, `innerHTML`, `document.write`, `target="_blank"` without
  `noopener`, leftover debugging, and TODO notes. None of the risky ones are
  there. `innerHTML` is used in three scripts, always on text passed through an
  escape function or on markup the server built.
- Scripts found functions nobody calls, files nothing loads, assets nothing
  loads, options written and never read (or the reverse), hooks pointing at a
  function that does not exist, and features checked in code but missing from the
  feature list (or the reverse). Results below.
- The sign-in flows (single sign-on, the Claude connection, support access)
  and the Client Admin role were read in full for the checks that matter:
  token checks, replay, redirects, who may be linked to which account, and
  whether a Client Admin can make themselves more powerful.

## Fixed in 2.60.0

1. **SVG upload cleaner could be bypassed (security).** The cleaner removed
   `<script>` and `href="javascript:…"` by their full written name. Writing the
   same thing with a made-up namespace prefix — `<x:script xmlns:x="…svg">`, or
   `q:href` where `q` is the xlink namespace — walked straight past it and was
   stored. It only applies when SVG upload is switched on for a role, and the
   upload then runs in the visitor's browser when someone opens the file
   directly. It now judges every element and attribute by its real name, and it
   removes a style, or a presentation attribute such as `fill`, that loads
   another file however the CSS spells it (escapes such as `\75 rl(` and
   `image-set("…")` included). A gradient written `url( "#id" )`, with spaces
   or quotes, is kept. A style element with plain
   colours (what Illustrator, Figma and Inkscape write) is kept. The cleaner had
   no test at all; `tests/php/svg-sanitiser-test.php` now has 52 checks, and the
   prefix, import, escape and presentation-attribute ones fail on the old code.
2. **Limits counted the proxy, not the visitor.** Three limits used the raw
   server address: wrong support-access keys (lock-out), new Claude app
   registrations, and copies of Klaviyo form posts. Behind Cloudflare or a load
   balancer that address is the same for everyone, so one person could lock out
   the whole site's support access or use up everyone's allowance. They now use
   the visitor's own address when a proxy the site is sure of vouches for it
   (Cloudflare, or one the site names), and the server address otherwise. A proxy
   on the same machine is not believed unless the site names it, because one
   that passes a visitor's own header through unchanged would let them pick a
   fresh address each time. "The same machine" is judged by the same networks
   and the same check as the proxy rules, so every spelling of a loopback
   address (`0:0:0:0:0:0:0:1`, `::ffff:7f00:1`) counts. New helper: `blueworx_throttle_address()`.
3. **More than fifty PHP checks never ran on a pull request.** CI ran a hand-kept
   list of 36 in `tests/php-checks.spec.js`; `npm run test:php` ran a different
   list of 81; 89 files exist. Both now read the folder. All 89 pass.
4. **The code checker said the lowest WordPress version is 5.0**, the theme says
   6.3. Now 6.3 in `phpcs.xml.dist`. Nothing new was reported by it.

## Left for a decision (not changed)

Ordered by how much they matter. None is an emergency.

**Medium**

- **Single sign-on trusts the identity provider's own description too much.**
  `includes/sso/discovery.php` does not check that the description names the
  same issuer the site was set up with, does not require `https` for the
  addresses in it, and fetches them with `wp_remote_get`, not the "safe"
  version that refuses the server's own network. The ID token itself is checked
  properly (RS256 only, issuer, audience, expiry, nonce), so a login cannot be
  forged this way. The remaining risk is a server-side request to an address the
  identity provider names, and only BlueWorx staff can set the provider. Fixing
  it needs a decision: the test site's fake provider is on `127.0.0.1`, which
  the safe version refuses.
- **Support-access and SSO logs.** The SSO log reads the first address in
  `X-Forwarded-For` straight from the request (`includes/sso/log.php`), which a
  visitor can write. It is shown for debugging only and nothing is allowed or
  refused on it, so it is low risk, but it can be made to lie. It could use
  `blueworx_throttle_address()` like the support log now does.
- **Translations do nothing.** `style.css` says `Domain Path: /languages`, there
  is no `languages` folder, and nothing calls `load_theme_textdomain()`. More
  than 2,000 strings are wrapped for translation, and none can ever be
  translated. Either add the loader and a folder, or drop the wrapping and the
  header. (The `Update URI` header means WordPress.org will not supply
  translations either.)

**Low**

- **Server-wide security headers.** The theme sends `nosniff` and a frame ban
  only on the Claude consent page. It sends no `Strict-Transport-Security`,
  `Referrer-Policy` or `X-Content-Type-Options` for the rest of the site. These
  are normally set by the host (Cloudways) or Cloudflare; confirm they are.
- **SVG files are served by WordPress as normal images.** With the cleaner now
  fixed that is acceptable, but a host rule that gives `.svg` under
  `uploads/` a `Content-Security-Policy: script-src 'none'` header would make
  the next bypass harmless.
- **Rate-limit counters read then write** (`get_transient` then `set_transient`),
  so two requests at the same instant can be counted as one. For these limits
  that only lets a few extra through; an atomic counter would need a cache that
  supports it.
- **Design screen** saves the site logo as any number
  (`set_theme_mod( 'custom_logo', absint( … ) )`) without checking it is an
  attachment. Staff-only.
- **`composer.json`** still describes the old plugin (`type: wordpress-plugin`,
  name `blueworx/blueworx-labs-wordpress`). Changing it changes the lock file
  hash, so it was left. `package-lock.json` says version 2.0.2; nothing reads it.

## Dead or empty code (found, not removed)

Removing code that another BlueWorx plugin might call by name is a call for
Luke, so these are listed, not deleted.

Never called, anywhere (6):

- `blueworx_get_admin_menu_group_for_slug()` — `includes/admin-menu-groups.php`
- `blueworx_feature_page_hooks()` — `includes/feature-pages.php`
- `blueworx_klaviyo_forget_all()` — `includes/klaviyo/settings.php`. Its comment
  promises to "forget everything the connection stored", but nothing runs it, so
  there is no way to wipe the Klaviyo key, queue and log in one go.
- `blueworx_lock_all_running_now()` — `includes/lock-all-pages.php`
- `blueworx_footer_layouts()` and `blueworx_block_shortcode()` —
  `includes/shared-footer.php`

Called only by their own test (10): `blueworx_cache_reset_request_state`,
`blueworx_design_token`, `blueworx_key_source`, `blueworx_klaviyo_identify`,
`blueworx_klaviyo_track`, `blueworx_klaviyo_subscribe`,
`blueworx_mcp_changelog_ability_result_failed`, `blueworx_sso_binder_matches`,
`blueworx_sso_get_log`, `blueworx_store_set_action_check`. Fine as a public
surface for other code; not used by the theme.

Other:

- `assets/img/chevron-down.svg` is not used by anything (the icon comes from the
  icon set in `assets/blueworx-admin-icons.js`).
- Two empty JavaScript functions, both on purpose (a placeholder callback in
  `klaviyo-forms.js`, a swallowed error in `translate-widget.js`).
- `includes/sections/markup/*.php` look unused to a text search; they are
  loaded by a computed name in `includes/sections.php`. Not dead.
- Three options are written and never read by the theme: `blueworx_psi_sent` and
  `blueworx_psi_digest_last` (kept only so the screen can show last result and
  tests can read them) and `surecookie_onboarding_completed` (SureCookie's own
  flag, set so its welcome screen stays away). Not a fault.
- No `uninstall` step exists, by design (`includes/theme-lifecycle.php` says why).
- No empty files, no empty hook callbacks, no `TODO` or `FIXME`, no hook that
  names a function that does not exist, and every feature key used in code is in
  the feature list.

## Contradictions between settings, code and rules

- **Two lists of PHP checks** (fixed, above).
- **Code checker minimum version 5.0 vs theme 6.3** (fixed, above).
- **`CLAUDE.md` in this repo is the general company file.** It tells a session to
  zip "the plugin folder" and put the zip beside it, and to run `npm install` /
  `npm run build` and delete `node_modules` at the end. This repo is a theme that
  updates itself from a release tag, and runner mode says not to do those. It
  also says "never push" in the card rules while `.claude/settings.json` allows
  `git push`, `git tag`, `git merge` and `git rebase` for every session. Both
  are policy, not code, so they were left, but the repo's own `CLAUDE.md`
  should say what applies to a theme.
- **Rules about page builders.** `CLAUDE.md` says no page builders; the theme
  has compatibility code for Elementor (cache clearing, form capture). That is
  support for sites that already have it, not building with it, and the
  approved-plugins check still decides what may be installed.
- **"Administrator" in a comment, `manage_options` in the code.** The 2.51.0 notes say the theme's
  own screens ask for "BlueWorx staff" and not "can manage options". The Claude
  connection check (`blueworx_mcp_user_may_connect`) still asks for
  `manage_options`, and its comment says "administrator". It is deliberate (a
  Client Admin may connect Claude and works with their own rights), but the
  comment is out of date.

## Checked and found sound

Single sign-on (token signing, issuer, audience, expiry, nonce, one-time state,
binding cookie, verified email and allowed domains before linking an account),
the Claude OAuth flow (PKCE S256 only, exact redirect addresses, hashed tokens,
refresh rotation, a revoked or demoted user loses access at once), support access
(a 256-bit key kept only as a hash, compared in constant time, a window that
closes, a rate limit), the Client Admin role (cannot grant or touch a role with
administrator powers, the settings screens and the REST settings route are both
limited, the site and admin address and the default role are protected), the
user export (written as plain text cells, so a name beginning with `=` cannot
run as a formula), the cookie flags (`httponly`, `samesite`, `secure`), the
webhook signature and replay window on the SureCart hook, the Klaviyo form
endpoint (only a form an admin connected, input trimmed and capped), redirects
(`wp_safe_redirect` everywhere except the few that are off-site by design and
validated first), and the speed-check collector, the one outbound request to an
address a person can type, which uses the safe version with no redirects.
