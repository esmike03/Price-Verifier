package com.priceverifier;

import java.math.BigDecimal;
import java.math.RoundingMode;
import java.util.regex.Pattern;

/** Also implemented by catalogDecimal() in the portal. Keep the shared fixture in sync. */
final class PriceParser {
    private static final Pattern PREFIX = Pattern.compile("(?i)^(?:php|p|\\$|\u20B1)\\s*");
    private static final Pattern STANDARD = Pattern.compile(
            "(?:(?:[0-9]+|[0-9]{1,3}(?:,[0-9]{3})+)(?:\\.[0-9]*)?|\\.[0-9]+)");
    private static final Pattern COMMA = Pattern.compile("[0-9]+,[0-9]{1,2}");

    private PriceParser() {}

    static Long importCents(String input, int places) {
        if (places == 0) return cents(input);
        String digits = input == null ? "" : input.trim();
        if (places < 1 || places > 4 || !digits.matches("[0-9]{1,48}")) return null;
        try {
            return new BigDecimal(digits).movePointLeft(places).movePointRight(2)
                    .setScale(0, RoundingMode.HALF_UP).longValueExact();
        } catch (ArithmeticException invalid) {
            return null;
        }
    }

    static Long cents(String input) {
        if (input == null) return null;
        String raw = PREFIX.matcher(input.trim()).replaceFirst("");
        if (raw.length() > 48) return null;
        if (COMMA.matcher(raw).matches()) {
            raw = raw.replace(',', '.');
        } else if (STANDARD.matcher(raw).matches()) {
            raw = raw.replace(",", "");
        } else {
            return null;
        }
        try {
            return new BigDecimal(raw).movePointRight(2).setScale(0, RoundingMode.HALF_UP).longValueExact();
        } catch (ArithmeticException | NumberFormatException invalid) {
            return null;
        }
    }
}
