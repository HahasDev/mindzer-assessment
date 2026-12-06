# Mindzer Magento 2 Developer Assessment Report

**Candidate:** Hazem Adel Salah
**Repository:** https://github.com/HahasDev/mindzer-assessment

---

## Summary of Parts Completed

- [x] **Part 1:** Project setup, Hyva theme, and `Mindzer/hyva-child` theme (~4.5 hours)
- [x] **Part 2:** Fix `Mindzer_GiftMessagePlus` (~2 hours)
- [ ] **Part 3:** Fix slow category pages (`Mindzer_EcoRating`)
- [ ] **Part 4:** Frequently Bought Together block
- [ ] **Part 5:** Supplier API module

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
