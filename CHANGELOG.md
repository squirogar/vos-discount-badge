# Changelog

## 1.0.0

First release.

### Discount badge
- Discount percentage badge over product images (shop, archives, shortcodes, related products, product blocks and single product page), for classic and block themes.
- Percentage rules per product type: simple, variable (largest among in-stock variations), grouped (average of children on sale) and external (not applicable); normal rounding and no badge below 1%; out-of-stock products excluded.
- Native "Sale!" badge hidden.
- Eight shapes, color by percentage range (1–10 automatic intervals) or by parent category (ordered rules, default color), system-font typography, pulse / shine / gentle-shake animations that respect reduced motion, and a live preview in the settings screen.

### Temporary ribbons
- Campaigns with text, colors, start/end in the site time zone, products, categories (with subcategories) or tags, and priority; shown in listings only; cached list of active campaigns that refreshes itself.

### Analytics
- Click analytics by percentage range, category color and ribbon campaign, with click rate per session, a statistics screen, a 30-minute anonymous session cookie, administrator exclusion and 400-day retention.

### Quality
- Hardened public endpoint (known keys only, size and origin checks, bot filtering).
- WordPress security, database and internationalization coding-standard checks clean; PHP 7.4+ compatible.
- English source strings with a Spanish translation and regional variants; translation template included.
- Clean uninstall with an opt-in option to delete all data; declared compatibility with HPOS and cart/checkout blocks.
