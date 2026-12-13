# Fluko GPSR for WooCommerce

![Fluko GPSR for WooCommerce](.wordpress-org/banner-1544x500.png)

EU product safety data for WooCommerce: manufacturer, EU responsible person,
identifiers, warnings and safety documents on every product page, as Article
19 of the General Product Safety Regulation (EU) 2023/988 asks.

The plugin is free, there is no paid version. It helps you show the
information, it does not give legal advice.

## What it does

<img src=".wordpress-org/screenshot-1.png" alt="The product safety block on a product page" width="640">

- One directory of manufacturers, responsible persons and importers, with a
  check of every address.
- Values inherit from the variation, the product, a rule, the brand, the
  marketplace seller, the category or the store defaults, so most products
  need no data of their own.
- A block on the product page, a product tab, a summary line, a site editor
  block and a shortcode. Variations switch the block to their own data.
- The producer's durability guarantee, software updates, repair information
  and batteries, shown next to the product, in the cart and at checkout and
  copied to the order.
- Product recalls by batch: a notice on the structure of the EU form, emails
  to the affected customers, a recall page and a sales stop.
- Safety data in Google for WooCommerce, CTX Feed, Product Feed PRO and
  RexFeed.
- Seller dashboards in Dokan, WCFM and WC Vendors.
- An overview of the gaps, a weekly check with an email, a printable report
  and a CSV for market surveillance authorities.
- Moves the data over from Germanized, German Market, GPSR for WooCommerce by
  WP Desk and Euverify.

| Fields with inherited values | The directory |
|---|---|
| ![GPSR fields on the product screen](.wordpress-org/screenshot-2.png) | ![The directory of manufacturers and responsible persons](.wordpress-org/screenshot-3.png) |

| The overview | A product recall |
|---|---|
| ![Complete products and the most common gaps](.wordpress-org/screenshot-4.png) | ![The recall email as customers get it](.wordpress-org/screenshot-7.png) |

<img src=".wordpress-org/screenshot-8.png" alt="The Product safety page in a seller dashboard" width="820">

## Requirements

- WordPress 6.7 or newer
- WooCommerce 10.0 or newer
- PHP 8.1 or newer

## Installation

Download the archive from the release on this page and upload it on the
Plugins screen. Then add your manufacturers in WooCommerce > Fluko GPSR >
Directory, assign them under Settings, on brands and categories or with a
rule, and open the Overview to see what is still missing.

## Help

Questions and bug reports go to support@vitaliihura.com. Security issues go to
the same address with Security in the subject, see [SECURITY.md](SECURITY.md).

## For developers

The compiled scripts and styles in `assets/dist` are built from `assets/src`:

```bash
npm ci && npm run build
```

Storefront templates live in `templates`. A copy in
`yourtheme/fluko-gpsr-for-woocommerce/` takes their place. The data is kept in
open meta keys with the `_fluko_gpsr_` prefix, a missing key means the value
is inherited. Every hook appeared in 1.0.0, signatures stay stable within a
minor version.

| Hook | Type | What it is for |
|---|---|---|
| `fluko_gpsr_loaded` | action | Runs after the plugin has built its modules, add-ons hook in here: `$plugin` |
| `fluko_gpsr_party_saved` | action | A directory contact was created or changed: `$id` |
| `fluko_gpsr_product_refreshed` | action | A product or variation was checked again: `$post_id` |
| `fluko_gpsr_recount_finished` | action | The background check reached the last product: `$generation` |
| `fluko_gpsr_feed_changed` | action | Feed values changed without a product save: `$ids` |
| `fluko_gpsr_term_order` | filter | The order in which categories or brands are asked: `$terms`, `$product_id`, `$taxonomy` |
| `fluko_gpsr_template` | filter | The path of a storefront template: `$file`, `$name` |
| `fluko_gpsr_enqueue_styles` | filter | Whether the storefront CSS loads: `$enqueue`, `$style` |
| `fluko_gpsr_guarantee_notice_url` | filter | The EU page about the legal guarantee: `$url`, `$language` |
| `fluko_gpsr_marketplace_active` | filter | Whether a marketplace runs on the site: `$active` |
| `fluko_gpsr_is_seller` | filter | Whether a user is a marketplace seller: `$seller`, `$user_id` |

For example, a seller level for another marketplace plugin:

```php
add_filter( 'fluko_gpsr_marketplace_active', '__return_true' );
add_filter( 'fluko_gpsr_is_seller', function ( $seller, $user_id ) {
    return $seller || user_can( $user_id, 'my_marketplace_vendor' );
}, 10, 2 );
```

The background jobs `fluko_gpsr_recount`, `fluko_gpsr_recall_mail` and
`fluko_gpsr_transfer` run in the `fluko-gpsr` group of Action Scheduler.

## License

GPL-2.0-or-later, see [LICENSE](LICENSE). The GHS hazard pictograms are in the
public domain, the Inter and Unbounded fonts are under the SIL Open Font
License 1.1, see `licenses`.
