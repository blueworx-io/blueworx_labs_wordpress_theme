# Site design system — for plugin authors

Every site running the theme has one design system, set by our team on
**BlueWorx › Design**. The theme publishes it as named CSS styles on every
public page and in the block editor. Plugins use these names and never
hard-code a colour, font, size, corner or shadow.

The rule: the theme holds generic controls every site and plugin can use.
Plugins hold anything client- or product-specific, such as Clubhouse.

## Using it in a plugin

Depend on the `blueworx-design` style handle, so the names are on the page
before your styles:

```php
wp_enqueue_style( 'my-plugin', $url, array( 'blueworx-design' ), $version );
```

```css
.my-card {
	padding: var(--space-6);
	border-radius: var(--radius-lg);
	background: var(--color-surface);
	color: var(--color-text);
	font-family: var(--font-body);
}
```

In PHP, `blueworx_design_token( '--color-primary' )` returns one value and
`blueworx_design_tokens()` returns them all.

## The named styles

The list only grows; a name is never renamed or removed.

| Name | What it is for | Default |
|---|---|---|
| `--color-primary` | Main brand colour: buttons, highlights | `#2f5bea` |
| `--color-primary-hover` | Buttons on hover | worked out |
| `--color-primary-pressed` | Pressed buttons | worked out |
| `--color-primary-tint` | Selected rows, soft fills | worked out |
| `--color-on-primary` | Text on the main colour, and on its hover and pressed shades | worked out |
| `--color-link` | The main colour as text: links, outline buttons | worked out |
| `--color-primary-50` … `--color-primary-900` | Ten shades, 500 is the colour itself | worked out |
| `--color-accent` | Second colour: badges, offers. Never text | `#f08a2c` |
| `--color-accent-text` | The second colour when it must be text | worked out |
| `--color-accent-tint` | Offer banners | worked out |
| `--color-on-accent` | Text on the second colour | worked out |
| `--color-third`, `--color-fourth` | Third and fourth colours: tags, charts, categories | worked out (60° either side of the main colour) |
| `--color-third-text`, `--color-fourth-text` | The same when they must be text | worked out |
| `--color-third-tint`, `--color-fourth-tint` | Light fills behind them | worked out |
| `--color-on-third`, `--color-on-fourth` | Text on them | worked out |
| `--color-bg` | Page background | `#ffffff` |
| `--color-surface` | Panels, alternate bands | worked out |
| `--color-border` | Lines and card borders | worked out |
| `--color-border-strong` | Form field borders | worked out |
| `--color-placeholder` | Placeholder text | worked out |
| `--color-text-muted` | Secondary text | worked out |
| `--color-text` | Body text, headings; background of dark bands | `#16181d` |
| `--color-dark-raised` | Panels on dark bands | worked out |
| `--color-success`, `-warning`, `-error`, `-info` | Messages | worked out |
| `--color-success-tint` etc. | Message backgrounds | worked out |
| `--font-heading`, `--font-body` | Font stacks | Sora, Inter |
| `--font-label` | Labels and small text: tags, numbers, captions | the body font |
| `--font-intro` | Intro text: the larger line under a heading (the lead size) | the body font |
| `--text-display`, `--text-h1` … `--text-h6` | Heading sizes (smaller below 640px) | 64, 48, 36, 28, 22, 18, 14px |
| `--text-lead`, `--text-body`, `--text-small`, `--text-caption` | Text sizes | 19, 16, 14, 12px |
| `--space-1`, `-2`, `-3`, `-4`, `-6`, `-8`, `-12`, `-16`, `-24` | Spacing | 4 … 96px |
| `--radius-sm`, `-md`, `-lg`, `-xl`, `-full` | Corners | 4, 8, 12, 20, 9999px |
| `--radius-button` | Button corners | 8px |
| `--shadow-sm`, `-md`, `-lg` | Shadows | |
| `--focus-ring` | Keyboard focus outline | |
| `--overlay` | Behind dialogs | |
| `--width-reading`, `--width-page`, `--width-wide` | Content widths. `--width-page` is the one set on the Design screen, one value for each screen size (see below) | 720, 1200, 1440px |
| `--gutter`, `--section-space` | Page edges, gaps between sections | |

## Content width

The Design screen has a **Content width** card with three numbers, in px: one
for desktop (1024px and wider), one for tablet (640 to 1023px) and one for
phone (under 640px). All three start at 1200, the width pages had before the
setting existed, so a site only moves when someone changes one.

`--width-page` is the one a page's content is held to, and it changes with the
screen size, so read it with `var(--width-page)` and never copy the number.
`--width-wide` stays 1440px until the page width is bigger than that, and
`--width-reading` stays 720px until the page width is smaller than that. With
Site styles on, the theme also hands the width to WordPress as its content and
wide layout size, which is where the block editor and Spectra blocks read it
(`--wp--style--global--content-size`). The editor follows the size of its own
canvas: with the sidebar open on a small laptop the canvas can be under 1024px
wide, and then it shows the tablet width, as the type sizes already do.

### Figma

Designers set the same three widths in Figma: the `width/page` variable has
a value for each of three modes, **Desktop**, **Tablet** and **Phone**, equal to
the three numbers on the Design screen. The names do not change (`width/reading`,
`width/page`, `width/wide`), so the Figma names check still passes. The
Figma rules themselves live in Foundation ("Client Figma files" in
`CLAUDE.md.template` and `docs/figma-names-check.md`); they need the same
three-modes line added there.

"Worked out" values come from the chosen colours and always keep text
readable (4.5:1). The Design screen flags any pairing that cannot.

## Filters

**Upload a font.** A site's own fonts are uploaded on the Design screen (Your own fonts): `.woff2`, `.woff`, `.ttf` or `.otf`, one file for each weight and each italic. They are kept on that site, in `wp-content/uploads/blueworx-fonts`, and never in the theme (some client fonts are licensed and the theme's code is public). They are chosen for headings, body text, labels and intro text like any other font, load from the site itself (nothing from Google, and not held back by the cookie banner) and show in the block editor. Each file is checked to be a whole font, an upload named like another font (say Inter) is told apart from it in the browser, and a family needs an upright file before it can be chosen. Lead text (the Lead size and the lead style) only changes font once an intro font is picked: until then it keeps whatever font it inherits, a lead-sized heading keeps its heading font, and `--font-intro-chosen` does not exist. A woff2 damaged in the middle keeps its length and header, so its compressed data has to be unpacked to catch it. The server does that when PHP has its brotli extension. Before a font file is sent, the Design screen also asks the browser to read it as a font, stops a file the browser cannot read, and sends the file's checksum with one it can; a server without brotli refuses a woff2 that arrives without that checksum.

**Add a font from a plugin.** A plugin that needs a typeface can ship its own files. Add `'italic_files'` (the same list, for italic faces) when it has them:

```php
add_filter( 'blueworx_design_fonts', function ( $fonts ) {
	$fonts['syne'] = array(
		'label'  => 'Syne',
		'family' => 'Syne',
		'stack'  => '"Syne", system-ui, sans-serif',
		'files'  => array( 700 => plugins_url( 'fonts/syne-700.woff2', __FILE__ ) ),
	);
	return $fonts;
} );
```

Add `'licence' => plugins_url( 'fonts/OFL.txt', __FILE__ )` and the licence
goes into the design download with the font files.

**Offer a preset.** A ready-made set of choices, shown on the Design screen.
Anything left out takes the default. This is how Clubhouse V2 supplies its
skins; the theme ships none.

```php
add_filter( 'blueworx_design_presets', function ( $presets ) {
	$presets['court-side'] = array(
		'label'       => 'Court Side',
		'description' => 'Light, sporty, rounded.',
		'settings'    => array(
			'primary'      => '#c6f24e',
			'heading_font' => 'syne',
			'corners'      => 'round',
		),
	);
	return $presets;
} );
```

Settings a preset can set: `primary`, `accent`, `third`, `fourth` (each
empty for automatic), `background`, `text`, `heading_font`, `body_font`,
`label_font` and `intro_font` (each empty for the body font), `type_scale`
(compact, standard, large), `spacing` (compact, standard, roomy), `corners`
(square, subtle, rounded, round), `buttons` (square, rounded, pill).

**Adjust a value** the choices cannot express:
`blueworx_design_tokens` (receives the values and the settings).

**Who may change the design:** `blueworx_design_capability`, default
`manage_options`.

## Base styles

With the **Site styles** switch on (Enhancements › Appearance), the theme also
styles plain WordPress content from these names: headings, links, buttons,
forms, tables, the Details block and images, and the block editor's layout
blocks — buttons rows, columns, groups with a background, covers, quotes and
pull quotes, separators, the table block, media and text, and lists. The same
rules reach the block editor's canvas, so a page looks the same while editing
as it does live, and wide and full width are offered. Those rules carry no
weight, so a plugin's own styles always win.

The switch also gives the block editor the site's colours (main, second,
third, fourth, text, secondary text, panel, background), its type sizes, and
its four fonts (Heading, Body, Label, Intro) in the font picker, so block plugins
such as Spectra can pick them and follow the Design screen.

### Spectra Blocks

With Spectra Blocks (or the older Spectra) active and Site styles on, the
theme steers Spectra to the site's design (`includes/design/spectra.php`):

- Its colour, font and size pickers offer only the theme's lists: the ten
  colours, the four fonts, the six text sizes, and nine spacing sizes
  (`1` to `24`, each `var(--space-N)`). WordPress's own colours, gradients
  and sizes, and the custom colour, size and spacing controls, are off. A block
  set to a colour stores `var(--wp--preset--color--<slug>)`, so it follows the
  Design screen.
- Fonts Spectra adds itself (Inter, Cardo, its "load selected fonts" setting)
  are held off. Colours, fonts and sizes already saved on the site stay in the
  data the page is built from, so published blocks keep their look; the pickers
  just stop offering them.
- A Style Guide saved before the theme took over (site or page) is read as
  empty, so it cannot repaint the Design screen's colours. It is left in the
  database untouched.
- Writes to Spectra's `style-guide/config`, `style-guide/preview` and
  `global-styles/custom-vars` routes answer 403
  (`blueworx_spectra_locked`). Reading still works. A Global Styles import
  (`global-styles/save`, `global-styles/sitewide`) saves, minus the parts that
  set colours or fonts (variables, presets, root and scope styles, at-rules,
  imports). Custom classes still save.
- Spectra's Advanced Gradient switches, and the free colour pickers it draws
  itself, are hidden in the block editor, because they ignore WordPress's custom
  colour settings.
- Saving the Design screen clears WordPress's saved theme.json lists.

Spectra Blocks Pro is checked by hand; its Style Guide swatches are not
offered by this code.

Sites that had the theme before 2.1.0 start with the switch off, and stay off
until somebody turns it on: a live site's look must never change because the
theme updated. The Design screen says so when the switch is off. New sites
start with it on.

## The page frame

With Site styles on the theme draws a shared footer around every public page,
and a skip link. The **header is not the theme's**: it is built in Spectra
Pro's header builder. With Spectra Pro active the theme makes two header
layouts there once (Standard and Bold), from blocks, and sets one as the
default (the `_spectra_header_is_default` flag) when the site has no published
default header of its own. Spectra prints the default header itself, on
`wp_body_open`; the theme's skip link goes out ahead of it on the same hook, and
the header steps aside on pages where a plugin switches the frame off.

The footer is one synced block section (a `wp_block` post called "Site
footer"), made once on install from the theme's footer layout, with the
BlueWorx credit, and never written to again. Edit it in the block editor;
every page changes. What changes by itself is drawn by shortcodes inside it:
`[blueworx_copyright]`, `[blueworx_legal_links]`, `[blueworx_social_links]`
and `[blueworx_footer_brand]`. The header layouts carry a `blueworx/header-actions`
block for the shop's Sign in and My account buttons.
Everything is styled from the named styles in `assets/css/frame.css`; its own
classes are `blueworx-*`.

A plugin that renders complete pages of its own turns the frame off for
those requests:

```php
add_filter( 'blueworx_site_frame', fn( $on ) => is_singular( 'club_page' ) ? false : $on );
```

Add a button to the header's shortcode with `blueworx_header_actions( $actions )`,
each a `label`, an `href` and a `variant` (`primary` or `secondary`); add a
legal page to the footer with `blueworx_footer_legal_links( $links )`; and
print something above or below the footer on the `blueworx_footer_before` and
`blueworx_footer_after` actions. Pages do not show their title: the first
section of a page carries its main heading (H1). Posts, lists and pages on the
Legal page template still show theirs.
