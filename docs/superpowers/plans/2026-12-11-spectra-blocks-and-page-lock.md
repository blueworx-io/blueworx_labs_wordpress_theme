# Plan: Spectra blocks, theme styles and the page lock

Forge card: "Theme: support Spectra blocks for page building, and make the page lock work with them". Plan only, for Luke's approval. Nothing is built yet.

## Goal

A CourtPass page built from standard and Spectra blocks uses the theme's colours, fonts and sizes, and is locked after the build. A client can change its words, images and links but not its layout. Building one through the MCP takes about as long as an Elementor page (around 20 minutes).

## Where things stand

1. The lock already stops anyone but an admin adding, moving or removing blocks, whoever made the blocks.
2. It does not check a block's settings. Ours held only content. Standard and Spectra blocks also hold colours, spacing and fonts, so today a client could restyle a locked page.
3. On a locked page, clients are offered "every block that isn't WordPress's own". That suited our own section blocks, not standard ones.
4. The editor gets the theme's colours and text sizes, but not its fonts or spacing. Spectra saves a picked colour as a fixed value, so it would not follow a later colour change.
5. Spectra is not on the Foundation's approved plugins list.
6. The lock is written in the Foundation and copied into the theme. The theme must not edit its copy.

## What changes for people

1. Builders: build in the recipe order, start from tested sections in the theme, and pick colours, fonts and sizes from the theme's lists.
2. Clients: type on the page, swap images and links, show or hide a section. They no longer see Spectra's style controls.
3. Admins: no change.

## Steps (one pull request each)

1. **Trial and findings (theme docs).** On a local test site, build a sample page through the MCP, then sign in as a client. Note what the lock lets through, which controls a client sees, what colours and fonts Spectra offers, whether a page saved through the MCP gets Spectra's styles without opening the editor, and the build time. Tested by: Luke reads the note, which may change later steps.
2. **Approve Spectra (Foundation).** Add Spectra and Spectra Pro to the approved list. Tested by: the Foundation's list checks.
3. **Lock offers the right blocks (Foundation, copied into the theme).** Replace "every block that isn't WordPress's own" with an approved list: standard, Spectra, SureForms and the site's own. Tested by: lock tests on standard and Spectra sample pages, and a browser test where a client changes words, an image and a link, and cannot add, move or remove anything.
4. **Lock keeps styles as built (Foundation, copied into the theme).** A client save that changes colours, spacing, fonts or layout is refused. Words, links, images, alt text and show/hide go through. The editor hides controls that would fail. Tested by: a client's change to a Spectra background is refused and an admin's is accepted, and a client sees no style controls.
5. **Theme styles in Spectra (theme).** Offer the theme's colours as named colours that follow the design, as Astra does for Spectra. Offer the two theme fonts and the spacing sizes. Stop Spectra downloading its own fonts where it allows. Tested by: a Spectra block set to "Main colour" changes when the site's main colour does, and the editor matches the live page.
6. **Tested starting sections (theme).** About five generic layouts (hero, card grid, FAQs, call to action, logo strip) from standard and Spectra blocks. The MCP lists them, so builds start from tested pieces instead of hand-written markup. Tested by: each opens in the editor with no "unexpected content" warning, in CI.
7. **CourtPass trial (no code).** On CourtPass staging, build a page from steps 5 and 6, lock it, check it as a client, and time it. Live only with Luke's go-ahead, under the live-site rules. This is the card's "done when".

## Risks

1. WordPress's "content only" mode may hide Spectra's text fields along with its style controls. Step 1 finds out. If so, step 4 hides Spectra's style tabs instead.
2. Spectra may save sizes and spacing as fixed numbers the theme cannot reach. Builders would then use defaults and the theme's lists, and a check would flag typed-in values.
3. Pages saved through the MCP may need opening once in the editor before Spectra writes their styles. Step 1 checks.
4. Spectra Pro is paid, so automatic tests use free Spectra. Pro is checked by hand on staging.
5. Step 4 is the riskiest change: it touches what protects every locked page on every site, so it gets the most tests.

## Decisions for Luke

1. Lock changes are made in the Foundation and copied into the theme, as the lock's own rule requires, though the card says "theme only". Recommend: yes.
2. A client can change words, links, images, alt text and show/hide, and add or remove list items. Adding or removing buttons, cards or columns is refused. Recommend: yes.
3. Styles are protected twice: the server refuses the change and the editor hides the controls. Recommend: both. The server check is the real guarantee.
4. Automatic tests use free Spectra only, and Pro is checked by hand. Recommend: yes.
5. Add the tested starting sections, to reach the 20-minute build. Recommend: yes, five to start.
6. CourtPass's third font and extra colours go on a separate card. Recommend: yes.
7. Approve Spectra and Spectra Pro now. Recommend: yes.
