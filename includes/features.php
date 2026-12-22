<?php
/**
 * Feature registry and per-feature on/off gate.
 *
 * Single source of truth for which enhancement functions exist, how they are
 * grouped on the settings page, and whether each is enabled. Every feature
 * defaults to on: an absent option is treated as enabled, so a fresh install
 * behaves exactly as before this settings page existed.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gets the ordered settings sections.
 *
 * @return array Section labels keyed by section id, in display order.
 */
function blueworx_get_feature_sections() {
	return array(
		'security'      => __( 'Security & Access', 'blueworx-labs-wordpress' ),
		'content'       => __( 'Content', 'blueworx-labs-wordpress' ),
		'tracking'      => __( 'Analytics & Tracking', 'blueworx-labs-wordpress' ),
		'media'         => __( 'Media', 'blueworx-labs-wordpress' ),
		'translation'   => __( 'Translation', 'blueworx-labs-wordpress' ),
		'notifications' => __( 'Notifications & Cleanup', 'blueworx-labs-wordpress' ),
		'performance'   => __( 'Performance', 'blueworx-labs-wordpress' ),
		'admin_menu'    => __( 'Admin Menu', 'blueworx-labs-wordpress' ),
		'appearance'    => __( 'Appearance', 'blueworx-labs-wordpress' ),
		'store'         => __( 'Store', 'blueworx-labs-wordpress' ),
	);
}

/**
 * Gets the feature registry.
 *
 * Each definition may carry a 'default' of '1' or '0'. It is what a site gets
 * when the option has never been written, which is the only thing that decides
 * how an existing install behaves after an update. '1' is assumed when absent,
 * because that was the registry's only behaviour before this key existed and
 * every feature registered then relies on it.
 *
 * Use '0' for anything that changes URLs, opens network surface, or hands out a
 * capability. Those must be an explicit decision by a site owner, never
 * something an update switches on underneath them.
 *
 * 'guide' => false keeps a feature off the Guides page. Use it for anything a
 * client never touches — the Guides page is for the people using the site,
 * and the Enhancements screen already describes every feature to whoever
 * configures it.
 *
 * @return array Feature definitions keyed by feature key, in display order.
 */
function blueworx_get_feature_definitions() {
	return array(
		'login'                 => array(
			'label'       => __( 'Custom login and protection', 'blueworx-labs-wordpress' ),
			'description' => __( 'Moves login to a custom URL and blocks the default WordPress login and admin paths.', 'blueworx-labs-wordpress' ),
			'section'     => 'security',
			'detail'      => 'login',
		),
		'site_protection'       => array(
			'label'       => __( 'Site protection', 'blueworx-labs-wordpress' ),
			'description' => __( 'Only lets logged-in users with selected roles view the frontend or backend.', 'blueworx-labs-wordpress' ),
			'section'     => 'security',
			'detail'      => 'site_protection',
		),
		'sso'                   => array(
			'label'       => __( 'Single sign-on', 'blueworx-labs-wordpress' ),
			'description' => __( 'Lets people sign in with an external identity provider using OpenID Connect.', 'blueworx-labs-wordpress' ),
			'section'     => 'security',
			'detail'      => 'sso',
			'default'     => '0',
		),
		'support_access'        => array(
			'label'       => __( 'BlueWorx support access', 'blueworx-labs-wordpress' ),
			'description' => __( 'Lets BlueWorx open a read-only support session with one key, for a 24-hour window you control. No access is possible until you generate a key and switch the window on.', 'blueworx-labs-wordpress' ),
			'section'     => 'security',
			'detail'      => 'support_access',
		),
		'external_access'       => array(
			'label'       => __( 'External viewer access', 'blueworx-labs-wordpress' ),
			'description' => __( 'Lets you invite somebody to look round the backend without being able to change anything. Each person gets their own sign-in, which they set themselves, and their access ends on a date you choose.', 'blueworx-labs-wordpress' ),
			'section'     => 'security',
			// No detail panel: the dedicated External access screen owns the
			// invite form, so this row stays a plain switch.
			'detail'      => null,
			'default'     => '0',
		),
		'mcp'                   => array(
			'label'       => __( 'Connect Claude', 'blueworx-labs-wordpress' ),
			'description' => __( 'Lets an administrator connect Claude to this site, so Claude can read and change pages, posts, other content, the site\'s settings, SureCart and the settings other plugins keep. Each connection is approved on this site and can be cut off at any time, and every change is recorded in the Claude changelog. Files, installing plugins and themes, and users stay out of reach.', 'blueworx-labs-wordpress' ),
			'section'     => 'security',
			'detail'      => 'mcp',
			'default'     => '0',
			'guide'       => false,
		),
		'plugin_mcp'            => array(
			'label'       => __( 'AI access to plugins', 'blueworx-labs-wordpress' ),
			'description' => __( 'Keeps the abilities of SureCart, SureForms, SureRank, SureCookie and LatePoint switched on, so Claude can work in those parts of the site too, through the Claude connection. Administrators only: everyone else is turned away, whatever the plugin allows.', 'blueworx-labs-wordpress' ),
			'section'     => 'security',
			'detail'      => null,
			'guide'       => false,
		),
		'user_roles'            => array(
			'label'       => __( 'Flexible user roles', 'blueworx-labs-wordpress' ),
			'description' => __( 'Lists roles alphabetically on the add-user and edit-user screens, and lets one user hold more than one role at a time.', 'blueworx-labs-wordpress' ),
			'section'     => 'security',
			'detail'      => null,
			'guide'       => false,
		),
		'merge_users'           => array(
			'label'       => __( 'Merge users', 'blueworx-labs-wordpress' ),
			'description' => __( 'Adds a Merge link to the Users list, so two accounts for the same person become one. Everything from the spare account moves across, including SureCart purchases and LearnDash courses, and then the spare is deleted.', 'blueworx-labs-wordpress' ),
			'section'     => 'security',
			'detail'      => null,
			'default'     => '0',
			'guide'       => false,
		),
		'user_export'           => array(
			'label'       => __( 'Export users', 'blueworx-labs-wordpress' ),
			'description' => __( 'Adds an Export link to the bottom of the Users menu, which downloads every user as an Excel spreadsheet. Administrators only. Passwords and sign-in details are never included.', 'blueworx-labs-wordpress' ),
			'section'     => 'security',
			'detail'      => null,
			'guide'       => false,
		),
		'view_as_role'          => array(
			'label'       => __( 'View the admin as another role', 'blueworx-labs-wordpress' ),
			'description' => __( 'Puts a control in the sidebar that shows the admin area the way one of your other roles sees it, to check what that role can and cannot reach. Anyone who edits the site can use it, and only ever downwards — an editor can look as an author, never the other way about. One click puts you back.', 'blueworx-labs-wordpress' ),
			'section'     => 'security',
			'detail'      => null,
			'default'     => '0',
		),
		'login_session'         => array(
			'label'       => __( 'Login session length', 'blueworx-labs-wordpress' ),
			'description' => __( 'Chooses how long someone stays signed in before they have to sign in again.', 'blueworx-labs-wordpress' ),
			'section'     => 'security',
			'detail'      => 'login_session',
			'guide'       => false,
		),
		'login_redirect'        => array(
			'label'       => __( 'Land on the dashboard after signing in', 'blueworx-labs-wordpress' ),
			'description' => __( 'Takes anyone who works in the admin area to the dashboard when they sign in, instead of wherever a booking or shop plugin decides to send them. Customers are left alone, and a link that asked for a particular page still goes there.', 'blueworx-labs-wordpress' ),
			'section'     => 'security',
			'detail'      => null,
			'guide'       => false,
		),
		'xmlrpc'                => array(
			'label'       => __( 'XML-RPC disabled', 'blueworx-labs-wordpress' ),
			'description' => __( 'Closes the old remote-publishing endpoint that attackers use to guess passwords in bulk. Leave this on unless you use the WordPress mobile app or Jetpack.', 'blueworx-labs-wordpress' ),
			'section'     => 'security',
			'detail'      => null,
			'guide'       => false,
		),
		'author_slugs'          => array(
			'label'       => __( 'Hide usernames in author links', 'blueworx-labs-wordpress' ),
			'description' => __( 'Replaces the username in author page addresses with a meaningless code, so your sign-in names cannot be harvested from the site. Off by default because it changes those addresses.', 'blueworx-labs-wordpress' ),
			'section'     => 'security',
			'detail'      => null,
			'default'     => '0',
			'guide'       => false,
		),
		'rest_users'            => array(
			'label'       => __( 'Hide the user list from the public API', 'blueworx-labs-wordpress' ),
			'description' => __( 'Stops anyone reading your list of accounts straight off the site without signing in. WordPress publishes it by default, which hands an attacker the sign-in names to try. Turn this off only if something outside the site genuinely needs to read your users.', 'blueworx-labs-wordpress' ),
			'section'     => 'security',
			'detail'      => null,
			'guide'       => false,
		),
		'application_passwords' => array(
			'label'       => __( 'Application passwords', 'blueworx-labs-wordpress' ),
			'description' => __( 'Hidden by default. When enabled, only admins can see Application Passwords on admin user profiles.', 'blueworx-labs-wordpress' ),
			'section'     => 'security',
			'detail'      => 'application_passwords',
			'guide'       => false,
		),
		'comments'              => array(
			'label'       => __( 'Comments disabled', 'blueworx-labs-wordpress' ),
			'description' => __( 'Turns comments off and removes comment areas from the admin screens. SureDash spaces and posts keep their own Allow Comments setting.', 'blueworx-labs-wordpress' ),
			'section'     => 'content',
			'detail'      => null,
			'guide'       => false,
		),
		'page_excerpts'         => array(
			'label'       => __( 'Page excerpts', 'blueworx-labs-wordpress' ),
			'description' => __( 'Adds excerpt support to Pages, the same way Posts already have it.', 'blueworx-labs-wordpress' ),
			'section'     => 'content',
			'detail'      => null,
		),
		'content_tools'         => array(
			'label'       => __( 'Duplicate and redirect', 'blueworx-labs-wordpress' ),
			'description' => __( 'Adds a Duplicate link to every page and post, so you can copy one as a draft instead of rebuilding it. Can also let a menu entry point at an address on another site.', 'blueworx-labs-wordpress' ),
			'section'     => 'content',
			'detail'      => 'content_tools',
		),
		'page_lock'             => array(
			'label'       => __( 'Locked pages', 'blueworx-labs-wordpress' ),
			'description' => __( 'Locks every new page so clients and connected tools can change its words, images and links but not add, move or remove sections. Only administrators can lock or unlock a page.', 'blueworx-labs-wordpress' ),
			'section'     => 'content',
			'detail'      => null,
			'guide'       => false,
		),
		'revisions'             => array(
			'label'       => __( 'Revision limit', 'blueworx-labs-wordpress' ),
			'description' => __( 'Keeps a set number of saved drafts per page or post instead of every version forever, which stops the database growing without limit.', 'blueworx-labs-wordpress' ),
			'section'     => 'content',
			'detail'      => 'revisions',
			'guide'       => false,
		),
		'robots_txt'            => array(
			'label'       => __( 'Search engine rules (robots.txt)', 'blueworx-labs-wordpress' ),
			'description' => __( 'Lets you edit the file that tells search engines which parts of the site to crawl. Off by default so an existing file, or your SEO plugin, stays in charge.', 'blueworx-labs-wordpress' ),
			'section'     => 'content',
			'detail'      => 'robots_txt',
			'default'     => '0',
			'guide'       => false,
		),
		'seo'                   => array(
			'label'       => __( 'Basic SEO', 'blueworx-labs-wordpress' ),
			'description' => __( 'Adds the description and share card details to every page, from an SEO page under Theme. Steps back by itself when an SEO plugin such as SureRank is active. Off by default.', 'blueworx-labs-wordpress' ),
			'section'     => 'content',
			'detail'      => 'seo',
			'default'     => '0',
			'guide'       => false,
		),
		'surerank_ai_search'    => array(
			'label'       => __( 'AI search for SureRank', 'blueworx-labs-wordpress' ),
			'description' => __( 'Switches on SureRank\'s AI search features, so tools such as ChatGPT can find and understand the site: the llms.txt file, Markdown copies of pages, the AI Ready checks and Content Signals in robots.txt. Done once, the first time an administrator opens the dashboard, so you can still switch them off in SureRank. The features themselves come from SureRank Pro; the free SureRank only holds the switch.', 'blueworx-labs-wordpress' ),
			'section'     => 'content',
			'detail'      => null,
			'guide'       => false,
		),
		'tracking_codes'        => array(
			'label'       => __( 'Tracking codes', 'blueworx-labs-wordpress' ),
			'description' => __( 'Adds Google Tag Manager, Google Analytics and the Meta pixel to every page, from IDs entered on a Tracking codes page. Off by default.', 'blueworx-labs-wordpress' ),
			'section'     => 'tracking',
			'detail'      => 'tracking_codes',
			'default'     => '0',
			'guide'       => false,
		),
		'cookie_consent'        => array(
			'label'       => __( 'Cookie consent', 'blueworx-labs-wordpress' ),
			'description' => __( 'Asks visitors before any tracking code runs. Switching it on installs the free SureCookie plugin from wordpress.org, sets it up the house way and takes its own screens out of the menu; the banner\'s words live on a Cookie consent page here. Off by default.', 'blueworx-labs-wordpress' ),
			'section'     => 'tracking',
			'detail'      => 'cookie_consent',
			'default'     => '0',
			'guide'       => false,
		),
		'klaviyo'               => array(
			'label'       => __( 'Klaviyo connection', 'blueworx-labs-wordpress' ),
			'description' => __( 'Connects the site to its Klaviyo account, so sign-ups, orders and visits reach Klaviyo without anyone exporting lists. Nothing waits for Klaviyo, and a log shows every send. Off until you switch it on and add its keys.', 'blueworx-labs-wordpress' ),
			'section'     => 'tracking',
			'detail'      => 'klaviyo',
			'default'     => '0',
		),
		'media_tools'           => array(
			'label'       => __( 'Media tools', 'blueworx-labs-wordpress' ),
			'description' => __( 'Replace a file without breaking the links to it, shrink oversized photos as they are uploaded, and optionally allow SVG logos.', 'blueworx-labs-wordpress' ),
			'section'     => 'media',
			'detail'      => 'media_tools',
		),
		'translate'             => array(
			'label'       => __( 'On-page translation', 'blueworx-labs-wordpress' ),
			'description' => __( 'Adds a floating language button that translates the page on the visitor\'s own device. Chrome and Edge only; no effect on search engines.', 'blueworx-labs-wordpress' ),
			'section'     => 'translation',
			'detail'      => 'translate',
			// Off until a site owner chooses it: the button is visible to every
			// visitor, so it should never appear on a site by surprise.
			'default'     => '0',
		),
		'emails'                => array(
			'label'       => __( 'Email notifications reduced', 'blueworx-labs-wordpress' ),
			'description' => __( 'Stops extra admin emails for user, password, plugin, and theme changes.', 'blueworx-labs-wordpress' ),
			'section'     => 'notifications',
			'detail'      => null,
			'guide'       => false,
		),
		'password_reset_emails' => array(
			'label'       => __( 'Password reset admin emails stopped', 'blueworx-labs-wordpress' ),
			'description' => __( 'Stops the "Password Changed" email the site admin gets each time someone resets their password. The email with the reset link, which the person needs, still goes to them.', 'blueworx-labs-wordpress' ),
			'section'     => 'notifications',
			'detail'      => null,
			'guide'       => false,
		),
		'email_sender'          => array(
			'label'       => __( 'Emails named after the site', 'blueworx-labs-wordpress' ),
			'description' => __( 'Emails the site sends show the site title as the sender instead of "WordPress". A plugin that sets its own sender name is left alone.', 'blueworx-labs-wordpress' ),
			'section'     => 'notifications',
			'detail'      => null,
			'guide'       => false,
		),
		'email_log'             => array(
			'label'       => __( 'Email log', 'blueworx-labs-wordpress' ),
			'description' => __( 'Keeps a record of every email the site sends, whether the mailer accepted it, and what it said if not. Thirty days are kept. Has its own Email logs page in the admin menu.', 'blueworx-labs-wordpress' ),
			'section'     => 'notifications',
			'detail'      => 'email_log',
			// Off until chosen: it stores the full text of every message sent,
			// password reset emails among them.
			'default'     => '0',
			'guide'       => false,
		),
		'profile_cleanup'       => array(
			'label'       => __( 'Profile cleanup', 'blueworx-labs-wordpress' ),
			'description' => __( 'Hides unused profile options, Elementor AI, and Elementor Notes.', 'blueworx-labs-wordpress' ),
			'section'     => 'notifications',
			'detail'      => null,
			'guide'       => false,
		),
		'cache_auto'            => array(
			'label'       => __( 'Automatic cache refresh', 'blueworx-labs-wordpress' ),
			'description' => __( 'Clears every cached page whenever anything changes: pages, templates, menus, theme settings, plugin updates.', 'blueworx-labs-wordpress' ),
			'section'     => 'performance',
			'detail'      => null,
		),
		'cache_manual'          => array(
			'label'       => __( 'Manual cache refresh', 'blueworx-labs-wordpress' ),
			'description' => __( 'Adds a Cache page where cache can be refreshed manually.', 'blueworx-labs-wordpress' ),
			'section'     => 'performance',
			'detail'      => 'cache_manual',
		),
		'probe_block'           => array(
			'label'       => __( 'Turn away scanner bots', 'blueworx-labs-wordpress' ),
			'description' => __( 'Bots probe sites for files like .env, backup.zip and phpinfo.php. Each probe is a missing page WordPress would build in full. This answers them with a short refusal before anything heavy loads. Normal pages, sign-in and checkout are never touched.', 'blueworx-labs-wordpress' ),
			'section'     => 'performance',
			'detail'      => 'probe_block',
			'guide'       => false,
		),
		'missing_page_limit'    => array(
			'label'       => __( 'Slow down visitors asking for missing pages', 'blueworx-labs-wordpress' ),
			'description' => __( 'Pauses any one visitor who asks for too many pages that do not exist, so a scanner stops using up the server. Missing images and files do not count, and sign-in always keeps working.', 'blueworx-labs-wordpress' ),
			'section'     => 'performance',
			'detail'      => 'missing_page_limit',
			'guide'       => false,
		),
		'crawler_rules'         => array(
			'label'       => __( 'Keep crawlers off cart, checkout and filtered shop pages', 'blueworx-labs-wordpress' ),
			'description' => __( 'Adds rules to robots.txt that ask search engines and other crawlers to skip filtered or sorted shop pages and the WooCommerce cart, checkout and account pages. The SureCart checkout and account pages are left open on purpose: they carry a noindex tag, which Google can only read if it may visit them. Works with the search engine rules above, and has no effect if a real robots.txt file sits on the server.', 'blueworx-labs-wordpress' ),
			'section'     => 'performance',
			'detail'      => null,
			'guide'       => false,
		),
		'guest_page_cache'      => array(
			'label'       => __( 'Let the server keep pages for signed-out visitors', 'blueworx-labs-wordpress' ),
			'description' => __( 'Tells the server\'s page cache (Varnish on Cloudways) it may keep a page and show it again to the next signed-out visitor, so the page starts loading at once instead of being built again. Never used for signed-in people, the cart, checkout and account pages, anyone with something in a cart, searches or previews, and not on a site that shows the WooCommerce "Recently Viewed Products" widget. Needs the automatic cache refresh to be on, and a page cache that passes visitors with a sign-in or cart cookie straight through, as Cloudways Varnish does. Links with utm_ or fbclid tags are each kept as their own page. If you ask Cloudways Varnish to ignore tags, list only the tracking ones (utm_*, fbclid, gclid): ignoring the whole query string would show a ?page_id=42 page, or a filtered shop page, as the plain one.', 'blueworx-labs-wordpress' ),
			'section'     => 'performance',
			'detail'      => null,
			'guide'       => false,
		),
		'guest_cart_checks'     => array(
			'label'       => __( 'No cart checks for visitors who cannot buy', 'blueworx-labs-wordpress' ),
			'description' => __( 'On a WooCommerce store where you have to sign in to buy, a signed-out visitor with nothing in a cart no longer asks the server what is in it. Each of those checks is a page-sized job the page cache never answers. Anyone with a cart in progress, and every store that allows guest checkout, is not affected.', 'blueworx-labs-wordpress' ),
			'section'     => 'performance',
			'detail'      => null,
			'guide'       => false,
		),
		'surerank_link_checks'  => array(
			'label'       => __( 'Pause SureRank broken-link checks', 'blueworx-labs-wordpress' ),
			'description' => __( 'Stops SureRank checking links by visiting them while you edit. Each check is a request out to another site and back. Everything else SureRank does carries on. Switch this off when you want SureRank to check links again.', 'blueworx-labs-wordpress' ),
			'section'     => 'performance',
			'detail'      => null,
			'guide'       => false,
		),
		'crawl_delay'           => array(
			'label'       => __( 'Ask heavy crawlers to slow down', 'blueworx-labs-wordpress' ),
			'description' => __( 'Adds a request to robots.txt for the busiest SEO tools and AI crawlers to wait ten seconds between visits. Google and Bing are never slowed. Has no effect if a real robots.txt file sits on the server.', 'blueworx-labs-wordpress' ),
			'section'     => 'performance',
			'detail'      => null,
			'guide'       => false,
		),
		'weekly_cleanup'        => array(
			'label'       => __( 'Weekly clear-out of old store jobs', 'blueworx-labs-wordpress' ),
			'description' => __( 'Once a week, removes old finished WooCommerce background jobs and data that has already expired, so the database stays quick. Jobs still waiting are never touched.', 'blueworx-labs-wordpress' ),
			'section'     => 'performance',
			'detail'      => 'weekly_cleanup',
			'guide'       => false,
		),
		'slow_log'              => array(
			'label'       => __( 'Slow-page log', 'blueworx-labs-wordpress' ),
			'description' => __( 'Remembers the pages that took too long to build, so slow pages can be found without installing a timing plugin. Costs nothing on a page that is quick.', 'blueworx-labs-wordpress' ),
			'section'     => 'performance',
			'detail'      => 'slow_log',
			'guide'       => false,
		),
		'speed_report'          => array(
			'label'       => __( 'Weekly speed report', 'blueworx-labs-wordpress' ),
			'description' => __( 'Emails a short speed report once a week: how long the home page takes uncached, which pages were slowest, and whether the object cache is really being used, not just switched on.', 'blueworx-labs-wordpress' ),
			'section'     => 'performance',
			'detail'      => 'speed_report',
			'guide'       => false,
		),
		'pagespeed'             => array(
			'label'       => __( 'Google speed checks', 'blueworx-labs-wordpress' ),
			'description' => __( 'Once a week, asks Google (PageSpeed Insights) to check the home page and a few key pages on a phone and a desktop, keeps the scores so you can see if the site gets faster or slower, and flags any page below the agreed level. Results go to one combined email, not one per site.', 'blueworx-labs-wordpress' ),
			'section'     => 'performance',
			'default'     => '0',
			'detail'      => 'pagespeed',
			'guide'       => false,
		),
		'pagespeed_hub'         => array(
			'label'       => __( 'Collect speed checks from other sites', 'blueworx-labs-wordpress' ),
			'description' => __( 'For the one site that gathers every site\'s Google speed results into a single weekly email. Opens a route that accepts a report from a site that holds the shared key. Leave this off on every other site.', 'blueworx-labs-wordpress' ),
			'section'     => 'performance',
			'default'     => '0',
			'detail'      => 'pagespeed_hub',
			'guide'       => false,
		),
		'cache_setup'           => array(
			'label'       => __( 'Cache setup', 'blueworx-labs-wordpress' ),
			'description' => __( 'Sets Breeze to the BlueWorx standard the first time an administrator opens the dashboard, so no site needs setting up by hand, and puts the signed-in and checkout rules back if somebody changes them. Pages with a LatePoint form, and SureCart checkout and account pages, are never kept by any page cache. A page with a SureForms form is kept for a signed-out visitor for one hour at most, and never for anybody signed in. The Cache page says whether Object Cache Pro is running.', 'blueworx-labs-wordpress' ),
			'section'     => 'performance',
			'detail'      => null,
			'guide'       => false,
		),
		'menu_editor'           => array(
			'label'       => __( 'Menu editor', 'blueworx-labs-wordpress' ),
			'description' => __( 'Lets you reorder menu items, hide them, or move them into More.', 'blueworx-labs-wordpress' ),
			'section'     => 'admin_menu',
			'detail'      => 'menu_editor',
		),
		'admin_theme'           => array(
			'label'       => __( 'BlueWorx admin theme', 'blueworx-labs-wordpress' ),
			'description' => __( 'Restyles the WordPress admin and login screens with the BlueWorx look. Purely visual; turn off to return to the standard WordPress appearance.', 'blueworx-labs-wordpress' ),
			'section'     => 'appearance',
			'detail'      => null,
			'guide'       => false,
		),
		'site_styles'           => array(
			'label'       => __( 'Site styles', 'blueworx-labs-wordpress' ),
			'description' => __( 'The theme\'s look on public pages: the header and footer with their menus, and headings, text, links, buttons, forms, tables, FAQs and images styled from the site\'s design system. Off on sites that had the theme before 2.1.0, so their pages do not change until you choose.', 'blueworx-labs-wordpress' ),
			'section'     => 'appearance',
			'detail'      => null,
			'guide'       => false,
		),
		'admin_bar'             => array(
			'label'       => __( 'Toolbar cleanup', 'blueworx-labs-wordpress' ),
			'description' => __( 'Takes the WordPress logo, Customize, update counter and Help drawer out of the black toolbar, and can hide the toolbar entirely on the front of the site.', 'blueworx-labs-wordpress' ),
			'section'     => 'appearance',
			'detail'      => 'admin_bar',
			'guide'       => false,
		),
		'display_names'         => array(
			'label'       => __( 'Friendlier names', 'blueworx-labs-wordpress' ),
			'description' => __( 'Renames plugins and roles on the admin screens so they read as the job they do rather than the product they came from — SureCart becomes Commerce, LatePoint becomes Bookings, and every role says where it belongs first: Site: Editor, Commerce: Manager, Bookings: Agent. Display only: nobody\'s access changes and no plugin is altered.', 'blueworx-labs-wordpress' ),
			'section'     => 'appearance',
			'detail'      => 'display_names',
			'guide'       => false,
		),
		'dashboard_widgets'     => array(
			'label'       => __( 'Dashboard tidy-up', 'blueworx-labs-wordpress' ),
			'description' => __( 'Removes the dashboard panels you never use, rather than just hiding them behind Screen Options where they come back.', 'blueworx-labs-wordpress' ),
			'section'     => 'appearance',
			'detail'      => 'dashboard_widgets',
			'guide'       => false,
		),
		'plugin_marketing'      => array(
			'label'       => __( 'Hide plugin sales notices', 'blueworx-labs-wordpress' ),
			'description' => __( 'Takes review requests, sale banners and Upgrade to Pro links from the approved plugins off the dashboard and the Plugins page. Errors and update warnings still show.', 'blueworx-labs-wordpress' ),
			'section'     => 'appearance',
			'detail'      => null,
			'guide'       => false,
		),
		'editor_menu'           => array(
			'label'       => __( 'Admin menu while editing', 'blueworx-labs-wordpress' ),
			'description' => __( 'Keeps the admin menu on screen while a page or post is being edited, instead of the editor going full-screen.', 'blueworx-labs-wordpress' ),
			'section'     => 'appearance',
			'detail'      => null,
			'guide'       => false,
		),
		'store_pages'           => array(
			'label'       => __( 'Store pages', 'blueworx-labs-wordpress' ),
			'description' => __( 'Gives SureCart\'s checkout, thank-you and account pages the BlueWorx look, and keeps the four pages SureCart needs present and published. Does nothing until SureCart is installed.', 'blueworx-labs-wordpress' ),
			'section'     => 'store',
		),
	);
}

/**
 * Gets a feature's default state.
 *
 * @param string $key Feature key.
 * @return string '1' or '0'.
 */
function blueworx_get_feature_default( $key ) {
	$features = blueworx_get_feature_definitions();

	if ( isset( $features[ $key ]['default'] ) && '0' === (string) $features[ $key ]['default'] ) {
		return '0';
	}

	return '1';
}

/**
 * Checks whether a feature is enabled.
 *
 * An absent option falls back to the feature's registered default, so an
 * existing install is never silently changed by an update: a default-on feature
 * keeps working as it always did, and a default-off feature stays off until
 * somebody ticks it.
 *
 * @param string $key Feature key from blueworx_get_feature_definitions().
 * @return bool True when the feature is enabled.
 */
function blueworx_feature_enabled( $key ) {
	return '0' !== get_option( 'blueworx_feature_' . $key, blueworx_get_feature_default( $key ) );
}

/**
 * Switches one function on or off.
 *
 * The only writer of a feature option. Enhancements posts the whole registry;
 * a screen that owns a single function posts just that one — and two places
 * writing the same option directly is how switches start disagreeing with each
 * other. Both go through here instead.
 *
 * @param string $key Feature key.
 * @param bool   $on  Whether the function should run.
 * @return void
 */
function blueworx_set_feature_enabled( $key, $on ) {
	$key = sanitize_key( (string) $key );

	if ( '' === $key || ! isset( blueworx_get_feature_definitions()[ $key ] ) ) {
		return;
	}

	$was_on = blueworx_feature_enabled( $key );

	update_option( 'blueworx_feature_' . $key, $on ? '1' : '0' );

	if ( $on && ! $was_on ) {
		blueworx_on_feature_switched_on( $key );
	}

	if ( ! $on && $was_on ) {
		blueworx_on_feature_switched_off( $key );
	}
}

/**
 * Does the tidying a function needs when it is switched off.
 *
 * @param string $key Feature key that has just gone from on to off.
 * @return void
 */
function blueworx_on_feature_switched_off( $key ) {
	if ( 'cookie_consent' === $key && function_exists( 'blueworx_consent_on_switched_off' ) ) {
		blueworx_consent_on_switched_off();
	}
}

/**
 * Does the setting-up a function needs the first time it is switched on.
 *
 * Here rather than in the screen that owns the switch, because there is more
 * than one screen: Enhancements posts the whole registry, and the External
 * access screen posts one key. Hanging this off the screen meant a site owner
 * who used Enhancements got the function without its setting-up, and nothing
 * on screen explained the failure that followed.
 *
 * @param string $key Feature key that has just gone from off to on.
 * @return void
 */
function blueworx_on_feature_switched_on( $key ) {
	if ( 'cookie_consent' === $key && function_exists( 'blueworx_consent_on_switched_on' ) ) {
		blueworx_consent_on_switched_on();
		return;
	}

	if ( 'surerank_ai_search' === $key && function_exists( 'blueworx_surerank_ai_search_on_switched_on' ) ) {
		blueworx_surerank_ai_search_on_switched_on();
		return;
	}

	if ( 'external_access' !== $key ) {
		return;
	}

	// Order matters: the role has to exist before it can be named in a
	// protection list, or the list would carry a slug nothing answers to.
	if ( function_exists( 'blueworx_external_register_role' ) ) {
		blueworx_external_register_role();
	}

	// An invited viewer on a site with a Site Protection allow-list would
	// otherwise meet a 403 at the door with nothing explaining why.
	if ( function_exists( 'blueworx_external_allow_in_site_protection' ) ) {
		blueworx_external_allow_in_site_protection();
	}
}
