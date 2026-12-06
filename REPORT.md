# Mindzer Magento 2 Developer Assessment Report

**Candidate:** Hazem Adel Salah
**Repository:** https://github.com/HahasDev/mindzer-assessment

---

## Summary of Parts Completed

- [x] **Part 1:** Project setup, Hyva theme, and `Mindzer/hyva-child` theme (~4.5 hours)
- [x] **Part 2:** Fix `Mindzer_GiftMessagePlus` (~2 hours)
- [x] **Part 3:** Fix slow category pages (`Mindzer_EcoRating`) (~1.5 hours)
- [x] **Part 4:** Frequently Bought Together block (~2 hours)
- [x] **Part 5:** Supplier API module (~1.5 hours)

---

## Part 1: Project Setup

**Time spent:** ~4.5 hours

### What I Did
1. Set up WSL2 (Ubuntu) with Docker Desktop on Windows and initialized the project using `markshust/docker-magento` with Magento Open Source 2.4.9 and sample data.
2. Installed `hyva-themes/magento2-default-theme` (1.5.5) via Hyva Private Packagist.
3. Created a child theme at `src/app/design/frontend/Mindzer/hyva-child` (inheriting `Hyva/default`), compiled its Tailwind CSS, and activated it under **Content > Design > Configuration**.
4. Added the unmodified `Mindzer_EcoRating` and `Mindzer_GiftMessagePlus` modules under `src/app/code/Mindzer/`.

### Problems Hit During Setup & How I Solved Them
1. **Docker socket permission denied in WSL2:** Running `onelinesetup` failed with `permission denied while trying to connect to the docker API at unix:///var/run/docker.sock`.
   - **Fix:** Added my Ubuntu user to the `docker` group (`sudo usermod -aG docker $USER && newgrp docker`) and verified with `docker ps`.
2. **MariaDB crash (`ibdata1` corruption):** On first boot, the `db` container timed out during initialization, leaving a zero-byte `ibdata1` file in the Docker volume (`Data structure corruption`).
   - **Fix:** Wiped the corrupted volume (`docker compose down -v`), started `db` alone first (`docker compose up -d db`) until healthy, then started the rest of the stack with `bin/start`.
3. **Cached Composer credentials (HTTP 401):** Initial typos/placeholders were cached in `auth.json` and reused by Composer.
   - **Fix:** Overwrote the local credentials directly with `bin/composer config --auth` using the Adobe Marketplace and Hyva Packagist keys.
4. **`magento.test` unreachable in Windows Chrome (`DNS_PROBE_FINISHED_NXDOMAIN`):** `docker-magento` updated Ubuntu's `/etc/hosts`, not the Windows `hosts` file.
   - **Fix:** Added `127.0.0.1 magento.test` to `C:\Windows\System32\drivers\etc\hosts` from an elevated PowerShell prompt.
5. **Tailwind build 404 (`npx hyva-sources`):** Running `bin/hyva-build` failed with 404 because `node_modules` was not installed yet in the child theme's `web/tailwind` directory.
   - **Fix:** Synced `vendor/hyva-themes` to the host (`bin/copyfromcontainer vendor/hyva-themes`) and ran `npm install && npm run build` inside `app/design/frontend/Mindzer/hyva-child/web/tailwind`.
6. **Admin login lockout & host file ownership:** Needed a local admin account and hit `Permission denied` when unzipping modules into `src/app/`.
   - **Fix:** Created/unlocked a local admin user via `bin/magento admin:user:create`, and fixed host ownership with `sudo chown -R $USER:$USER src/app`.
7. **Default `.gitignore` ignored `src/`:** `docker-magento` ignores `src/` by default, which hid the child theme and modules from Git.
   - **Fix:** Updated `.gitignore` to track `src/app/code/`, `src/app/design/`, `src/app/etc/config.php`, `src/composer.json`, and `src/composer.lock` while still ignoring `vendor/`, `var/`, `generated/`, `node_modules/`, and `src/app/etc/env.php`.

---

## Part 2: Fix `Mindzer_GiftMessagePlus`

**Time spent:** ~2 hours

### Problem 1: Cart page crashes with a `ReflectionException`
- **Symptom:** Opening `/checkout/cart/` threw `ReflectionException: Class "Mindzer\GiftMessagePlus\Model\GiftConfig" does not exist`.
- **How I found it:** Switched Magento to developer mode (`bin/magento deploy:mode:set developer`) and reproduced the error on `/checkout/cart/`, then searched the module for `GiftConfig`.
- **Root cause:** `etc/di.xml` injected `Mindzer\GiftMessagePlus\Model\GiftConfig` into `CartGiftSummary`, but the actual class is `Mindzer\GiftMessagePlus\Model\Config`.
- **Fix:** Updated the argument in `etc/di.xml` to `Mindzer\GiftMessagePlus\Model\Config`.

### Problem 2: Gift message form missing on product pages
- **Symptom:** The "Make it a gift" form did not render anywhere on product pages.
- **How I found it:** Inspected `view/frontend/layout/catalog_product_view.xml` and compared its container name against Hyva's `catalog_product_view.xml`.
- **Root cause:** The layout referenced `product.info.gift.options`, which does not exist in Hyva, so Magento silently skipped the block.
- **Fix:** Updated `catalog_product_view.xml` to target `<referenceContainer name="product.info.additional">` so the form renders inside the product info area.

### Problem 3: Gift message and gift wrap not saved when adding to cart
- **Symptom:** Submitting the gift form on a product page resulted in `NULL`/`0` in `quote_item` (`mindzer_gift_message`, `mindzer_gift_wrap`), so nothing appeared in the cart summary or totals.
- **How I found it:** Checked `quote_item` in MySQL and inspected `Plugin/Quote/ItemProcessorPlugin.php` against `Magento\Quote\Model\Quote\Item\Processor`.
- **Root cause:** The plugin defined `afterPrepareItem()`, whereas Magento's `Processor` method is named `prepare()`, so the plugin never fired. (Also ran `setup:upgrade` so `db_schema.xml` created the missing `quote_item` and `sales_order_item` columns.)
- **Fix:** Renamed `afterPrepareItem` to `afterPrepare`, cleared `generated/code/*`, and verified the values saved in `quote_item` and rendered in `/checkout/cart/`.

### Problem 4: Store-view configuration scope ignored
- **Symptom:** `Config::isEnabled($storeId)` and `Config::getWrapFee($storeId)` ignored store-level overrides.
- **How I found it:** Reviewed `Model/Config.php` while tracing how `CartGiftSummary` and `GiftWrapFee` read settings.
- **Root cause:** Both methods accepted `?int $storeId = null` but called `ScopeConfigInterface` without passing `ScopeInterface::SCOPE_STORE` and `$storeId`.
- **Fix:** Passed `ScopeInterface::SCOPE_STORE, $storeId` to `isSetFlag()` and `getValue()` in `Model/Config.php`.

---

## Part 3: Fix Slow Category Pages (`Mindzer_EcoRating`)

**Time spent:** ~1.5 hours

### What Was Slowing the Pages Down & Evidence
Testing `/women/tops-women/jackets-women.html?nocache=1` with `curl` showed a **119.97s** load time. Profiling `EmissionCalculator` directly (`12x EmissionCalculator` CLI run) took **2.48s**, showing two combined bottlenecks:
1. **Full Page Cache disabled (`catalog_category_view.xml`):** `cacheable="false"` on `mindzer.eco.panel` forced Magento to bypass Full Page Cache for the entire category page on every request.
2. **N+1 `productRepository->getById(..., forceReload: true)` queries (`CategoryEcoPanel.php` & `EcoRatingCalculator.php`):** `CategoryEcoPanel` fetched only IDs and reloaded every product with `forceReload = true`, then `EcoRatingCalculator` reloaded every configurable child variant the same way (100+ extra queries per page load) while re-reading `material` attribute metadata on every product.
3. **250,000-iteration Monte Carlo loop (`EmissionCalculator.php`):** Ran 250,000 Gaussian samples and `sort()` per product (~2.48s for 12 products), even though `$co2` cancels out of `($p95 - $p5) / $co2`, making the confidence spread a mathematical constant.

### What I Changed
1. Removed `cacheable="false"` from `view/frontend/layout/catalog_category_view.xml` and added block caching (`cache_lifetime = 3600` + `getCacheKeyInfo()`) in `CategoryEcoPanel.php`.
2. Updated `CategoryEcoPanel::getRatings()` to load `name`, `material`, `weight`, `eco_collection`, and `performance_fabric` in a single collection query instead of calling `getById(..., true)` in a loop.
3. Updated `EcoRatingCalculator` to batch-load configurable child variants via `getUsedProductCollection()->addAttributeToSelect(['material', 'weight'])` and cache `material` option labels in memory.
4. Replaced the 250,000-iteration loop in `EmissionCalculator` with the equivalent closed-form Gaussian spread calculation.

### Load Time Before and After (`/women/tops-women/jackets-women.html`)
- **Before (uncached):** 119.97s
- **After (uncached, `?nocache=2`):** 4.11s (~29x faster, 96.6% reduction)
- **After (warm Full Page Cache):** ~4.16s in developer mode

---

## Part 4: Frequently Bought Together Block (`Mindzer_FrequentlyBoughtTogether`)

**Time spent:** ~2 hours

### How Hyva Differs from Luma & How That Affected My Approach
Magento's default Luma theme relies on RequireJS, jQuery, and Knockout.js (`Magento_Customer/js/customer-data` and `catalog-add-to-cart` widgets). Hyva removes RequireJS, jQuery, and Knockout entirely and replaces them with **Alpine.js** for UI reactivity, **Tailwind CSS** for styling, and native browser **`fetch()`** + custom DOM events (`reload-customer-section-data`) for mini-cart updates.

Because of that, I built the frontend component as a single self-contained Alpine.js component (`mindzerFrequentlyBoughtTogether`) inside `fbt.phtml` instead of a RequireJS/Knockout widget, and wrote a lightweight JSON endpoint (`POST /fbt/cart/add`) rather than posting form data through Luma's `catalog-add-to-cart` JS.

### What I Built
- **`ViewModel/FrequentlyBoughtTogether.php`:** Loads the current product and up to 3 salable related products (skipping items with required options so one-click add works cleanly), formatted with prices, URLs, and thumbnails.
- **`Controller/Cart/Add.php` & `etc/frontend/routes.xml`:** Validates `form_key`, adds the main product plus all ticked related product IDs to the quote, and returns JSON.
- **`view/frontend/templates/product/fbt.phtml` & `catalog_product_view.xml`:** Renders the Tailwind grid, calculates the combined total reactively in Alpine.js as checkboxes are toggled, submits via `fetch()`, and dispatches `reload-customer-section-data` so the mini-cart updates without a page reload.

---

## Part 5: Supplier Catalog API (`Mindzer_SupplierCatalog`)

**Time spent:** ~1.5 hours

### How I Handled the API
- Tested the live endpoint (`GET https://supplier-api.mindzerdev.click/v1/products`) with `Token` and `Private-Key` headers before coding and found that page 1 returns 20 of 30 items (`meta.total_pages = 2`).
- Built `Model/SupplierApiClient.php` using `Magento\Framework\HTTP\Client\Curl` to loop through all pages (`?page=1` to `total_pages`), with a 5-second timeout, `try/catch` error logging so API failures never break product pages, and 5-minute Magento cache storage (`mindzer_supplier_products_<storeId>`).
- Added Admin configuration (`etc/adminhtml/system.xml`, `etc/config.xml`, `etc/acl.xml`, `Model/Config.php`) under **Stores > Configuration > Mindzer > Supplier Catalog API** so the API URL, token, and private key are configurable per store view.
- Rendered all 30 products on the product view page via `ViewModel/SupplierProducts.php` and `view/frontend/templates/product/supplier-catalog.phtml` without importing them into Magento's catalog, and added `app/code/Mindzer/**/*.phtml` to `tailwind-source.css` `@source` so Tailwind compiles all custom module classes.

### Assumptions Made About the Data
- **Localized names:** The API returns `name` as `{"en": "...", "ar": "..."}`. I mapped the active store locale (`ar` vs `en`) with a fallback to `en`.
- **Currency & precision:** The API returns `"currency": "BHD"`, so prices are formatted to 3 decimal places (`number_format(..., 3) . ' BHD'`).
- **Promotional pricing:** Some items include `special_price` with `special_from` and `special_to` timestamps that are expired or scheduled in the future. The ViewModel only displays `special_price` when the current server time falls inside that date window.
- **Image URLs & stock:** `image_url` is rendered directly with lazy loading, and `is_in_stock` drives the stock badge.
