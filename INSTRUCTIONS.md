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
