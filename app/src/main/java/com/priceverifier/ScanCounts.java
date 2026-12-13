package com.priceverifier;

import android.content.Context;
import android.content.SharedPreferences;

import org.json.JSONArray;
import org.json.JSONException;
import org.json.JSONObject;

import java.util.UUID;

/** Optional per-barcode counts. No customer identifiers or individual scan timestamps. */
final class ScanCounts {
    private static final String FILE = "scan_counts";

    static synchronized void configure(Context context, String url, boolean enabled) {
        SharedPreferences p = context.getSharedPreferences(FILE, Context.MODE_PRIVATE);
        String next = enabled ? url : "";
        if (!next.equals(p.getString("server", ""))) p.edit().clear().putString("server", next).apply();
    }

    static synchronized void record(Context context, String url, String code, boolean found) {
        if (url.isEmpty() || code.length() > 64) return;
        SharedPreferences p = context.getSharedPreferences(FILE, Context.MODE_PRIVATE);
        if (!url.equals(p.getString("server", ""))) return;
        String key = (found ? "+" : "-") + code;
        if (!p.contains(key) && p.getAll().size() >= 1000) return;
        p.edit().putInt(key, p.getInt(key, 0) + 1).apply();
    }

    static synchronized String batch(Context context, String url) throws JSONException {
        SharedPreferences p = context.getSharedPreferences(FILE, Context.MODE_PRIVATE);
        if (!url.equals(p.getString("server", ""))) return "";
        if (p.contains("pending")) return p.getString("pending", "");
        SharedPreferences.Editor changes = p.edit();
        JSONArray rows = new JSONArray();
        for (String key : p.getAll().keySet()) {
            if (!key.startsWith("+") && !key.startsWith("-")) continue;
            rows.put(new JSONArray().put(key.substring(1)).put(key.startsWith("+")).put(p.getInt(key, 0)));
            changes.remove(key);
            if (rows.length() == 50) break;
        }
        if (rows.length() == 0) return "";
        String payload = new JSONObject().put("id", UUID.randomUUID().toString()).put("rows", rows).toString();
        changes.putString("pending", payload).apply();
        return payload;
    }

    static synchronized void acknowledge(Context context, String id) throws JSONException {
        SharedPreferences p = context.getSharedPreferences(FILE, Context.MODE_PRIVATE);
        if (p.contains("pending") && id.equals(new JSONObject(p.getString("pending", "{}")).optString("id"))) {
            p.edit().remove("pending").apply();
        }
    }

    private ScanCounts() {}
}
