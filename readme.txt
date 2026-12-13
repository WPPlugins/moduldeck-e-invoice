=== ModulDeck E-Invoice for WooCommerce ===
Contributors: lernmitki
Tags: invoice, woocommerce, zugferd, xrechnung, e-invoice
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.0.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

German PDF invoices and e-invoices (ZUGFeRD 2.0 + XRechnung 3.0) for WooCommerce with 3-click setup. Made in Germany.

== Description ==

**Since January 1, 2025, the e-invoice obligation is in effect.** Your WooCommerce shop must be able to receive and process e-invoices in EN 16931 format. Transitional rules for issuing e-invoices run until the end of 2026, and until the end of 2027 for businesses with a previous-year turnover of up to EUR 800,000.

**ModulDeck E-Invoice** is the solution: PDF invoices and e-invoices, set up in under 2 minutes. No subscription. No monthly fees.

= The Solution =

ModulDeck E-Invoice automatically generates **invoices** for every order:

* **ZUGFeRD 2.0 (EN 16931)** – Hybrid invoice: PDF with embedded XML
* **XRechnung 3.0** – Pure XML invoice for public sector clients
* **Integrity features** – SHA-256 hash values, sequential numbering, audit log
* **§14 UStG fields** – Your company data, number, date, line items and tax amounts on the invoice

= E-Invoice Compliance for Germany =

Since January 1, 2025, all German businesses must be able to receive e-invoices in EN 16931 format. Issuing them becomes mandatory in stages (2027 and 2028). ModulDeck E-Invoice supports both ZUGFeRD 2.0 and XRechnung 3.0 out of the box, with a 3-click setup.

WooCommerce is a trademark of Automattic Inc. This plugin is developed independently by ModulDeck and is not affiliated with or endorsed by WooCommerce or Automattic.

= Highlights =

* **3-click setup** – Enter company data, choose design, activate e-invoice. Done.
* **Automatic generation** – Invoice is created when order status changes
* **PDF via email** – Automatically attached to WooCommerce order confirmations
* **Customer download** – Invoice available in the "My Account" area
* **Accountant export** – ZIP with all PDFs, XMLs and GoBD audit log
* **Credit notes** – Automatically generated on refund with reference to the original invoice
* **Small business mode** – §19 UStG mode with one click
* **HPOS compatible** – Works with WooCommerce High Performance Order Storage
* **Made in Germany** – Developed for the DACH market, fully localized
* **No external services** – No external CDNs and no trackers, invoices are created on your own server

= Who is it for? =

* WooCommerce shop owners in Germany, Austria and Switzerland
* Small business owners and sole traders (§19 UStG)
* Agencies managing client shops
* Anyone who needs to comply with the e-invoice obligation from 2025

= Technical Details =

* PDF engine: dompdf (bundled, runs locally on your server)
* XML engine: horstoeko/zugferd (bundled, MIT license) with own CII fallback
* Profiles: ZUGFeRD EN 16931 (Comfort) and XRechnung 3.0, validated with the Mustang validator
* Tested with WooCommerce 11.2
* Security: Nonce verification, capability checks, path traversal protection, SSRF protection

== Installation ==

1. Upload the plugin or install it via the WordPress Plugin Installer
2. Activate the plugin
3. The setup wizard starts automatically:
   * **Step 1:** Enter company data (name, address, VAT ID)
   * **Step 2:** Choose invoice number format and color
   * **Step 3:** Enable ZUGFeRD, XRechnung and GoBD
4. Done! Invoices will now be created automatically.

= Bundled Libraries =

All required libraries are included in the plugin in the `vendor/` folder, no Composer installation is needed. They run locally on your server and do not contact any external service.

* dompdf/dompdf (LGPL-2.1) – PDF rendering – https://github.com/dompdf/dompdf
* horstoeko/zugferd (MIT) – ZUGFeRD and XRechnung XML – https://github.com/horstoeko/zugferd
* Further dependencies of these libraries (symfony, jms/serializer, setasign/fpdi, smalot/pdfparser, sabberworm/php-css-parser, masterminds/html5 and others) with their own open source licenses, see `vendor/composer/installed.json`

The XMP schema file of horstoeko/zugferd is shipped as `facturx_extension_schema.xml` (original name: `.xmp`, content unchanged). Development-only files of the libraries (tests, schematron and XSLT files, console scripts) are not part of the package.

The source of all libraries is available from the links above. The plugin can be rebuilt with `composer install --no-dev` using the included `composer.json`.

== Frequently Asked Questions ==

= Do I really need this plugin? =

That depends on your business. Since January 1, 2025, businesses in Germany must be able to receive e-invoices; issuing them becomes mandatory in stages (2027 and 2028). Please ask your tax advisor which rules apply to you.

= What is ZUGFeRD? =

ZUGFeRD 2.0 is a hybrid invoice format: a standard PDF invoice with an embedded XML file. Humans read the PDF, machines read the XML. It complies with the European standard EN 16931.

= What is XRechnung? =

XRechnung is the pure XML invoice format for public sector clients in Germany. If you deliver to government agencies, municipalities or federal institutions, you need XRechnung.

= Which GoBD-related features are included? =

ModulDeck E-Invoice generates sequential invoice numbers (race-condition-safe), calculates SHA-256 hash values for integrity verification and creates audit logs for accountants. GoBD compliance depends on your whole bookkeeping process; no plugin can guarantee it.

= Does it work with the small business regulation? =

Yes. In the setup or in the settings you can enable small business mode (§19 UStG). Invoices will then be created without VAT, with the legally required notice.

= Can I customize the invoice design? =

You can customize the primary color, logo and invoice number format. The layout is optimized for German invoices and complies with the requirements of §14 UStG.

= Does it work with HPOS? =

Yes, ModulDeck E-Invoice is fully compatible with WooCommerce High Performance Order Storage (Custom Order Tables).

= Where are the invoices stored? =

In the WordPress uploads directory under `/wp-content/uploads/moduldeck-e-invoice/`. Every invoice is stored in its own non-guessable subfolder, and the plugin writes a `.htaccess` (Apache) and an `index.php` into the folders. Downloads are handled through secure PHP handlers with nonce verification.

**nginx servers ignore .htaccess.** If your site runs on nginx, add this rule to your server configuration so that the folder can never be opened directly:

`location ~* ^/wp-content/uploads/moduldeck-e-invoice/ { deny all; return 403; }`

== Screenshots ==

1. **3-Click Setup Wizard** – Company data, design and e-invoice format configured in under 2 minutes
2. **Invoice Overview** – All invoices at a glance: status, amount, date, one-click download
3. **Settings** – Company data, invoice number format, ZUGFeRD/XRechnung, automation
4. **PDF Invoice** – Professional German layout with all mandatory fields per §14 UStG
5. **WooCommerce Integration** – Create and manage invoices directly in the order view
6. **Accountant Export** – ZIP with PDFs, XML files and GoBD audit log
7. **Customer Download** – Invoice in the "My Account" area for your customers

== Changelog ==

= 1.0.3 =
* Security: Invoice folder names are derived from a random key owned by the plugin, not from the WordPress authentication salts
* Fix: The setup wizard page now has a browser title
* Fix: ZUGFeRD profile mapping used wrong numbers for the current library, invoices carried the XRechnung 1.2 identifier instead of EN 16931
* Fix: XRechnung now generated with the XRechnung 3.0 profile of the library, passes the Mustang validator (before: 6 errors)
* Fix: Zero-rate and small business invoices (§19 UStG) now use correct tax categories with the legally required exemption note
* Fix: Electronic addresses, payment instructions (IBAN/BIC) and delivery date are now part of the invoice XML
* Fix: Invoice creation no longer aborts if the XRechnung library call fails
* Change: dompdf updated to 3.x (2.x has known security advisories)
* Fix: Without a company name in the settings no invoice is created, and an error during invoice creation no longer interrupts the order status change
* Change: Plugin renamed to "ModulDeck E-Invoice for WooCommerce" (slug moduldeck-e-invoice), internal prefix changed to mdei_
* Change: Libraries are now bundled in the plugin

= 1.0.2 =
* Fix: Moved inline <style> from setup wizard to properly enqueued CSS file
* Fix: Moved inline <script> from setup wizard to properly enqueued JS file
* Fix: Removed competitor comparisons from plugin description

= 1.0.1 =
* Fix: Replaced date() with gmdate() for timezone consistency
* Fix: Added wp_unslash() and proper sanitization for all $_GET/$_POST inputs
* Fix: Replaced wp_redirect() with wp_safe_redirect() throughout
* Fix: Added ABSPATH check to all index.php placeholder files
* Fix: Replaced unlink() with wp_delete_file()
* Fix: Added phpcs:ignore comments for readfile() PDF streaming
* Fix: Added escaping for all echo statements

= 1.0.0 =
* Initial release
* PDF invoices with professional German layout
* ZUGFeRD 2.0 (EN 16931) – Hybrid PDF with embedded CII-XML
* XRechnung 3.0 – Pure XML for public sector clients
* Sequential invoice numbers (thread-safe)
* SHA-256 hash values and audit log
* Automatic generation on order status change
* Credit notes with negative amounts and original reference
* Small business regulation (§19 UStG)
* PDF attachment to WooCommerce emails
* Customer download in "My Account" area
* ZIP export with PDFs, XMLs and audit log
* 3-step setup wizard
* HPOS compatibility
* Mixed tax rate support (7% / 19%)

== Upgrade Notice ==

= 1.0.3 =
Important fix for ZUGFeRD and XRechnung output and updated PDF library. Update recommended.

= 1.0.2 =
CSS and JS moved to enqueued files. Competitor comparison removed per plugin guidelines.

= 1.0.1 =
Maintenance release with Plugin Check compliance fixes. Update recommended.

= 1.0.0 =
Initial release. Install and run the setup wizard.
