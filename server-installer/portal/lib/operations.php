<?php
declare(strict_types=1);

// Local operational data only. Scanner authorization stays in Android DeviceAccess.
const PV_DATA = __DIR__ . '/../.pv-data';

function portalDb(): ?PDO
{
    static $db;
    if ($db instanceof PDO) return $db;
    if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) return null;
    if (!is_dir(PV_DATA) && !@mkdir(PV_DATA, 0700) && !is_dir(PV_DATA)) {
        throw new RuntimeException('Cannot create the private portal data folder.');
    }
    if (!is_file(PV_DATA . '/.htaccess')) file_put_contents(PV_DATA . '/.htaccess', "Require all denied\n");
    $connection = new PDO('sqlite:' . PV_DATA . '/portal.sqlite', null, null,
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $connection->exec('PRAGMA busy_timeout=5000');
    if (!(int)$connection->query('PRAGMA user_version')->fetchColumn()) {
        $connection->exec('CREATE TABLE IF NOT EXISTS products(barcode TEXT PRIMARY KEY, name TEXT,
                    uom TEXT, category TEXT, price TEXT, item_code TEXT);
            CREATE TABLE IF NOT EXISTS snapshot(id INTEGER PRIMARY KEY, revision TEXT, file TEXT, count INTEGER,
                    previous TEXT, delta TEXT, published INTEGER);
            CREATE TABLE IF NOT EXISTS settings(name TEXT PRIMARY KEY, value TEXT);
            CREATE TABLE IF NOT EXISTS users(username TEXT PRIMARY KEY, hash TEXT, role TEXT);
            CREATE TABLE IF NOT EXISTS activity(id INTEGER PRIMARY KEY, stamp INTEGER, actor TEXT, action TEXT, details TEXT);
            CREATE TABLE IF NOT EXISTS batches(id TEXT PRIMARY KEY, stamp INTEGER);
            CREATE TABLE IF NOT EXISTS scans(day TEXT, serial TEXT, barcode TEXT, found INTEGER, hits INTEGER,
                    PRIMARY KEY(day,serial,barcode,found));
            PRAGMA user_version=1');
    }
    $db = $connection;
    return $db;
}

function portalSetting(string $name, string $fallback = ''): string
{
    if (!($db = portalDb())) return $fallback;
    $q = $db->prepare('SELECT value FROM settings WHERE name=?');
    $q->execute([$name]);
    $value = $q->fetchColumn();
    return $value === false ? $fallback : (string)$value;
}

function portalUser(string $name): ?array
{
    if (!($db = portalDb())) return null;
    $q = $db->prepare('SELECT * FROM users WHERE username=?');
    $q->execute([$name]);
    return $q->fetch() ?: null;
}

function portalRole(): string
{
    if (empty($_SESSION['authenticated'])) return '';
    // Old password-only logins remain the local owner.
    $name = $_SESSION['actor'] ?? 'admin';
    if ($name === 'admin') return 'admin';
    $user = portalUser($name);
    if (!$user || !hash_equals(hash('sha256', $user['hash']), $_SESSION['login_key'] ?? '')) {
        unset($_SESSION['authenticated']);
        return '';
    }
    return $user['role'];
}

function portalCan(string $role, string $action, string $slot = ''): bool
{
    if ($role === 'admin') return true;
    if ($role === 'viewer' || $role === '') return false;
    if ($role === 'marketing') {
        // Display content only: media, the scrolling message, promotions and the
        // Design tab. Never products, prices, scanner requests or the server setup.
        if (in_array($action, ['upload','remove','rename'], true)) {
            return in_array($slot, ['logo','banner','display_media','video','marquee'], true);
        }
        return in_array($action, ['save_marquee','set_media_order','save_promo','delete_promo',
            'purge_ended_promos','save_design','upload_promos'], true);
    }
    if (in_array($action, ['upload','remove','rename'], true)) return $slot !== 'app';
    return in_array($action, ['catalog_preview','manual_item','delete_item','save_marquee','save_catalog_columns',
        'set_media_order','save_promo','delete_promo','purge_ended_promos','save_design','upload_promos'], true)
        || ($role === 'manager' && in_array($action, ['request_sync','forget_scanner','source_sync','watch_sync'], true));
}

function portalLog(string $action, string $details): void
{
    try {
        if (!($db = portalDb())) return;
        $actor = $_SESSION['actor'] ?? (PHP_SAPI === 'cli' ? 'scheduler' : 'admin');
        $db->prepare('INSERT INTO activity(stamp, actor, action, details) VALUES(?,?,?,?)')
           ->execute([time(), $actor, $action, substr($details, 0, 600)]);
        $db->exec('DELETE FROM activity WHERE id <= (SELECT max(id)-5000 FROM activity)');
    } catch (Throwable $e) {
        error_log('Unable to record portal activity.');
    }
}

function portalPreferences(string $action, array $input): void
{
    if (!($db = portalDb())) throw new RuntimeException('This option requires PHP PDO SQLite.');
    if ($action === 'portal_settings') {
        $store = trim((string)($input['store'] ?? ''));
        if ($store === '' || strlen($store) > 80) throw new RuntimeException('Enter a store name of up to 80 bytes.');
        $save = $db->prepare('INSERT OR REPLACE INTO settings VALUES(?,?)');
        $save->execute(['store',$store]);
        $save->execute(['analytics',isset($input['analytics']) ? '1' : '0']);
        setFlash('Store preferences saved.');
        return;
    }
    $name = strtolower(trim((string)($input['username'] ?? '')));
    if (!preg_match('/^[a-z0-9_.-]{3,32}$/D', $name) || $name === 'admin') {
        throw new RuntimeException('Use 3–32 letters, digits, dots, underscores or dashes. The owner name is reserved.');
    }
    if ($action === 'delete_user') {
        $db->prepare('DELETE FROM users WHERE username=?')->execute([$name]);
        setFlash("Removed $name from the portal.");
        return;
    }
    $password = (string)($input['password'] ?? '');
    $role = (string)($input['role'] ?? '');
    if (strlen($password) < 10 || strlen($password) > 72 || !in_array($role, ['manager','operator','marketing','viewer'], true)) {
        throw new RuntimeException('Choose a role and a password between 10 and 72 bytes.');
    }
    if (portalUser($name)) throw new RuntimeException('That portal username already exists.');
    $db->prepare('INSERT INTO users VALUES(?,?,?)')->execute([$name,password_hash($password,PASSWORD_DEFAULT),$role]);
    setFlash("Created $role account for $name.");
}

/** Counts are opt-in and grouped by the day the store received them. Deduplicate retried batches. */
function receiveCounts(string $serial): ?string
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') return null;
    $batch = json_decode((string)file_get_contents('php://input', false, null, 0, 32768), true);
    if (!is_array($batch) || !is_array($batch['rows'] ?? null) || count($batch['rows']) > 50
        || !preg_match('/^[0-9a-f-]{36}$/D', (string)($batch['id'] ?? ''))) return null;
    $db = portalDb();
    if (!$db) return null;
    $db->beginTransaction();
    try {
        $seen = $db->prepare('INSERT OR IGNORE INTO batches VALUES(?,?)');
        $seen->execute([$batch['id'],time()]);
        if ($seen->rowCount()) {
            $save = $db->prepare('INSERT INTO scans VALUES(?,?,?,?,?)
                ON CONFLICT(day,serial,barcode,found) DO UPDATE SET hits=hits+excluded.hits');
            foreach ($batch['rows'] as $row) {
                if (!is_array($row) || !is_string($row[0] ?? null) || strlen($row[0]) > 192
                    || !is_bool($row[1] ?? null) || !is_int($row[2] ?? null) || $row[2]<1) continue;
                $save->execute([date('Y-m-d'),$serial,$row[0],(int)$row[1],$row[2]]);
            }
            $db->prepare('DELETE FROM scans WHERE day<?')->execute([date('Y-m-d',strtotime('-29 days'))]);
            $db->prepare('DELETE FROM batches WHERE stamp<?')->execute([time()-2592000]);
        }
        $db->commit();
        return $batch['id'];
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

/** The queue is committed under the same lock as device check-ins. Older apps see only broadcasts. */
function nextDeviceJob(array &$state, string $serial, int $done, bool $ok, string $message, int $now): ?array
{
    $next = null;
    foreach ($state['jobs'] as &$job) {
        if ($job['target'] !== '' && $job['target'] !== $serial) continue;
        if ($job['id'] === $done && !isset($job['results'][$serial])) {
            $job['results'][$serial] = ['ok'=>$ok, 'message'=>$message, 'at'=>$now];
        }
        if ($next === null && $now-$job['at'] <= 86400 && !isset($job['results'][$serial])) {
            $job['received'][$serial] = $now;
            $next = $job;
        }
    }
    return $next;
}

function renderJobHistory(): void
{
    $jobs = array_reverse(deviceSyncState()['jobs']);
    if (!$jobs) return;
    ?>
    <section class="card">
        <div class="card-head"><h2>Request history</h2><span class="tag neutral">Latest 20</span></div>
        <div class="card-body">
        <?php foreach (array_slice($jobs,0,20) as $job):
            $results = $job['results'] ?? [];
            $received = $job['received'] ?? [];
            $done = count(array_filter($results, static function($r){return $r['ok'];}));
            ?>
            <details class="job" data-job="<?= (int)$job['id'] ?>">
                <summary><?= h(DEVICE_SYNC_SCOPES[$job['scope']] ?? 'Sync') ?> – <?= h($job['target'] ?: 'All scanners') ?>
                    – <?= h(date('M j, H:i', $job['at'])) ?> – <?= $done ?> done – <?= count($results)-$done ?> failed
                    <?= time()-$job['at'] > 86400 ? ' – Expired' : '' ?></summary>
                <?php if (!$received): ?><p class="subtle">No v7 scanner has picked this up yet.</p><?php endif; ?>
                <?php foreach ($received as $serial=>$when): ?>
                    <p><?= h((string)$serial) ?> – <?= !isset($results[$serial]) ? 'Received' :
                        ($results[$serial]['ok']?'Done':'Failed') . ' – ' . h($results[$serial]['message']) ?></p>
                <?php endforeach; ?>
            </details>
        <?php endforeach; ?>
        </div>
    </section>
    <?php
}
