<?php
declare(strict_types=1);

// Watched folders: files saved in a folder on the server are published as
// scheduled display media, or as the product catalog, without the upload form.
// Each folder is mirrored. A new or changed file is published, and a photo or
// video deleted from its folder is removed from the scanners. A catalog file
// that disappears never empties the catalog. The scheduler checks the folders
// each time it runs "php index.php --catalog-source-sync", about every minute.

const WATCH_CONFIG_FILE = __DIR__ . '/../watch-folders.php';
const WATCH_STATE_FILE = __DIR__ . '/../watch-folders-state.php';
const WATCH_LOCK_FILE = __DIR__ . '/../.watch-folders.lock';
// A file changed this recently may still be copying in; it waits for the next check.
const WATCH_SETTLE_SECONDS = 10;
// Media from a folder plays until it leaves the folder. Names without an end
// date get one a year ahead, renewed when fewer than this many days remain.
const WATCH_RENEW_DAYS = 30;
const WATCH_KINDS = [
    'catalog' => 'Product catalog',
    'images' => 'Scheduled images',
    'videos' => 'Scheduled videos',
];
const WATCH_EXTENSIONS = [
    'catalog' => ['csv', 'txt', 'psv', 'dat', 'pipe', 'xlsx', 'xls'],
    'images' => ['jpg', 'jpeg', 'png'],
    'videos' => ['mp4'],
];

function watchDefaults(): array
{
    return [
        'mode' => 'off',            // off, one (one folder for everything) or separate
        'folder' => '',
        'catalog' => '',
        'images' => '',
        'videos' => '',
        'catalog_on' => false,
        'catalog_mode' => 'replace',
        'catalog_format' => 'headers',
        'positions' => [],
        'price_places' => '0',
        'notify' => true,
        'saved_at' => 0,
    ];
}

function watchConfig(): array
{
    $defaults = watchDefaults();
    $config = array_replace($defaults, array_intersect_key(sourceReadFile(WATCH_CONFIG_FILE), $defaults));
    if (!in_array($config['mode'], ['off', 'one', 'separate'], true)) {
        $config['mode'] = 'off';
    }
    $config['positions'] = is_array($config['positions']) ? $config['positions'] : [];
    return $config;
}

function watchState(): array
{
    $state = sourceReadFile(WATCH_STATE_FILE);
    $state['media'] = isset($state['media']) && is_array($state['media']) ? $state['media'] : [];
    $state['report'] = isset($state['report']) && is_array($state['report']) ? $state['report'] : [];
    return $state;
}

/** The folder each kind is read from, or '' when that kind is not watched. */
function watchPaths(array $c): array
{
    $paths = ['catalog' => '', 'images' => '', 'videos' => ''];
    if ($c['mode'] === 'one') {
        $paths = ['catalog' => $c['folder'], 'images' => $c['folder'], 'videos' => $c['folder']];
    } elseif ($c['mode'] === 'separate') {
        $paths = ['catalog' => $c['catalog'], 'images' => $c['images'], 'videos' => $c['videos']];
    }
    if (!$c['catalog_on']) {
        $paths['catalog'] = '';
    }
    return $paths;
}

/** A folder on this server that the portal can read, outside the portal's own folder. */
function watchCheckFolder(string $path, string $what): string
{
    $path = rtrim(trim($path), '\\/');
    if ($path === '' || preg_match('/[\x00-\x1F\x7F]/', $path)) {
        throw new RuntimeException('Enter the folder for ' . strtolower($what) . '.');
    }
    if (!preg_match('#^([A-Za-z]:[\\\\/]|\\\\\\\\|/)#', $path . '/')) {
        throw new RuntimeException('Enter the full folder path for ' . strtolower($what)
            . ', such as D:\\PriceVerifier\\Media or /srv/price-verifier/media.');
    }
    if (!@is_dir($path) || !@is_readable($path)) {
        throw new RuntimeException('The folder ' . $path . ' was not found, or this server is not allowed to read it.'
            . (preg_match('#^(\\\\\\\\|//)#', $path) ? ' The server runs as the system account, so the share must allow it.' : ''));
    }
    $real = realpath($path);
    $portal = realpath(dirname(__DIR__));
    if ($real === false || $portal === false) {
        throw new RuntimeException('The folder ' . $path . ' could not be opened.');
    }
    $within = strtolower($real . DIRECTORY_SEPARATOR);
    if (strpos($within, strtolower($portal . DIRECTORY_SEPARATOR)) === 0) {
        throw new RuntimeException('Choose a folder outside the portal folder for ' . strtolower($what) . '.');
    }
    return $real;
}

/** The settings from the form; throws with a message for the person when a folder cannot be used. */
function watchConfigFromInput(array $in): array
{
    $c = watchDefaults();
    $c['mode'] = in_array($in['watch_mode'] ?? '', ['off', 'one', 'separate'], true) ? $in['watch_mode'] : 'off';
    foreach (['folder', 'catalog', 'images', 'videos'] as $key) {
        $value = trim((string) ($in['watch_' . $key] ?? ''));
        $c[$key] = strlen($value) > 400 ? substr($value, 0, 400) : $value;
    }
    $c['catalog_on'] = !empty($in['watch_catalog_on']);
    $c['catalog_mode'] = ($in['catalog_mode'] ?? '') === 'merge' ? 'merge' : 'replace';
    $c['catalog_format'] = in_array($in['catalog_format'] ?? '', ['headers', 'pipe_list', 'csv_list'], true)
        ? $in['catalog_format'] : 'headers';
    $places = (string) ($in['price_places'] ?? '0');
    $c['price_places'] = in_array($places, ['0', '1', '2', '3', '4'], true) ? $places : '0';
    $positions = [];
    foreach (array_keys(catalogFieldLabels()) as $field) {
        $raw = trim((string) ($in['positions'][$field] ?? ''));
        if ($raw !== '') {
            if (!ctype_digit($raw) || (int) $raw < 1 || (int) $raw > 9999) {
                throw new RuntimeException('Column positions are whole numbers from 1.');
            }
            $positions[$field] = $raw;
        }
    }
    $c['positions'] = $positions;
    if ($c['catalog_format'] !== 'headers') {
        foreach (['barcode', 'name', 'price'] as $required) {
            if (!isset($positions[$required])) {
                throw new RuntimeException('Enter the column numbers for the barcode, name and price.');
            }
        }
    }
    $c['notify'] = !empty($in['watch_notify']);
    if ($c['mode'] === 'one') {
        $c['folder'] = watchCheckFolder($c['folder'], 'the watched folder');
    } elseif ($c['mode'] === 'separate') {
        if ($c['catalog_on'] && $c['catalog'] === '') {
            throw new RuntimeException('Enter the product catalog folder, or untick reading the catalog from a folder.');
        }
        if ($c['images'] === '' && $c['videos'] === '' && !$c['catalog_on']) {
            throw new RuntimeException('Enter at least one folder.');
        }
        foreach (['catalog', 'images', 'videos'] as $kind) {
            if ($c[$kind] !== '' && ($kind !== 'catalog' || $c['catalog_on'])) {
                $c[$kind] = watchCheckFolder($c[$kind], WATCH_KINDS[$kind]);
            }
        }
    }
    $c['saved_at'] = time();
    return $c;
}

/**
 * Saves the settings. Turning watching off, or moving a kind to another folder,
 * keeps what is already published: those files become ordinary uploads that
 * can be renamed or removed on the Display media tab.
 */
function saveWatchConfig(array $c): void
{
    $old = watchPaths(watchConfig());
    sourceWriteFile(WATCH_CONFIG_FILE, $c);
    $new = watchPaths($c);
    $state = watchState();
    foreach ($state['media'] as $key => $entry) {
        $kind = (string) ($entry['kind'] ?? '');
        if (!isset($new[$kind]) || $new[$kind] === '' || $new[$kind] !== ($old[$kind] ?? '')) {
            unset($state['media'][$key]);
        }
    }
    sourceWriteFile(WATCH_STATE_FILE, $state);
}

/** Display-media file name => source path, for every file a watched folder published. */
function watchedMediaNames(): array
{
    if (!is_file(WATCH_STATE_FILE)) {
        return [];
    }
    $names = [];
    foreach (watchState()['media'] as $entry) {
        if (isset($entry['name'], $entry['source']) && $entry['name'] !== '') {
            $names[(string) $entry['name']] = (string) $entry['source'];
        }
    }
    return $names;
}

/**
 * The files of one kind at the top of a folder (subfolders are not read), as
 * path => [size, mtime]. Throws when the folder cannot be listed, so a share
 * that is offline never makes its files look deleted.
 */
function watchListFolder(string $folder, string $kind): array
{
    $folder = rtrim($folder, '\\/');
    if (!@is_dir($folder)) {
        throw new RuntimeException('The folder ' . $folder . ' is not available.');
    }
    $names = @scandir($folder);
    if ($names === false) {
        throw new RuntimeException('The folder ' . $folder . ' could not be read.');
    }
    $files = [];
    foreach ($names as $name) {
        if ($name === '' || $name[0] === '.' || preg_match('/[\x00-\x1F\x7F]/', $name)
            || !in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), WATCH_EXTENSIONS[$kind], true)) {
            continue;
        }
        $path = $folder . DIRECTORY_SEPARATOR . $name;
        clearstatcache(true, $path);
        if (@is_file($path)) {
            $files[$path] = [(int) @filesize($path), (int) @filemtime($path)];
        }
    }
    return $files;
}

/** MMDDYY.ext a year ahead, with a 3-digit code in front when that name is taken. */
function watchAutoName(string $extension): string
{
    $date = (new DateTimeImmutable('today'))->modify('+1 year')->format('mdy');
    for ($code = 0; $code <= 999; $code++) {
        $name = ($code === 0 ? '' : sprintf('%03d_', $code)) . $date . '.' . strtolower($extension);
        if (!is_file(dirname(__DIR__) . '/' . $name)) {
            return $name;
        }
    }
    throw new RuntimeException('Too many scheduled files end on the same date.');
}

/**
 * The published name for a folder file. A name already in the scheduled format
 * keeps its end date and seconds; if that name is taken, a W code is put in
 * front (W01_010127_20.mp4). Any other name is dated a year ahead.
 */
function watchTargetName(string $sourceName): array
{
    $ext = strtolower(pathinfo($sourceName, PATHINFO_EXTENSION));
    if (isDisplayMediaName($sourceName) && isSupportedScheduleMediaName($sourceName)) {
        if (!is_file(dirname(__DIR__) . '/' . $sourceName)) {
            return [$sourceName, false];
        }
        $bare = preg_replace('/^[A-Z0-9]{3}_/i', '', $sourceName);
        for ($code = 1; $code <= 99; $code++) {
            $name = sprintf('W%02d_', $code) . $bare;
            if (!is_file(dirname(__DIR__) . '/' . $name)) {
                return [$name, false];
            }
        }
    }
    return [watchAutoName($ext), true];
}

/** The end date in a scheduled media name, or null. */
function watchNameEndDate(string $name): ?DateTimeImmutable
{
    if (!preg_match('/^(?:[A-Z0-9]{3}_)?(\d{2})(\d{2})(\d{2})(?:_\d{1,4})?\./i', $name, $m)) {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!m d y', $m[1] . ' ' . $m[2] . ' ' . $m[3]);
    return $date ?: null;
}

/** Checks that a folder file really is the image or video its name says. */
function watchValidateMedia(string $path, string $kind, int $size): void
{
    if ($size <= 0 || $size > MAX_VIDEO_BYTES) {
        throw new RuntimeException(basename($path) . ' must be smaller than ' . humanBytes(MAX_VIDEO_BYTES) . '.');
    }
    if ($kind === 'images') {
        $image = @getimagesize($path);
        $type = is_array($image) && isset($image[2]) ? $image[2] : 0;
        if ($type !== IMAGETYPE_PNG && $type !== IMAGETYPE_JPEG) {
            throw new RuntimeException(basename($path) . ' is not a valid JPG or PNG image.');
        }
        return;
    }
    $header = @file_get_contents($path, false, null, 0, 12);
    if ($header === false || strlen($header) < 12 || substr($header, 4, 4) !== 'ftyp') {
        throw new RuntimeException(basename($path) . ' is not a valid MP4 video.');
    }
}

/** Copies a folder file into the portal under $targetName, optimized like an upload. */
function watchPublishMedia(string $path, string $targetName): void
{
    $portal = dirname(__DIR__);
    $staged = $portal . '/.upload-' . bin2hex(random_bytes(8)) . '.tmp';
    if (!@copy($path, $staged)) {
        @unlink($staged);
        throw new RuntimeException(basename($path) . ' could not be copied. It may still be open in another program.');
    }
    @chmod($staged, 0644);
    $optimized = optimizeUpload('display_media', $targetName, $staged);
    $source = (string) $optimized['path'];
    $target = $portal . '/' . $targetName;
    if (!@rename($source, $target)) {
        @unlink($target);
        if (!@rename($source, $target)) {
            @unlink($source);
            @unlink($staged);
            throw new RuntimeException('The server could not save ' . $targetName . '.');
        }
    }
    if ($source !== $staged) {
        @unlink($staged);
    }
    registerScheduledMedia($targetName);
}

function watchUnpublishMedia(string $name): void
{
    if (isSupportedScheduleMediaName($name)) {
        @unlink(dirname(__DIR__) . '/' . $name);
        unregisterScheduledMedia($name);
    }
}

/** Gives a folder file a new end date a year ahead, keeping its place in the playback order. */
function watchRenewMedia(string $oldName): string
{
    $newName = watchAutoName(pathinfo($oldName, PATHINFO_EXTENSION));
    $portal = dirname(__DIR__);
    if (!@rename($portal . '/' . $oldName, $portal . '/' . $newName)) {
        return $oldName;
    }
    unregisterScheduledMedia($oldName);
    registerScheduledMedia($newName);
    $order = storedMediaOrder();
    if ($order) {
        saveMediaOrder(array_map(static function (string $token) use ($oldName, $newName): string {
            return $token === $oldName ? $newName : $token;
        }, $order));
    }
    return $newName;
}

/** Mirrors one media folder. Returns [added or updated, removed, problems]. */
function watchSyncMedia(string $kind, string $folder, array &$state): array
{
    $now = time();
    $files = watchListFolder($folder, $kind);
    $changed = 0;
    $removed = 0;
    $problems = [];
    $seen = [];
    foreach ($files as $path => [$size, $mtime]) {
        $key = $kind . '|' . $path;
        $seen[$key] = true;
        $sig = $size . '|' . $mtime;
        $entry = $state['media'][$key] ?? null;
        $published = $entry !== null && is_file(dirname(__DIR__) . '/' . $entry['name']);
        if ($published && $entry['sig'] === $sig) {
            if (!empty($entry['auto'])) {
                $end = watchNameEndDate($entry['name']);
                if ($end !== null && $end < new DateTimeImmutable('+' . WATCH_RENEW_DAYS . ' days')) {
                    $state['media'][$key]['name'] = watchRenewMedia($entry['name']);
                    $changed++;
                }
            }
            continue;
        }
        if ($now - $mtime < WATCH_SETTLE_SECONDS || ($entry['failed'] ?? '') === $sig) {
            continue;
        }
        try {
            watchValidateMedia($path, $kind, $size);
            if ($published) {
                [$name, $auto] = [$entry['name'], !empty($entry['auto'])];
            } else {
                [$name, $auto] = watchTargetName(basename($path));
            }
            watchPublishMedia($path, $name);
            $state['media'][$key] = ['kind' => $kind, 'source' => $path, 'sig' => $sig, 'name' => $name, 'auto' => $auto];
            $changed++;
        } catch (Throwable $error) {
            // Not retried until the file changes, so a bad file is reported once. A
            // version published earlier stays on the scanners meanwhile.
            $failed = $entry ?? ['kind' => $kind, 'source' => $path, 'sig' => '', 'name' => '', 'auto' => false];
            $failed['failed'] = $sig;
            $state['media'][$key] = $failed;
            $problems[] = $error->getMessage();
        }
    }
    foreach ($state['media'] as $key => $entry) {
        if (($entry['kind'] ?? '') === $kind && !isset($seen[$key])) {
            if ((string) ($entry['name'] ?? '') !== '') {
                watchUnpublishMedia((string) $entry['name']);
                $removed++;
            }
            unset($state['media'][$key]);
        }
    }
    return [$changed, $removed, $problems];
}

/** Imports the newest catalog file in the folder when it has changed. Returns [changed, message]. */
function watchSyncCatalog(string $folder, array $c, array &$state): array
{
    $files = watchListFolder($folder, 'catalog');
    $newest = '';
    $newestTime = -1;
    foreach ($files as $path => [$size, $mtime]) {
        if ($mtime > $newestTime) {
            $newest = $path;
            $newestTime = $mtime;
        }
    }
    if ($newest === '') {
        return [false, 'No catalog file in the folder yet. The current catalog is kept.'];
    }
    if (time() - $newestTime < WATCH_SETTLE_SECONDS) {
        return [false, basename($newest) . ' is still being saved. It is read at the next check.'];
    }
    $sig = $newest . '|' . $files[$newest][0] . '|' . $newestTime . '|' . $c['saved_at'];
    if (($state['catalog_sig'] ?? '') === $sig) {
        return [false, 'No changes: ' . basename($newest) . ' was already imported.'];
    }
    if (($state['catalog_failed'] ?? '') === $sig) {
        return [false, (string) ($state['report']['catalog']['message'] ?? 'The catalog file could not be imported.')];
    }
    $source = sourceConfig();
    if (!empty($source['enabled'])) {
        return [false, 'The Data source tab is syncing the catalog, so the catalog folder is not read. Turn one of them off.'];
    }
    try {
        chooseTarget('catalog', $newest, basename($newest));
        $options = ['catalog_format' => $c['catalog_format'], 'positions' => $c['positions'], 'price_places' => $c['price_places']];
        $stats = replaceCatalogUpload($newest, basename($newest), 'catalog.csv', $c['catalog_mode'] === 'merge', $options, false);
    } catch (Throwable $error) {
        $state['catalog_failed'] = $sig;
        throw new RuntimeException(basename($newest) . ': ' . $error->getMessage());
    }
    $state['catalog_sig'] = $sig;
    unset($state['catalog_failed']);
    $count = $stats['merged'] !== null ? $stats['merged']['ready'] : $stats['valid'];
    return [true, 'Imported ' . basename($newest) . ': ' . number_format((int) $count) . ' items ready to sync'
        . ($stats['merged'] !== null ? ' after adding and updating ' . number_format((int) $stats['valid']) : '') . '.'];
}

/**
 * Checks every watched folder once. Returns ['ok', 'changed', 'message'].
 * $trigger is schedule, manual or save, for the activity log.
 */
function watchFoldersSync(string $trigger): array
{
    $c = watchConfig();
    if ($c['mode'] === 'off') {
        return ['ok' => true, 'changed' => false, 'message' => 'Watched folders are off.'];
    }
    $lock = @fopen(WATCH_LOCK_FILE, 'c');
    if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
        if ($lock !== false) {
            fclose($lock);
        }
        return ['ok' => true, 'changed' => false, 'message' => 'The folders are being checked already. Try again in a minute.'];
    }
    @set_time_limit(1800);
    $state = watchState();
    $now = time();
    $messages = [];
    $ok = true;
    $scopes = [];
    $anyChange = false;
    try {
        foreach (watchPaths($c) as $kind => $folder) {
            if ($folder === '') {
                unset($state['report'][$kind]);
                continue;
            }
            try {
                if ($kind === 'catalog') {
                    [$changed, $message] = watchSyncCatalog($folder, $c, $state);
                    if ($changed) {
                        $scopes[] = 'items';
                    }
                    $kindOk = true;
                } else {
                    [$changed, $removed, $problems] = watchSyncMedia($kind, $folder, $state);
                    $parts = [];
                    if ($changed) {
                        $parts[] = 'published ' . $changed;
                    }
                    if ($removed) {
                        $parts[] = 'removed ' . $removed;
                    }
                    $message = $parts ? ucfirst(implode(', ', $parts)) . '.' : 'No changes.';
                    if ($problems) {
                        $message .= ' Skipped: ' . implode(' ', array_slice($problems, 0, 3))
                            . (count($problems) > 3 ? ' (and ' . (count($problems) - 3) . ' more)' : '');
                    }
                    $kindOk = !$problems;
                    $changed = $changed + $removed > 0;
                    if ($changed) {
                        $scopes[] = $kind;
                    }
                }
            } catch (Throwable $error) {
                [$changed, $message, $kindOk] = [false, $error->getMessage(), false];
            }
            $ok = $ok && $kindOk;
            $anyChange = $anyChange || $changed;
            $previous = $state['report'][$kind] ?? [];
            $state['report'][$kind] = ['at' => $now, 'ok' => $kindOk, 'message' => $message,
                'changed_at' => $changed ? $now : (int) ($previous['changed_at'] ?? 0)];
            if ($changed || (!$kindOk && ($previous['message'] ?? '') !== $message)) {
                $messages[] = WATCH_KINDS[$kind] . ': ' . $message;
            }
        }
        $state['last_run'] = $now;
        sourceWriteFile(WATCH_STATE_FILE, $state);
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
    if ($scopes && $c['notify']) {
        foreach (array_unique($scopes) as $scope) {
            try {
                requestDeviceSync($scope);
            } catch (Throwable $ignored) {
                // Scanners still pick the change up at their next scheduled sync.
            }
        }
    }
    $summary = $messages ? implode(' ', $messages) : 'Checked the folders: no changes.';
    if ($messages && $trigger !== 'manual') {
        portalLog('folder_sync', $summary);
    }
    return ['ok' => $ok, 'changed' => $anyChange, 'message' => $summary];
}

function renderWatchFolders(string $role): void
{
    $c = watchConfig();
    $state = watchState();
    $paths = watchPaths($c);
    $isAdmin = $role === 'admin';
    $tick = is_file(SOURCE_TICK_FILE) ? (int) filemtime(SOURCE_TICK_FILE) : 0;
    $csrf = h(csrfToken());
    $published = count(watchedMediaNames());
    if (!$isAdmin && $c['mode'] === 'off') {
        return;
    }
    ?>
    <details class="card watch-card"<?= $c['mode'] !== 'off' ? ' data-has-file="1"' : '' ?>>
        <summary class="card-head">
            <span class="card-head-main">
                <span class="slot-icon"><?= icon('download') ?></span>
                <span class="card-head-text">
                    <h2>Watched folders</h2>
                    <span class="card-status"><?= $c['mode'] === 'off' ? 'Off: files are added with the upload forms'
                        : ($c['mode'] === 'one' ? 'One folder' : 'Separate folders') . ' – ' . $published . ' media file' . ($published === 1 ? '' : 's') . ' from folders' ?></span>
                </span>
            </span>
            <span class="card-head-right"><span class="chevron"><?= icon('chevron') ?></span></span>
        </summary>
        <div class="card-body">
            <p class="subtle">Save photos, videos or the product file in a folder on this server and the portal publishes them
                within a minute, with no upload. The folder is mirrored: a changed file is published again, and a photo or video
                deleted from the folder is removed from the scanners. Subfolders are not read.</p>
            <?php if ($c['mode'] !== 'off'): ?>
                <div class="watch-status">
                    <?php foreach ($paths as $kind => $folder): if ($folder === '') continue; $report = $state['report'][$kind] ?? null; ?>
                        <div class="watch-row">
                            <strong><?= h(WATCH_KINDS[$kind]) ?></strong>
                            <code class="wrap"><?= h($folder) ?></code>
                            <span class="tag <?= $report === null ? 'neutral' : ($report['ok'] ? 'active' : 'failed') ?>"><?= $report === null ? 'Not checked yet' : ($report['ok'] ? 'OK' : 'Needs attention') ?></span>
                            <?php if ($report !== null): ?>
                                <p class="subtle"><?= h($report['message']) ?> Checked <time data-local datetime="<?= h(date('c', (int) $report['at'])) ?>"><?= h(date('M j, Y g:i A', (int) $report['at'])) ?></time>.</p>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                    <?php if (time() - $tick > 300): ?>
                        <p class="source-message is-error">The scheduler has not run in the last 5 minutes, so folders are only read when
                            someone presses Check folders now. Servers set up with the installer run it by themselves; on other hosting add a
                            cron job that runs every minute: <code><?= h(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'index.php') ?> --catalog-source-sync</code></p>
                    <?php endif; ?>
                    <?php if (portalCan($role, 'watch_sync')): ?>
                        <form method="post" class="actions">
                            <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="action" value="watch_sync">
                            <button class="secondary" type="submit">Check folders now</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if ($isAdmin): ?>
                <form method="post" class="watch-form" data-watch-form autocomplete="off">
                    <input type="hidden" name="csrf" value="<?= $csrf ?>">
                    <input type="hidden" name="action" value="save_watch_folders">
                    <div class="choice-list" role="radiogroup" aria-label="Watched folders">
                        <?php foreach (['off' => ['Off', 'Add files with the upload forms only.'],
                                        'one' => ['One folder for everything', 'Photos (JPG, PNG), videos (MP4) and, if ticked below, the product file all go in one folder. The portal sorts them by file type.'],
                                        'separate' => ['A folder for each', 'The product catalog, photos and videos each have their own folder. Leave a folder empty to keep using uploads for it.'],
                                       ] as $mode => [$label, $hint]): ?>
                            <label class="choice">
                                <input type="radio" name="watch_mode" value="<?= $mode ?>"<?= $c['mode'] === $mode ? ' checked' : '' ?>>
                                <span><strong><?= h($label) ?></strong><small><?= h($hint) ?></small></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div data-watch-show="one">
                        <label for="watch-folder">Folder on this server</label>
                        <input id="watch-folder" name="watch_folder" type="text" spellcheck="false" value="<?= h($c['folder']) ?>"
                               placeholder="D:\PriceVerifier\Media">
                    </div>
                    <div data-watch-show="separate" class="watch-paths">
                        <?php foreach (['catalog' => 'D:\PriceVerifier\Catalog', 'images' => 'D:\PriceVerifier\Photos', 'videos' => 'D:\PriceVerifier\Videos'] as $kind => $example): ?>
                            <div>
                                <label for="watch-<?= $kind ?>"><?= h(WATCH_KINDS[$kind]) ?> folder</label>
                                <input id="watch-<?= $kind ?>" name="watch_<?= $kind ?>" type="text" spellcheck="false" value="<?= h($c[$kind]) ?>"
                                       placeholder="<?= h($example) ?>">
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div data-watch-show="one separate">
                        <p class="subtle">Use the full path as this server sees it. On Windows, use a local folder or a \\server\share path
                            (mapped drive letters are not visible to the server's service).</p>
                        <label class="consent"><input type="checkbox" name="watch_catalog_on" value="1" data-watch-catalog<?= $c['catalog_on'] ? ' checked' : '' ?>>
                            Read the product catalog from a folder</label>
                        <div class="import-layout" data-watch-catalog-options>
                            <p class="subtle">The newest CSV, TXT, PSV, DAT, PIPE or Excel file in the folder is imported when it changes.
                                If the file is deleted the catalog stays as it is. Check a known price after the first import.</p>
                            <div class="watch-catalog-grid">
                            <div>
                            <div class="choice-list" role="radiogroup" aria-label="What the import does">
                                <label class="choice"><input type="radio" name="catalog_mode" value="replace"<?= $c['catalog_mode'] === 'replace' ? ' checked' : '' ?>>
                                    <span><strong>Replace the whole catalog</strong><small>The file becomes the full product list.</small></span></label>
                                <label class="choice"><input type="radio" name="catalog_mode" value="merge"<?= $c['catalog_mode'] === 'merge' ? ' checked' : '' ?>>
                                    <span><strong>Add and update only</strong><small>Items in the file are added or updated; everything else stays.</small></span></label>
                            </div>
                            </div>
                            <div>
                            <label for="watch-format">File layout</label>
                            <select id="watch-format" name="catalog_format">
                                <?php foreach (['headers' => 'Column names in the first row', 'pipe_list' => 'Pipe ( | ) without a header', 'csv_list' => 'Comma without a header'] as $value => $label): ?>
                                    <option value="<?= $value ?>"<?= $c['catalog_format'] === $value ? ' selected' : '' ?>><?= h($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="subtle">Without a header, count columns from 1, including empty fields.</p>
                            <div class="import-grid">
                                <?php foreach (catalogFieldLabels() as $field => $label): ?>
                                    <label><?= h($label) ?><?= in_array($field, ['barcode', 'name', 'price'], true) ? '' : ' (optional)' ?>
                                        <input type="number" name="positions[<?= h($field) ?>]" min="1" max="9999" inputmode="numeric"
                                               value="<?= h((string) ($c['positions'][$field] ?? '')) ?>">
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <label for="watch-places">Price conversion</label>
                            <select id="watch-places" name="price_places">
                                <?php foreach (['0' => 'As written in pesos', '2' => 'Divide by 100 (19201 becomes 192.01)', '1' => 'Divide by 10 (19201 becomes 1920.10)',
                                                '3' => 'Divide by 1,000 (19201 becomes 19.20)', '4' => 'Divide by 10,000 (19201 becomes 1.92)'] as $value => $label): ?>
                                    <option value="<?= $value ?>"<?= $c['price_places'] === (string) $value ? ' selected' : '' ?>><?= h($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                            </div>
                            </div>
                        </div>
                        <label class="consent"><input type="checkbox" name="watch_notify" value="1"<?= $c['notify'] ? ' checked' : '' ?>>
                            Tell connected scanners to sync after a change</label>
                        <p class="subtle">Photos and videos named like <code>000_123127_20.mp4</code> keep that end date and seconds per turn.
                            Other names play until the file is deleted from the folder.</p>
                    </div>
                    <div class="actions">
                        <button class="primary" type="submit">Save folders</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </details>
    <?php
}
