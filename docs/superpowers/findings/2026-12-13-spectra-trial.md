# Spectra trial: what we found (13 Dec 2026)

Step 1 of the Spectra plan (theme PR 104). Findings only: no product code was
changed. Screenshots are in `2026-12-13-spectra-trial/`.

## The short version

1. **The page lock does not protect styles at all.** A client can change
   colours, font sizes, spacing, heading levels and even add JavaScript to a
   locked page, and the save goes through. It only stops adding, moving and
   removing sections. Luke's "styles protected twice" needs real new work on
   both halves.
2. **Spectra does use the theme's colours and fonts.** Its colour picker shows
   exactly our ten colours (main, second, third, fourth, both tints, text,
   secondary text, panel, background). Its font list has our heading, body and
   label fonts. Its size list has our six sizes. But **Heading 1, 2 and 3 do
   not work** (a theme bug, found here: see point 2).
3. **A page saved through our Claude connection gets Spectra's styles with no
   editor.** Spectra draws its blocks on the server every time a page is
   viewed. But Claude must write one extra setting on every Container, or the
   editor shows a "pick a layout" box instead of the content.
4. **Build time:** one sample page took about 20 minutes from an empty test
   site to a page that checked out in the editor. The page itself saved in 6
   seconds. About 6 minutes was one-off setup, and about 9 minutes went on the
   Container problem in point 3. A repeat build should be well inside 20
   minutes.

**Not tried: Spectra Blocks Pro.** The zip is in Luke's Downloads folder, and
the account the agent runs under is not allowed to open that folder
("permission denied"). Everything below is **Spectra Blocks 1.0.19 (the free
plugin)**. The Pro header builder and any Pro-only blocks or controls are
untested. Where Pro could change an answer, it says so.

## How the trial was run

- A local test site (WordPress 7.2, theme 2.39.0, Site styles on, Spectra
  Blocks 1.0.19 active). Port 18891: 8891 was already held by another PHP
  server that the test tool could not stop, so this trial used a different
  port.
- The page was built through **our own Claude connection** (Connect Claude: it
  signs in with the same approval screen a real Claude does, then calls the
  `create_content` and `update_content` tools). Nothing was typed in the editor.
- The sample page uses standard blocks (heading, paragraph, image, list) and
  Spectra blocks (Container, Content, Buttons, Icons, Accordion, Separator),
  with the theme's colours, sizes and fonts set by name.
- A client was a user with the **editor** role. Everything the client did was
  done as that user: through the same save route the editor uses, and in a
  real browser editor.

## 1. What the page lock lets through, and what a client sees

### What the server lock does (tested by saving as the client)

The lock compares the **shape** of the page: which blocks, in which order,
nested how. It does not look at block settings. So every one of these saved
with no complaint:

| What the client changed | Result |
|---|---|
| Words in a Spectra Content block | saved (wanted) |
| Words in a standard paragraph; adding bold inside it | saved (wanted) |
| Image address and alt text | saved (wanted) |
| A button's link | saved (wanted) |
| A Spectra icon | saved |
| Hide on desktop / tablet / mobile | saved (wanted) |
| A Container's **background colour** (main to fourth) | saved (not wanted) |
| A **custom hex colour** (`#ff00ff`) on a Container | saved (not wanted) |
| **Font size** (60px, 70px) and **font family** on a Content block | saved (not wanted) |
| **Padding** (changed to 200px) | saved (not wanted) |
| A heading's **level** (h1 to h6) | saved (not wanted) |
| A standard heading's level and colour, a paragraph's colour and size | saved (not wanted) |
| **Custom JavaScript** on a Spectra block | saved **and it ran on the live page** (see below) |
| **Adding** a block, **removing** a block | **refused**, 403: "This page is locked..." |

So the lock protects the structure and nothing else. Today a client cannot
break the layout but can restyle every part of it.

**JavaScript.** Spectra lets a block carry its own JavaScript, and it only
accepts that from someone with the WordPress `unfiltered_html` right. The
editor role has that right on a normal site, and the theme does not take it
away (only the read-only role loses it). So a client could put a script on a
locked page. The lock did not stop it. This needs closing whatever we decide
about colours.

### What the client sees in the editor (tested in a real browser)

- The lock works as the card says: the add-block button is gone, every block
  shows a padlock, a "Page lock" notice explains the page is locked, and code
  editing is off. A client cannot insert anything.
- **A client sees every Spectra style control.** Selecting a Container shows
  a Settings tab and a Styles tab. Styles has: Typography (colour, font, font
  size), Colour (text hover, background, background hover, top and bottom
  divider), background colour opacity, advanced gradients, background type
  (image, video), overlay, shape dividers, layout type, justification,
  orientation, padding, margin, block spacing, height, min and max height,
  and borders. See `client-styles-tab.png`.
- The block toolbar adds **Change Layout**, **Change items justification**,
  **Align content vertically**, **Align text**, **Change HTML tag** and
  **Block CSS & JS** (custom code).
- Settings / Advanced has: HTML tag, ARIA role and label, overflow, animation
  type, **Hide from logged-in / logged-out users**, **Hide on desktop /
  tablet / mobile**, sticky, z-index.
- So the only controls a client should keep are: the words, the links, the
  images and alt text, and the Hide on desktop / tablet / mobile switches.
  **Everything else on that list has to be hidden.** Nothing in Spectra
  switches these off for one role; it will need our own code.
- Standard blocks the client can still edit (paragraph, image, heading) keep
  their own toolbar (align, bold, italic, link, replace image). I did not open
  their sidebar panels one by one, but the server lock let colour, size and
  heading-level changes through on them too (table above).

### Two smaller things

- **Opening a page in the editor changes it.** On open, Spectra adds its own
  settings to a page Claude wrote (an id on each block, "full width" on the
  top Container). The Save button turns blue straight away. This is harmless
  to the lock (it only adds settings, never blocks): the client's save worked
  ("Page updated"), but it means a page can look edited when nobody touched it.
- **Spectra's own AI tools** (50+ "abilities", off by default) can edit pages
  directly in the database, which would skip the lock. With the switch on, a
  client still could not call any of them: the theme already refuses every
  Spectra tool unless the person is an administrator. Keep Spectra's AI
  switch off anyway. Spectra also ships its own AI add-on (ZipWP) and sends
  usage figures to Brainstorm Force; neither was tested beyond reading the
  code, so confirm how to switch them off for the AI decision.

## 2. Colours, fonts and sizes Spectra offers

Tested by opening the pickers as the client.

- **Colours: only the theme's.** The picker is titled "Theme" and shows the
  ten theme colours (main, second, third, fourth, third tint, fourth tint,
  text, secondary text, panel, background), in that order. There is also a
  Custom colour box and a Gradient tab. Spectra's own purple palette does not
  appear. Picks are saved by name (for example `backgroundColor: "primary"`)
  and drawn as `var(--wp--preset--color--primary)`, so they follow the Design
  screen. See `client-colour-picker.png`.
- **Fonts: ours, plus two of Spectra's.** The list is: Default, **Heading
  font, Body font, Label font**, then **Cardo** and **Inter** (Spectra's own).
  Sora and Inter from the Design screen are used through the three named
  fonts. See `client-font-picker.png`. Cardo is the odd one: it can be picked
  and it loads from the Spectra plugin.
- **Sizes: ours.** Default, Small 14, Body 16, Lead 19, Heading 3 28, Heading
  2 36, Heading 1 48, plus a free-size box with px, %, em, rem and vw.
- **Bug found in the theme: Heading 1, 2 and 3 sizes do nothing.** The theme
  names these sizes `h1`, `h2`, `h3`. WordPress writes the matching style
  names as `h-1`, `h-2`, `h-3`, but the editor saves the name `h1`. So the
  saved name finds no style. Proof: the h1 in the hero block, set to "Heading
  1", drew at **16px** on the live page. The same happens on standard blocks
  (class `has-h1-font-size` has no rule). Small, Body and Lead work. The fix is
  in the theme (rename the three sizes, for example `heading-1`, `heading-2`,
  `heading-3`) and should come **before** any page is built with these sizes.
- Spectra also adds its own settings that are not in our palette (a Spectra
  "Style guide" with its own purple, and a global-styles area). They did not
  reach the picker or the live page here, but they are a second place colours
  can be set and are worth switching off in step 4 or 5 (unchecked).

Pro could add more colour or font controls: untested.

## 3. Does a page saved through the connection get Spectra's styles?

**Yes, with no editor involved.** Spectra's blocks are "dynamic": the page
holds only block settings, and the server turns them into HTML and CSS every
time the page is shown. I saved the sample page through the connection, never
opened the editor, and the live page already had:

- every Spectra stylesheet (container, content, buttons, accordion and so on),
- the colours as theme variables (`--spectra-background-color:
  var(--wp--preset--color--primary)`),
- the sizes and fonts in an inline style block, and
- the accordion and icons drawn.

See `front-end-sample-page.png`. Things Claude must know when it writes a page:

1. **Every Container needs `"variationSelected":true`.** Without it the page
   looks right to a visitor but the editor shows only "Container: select a
   container layout" and hides everything inside. A client opening the page
   would think it was empty. See `container-layout-picker-bug.png`. This cost
   about 9 minutes to find, because the front of the site looked fine.
2. **Spectra text is stored in the block's settings, not as page HTML**
   (`{"tagName":"h1","text":"..."}`). That is why the lock cannot tell words
   from styles in them.
3. **Sizes must use names that work.** Until the Heading 1/2/3 bug is fixed,
   use plain pixel values or `h-1`, `h-2`, `h-3`.
4. **There is no upload tool**, so Claude cannot add new images. The sample
   page used a placeholder address (shown as a broken image). Images need to be
   in the media library first, then used by id.
5. **Layout is not free.** The three "feature" cards were meant to sit in a
   row but stacked. I did not find out why (likely width settings on each
   child), so a row layout needs its own test before it goes in the guide. The
   Spectra blocks are also full width while the theme's standard blocks sit in
   a narrow column, so a page mixing the two looks uneven.
6. The content tools (create, update, list) cannot list which blocks the site
   has or what settings they take. A connection with site-wide access can ask
   WordPress for them with `site_request` on `/wp/v2/block-types` (I read the
   code for this but did not try it; I read the blocks from the plugin's
   files). The full list may well be bigger than the 150 KB a `site_request` answer
   may hold (above that it returns only a count; I did not measure it), and the
   route has no paging.
   So ask in small steps: first `/wp/v2/block-types/spectra` with `query`
   `{"_fields":"name"}` for the names, then `/wp/v2/block-types/spectra/container`
   (one block at a time) for the settings of each block needed: the first
   request returns names only, the second returns that block's settings. Together
   they give block names and settings, but not the editor-only
   rules such as the Container setting in point 1, or how to build a row. So
   Claude still needs a written block guide to work fast, and a content-only
   connection needs the whole list written down.

## 4. How long it took

Times are from the clock on the test machine.

| Part | Time |
|---|---|
| Test site up, Spectra installed | about 4 min |
| Connect Claude set up (sign-in, approval, token) | about 5 min |
| Reading Spectra's blocks to learn what to write | about 3 min |
| First page written and saved through the connection | **about 1 min** (the save itself took 6 seconds) |
| Finding why the editor showed "select a layout", fixing, saving again | about 9 min |
| **Empty site to a page that checked out** | **about 20 min** |

Most of that was one-off. The thing to measure next time is the page itself
(about 1 minute to write once Claude knows the block names), plus checking it
in the editor. The target of about 20 minutes a page looks reachable, **but
only if the block guide exists and the Container setting is known**. Without
those, the first page of a new site will cost much more. Not measured: a page
with real images, or the time a person spends reviewing it.

## What this means for steps 3 to 6

I could not see the plan file itself (it is in PR 104, not on this branch),
so these are by topic. Match them to the step numbers.

**Needs changing or adding:**

- **The server refusing style changes needs to be new work, not a tweak.** The
  current lock is shape only. It has to compare each block's settings as well,
  allow only words, links, image and alt, and show/hide settings, and refuse
  the rest. That includes custom code, HTML attributes, colours, sizes, spacing,
  tags and any setting a later Spectra update adds. A list of **allowed**
  settings is safer than a list of banned ones. Because Spectra text lives in
  block settings, the rule has to be per setting, not per page area. The lock
  is a shared copy (do not edit it in the theme): this belongs in the
  Foundation's page lock first.
- **Hiding controls in the editor needs our own code.** Spectra has no per-role
  switch. The client must lose: the whole Styles tab, the layout buttons, HTML
  tag, **Block CSS & JS**, animation, sticky, z-index, and logged-in/out
  visibility. Keep: text editing, links, images and alt, and Hide on desktop /
  tablet / mobile. Standard blocks need the same treatment (colour, size, tag).
- **Close the JavaScript gap now.** Take `unfiltered_html` away from the
  client role (the theme leaves it on the editor role) and refuse
  `spectraCustomJS` and HTML-attribute settings from anyone who is not an
  administrator, on the server.
- **Fix the Heading 1/2/3 size names in the theme before building pages.** A
  small theme change plus a test.
- **Claude's page building needs a block guide.** It needs the Spectra block
  names and settings written down for it, with the rules from point 3 (always
  `variationSelected`, how to lay out a row, theme colour and size names).
  That guide is the thing that decides whether 20 minutes a page holds.
- **Opening a page in the editor writes new settings.** Any before-and-after
  check of a page should allow only the exact defaults Spectra adds on open
  (its id on each block, and the root-block flags), and treat "full width" as
  allowed only after checking the page looks the same. It must not ignore width
  changes in general: a client changing a Container from narrow to full width
  is a layout change the check has to catch.

**Fine as planned:**

- Using the theme's colours, fonts and sizes needs no extra mapping for the
  colour picker and font list: Spectra already offers them.
- Saving through the connection works with no editor, so pages can be built
  and viewed without a browser.
- The lock's refusal to add, move or remove sections works for Spectra blocks.
- The theme already stops anyone but an administrator using Spectra's own AI
  tools. Keep Spectra's AI setting off as a second guard.

**Still to decide or test:**

- Spectra Blocks Pro and its header builder (the card on headers): untested
  because the zip could not be opened. Someone must put the zip where the
  agent can read it.
- Whether to switch off Spectra's own Style guide and its own AI add-on
  (ZipWP) and usage reporting, in line with the AI decision.
- Whether the standard blocks and Spectra blocks should look the same width on
  a page (a design choice for step 5 or 6).
