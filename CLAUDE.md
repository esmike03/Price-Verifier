# PriceVerifier handoff for Claude

Updated 2026-12-13 | Android v7 | Portal 1.1.0

## Start here

The workspace is `D:\projects\PriceVerifier`. The handoff was prepared on `main` at `6fdecfb`. **The v7 work is uncommitted.** Run `git status --short --untracked-files=all` and `git diff` before editing. New Java classes, PHP modules, assets, tests and fixtures are untracked and essential. A fresh checkout of the base commit alone will miss them.

The latest change refined portal scrollbars. The [local preview](http://127.0.0.1:18767/index.php) and portal ZIP include it. No production deployment or signed release was made.

## User decisions to preserve

- **Device serials stay hardcoded** in [DeviceAccess.java](app/src/main/java/com/priceverifier/DeviceAccess.java) under `ALLOWED_SERIALS`. This file is unchanged. Scanner check-ins and portal accounts do not grant device authorization. Changing the allowlist requires rebuilding Android.
- The portal takes visual cues from `D:\WevDev\ReactPortfolio`. Keep the background plain in light and dark themes. Avoid decorative dots, aurora effects, gradients and cursive type. Keep the responsive sidebar, upright Inter and JetBrains Mono, and local assets for offline use.
- Support direct product lists with no headers, pipe delimiters, selectable columns and an explicit price conversion with preview. Preserve ordinary CSV and Excel portal imports.
- **Watched folders** (added 2026-12-13, `lib/watch-folders.php`) cover the product catalog, scheduled images and scheduled videos, never the APK. Modes are one folder or a folder per kind. Folders are **mirrored**: a media file deleted from its folder is unpublished, but a missing catalog file never empties the catalog. Only admin edits folder paths, and managers may press Check folders now. They run on the existing `--catalog-source-sync` tick. Watched-folder catalog imports are skipped while the Data source is enabled.
- **Marketing role**: media, marquee, playback order, promos and Design only. No catalog, prices, scanner requests, folders or accounts. Catalog controls are hidden server-side for marketing and viewer.
- **Sidebar video** (`video_with_sidebar` in AppSettings, ServerDesign and portal Design) is off by default. When on, the TextureView is laid over `idleBannerFrame` and center-cropped like photos. Full-screen playback keeps its original stretch.
- Guide media sizes assume a 1280×800 landscape Smart Portal, because Datalogic publishes no resolution. Admin > Default Display shows each device's measured sizes.

## First question before using real client prices

The user supplied `400019020192|12|492|productname|19201|....` and described the price as the fourth column. The UI counts from 1, so field 4 contains the **name**. Zero-based index 4 would refer to field 5. The client also mentioned multiplying by 100. **Neither the price field nor the scale is confirmed.** Obtain a real export row and the corresponding known shelf price before setting a production mapping. Check a second price with nonzero centavos if available.

Use [the synthetic fixture](sample-data/pipe-no-header.txt) to reproduce the current example.

| Field | Example position | First value |
| --- | ---: | --- |
| Barcode | 1 | `400019020192` |
| Name | 4 | `productname` |
| Price | 5 | `19201` |
| Unit, optional | 6 | `PCS` |

If the POS exports integer centavos, it multiplies pesos by 100 on export. Divide by 100 on import to display ₱192.01. For whole pesos, the same raw value displays ₱19,201.00. The published CSV is already in pesos. Never apply a second conversion on the scanner.

- Portal **Product catalog → Import products** and scanner **Admin → Product Catalog → Import catalog file** both support **Pipe without a header**. Count empty fields and include row 1. The sample's second row checks leading zeros, an empty column, a quoted pipe and `0050` → ₱0.50.
- Scheduled imports use **Data source → File exported by the POS**. Choose the layout, enter numbered columns in step 4 and preview before saving. Test partial files with **Add and update only**.
- The first valid row wins for a repeated barcode. Invalid rows stop full replacements. Merge and direct local imports skip invalid rows. Fixed decimal conversions accept digits only and round half up to centavos.

## Code map

Android lives under [app/src/main/java/com/priceverifier](app/src/main/java/com/priceverifier). The portal is PHP with plain CSS and JavaScript under [server-installer/portal](server-installer/portal). Edit these sources first. The preview is a separate copy.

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

## Sync behavior and assumptions

- Each store currently has an independent server. A centralized multi-store dashboard has not been built.
- The v6 database lacked product ownership. Migration conservatively treats existing rows as local until a server barcode matches. A verified full sync retires missing server products and preserves local-only products. Server matches can overwrite local edits. A missing catalog file does not wipe devices.
- The portal publishes `catalog.csv` and indexes it in SQLite. V7 checks SHA-256 and the expected active server count. A device one revision behind can receive a smaller delta. Others use a full snapshot. Legacy CSV/TXT sync only adds or updates products.
- Daily sync retries after failures while the app is active, with delays from 30 seconds to 30 minutes. V7 processes targeted and broadcast jobs in order for 24 hours. Older devices receive compatible broadcasts. Scan counts are opt-in and grouped by receiving day, serial, barcode and found status.

## Local preview and packaging

At handoff, port **18767** served `build/v7-preview/portal` on loopback. Port **8000** belongs to a separate user server. Keep the two environments separate. The preview has an owner named `admin` and a manager named `preview`. Passwords were shared privately with the user and are omitted here.

If the preview stops and the existing folder is present, run this from the repository root in PowerShell.

```powershell
& 'D:\xampp\php\php.exe' -S 127.0.0.1:18767 -t .\build\v7-preview\portal
```

Copy changed program files into the corresponding preview paths before checking the UI. Preserve local accounts, uploads and runtime files. Use `index.php` for testing. The saved HTML snapshots in the preview folder are stale. Keep the development server on loopback. Store deployments need PHP PDO SQLite and access rules protecting hidden files, especially `.pv-data`.

- Debug APK at `app/build/outputs/apk/debug/app-debug.apk`.
- Portal-only ZIP at `server-installer/dist/PriceVerifier-Portal-1.1.0.zip`. It contains the 16 program files listed in `$portalFiles` in [build-package.ps1](server-installer/build-package.ps1). Package only that list and update it when adding modules or assets. Exclude passwords, POS settings, databases and store content.
- Full Windows and Linux installer builds require missing vendor runtimes. See [README.md](README.md). The old two-file `deploy-scanner-status.ps1` updater is disabled for the modular portal.

## Verification

Run from the repository root with the local PowerShell tool paths. The offline Gradle command uses the existing cache.

```powershell
$env:JAVA_HOME = 'C:\Program Files\Android\Android Studio\jbr'
$env:PHP_BINARY = 'D:\xampp\php\php.exe'
$node = 'C:\nvm4w\nodejs\node.exe'
.\gradlew.bat --offline :app:testDebugUnitTest :app:lintDebug :app:assembleDebug
& $env:PHP_BINARY server-installer/tests/scanner-status.php
& $node server-installer/tests/scanner-status-ui.cjs
& $env:PHP_BINARY server-installer/tests/prices.php
& $node server-installer/tests/portal-v7.cjs
git diff --check
```

The last local run (2026-12-13, after the watched folders, marketing and sidebar video work) passed every command above, including the new watched-folder and marketing sections of `portal-v7.cjs`. Before that, the run passed seven Android unit tests and the debug build. Lint reported 0 errors and 105 warnings. Portal syntax, scanner polling, shared prices, imports, revisions, jobs, access checks and report tests passed. The integration suite uses a temporary PHP server. A local SQL replay also passed in `build/v7-preview/check-sql.php`. That script is an ignored snapshot and can drift from the Java code.

## Remaining validation

1. Confirm the client's price field and scaling before importing live data.
2. Check the latest scrollbars visually in both themes, on a short desktop and in the mobile drawer. Test keyboard jumps, long tables and dialogs. CSS parsing and served asset hashes passed. Final visual and touch behavior still need review.
3. Test v6 migration, offline scans, interrupted sync, recovery and targeted requests on an authorized physical scanner. Verify installer upgrades with the required runtimes before release.
4. The [HTML guide](docs/guide/price-verifier-guide.html) and its regenerated PDF cover watched folders, roles, sidebar video and media sizes in Appendix F. The screenshots still show the earlier portal.
5. On a physical Smart Portal, test sidebar video playback with the marquee shown and hidden, and compare the measured sizes in Admin with Appendix F.
6. On the Windows installer, test watched folders under the SYSTEM account, including a `\\server\share` path and a large video still being copied in.
