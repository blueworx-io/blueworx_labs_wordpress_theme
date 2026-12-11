# Plan: the page editor for clients

Forge card: "Enhance Theme Page Editor". Plan only, for Luke's approval. Nothing is built yet.

## Goal

A client opening a page sees the real page and types on it. The block tab holds everything they may change for the selected block. The page tab holds page settings only. Nothing offers them something the lock will refuse.

## What changed since the card

The card (18 Nov) says pages are built only from our own section blocks. On 11 Dec that became blocks-first: standard blocks, Spectra, Spectra Pro, CSS, then lock. The Spectra plan of the same date carries the lock and styling work. This plan covers the client's editing screen.

## Already done (checked in the theme code)

1. Every new page is locked automatically. The lock is on by default.
2. On a locked page a client has no code view, cannot unlock blocks, and has no add-block button once the page has a layout.
3. The page structure list opens by itself, so a client can jump to any section.
4. With Site styles on, the editor shows the site's colours, fonts and base styles.

## Still to do

1. Pages made before the lock was on are not locked.
2. The page tab shows clients settings they don't need, such as template, discussion and author.
3. Code view is off only on locked pages, not for client logins everywhere.
4. The show/hide switch for standard and Spectra blocks is not settled.

## Overlap with the Spectra plan

1. Which blocks a client may use and which settings they may change are decided there (its steps 3 and 4, decision 2). The "only our sections" part of this card moves there.
2. Hiding Spectra's style controls is built there. This plan adds only a hint line.
3. The lock allows show/hide there. This plan picks the one switch clients use.
4. Do the Spectra plan's steps 3 and 4 first.

## Steps (one pull request each)

1. **Lock existing pages.** A "Lock all pages" action for admins. It first lists the pages it would lock, and keeps their previous state so it can be undone. Run by hand, per site. Tested by: a browser test that locks three pages, checks a client cannot move a section, then restores them.
2. **No code view for client logins.** Turn off the code editor and the custom HTML block for client roles on every page and post. Tested by: a client on an unlocked page and on a post finds neither.
3. **A tidy page tab.** Clients keep title, featured image, excerpt and publish settings. Template, discussion, author, slug and page order are hidden. Admins see everything. Tested by: a browser test of the panels a client sees, and that an admin still sees all.
4. **One show/hide switch.** Clients use WordPress's own "hide block" switch. Spectra's "hide on device" options stay with admins. A plain line says a hidden section stays in the editor but not on the live page. Tested by: a client hides a Spectra section, it leaves the live page but stays in the editor, and an admin can show it again.
5. **Hint and shared rules (theme, then Foundation).** A one-line hint at the top of the block tab for clients. Update the Foundation README and admin design guide, which still say pages use only our own section blocks. Tested by: step 3's browser test, plus a docs review.

## Risks

1. Hiding page tab panels relies on WordPress's panel names, which change between versions. The test catches a rename.
2. A custom HTML block already on a page stays visible to clients. They just can't add new ones. Step 2's test covers this.
3. "Lock all pages" is a bulk change on a live site. It needs the dry run, the saved list and a check of the live pages every time.
4. WordPress's "hide block" switch arrived in 7.0. All sites are on 7.x, so this is low risk.

## The three child cards

"Labs: Auto Redirect Logged in Users", "Labs: Add the ability to connect google analytics directly" and "Supress Password Reset Emails" are not page editor work. The last one shipped in theme 2.33.0.

## Decisions for Luke

1. Narrow this card to the client's editing screen, with the lock and styling work on the Spectra card. Recommend: yes.
2. Lock existing pages with an admin action and a dry run, never automatically on update. Recommend: yes.
3. Clients' page tab keeps title, featured image, excerpt and publish settings only. Recommend: yes.
4. No code view or custom HTML block for client logins on any page or post, blog posts included. Recommend: yes.
5. Clients use WordPress's own "hide block". Spectra's device options are for admins only. Recommend: yes.
6. Move the three child cards under a parent that fits. Recommend: yes, so this card closes on page editor work alone.
7. Brodfest dropping its own lock becomes a Brodfest card. Recommend: yes.
8. Do this after the Spectra plan's lock steps. Recommend: yes.
