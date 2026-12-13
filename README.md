# Price Verifier

Android price scanner and a PHP portal for each store. The v7 scanner works offline and syncs with portal 1.1.0 or an older CSV server.

## Features

- Customer-facing scan screen optimized for built-in hardware barcode scanners.
- Offline SQLite product database.
- Admin PIN gate with TXT and CSV import.
- Offline manual add or update form for individual products.
- Paged admin product list with search, edit, and delete controls.
- Transactional upsert import with inserted, updated, and skipped row counts.
- Streamed LAN catalog imports and single-flight auto-sync for large catalogs.
- Large product name and price display for aisle/customer terminals.
- Four price check layouts (Centered, Left aligned, Split, Price first) and five promo styles (Classic banner, Sticker, Corner ribbon, Poster block, Price tag), chosen in Admin > Price Check Display or for every scanner in the portal's Design tab.
- Optional server-side data source: the portal's Data source tab reads the catalog straight from the store's POS database (MySQL/MariaDB, SQL Server including SAP Business One, PostgreSQL, SAP HANA, Oracle, Firebird, IBM Db2, Access, SQLite or any ODBC database), a POS export file, or a cloud POS web address, on a schedule, with a safety stop and a live preview. Scanners need no change: they sync catalog.csv as before.
- Watched folders: the portal can read the product catalog, scheduled photos and scheduled videos from one folder on the server or from a separate folder for each, about once a minute. Each folder is mirrored, so a photo or video deleted from it is removed from the scanners. A deleted catalog file never empties the catalog.
- Portal accounts with Viewer, Marketing (media, promotions and design only), Operator and Manager access.
- Optional sidebar video playback: videos fill the banner area beside the clock, logo and date, cropped like photos, instead of covering the screen. Set it in Admin > Default Display or for every scanner in the portal's Design tab. Media sizes for the Datalogic Smart Portal are in the user guide, Appendix F.
- Supports scanner keyboard-wedge input and configurable scanner intent output.

## Build and run the Android app

1. Open this repository's root folder in Android Studio and let Gradle sync.
2. Install Android SDK Platform 36 when prompted. The app supports Android 6.0
   (API 23) and newer; the compile and target SDK are configured in
   [`app/build.gradle`](app/build.gradle).
3. Register the deployment device's hardware serial in
   [`DeviceAccess.java`](app/src/main/java/com/priceverifier/DeviceAccess.java)
   before building. An unregistered device displays its serial on the
   authorization screen.
4. Connect the Android device and use Android Studio's Run action, or build a
   debug APK from the repository root:

   ```powershell
   .\gradlew.bat assembleDebug
   ```

   On macOS or Linux:

   ```sh
   bash ./gradlew assembleDebug
   ```

The debug APK is written to `app/build/outputs/apk/debug/app-debug.apk`.
Android Studio creates the machine-specific SDK configuration in
`local.properties`; that file is excluded from Git.

## Set up the server portal

The Android app can work offline. To distribute catalogs, media, design settings,
and app updates over the network, deploy the portal from
[`server-installer/portal`](server-installer/portal). Its program files are:

```text
index.php
.htaccess
.user.ini
README-client-upload.txt
assets/   (complete folder, including local fonts)
lib/      (complete folder)
```

Keep both folders beside `index.php`. Enable PHP PDO SQLite for staff accounts, reports, catalog indexing and verified revisions. Follow the [hosted portal instructions](server-installer/portal/README-client-upload.txt)
for cPanel, or the [server installation guide](server-installer/README-install.txt)
for the Windows and Linux installer packages. After setup, enter the server's
address in the Android app under **Admin > Sync > Server URL**.

The portal creates its password, data-source configuration, catalog, and device
state at runtime. These local files are excluded from Git. Create the portal
password on first use and configure any POS connection on the deployed server.

Use the owner username `admin` with the portal password. In Settings, the owner can create staff accounts. Viewers can read the dashboard and reports. Operators manage products, promos and display content. Managers can also send sync requests. Only the owner can configure the POS connection, manage users, publish an APK or enable aggregate reports. Store passwords and Android PINs are separate. None of these accounts can register scanners.

Back up each store's portal folder, including hidden files, before upgrading. Keep `.pv-data` private and preserve it during updates. Use the supplied Caddy configuration or the Apache access rules. Avoid exposing a PHP development server to the network. Each store is independent.

### Scanner sync in v7

The portal publishes a standard CSV in pesos. A scanner checks the SHA-256 revision and product count before committing a new catalog. A scanner one revision behind can use a smaller change file. Otherwise it downloads the full catalog. The Scanners page can also request a rebuild. A failed automatic sync retries with increasing delays of up to 30 minutes while the app is running.

After upgrading, existing products are treated as local until a matching server barcode arrives. A verified catalog can deactivate missing server products. Local-only items remain available. A matching server barcode replaces a local edit on the next import. Removing the catalog file does not wipe devices. Legacy servers and direct imports only add or update products.

V7 scanners process individual and broadcast jobs in order for up to 24 hours. Older scanners receive the latest compatible broadcast. Reports are off by default. When enabled, the portal groups counts by scanner serial, barcode, found status and day of receipt. It prunes counts older than 30 days on new submissions.

### Build offline server installers

The source checkout excludes bundled third-party runtimes and generated archives.
Before packaging, populate these paths relative to `server-installer`:

```text
vendor/windows/php/              # Complete portable PHP distribution, including php-cgi.exe
vendor/windows/caddy.exe
vendor/windows/vc_redist.x64.exe
vendor/linux/frankenphp
```

The package builder requires both the Windows and Linux runtime files because it
builds both packages in one run. From the repository root, run:

```powershell
.\server-installer\build-package.ps1
```

Packages are written to `server-installer/dist`, using the version in
[`server-installer/VERSION`](server-installer/VERSION). The builder copies only
portal program files, so an existing portal's credentials and catalog are not
included in the installer.

## Documentation and checks

- [Earlier user guide (PDF)](docs/Price-Verifier-Guide.pdf) covers the older portal layout.
- [User guide (HTML)](docs/guide/price-verifier-guide.html)
- [Server installation and data-source guide](server-installer/README-install.txt)
- [Installer and scanner-status checks](server-installer/tests/README.txt)

The scanner-status checks can run without a real scanner or installed server:

```powershell
php server-installer/tests/scanner-status.php
node server-installer/tests/scanner-status-ui.cjs
php server-installer/tests/prices.php
node server-installer/tests/portal-v7.cjs
.\gradlew.bat :app:testDebugUnitTest :app:lintDebug :app:assembleDebug
```

## Scanner configuration

Most price verifier devices expose the built-in scanner as a keyboard wedge. In that mode no setup is required: scan on the customer screen and the app reads the barcode followed by Enter.

For devices that emit intents, configure the scanner app to deliver either:

- Action: `com.priceverifier.SCAN`
- Extra: `barcode`, `data`, `SCAN_BARCODE1`, or `com.symbol.datawedge.data_string`

The activity also accepts these extras when launched via a scan intent.

## Import format

Open **Product catalog → Import products** on the portal or **Admin → Product Catalog → Import catalog file** on the scanner. For a direct list select **Pipe ( | ) without a header** or the corresponding comma option. Count fields from 1, including empty ones. The first row is a product. Optional columns can be left blank.

Try the [sample pipe file](sample-data/pipe-no-header.txt). Its first row is `400019020192|12|492|productname|19201|PCS`. For this example, map barcode to 1, name to 4, price to 5 and unit to 6. If the POS exported integer centavos, divide by 100. The preview should show ₱192.01. Confirm against a real price before importing. For whole pesos or normal decimals use **As written in pesos**. Fixed decimal conversions require digits only and round half up to centavos. The published file already has normal prices.

For scheduled imports, select **Data source → File exported by the POS**. Choose the file layout, enter column numbers in step 4, select the price unit, then preview before saving. For a header row, use comma or pipe delimiters with names such as these.

```text
barcode,name,price,uom,category,item_code
```

- Barcode: `barcode`, `bar code`, `upc`, `ean`, `code`. EAN-13, UPC-A, UPC-E, and EAN-8 are supported. The app preserves check digits and reconciles UPC-A with scanners that transmit its zero-prefixed EAN-13 or compact UPC-E equivalent.
- Product name: `name`, `product`, `description`, `item`, `item name`
- Price: `price`, `amount`, `retail`, `srp`, `selling price`
- Optional nullable fields: `uom`, `unit`, `unit of measure`, `category`, `department`, `item code`, `item_code`, `itemcode`, `sku`, `item sku`

Only `barcode`, `name`, and `price` are required. The optional columns can be omitted from the header or left blank in a row. Columns are matched by header name, so existing files with a different column order still import.

Each barcode uses its first valid row. Missing fields and invalid prices block a full replacement. The portal's **Add and update only** option and local scanner imports skip invalid rows. Quote values containing the separator and double embedded quotes.

Ready-to-import sample files are included at `sample-data/products-sample.txt` and `sample-data/products-sample-template.csv`.

## Default admin PIN

The default admin PIN is `1234`. Change it on the admin screen before deploying.
