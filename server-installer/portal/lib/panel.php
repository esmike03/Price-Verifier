<?php
declare(strict_types=1);

function activityFeed(array $entries): void
{
    if (!$entries) echo '<p class="subtle">Recent changes will appear here.</p>';
    foreach ($entries as $entry): ?>
        <div class="event">
            <span class="event-mark"><?= icon($entry['action']==='request_sync'?'scan':'activity') ?></span>
            <div><strong><?= h(ucfirst(str_replace('_',' ',$entry['action']))) ?></strong>
                <span class="subtle"> – <?= h($entry['actor']) ?></span>
                <p class="subtle"><?= h($entry['details']) ?></p></div>
            <time><?= h(agoLabel(time()-$entry['stamp'], (int)$entry['stamp'])) ?></time>
        </div>
    <?php endforeach;
}

$history = $portalDatabase ? $portalDatabase->query('SELECT * FROM activity ORDER BY id DESC LIMIT 50')->fetchAll() : [];
$revision = null;
$revisionError = false;
try {
    $revision = catalogSnapshot();
} catch (Throwable $e) {
    $revisionError = true;
}
$totalItems = $revision['count'] ?? ($catalogQuery === '' ? $catalogView['total'] : 0);
$activeOffers = count(array_filter($promos, static function($p) use ($promoToday) {
    return promoStatus($p,$promoToday) === 'active';
}));
$metrics = [
    ['catalog','Products',number_format((int)$totalItems),'box'],
    ['promos','Active offers',number_format($activeOffers),'tag'],
    ['media','Media files',number_format(count($idleMediaOrder)),'image'],
    ['scanners','Online scanners',$scannerList['online'] . ' / ' . count($scannerList['devices']),'scan'],
];
$analytics = portalSetting('analytics') === '1';
$csrf = h(csrfToken());
?>
<div class="tab-panel active" id="tab-overview" data-tab="overview" role="tabpanel">
    <?php if (!$portalDatabase): ?>
        <p class="notice">Enable PHP PDO SQLite to use catalog revisions, reports and staff accounts. CSV sync remains available.</p>
    <?php elseif ($revisionError): ?>
        <p class="notice error">This catalog could not be verified. Check for duplicate barcodes, missing values and invalid prices before syncing.</p>
    <?php endif; ?>
    <div class="metrics">
        <?php foreach ($metrics as [$key,$label,$value,$symbol]): ?>
            <button class="metric" type="button" data-jump="<?= $key ?>">
                <span><?= icon($symbol) ?><?= h($label) ?></span>
                <strong<?= $key==='scanners'?' data-count-scanners':'' ?>><?= h($value) ?></strong>
                <span class="go-arrow">↗</span>
            </button>
        <?php endforeach; ?>
    </div>
    <div class="overview-columns">
        <section class="card wide">
            <div class="card-head"><h2>Catalog status</h2>
                <button class="ghost mini-link" type="button" data-jump="catalog">Open catalog <?= icon('chevron') ?></button>
            </div>
            <div class="catalog-feature">
                <div class="feature-art" aria-hidden="true"><div><span>PV &nbsp; / &nbsp; <?= $revision ? h(strtoupper(substr($revision['revision'],0,6))) : 'STORE' ?></span><b></b></div></div>
                <div>
                    <h3><?= $revision ? 'Ready to sync' : ($revisionError ? 'Review catalog' : 'Set up a catalog') ?></h3>
                    <?php if ($revision): ?>
                        <p class="subtle"><?= h($revision['file']) ?> – <?= h(humanBytes(filesize(activeCatalogPath()))) ?></p>
                        <p class="subtle">Revision <code><?= h(substr($revision['revision'],0,10)) ?></code></p>
                        <p class="subtle">Published <?= h(date('M j, Y – H:i', (int)$revision['published'])) ?></p>
                    <?php else: ?>
                        <p class="subtle">Upload a product file or connect a POS data source.</p>
                    <?php endif; ?>
                    <?php if ($revision && portalCan($role,'request_sync')): ?>
                        <form method="post">
                            <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="action" value="request_sync">
                            <input type="hidden" name="scope" value="items"><button type="submit" class="primary"><?= icon('scan') ?> Sync all scanners</button>
                        </form>
                    <?php elseif ($canEditCatalog): ?>
                        <button type="button" class="primary" data-jump="catalog"><?= icon('plus') ?> Import products</button>
                    <?php endif; ?>
                </div>
            </div>
        </section>
        <section class="card">
            <div class="card-head"><h2>Quick actions</h2></div>
            <div class="quick">
                <?php foreach (['catalog'=>['Browse products','box'],'promos'=>['Manage promotions','tag'],
                               'design'=>['Display design','palette'],'scanners'=>['View scanners','scan']] as $key=>[$label,$symbol]): ?>
                    <button class="ghost" type="button" data-jump="<?= $key ?>"><?= icon($symbol) ?><?= h($label) ?><?= icon('chevron') ?></button>
                <?php endforeach; ?>
            </div>
        </section>
    </div>
    <section class="card">
        <div class="card-head"><h2>Recent activity</h2><button class="ghost mini-link" type="button" data-jump="activity">All reports <?= icon('chevron') ?></button></div>
        <div class="card-body"><?php activityFeed(array_slice($history,0,4)); ?></div>
    </section>
</div>

<div class="tab-panel" id="tab-activity" data-tab="activity" role="tabpanel">
    <section class="card">
        <div class="card-head"><h2>Scan activity</h2><span class="tag neutral"><?= $analytics?'Last 7 days':'Collection off' ?></span></div>
        <div class="card-body">
        <?php if (!$analytics): ?>
            <p class="subtle">An administrator can enable aggregate scan counts in Settings.</p>
        <?php else:
            $start = date('Y-m-d', strtotime('-6 days'));
            $counts = $portalDatabase->prepare('SELECT day, SUM(hits) AS total FROM scans WHERE day>=? GROUP BY day');
            $counts->execute([$start]);
            $series = $counts->fetchAll(PDO::FETCH_KEY_PAIR);
            $peak = max(array_merge([1],array_values($series)));
            ?>
            <div class="week">
            <?php for ($i=6;$i>=0;$i--): $day = strtotime("-$i days"); $hits = $series[date('Y-m-d',$day)] ?? 0; ?>
                <div><strong><?= number_format($hits) ?></strong><b style="height:<?= 2+round($hits*92/$peak) ?>px"></b><?= date('D',$day) ?></div>
            <?php endfor; ?>
            </div>
            <p class="subtle">Counts are grouped by the server date when the batch arrives.</p>
            <div class="overview-columns">
                <?php foreach ([1=>'Top products',0=>'Unknown barcodes'] as $found=>$title):
                    $rank = $portalDatabase->prepare('SELECT s.barcode,p.name,SUM(s.hits) total FROM scans s LEFT JOIN products p ON s.barcode=p.barcode
                        WHERE s.day>=? AND s.found=? GROUP BY s.barcode ORDER BY total DESC LIMIT 10');
                    $rank->execute([$start,$found]); ?>
                    <div><h3><?= $title ?></h3>
                    <?php foreach ($rank as $r): ?>
                        <p class="rank"><span><?= h($r['name'] ?: $r['barcode']) ?></span><strong><?= number_format($r['total']) ?></strong></p>
                    <?php endforeach; ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        </div>
    </section>
    <section class="card"><div class="card-head"><h2>Activity log</h2><span class="tag neutral">Latest 50</span></div>
        <div class="card-body"><?php activityFeed($history); ?></div></section>
</div>

<?php if ($role === 'admin'): ?>
<div class="tab-panel" id="tab-settings" data-tab="settings" role="tabpanel">
    <?php if (!$portalDatabase): ?><p class="notice">Enable PHP PDO SQLite to use store settings.</p><?php else: ?>
    <section class="card">
        <div class="card-head"><h2>Store preferences</h2></div>
        <form method="post" class="card-body">
            <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="action" value="portal_settings">
            <label for="store-label">Store name on this portal</label>
            <input type="text" id="store-label" name="store" maxlength="80" required value="<?= h($storeName) ?>">
            <label class="consent"><input type="checkbox" name="analytics"<?= $analytics?' checked':'' ?>> Collect barcode counts from v7 scanners</label>
            <p class="subtle">Reports include scanner serial, product barcode, match status and counts. Active collection keeps 30 days of batches.</p>
            <div class="actions"><button type="submit" class="primary">Save preferences</button></div>
        </form>
    </section>
    <section class="card">
        <div class="card-head"><h2>Portal accounts</h2></div>
        <div class="card-body">
            <p class="subtle">Viewers can read. Marketing can change display media, the scrolling message, promotions and design, but not products or prices.
                Operators can edit content and prices. Managers can also send scanner requests. Only admin can change the POS connection, watched folders, APK or accounts.</p>
            <form method="post" class="inline-fields">
                <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="action" value="add_user">
                <label>Username<input type="text" name="username" minlength="3" maxlength="32" autocomplete="off" required></label>
                <label>Password<input type="password" name="password" minlength="10" maxlength="72" autocomplete="new-password" required></label>
                <label>Access<select name="role"><option value="viewer">Viewer</option><option value="marketing">Marketing</option><option value="operator">Operator</option><option value="manager">Manager</option></select></label>
                <button type="submit" class="primary">Add account</button>
            </form>
            <?php foreach ($portalDatabase->query('SELECT username,role FROM users ORDER BY username') as $account): ?>
                <form class="rank" method="post" data-confirm="Remove this portal account?">
                    <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="action" value="delete_user">
                    <input type="hidden" name="username" value="<?= h($account['username']) ?>">
                    <?= h($account['username']) ?> – <?= h($account['role']) ?>
                    <button type="submit" class="secondary btn-sm">Remove</button>
                </form>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>
</div>
<?php endif; ?>
