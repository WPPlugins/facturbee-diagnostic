=== FacturBee Diagnostic ===
Contributors: facturbee
Tags: woocommerce, e-invoicing, e-reporting, france, vat
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Is your French WooCommerce store ready for e-invoicing and e-reporting on 1 September 2027? A free, read-only readiness report.

== Description ==

**This plugin is made for WooCommerce stores run by businesses established in France. Its report is displayed in French.**

From 1 September 2027, French small and medium-sized businesses and micro-businesses will have to issue their business-to-business invoices electronically, and to send the tax administration the data of their sales to consumers (e-reporting), through an accredited platform ("plateforme agréée"). Businesses under the VAT exemption scheme ("franchise en base de TVA") are also concerned.

These are the rules in force on 25 November 2026. The 2027 Finance Bill, under discussion in the French Parliament, could change them, in particular for businesses under the VAT exemption scheme. The report says so, and the plugin will be updated if the law changes.

FacturBee Diagnostic adds a **WooCommerce > Diagnostic 2027** page that reads your store and tells you where you stand.

Five checks, each with a status (ready, to check, to fix) and a plain-language explanation:

* **Seller identity**: your business name, address and identification number (SIREN or SIRET).
* **VAT scheme and reporting frequency**: inferred from the WooCommerce tax settings. Taxes disabled means you are probably under the VAT exemption scheme, hence one transmission every two months.
* **Invoices and numbering**: detects a known invoicing plugin and, with PDF Invoices & Packing Slips for WooCommerce, looks for gaps and duplicates in your recent invoice numbers.
* **Consumers or businesses**: the share of your recent sales made to consumers and to businesses, to tell whether e-reporting, e-invoicing, or both apply to you.
* **Refunds**: flagged as a point of attention.

= What this plugin does not do =

* It **changes nothing**: no order, no setting, no stored data.
* It **sends nothing**: no call to any external service, no data collection, no tracking.
* It **reports nothing to the tax administration** and does not make you compliant: it is a status check.
* It is **not tax advice**. The report is an indication, based only on what your store makes readable. Your accountant and the official pages prevail.

Every feature of the plugin is free and available as soon as it is installed.

= Where the rules come from =

The dates, reporting frequencies and invoice requirements shown in the report come from impots.gouv.fr and economie.gouv.fr (read in November 2026). The links are listed at the bottom of the report.

= About FacturBee =

FacturBee is an upcoming WooCommerce plugin that will send your sales to your accredited platform automatically. FacturBee is not an accredited platform: it connects to one. A link at the bottom of the report lets you join the waiting list on facturbee.fr; nothing is sent unless you click it. That link carries a fixed campaign tag (`utm_source=plugin-diagnostic&utm_medium=plugin`), the same for everyone, so that we know the visit came from the plugin. It contains nothing about you or your store.

== Installation ==

1. Install and activate WooCommerce.
2. Install FacturBee Diagnostic from Plugins > Add New, then activate it.
3. Open WooCommerce > Diagnostic 2027.

There is nothing to configure.

== Frequently Asked Questions ==

= I am a micro-entrepreneur under the VAT exemption scheme. Am I concerned? =

Yes, under the rules in force on 25 November 2026: the reform applies to every business subject to VAT, including those under the "franchise en base" scheme. The report shows the matching reporting frequency. The 2027 Finance Bill, still under discussion, could change this.

= Does the plugin change my store? =

No. It reads your settings and recent orders each time the page is displayed, and stores nothing. Uninstalling it leaves nothing behind.

= Does my data leave my site? =

No. The analysis runs entirely on your site. The plugin calls no external service.

= Which orders are analysed? =

Orders with the "processing" and "completed" statuses from the last 30 days, 90 days or 12 months, as you choose. To stay fast on large stores, the analysis stops at the 500 most recent orders.

= How does the plugin recognise a sale to a business? =

By a company name, a VAT number or a SIRET number on the order. It is a hint, not a certainty.

= Which invoicing plugins are recognised? =

PDF Invoices & Packing Slips for WooCommerce (whose numbering is checked), and the invoicing plugins by WebToffee and YITH as well as Invoices for WooCommerce (presence only).

= Is it compatible with High-Performance Order Storage (HPOS)? =

Yes. It only reads orders through WooCommerce functions.

= Does a "ready" status guarantee compliance? =

No. It only means the report found nothing to flag on that point.

= Why is the report in French? =

E-invoicing only concerns businesses established in France (a business established abroad can only fall under e-reporting), so the report is written for French merchants.

== Screenshots ==

1. The readiness report in WooCommerce > Diagnostic 2027.

== Changelog ==

= 1.0.0 =
* First release: five read-only checks.

== Upgrade Notice ==

= 1.0.0 =
First release.
