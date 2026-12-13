package com.priceverifier;

final class SyncPolicy {
    private static final long[] RETRY_MS = {30000L, 60000L, 300000L, 900000L, 1800000L};

    static long retryDelay(int failures) {
        return RETRY_MS[Math.max(0, Math.min(failures, RETRY_MS.length - 1))];
    }

    private SyncPolicy() {}
}
