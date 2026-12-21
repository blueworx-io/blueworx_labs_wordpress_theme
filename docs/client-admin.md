# Client Admin

The role a client gets. BlueWorx staff keep the normal Administrator role.
Code: `includes/client-admin.php` (the hooks) and `includes/client-admin-core.php`
(the plain rules). Tests: `tests/php/client-admin-test.php` and
`tests/client-admin.spec.js`.

## Who is who

- **Client Admin** holds the `blueworx_client_admin` role and not Administrator.
  Someone who holds both is treated as an Administrator.
- **Staff** is the capability `blueworx_manage_site`, worked out each time and
  never stored: anyone with `manage_options`, except a Client Admin.

The role holds `manage_options`, because WordPress's Settings screens and most
plugins ask for it. So a theme screen that a client must not use asks for
`blueworx_staff_capability()` instead. A screen a client may use (Tracking
codes, Translation, Email logs, Google speed check, Connect Claude) still asks
for `manage_options`. A new theme screen is staff-only unless it is deliberately
one of those.

## What a Client Admin can and cannot do

| Can | How |
|---|---|
| Pages, posts, media | The usual post capabilities. The page lock still holds, because it asks for staff (`blueworx_page_lock_capability`). |
| Users, non-admin roles only | `editable_roles` and `map_meta_cap` hide and refuse Administrator, Client Admin, BlueWorx's support and external-viewer roles (named, because their rights are only added while a page loads), any role with an administrator's capability or unfiltered HTML (so Editor too), and users who hold them. |
| Menus | `edit_theme_options`. |
| Title, tagline, Reading, Discussion | `manage_options`. Only those three settings groups are saved (`allowed_options`), and `/wp/v2/settings` takes only the same settings (`blueworx_client_admin_rest_settings()`, not the admin email, which is kept as it was on the General screen too because its confirmation link is a staff-only screen). The site address and a new-user role they may not give are kept out. |
| SureRank, SureCart, SureForms, Spectra popups | Capabilities of those plugins' names are copied from Administrator onto the role when the site loads. |
| Tracking codes, Translation, Email logs, Google speed check | Screens asking `manage_options`. |
| Connect Claude | Own connections only. The switch and "Disconnect all" are staff's. |

| Cannot | How |
|---|---|
| Plugins and themes: install, switch on, update, delete, edit files | Capabilities never given and forced off (`blueworx_client_admin_denied_caps`), and the screens closed. |
| Code view, Custom HTML block, unfiltered HTML | `codeEditingEnabled` off, `core/html` removed, `unfiltered_html` off. On pages and posts the block is left in the allowed list (so one already there can be cut and pasted back) but hidden from the inserter, and Custom HTML already there shows read-only (`includes/editor-clients.php`, which asks for staff, not `manage_options`). |
| Spectra global settings, Design System and other theme settings | Staff-only screens. Spectra's settings screen is closed; its settings are not guarded further. |
| Support access, Plugin check | Staff-only screens. |
| Tools, permalinks, Writing, Media and Privacy settings | Screens closed (`blueworx_client_admin_denied_screens`). |

## Claude Connect

Claude works as the person who connected it (`wp_set_current_user`), so
everything above applies to it with no extra code. The one addition: deletes
(`trash_content`, a `DELETE` through `site_request` or `forge_request`, and any delete ability) are
refused unless the user is staff. Every change is in the Claude changelog as before.

## Switching a user

Existing users are never changed automatically.

- Users list: "Make Client Admin" / "Make Administrator" under the name, for staff.
- WP-CLI: `wp blueworx-client-admin set <user> <administrator|client-admin>`.
