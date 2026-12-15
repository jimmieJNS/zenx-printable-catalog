# zenX Printable Catalog — Instructions

Version v1.0.0 · Requires Zen Cart 2.2.0, 2.2.1 or 2.2.2 · Author: zenX

## What it does

Admin printable catalog builder at **Tools > Printable Catalog**: pick a category and/or brand, choose whether to include pictures, prices, model and stock, then get a print view with print CSS and a PDF download. Large catalogs are built in chunks so the page does not time out.

## Requirements

Zen Cart 2.2.x only. No other plugin required.

## Install

1. In your Zen Cart admin, go to **Modules > Plugin Manager**.
2. If the plugin is already listed, skip to step 4. Otherwise, upload the
   plugin folder (`JnsPrintableCatalog`) into your store's
   `zc_plugins/` directory, keeping the version folder inside it
   (`zc_plugins/JnsPrintableCatalog/v1.0.0/`).
3. In **Modules > Plugin Manager**, find the plugin in the list and click
   **Install**. The installer creates the tables and settings it needs.
4. If your admin profile does not see the new menu item, go to
   **Admin > Admins > Admin Profiles**, edit your profile, and tick the
   new page.
5. Test on a copy of your store first if you can, and take a backup
   (files + database) before installing any plugin.

## Uninstall

Go to **Modules > Plugin Manager**, select the plugin and click
**Uninstall**. Uninstalling removes the plugin's files from the store
and its admin pages. Check the plugin's own notes below for anything
it stores in the database that uninstalling does or does not remove.

## Configure

There are no settings to configure. Category, brand and what to include are chosen on the builder page each time.

## How to use it

1. Go to **Tools > Printable Catalog**.
2. Pick a category and/or a brand (or all products).
3. Tick pictures, prices, model and stock as needed.
4. Open the print view and print it, or download the PDF.

Day to day: use it for a printed handout, a trade-show price list, or a PDF to email a customer.

## Notes and conflicts

Very large catalogs are chunked; let the build finish before printing. Prices shown are the store prices at the time you build it.

---
*zenX plugin for Zen Cart. Install on a test copy of your store first, and keep a backup.*

## License

Licensed under the GNU General Public License v2.0 — see LICENSE.

## Install

1. Back up your store files and database first, and test on a copy of your store if you can.
2. Unzip the package and upload the `JnsPrintableCatalog` folder into your Zen Cart `zc_plugins/` directory so the plugin files sit at exactly `zc_plugins/JnsPrintableCatalog/v1.0.0/` (with `manifest.php` inside that `v1.0.0` folder). Do not copy its `admin/` or `catalog/` files into your store's core folders — this is an encapsulated plugin and no core files are edited.
3. In Zen Cart admin go to **Modules > Plugin Manager**, find **zenX Printable Catalog**, and click **Install**.
4. If your admin profile does not see the new menu item, go to **Admin > Admins > Admin Profiles**, edit your profile, and tick the new page (the Superuser profile is granted automatically).
5. Open **Tools > Printable Catalog**, pick a category and/or brand, choose pictures/prices/model/stock, then open the print view or download the PDF. PDF download uses the FPDF library if your Zen Cart admin includes it (`admin/includes/classes/fpdf/fpdf.php`); if it does not, the plugin says so and the print view (print to PDF from your browser) still works.

## Upgrade

1. Back up files and database.
2. Replace the contents of `zc_plugins/JnsPrintableCatalog/v1.0.0/` with the new package's `v1.0.0` contents (or, for a future version, upload the new version folder beside the old one, e.g. `zc_plugins/JnsPrintableCatalog/v1.1.0/`).
3. In **Modules > Plugin Manager**, run **Upgrade** if offered, otherwise **Install** again. The installer is idempotent: existing tables, settings and data are kept, and only missing pieces are created.
- This plugin no longer removes any other plugin's admin menu pages on install. If an older build removed Printable Price List menu pages on your store, reinstalling that plugin (or re-registering its pages) brings them back; its old `PL_*` configuration rows were left untouched.

## Uninstall

In **Modules > Plugin Manager**, select **zenX Printable Catalog** and click **Uninstall**, then delete the `zc_plugins/JnsPrintableCatalog/` folder if Plugin Manager leaves it behind. Uninstalling removes the admin page registration only. No other plugin's pages or settings are touched.

## Purge / data retention

Retained after uninstall: nothing. This plugin creates no tables, no configuration keys and no files (PDF thumbnails use temporary files that are deleted immediately). There is nothing to purge; deleting `zc_plugins/JnsPrintableCatalog/` after uninstall removes it completely. In the SQL below, replace `prefix_` with your store's actual `DB_PREFIX` value from `includes/configure.php` (on many stores it is empty, in which case delete `prefix_` entirely). Take a database backup before running any purge SQL; purging is permanent and cannot be undone by reinstalling.

## External services

None. No external service is contacted and no data leaves your store; the catalog is built from your own product data, and images are read from your own `images/` folder.
