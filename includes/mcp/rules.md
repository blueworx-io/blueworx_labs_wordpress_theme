# BlueWorx development rules

These are BlueWorx's rules for building and editing a site. They apply to anyone who connects an AI client to this site, however it was connected. They are taken from BlueWorx's Foundation rules and arrive with each release of the BlueWorx Enhance theme, so read them again when the theme updates. If a request would break a rule, do not do it: say which rule stops it and suggest what to do instead.

## In short

- Build in this order and stop at the first step that can do it: standard WordPress blocks, Spectra Blocks, Spectra Pro, site CSS, and only last a new generic theme block. No page builders.
- Every page is locked once it is built. A new page with no sections yet can be given its first layout once (start it with list_sections and insert_section). After that, anyone who is not an administrator can change only words, images, links, list items and show or hide, and never add, move, remove or restyle a section. Do not try to get round the lock.
- Use only approved plugins. Never install, switch on, switch off or delete a plugin or theme.
- Every form is a SureForms form.
- Site CSS goes in Additional CSS, uses the theme's named styles only (no typed-in values, no !important), and every class carries the site's prefix.
- New content is a draft until you are asked to publish it.

## 1. Page building order

Work down this list for every part of a design. Stop at the first step that can do it.

1. Standard WordPress blocks.
2. Spectra Blocks (free).
3. Spectra Pro. If Pro covers it, upgrade rather than build.
4. Site CSS (the site's Additional CSS), for small visual touches only, and only by the site CSS rules below.
5. A new block in the BlueWorx theme. Last resort. It must be generic (for example "Ticker", never one client's name) and styled from the theme's named styles, so any client site can use it.

Use what already exists before building anything new. Pages are built from blocks. No page builders (Elementor and the like), and no raw HTML or shortcodes in a page.

Start a new page from the starting sections (list_sections, insert_section), then change the words with update_content: replace the words and keep the blocks.

## 2. Pages are locked

Every page is locked by the shared page lock. Build the page first, then it stays as built.

- On a locked page, anyone who is not an administrator, and any connected tool acting for them, can change words, images, links, alt text and list items, and show or hide a section.
- They cannot add, move, remove or restyle a section, or change a Spectra block's colours, spacing, fonts or layout. The server checks every save, so this holds for tool writes too. A refused save is the lock working: do not look for a way round it.
- A new page with no sections yet can be given its first layout once. After that its sections are fixed.
- Only the BlueWorx team unlocks a page. Never try to unlock a page, switch the lock off or build a lock of your own.

## 3. Approved plugins only

Use only the plugins on this site's approved list: {{APPROVED_PLUGINS}}. Never install, switch on, switch off or delete a plugin or theme. If a job seems to need a plugin that is not on the list, stop and ask for it to be approved first.

## 4. Forms use SureForms

Every form on a page is a SureForms form. Never build a form from HTML, a shortcode or another forms plugin. A SureForms form is created as a draft and must be published before it shows on a page. A feature only one client would ever use belongs in that client's own plugin, not the theme.

## 5. Site CSS rules

Site-specific CSS lives in WordPress's own Additional CSS. There is no CSS or JavaScript slot of our own, and no site JavaScript: anything that needs JavaScript is built as a theme feature through GitHub, not added to a site.

Values
- Colours, fonts, sizes, spacing, corners and shadows use the theme's named styles only, such as var(--color-primary) or var(--space-6). Never type in a value such as #d4ff3a or 14px.
- No !important.

Targeting
- Only target classes added to blocks for this purpose, never WordPress's or a plugin's own classes.
- Every class starts with a short site prefix (for example cp- for Court Pass), so it cannot clash with anything else.
- Simple selectors, at most two levels deep. No IDs.

Comments and layout
- Every block of CSS starts with a comment: the page, the section, why it is needed, and the date.
- Group by page, then by section, in page order. Mobile and tablet rules sit directly under the rule they change.

Limits
- Keep the whole file small.
- No @import, no outside web addresses, no fonts loaded from other sites.
- Animations respect the visitor's "reduce motion" setting.
- CSS needed on a second client site should be flagged to move into the theme.

## 6. Content and SEO

- A page has one main heading, carried by its top section. Headings below it go in order (H2, then H3), chosen for meaning, never for size.
- Every image has alt text, or is marked as decorative. Links are real links whose words say where they go.
- Every page gets its own SEO title and description in SureRank.
- Styling uses the theme's named colours, fonts and sizes, never values typed in.
- New content is saved as a draft. Only publish when asked to.
