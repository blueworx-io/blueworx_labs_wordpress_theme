# The caching standard

How Breeze, Object Cache Pro, Cloudways Varnish and the BlueWorx theme's own guest
page cache are set up together on every BlueWorx WordPress site. The theme applies
it; nobody sets Breeze up by hand. Written for Luke and for anyone who needs to
check a site. Foundation keeps a copy of this page as the standard.

Set up for sites that use SureCart (never WooCommerce), SureForms and LatePoint,
hosted on Cloudways. Checked against Breeze 2.6.7 and Object Cache Pro's own
production starting point.

## The layers, in order

1. **Cloudways Varnish.** The first thing a visitor's request meets. It keeps a
   page only when the page says it may be kept, and it passes anyone with a
   sign-in, cart or session cookie straight through.
2. **Breeze.** Keeps finished pages as files and serves them before WordPress
   runs. It also tells Varnish to forget a page when the page changes.
3. **The theme's guest page cache** (Enhancements > Performance, "Let the server
   keep pages for signed-out visitors"). Sends the header that lets Varnish keep a
   page, for signed-out visitors only, for one hour.
4. **Object Cache Pro.** Keeps database answers in Redis. It never keeps a page,
   so it does not clash with the three above.

## The rule every layer follows

A page is **never kept** when it:

- is for somebody signed in, or someone with a cart, comment, password or session cookie;
- is a SureCart **checkout, cart, account (dashboard) or order-confirmation** page;
- holds a **LatePoint** form, a SureCart saved form
  (`[sc_form]` or the SureCart form block), or a SureCart checkout or
  account block. These pages carry a one-time security token (a nonce) inside the
  page. A kept copy holds a token that stops working after twelve hours or so, and
  the next visitor's form fails;
- holds a **SureForms** form and is for somebody signed in. For a signed-out
  visitor a SureForms page **is** kept by Varnish, for one hour (see "Forms and
  Breeze" below);
- is a search, a preview, a login, a form post, or already said "do not cache".

Everything else (home page, blog, ordinary pages, shop and product pages, and a
SureForms page for a signed-out visitor) is kept.

## Breeze settings

Applied by the theme the first time an administrator opens the dashboard after the
theme is installed or the standard changes. Nothing else in Breeze is touched:
minify, grouping and script delay break pages on some sites and are decided one
site at a time.

| Where in Breeze | Setting | Standard | Why |
|---|---|---|---|
| Basic | Cache system (`breeze-active`) | On | The page cache itself. |
| Basic | Gzip compression | On | Smaller pages. |
| Basic | Browser cache | On | Smaller repeat visits for images, CSS and JS. |
| Basic | Desktop and mobile cache | On | Both are kept. |
| Basic | Cache lifespan (`breeze-b-ttl`) | 1440 minutes (a day) | Changes empty the cache anyway; a day is the back-stop. |
| Basic | "Cache for signed-in roles" (`breeze-disable-admin`) | Off for **every** role | Someone signed in sees their own admin bar, cart and account. |
| Advanced | Never cache these URLs (`breeze-exclude-urls`) | The SureCart checkout, cart, account and order pages. On a site whose addresses end in a slash (the usual), each page has three rules: `https://example.com/checkout/`, `https://example.com/checkout/?(.*)` and `https://example.com/checkout/(.*)/`. On a site without trailing slashes, one pattern (starts with a slash, which Breeze reads as a pattern) that matches the page, a query on it and anything under it, in any letter case, and only when the address itself starts with http(s):// | Breeze does not know SureCart, only WooCommerce and a few others. A rule ending in `/(.*)` is not used: Breeze also reads it as "starts with", which would catch `/checkout-guide/`. These rules leave `/checkout-guide/` and `/blog/checkout/` cached. If somebody saves Breeze's Advanced tab by hand, the pattern loses its leading slash; the theme writes it back at the end of that same save. The theme's rules are listed first, so older Breeze versions read them before any other rule. |
| Varnish | Auto purge Varnish (`auto-purge-varnish`) | On | When Breeze clears, Varnish clears too. |
| Varnish | Server address | `127.0.0.1` unless already set | Where Cloudways Varnish listens. |

Anything an editor added to the never-cache list is kept; the theme only adds its
own entries.

### Kept in place

On every administrator visit the theme checks two things, and puts them back if
somebody changed them (and clears the cache, as Breeze does when it is saved):

- no role is cached when signed in;
- every SureCart personal page is on the never-cache list, and a page that has
  gone has none left. A SureCart page added, moved or removed later is picked up.

The theme remembers the never-cache rules it added. When a store page moves or is removed, the rules for its old address are taken out and the cache is cleared; a rule somebody added by hand is never removed, even if it is the same text as one the theme wants. Only those two are repaired: a lifetime, mobile cache or lazy-load choice made by hand is never reset. Any other Breeze setting changed by hand stays as it was, until the standard
itself changes. When it does, its version number goes up in
`blueworx_cache_setup_version()` and the new standard is applied once to every site.

Single sites only. On a multisite network Breeze keeps network-wide settings that a
per-site change would fight with, so the theme leaves it alone.

## Forms and Breeze

Handled in code, not by a list of page addresses, so a form added to any page,
template or widget is covered the moment it is placed (`includes/cache-never.php`):

- while the page is being built, a LatePoint shortcode, or a SureCart checkout or
  account block, or a SureForms block or shortcode for anybody signed in (or on a
  page the guest page cache refuses), marks the page
  `DONOTCACHEPAGE`. Breeze reads this and does not store the page. The theme's
  guest page cache reads it and sends no keep-it header;
- when the page's own content holds one, the theme also sends the usual no-cache
  headers early, so Varnish and the visitor's browser do not keep it either;
- the REST calls forms use are never kept by any of these layers.

**SureForms for a signed-out visitor.** SureForms' nonce lasts twelve to twenty-four
hours, and the guest page cache keeps a page for one hour (a page with a form is
capped at one hour even if a site lengthens the lifetime), so the token in a kept
copy is still good when it is shown. For such a page the theme does not mark
`DONOTCACHEPAGE` early, so the guest page cache sends `public, max-age=0, s-maxage=3600`
as the page is finished, as for any other page. Any Cache-Control header already on
the page, whoever sent it (SureForms included, for a field that shows the visitor's
own IP address or a cookie), is never replaced: the page is then not kept. The same
goes for an `Expires` header (an expired one means "do not keep", and a public
Cache-Control would override it), a cookie set while the page is built, or a
`DONOTCACHEPAGE` set by anything else. It marks `DONOTCACHEPAGE` for Breeze, which
keeps pages for a day, whether or not Varnish may keep the page. Where site code has
already set `DONOTCACHEPAGE` to false (a constant cannot be changed), the theme sets
Breeze's own "signed in, caching off" flags for that request instead, the one other
thing Breeze checks before it stores a page. A form with a schedule or an entry limit (SureForms checks these as the
page is built), or one whose id cannot be read, is never kept. A site that has the guest page
cache or the automatic refresh switched off behaves as before: never kept. So does a
site running a SureForms older than 2.14.3, which does not mark a page that shows a
visitor's own value (their IP address, a cookie) as private. From 2.14.3 SureForms
sends no-cache headers (and `DONOTCACHEPAGE`) itself for such a page, and the theme then sends no public header.

The lists of names the theme looks for can be changed with the filters
`blueworx_cache_never_blocks` and `blueworx_cache_never_shortcodes`; the ones
among them that stay keepable for a signed-out visitor with
`blueworx_cache_never_guest_blocks` and `blueworx_cache_never_guest_shortcodes`.

## Cloudways Varnish

Cloudways switches Varnish on and manages it. The theme does not configure
Varnish itself. The standard asks for:

- Varnish **on**, and Breeze's "Auto purge Varnish" **on** (set by the theme);
- Cloudways' Varnish settings: if "ignore query string" is switched on, list only
  tracking tags (`utm_*`, `fbclid`, `gclid`). Ignoring the whole query string would
  show a `?page_id=42` page or a filtered shop page as the plain one;
- the guest page cache switch stays on, with the automatic cache refresh. A page
  is kept for an hour at most, because nonces inside signed-out pages stop working
  after twelve.

## Object Cache Pro

**Cloudways installs and licenses it on every site.** The theme does not handle
its licence or its install.

The theme only checks it is working and says so on **BlueWorx > Cache**: Running,
Not running, Not set up or Not installed. Running is the only proof that counts, so
a licence held outside wp-config.php is not reported as a fault.

Its settings live in `WP_REDIS_CONFIG` in wp-config.php, which a theme must not
edit. Where Cloudways leaves these out, the Cache page names them so the server can
be asked to add them. They are Object Cache Pro's own production starting point:

```php
define( 'WP_REDIS_CONFIG', [
    // ...Cloudways' own token, host, port and prefix stay as they are...
    'async_flush'      => true,  // empties Redis in the background (Redis 4 or newer)
    'split_alloptions' => true,  // stores the big "alloptions" row as a hash
    'prefetch'         => true,  // loads what the last page needed in one go
] );
```

Not changed by the theme or the checks: `serializer` (igbinary) and `compression`.
They save memory but changing either needs Redis flushed first, so it is a server
job, done once when nothing is busy.

"Refresh cache now" (BlueWorx > Cache) empties the page cache and the object cache
together.

## How to check a site

1. Open **BlueWorx > Cache**. Breeze says "Standard settings"; Object Cache Pro
   says "Running".
2. In Breeze, "Cache for signed-in roles" has nothing ticked, and the never-cache
   list holds the checkout, cart, account and order pages.
3. Open the checkout and account pages signed out. The response has no
   `X-Cache: HIT` / `Age` header and no `Cache-Control: public`.
4. Open a page with a form, send the form, twice in a row. Both submit.
5. Open the home page twice signed out. The second answer comes from the cache
   (`Cache-Control: public, s-maxage=3600` and an `Age` header from Varnish).
