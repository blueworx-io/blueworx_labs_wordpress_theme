# Automatic SEO for every page with SureRank — Plan

> **Plan only.** This document is the whole deliverable of Forge card `wrk_06629c5b9832287380e5e74a6b` (Enhance Theme Polish, item 17; issue #145). No product code is written by this card. The steps in "Cards to build" are separate cards, each sized for one runner.

**Goal:** Every page on every BlueWorx site gets good SEO — a title, a description, a share image, structured data (schema) and a place in the sitemap — set automatically, using SureRank, without a person filling in a box on each page.

**Reference:** <https://wpspectra.com/seo-and-performance/> (Spectra's own page on SEO and speed). Its page text could not be read when this plan was written, so it was not used as a source. What SureRank does is taken from SureRank's own listing on wordpress.org (checked 14 Dec 2026).

## Rules this plan keeps (Luke, 13 Dec)

- **MCP Adapter is not approved, so SureRank's own AI tools stay off.** SureRank's AI features (AI-written titles, descriptions, schema suggestions, bulk generation) send page content to SureRank's own AI service. That is an outside service we have not approved, so nothing here uses it and the theme makes sure it is off.
- **Anything Claude does for SEO goes through our own Claude connection** (`includes/mcp/`), as the connected administrator, with the page lock, permissions and the Claude changelog applying as they do for every other change.
- **Foundation's SEO rule for SureRank** (`CLAUDE.md.template`): one main heading per page carried by the top section; headings in order; alt text beside every image; real links; sections drawn on the server; and **every page gets its own SEO title and description written in SureRank, because SureRank cannot write a description from section content by itself.**
- **No new plugins, no outside services.** SureRank is already in Foundation's `approved-plugins.json` ("the standard for every page"). Nothing else is added.

## What is already in the theme

| Piece | Where | What it does today |
|---|---|---|
| Basic SEO fallback | `includes/seo.php`, feature `seo` (off by default) | Writes description, share card and canonical tags for a site with no SEO plugin. Steps back completely when SureRank (or another SEO plugin) is running, so nothing is written twice. |
| SureRank AI search switch | `includes/surerank-ai-search.php`, feature `surerank_ai_search` | Saves SureRank's `enable_geo_features` once, through SureRank's own saver (`\SureRank\Inc\API\Admin::save_admin_settings`), only on SureRank 1.11 or newer. A site owner who switches it off keeps it off. **This is the pattern to copy for site defaults.** |
| Broken-link check pause | `includes/speed-defaults.php`, feature `surerank_link_checks` | Stops SureRank's link checks making outside requests while editing. |
| Plugin abilities on | `includes/plugin-mcp.php`, feature `plugin_mcp` | Forces `surerank_abilities_api_enabled` on and fences every `surerank/…` ability to administrators. The plugin's own MCP server is not switched on. |
| Claude connection | `includes/mcp/server.php`, `sections.php`, `site.php` | `create_content`, `update_content`, `insert_section`, `site_request`. `create_content`/`update_content` take title, content, excerpt, status, slug and so on — **no SEO fields**. |
| Page excerpts on pages | `includes/page-excerpts.php`, feature `page_excerpts` | Gives pages an excerpt box. |
| Page lock | `blueworx-page-lock/` (the shared page lock) | Stops a client changing a page's block structure. SEO fields are not block structure. |
| Tests | `tests/seo.spec.js`, `tests/php/seo-test.php`, `tests/surerank-ai-search.spec.js`, `tests/fixtures/surerank-stand-in.php` | The test site has **no SureRank**; the tests use a stand-in dropped in as a must-use plugin. |

## 1. What SureRank does on its own

From SureRank's wordpress.org listing. Free unless marked Pro. "Needs checking" means a card below confirms it on a real install before we rely on it.

| Area | By itself, with no setup | Needs a setting or a person |
|---|---|---|
| Titles and descriptions | Reads a title/description template per post type, plus the home and archive settings. | **Nothing writes a description from a page's content.** Without a template that fits, or a value typed on the page, a page has no useful description. |
| Social (Open Graph, X card) | Writes the tags from the page's title, description and image, with site-wide fallbacks. | A fallback image has to be chosen. Automatic share-image generation is **Pro**. |
| Schema (JSON-LD) | Writes it, including breadcrumbs; supports Organization, Person, Article, Product, Event. | Site type and organisation details (name, logo) must be set once. |
| Sitemap | Builds the XML sitemap automatically, with images and the home page. | Check that post types and archives we do not want are left out. |
| Robots / canonical | Canonical URLs; noindex, nofollow and noarchive per page and per archive. | Which archives to leave out of search is a site setting. |
| Other automatic | Image alt text generation; attachment pages redirect to their parent; RSS cleanup; page and site SEO checks; Search Console link. | Needs checking: whether alt-text generation uses an outside service. |
| AI features | — | **Off for us.** AI titles, descriptions, schema suggestions and bulk generation all call SureRank's AI service. The theme will keep them off (Card 3). |
| AI Ready (llms.txt, Markdown copies, Content Signals) | Switched on once by the theme today (`surerank_ai_search`). | Most of it needs SureRank Pro; the free plugin only holds the switch. Unchanged by this plan. |
| Pro only | Redirection manager, links manager, automatic share images, content analyser. | Not planned. See "Luke to decide". |

## 2. What the theme should set by default

There are two kinds of setting, handled differently.

- **Defaults (items 1–6).** Applied **once** (a stored "done" mark), through SureRank's own saver, never forced with a filter on every request — exactly as `surerank-ai-search.php` does. A site owner who changes a value in SureRank keeps their change. **They are applied automatically only on a new site.** An existing site's search settings are never changed by opening the dashboard: it shows a notice with an "Apply SEO defaults" button (administrators only, nonce-protected), and nothing is written until that is pressed. A "new site" is one where the theme is first activated after this ships and the site has no published page other than WordPress's sample page; Card 1 settles how to tell (a stored marker set at activation). Everything else is an existing site.
- **Guards (item 7).** The AI and MCP switches are not defaults an owner may change: they are enforced on every request, so they stay off whatever is saved in SureRank.

The exact setting names come from Card 1; the list below is the intent.

1. **Title template per post type.** Pages, posts and shop pages: `%title% | %site_name%`-style (SureRank's own variables), with the site's separator. Home page: site name plus tagline.
2. **Description template — a safe fallback, not a summary.** Because SureRank cannot summarise section content, the template for pages is the page's excerpt where it has one, then the site default description. See "Luke to decide" for whether the theme also fills this from the page's first text.
3. **Share image fallback, set in SureRank.** The theme's own SEO screen hides its image picker while SureRank runs, so a new site has no way to set a theme image. Setup therefore writes a fallback **into SureRank's own social settings**, taking the first of: an image already saved in the theme's `blueworx_seo_image` (existing sites), the site logo, the site icon. If none of those exists, nothing is written and the site is **flagged**: a notice on the dashboard and in the launch check (Card 8) says "No share image is set — pages will share with a blank card" and links to SureRank's social settings, where the owner picks one. A site is never left blank without being told.
4. **Site schema.** Organization (or Person) with the site name and logo, taken from what the theme already knows (site title, logo, social links, legal pages). The site type is a choice for Luke.
5. **Sitemap on, and tidy.** Pages, posts and public shop products in. Leave out: thin archives (author, date), SureCart system pages (checkout, cart, account, order), the 404 and search results.
6. **Search visibility.** Never overridden here; the theme's SEO screen already warns when Settings > Reading discourages search engines. The new checks (Card 8) repeat that warning before launch.
7. **AI and MCP switches held off — a guard, not a default (Card 3).** SureRank's AI generation (titles, descriptions, schema suggestions, bulk generation, anything that sends page content to SureRank's AI service) and any switch that turns on its own MCP server stay off **on every request**: the theme reports them as off wherever SureRank reads them, and if SureRank offers no switch to hold, the theme blocks the calls instead (SureRank's AI routes through `rest_pre_dispatch` and its outside requests through `pre_http_request`, the way `speed-defaults.php` pauses the link check). An owner who ticks them in SureRank sees them stay off, with a plain note saying why. The abilities stay on through `plugin_mcp`, because that is our own connection and needs no MCP Adapter. Turning the guard off is a decision for Luke, not a site owner.
8. **Hand-over from the theme's basic SEO.** Unchanged: the theme writes nothing when SureRank runs, so tags are never doubled. Tests prove it (Card 8).

All of this is one new feature, `surerank_defaults`, under Enhancements > Content, **on by default** (Luke to confirm), with plain-words label and description, listed in `tests/helpers.js` `FEATURE_SECTIONS`. It is a theme-only feature, so it needs **no** entry in `feature-sync-allowed.json`: the feature-sync check only fails for a plugin feature missing from the theme or a different default, and an entry that is not a real difference fails the check (`docs/feature-sync.md`).

## 3. What our Claude connection needs

Today Claude can create and edit a page but cannot set its SEO, and SureRank's own page-SEO ability (`surerank/update-post-seo`, which takes a `post_id` and a `metaData` object) is destructive, its allowed keys are not documented, and it is reachable only through the generic `site_request` tool. The connection needs three things.

1. **`get_page_seo` and `set_page_seo` tools** (new file `includes/mcp/seo.php`, registered beside `sections.php`).
   - `set_page_seo`: `id`, `title`, `description`, optional `social_title`, `social_description`, `social_image` (a media id of an image already in the library), optional `noindex`. Only the fields given change.
   - Checks on the server, not just in the tool text: title 20–60 characters, description 70–155, plain text only (tags stripped), one sentence form, no empty values, the image must be an existing image. A value outside the range is refused with a plain message Claude can act on; it is never silently cut.
   - Writes through SureRank's own saver or its REST route as the connected user — **never** by editing its stored data directly — so SureRank's own cache and sitemap refresh run.
   - Checks `edit_post` for that page and the page lock (SEO is not block structure, so a locked page still accepts it). Refuses a page that is trashed or password protected.
   - Recorded in the Claude changelog (`includes/mcp/changelog.php`) as "SEO title/description set on <page>", with the old value kept so it can be undone.
   - `get_page_seo` returns the saved values and what SureRank will actually show (the final title and description after templates), so Claude can check its work.
2. **Build flow writes the SEO when it builds the page.**
   - `create_content` and `update_content` accept an optional `seo` object (same fields as above), so a page and its SEO are made in one call.
   - **When the SEO cannot be saved.** The SEO fields are checked (length, shape, image exists) **before** the page is saved, so a bad value refuses the whole call and creates nothing. Only if SureRank itself rejects the write after that does the call end part-way, and then it is a reported partial success, never a silent one and never an undo: the page stays, as a **draft**, and the answer says "Page <id> was saved as a draft. Its SEO was not saved: <reason>. Call set_page_seo with this id; do not create the page again." A page asked for as `publish` or `future` is saved as a draft first, has its SEO written, and only then is published, so a page never goes live without its SEO. If that last publish step fails, the page is again left as a draft with its id reported. Because the answer always carries the id, a retry updates the same page instead of making a duplicate. Tested in Card 6: a bad value (nothing created), a SureRank write that fails (draft kept, id and reason reported, no duplicate on retry), and a publish request (published only after the SEO is saved).
   - The tool descriptions of `create_content`, `insert_section` and `list_sections` say: *after the words are final, set the SEO title and description for this page; the description says what the page offers a visitor in one sentence; the title is not the heading repeated.* The guidance lives in the tool text because that is the only prompt Claude is certain to read through the connection.
   - A built page that has no SEO title or description is reported back in the tool's answer ("SEO still to set"), so Claude finishes it instead of forgetting.
3. **A way to find the gaps, and cover pages Claude did not build.** `list_content` gains `seo_missing: true` (published pages with no title or no description of their own), so a Claude session can sweep a whole site and fix every gap. This is how pages made in the WordPress editor by hand, imported, or already published before this plan are brought up to standard (Card 10). Until a sweep is run they show the safe fallbacks (section 2, item 2) and the "missing SEO" flag (Card 4). **No page is given an invented description automatically**: SureRank's AI is off and Foundation's rule is that every page's own description is written, so for pages Claude did not build, coverage is "fallback and flagged until a sweep writes it". Luke is asked to confirm this reduced automatic coverage (decision 9).

Not needed and not built: SureRank's MCP server, the MCP Adapter, any AI call to SureRank's service. Claude writes the words itself, in the session where Luke or a client asked for the work.

## 4. How it is tested

SureRank is not on the test site, so each card says which of these it uses.

- **Plain-PHP tests** (`tests/php/*.php`, added to `test:php`): the pure parts — length/shape checks for title and description, the "done once" mark, what "missing" means, the changelog line. Written first, shown failing, then the code.
- **A fuller SureRank stand-in** (`tests/fixtures/surerank-stand-in.php` grows): it stores per-page SEO and the settings, under SureRank's real class names, so tools and defaults can be proven end to end without SureRank installed. The names it uses come from Card 1, from the real plugin.
- **A real-SureRank run** (Card 1, and again in Card 8): SureRank is downloaded from wordpress.org into the test site only, and the real output is checked on the front end — `<title>`, meta description, Open Graph and X tags, JSON-LD, `/sitemap_index.xml`. This catches a stand-in that has drifted from the real plugin. If the harness cannot fetch it, that is stated under NOT TESTED, never skipped silently.
- **Playwright** (`--workers=1`, the card's own port): the defaults apply once and are not re-applied after a site owner changes them; `set_page_seo` through the connection writes the values, refuses out-of-range ones, refuses a page the user cannot edit, works on a locked page, and shows up in the Claude changelog; a page built through `create_content` with `seo` shows its title and description in the page source; the theme's basic SEO prints **nothing** when SureRank runs (one `<title>`, one description, one canonical).
- **Page checks** (Card 7): a built page, rendered, has one `h1`, headings in order, alt text on every image, no empty links, and SureRank's own page check shows none of those failing.
- **Not testable here:** Search Console, Google's own view of the sitemap, and SureRank Pro features. Said under NOT TESTED on each card.

## 5. Cards to build

Hours are runner time for one card (build, test, fix), not elapsed time. Order matters: 1 first, 2 and 3 next, then 4 to 6, then 7, 8 and 10 (10 needs 5 and 6 merged), and 9 last. Each card bumps the version once and adds its changelog entry.

| # | Card | What it delivers | Hours |
|---|---|---|---|
| 1 | **SureRank facts, on a real install** | Install real SureRank in the test site only; write `docs/surerank.md`: the real setting names for title/description templates, social fallback, schema, sitemap, the AI switches and `enable_mcp`; the real per-page storage and how to write it safely; whether the abilities appear with only our `surerank_abilities_api_enabled` filter; whether image alt-text generation calls an outside service. Grow the stand-in to match. No product code. | 3 |
| 2 | **Site defaults** | New `includes/surerank-defaults.php`, feature `surerank_defaults`: on a **new site** only, apply once through SureRank's saver — templates, share fallback written into SureRank's social settings (or flagged when no image exists), organisation schema, sitemap tidy (section 2, items 1–5). On an **existing site** the dashboard visit writes nothing and shows the "Apply SEO defaults" notice and button (administrator, nonce). Tests: a new site is set up once and never again after the owner changes a value; an existing site's settings are untouched by a dashboard visit and change only after the button; a non-administrator and a missing nonce are refused; no image anywhere flags the site. PHP test + Playwright. | 6 |
| 3 | **Keep SureRank's AI and MCP off (a guard)** | Enforce on every request that SureRank's AI generation and its own MCP-server switch are off, separately from the once-only defaults, and block their routes and outside requests if SureRank has no switch to hold. A plain note says why. Tests: with the switch saved on in SureRank (the owner ticking it, or an import) the theme still reports it off; an AI route call is refused and makes no outside request; an update that re-enables it is undone on the next request; Claude's abilities still work. | 3 |
| 4 | **Safe description fallback and the "missing SEO" list** | The description fallback chain (page's own, excerpt, site default); a "SEO" column on the Pages list showing pages with no title or description of their own; a dashboard line "N pages have no SEO description" and "No share image is set" when that is so. Admin markup from the `blueworx-admin-design` skill. | 4 |
| 5 | **Claude tools: `get_page_seo`, `set_page_seo`** | New `includes/mcp/seo.php`: the tools, the server-side length and shape checks, page-lock and capability checks, Claude changelog line with undo value, `list_content` `seo_missing` filter. PHP + Playwright. | 5 |
| 6 | **Page build writes the SEO** | `seo` field on `create_content`/`update_content`, with the validate-first and partial-success rules and the draft-then-publish order (section 3, item 2), "SEO still to set" in the answer, and the guidance text in the tool descriptions. Tests the three failure paths. Updates `docs/mcp-setup-guide.md`. | 4 |
| 7 | **Built pages pass the page checks** | A test that renders a page built from every section block and checks one `h1`, heading order, alt text, link text; fixes any section that fails (blocks stay on the server, using the theme's named styles). | 4 |
| 8 | **Launch check and no-doubling proof** | Real-SureRank Playwright run: one title/description/canonical per page, Open Graph, JSON-LD, sitemap contents; the theme's basic SEO stays silent; pre-launch notice if search engines are discouraged, a published page lacks SEO, or no share image is set. | 3 |
| 10 | **SEO sweep for existing pages** | A documented sweep a Claude session runs on a site: `list_content` with `seo_missing`, read each page, write its title and description with `set_page_seo`, report what was done. Covers pages made by hand in the editor, imported, or published before the plan. Includes a Playwright test that a page made by hand, with no SEO, shows in the missing list and leaves it after `set_page_seo`. | 2 |
| 9 | **Write it down** | `docs/seo.md` (what is automatic, what Claude sets, how to check a site) and the guide text for site owners; changelog wording; a note back to Foundation if the SEO rule text needs a line about the new tools. | 2 |

**Total: 35 hours across 10 cards.** Cards 2 to 4 can run in parallel with card 5 once card 1 is merged, but the runner builds one card per project at a time, so they run one after another in practice.

## Luke to decide

1. **Fallback description from page content?** SureRank cannot summarise sections, and Foundation's rule is that every page gets its own written description. Option A (planned): fallback is excerpt, then site default, and the "missing SEO" list nags until a real one is written. Option B: the theme also builds a fallback from the page's first paragraph of text. B means no page is ever blank but descriptions can read badly. Planned: A.
2. **Is `surerank_defaults` on by default for every site, or only new sites?** Applying it to existing sites changes how their pages look in search. Planned (and built into Card 2): automatic on new sites only; on existing sites an administrator's button "Apply SEO defaults", never automatic.
3. **Keep the theme's own basic SEO (`seo.php`)?** SureRank is always on (the plugin check lists it as the standard), so the basic version only matters if SureRank is removed. Planned: keep it as the safety net, unchanged.
4. **Length rules for Claude's titles and descriptions** — 20–60 and 70–155 characters as written above, or different numbers.
5. **Site type for schema.** Organization for businesses and clubs, Person for a personal site. Per-site choice made when the site is set up; who makes it?
6. **SureRank Pro.** Automatic share images, redirects and the AI Ready checks need Pro and a licence. Not in this plan. Does Luke want a Pro card later?
7. **Who may use `set_page_seo`?** Planned: administrators only, like every plugin ability (`plugin_mcp`). A client editor would need a separate decision.
8. **Real SureRank in the test site (Card 1 and 8).** It is an approved plugin, downloaded from wordpress.org for tests only. OK to rely on that, or keep stand-ins only?
9. **Pages Claude did not build.** Hand-made, imported and already-published pages get only the safe fallback and the "missing SEO" flag until a Claude sweep (Card 10) writes their SEO. Is that reduced automatic coverage acceptable, or should the sweep run by itself (for example once after every theme update, on request) on every site?

## Risks and things this plan could not confirm

- SureRank's real setting and per-page storage names are **not** written here on purpose: the sources found describe the abilities but not the keys, and guessing would build on sand. Card 1 settles them first.
- A directory of SureRank abilities says the abilities register only when SureRank's `enable_mcp` setting is on, and need WordPress 6.9 or newer. If that is true, our `surerank_abilities_api_enabled` filter alone may not be enough, and switching `enable_mcp` on might also switch on SureRank's own MCP server. Card 1 finds out; if there is no safe way to have one without the other, the plan falls back to `set_page_seo` writing through SureRank's saver directly, which needs no ability at all.
- SureRank updates change setting names now and then (the AI search switch only exists from 1.11). Every card checks `SURERANK_VERSION` and does nothing on an older version, as `surerank-ai-search.php` does.
