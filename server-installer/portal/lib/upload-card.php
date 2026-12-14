<?php
declare(strict_types=1);

function renderUploadCard(string $slotKey, array $slot, ?int $catalogCount = null): void
{
    $files = currentFiles($slot);
    if (!$files) {
        $statusText = 'No file uploaded';
    } elseif (count($files) > 1) {
        $statusText = count($files) . ' files uploaded';
    } else {
        $statusText = $files[0]['name'] . ' – ' . humanBytes($files[0]['size']);
    }
    if ($slotKey === 'marquee') {
        $marqueeMessage = marqueeText();
        if ($files) {
            $statusText = $marqueeMessage === '' ? 'Empty: scrolling bar hidden' : $marqueeMessage;
        } else {
            $statusText = 'No message set';
        }
    }
    ?>
    <details class="card"<?= $files ? ' data-has-file="1"' : '' ?>>
        <summary class="card-head">
            <span class="card-head-main">
                <span class="slot-icon"><?= slotIcon($slotKey) ?></span>
                <span class="card-head-text">
                    <h2><?= $slotKey === 'catalog' ? 'Import products' : h($slot['label']) ?></h2>
                    <span class="card-status" title="<?= h($statusText) ?>"><?= h($statusText) ?></span>
                </span>
            </span>
            <span class="card-head-right">
                <span class="chevron"><?= icon('chevron') ?></span>
            </span>
        </summary>
        <div class="card-body">
            <div class="card-meta">
                <span class="tag neutral"><?= h($slot['hint']) ?></span>
                <span class="subtle">Max <?= h(humanBytes(uploadLimit($slot))) ?></span>
            </div>
            <!-- In the Display media dialog these sit side by side: what is there now
                 and the reference notes on one side, the upload forms on the other. -->
            <div class="card-columns">
            <div class="card-side">
            <?php if (!$files): ?>
                <div class="file-empty">Nothing uploaded yet</div>
            <?php elseif ($slotKey !== 'display_media'): /* scheduled media are listed in the manager below */ ?>
                <div class="file-list">
                    <?php foreach ($files as $file): ?>
                        <div class="file-row">
                            <span class="file-name"><?= h($file['name']) ?></span>
                            <span class="file-meta"><?= h(humanBytes($file['size'])) ?> – <?= h(date('M j, Y H:i', $file['time'])) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($slot['format'])): ?>
                <div class="format-box">
                    <strong><?= $slotKey === 'catalog' ? 'Example with column names' : 'Scheduled media format' ?></strong>
                    <code><?= h($slot['format']) ?></code>
                    <?php if ($slotKey === 'catalog'): ?>
                        <code>4800014141081,Bottled Water 1L,BTL,Beverages,28.00,ITEM-004</code>
                        <strong>Pipe without a header</strong>
                        <code>400019020192|12|492|productname|19201|PCS</code>
                        <span class="subtle">Choose the columns below and check a known price.</span>
                    <?php elseif (!empty($slot['example'])): ?>
                        <code class="wrap"><?= h($slot['example']) ?></code>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if ($files && $slotKey === 'marquee' && $marqueeMessage !== ''): ?>
                <form method="post" data-confirm="Clear the scrolling message? Scanners will hide the scrolling bar after their next sync.">
                    <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
                    <input type="hidden" name="action" value="remove">
                    <input type="hidden" name="slot" value="<?= h($slotKey) ?>">
                    <div class="actions"><button class="danger btn-sm" type="submit">Clear message</button></div>
                </form>
            <?php elseif ($files && $slotKey !== 'marquee' && $slotKey !== 'display_media'): ?>
                <form method="post" data-confirm="Remove the current <?= h(strtolower($slot['label'])) ?>?">
                    <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
                    <input type="hidden" name="action" value="remove">
                    <input type="hidden" name="slot" value="<?= h($slotKey) ?>">
                    <div class="actions"><button class="danger btn-sm" type="submit">Remove current file</button></div>
                </form>
            <?php endif; ?>
            </div><!-- /card-side -->
            <div class="card-main">

            <?php if ($slotKey === 'display_media'): ?>
                <div class="upload-pair">
                <?php foreach ([
                    ['kind' => 'image', 'label' => 'Scheduled images', 'accept' => '.jpg,.jpeg,.png,image/jpeg,image/png', 'button' => 'Upload images'],
                    ['kind' => 'video', 'label' => 'Scheduled videos', 'accept' => '.mp4,video/mp4', 'button' => 'Upload videos'],
                ] as $group): ?>
                    <form method="post" enctype="multipart/form-data" data-upload>
                        <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
                        <input type="hidden" name="action" value="upload">
                        <input type="hidden" name="slot" value="<?= h($slotKey) ?>">
                        <input type="hidden" name="media_kind" value="<?= h($group['kind']) ?>">
                        <label for="up-<?= h($slotKey . '-' . $group['kind']) ?>"><?= h($group['label']) ?></label>
                        <input id="up-<?= h($slotKey . '-' . $group['kind']) ?>" name="upload[]" type="file"
                               accept="<?= h($group['accept']) ?>" multiple required>
                        <p class="subtle" data-file-status></p>
                        <div class="actions"><button class="primary" type="submit"><?= h($group['button']) ?></button></div>
                    </form>
                <?php endforeach; ?>
                </div>
            <?php else: ?>
                <?php if ($slotKey === 'marquee'): ?>
                    <form method="post">
                        <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
                        <input type="hidden" name="action" value="save_marquee">
                        <label for="marquee-text">Message</label>
                        <textarea id="marquee-text" name="marquee_text" rows="3" maxlength="2000"
                                  placeholder="Type the message that scrolls along the bottom of the scanner"><?= h($marqueeMessage) ?></textarea>
                        <p class="subtle">Leave it empty and save to hide the scrolling bar on the scanners.</p>
                        <div class="actions"><button class="primary" type="submit">Save message</button></div>
                    </form>
                    <p class="or-divider"><span>or upload a text file</span></p>
                <?php endif; ?>
                <form method="post" enctype="multipart/form-data" data-upload<?php if ($slotKey === 'catalog'): ?>
                      data-catalog-upload<?= $catalogCount !== null ? ' data-catalog-count="' . $catalogCount . '"' : '' ?><?php endif; ?>>
                    <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
                    <input type="hidden" name="action" value="upload">
                    <input type="hidden" name="slot" value="<?= h($slotKey) ?>">
                    <?php if ($slotKey === 'catalog'): ?>
                        <div class="choice-list" role="radiogroup" aria-label="What the upload does">
                            <label class="choice">
                                <input type="radio" name="catalog_mode" value="replace" checked>
                                <span><strong>Replace the whole catalog</strong>
                                    <small>The file becomes the full product list. Items that are not in the file are removed from the server.</small></span>
                            </label>
                            <label class="choice">
                                <input type="radio" name="catalog_mode" value="merge">
                                <span><strong>Add and update only</strong>
                                    <small>Items in the file are added, or updated when the barcode already exists. Everything else in the catalog stays.</small></span>
                            </label>
                        </div>
                    <?php endif; ?>
                    <label for="up-<?= h($slotKey) ?>"><?= $slotKey === 'catalog' ? 'Catalog file' : ($slotKey === 'marquee' ? 'Text file (.txt)' : 'Replace file') ?></label>
                    <input id="up-<?= h($slotKey) ?>" name="<?= !empty($slot['multiple']) ? 'upload[]' : 'upload' ?>"
                           type="file" accept="<?= h($slot['accept']) ?>" <?= !empty($slot['multiple']) ? 'multiple' : '' ?> required>
                    <p class="subtle" data-file-status></p>
                    <?php if ($slotKey === 'catalog'): ?>
                        <div class="import-layout">
                            <label for="catalog-format">File layout</label>
                            <select id="catalog-format" name="catalog_format">
                                <option value="headers">Column names in the first row</option>
                                <option value="pipe_list">Pipe ( | ) without a header</option>
                                <option value="csv_list">Comma without a header</option>
                            </select>
                            <div data-positions>
                                <p class="subtle">Count from 1, including empty fields. Leave optional columns blank.</p>
                                <div class="import-grid">
                                <?php foreach (catalogFieldLabels() as $key => $label): ?>
                                    <label><?= h($label) ?><?= in_array($key, ['barcode','name','price']) ? '' : ' (optional)' ?>
                                        <input type="number" name="positions[<?= h($key) ?>]" min="1" max="9999" inputmode="numeric"
                                               value="<?= ['barcode'=>1, 'name'=>4][$key] ?? '' ?>">
                                    </label>
                                <?php endforeach; ?>
                                </div>
                            </div>
                            <label for="catalog-places">Price conversion</label>
                            <select id="catalog-places" name="price_places" required>
                                <option value="" disabled>Choose how to read prices</option>
                                <option value="0" selected>As written in pesos</option>
                                <option value="2">Divide by 100 (19201 becomes 192.01)</option>
                                <option value="1">Divide by 10 (19201 becomes 1920.10)</option>
                                <option value="3">Divide by 1,000 (19201 becomes 19.20)</option>
                                <option value="4">Divide by 10,000 (19201 becomes 1.92)</option>
                            </select>
                            <p class="subtle">Use a divisor for digits only. Check a known selling price before uploading.</p>
                            <div data-import-preview role="status" aria-live="polite"></div>
                        </div>
                    <?php endif; ?>
                    <div class="actions"><button class="primary" type="submit">Upload</button></div>
                </form>
            <?php endif; ?>
            </div><!-- /card-main -->
            </div><!-- /card-columns -->

            <?php if ($files): ?>
                <?php if ($slotKey === 'display_media'): ?>
                    <div class="manage-block">
                        <h3>Manage uploaded media</h3>
                        <div class="manage-list">
                        <?php $watched = watchedMediaNames(); ?>
                        <?php foreach ($files as $file): ?>
                            <?php $fid = md5($file['name']); ?>
                            <?php if (isset($watched[$file['name']])): ?>
                                <div class="manage-item">
                                    <label><?= h($file['name']) ?>
                                        <a class="file-view" href="<?= h(rawurlencode($file['name'])) ?>" target="_blank" rel="noopener">View</a></label>
                                    <p class="subtle"><span class="tag neutral">Folder</span> From <code class="wrap"><?= h($watched[$file['name']]) ?></code>.
                                        Rename or delete it in the folder; the portal follows within a minute.</p>
                                </div>
                                <?php continue; ?>
                            <?php endif; ?>
                            <div class="manage-item">
                                <form method="post">
                                    <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
                                    <input type="hidden" name="action" value="rename">
                                    <input type="hidden" name="slot" value="<?= h($slotKey) ?>">
                                    <input type="hidden" name="file" value="<?= h($file['name']) ?>">
                                    <label for="rename-<?= h($fid) ?>"><?= h($file['name']) ?>
                                        <a class="file-view" href="<?= h(rawurlencode($file['name'])) ?>" target="_blank" rel="noopener">View</a></label>
                                    <div class="field-row">
                                        <input id="rename-<?= h($fid) ?>" name="new_name" type="text"
                                               value="<?= h($file['name']) ?>" spellcheck="false" required>
                                        <button class="secondary btn-sm" type="submit">Rename</button>
                                    </div>
                                </form>
                                <form method="post" data-confirm="Remove <?= h($file['name']) ?>?">
                                    <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
                                    <input type="hidden" name="action" value="remove">
                                    <input type="hidden" name="slot" value="<?= h($slotKey) ?>">
                                    <input type="hidden" name="file" value="<?= h($file['name']) ?>">
                                    <div class="actions" style="margin-top:8px"><button class="danger btn-sm" type="submit">Remove file</button></div>
                                </form>
                            </div>
                        <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </details>
    <?php
}
