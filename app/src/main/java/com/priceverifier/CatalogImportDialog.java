package com.priceverifier;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.SharedPreferences;
import android.text.InputFilter;
import android.text.InputType;
import android.view.View;
import android.widget.AdapterView;
import android.widget.ArrayAdapter;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.Spinner;
import android.widget.TextView;

import java.io.ByteArrayInputStream;
import java.io.ByteArrayOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.math.BigDecimal;
import java.util.List;

/** Configure direct imports without changing the format of future server syncs. */
final class CatalogImportDialog {
    interface Confirm { void accept(ProductImporter.Format format); }

    private final Activity activity;
    private final SharedPreferences prefs;
    private final byte[] sample;
    private final EditText[] fields = new EditText[6];
    private final int[] places = {-1, 0, 2, 1, 3, 4};
    private Spinner layout, price;
    private LinearLayout mapping;
    private TextView raw, warning;

    CatalogImportDialog(Activity activity, SharedPreferences prefs, byte[] sample) {
        this.activity = activity;
        this.prefs = prefs;
        this.sample = sample;
    }

    static byte[] sample(InputStream in) throws IOException {
        ByteArrayOutputStream bytes = new ByteArrayOutputStream();
        byte[] buffer = new byte[4096];
        while (bytes.size() < 65536) {
            int n = in.read(buffer, 0, Math.min(buffer.length, 65536 - bytes.size()));
            if (n < 0) break;
            bytes.write(buffer, 0, n);
        }
        if (bytes.size() == 0) throw new IOException("Catalog is empty.");
        return bytes.toByteArray();
    }

    private List<String> first(char delimiter) throws IOException {
        try (ProductImporter.CsvReader reader = new ProductImporter.CsvReader(new ByteArrayInputStream(sample), delimiter)) {
            List<String> row;
            while ((row = reader.readRow()) != null) {
                if (row.size() > 1 || !row.get(0).trim().isEmpty()) return row;
            }
        }
        throw new IOException("No products to preview.");
    }

    private int suggestedLayout() {
        for (char delimiter : new char[]{',','|'}) {
            try {
                new ProductImporter().preview(new ByteArrayInputStream(sample),
                        new ProductImporter.Format(delimiter, 0, null), 1);
                return delimiter == ',' ? 0 : 1;
            } catch (IOException | IllegalArgumentException ignored) {
                // A headerless list needs the operator's column choices.
            }
        }
        try {
            if (first('|').size() >= 3) return 2;
        } catch (IOException ignored) {}
        return 3;
    }

    void show(Confirm confirm) {
        ScrollView scroll = new ScrollView(activity);
        LinearLayout form = column();
        int padding = (int)(20 * activity.getResources().getDisplayMetrics().density);
        form.setPadding(padding, padding / 2, padding, padding / 2);
        scroll.addView(form);
        layout = spinner(form, R.array.import_formats);
        raw = text(form, "");
        raw.setTextIsSelectable(true);
        mapping = column();
        form.addView(mapping);
        text(mapping, activity.getString(R.string.import_position_hint));
        String[] names = activity.getResources().getStringArray(R.array.import_fields);
        String[] defaults = {"1", "4", "", "", "", ""};
        for (int i = 0; i < fields.length; i++) {
            LinearLayout line = new LinearLayout(activity);
            mapping.addView(line);
            TextView label = text(line, names[i]);
            label.setLayoutParams(new LinearLayout.LayoutParams(0, -2, 1f));
            EditText input = new EditText(activity);
            fields[i] = input;
            input.setId(View.generateViewId());
            label.setLabelFor(input.getId());
            input.setInputType(InputType.TYPE_CLASS_NUMBER);
            input.setFilters(new InputFilter[]{new InputFilter.LengthFilter(4)});
            input.setEms(5);
            input.setText(prefs.getString("import_position_" + i, defaults[i]));
            line.addView(input);
        }
        price = spinner(form, R.array.import_prices);
        warning = text(form, "");
        warning.setTextColor(activity.getColor(R.color.palette_red));
        layout.setSelection(suggestedLayout());
        layout.setOnItemSelectedListener(new AdapterView.OnItemSelectedListener() {
            @Override public void onNothingSelected(AdapterView<?> parent) {}
            @Override public void onItemSelected(AdapterView<?> parent, View view, int pos, long id) {
                mapping.setVisibility(pos >= 2 ? View.VISIBLE : View.GONE);
                price.setSelection(pos >= 2 ? 0 : 1);
                warning.setText("");
                try {
                    List<String> cells = first(delimiter());
                    StringBuilder numbered = new StringBuilder();
                    for (int i = 0; i < cells.size(); i++) {
                        if (i != 0) numbered.append("   ");
                        numbered.append(i + 1).append(" → ").append(cells.get(i));
                    }
                    raw.setText(numbered);
                } catch (IOException e) {
                    raw.setText(e.getMessage());
                }
            }
        });
        AlertDialog dialog = new AlertDialog.Builder(activity)
                .setTitle(R.string.import_layout).setView(scroll)
                .setNegativeButton(android.R.string.cancel, null)
                .setPositiveButton(R.string.import_preview, null).show();
        dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> preview(dialog, confirm));
    }

    private char delimiter() {
        int pos = layout.getSelectedItemPosition();
        return pos == 1 || pos == 2 ? '|' : ',';
    }

    private void preview(AlertDialog dialog, Confirm confirm) {
        String[] numbers = new String[fields.length];
        for (int i = 0; i < fields.length; i++) numbers[i] = fields[i].getText().toString();
        try {
            boolean positional = layout.getSelectedItemPosition() >= 2;
            ProductImporter.Format format = new ProductImporter.Format(delimiter(),
                    places[price.getSelectedItemPosition()], positional ? numbers : null);
            ProductImporter.Batch result = new ProductImporter().preview(new ByteArrayInputStream(sample), format, 3);
            if (result.products.isEmpty()) throw new IllegalArgumentException(activity.getString(R.string.import_bad_mapping));
            StringBuilder summary = new StringBuilder(activity.getString(R.string.import_check));
            for (Product item : result.products) {
                summary.append("\n\n").append(item.barcode).append(" / ").append(item.name)
                        .append("\n₱").append(BigDecimal.valueOf(item.priceCents, 2).toPlainString());
            }
            if (result.products.size() < result.totalRows) summary.append("\n\n").append(activity.getString(R.string.import_skipped));
            new AlertDialog.Builder(activity).setTitle(R.string.import_preview).setMessage(summary.toString())
                    .setNegativeButton(android.R.string.cancel, null)
                    .setPositiveButton(R.string.import_confirm, (d, which) -> {
                        if (positional) {
                            SharedPreferences.Editor save = prefs.edit();
                            for (int i = 0; i < numbers.length; i++) save.putString("import_position_" + i, numbers[i]);
                            save.apply();
                        }
                        dialog.dismiss();
                        confirm.accept(format);
                    }).show();
        } catch (IOException | IllegalArgumentException error) {
            warning.setText(error.getMessage());
        }
    }

    private LinearLayout column() {
        LinearLayout group = new LinearLayout(activity);
        group.setOrientation(LinearLayout.VERTICAL);
        return group;
    }

    private TextView text(LinearLayout group, String value) {
        TextView label = new TextView(activity);
        label.setText(value);
        label.setTextSize(15);
        group.addView(label);
        return label;
    }

    private Spinner spinner(LinearLayout group, int options) {
        Spinner view = new Spinner(activity);
        ArrayAdapter<CharSequence> adapter = ArrayAdapter.createFromResource(activity, options,
                android.R.layout.simple_spinner_item);
        adapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        view.setAdapter(adapter);
        view.setMinimumHeight((int)(48 * activity.getResources().getDisplayMetrics().density));
        group.addView(view);
        return view;
    }
}
