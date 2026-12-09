# Connect Claude to a site

Lets Claude read and change a site. An administrator approves it on the
site, and can disconnect it at any time. Only administrators can connect it.

It **can**: read content (including drafts), create content (as drafts
unless told to publish), edit content, move content to the bin, add
categories and tags, change the site's settings and the settings of its
plugins, and change the SureCart shop (see below). Where Forge is installed,
it can also work with Forge projects and tasks (see below).

It **cannot**: upload or delete files, delete anything permanently,
install, switch on or delete plugins and themes, or manage users.

---

## 1. Switch it on

1. In wp-admin, go to **BlueWorx → Enhancements → Security & Access**.
2. Turn on **Connect Claude**, and save.
3. Click **Open Connect Claude page** (or go to **BlueWorx → Connect Claude**).
4. Click **Copy address**. It looks like `https://yoursite.com/blueworx-mcp`.

## 2. Add it in Claude

1. In Claude, go to the connectors settings and add a **custom connector**.
2. Give it a name (for example the site name) and paste the address.
3. Leave the advanced client ID and secret fields empty.
4. Click **Connect**.

## 3. Approve it on the site

1. Claude opens the site. Sign in as an **administrator** if asked.
2. Check the screen says the right site, then click **Allow**.
3. You go back to Claude, and the connector shows as connected.

Done. Ask Claude things like "list the draft pages on my site" or "write a
draft blog post about our opening hours".

---

## Disconnecting

- **One connection:** BlueWorx → Connect Claude → **Disconnect** beside it.
- **Everyone:** **Disconnect all**, or switch the function off.

A connection also stops working by itself if the person who approved it stops
being an administrator, or if Claude is not used for 30 days.

## Forge projects and tasks

On a site running Forge, Claude can also list projects and tasks, read one in
full, create a task, change its title, description, due date, assignee,
reviewer or priority, set the planned hours and dates for each role, say
where it came from, confirm its client, move its status, and add a comment.

Claude can also read the team's capacity: each person's hours, week by
week, after leave and the work already booked. Ask about one person to see
the tasks taking up their time. Claude cannot change anyone's working week
or leave; that stays in Forge.

- Status changes follow Forge's workflow. If Forge is waiting on something
  first (a reviewer, say), Claude is told what is missing.
- Sending work back to an earlier status needs a reason, as it does in Forge.
- New tasks start at Future Idea. Claude needs a project or a client site to
  put them on.
- To move a new task on, Forge needs a reviewer, where the work came from,
  and the client confirmed. Claude can give all three, and should only
  confirm the client when it knows the client is right.
- Other sign-offs Forge asks for later (approvals, review results) are still
  done in Forge by the people it names.

### Everything else in Forge

Those tools cover the everyday work. For the rest of Forge, Claude has two
more: one lists every route Forge has (clients and their sites, people, working
weeks and leave, reminders, recurring work, packages, onboarding, meetings,
reports, saved views, integrations, settings), and the other calls any of them.
Installing Forge's own updates is the one thing kept out of reach. Only
administrators can connect Claude, so this is an administrator's
reach, and Forge still applies its own checks and gates to every call. Every
change made this way is listed under **Recent changes by Claude**.

On a site without Forge, none of this is offered.

## SureCart shop

On a site running SureCart, Claude can read products, prices, orders, subscriptions, customers, coupons, store settings, the store's look and sales totals over time. Most records link to the SureCart screen where they can be changed, so Claude can tell you where to go. Lists can't be filtered by date, but sales totals can. It can also change the shop as the administrator who connected it: products, prices, collections, coupons, shipping, tax, orders, customers, subscriptions and the store's settings and look. SureCart's own checks apply, and a refusal comes back in SureCart's words. SureCart's checkout, shop and account pages stay locked, because changing one breaks the live shop; you are told which SureCart screen to use for those. Every change is listed under **Recent changes by Claude**. Accounts without access to customer details still can't see them.

## The rest of the site

Anything else an administrator can change through WordPress's own routes can be changed this way: the site's settings (title, tagline, time zone, reading settings), content of any type, comments, menus, templates and styles, and the settings routes other plugins provide. Where a plugin's settings screen has no route of its own, the options the plugin registered for it can be set, and the plugin's own checks run on what is set. A key, token or password is never shown. The site address, the active plugins, the role new users get and the admin email cannot be changed this way.

## Good to know

- Everything Claude changes is listed under **Recent changes by Claude**.
- WordPress keeps revisions, so an edit can be undone from the page editor.
- **Elementor pages:** their layout is stored separately, so Claude's edits to
  their content do not show on the live page. Claude is told this.

## If it does not connect

- **"Only administrators can connect Claude"** — sign in with an administrator
  account.
- **Claude says it cannot authenticate** — the host may be stripping the
  sign-in header. On Apache, add this to `.htaccess` above the WordPress block:
  `SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1`
- **A security plugin or firewall blocks it** — allow the addresses
  `/blueworx-mcp`, `/blueworx-oauth/` and `/.well-known/oauth-`.
