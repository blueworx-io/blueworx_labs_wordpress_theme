# Plan: the page editor for clients

Forge card: "Enhance Theme Page Editor". Status: plan only, for Luke's approval. Nothing is built yet.

## Goal

A client opening a page in the editor sees the real page. They type on it, find everything they may change for a selected block in the right panel's block tab, and find only page settings in the page tab. Nothing on screen offers them something the lock will refuse.

## What changed since the card was written

The card (18 Nov) says pages are built only from our own section blocks. On 11 Dec that was replaced by the blocks-first rule: standard blocks, then Spectra, then Spectra Pro, then CSS, then lock. The Spectra plan (same date) carries the lock and styling work. This plan covers the client's editing screen only.

## Already done (checked in the theme code)

1. Every new page is locked automatically. The page lock is on by default.
2. On a locked page a client gets no code view, cannot unlock blocks, and has no add-block button once the page has a layout.
3. The page structure list opens by itself so a client can jump to any section.
4. With Site styles on, the editor shows the site's colours, fonts and base styles, so it looks like the page.

## Still to do

1. Pages made before the lock was switched on are not locked.
2. "Only our sections" no longer fits. That moves to the Spectra plan (its step 3).
3. The page tab still shows clients settings they do not need, such as template, discussion and author.
4. Code view is off only on locked pages, not for client logins everywhere.
5. Show/hide for standard and Spectra blocks is not settled.

## Overlap with the Spectra plan

1. Which blocks a client may use, and which settings they may change, are decided there (its steps 3 and 4 and decision 2). This plan does not repeat them.
2. Hiding Spectra's style controls is built there. This plan only adds a one-line hint to the block tab.
3. Show/hide is allowed by the lock there. This plan picks the one switch clients use.
4. Do the Spectra plan's steps 3 and 4 first. This plan's steps 3 and 4 build on them.

## Steps (one pull request each)

1. **Lock existing pages.** A "Lock all pages" action for admins, which first shows which pages it would lock (a dry run) and keeps a list of their previous state so the change can be undone. Admins run it per site, by hand. Tested by: a browser test that locks three unlocked pages, checks a client cannot move a section on them, then restores the list.
2. **No code view for client logins.** Turn off the code editor, and the custom HTML block, for client roles on every page and post, not only locked pages. Tested by: a browser test as a client on an unlocked page and on a post, with no code editor and no custom HTML block.
3. **A tidy page tab.** For clients, the page tab keeps title, featured image, excerpt and publish settings, and hides template, discussion, author, slug and page order. Admins see everything. Tested by: a browser test listing the panels a client sees, and checking an admin still sees all of them.
4. **One show/hide switch.** Clients use WordPress's own "hide block" switch, which the lock allows. Spectra's "hide on device" options stay with admins. The page tab shows a plain line saying a hidden section is still in the editor but not on the live page. Tested by: a client hides a Spectra section, it disappears from the live page, it is still in the editor, and an admin can show it again.
5. **Block tab hint and shared rules (theme, then Foundation).** Add a one-line hint at the top of the block tab for clients: "Change the words on the page. Images, links and show/hide are here." Update the Foundation README and the admin design guide, which still say pages are built only from our own section blocks. Tested by: the browser test from step 3, plus a docs review.

## Risks

1. Hiding page tab panels depends on WordPress's own panel names, which have changed between versions. The test catches a rename.
2. Turning off the custom HTML block for clients could hide content already on a page from them. It stays visible and editable as text, but they cannot add new ones. Step 2's test covers an existing one.
3. "Lock all pages" is a live-site bulk change. It needs the dry run, the saved list and a check of the live pages afterwards, every time.
4. WordPress's "hide block" switch is new (WordPress 7.0). Sites on older versions would not have it. All sites are on 7.x, so this is low risk.

## The three child cards

"Labs: Auto Redirect Logged in Users", "Labs: Add the ability to connect google analytics directly" and "Supress Password Reset Emails" are not page editor work. The last one has already shipped, in theme 2.33.0.

## Decisions for Luke

1. Narrow this card to "the client's editing screen on locked pages", with the lock and styling work in the Spectra card. Recommend: yes.
2. Lock existing pages with an admin action and a dry run, not automatically on update. Recommend: yes. An update should never change a live site's pages by itself.
3. The page tab for clients keeps title, featured image, excerpt and publish settings only. Recommend: yes.
4. No code view or custom HTML block for client logins on every page and post, including blog posts. Recommend: yes.
5. Clients use WordPress's own "hide block" switch, and Spectra's device options are for admins only. Recommend: yes.
6. Move the three child cards to a parent that fits, or close them separately. Recommend: move them, so this card can close on page editor work alone.
7. Brodfest dropping its own lock becomes its own card in the Brodfest project. Recommend: yes.
8. Do this after the Spectra plan's lock steps. Recommend: yes.
