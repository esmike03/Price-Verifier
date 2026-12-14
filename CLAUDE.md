# PriceVerifier notes for Claude

Android scanner v7 | Portal 1.1.0

## Decisions to preserve

- **Device serials stay hardcoded** in [DeviceAccess.java](app/src/main/java/com/priceverifier/DeviceAccess.java) under `ALLOWED_SERIALS`. Scanner check-ins and portal accounts do not grant device authorization. Changing the allowlist requires rebuilding Android.
- **POS database integration is per client** and stays out of this codebase. The main product only imports files a POS exports.
- Portal look: plain background in light and dark themes. No decorative dots, aurora effects, gradients or cursive type. Keep the responsive sidebar, upright Inter and JetBrains Mono, and local assets for offline use.
- Support direct product lists with no headers, pipe delimiters, selectable columns and an explicit price conversion with preview. Preserve ordinary CSV and Excel portal imports.
- **Watched folders** (`lib/watch-folders.php`) cover the product catalog, scheduled images and scheduled videos, never the APK. Modes are one folder or a folder per kind. Folders are **mirrored**: a media file deleted from its folder is unpublished, but a missing catalog file never empties the catalog. Only admin edits folder paths; managers may press Check folders now. They run on the existing `--catalog-source-sync` tick. Watched-folder catalog imports are skipped while the Data source is enabled.
- **Marketing role**: media, marquee, playback order, promos and Design only. No catalog, prices, scanner requests, folders or accounts. Catalog controls are hidden server-side for marketing and viewer.
- **Sidebar video** (`video_with_sidebar` in AppSettings, ServerDesign and portal Design) is off by default. When on, the TextureView is laid over `idleBannerFrame` and center-cropped like photos. Full-screen playback keeps its original stretch.
- Guide media sizes assume a 1280×800 landscape Smart Portal, because Datalogic publishes no resolution. Admin > Default Display shows each device's measured sizes.

## Catalog import rules

- Column positions in the UI count from 1. Confirm a client's price column and scale (whole pesos or integer centavos) against a real export row and its known shelf price before setting a production mapping. [sample-data/pipe-no-header.txt](sample-data/pipe-no-header.txt) is a synthetic fixture.
- The published CSV is already in pesos. Never apply a second conversion on the scanner.
- Portal **Product catalog → Import products** and scanner **Admin → Product Catalog → Import catalog file** both support **Pipe without a header**. Count empty fields and include row 1.
- Scheduled imports use **Data source → File exported by the POS**. Test partial files with **Add and update only**.
- The first valid row wins for a repeated barcode. Invalid rows stop full replacements. Merge and direct local imports skip invalid rows. Fixed decimal conversions accept digits only and round half up to centavos.

## Code map

Android lives under [app/src/main/java/com/priceverifier](app/src/main/java/com/priceverifier). The portal is PHP with plain CSS and JavaScript under [server-installer/portal](server-installer/portal).

| Area | Main files |
| --- | --- |
| Local file preview, parsing, PIN | `AdminActivity.java`, `CatalogImportDialog.java`, `ProductImporter.java`, `PriceParser.java`, `app/src/main/res/values/catalog_import.xml` |
| Atomic product imports and migration | `ProductDatabase.java` |
| Downloads, retries, scanner requests and reporting | `CatalogSync.java`, `LanSync.java`, `MainActivity.java`, `AppSettings.java`, `SyncPolicy.java`, `RemoteSync.java`, `ScanCounts.java` |
| Portal requests, POS sources and imports | `index.php`, `lib/catalog.php`, `lib/upload-card.php` |
| Staff roles, activity, scanner jobs and reports | `lib/operations.php`, `lib/panel.php`, `index.php` |
| Watched folders (settings, mirror sync, card UI) | `lib/watch-folders.php`, plus the hook in `catalogSourceCli()` and the `save_watch_folders` and `watch_sync` actions in `index.php` |
| Idle video placement and media-size readout | `MainActivity.applyVideoBounds()`, `applyVideoTransform()`, `recordMediaAreaSizes()`, `AdminActivity` media dialog |
| Navigation, layout and scrolling | `assets/app.css` and `assets/app.js` provide the base. `assets/studio.css` and `assets/studio.js` add the sidebar, themes, keyboard navigation and import preview. |

## Sync behavior

- Each store has an independent server. There is no centralized multi-store dashboard.
- The v6 database lacked product ownership. Migration treats existing rows as local until a server barcode matches. A verified full sync retires missing server products and preserves local-only products. Server matches can overwrite local edits. A missing catalog file does not wipe devices.
- The portal publishes `catalog.csv` and indexes it in SQLite. V7 checks SHA-256 and the expected active server count. A device one revision behind can receive a smaller delta; others use a full snapshot. Legacy CSV/TXT sync only adds or updates products.
- Daily sync retries after failures while the app is active, with delays from 30 seconds to 30 minutes. V7 processes targeted and broadcast jobs in order for 24 hours. Older devices receive compatible broadcasts. Scan counts are opt-in and grouped by receiving day, serial, barcode and found status.

## Packaging

- Debug APK at `app/build/outputs/apk/debug/app-debug.apk`.
- The portal ZIP contains the program files listed in `$portalFiles` in [build-package.ps1](server-installer/build-package.ps1). Update that list (and `CODE_FILES` / `$PortalCodeFiles` in the installers) when adding modules or assets. Never package passwords, POS settings, databases or store content.
- Store deployments need PHP PDO SQLite and access rules protecting hidden files, especially `.pv-data`.
- Full Windows and Linux installer builds require vendor runtimes; see [README.md](README.md). The old two-file `deploy-scanner-status.ps1` updater refuses to run on the modular portal.

## Verification

CI (`.github/workflows/scanner-status.yml`) runs all of these. Locally, from the repository root:

```sh
./gradlew :app:testDebugUnitTest :app:lintDebug :app:assembleDebug
php server-installer/tests/scanner-status.php
node server-installer/tests/scanner-status-ui.cjs
php server-installer/tests/prices.php
node server-installer/tests/portal-v7.cjs
git diff --check
```

## Still to validate on real hardware

1. v6 migration, offline scans, interrupted sync, recovery and targeted requests on an authorized physical scanner. Installer upgrades with the required runtimes.
2. Sidebar video playback on a Smart Portal with the marquee shown and hidden; compare measured sizes in Admin with guide Appendix F.
3. Watched folders on the Windows installer under the SYSTEM account, including a `\\server\share` path and a large video still being copied in.
4. Guide screenshots still show the earlier portal.
