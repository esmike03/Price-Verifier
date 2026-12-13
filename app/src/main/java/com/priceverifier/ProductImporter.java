package com.priceverifier;

import java.io.IOException;
import java.io.InputStream;
import java.io.InputStreamReader;
import java.io.PushbackReader;
import java.nio.charset.StandardCharsets;
import java.util.ArrayList;
import java.util.HashMap;
import java.util.List;
import java.util.Locale;
import java.util.Map;

final class ProductImporter {
    static final class Batch {
        final List<Product> products;
        final int totalRows;

        Batch(List<Product> products, int totalRows) {
            this.products = products;
            this.totalRows = totalRows;
        }
    }

    /** Local imports only. Server revisions are always canonical CSV in pesos. */
    static final class Format {
        static final Format STANDARD = new Format(',', 0, null);
        final char delimiter;
        final int places;
        final Columns positions;

        Format(char delimiter, int places, String[] numbers) {
            if (delimiter != '|' && delimiter != ',') throw new IllegalArgumentException("Choose a separator.");
            if (places < 0 || places > 4) throw new IllegalArgumentException("Choose how to read the price.");
            this.delimiter = delimiter;
            this.places = places;
            if (numbers == null) {
                positions = null;
                return;
            }
            int[] index = new int[6];
            for (int i = 0; i < index.length; i++) {
                String number = i < numbers.length ? numbers[i].trim() : "";
                if (i >= 3 && number.isEmpty()) {
                    index[i] = -1;
                    continue;
                }
                if (!number.matches("[1-9][0-9]{0,3}")) {
                    throw new IllegalArgumentException("Enter barcode, name and price columns, counting from 1.");
                }
                index[i] = Integer.parseInt(number) - 1;
                for (int j = 0; j < i; j++) {
                    if (index[j] == index[i]) throw new IllegalArgumentException("Column " + number + " is assigned twice.");
                }
            }
            positions = new Columns(index[0], index[1], index[2], index[3], index[4], index[5]);
        }
    }

    Batch parse(String fileName, InputStream inputStream) throws Exception {
        return preview(inputStream, Format.STANDARD, Integer.MAX_VALUE);
    }

    Batch preview(InputStream input, Format format, int limit) throws IOException {
        List<Product> products = new ArrayList<>();
        int total = 0;
        try (CsvReader reader = new CsvReader(input, format.delimiter)) {
            Columns columns = format.positions != null ? format.positions : columnsFor(reader.readRow());
            List<String> row;
            while (total < limit && (row = reader.readRow()) != null) {
                if (row.size() == 1 && row.get(0).trim().isEmpty()) continue;
                total++;
                Product product = productFromRow(row, columns, 0L, format.places);
                if (product != null) products.add(product);
            }
        }
        return new Batch(products, total);
    }

    ProductImportResult importIntoDatabase(InputStream input, ProductDatabase database, String sourceName,
                                           Format format) throws Exception {
        return importCatalog(input, database, sourceName, "", "", "", 0, format);
    }

    ProductImportResult importCatalog(InputStream inputStream, ProductDatabase database, String sourceName,
                                      String base, String revision, String fromRevision, int expected) throws Exception {
        return importCatalog(inputStream, database, sourceName, base, revision, fromRevision, expected, Format.STANDARD);
    }

    private ProductImportResult importCatalog(InputStream inputStream, ProductDatabase database, String sourceName,
                                              String base, String revision, String fromRevision, int expected,
                                              Format format) throws Exception {
        try (CsvReader reader = new CsvReader(inputStream, format.delimiter)) {
            Columns columns = format.positions;
            int operation = -1;
            if (columns == null) {
                List<String> headerRow = reader.readRow();
                columns = columnsFor(headerRow);
                operation = firstPresent(headerMap(headerRow), "operation");
            }
            if (!fromRevision.isEmpty() && operation < 0) {
                throw new IllegalArgumentException("Missing catalog operation.");
            }
            int totalRows = 0;
            long now = System.currentTimeMillis();
            try (ProductDatabase.StagedImportSession session =
                         database.beginStagedImport(sourceName, base, revision, fromRevision, expected)) {
                List<String> row;
                while ((row = reader.readRow()) != null) {
                    if (row.size() == 1 && row.get(0).trim().isEmpty()) continue;
                    totalRows++;
                    if (!fromRevision.isEmpty()) {
                        String action = valueAt(row, operation);
                        if ("deactivate".equals(action)) {
                            session.deactivate(Product.normalizeBarcode(valueAt(row, columns.barcode)));
                            continue;
                        }
                        if (!"upsert".equals(action)) throw new IllegalArgumentException("Invalid catalog operation.");
                    }
                    Product product = productFromRow(row, columns, now, format.places);
                    if (product != null) {
                        session.accept(product);
                    }
                }
                return session.finish(totalRows);
            }
        }
    }

    private static Columns columnsFor(List<String> headerRow) {
        if (headerRow == null) throw new IllegalArgumentException("Catalog is empty.");
        Map<String, Integer> headers = headerMap(headerRow);
        Columns columns = new Columns(
                firstPresent(headers, "barcode", "bar code", "upc", "ean", "code"),
                firstPresent(headers, "name", "product", "description", "item", "item name"),
                firstPresent(headers, "price", "amount", "retail", "srp", "selling price"),
                firstPresent(headers, "uom", "unit", "unit of measure"),
                firstPresent(headers, "category", "department"),
                firstPresent(headers, "item code", "item_code", "itemcode", "sku", "item sku"));
        if (columns.barcode < 0 || columns.name < 0 || columns.price < 0) {
            throw new IllegalArgumentException("Import file must include barcode, name, and price columns.");
        }
        return columns;
    }

    private static Product productFromRow(List<String> row, Columns columns, long now, int places) {
        String barcode = Product.normalizeBarcode(valueAt(row, columns.barcode));
        String name = Product.clean(valueAt(row, columns.name));
        Long priceCents = PriceParser.importCents(valueAt(row, columns.price), places);
        if (barcode.matches("(?i)[0-9]+(?:\\.[0-9]+)?e[+-]?[0-9]+")) return null;
        if (barcode.isEmpty() || name.isEmpty() || priceCents == null || priceCents < 0) {
            return null;
        }
        return new Product(barcode, name, priceCents, valueAt(row, columns.uom),
                valueAt(row, columns.category), valueAt(row, columns.itemCode), now);
    }

    private static final class Columns {
        final int barcode;
        final int name;
        final int price;
        final int uom;
        final int category;
        final int itemCode;

        Columns(int barcode, int name, int price, int uom, int category, int itemCode) {
            this.barcode = barcode;
            this.name = name;
            this.price = price;
            this.uom = uom;
            this.category = category;
            this.itemCode = itemCode;
        }
    }

    static final class CsvReader implements AutoCloseable {
        private final PushbackReader reader;
        private final char delimiter;
        private boolean firstCharacter = true;
        private boolean eof;

        CsvReader(InputStream inputStream) {
            this(inputStream, ',');
        }

        CsvReader(InputStream inputStream, char delimiter) {
            this.delimiter = delimiter;
            reader = new PushbackReader(new InputStreamReader(inputStream, StandardCharsets.UTF_8), 1);
        }

        List<String> readRow() throws IOException {
            if (eof) {
                return null;
            }
            List<String> row = new ArrayList<>();
            StringBuilder cell = new StringBuilder();
            boolean inQuotes = false;
            boolean atCellStart = true;
            int raw;

            while ((raw = reader.read()) != -1) {
                char ch = (char) raw;
                if (firstCharacter && ch == '\uFEFF') {
                    continue;
                }
                firstCharacter = false;
                if (inQuotes) {
                    if (ch == '"') {
                        int next = reader.read();
                        if (next == '"') {
                            cell.append('"');
                        } else {
                            inQuotes = false;
                            if (next != -1) {
                                reader.unread(next);
                            }
                        }
                    } else {
                        cell.append(ch);
                    }
                    atCellStart = false;
                    continue;
                }

                if (ch == '"' && atCellStart) {
                    inQuotes = true;
                    atCellStart = false;
                } else if (ch == delimiter) {
                    row.add(cell.toString());
                    cell.setLength(0);
                    atCellStart = true;
                } else if (ch == '\n') {
                    row.add(cell.toString());
                    return row;
                } else if (ch != '\r') {
                    cell.append(ch);
                    atCellStart = false;
                }
            }

            if (inQuotes) throw new IOException("Incomplete quoted CSV field.");
            eof = true;
            if (cell.length() > 0 || !row.isEmpty()) {
                row.add(cell.toString());
                return row;
            }
            return null;
        }

        @Override
        public void close() throws IOException {
            reader.close();
        }
    }

    static Map<String, Integer> headerMap(List<String> headerRow) {
        Map<String, Integer> map = new HashMap<>();
        for (int i = 0; i < headerRow.size(); i++) {
            map.put(normalizeHeader(headerRow.get(i)), i);
        }
        return map;
    }

    static int firstPresent(Map<String, Integer> headers, String... names) {
        for (String name : names) {
            Integer index = headers.get(normalizeHeader(name));
            if (index != null) {
                return index;
            }
        }
        return -1;
    }

    private static String normalizeHeader(String header) {
        return Product.clean(header).toLowerCase(Locale.US).replace('-', ' ').replace('_', ' ');
    }

    static String valueAt(List<String> row, int index) {
        return index >= 0 && index < row.size() ? row.get(index) : "";
    }

    static Long parsePriceCents(String value) {
        return PriceParser.cents(value);
    }
}
