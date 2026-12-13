package com.priceverifier;

import org.json.JSONObject;

import java.io.ByteArrayOutputStream;
import java.io.File;
import java.io.FileInputStream;
import java.io.FileOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.security.MessageDigest;
import java.util.Locale;

/** Full snapshots and one-revision deltas. Legacy servers can only add or update rows. */
final class CatalogSync {
    static final class Missing extends IOException {
        Missing() { super("No catalog has been published."); }
    }
    private static final int LIMIT = 100 * 1024 * 1024;
    private final ProductDatabase database;
    private final AppSettings settings;
    private final String base;

    CatalogSync(ProductDatabase database, AppSettings settings, String base) {
        this.database = database;
        this.settings = settings;
        this.base = base;
    }

    private HttpURLConnection open(String path) throws IOException {
        HttpURLConnection conn = (HttpURLConnection) new URL(base + path).openConnection();
        conn.setConnectTimeout(8000);
        conn.setReadTimeout(120000);
        conn.setUseCaches(false);
        conn.setRequestProperty("Accept-Encoding", "identity");
        return conn;
    }

    private JSONObject manifest(String since) throws Exception {
        HttpURLConnection conn = open("index.php?catalog_manifest=1&since=" + since);
        try {
            int status = conn.getResponseCode();
            if (status == 404 || (status == 200 && LanSync.isHtmlReply(conn))) return null;
            if (status != 200) throw new IOException("Catalog status unavailable (HTTP " + status + ").");
            try (InputStream stream = conn.getInputStream()) {
                ByteArrayOutputStream data = new ByteArrayOutputStream();
                byte[] buffer = new byte[1024];
                int n;
                while ((n = stream.read(buffer)) != -1) {
                    if (data.size() + n > 8192) throw new IOException("Invalid catalog manifest.");
                    data.write(buffer, 0, n);
                }
                return new JSONObject(data.toString("UTF-8"));
            }
        } finally {
            conn.disconnect();
        }
    }

    ProductImportResult run(boolean force) throws Exception {
        String since = force ? "" : database.catalogRevision(base);
        JSONObject info = manifest(since);
        if (info == null) {
            ProductImportResult result = download("catalog.csv", "", "", "", 0);
            return result == null ? download("catalog.txt", "", "", "", 0) : result;
        }
        String revision = info.getString("revision");
        int expected = info.getInt("count");
        if (!revision.matches("[a-f0-9]{64}") || expected <= 0) {
            throw new IOException("No verified products. Previous catalog kept.");
        }
        if (since.equals(revision)) return null;

        JSONObject delta = info.optJSONObject("delta");
        if (!since.isEmpty() && delta != null && since.equals(delta.optString("from"))) {
            try {
                return download("index.php?catalog_delta=" + revision, revision,
                        delta.getString("sha256"), since, expected);
            } catch (Exception staleDelta) {
                // Reconcile from the complete snapshot when a delta is unavailable or invalid.
            }
        }
        String file = info.getString("file");
        if (!file.equals("catalog.csv") && !file.equals("catalog.txt")) throw new IOException("Invalid catalog file.");
        return download(file + "?v=" + revision, revision, revision, "", expected);
    }

    private ProductImportResult download(String path, String revision, String hash, String from,
                                         int count) throws Exception {
        File temp = settings.catalogDownloadFile();
        MessageDigest digest = MessageDigest.getInstance("SHA-256");
        HttpURLConnection conn = open(path);
        try {
            int status = conn.getResponseCode();
            if (status == 404 || (status == 200 && LanSync.isHtmlReply(conn))) {
                if (path.equals("catalog.csv")) return null;
                if (path.equals("catalog.txt")) throw new Missing();
            }
            if (status != 200 || LanSync.isHtmlReply(conn)) throw new IOException("Catalog unavailable (" + status + ").");
            long length = LanSync.contentLength(conn);
            if (length > LIMIT) throw new IOException("Catalog exceeds 100 MB.");
            int total = 0;
            try (InputStream stream = conn.getInputStream(); FileOutputStream out = new FileOutputStream(temp)) {
                byte[] buffer = new byte[32768];
                int n;
                while ((n = stream.read(buffer)) != -1) {
                    total += n;
                    if (total > LIMIT) throw new IOException("Catalog exceeds 100 MB.");
                    digest.update(buffer, 0, n);
                    out.write(buffer, 0, n);
                }
                out.getFD().sync();
            }
            if (total == 0 || (length >= 0 && total != length)) throw new IOException("Incomplete catalog.");
            StringBuilder actual = new StringBuilder();
            for (byte b : digest.digest()) actual.append(String.format(Locale.US, "%02x", b & 255));
            if (!hash.isEmpty() && !hash.contentEquals(actual)) throw new IOException("Catalog checksum mismatch.");
            if (!base.equals(LanSync.normalizeBase(settings.getLanUrl()))) throw new IOException("Server changed.");
            try (InputStream in = new FileInputStream(temp)) {
                return new ProductImporter().importCatalog(in, database, "LAN catalog", base, revision, from, count);
            }
        } finally {
            conn.disconnect();
            //noinspection ResultOfMethodCallIgnored
            temp.delete();
        }
    }
}
