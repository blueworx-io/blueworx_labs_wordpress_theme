# Changelog

All notable changes to this project are documented here. Format follows
[Keep a Changelog](https://keepachangelog.com/); this project uses semantic
versioning.

Versions 1.x were the BlueWorx Labs | WordPress Enhancements plugin. Their
history is in the plugin's own repository,
[blueworx-io/blueworx_labs_wordpress](https://github.com/blueworx-io/blueworx_labs_wordpress/blob/main/CHANGELOG.md).

## [2.69.0] - 2026-12-27

### Fixed
- On SureCart screens the sidebar no longer freezes, and Log Out no longer jumps up over the menu.
- SureForms' own menu no longer slides under the top bar.

### Changed
- The page header band is gone from BlueWorx screens. The screen name, its buttons, status badges and Guides sections now sit in the top bar, with "Enhance" under the site name.
- A shield button in the top bar shows which roles can open the screen.
- The Guides tab bar shows the topics in one row.
- The speed check now sits under BlueWorx, and Support access under Site. Several sidebar rows have new line icons at one size.
- Plugin names are no longer changed: roles read "SureCart: Accountant" and the like, and pages show "SureCart page" as their source.
- Forge and Forge Client are on the approved plugin list, marked to install by hand.
- On phones, the sidebar scrollbars are hidden, View Site is an icon, the screen title is smaller and Screen Options sits on the bar.

### Added
- A page needs a source before it can be published. "Site page" is chosen by default, and the Pages list flags any page with no source.
- BlueWorx screens show a loading state while they open.
- Phones and small tablets get a bottom menu with Forms, SEO, Dashboard, Guides and Support access.

## [2.68.0] - 2026-12-26

### Changed
- Blog cards now show the picture, then the post's first category as a small label, then the title and excerpt, then the author's name, how long it takes to read ("4 min read") and the date. Anything a post doesn't have is simply left out.

### Added
- A thin reading bar at the top of each post fills as the reader scrolls through it. It stays still for anyone who has asked their device for less motion.
- A post with a written summary (its excerpt) shows it under the title. Posts without one look the same as before.
- A site's own plugin can count read time its own way, with the `blueworx_blog_read_minutes` filter.

## [2.67.0] - 2026-12-23

### Changed
- The not-found (404) page no longer shows the row of suggested-page buttons. It now has the 404, the title, the text, the search box and a plain, centred "Back to home" link. The text no longer mentions picking from a list.

## [2.66.0] - 2026-12-22

### Changed
- Google speed checks now start switched off. Sites that never changed the switch stop asking Google each week, since checks need a Google key that isn't set up yet. Switch it on under Enhancements, Performance once a key is added.

## [2.65.0] - 2026-12-22

### Added
- A site can upload its own fonts on the Design screen (Your own fonts): .woff2, .woff, .ttf or .otf files, one for each weight, with an italic option. They are kept on that site in the uploads folder, never in the theme (some client fonts are licensed and the theme's code is public). An uploaded font can be chosen for headings, body text, labels and the new intro text, shows on every page before cookies are accepted, in the block editor and in the design download, and nothing is requested from Google. Only people who may upload files to the site can add one, and the site's own upload rules (such as a network's storage allowance) apply.
- A font file is checked to be whole, not only to start like a font, so a file cut short is refused and never replaces a working one; and the Design screen asks the browser to read a font before sending it, which stops a file damaged in the middle that keeps its length. The server refuses such a .woff2 too, even if the browser check did not run. A font whose name matches another font (an upload called Inter beside the built-in Inter) is told apart in the browser, so each is drawn from its own file. A family with only italic files cannot be chosen, because all its text would come out italic; the Design screen says so. A name made only of digits works, and two names that would be mixed up (Aero Matics and Aero-Matics) are not allowed to replace each other's files. Fonts are asked for over https on a secure page, and WordPress's storage count on a network is updated when a font is added or removed.
- Changes to the font list take turns, so two people saving fonts at once cannot lose each other's change, and a removal held up by someone else's change says so. A font that cannot be deleted from the uploads folder stays listed with an error, so it can be tried again, and an old file that cannot be deleted after a replacement is listed as an old copy to remove; an old file that cannot be deleted or listed is named so it can be cleared by hand; a font with only old copies left says that on the Design screen; a replacement that cannot be saved leaves the old file in place; and a form too big for the server now says nothing was saved instead of showing a blank page.
- A new Intro font choice for the larger line under a heading (the lead size), with the new named style `--font-intro` and an Intro font entry in the editor's font picker. It follows the body font, and the base styles leave the font that lead text inherits alone, until one is picked, so existing sites look the same.
- Fonts from plugins (the `blueworx_design_fonts` filter) can now carry italic faces with `italic_files`.

### Changed
- The Design screen's form takes file uploads, so a font file is stored when the screen is saved. A font that is removed while chosen puts that choice back to its default.
- The design download adds font files to the zip by path instead of reading them all into memory, keeps two fonts that share a file name apart, never swaps in an old copy for an uploaded font that has gone missing, and finds uploads whose folder is outside wp-content or whose address says http where the site says https.

## [2.64.0] - 2026-12-21

### Changed
- Clients now hide a section with one switch: WordPress's own "Hide" in the block's options menu. A hidden section stays in the editor, where it can be shown again, but it does not show on the live page. The hide window now says so in plain words. The page lock lets it through, because hiding changes a setting, not the layout.
- Spectra's own "Hide on Desktop / Tablet / Mobile" switches (under Responsive Conditions) now stay with BlueWorx staff on WordPress 6.9 and newer (where WordPress has its own Hide), so a client sees one way to hide a section, not two. A section staff hid on one device still shows as hidden in that device preview. Anything staff already set stays on the page, and a client saving the page does not lose it. Administrators see no change.

## [2.63.0] - 2026-12-21

### Added
- Anyone who connects an AI client to a site through the Connect Claude (MCP) connection is now given BlueWorx's development rules: the page building order, the page lock, approved plugins, forms use SureForms and the site CSS rules. A short version comes first in the server's instructions when the client connects (ahead of the tool guidance, so a client that shortens long instructions keeps both), and the rules can be read in full as the MCP resource `blueworx://rules/development`. The rules are kept in one file in the theme, `includes/mcp/rules.md`, so they update with each release; the list of approved plugins in them is the site's own live list. The tools that create, change or bin content, add sections or call site routes point to them.

## [2.62.0] - 2026-12-21

### Changed
- The admin screens use the new BlueWorx admin look: the BlueWorx menu pages, Design, Plugin check and the dashboard now have the updated colours, spacing, buttons, tabs and form fields. Your settings are kept.
- The admin works on a phone: long addresses, tables and bulk-action rows on lists (Pages, Users and the like) now fit the screen instead of running off the right edge, and the menu panel no longer leaves a grey shadow down the left side while it is shut.

## [2.61.0] - 2026-12-21

### Added
- A one-line hint at the top of the Block tab for clients editing a locked page that already has its sections: pick a section in the list on the left (the Document Overview button at the top opens it if it is closed), then change its words, pictures and links on the page itself. Administrators, new pages and unlocked pages see nothing new, and the hint goes away if the page is unlocked while it is open.

## [2.60.0] - 2026-12-21

### Security
- A full code audit of the theme (written up in `docs/code-audit-2026-12.md`). The one real hole it found is closed: the SVG upload cleaner could be walked past by writing the same dangerous markup under a different namespace prefix (a script element, or a `javascript:` link, spelled with a prefix of the uploader's choosing). The cleaner now judges every element and attribute by its real name, and also removes a style, or a colour or fill setting, that pulls in another file, however its CSS is written. A gradient written with spaces or quotes, such as `url( "#id" )`, is kept. It only matters on a site where SVG uploads are switched on for a role.
- The limits on wrong support-access keys, Claude app registrations and Klaviyo form copies now count the visitor, not the proxy in front of the site. Behind Cloudflare or a load balancer they counted every visitor as one address, so one person guessing could lock out everyone, support included. A proxy on the same machine is believed only when the site names it, however its address is written, so a visitor cannot choose their own address through one that passes headers on unchanged. The support-access log now records the visitor's address too.

### Changed
- The PHP checks in `tests/php` now all run on every pull request, and `npm run test:php` runs the same set. Before, the pull request ran 36 of the 89 and `test:php` ran a different list, so more than fifty checks only ran for someone who remembered them. Both now read the folder, so a new check is picked up by its file name, and both find it from any starting folder.
- The code checker's "lowest WordPress version" is now 6.3, the version the theme itself asks for (it said 5.0).

### Added
- Checks for the SVG cleaner (it had none) and for the visitor-address helper.

## [2.59.0] - 2026-12-21

### Changed
- Locked pages now work with Spectra blocks. A client can change a Spectra block's words, links, images, alt text and screen-reader labels, show or hide it on desktop, tablet and phone, and add, remove or reorder the items of a plain list. They cannot change its colours, spacing, fonts or layout, and controls that would be refused are hidden.
- On a locked page, the editor offers clients only standard WordPress blocks (not raw HTML or shortcodes), Spectra, SureForms and the site's own blocks.
- Editing the words of a narrow Spectra section no longer makes it full width.
- The page lock is now the shared version 1.2.2, copied exactly from the Foundation.
- Checks now run against Foundation 1.32.1. The admin design check warns instead of blocking until the theme's own screens move to the new look (Backend styling 2).

### Fixed
- A Client Admin's change of words on a locked page is no longer lost, or allowed to strip a highlight, drawing, map or script that BlueWorx built. The same goes for Claude working as a Client Admin. Code they add themselves is still taken out.

## [2.58.0] - 2026-12-21

### Changed
- Comments are now off for good on every site with "Comments disabled" switched on. New posts and pages start with comments and pings closed, the Discussion settings screen is gone from Settings, and the comment feeds, the public comments list and posting through the API or XML-RPC no longer work. SureDash's community content and the shop's products keep their own comment setting, even for a new one made by an importer (the default now follows the filter WordPress really uses), and a review setting changed in Quick Edit is saved while the shop shows that field (a product keeps its own setting when reviews are off storewide), and the block editor's private notes on a page keep working.
- The first time an administrator opens the admin, the site's existing comments are saved to a file and then deleted, once per site. The copy is a spreadsheet (CSV) kept on the server outside the website, in a `blueworx-comments-backup` folder beside the site's own folder (in `private_html` on Cloudways), so no web server or CDN can send it by address. A site can name another private folder with `BLUEWORX_COMMENTS_BACKUP_DIR` in wp-config.php. If no private folder can be made, nothing is deleted and comments simply stay hidden. A notice on the dashboard says how many comments were removed and where the copy is, and has a Download button.
- The copy stays on offer after the notice is dismissed: a "Comments backup" screen under Tools gives administrators a fresh, permission-checked download link, whether or not "Comments disabled" is still on.
- The clean-up is safe and short. It works a few seconds at a time, at admin visits and from WordPress's scheduled tasks in between, so a site with a great many comments never has one long request. The whole copy is written first, then read back from the disk, a part at a time, and checked to hold every comment and to be as long as it was saved, and only then is anything deleted. If the check fails, nothing is deleted and the notice says so. Each batch is checked and deleted in one step: a comment that was edited after the copy was made, or no longer qualifies, is left alone, and a delete that fails is taken back whole. A comment and its meta go in one database statement (two inside the transaction on SQLite, which never reconnects mid-statement). On a database whose comment tables are not shown to be InnoDB (old MyISAM tables, or a check that cannot say), or if the database connection is replaced part way (even by one with the same number), nothing is deleted. A clean-up begun by an earlier test build of this change is carried on from its copy, and a copy it left in the uploads folder is moved out. The comment cache is cleared only once a delete is final, and a copy that was cut short while the posts were being recounted is not reported as finished. One request does the work at a time, and a request that stalled cannot take the work back once another has it. Only ordinary comments, pings and trackbacks are removed: shop order notes and product reviews, SureDash's own comments and the editor's private notes are never touched. Later updates never delete comments again.
- Saving or Quick Editing a post does not change its comment setting, so turning "Comments disabled" off brings every post back as it was. Post types left alone (SureDash's community content) keep whatever is chosen on them.
- The page editing screen has no "Meta Box" panel to hide. The theme adds no box of that name, and WordPress only shows its box area when something registers one. The one box the theme can add, "Link to another site", is only there when the external links tool is switched on, and that tool uses it. A test now checks that a page shows no stray box.

## [2.57.0] - 2026-12-21

### Changed
- A page with a SureForms form can now be kept by the server's page cache (Cloudways Varnish) for a signed-out visitor. The theme itself sent it WordPress's "no-cache, no-store, private" headers, so Varnish never kept it and every visit waited for the page to be built. It is now sent the same public header as any other page, kept for one hour at most (the form's security token lasts twelve to twenty-four hours, so a kept copy still works). Anybody signed in, a form post, the cart, checkout and account pages, and a page with a LatePoint form or a SureCart checkout or account block are still sent the no-cache headers. Breeze, which keeps pages for a day, is still told not to store a SureForms page. A form with a schedule or an entry limit is never kept, since it can open, close or fill up while a copy is held. A no-cache header sent by anything else, SureForms included, is never replaced, a SureForms older than 2.14.3 (which does not mark a page with a visitor's IP address or cookie as private) is never kept, and Breeze is told to leave the page out whether or not Varnish may keep it, even on a site whose own code has switched the usual "do not cache" sign off. A page that already carries an Expires header is never given the public header either. This needs the guest page cache and the automatic cache refresh to be on, as for every other page.

## [2.56.0] - 2026-12-21

### Added
- Private and thank-you pages are kept out of Google on every site, with nothing to set up page by page. SureCart's checkout, cart, customer account and order confirmation pages, the saved items page (from SureCart's setting, or a page called "saved-items" when that setting names no page), and any page below the account page, however deep, now carry a "noindex" tag and are left out of the sitemap. They are found from SureCart's own page settings, so a page the site moves to a new address is still covered.
- A "Google" panel in the editor's sidebar for any page or post: "Show in Google", "Hide from Google" or "Thank-you page (hidden from Google)". A hidden page stays open to visitors. On a store page the panel says it is always hidden.
- It works with SureRank: the tag goes through SureRank's own robots tag, so there is still only one, a page SureRank already marks noindex stays as it is, and the pages are removed from SureRank's sitemap. SureRank is asked to rebuild its sitemap when the store's pages change. A site without SureRank gets the same tag and sitemap treatment from WordPress itself. The page set as the posts page under Settings > Reading is covered too. The manual noindex settings made in SureRank for the thank-you, order confirmation and welcome pages on Padlx can now be cleared.

### Changed
- The robots.txt rules no longer keep crawlers off the SureCart checkout and account pages. A page blocked in robots.txt can never be read by Google, so its noindex tag would never be seen and a page already in search results would stay there. A WooCommerce page that is also a SureCart page is opened up the same way, even when it sits below another page that stays blocked or is in another language, while its filtered addresses stay blocked. The other WooCommerce cart, checkout and account rules and the rules for filtered shop addresses are unchanged.

## [2.55.0] - 2026-12-21

### Changed
- The Page tab in the page editor is tidier for clients. They keep the title, featured image, excerpt and publish settings (status and date); the template, discussion, author, slug and page order (including the Order action in the page menu) are hidden. A Client Admin gets the same tidy tab as a client; only BlueWorx staff and Administrators see everything.

## [2.54.0] - 2026-12-21

### Changed
- Client logins no longer get the code editor or the Custom HTML block in the page and post editor, on every page and post, blog posts included. A Custom HTML block already on a page stays and shows as it looks (with a plain note where it holds blocks the site draws itself); clients cannot add, copy or change one, but can still move or delete it. Administrators keep both. A Client Admin is covered too, because the rule goes by BlueWorx staff rather than by "can manage options".

## [2.53.0] - 2026-12-19

### Added
- A "Lock all pages" screen under Pages, for administrators. Pages made before the page lock was switched on are not locked; this lists each one first as "Will lock" or "Can't lock yet" (a page not built from blocks, with classic text between its blocks, or with nothing on it yet, which needs building in blocks first), changes nothing until you press the button, and then locks only the "Will lock" pages, saying if any would not lock. It keeps how each page was, and an "Undo these locks" button puts them back, leaving alone any page whose lock you have changed by hand since. It only runs when you press it, never on its own when the theme updates.

## [2.51.0] - 2026-12-17

### Added
- A "Client Admin" role for clients. BlueWorx staff keep the normal Administrator role, unchanged. A Client Admin can edit pages (the page lock still holds), posts and media, add and edit users with the roles below Administrator (not Editor, who can post raw HTML, and not BlueWorx's support and external-viewer roles), change menus, change the site title, tagline, reading and discussion settings (the same limit holds for the REST API, and the admin email stays with BlueWorx), use SureRank, SureCart, SureForms and Spectra popups, use Tracking codes, Translation, Email logs and the Google speed check, and connect Claude. A Client Admin cannot install, switch on, update or delete plugins and themes, edit their files, use the code view, the Custom HTML block or unfiltered HTML, change Spectra's global settings or the theme's own settings (Design, SEO, Cache and the rest), see Support access or Plugin check, use Tools, or change permalinks.
- Claude works with the rights of the Client Admin who connected it, so it is refused everything above too. Deleting through Claude stays with Administrators, and every change is still in the Claude changelog.
- Staff switch a user between Administrator and Client Admin from the Users list ("Make Client Admin" and "Make Administrator" under the name), or with `wp blueworx-client-admin set <user> <administrator|client-admin>`. Nobody is changed automatically.

### Changed
- The theme's own screens, other than the four above and Connect Claude, now ask for BlueWorx staff instead of "can manage options". For an Administrator nothing changes.
- Merging two accounts now needs the right to edit both and delete the one that goes.

## [2.50.1] - 2026-12-17

### Added
- A plan for automatic SEO on every page with SureRank (docs/superpowers/plans/2026-12-14-automatic-seo-surerank.md): what SureRank does by itself, what the theme sets by default, what the Claude connection needs to write a page's SEO title and description, how it is tested, ten build cards with hours, and the questions for Luke. Plan only: nothing on the site changes.

## [2.50.0] - 2026-12-15

### Removed
- Pages no longer show their title above their content, so a page opens with its own first section. Posts, the blog, search results, legal pages and the not-found page keep theirs, and the page's name still shows in the browser tab and search results.

### Changed
- The starting hero with the main heading is now called "Hero (main heading)" and is the one to start any page with, not only the home page. Claude follows the same rule when it builds a page.

## [2.49.0] - 2026-12-15

### Added
- Content width on the Design screen: set the widest the content may be on desktop, tablet and phone. Pages, the standard blocks, the block editor and Spectra blocks all use it. Every size starts at 1200px, the width pages already had, so existing sites look the same until you change one.

## [2.48.0] - 2026-12-14

### Changed
- Every BlueWorx screen now opens with one sub header, laid out like the one in Spectra Blocks: the screen's icon on the left, tabs with a purple line under the one you are on, and the theme version and a help icon on the right. The tabs are the BlueWorx screens next to this one in the menu, and the help icon opens the Guides. Nothing on the screens themselves moved, so the section lists, Guides topics and every saved setting work as before.
- Plugin check, Design System, Cookie consent, Tracking codes and Email logs now run edge to edge like the other BlueWorx screens, so the sub header stays in the same place as you move between tabs.

## [2.47.0] - 2026-12-14

### Changed
- Headers now come from Spectra Pro's header builder. The theme's own Header screen, its layout and photo settings and its drawn header are gone. With Spectra Pro active, the theme makes a Standard and a Bold header there once, built from blocks in the site's colours and fonts, and sets one as the default header when the site has none of its own.
- The footer is now one shared block section, made once from the theme's footer layout with the "Website by BlueWorx" credit, and shown on every page. The Footer screen is gone: edit the footer in the block editor (there is an "Edit footer" link in the toolbar when you view the site). The year, legal pages, social links and the logo for dark backgrounds still follow the site by themselves.
- Sites that updated keep what they had set on the old Header and Footer screens: the menus, the header button, the layouts and the credit on or off carry into the new header and footer. A header or footer a site has already built is never overwritten.
- The theme now needs WordPress 6.3 or newer, because the footer menu carries across as a block menu.

## [2.46.0] - 2026-12-14

### Added
- The caching standard is written down (docs/caching-standard.md) for Breeze, Object Cache Pro, Cloudways Varnish and the theme's own guest page cache, and the theme applies it. It is applied again, once, on sites that already had the first version of the standard.
- Breeze never keeps the SureCart checkout, cart, account and order pages. The theme adds them to Breeze's never-cache list, by full address, so a look-alike such as /checkout-guide/ stays cached, and puts them back, and the "nothing cached for anyone signed in" rule, if somebody removes them in Breeze. New SureCart pages and new roles are picked up the same way.
- A page that holds a SureForms form, a LatePoint booking form, or a SureCart checkout or account block is never kept by Breeze, Cloudways Varnish or the theme's guest page cache, wherever the form was placed. A kept copy holds a security token that stops working, so the form would fail for the next visitor.
- The Cache page says whether Object Cache Pro is running, which is all that matters now that Cloudways installs and licenses it, and names any recommended setting the server leaves out of wp-config.php.

### Changed
- Object Cache Pro counts as working whenever it is serving the object cache, even when its licence is not in wp-config.php. The messages now point to Cloudways instead of asking for a licence token.

## [2.45.1] - 2026-12-14

### Fixed
- The Plugin check browser test no longer fails at random. The test site still downloaded the real approved-plugins list from GitHub on the first admin screen and on every "Check again", so a slow GitHub added up to five seconds to those pages and the test ran out of time. The test site now answers that download itself. The theme is unchanged.

## [2.45.0] - 2026-12-14

### Added
- The design system page now opens inside the BlueWorx admin, with the sidebar and top bar around it, instead of as a page of its own. "View design system" on the Design screen goes there.
- Plugins and themes have "Enable auto-updates" switched on by themselves, and so does anything installed later. Turning it off for one by hand sticks. A site that already had its own auto-update choices keeps them: only plugins and themes installed from now on are switched on. A plugin deleted and installed again counts as new.
- Translation and the Google speed check each have a page of their own, with their own Save button. Their settings are kept as they were. They are still switched on and off from BlueWorx > Enhancements, which now has a button to each page.
- Support access, Connect Claude, Tracking codes, Translation, Email logs and the Google speed check each have their own row in the admin menu instead of sitting under BlueWorx or Theme. The Claude changelog is opened from the Connect Claude page.
- Plugin check lists SureRank and SureForms Pro. SureRank can be installed from the screen; SureForms Pro, being paid, still says "Install by hand".

## [2.44.0] - 2026-12-14

### Added
- The Site Icon now follows the design: until you set one under Settings > General, the Small mark from the Design screen is used as the browser tab icon, the phone home-screen icon and wherever else the site icon shows. An icon you set yourself always wins.
- The BlueWorx block at the top left of the admin is now a link back to the dashboard.

### Fixed
- The "Open Plugin check" button no longer shows blue text on a blue button.
- The filter links above admin lists (All, Mine, Published, Drafts) have less padding and no longer show separators in mixed colours.
- A menu fly-out with more items than the window is tall, such as Commerce's, now fits under the top bar and scrolls, so every item can be reached.

## [2.43.0] - 2026-12-14

### Added
- Five starting sections to build a page from: Hero, Card grid, FAQs, Call to action and Logo strip (the Hero also comes in a front-page form that carries the page's main heading). They show in the block editor under "BlueWorx sections" in the pattern list, are made of standard blocks, and use the site's own colours, fonts and sizes from the Design screen.
- Claude can list the starting sections and add them to a page (two new Connect Claude tools, "list_sections" and "insert_section"), so a page starts from tested pieces instead of hand-written markup. Each addition is recorded in the Claude changelog.

## [2.42.0] - 2026-12-14

### Added
- One shared place for every saved key (Klaviyo, the SureCart webhook secret, single sign-on, PageSpeed and the product feed). A key set in wp-config.php always wins and cannot be changed or removed from the dashboard. Otherwise it is saved as a site setting that is not loaded on every page. Keys saved before keep working.
- The single sign-on client secret can now be set in wp-config.php with a BLUEWORX_SSO_CLIENT_SECRET line, like the other keys.
- Key boxes show only the last few characters of a saved key. Leave a box empty to keep the key, or tick the box to remove it. The single sign-on and PageSpeed screens now have the remove tick box too.
- Every delete an AI tool makes through a plugin's own abilities (SureCart, SureForms, LatePoint and the rest) now shows in the Claude changelog, with who, which session and what was deleted. A delete the plugin says did not happen is listed as failed, and only the id, slug and outcome of an answer are kept, never its free text. An answer that cannot be read is listed as failed.

### Removed
- The theme no longer switches on the MCP servers of SureForms, SureRank and LatePoint. Claude reaches the site through the Claude connection only. The abilities of those plugins stay available there, for administrators only. A LatePoint server that 2.38 or 2.39 switched on is left as it is: it does nothing without the MCP Adapter plugin, which is not approved.

## [2.41.0] - 2026-12-14

### Added
- Spectra Blocks now uses the site's design. A Spectra block set to "Main colour" (or any other site colour) changes when that colour changes on the Design screen, and looks the same in the editor as on the page.
- Spectra's colour, font and size lists show only the site's own: its ten colours, its Heading, Body and Label fonts, its text sizes and nine new spacing sizes that follow the Design screen. WordPress's own colours, gradients and sizes, and the "custom" choices, are hidden. Needs Site styles on.
- Spectra no longer loads fonts of its own (Inter, Cardo or any picked in its settings), so pages only load the site's fonts.
- Spectra's Global Styles can no longer add colours, fonts or variables of their own, and an import keeps only its non-colour, non-font parts. A Style Guide saved earlier no longer repaints the site's colours. Spectra's Advanced Gradient switches and free colour pickers are hidden in the editor. Colours and fonts come from the Design screen.

### Changed
- Saving the Design screen now clears WordPress's saved colour, font and size lists, so a persistent cache cannot keep showing the old colours.

## [2.40.1] - 2026-12-14

### Added
- A findings note from the first Spectra trial (docs/superpowers/findings/2026-12-13-spectra-trial.md): what the page lock lets through, which colours, fonts and sizes Spectra offers, whether pages saved by Claude get their styles, and how long a page took. Nothing changes in how the theme behaves.

## [2.40.0] - 2026-12-13

### Added
- A new "AI search for SureRank" switch under Enhancements > Content, on by default. On a site with SureRank, it turns on SureRank's AI search features (the llms.txt file, Markdown copies of pages, the AI Ready checks and Content Signals) the first time an administrator opens the dashboard, so ChatGPT and other AI tools can find and understand the site. It is done once, so switching them off inside SureRank sticks, and switching this switch off leaves SureRank alone. These features need SureRank Pro: the free SureRank only holds the switch.

## [2.39.0] - 2026-12-13

### Added
- The Design screen has a third font, the Label font, for labels and small text such as tags, numbers and captions. It uses the body font until you pick another.
- Two more colours on the Design screen: a Third colour and a Fourth colour, each with a light tint. Leave them empty and they are picked to go with the main colour. Both colours and both tints show in the block editor's colour list.
- JetBrains Mono, a monospace font, is now in the font lists. It loads from the site itself, like Sora and Inter.
- With Site styles on, the block editor's font picker offers the Heading, Body and Label fonts, and they follow the Design screen.

### Fixed
- "Get Pro" links are now hidden for the renamed Spectra plugin (Spectra Blocks and Spectra Blocks Pro) on the Plugins page, as they already were for the old Spectra.
- AI tools can use the renamed Spectra (Spectra Blocks and Spectra Blocks Pro) only when signed in as an administrator, as with the other approved plugins.

## [2.38.0] - 2026-12-12

### Added
- The admin menu has a new Features section, between Content and Site, holding every plugin's own screens: Commerce, Bookings, Forms Builder, SureRank, Clubhouse and the rest.
- Review requests, sale banners and "Upgrade to Pro" links from the approved plugins no longer show in the dashboard or on the Plugins page. Errors and update warnings still do. Switch: Enhancements > Appearance, "Hide plugin sales notices".
- Breeze is set to the BlueWorx standard the first time an administrator opens the dashboard: page cache on, nothing cached for anyone signed in, Varnish cleared along with it. The Cache page shows this, and what Object Cache Pro still needs (a licence token and Redis).
- The page and post editor no longer goes full-screen, so the admin menu stays on screen while editing.
- AI agents connected over MCP can use SureCart, SureForms, SureRank, SureCookie and LatePoint: their own MCP settings stay switched on. Administrators only.

### Fixed
- The Custom Content heading could disappear: core's hidden Links menu was taking it.

## [2.37.0] - 2026-12-12

### Changed
- The cookie banner now uses the site's own colours and fonts from the Design screen, instead of SureCookie's green.
- Accept All and Decline sit side by side and look the same, so saying no is as easy as saying yes. The extra "Only Essential" button is gone.
- The banner's message ends with a link to the cookies page (or the privacy policy if there is no cookies page).
- A "Cookie settings" link in the footer lets visitors change their answer at any time.
- The Cookie consent screen's "small button for changing cookie choices" did nothing, because only the paid SureCookie has that button. It is replaced by a choice of menu to add a Cookie settings link to, for sites that do not show the theme's footer.
- Sites that already have cookie consent on get these changes on their own after the update. Banner wording they have set is kept.

## [2.36.0] - 2026-12-12

### Added
- **The theme's Performance tab now has the same speed switches as the Labs plugin.** blueworx.io runs the theme, so it had only the two cache switches until now. Twelve switches are added, each with the same default as the plugin and its own settings where it has any: turn away scanner bots, slow down visitors asking for missing pages, keep crawlers off cart, checkout and filtered shop pages, let the server keep pages for signed-out visitors, no cart checks for visitors who cannot buy, pause SureRank broken-link checks, ask heavy crawlers to slow down, weekly clear-out of old store jobs, slow-page log, weekly speed report, Google speed checks, and collect speed checks from other sites.
- The page cache is now also cleared when a comment is approved or a widget changes, so pages the server keeps for signed-out visitors never show an old comment or widget.
- **A check that stops the theme falling behind the plugin.** `npm run check:features` (and a test in the suite) compares the theme's feature list with the plugin's main branch and fails, naming each feature that is in the plugin and missing from the theme, or on by default in one and off in the other. Features only in the theme are fine and need no listing. Deliberate differences are written down, with the reason, in `feature-sync-allowed.json`.
- Notes on the Google speed checks are in `docs/pagespeed.md`, and the check is explained in `docs/feature-sync.md`.

### Changed
- Switching the theme off now also stops the weekly clear-out and weekly speed report.
- The single sign-on code answers "is this a sign-in request" in one place, as the plugin does, so scanner-bot protection never turns a sign-in away.
- The crawler rules for cart, checkout and account pages now only apply where there is a store, and only to its own pages, so an ordinary page at /cart is still found by search engines.
- Pages the server keeps for signed-out visitors are cleared when a scheduled post goes live.
- Speed results are only sent to the collector with a key typed for that address (changing the address drops the saved key), over the safe web request, and a collector on plain permalinks is found even when the first address answers with something else.
- Switching the theme off also stops the Google speed check and the collector digest.
- A page that goes from published to draft, private or pending is now cleared from the page cache at once, so signed-out visitors stop seeing it.
- A page that sets a cookie while it is built, and a visitor with WooCommerce's "recently viewed" cookie, are never given the shared page-cache header.
- A saved collector key is only ever sent to the address it was saved for, including when the address is set in wp-config.php. A host that blocks /wp-json/ with a plain 403 no longer stops the report reaching the plain-permalink address, and the collector now says "stored" only when the report was really saved.
- Turning the Google speed checks off now drops a round that was part-way through, so it cannot come back later with an old page list.
- The slow-page log no longer raises a warning for a query argument sent in capitals.
- A saved collector key is checked against the address in force every time, wherever that address is set, so taking a wp-config.php address away never sends the key somewhere else.
- An answer from Google that arrives after the checks were switched off, or the round replaced, is thrown away: nothing is saved, booked or sent.
- The weekly clear-out of old jobs now removes only the jobs WooCommerce names for itself (its analytics imports, database updates, webhook deliveries, order sync, order and session clean-ups, and the batch jobs for its own processors), never another plugin's job history or failure logs, such as WooCommerce Subscriptions renewals or a plugin's own batch processor. A site can add to or empty the list with the `blueworx_cleanup_hook_prefixes` and `blueworx_cleanup_groups` filters; emptied, nothing is removed.
- Pages are never kept for signed-out visitors on a site that is showing WooCommerce's "Recently Viewed Products" widget, whose content comes from a cookie the server's cache is not told about. A leftover widget entry from a plugin that is switched off does not count.
- A collector key is only ever sent to the address it was typed with. A key saved by the Labs plugin has no such record, and which address it was meant for cannot be known, so it is not sent until it is typed again; the Performance tab says so. A key in wp-config.php with an address only on the settings screen says the file needs an address too, and the address box keeps showing the saved address so saving the tab never wipes it.
- The feature-list check reads the list the way PHP does, so no comment, quote style or comment mark inside a feature's text can hide a feature, and an entry whose name is not plain text stops it, named. It asks GitHub up to three times before giving up.
- A Google check cancelled while Google was answering is now reliably thrown away even when the server had kept an older copy of the settings.
- The page-keeping setting now says it needs a page cache that passes visitors with a sign-in or cart cookie straight through, as Cloudways does.

## [2.35.0] - 2026-12-12

Brings across the Connect Claude changes from the plugin's 1.108.0 to 1.110.0, as they are there.

### Added
- **Claude changelog** (BlueWorx > Claude changelog, under Connect Claude). Every add, edit and delete made through the Claude connection is recorded for good: who made it (the administrator who approved the connection), which session (each approval is its own session), when, what it changed (the record before and after), and whether it worked. A change that was refused or failed is recorded too, with the reason.
  - The screen lists records newest first, 25 to a page, and can be filtered by person, by session and by worked or failed. "Before and after" on a row shows only the fields that changed.
  - Covers pages, posts and other content, categories and tags, Forge tasks and any other change made through Forge's own routes, and every site-wide change below. Reading is not recorded.
  - Passwords, keys and tokens inside a record are hidden, and a very large record is shortened.
  - The short "Recent changes by Claude" list on the Connect Claude screen stays as it was. The record is kept in its own database table.
- **Connect Claude can now change the whole site, for administrators only.** Two new tools, `list_site_routes` and `site_request`, let Claude find and call any route the site answers, as the administrator who approved the connection: SureCart's products, prices, coupons, store settings and other store records, the site's own settings, content of any kind, and the settings other plugins keep on their own screens.
  - The site's own permission checks and validation apply to every call. Anyone who is not an administrator is refused on every call, not only when connecting.
  - It needs fresh consent: the approval screen says site-wide changes are part of it, and only that form can grant it. A connection approved before this update stays content only (and the Connect Claude screen marks it) until it is disconnected and connected again.
  - Closed for good: installing, switching on or deleting plugins and themes, creating or changing users, application passwords, the batch route and the block directory. Forge keeps its own tools. Nothing can be added to or deleted from the media library; a media item's details can still be edited.
  - A plugin's own error wording is not passed on (it could hold a key): Claude gets the code, the status and the names of the fields refused. Anything that looks like a key, token or password is left out of what Claude sees.
  - A refused change is always reported and recorded as refused, and a change that was made is reported as made.
- The Connect Claude screen, the Enhancements description, the Claude instructions and `docs/mcp-setup-guide.md` now say what Claude can and cannot do.

### Fixed
- Connect Claude no longer shows a plugin's key, token, secret or password: routes that exist to hand one out (such as Akismet's key) are closed, and an answer that is a bare value is left out because it cannot be checked.
- The Claude changelog keeps the earlier draft or autosave as "before" when an autosave overwrites it, and reads a page's saved source, so a change to block markup shows up.
- A change refused because the connection is content only is recorded in the changelog as a failed change.
- Connect Claude: a field named like a licence, access, activation, consumer or client key is hidden from Claude and kept out of the changelog, by one shared test.
- Connect Claude: another plugin's customer, member or user routes cannot be written to (they make WordPress users), and a body that fetches a file from an address (a product image, for one) is refused.
- Connect Claude: when a site filter turns the reply to a change that was made into an error, the change is reported as made, with the reply left out, so it is not repeated.
- Connect Claude: a field named like a signature is hidden too (a payment gateway's API signature). A change whose reply was left out still names the record it made or changed in the changelog. A file address is refused in the query as well as the body, but an image that names a library attachment by id is let through. A template called "members" or "customers" can be edited. On a network, shop orders are not written to, since an order can give an existing user a role on the site.
- Connect Claude: an image is reused without its address being checked only when it names a library attachment inside an image or gallery field, not when any record has an id. When a reply is left out the record's id is kept for the changelog only and is no longer given to Claude (nor on a read). A shop order note can still be added on a network.
- Connect Claude: an image id only excuses its address when it really is a library attachment. The saved record's id is kept for the changelog even when a site filter empties the reply or takes the id out of it. On a network only adding a shop order note is open; changing or deleting a note is not.
- Connect Claude: an image named by its library id may only carry that image's own address; any other address is refused, in case a plugin downloads it. The changelog always names the record by the id that was saved, and after an autosave it reads the saved autosave again, so a reply that was left out or cut short no longer shows its content as removed.
- Listing a plugin's routes works on WordPress 5.0 to 5.3, which ignore the namespace.

### Changed
- The content and category tools still leave SureCart's own product, collection and form records and its checkout, shop and account pages alone, but their refusal now points to `site_request` instead of saying SureCart can only be read.

## [2.34.0] - 2026-12-12

### Added
- BlueWorx > Plugin check now lists the approved plugins a site doesn't have. Tick the ones it needs and press Install selected to install and switch them on. Paid plugins and our own are marked "Install by hand".
- Hello Dolly, the sample plugin that comes with WordPress, is now removed automatically unless it is switched on.
- Plugin check now approves every plugin of ours (named blueworx-...), as the approved list says. Clubhouse V1 is still flagged.

## [2.33.1] - 2026-12-12

### Changed
- Checked on WordPress 7.2: the full test suite passes, so the theme now says it is tested up to 7.2. Nothing else changes.

## [2.33.0] - 2026-12-09

### Added
- New switch under Enhancements > Notifications & Cleanup: "Password reset admin emails stopped". When it is on, the site admin no longer gets a "Password Changed" email each time someone resets their password. The reset link email the person needs is not touched. On by default.

## [2.32.2] - 2026-12-09

### Fixed
- A grid of cards inside a stacked group is now only as tall as its cards. It could grow hundreds of pixels taller, with every card stretched to match.
- Full-width sections no longer make the page scroll sideways on Windows.

## [2.32.1] - 2026-12-09

### Fixed
- Blocks set to wide width on a page are now wider than the text, as they should be. They were held to the text column, so a page built from blocks could only ever be 720px wide.

## [2.32.0] - 2026-12-08

### Added
- New Theme > Header and Theme > Footer screens. Pick the layout, the menu, a header button (such as Book now) and whether the footer shows "Website by BlueWorx".
- A bold header layout: logo on the left, the menu in capitals on the right, dropdown arrows, and dropdowns that show each page's description. It can sit see-through over the photo at the top of the home page.
- A big logo footer layout: the logo for dark backgrounds shown large on a dark band, with the copyright and credit underneath.
- Every site keeps the standard header and footer until someone picks a new layout.

### Fixed
- The phone menu button no longer sits inside a padded, bordered box.

## [2.31.1] - 2026-12-08

### Fixed
- Klaviyo now accepts newer private keys, which have a second underscore part way through, and ignores spaces or hidden characters picked up when copying a key.

## [2.31.0] - 2026-12-02

### Changed
- Merge accounts now handles two accounts that each have their own SureCart customer, when only one of those customers has purchases, orders or subscriptions. The account you keep takes over the customer that holds them, the empty customer is let go, and the SureCart customer's email becomes the kept email. When both customers have purchases, the merge is still refused, now saying so in plain words. The preview names the customer that is kept. A customer with store credit counts as having something, the let-go customer gives up its email so the kept one can take it, and the spare is not deleted until SureCart has taken the new email. If SureCart is switched off and a customer's email would need to change, the merge stops before changing anything until SureCart is back on.

## [2.30.3] - 2026-12-01

### Changed
- Updated the page lock to the foundation's version 1.0.9. Pages lock the same way; the lock now reads hand-written HTML, SVG pictures and maths the way a browser does, so text beside them stays editable and nothing extra can slip into a locked section.

## [2.30.2] - 2026-11-26

### Changed
- Updated the page lock to the foundation's version 1.0.1. Pages lock the same
  way for client logins.
- The automatic checks on each change now use Foundation 1.26.0, which also
  checks that the page lock copy is up to date. Nothing changes on the site.

## [2.30.1] - 2026-11-19

### Fixed
- On WordPress 7.2, the role tick boxes on the Add User screen stretched into
  wide bars. They stay normal tick boxes now.

## [2.30.0] - 2026-11-19

### Changed
- **Every new page is locked.** A page is locked as soon as it's made, so
  clients and Claude can change its words, images and links but not add, move
  or remove sections. Pages that already exist are left as they are, and an
  administrator can still lock or unlock any page.
- **A simpler editor for clients on locked pages.** They see only the site's
  own sections, with no code view and no add-block button, and the list of
  sections opens on the left so they can jump straight to one.
- The page lock now comes from the shared BlueWorx foundation, so it works the
  same on every site.

## [2.29.1] - 2026-11-18

### Fixed
- **The order confirmation page shows the order.** After paying, buyers saw
  an empty box where their order should be, because the page SureCart makes
  holds an empty block. The theme now fills that block with SureCart's order
  summary, totals and dashboard button, on existing pages as well as new ones.
  A confirmation block a site has filled in itself is left alone.
- **Plans shows the customer's subscriptions.** The Plans screen in the
  customer dashboard said "You don't have any subscriptions" to customers who
  have one, and on a phone the Billing screen's orders and invoices were empty.
  Each of SureCart's lists now loads wherever it appears.

## [2.29.0] - 2026-11-18

### Added
- **Claude can reach all of Forge again.** An administrator who has connected
  Claude can read and change any part of Forge, not just projects, tasks and
  capacity: the standup, reminders, triage checks and the rest. Forge's own
  checks apply, installing Forge updates stays out of reach, and changes made
  this way appear under Recent changes by Claude. This was in the plugin's
  1.100.0 but was missed when Connect Claude moved into the theme.

## [2.28.0] - 2026-11-10

### Added
- **Email log.** A new function under Notifications & Cleanup keeps a record of
  every email the site sends: who it went to, the subject, whether the mailer
  accepted it, and what the mailer said if not. The list lives under Theme as
  Email logs, filters by text, status and date, and each row opens the full
  message on a page of its own in a new tab. Thirty days are kept. Off until
  switched on.
- **Emails are sent in the site's name.** The sender shows the site title
  instead of "WordPress". A plugin that sets its own sender name is left alone.

## [2.27.3] - 2026-11-10

### Fixed
- **The design system page keeps its styles on every site.** On a site whose
  own plugin owns the look and clears out other stylesheets (Brodfest), the
  page arrived as bare text and swatches. Its styles now always load.

## [2.27.2] - 2026-11-10

### Fixed
- **"Get New Password" no longer lands on a 404.** On hosts that answer every
  .php address themselves, sending a password-reset or sign-up form from the
  custom login page showed the host's 404 instead of the "check your email"
  stop. The email was always sent; the stop now shows as well.

## [2.27.1] - 2026-11-10

### Fixed
- **The privacy policy is always listed as a Legal page.** A site that had
  chosen its privacy page before the theme arrived saw it with no Source in
  the Pages list, and it could be deleted. It now reads "Legal page" like the
  cookies and terms pages, and is protected the same way.

## [2.27.0] - 2026-11-10

### Added
- **The sign-in page matches checkout.** A signed-out visitor who opens the
  customer dashboard now sees SureCart's sign-in form inside the same header
  and footer as the checkout and thank-you pages: the site's logo, "Sign in",
  a way back to the site, and the legal links.

### Fixed
- **The thank-you page uses the checkout's header**, as it already did in the
  plugin: the site's logo and "Thank you", with "Back to the site" on the
  right. The checkout title also keeps its size on Elementor sites.

## [2.26.1] - 2026-11-10

### Fixed
- **The customer dashboard now shows the shop's own sign-in.** With Store pages
  on, a signed-out visitor who opened the dashboard was sent to the WordPress
  login instead. They now stay on the page and see SureCart's sign-in form.
  Sites with Store pages off are unchanged.

## [2.26.0] - 2026-11-09

### Added
- **Export users to Excel.** An Export link at the bottom of the Users menu
  downloads every user as a spreadsheet: their account details plus any extra
  profile fields your plugins have added. Administrators only, and passwords
  and sign-in details are never included. Switch it off under Enhancements if
  you don't want it.

## [2.25.0] - 2026-11-09

### Added
- **Basic SEO, built in.** Switch on Basic SEO under Enhancements and set a
  site name, a default description and a default share image on Theme > SEO.
  Every page then shows a proper title, description and image in search
  results and when it is shared, using the page's own excerpt and featured
  image where it has them. If SureRank or another SEO plugin is active, the
  theme steps back so nothing is written twice. Off by default.

## [2.24.0] - 2026-11-09

### Added
- **A Theme menu.** A new Theme row sits directly below BlueWorx and holds
  the screens that shape the site itself.

### Changed
- **Design and Cache have moved to the Theme menu.** Design is now called
  Design System. Existing links and bookmarks to both screens still work,
  and the Cache switch stays on Enhancements.

## [2.23.2] - 2026-11-08

### Fixed
- **Every sign-in screen in the site's look.** The "check your email" stop
  after a password reset or a registration now has its own heading instead
  of "Welcome Back". Lost password, a bad reset link, registration (open or
  closed), signed out and check-your-email are all checked by a test, so
  none can fall back to the plain WordPress screen unnoticed.

## [2.23.1] - 2026-11-08

### Changed
- **The shared admin design system is up to date.** The theme's copy now
  matches the foundation's (v1.22.0), and the check that keeps it matching
  blocks a change again instead of only warning.

## [2.23.0] - 2026-11-08

### Changed
- **Klaviyo's site script waits for cookie consent.** With Cookie consent on,
  Klaviyo's script and the page's calls to it are held back until the
  visitor agrees to marketing cookies, start the moment they do with no
  reload, and stop, with Klaviyo's cookie cleared, if they withdraw.
  Sending from the site itself (forms, the store, website users) is not
  affected: that rests on the consent given on the form or at checkout.

## [2.22.0] - 2026-11-08

### Added
- **Cookie consent, through SureCookie.** A new Cookie consent switch under
  Enhancements, Analytics & Tracking. Switching it on installs the free
  SureCookie plugin from wordpress.org, switches it on and sets it up the
  house way: ask first, block tracking until the visitor agrees, keep a
  consent log, scanner off, banner linking to the cookies and privacy pages.
  SureCookie's own menu is taken away; a Cookie consent screen here holds
  the banner's heading and message, where it sits, and whether a small
  button lets visitors change their mind. If the install cannot happen, the
  screen says why and offers the manual route. Tag Manager and Analytics
  now wait for analytics consent and the Meta pixel for marketing consent,
  and each starts the moment the visitor agrees, with no reload. Switching
  it off deactivates SureCookie and the codes load as before.

## [2.21.0] - 2026-11-08

### Added
- **Legal pages and a proper not-found page.** Every site gets a privacy
  policy, a cookies page and terms and conditions: ordinary pages, on a new
  Legal page template with the date they last changed, with starter text
  that names the site. A new site gets them published, so its footer is
  complete from the first day; a site that already ran the theme gets them
  as drafts to read and publish. The cookies page lists the cookies the site
  actually sets, including the tracking codes and Klaviyo when they are on,
  and plugins can add theirs. A missing address now gets a page that says
  so, with a search box and the way home.

## [2.20.0] - 2026-11-08

### Changed
- **"View as" now changes the role other plugins see.** Previewing a role
  used to change only what you were allowed to do, so shop, membership and
  club plugins that check the role by name still showed you the admin
  version. Now they show what that member sees. Your account is never
  changed: saving your profile, or a plugin updating you mid-preview, cannot
  leave you on the previewed role, and ending the preview, or just closing
  the tab, leaves you exactly as you were. Website users mid-preview are not
  sent to Klaviyo as members.

## [2.19.0] - 2026-11-08

### Added
- **Blog and post pages.** With Site styles on, the theme draws the list of
  posts, category, tag, date and author pages, search results and single
  posts: cards with the picture, date and excerpt, a by-line with the date,
  author and categories, tags, previous and next links, and page numbers
  under a long list. Headings drop WordPress's "Category:" prefix, and an
  empty search says so. All inside the header and footer, in the site's
  design.

## [2.18.0] - 2026-11-08

### Added
- **A Plugin check under the BlueWorx menu.** It lists every installed
  plugin and marks each one Approved or Not approved against the BlueWorx
  approved list, which the site fetches once a day. While any plugin is not
  on the list, a notice on every admin screen links to the check. Nothing is
  ever deactivated or removed. Clubhouse V1 is not on the list, so it is
  flagged on a theme site.

## [2.17.1] - 2026-11-08

### Fixed
- **Saving Enhancements clears the cache.** Saving the Enhancements screen,
  including the feature switches, Site styles and the translation widget
  settings, now clears the site's page cache straight away, the way the
  Design and Tracking codes screens already did. Visitors see the change as
  soon as it is saved, and the Cache screen shows "Enhancements" as the last
  refresh.

## [2.17.0] - 2026-11-08

### Added
- **A header and footer on every public page.** With Site styles on, every
  page the theme draws gets the same header, with the site's logo or name,
  the header menu and a menu button on phones, and the same footer, with the
  footer menu, the social links from the Design screen, the privacy policy
  and the copyright line. Set the menus under Appearance, Menus; until then
  the site's pages stand in. Both take their colours, fonts and spacing from
  the site's design system. A plugin that draws its own header and footer
  turns the theme's off with the blueworx_site_frame filter, and adds a
  button to the header with blueworx_header_actions. Sites that had the
  theme before, with Site styles off, see no change.

## [2.16.0] - 2026-11-08

### Added
- **A product feed for Klaviyo.** The Klaviyo screen shows a feed address,
  with a secret in it, that lists every published SureCart product the way
  Klaviyo's catalogue import expects: name, link, image, description, price,
  currency and stock. Paste it into Klaviyo under Content, Products, and
  emails can show real products with live prices and recommend them. Built
  in the background, rebuilt every hour and when a product is saved, so a
  fetch never slows the store. "Make a new address" stops the old one.

## [2.15.0] - 2026-11-08

### Added
- **Any page can send a Klaviyo event when viewed.** A Klaviyo panel in the
  editor's sidebar, on every page, post and public post type: tick the box,
  name the event, and every view by a visitor Klaviyo knows reaches their
  profile as that event, with the page's title and address. For thank-you,
  landing and pricing pages. Sent by the site script, so administrators are
  never counted and the same consent rules apply.

## [2.14.0] - 2026-11-08

### Added
- **An email when Klaviyo sending goes wrong.** A send that fails for good
  is emailed to the site's admin email, or an address set on the Klaviyo
  screen, with the reason and a link to the log: one email an hour at most,
  listing everything that failed in it. A private key Klaviyo refuses is
  emailed once, and not again until a key has worked. The Klaviyo screen now
  shows when the last send went through.

## [2.13.0] - 2026-11-08

### Added
- **Website accounts reach Klaviyo.** Everyone with an account is kept up to
  date in Klaviyo as they register, sign in or change role: name, site role,
  join date and last sign-in, plus a Created Account event for a new
  account, so a welcome flow can run for people who never buy anything.
  Administrators and support roles are never sent, and nobody is added to a
  list. A button on the Klaviyo screen sends every existing account once, in
  small batches, for a site switching Klaviyo on with users already in place.

## [2.12.0] - 2026-11-08

### Added
- **Abandoned checkouts reach Klaviyo.** On a SureCart site, the moment a
  customer at the checkout has given an email, Klaviyo gets Started Checkout
  with the items, the total and a link back to the checkout, so its
  abandoned-cart emails can run. A changed cart sends it again with the new
  contents; the same cart saved again is sent once. Test checkouts stay out
  until the store box asks for them.

## [2.11.0] - 2026-11-08

### Added
- **The store sends to Klaviyo.** On a SureCart site, add the webhook address
  shown on BlueWorx, Klaviyo to the SureCart dashboard with its signing
  secret, and every order and subscription reaches Klaviyo: Placed Order,
  Started Subscription, Subscription Renewed, Payment Failed, Subscription
  Cancelled, Plan Changed and Refunded, each with the product, price, dates
  and IDs in the store's own currency. Customers who tick the marketing box at
  checkout join the Members list; unticked never does. Each event reaches
  Klaviyo once however many times SureCart retries, and a wrong secret refuses
  every delivery and says so on the screen.

## [2.10.0] - 2026-11-08

### Added
- **Any form can feed Klaviyo.** On BlueWorx, Klaviyo, add a form connection:
  which form (an Elementor form by name, a SureForms form by ID, or any HTML
  form by the id on its tag), which Klaviyo list, the consent wording shown
  beside the button, and a short source tag. Each sign-up is identified by
  email, recorded as Submitted Form, and subscribed to the list when they
  agreed. A form with a marketing tick box respects it: unticked is never
  subscribed. Fields are found by their labels, so a form can change without
  breaking the connection.

## [2.9.0] - 2026-11-08

### Added
- **Klaviyo sees your visitors.** With the public API key saved, Klaviyo's
  own script is on every public page, so Klaviyo knows who is active on the
  site and its sign-up forms and pop-ups work. People who are signed in are
  identified by email, and a SureCart product page sends Viewed Product with
  the product's name, price and picture. Administrators are never tracked.
  Until cookie consent arrives (#4), the script loads for every visitor, the
  same as the tracking codes.

## [2.8.0] - 2026-11-08

### Added
- **Klaviyo connection.** Connect a site to its Klaviyo account from BlueWorx,
  Klaviyo: paste the account's keys, press Save and test connection, and the
  screen names the lists it can see. Everything sent to Klaviyo goes through a
  queue, so a form or a checkout never waits for Klaviyo, and a Klaviyo that is
  down is retried for six hours. A log keeps the last 100 sends. Nothing sends
  yet on its own: visitor tracking, forms and the store each arrive in their
  own update, and a plugin built for the site can send through the connection
  now (see docs/klaviyo-api.md). Off by default under Enhancements, Analytics
  & Tracking.

## [2.7.0] - 2026-11-07

### Added
- **Locked pages.** An administrator can lock a page from the editor's
  sidebar. Clients can then change its words and images but not add, move or
  remove blocks, in the editor or through a connected tool, and only an
  administrator can unlock it. Locked pages are marked in the Pages list. On
  by default under Enhancements, Content.

## [2.6.0] - 2026-11-07

### Added
- **Pages built from standard blocks use the site's design.** Buttons,
  columns, bands with a background, covers, quotes, separators, tables and
  media-and-text blocks all take the site's colours, fonts, spacing and
  corners, and look the same in the editor as on the live page. Wide and full
  width are offered when editing. Needs Site styles on; sites that had the
  theme before 2.1.0 keep it off until you choose, so nothing changes on
  update.

### Fixed
- **Buttons take the site's main colour.** WordPress's own dark grey button
  colour was winning over the site's; it now follows the design, in the
  editor and on the page.

## [2.5.0] - 2026-11-02

### Changed
- **Merge users is quicker to use.** Results show as you type, with no page
  reload, and the search icon sits inside the box. Picking an account shows
  both side by side, and you choose which one to keep from there.

## [2.4.0] - 2026-11-01

### Added
- **Merge users.** Turn two accounts for the same person into one from the
  Users list. Profile details, posts, comments, roles, SureCart purchases and
  LearnDash courses move to the account you keep, and the other is deleted.
  Off until you switch it on under Enhancements. Nobody is emailed.

## [2.3.1] - 2026-10-31

### Fixed
- **The login page no longer shows errors before you sign in.** "The username
  field is empty" appeared as soon as the page opened.
- **Edit Menu is readable again.** Each menu item sits on one line with its
  arrows, instead of being spread down the card.

## [2.3.0] - 2026-10-28

### Added
- **Download the design system.** One button, on the Design screen and the
  design system page, gives a zip of the site's colours, fonts, logos and
  named styles, with a short read-me, ready for designers and other tools.

## [2.2.0] - 2026-10-28

### Added
- **See the whole design system on one page.** BlueWorx › Design › View
  design system shows every colour, font, size, button and block as the site
  draws them, with a readability score for every text pairing and the named
  styles ready to copy. Only people who can change the design can open it.

## [2.1.0] - 2026-10-27

### Added
- **Every site has its own design system.** Our team sets the colours, fonts,
  sizes, spacing, corners, buttons, logos and social links once on BlueWorx ›
  Design, and public pages, the editor and our plugins all use them. Shades
  are worked out from the brand colour so text stays readable, and any colour
  pair that is hard to read is flagged.
- **Plugins can offer ready-made looks and fonts** on the Design screen.
  Clubhouse V2's skins will arrive this way.
- **Site styles**, a new switch under Enhancements › Appearance, styles
  headings, text, buttons, forms, tables, FAQs and images from the design
  system. It is on for new sites. Sites that already had the theme keep their
  current look until it is switched on.

## [2.0.3] - 2026-10-27

### Changed
- **Checks on a change now run faster.** The theme uses the newest shared test
  setup, which keeps the test browser between runs and adds more test machines
  as the tests grow. Nothing changes on a site.

## [2.0.2] - 2026-10-26

### Fixed
- **Claude can now see when Forge work was added.** Each task shows the day it
  was added and last changed, and Claude can list work added before a date,
  oldest first, to find items that have sat too long.
- **Claude can make the client a Forge task's reviewer.** Before, it could only
  pick a staff member.
- **Claude now sees who did a Forge chore or reminder, and how long it took.**
  These showed no person and no hours, so audits couldn't count the time.

## [2.0.1] - 2026-10-25

### Changed
- **The theme is now called BlueWorx Enhance**, and its zip and folder are
  `blueworx-labs-wordpress-theme`. A site that installed 2.0.0 keeps its
  existing folder when it updates.

## [2.0.0] - 2026-10-24

### Changed
- **The Labs plugin is now a theme.** Everything the plugin does comes with
  it: the admin look, security and sign-in, support access, guest viewers,
  single sign-on, roles and View as, the shop and member area, guides,
  tracking codes, translation, cache and media tools, and the Claude
  connection. It updates itself from GitHub releases, like the plugin did.
- **Settings carry across.** A site moved from the plugin keeps its settings,
  roles and Claude connection. Activate the theme first, then switch the
  plugin off (1.96.4 or later) and its guest viewers and support key carry
  across too. The plugin can then be deleted.
- **Only administrators can change theme**, so a client can't switch the
  BlueWorx base off by accident. Other roles get the ability back if the site
  moves to another theme.
- **Support and guest viewer accounts are only powerful while the theme
  runs.** Anywhere it isn't running, such as after a theme change made from
  the Customizer or the theme being deleted, they can sign in and nothing
  more.
- **Switching to another theme removes the guest viewer and support
  accounts**, and ends any live support key, as deactivating the plugin did.

### Added
- **Client plugins can wait for the theme.** Plugins load before the theme, so
  plugins such as Clubhouse can now wait for the `blueworx_theme_ready` signal
  before using it.
- **Works as the default theme on a network.** Each new site sets itself up on
  its first visit.
- **The theme stays switched off next to the plugin.** While the 1.x plugin is
  active on the same site, the theme does nothing and shows a notice asking for
  the plugin to be switched off. The plugin keeps getting fixes on 1.x, and
  existing sites stay on it until they are moved across.

### Removed
- **Nothing is cleared out when the theme is deleted.** Themes get no
  uninstall step. Any support or guest accounts left behind can sign in and
  nothing more.
