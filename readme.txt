=== Fluko GPSR for WooCommerce ===
Contributors: vitaliihura
Tags: gpsr,product safety,manufacturer,eu compliance,woocommerce
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show EU GPSR product safety information in WooCommerce: manufacturer, EU responsible person, product identifiers and safety warnings.

== Description ==

Since 13 December 2024 every product sold online in the EU has to show who made it, who is responsible for it in the EU, how to identify it and how to use it safely. This is Article 19 of the General Product Safety Regulation (EU) 2023/988, GPSR for short.

The plugin keeps this information in one place and shows it on every product page. You enter each manufacturer and responsible person once, assign them to whole categories or brands, and the plugin tells you which products still miss something.

The plugin is free, there is no paid version. It helps you show the information, it does not give legal advice: what a product needs is for you or your advisor to decide.

= Contacts in one directory =

* Manufacturers, EU responsible persons and importers with postal and electronic address.
* Each contact is checked: missing address or country, an address outside the EU, a wrong email or contact form link.
* Change an address once and every product that uses the contact shows the new one.

= Assign once, inherit everywhere =

* Values come from the variation, the product, a rule, the brand, the marketplace seller, the category or the store defaults, in that order.
* Rules match products by category, brand, tag, attribute value, shipping class or SKU prefix and keep working for products you add later.
* The product screen shows where each inherited value comes from.

= On the product page =

* An open block under the product summary by default. It can also go into the summary, into a product tab, or anywhere with the Product safety block or the `[fluko_gpsr]` shortcode.
* Manufacturer, responsible person, importer, type or model, GTIN and MPN, warnings, the nine GHS hazard pictograms and safety documents.
* Variations switch the block to their own data.
* Follows your theme or uses the Fluko style. Templates can be changed in your theme.
* Adds the manufacturer to the schema.org product data and the GPSR fields to the Store API.

= Know what is missing =

* A GPSR column and filter in the product list, an overview with the share of complete products and the most common gaps.
* A weekly or daily check of the whole catalogue with an email about new gaps.
* A report for market surveillance authorities: a printable page your browser saves as PDF, and a CSV file.

= Durability guarantee, repair and batteries =

* Fields for the producer's durability guarantee, software updates, repairability class, spare parts and repair, and batteries. They inherit like the other data.
* The guarantee shows next to the product, in the cart and at checkout, including the checkout block, and is copied to the order line.
* Order emails link to the EU page about the legal guarantee in the language of the site and say how to return waste batteries free of charge.

= Product recalls =

* A batch or serial number on products and variations. Each order line keeps the batch it was sold with, and it can be corrected in the order.
* A recall notice built on the structure of the EU recall form. The plugin checks the required parts and the words the regulation does not allow in a recall notice.
* Emails to the affected customers in batches, with a note in each order, a notice on the product page, a recall page with the `[fluko_gpsr_recalls]` shortcode and an optional sales stop.
* A CSV of the affected customers and a data sheet by country for the Safety Business Gateway.

= Product feeds =

* Google for WooCommerce gets the manufacturer, responsible person, importer, model, pictograms and warnings as product details, and PDF documents as document links.
* CTX Feed, Product Feed PRO and RexFeed get Fluko GPSR sources for their field mapping.
* Other feed plugins can read the values from product meta.
* Feeds get the inherited values, so products that take their data from a brand, category or rule are complete in the feed too.

= Marketplaces =

* Sellers on Dokan, WCFM and WC Vendors fill in the safety data in their own dashboard: on the product and on a Product safety page with their gaps, store defaults and contacts.
* Sellers pick their own contacts or the ones you share with them, and attach only documents they uploaded.
* The product list filters by seller and the overview shows the gaps of each seller.

= Move in from another plugin =

* Takes over the GPSR data of Germanized, German Market, GPSR for WooCommerce by WP Desk and Euverify. A dry run shows what moves before anything is written.
* GPSR columns in the WooCommerce product CSV export and import, and a CSV of the directory.

= Multilingual stores =

WPML and Polylang read the included `wpml-config.xml`: contacts and identifiers are copied to translations, warnings and documents are translated per language.

= Logs and diagnostics =

The plugin keeps its own log of errors and warnings and reports problems in Tools > Site Health. WooCommerce > Fluko GPSR > Diagnostics shows recent errors, the log and a debug mode that switches itself off. No personal data is written to the log.

= Source code =

The full source, including the uncompressed JavaScript and SCSS in `assets/src`, is in this plugin and on GitHub: https://github.com/vitaliihura/fluko-gpsr-for-woocommerce-pb. To build the assets run `npm ci && npm run build`.

= Hazard pictograms =

The nine GHS hazard pictograms come from Wikimedia Commons, where they are in the public domain. The symbols are defined by the UN Globally Harmonized System (GHS).

= Fonts =

The settings screens use the Inter and Unbounded fonts, bundled with the plugin and loaded only on its own admin screens. Both are licensed under the SIL Open Font License 1.1: https://openfontlicense.org.

== Installation ==

1. Install and activate the plugin. WooCommerce has to be active.
2. Open WooCommerce > Fluko GPSR > Directory and add your manufacturers and responsible persons.
3. Assign them under Settings > Store defaults, on brands and categories, or with a rule.
4. Open the Overview to see which products still miss something.

== Frequently Asked Questions ==

= What are the requirements? =

WordPress 6.7 or newer, WooCommerce 10.0 or newer and PHP 8.1 or newer.

= Does every product need a responsible person in the EU? =

Only when the manufacturer is outside the EU. An importer in the EU covers this too. The directory marks contacts outside the EU, and the check reports their products when neither a responsible person nor an importer is set.

= Some products are not covered by GPSR. =

Mark them as outside GPSR on the product, the category or the brand, or with a rule. They are left out of the checks and the block.

= Can my theme change the storefront markup? =

Yes. Copy a file from the plugin `templates` folder to `yourtheme/fluko-gpsr-for-woocommerce/` and edit the copy.

= I already use Germanized, German Market or another GPSR plugin. Do I start over? =

No. WooCommerce > Fluko GPSR > Import reads the data of Germanized, German Market, GPSR for WooCommerce by WP Desk and Euverify. A check shows what would move first, including how addresses written as one block of text get split into fields. Values you already set here are kept, and the other plugin keeps its data until you remove it.

= Can I edit GPSR data in a spreadsheet? =

Yes. The product export and import of WooCommerce get GPSR columns, and the directory of manufacturers and responsible persons has its own CSV download and upload on the Import tab.

= Can I assign a manufacturer to many products at once? =

Yes, in three ways: on a brand or category, as a store default, or with a rule under WooCommerce > Fluko GPSR > Rules. A rule matches products by category, brand, tag, attribute value, shipping class or SKU prefix and keeps working for new products.

= What do I send when a market surveillance authority asks? =

WooCommerce > Fluko GPSR > Overview has a printable report, which your browser saves as PDF, and a CSV download. Both list every published product and variation with its manufacturer, responsible person, identifiers, warnings and check result.

= How do I show the block somewhere else? =

Use the Product safety block in the site editor or the shortcode `[fluko_gpsr]`. Pass `product="123"` to show another product, or `title=""` to drop the heading.

= How do I recall a product? =

Open WooCommerce > Fluko GPSR > Recalls, pick the products, batches and sales period, describe the hazard and what customers should do. The plugin checks the notice, shows the email and sends it to the customers who bought the affected products. Deciding on the recall and reporting it to the authorities in the Safety Business Gateway stays with you.

= Does it work on a marketplace? =

Yes, with Dokan, WCFM and WC Vendors. Sellers get the fields on their product form and a Product safety page in their dashboard. Their store defaults apply to their own products only.

= Does the plugin send data anywhere? =

The plugin itself does not connect to outside services. When the Google for WooCommerce option is on, that plugin sends the safety data to Merchant Center along with the rest of the product. The gap report and recall emails go through your own site.

= Where do I get help? =

Ask in the support forum of the plugin. For anything you would rather not post in public, write to support@vitaliihura.com.

= How do I report a security issue? =

Write to support@vitaliihura.com with Security in the subject, not to the public support forum.

== Screenshots ==

1. The product safety block on a product page.
2. GPSR fields on the product screen with inherited values and where they come from.
3. The directory of manufacturers and responsible persons with contact checks.
4. The overview: complete products, the most common gaps and the report for authorities.
5. A rule that assigns contacts to products by brand, tag or SKU prefix.
6. The report for market surveillance authorities, ready to print or save as PDF.
7. A product recall: the email to customers as a preview, with publishing and the links for the authorities.
8. The Product safety page in a seller dashboard.

== Changelog ==

= 1.0.0 =
* First release.
