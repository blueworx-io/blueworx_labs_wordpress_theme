# Plan: Spectra blocks, theme styles and the page lock

Forge card: "Theme: support Spectra blocks for page building, and make the page lock work with them". Status: plan only, for Luke's approval. Nothing is built yet.

## Goal

A CourtPass page built from standard WordPress blocks and Spectra blocks uses the theme's colours, fonts and sizes, is locked after the build, and a client can change its words, images and links but not its layout. Building one through the MCP takes about as long as an Elementor page (around 20 minutes).

## Where things stand today

1. The page lock already checks which blocks are on a page, in which order, nested how. That check does not care whose blocks they are, so it already stops a client adding, moving or removing a Spectra block.
2. It does not check a block's settings. On our own section blocks the settings were only content. On standard and Spectra blocks they include colours, spacing and fonts, so today a client could restyle a locked Spectra block.
3. On a locked page the editor offers clients "every block that isn't WordPress's own". That rule was written for our own section blocks and is wrong for pages made of standard blocks.
4. The theme gives the editor its six colours and six text sizes (with Site styles on), but no fonts and no spacing sizes. Spectra stores a picked colour as a fixed value, so it would not follow a later change to the site's colours.
5. Spectra is not on the Foundation's approved plugins list. SureForms and Object Cache Pro now are.
6. The lock's code lives in the Foundation and is copied into the theme. The theme must not edit its copy.

## What changes for people

1. Builders: build in the recipe order. Start from a short set of tested page sections in the theme, and pick colours, fonts and sizes from the theme's own lists.
2. Clients: on a locked page they type on the page, swap images and links, and show or hide a section. Spectra's style and advanced controls are not shown to them.
3. Admins: no change. They can still change anything and lock or unlock a page.

## Steps (one pull request each)

1. **Trial run and findings (theme docs).** On a local test site, not CourtPass, build a sample page from standard and Spectra blocks through the MCP, then sign in as a client. Write down what the lock lets through, which controls a client sees, whether Spectra's colour picker shows the theme's colours, which fonts it offers, whether a page saved through the MCP gets Spectra's styles without being opened in the editor, and how long the build took. Tested by: the findings note itself. It may change later steps, so Luke sees it first.
2. **Approve Spectra (Foundation).** Add Spectra and Spectra Pro to the approved plugins list. Tested by: the Foundation's own list checks.
3. **Lock: the right blocks for clients (Foundation, then copied into the theme).** Swap "every block that isn't WordPress's own" for an approved list: standard blocks, Spectra, SureForms and the site's own blocks. Tested by: lock tests using standard and Spectra page samples, and a browser test where a client on a locked page changes words, an image and a link, and cannot add, move or remove anything.
4. **Lock: styles stay as built (Foundation, then copied).** The server refuses a client save that changes a block's colours, spacing, fonts or layout, and accepts changes to words, links, images, alt text and show/hide. The editor hides the controls that would fail. Tested by: a client save that changes a Spectra block's background is refused and an admin's is accepted, and a browser test showing a client no style controls.
5. **Theme styles in Spectra (theme).** Offer the theme's colours as named colours that follow the design, the same way Astra does for Spectra. Offer the two theme fonts and the theme's spacing sizes as choices, and turn off Spectra's own font downloads where it allows. Tested by: a browser test where a Spectra block set to "Main colour" changes when the site's main colour changes, and the editor matches the live page.
6. **Tested starting sections (theme).** About five generic block layouts, such as a hero, a card grid, FAQs, a call to action and a logo strip, made from standard and Spectra blocks and the theme's styles. The MCP lists them, so a build starts from tested pieces rather than hand-written markup. Tested by: each one opens in the editor with no "unexpected content" warning, in CI.
7. **CourtPass trial (no code).** On CourtPass staging, build one page from steps 5 and 6, lock it, and check it as a client. Time the build. Live only with Luke's go-ahead, following the live-site rules. This is the card's "done when".

Steps 3 and 4 need a new lock version, copied into the theme in the same pull request that updates the theme's lock tests.

## Risks

1. WordPress's "content only" editing may hide Spectra's text fields as well as its style controls. Step 1 finds out, and step 4 hides Spectra's style tabs instead if so.
2. Spectra may store sizes and spacing as fixed numbers that the theme cannot control. Builders would then rely on the defaults and the theme's lists, and a check would flag typed-in values.
3. Pages saved through the MCP may need opening once in the editor before Spectra writes their styles. Step 1 checks this.
4. Spectra Pro is paid, so the automatic tests run on free Spectra only. Pro is checked by hand on CourtPass staging.
5. Making the lock check settings, not just block order, is the riskiest change. It touches the code that protects every locked page on every site, so it gets the most tests.

## Decisions for Luke

1. Lock changes are made in the Foundation and copied into the theme, as the lock's own rule requires, even though the card says "theme only". Recommend: yes.
2. On standard and Spectra blocks a client can change words, links, images, alt text and show/hide, and can add or remove list items. Adding or removing buttons, cards or columns is refused. Recommend: yes.
3. Styles are protected two ways: the server refuses the change, and the editor hides the controls. Recommend: both. The server check is the real guarantee.
4. Automatic tests use free Spectra only, and Pro is checked by hand on staging. Recommend: yes.
5. Add the tested starting sections in step 6, to get to the 20-minute build. Recommend: yes, five to start.
6. CourtPass needs a third font and more colours than the theme offers. Recommend: a separate card, not this one.
7. Approve both Spectra and Spectra Pro now. Recommend: yes.
