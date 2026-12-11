# VOS Discount Badge

A WooCommerce plugin that shows a **discount percentage badge** (for example `-25%`) over product images, with optional **temporary ribbons** for campaigns and **click analytics** to see what works.

[Leer en español](README.es.md)

## Requirements

- WordPress 6.0 or later (developed and tested on WordPress 7.0)
- WooCommerce, active (tested with the current release as of November 2026)
- PHP 7.4 or later (checked for 7.4+ compatibility; tested on PHP 8.3)

## Installation

1. Upload the plugin zip in **Plugins → Add New → Upload Plugin**, or copy the `vos-discount-badge` folder to `wp-content/plugins/`.
2. Activate it. WooCommerce must be active.
3. Configure it in **WooCommerce → Discount badges**.

## How the percentage is calculated

The badge always shows a whole number, rounded normally (0.5 and above rounds up). A discount that rounds to 0% is not shown.

| Product type | Percentage shown |
|---|---|
| Simple | Discount between the regular price and the current price |
| Variable | The **largest** discount among the variations that are in stock |
| Grouped | The **average** discount of the children that are on sale (children without a discount are ignored) |
| External / affiliate | Not applicable |

Out-of-stock products get no badge. Variations and grouped children that are out of stock are ignored; products on backorder count as available.

## Where it appears

The badge is anchored to the top-left corner of the product image in the shop, category/tag archives, WooCommerce shortcodes, related products, product blocks and on the single product page. It works with classic and block themes, and it hides WooCommerce's native "Sale!" badge.

## Customization

- **Shape:** pill, rectangle, circle, pointed tag, vertical ribbon, semicircle, wavy star and corner triangle.
- **Color:** either **by percentage range** (1 to 10 intervals, calculated automatically from 1% to 100%, one color each) or **by category** (an ordered list of parent categories with a color each, plus a default color; products in a subcategory use their parent category's color; the first matching rule wins).
- **Typography:** size (10–32 px), normal / bold / italic and a choice of system fonts. No external fonts are loaded.
- **Animation:** pulse, shine or gentle shake. Animations are disabled for visitors who prefer reduced motion.
- **Live preview** on the settings screen.

## Temporary ribbons

Create campaigns in **WooCommerce → Temporary ribbons**. Each campaign has:

- a text (up to 30 characters) and background/text colors,
- a start and an end date and time, in the site time zone,
- the products it applies to, and optionally whole categories (subcategories included) or tags,
- a priority: if a product is in several active campaigns, the lowest number wins.

The ribbon is a full-width strip at the bottom of the product image. It appears in listings (shop, archives, shortcodes, related products and product blocks) but **not** on the single product page. A campaign is shown only while it is published and the current time is inside its period; it needs text, a period and at least one product, category or tag.

> If you use a page cache, purge it when a campaign starts or ends: the ribbon is decided when the page is rendered.

## Click analytics

The plugin counts clicks on products that show a badge or a ribbon (clicking the image or the title; the *Add to cart* button is not counted) and reports them in **WooCommerce → Badge statistics**, by percentage range, by category color and by ribbon campaign.

- **Click rate** = sessions with at least one click ÷ sessions that saw that option. A session that sees several options counts once in each.
- A **session** is a visit that ends after 30 minutes of inactivity, tracked with a first-party cookie holding a random ID. No IP addresses, user IDs or other personal data are stored: only daily counters (sessions, clicks, sessions with a click) per option. Data older than 400 days is deleted automatically.
- Rows with fewer than 100 sessions are marked as unreliable.
- Depending on your country, the cookie may require a cookie notice. You can turn analytics off, and by default visits from administrators and shop managers are not counted.

## Performance

- The list of active campaigns is cached and expires exactly when the next campaign starts or ends; it is refreshed whenever a campaign is saved, published, unpublished, trashed or deleted.
- Variable products read the stock of their variations with a single query.
- The analytics script loads only on WooCommerce pages and on pages that actually render a badge or ribbon.

## Security

- All settings and campaign changes require the `manage_woocommerce` capability and a nonce.
- Output is escaped, input is sanitized and database queries are prepared.
- The public analytics endpoint (`POST /wp-json/vos-db/v1/event`) accepts only keys that correspond to something that exists (a possible percentage range, a product category or a campaign), limits the request size, rejects requests whose `Origin` is another site and ignores bots.
- It is a public endpoint, so a determined visitor could inflate the counters of real keys with repeated requests. If that matters to you, rate-limit it at the server or firewall level.
- The `vos_db_allowed_origin_hosts` filter lets you allow additional hosts (for example a CDN domain) in the origin check.

## Translations

The plugin's source language is English and a Spanish translation is included (`es_ES` plus regional variants such as `es_CL`, `es_MX` and `es_AR`). To add a language, translate `languages/vos-discount-badge.pot` with Poedit or Loco Translate and save the files as `vos-discount-badge-<locale>.po/.mo`.

## Uninstalling

By default the settings, campaigns and statistics are kept when you delete the plugin. Check **Delete all data when the plugin is uninstalled** in the settings first if you want everything removed.

## Known limitations

- Themes that replace WooCommerce's standard product gallery on the single product page will not show the badge there (listings are not affected).
- The client-rendered *All Products* block and the legacy product grid blocks are not supported.
- Without server-side rate limiting, analytics counters can be inflated by a determined visitor (see Security).
- A/B testing of badges is not included.

## For developers

- Campaigns are stored in the `vos_db_campaign` post type; statistics in the `{prefix}vos_db_stats` table; settings in the `vos_db_settings` option.
- `.phpcs.xml.dist` is a PHP_CodeSniffer ruleset with the WordPress security and database rules: `phpcs --standard=.phpcs.xml.dist`.

See [CHANGELOG.md](CHANGELOG.md) for the release history.
