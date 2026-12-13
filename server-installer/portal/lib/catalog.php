<?php
declare(strict_types=1);

// PriceParser.java uses the same decimal conventions. Never discard arbitrary characters.
function catalogDecimal(string $input, string $format = 'auto'): ?string
{
    $value = preg_replace('/^(?:php|p|\$|\x{20b1})\s*/iu', '', trim($input));
    if ($value === null || strlen($value) > 48) return null;
    if ($format === 'comma') {
        if (!preg_match('/^(?:[0-9]+|[0-9]{1,3}(?:\.[0-9]{3})+)(?:,[0-9]+)?$/D', $value)) return null;
        $value = str_replace(['.', ','], ['', '.'], $value);
    } elseif ($format === 'auto' && preg_match('/^[0-9]+,[0-9]{1,2}$/D', $value)) {
        $value = str_replace(',', '.', $value);
    } elseif (preg_match('/^(?:(?:[0-9]+|[0-9]{1,3}(?:,[0-9]{3})+)(?:\.[0-9]*)?|\.[0-9]+)$/D', $value)) {
        $value = str_replace(',', '', $value);
    } else {
        return null;
    }
    [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
    $whole = ltrim($whole, '0') ?: '0';
    $digits = str_pad($fraction, 3, '0');
    $cents = ltrim($whole . substr($digits, 0, 2), '0') ?: '0';
    $limit = (string) PHP_INT_MAX;
    if (strlen($cents) > strlen($limit) || (strlen($cents) === strlen($limit)
        && (strcmp($cents, $limit) > 0 || ($cents === $limit && $digits[2] >= '5')))) return null;
    return $whole . ($fraction === '' ? '' : '.' . $fraction);
}

function catalogMoney(string $value, string $format = 'auto'): ?string
{
    $clean = catalogDecimal($value, $format);
    if ($clean === null) return null;
    [$units, $fraction] = array_pad(explode('.', $clean, 2), 2, '');
    $fraction = str_pad($fraction, 3, '0');
    $amount = (int) ($units . substr($fraction, 0, 2)) + (int) ($fraction[2] >= '5');
    return intdiv($amount, 100) . '.' . str_pad((string) ($amount % 100), 2, '0', STR_PAD_LEFT);
}

/** Serialize the complete read, merge and publish cycle, including the CLI schedule. */
function catalogLock(): void
{
    static $handle;
    if (is_resource($handle)) return;
    $handle = fopen(dirname(__DIR__) . '/.catalog-writer.lock', 'c');
    if (!$handle || !flock($handle, LOCK_EX)) throw new RuntimeException('Cannot lock the catalog.');
    clearstatcache();
}

function publishCatalogFile(string $staged, string $target): void
{
    clearstatcache(true, $staged);
    $size = filesize($staged);
    if (!$size || $size > 100 * 1024 * 1024) throw new RuntimeException('Catalog must be between 1 byte and 100 MB.');
    @chmod($staged, 0644);
    if (!@rename($staged, $target)) {
        throw new RuntimeException('Close the catalog in other programs and try again. Previous file kept.');
    }
    clearstatcache();
}

/** Use a decimal string to avoid precision loss, even with zero-padded POS amounts. */
function catalogImportPrice(string $raw, int $places): ?string
{
    $raw = trim($raw);
    if (!$places) return catalogMoney($raw);
    if ($places < 1 || $places > 4 || !preg_match('/^[0-9]{1,48}$/D', $raw)) return null;
    $digits = str_pad(ltrim($raw, '0'), $places + 1, '0', STR_PAD_LEFT);
    return catalogMoney(substr($digits, 0, -$places) . '.' . substr($digits, -$places));
}

function importPositions(array $map): array
{
    $positions = [];
    foreach (catalogFieldLabels() as $key => $label) {
        $number = trim((string)($map[$key] ?? ''));
        if ($number === '' && !in_array($key, ['barcode', 'name', 'price'], true)) {
            $positions[$key] = -1;
            continue;
        }
        if (!preg_match('/^[1-9][0-9]{0,3}$/D', $number)) {
            throw new RuntimeException("Choose a column number for $label, starting at 1.");
        }
        $index = (int)$number - 1;
        if (in_array($index, $positions, true)) throw new RuntimeException("Column $number is assigned twice.");
        $positions[$key] = $index;
    }
    return $positions;
}

/** Shared by the preview and the full upload. The first data record is never consumed as a header in list mode. */
function catalogImportRows($input, array $options): Generator
{
    $format = $options['catalog_format'] ?? 'headers';
    $places = (string)($options['price_places'] ?? '0');
    if (!in_array($format, ['headers','pipe_list','csv_list'], true) || !preg_match('/^[0-4]$/D', $places)) {
        throw new RuntimeException('Choose the file format and how to read prices.');
    }
    if (fread($input, 3) !== "\xEF\xBB\xBF") rewind($input);
    $start = ftell($input);
    if ($format === 'headers') {
        foreach ([',','|'] as $delimiter) {
            fseek($input, $start);
            $header = fgetcsv($input, 0, $delimiter, '"', '');
            $schema = $header ? catalogSchemaFromHeaders($header) : null;
            if ($schema) break;
        }
        if (!$schema) throw new RuntimeException('Cannot find barcode, name and price. For a direct list choose the format without a header.');
    } else {
        $delimiter = $format === 'pipe_list' ? '|' : ',';
        $schema = importPositions($options['positions'] ?? []);
    }
    while (($row = fgetcsv($input, 0, $delimiter, '"', '')) !== false) {
        if ($row === [null]) continue;
        $item = catalogItemFromRow($row, $schema);
        $raw = catalogCell($row, $schema['price']);
        if ($item) $item['price'] = catalogImportPrice($raw, (int)$places);
        yield [$item, $row, $raw];
    }
}

function previewCatalogImport(): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    try {
        $file = $_FILES['sample'] ?? [];
        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name']) || $file['size'] > 65536) {
            throw new RuntimeException('Choose a text catalog first.');
        }
        $input = fopen($file['tmp_name'], 'rb');
        $rows = [];
        $fields = [];
        if (in_array($_POST['catalog_format'] ?? '', ['pipe_list','csv_list'], true)) {
            if (fread($input, 3) !== "\xEF\xBB\xBF") rewind($input);
            $delimiter = $_POST['catalog_format'] === 'pipe_list' ? '|' : ',';
            do { $fields = fgetcsv($input, 0, $delimiter, '"', ''); } while ($fields === [null]);
            rewind($input);
        }
        foreach (catalogImportRows($input, $_POST) as [$item,$row,$raw]) {
            $rows[] = ['fields'=>$row, 'item'=>$item, 'raw'=>$raw,
                'valid'=>$item && $item['price'] !== null && !isScientificBarcode($item['barcode'])];
            if (count($rows) === 3) break;
        }
        fclose($input);
        if (!$rows) throw new RuntimeException('No products to preview.');
        echo json_encode(['rows'=>$rows], JSON_INVALID_UTF8_SUBSTITUTE);
    } catch (Throwable $e) {
        echo json_encode(['error'=>$e->getMessage(), 'fields'=>$fields ?? []], JSON_INVALID_UTF8_SUBSTITUTE);
    }
    exit;
}

/** Normalize prices before publishing, including for v6 devices that strip commas. */
function normalizeUpload(string $source, bool $merge, array &$stats, array $options = []): string
{
    $file = dirname(__DIR__) . '/.catalog-' . bin2hex(random_bytes(8)) . '.tmp';
    $input = fopen($source, 'rb');
    $output = fopen($file, 'wb');
    if (!$input || !$output) throw new RuntimeException('Cannot prepare the catalog.');
    $seen = [];
    $stats = ['valid'=>0, 'invalid'=>0, 'scientific'=>0, 'duplicates'=>0];
    try {
        fputcsv($output, ['barcode','name','uom','category','price','item_code'], ',', '"', '');
        foreach (catalogImportRows($input, $options) as [$item]) {
            if ($item && isScientificBarcode($item['barcode'])) {
                $stats['scientific']++;
                continue;
            }
            if (!$item || $item['price'] === null) {
                $stats['invalid']++;
                continue;
            }
            if (isset($seen[$item['barcode']])) {
                $stats['duplicates']++;
                continue;
            }
            $seen[$item['barcode']] = true;
            $stats['valid']++;
            writeCatalogItemLine($output, $item);
        }
        if (!$merge && ($stats['invalid'] || $stats['scientific'])) {
            throw new RuntimeException('Replacement stopped. Correct ' . ($stats['invalid'] + $stats['scientific'])
                . ' invalid rows or use Add and update only. Previous catalog kept.');
        }
        if (!fflush($output)) throw new RuntimeException('Catalog write failed.');
    } catch (Throwable $e) {
        fclose($input);
        fclose($output);
        @unlink($file);
        throw $e;
    }
    fclose($input);
    fclose($output);
    return $file;
}

function catalogSnapshot(): ?array
{
    $path = activeCatalogPath();
    if (!is_file($path) || !($db = portalDb())) return null;
    $hash = hash_file('sha256', $path);
    $last = $db->query('SELECT * FROM snapshot WHERE id=1')->fetch(PDO::FETCH_ASSOC);
    if ($last && $last['revision'] === $hash && $last['file'] === basename($path)) return $last;
    catalogLock();
    $path = activeCatalogPath();
    if (!is_file($path)) return null;
    $hash = hash_file('sha256', $path);
    $last = $db->query('SELECT * FROM snapshot WHERE id=1')->fetch(PDO::FETCH_ASSOC);
    if ($last && $last['revision'] === $hash && $last['file'] === basename($path)) return $last;
    $input = fopen($path, 'rb');
    if (!$input) throw new RuntimeException('Cannot open the published catalog.');
    $db->beginTransaction();
    try {
        $schema = catalogSchema($input);
        $db->exec('CREATE TEMP TABLE incoming AS SELECT * FROM products LIMIT 0');
        $db->exec('CREATE UNIQUE INDEX temp.incoming_code ON incoming(barcode)');
        $insert = $db->prepare('INSERT INTO incoming VALUES(?,?,?,?,?,?)');
        $count = 0;
        while ($schema && ($row = fgetcsv($input, 0, ',', '"', '')) !== false) {
            if ($row === [null]) continue;
            $item = catalogItemFromRow($row, $schema);
            if (!$item || isScientificBarcode($item['barcode']) || ($item['price'] = catalogMoney($item['price'])) === null) {
                throw new RuntimeException('Correct the invalid catalog row before publishing a revision.');
            }
            $insert->execute(array_values($item));
            $count++;
        }
        if ($count < 1) throw new RuntimeException('No products to publish.');
        $delta = $last ? buildCatalogDelta($db, filesize($path)) : '';
        $db->exec('DELETE FROM products');
        $db->exec('INSERT INTO products SELECT * FROM incoming');
        $db->exec('DROP TABLE incoming');
        $record = ['revision'=>$hash, 'file'=>basename($path), 'count'=>$count, 'previous'=>$last['revision'] ?? '',
            'delta'=>$delta, 'published'=>time()];
        $db->prepare('INSERT OR REPLACE INTO snapshot VALUES(1,?,?,?,?,?,?)')->execute(array_values($record));
        $db->commit();
        return $record;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    } finally {
        fclose($input);
    }
}

/** Keep just the immediately preceding change set. A lagging device receives the complete CSV. */
function buildCatalogDelta(PDO $db, int $fullSize): string
{
    $file = PV_DATA . '/changes.csv';
    $out = fopen($file, 'wb');
    if (!$out) return '';
    try {
        fputcsv($out, ['barcode','name','uom','category','price','item_code','operation'], ',', '"', '');
        $rows = $db->query("SELECT i.*, 'upsert' FROM incoming i LEFT JOIN products p USING(barcode)
            WHERE p.barcode IS NULL OR i.name<>p.name OR i.uom<>p.uom OR i.category<>p.category
                OR i.price<>p.price OR i.item_code<>p.item_code
            UNION ALL SELECT p.*, 'deactivate' FROM products p LEFT JOIN incoming i USING(barcode)
            WHERE i.barcode IS NULL");
        $changes = 0;
        while ($row = $rows->fetch(PDO::FETCH_NUM)) {
            if (fputcsv($out, $row, ',', '"', '') === false || ftell($out) >= $fullSize) return '';
            $changes++;
        }
        if (!$changes || !fflush($out)) return '';
    } finally {
        fclose($out);
    }
    return hash_file('sha256', $file);
}

function serveCatalogRevision(): void
{
    header('Cache-Control: no-store');
    header('Content-Type: application/json');
    try {
        if (!portalDb() || !is_file(activeCatalogPath())) {
            http_response_code(404);
            echo '{}';
            return;
        }
        $state = catalogSnapshot();
        if (!$state) throw new RuntimeException('No catalog.');
        if (isset($_GET['catalog_delta'])) {
            $file = PV_DATA . '/changes.csv';
            if ($_GET['catalog_delta'] !== $state['revision'] || !$state['delta']
                || !is_file($file) || hash_file('sha256', $file) !== $state['delta']) {
                http_response_code(404);
                return;
            }
            header('Content-Type: text/csv');
            readfile($file);
            return;
        }
        $data = ['revision'=>$state['revision'], 'file'=>$state['file'], 'count'=>(int)$state['count'],
            'size'=>filesize(activeCatalogPath()), 'published'=>(int)$state['published']];
        if ($state['delta'] && ($_GET['since'] ?? '') === $state['previous']) {
            $data['delta'] = ['from'=>$state['previous'], 'sha256'=>$state['delta']];
        }
        echo json_encode($data);
    } catch (Throwable $error) {
        http_response_code(409);
        echo '{"error":"Catalog unavailable. Check the published data."}';
    }
}

function indexedCatalogPage(string $query, int $page, int $size): ?array
{
    try {
        if (!catalogSnapshot()) return null;
        $db = portalDb();
        $where = trim($query) === '' ? '' :
            " WHERE instr(lower(barcode||' '||name||' '||uom||' '||category||' '||price||' '||item_code),lower(?))>0";
        $bind = $where ? [trim($query)] : [];
        $count = $db->prepare("SELECT COUNT(*) FROM products$where");
        $count->execute($bind);
        $total = (int)$count->fetchColumn();
        $pages = max(1, (int)ceil($total/$size));
        $page = max(1,min($pages,$page));
        $list = $db->prepare("SELECT * FROM products$where ORDER BY rowid LIMIT " . $size . ' OFFSET ' . (($page-1)*$size));
        $list->execute($bind);
        $items = $list->fetchAll(PDO::FETCH_ASSOC);
        $shown = count($items);
        return compact('items','total','shown','page','pages');
    } catch (Throwable $error) {
        // Keep older, unvalidated catalogs accessible for correction in the editor.
        return null;
    }
}
