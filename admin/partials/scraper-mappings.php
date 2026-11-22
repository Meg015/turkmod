<?php

declare(strict_types=1);

$escapeMapping = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$firstSite = reset($sites);
$isBulkMapping = $mappingTab === 'scrape';
$idPrefix = $isBulkMapping ? 'scraperBulkMapping' : 'scraperMapping';
$resultPrefix = $isBulkMapping ? 'bulk-list-' : 'mapping-list-';
?>

<div class="scraper-tab-pane" id="tab-<?= $escapeMapping($mappingTab) ?>">
    <?php if (!$firstSite): ?>
        <div class="scraper-mappings-surface">
            <?= adminRenderEmptyState([
                'icon' => 'bi-globe2',
                'title' => 'Kaynak site bulunamadı',
                'description' => 'Siteler sekmesinden bir kaynak ekleyin.',
            ]) ?>
        </div>
    <?php else: ?>
        <div class="scraper-mappings-layout<?= $isBulkMapping ? ' scraper-mappings-layout-bulk' : '' ?>" data-mappings-workspace="<?= $escapeMapping($mappingTab) ?>">
            <aside class="scraper-mappings-surface scraper-mapping-sources" aria-labelledby="<?= $idPrefix ?>SourcesTitle">
                <h2 id="<?= $idPrefix ?>SourcesTitle">Kaynak siteler</h2>
                <div class="scraper-mapping-source-list">
                    <?php foreach ($sites as $site):
                        $siteId = (int) $site['id'];
                        $siteName = (string) $site['name'];
                        $siteHost = preg_replace('/^www\./i', '', (string) parse_url((string) $site['base_url'], PHP_URL_HOST));
                        $selected = $siteId === (int) $firstSite['id'];
                    ?>
                        <button type="button" class="scraper-mapping-source" data-mapping-site="<?= $siteId ?>"
                            aria-pressed="<?= $selected ? 'true' : 'false' ?>" aria-controls="<?= $idPrefix ?>Site<?= $siteId ?>">
                            <i class="bi bi-globe2 scraper-mapping-source-icon" aria-hidden="true"></i>
                            <span class="scraper-mapping-source-copy">
                                <strong><?= $escapeMapping($siteName) ?></strong>
                                <?php if ($siteHost !== '' && strcasecmp($siteName, $siteHost) !== 0): ?>
                                    <span><?= $escapeMapping($siteHost) ?></span>
                                <?php endif; ?>
                            </span>
                            <span class="scraper-mapping-count"><?= (int) $site['mapping_count'] ?><span class="visually-hidden"> eşleme</span></span>
                        </button>
                    <?php endforeach; ?>
                </div>
                <select class="ui-admin-form-select scraper-mapping-source-select" aria-labelledby="<?= $idPrefix ?>SourcesTitle" data-mapping-site-select>
                    <?php foreach ($sites as $site): ?>
                        <option value="<?= (int) $site['id'] ?>"><?= $escapeMapping($site['name']) ?> (<?= (int) $site['mapping_count'] ?>)</option>
                    <?php endforeach; ?>
                </select>
            </aside>

            <section class="scraper-mappings-surface scraper-mapping-main" aria-labelledby="<?= $idPrefix ?>SiteName">
                <header class="scraper-mapping-heading">
                    <div>
                        <h2 id="<?= $idPrefix ?>SiteName" data-mapping-site-name><?= $escapeMapping($firstSite['name']) ?></h2>
                        <p data-mapping-site-total><?= (int) $firstSite['mapping_count'] ?> eşleme</p>
                    </div>
                    <?php if (!$isBulkMapping): ?>
                    <button type="button" class="ui-admin-btn ui-admin-btn-primary" data-scraper-action="new-mapping"
                        aria-controls="mappingForm" aria-expanded="false">
                        <i class="bi bi-plus-lg" aria-hidden="true"></i> Yeni eşleme
                    </button>
                    <?php endif; ?>
                </header>

                <?php if (!$isBulkMapping): ?>
                <form id="mappingForm" class="scraper-mapping-editor" aria-labelledby="scraperMappingFormTitle" hidden>
                    <?= csrf_field() ?>
                    <input type="hidden" name="mapping_id">
                    <input type="hidden" name="bot_site_id" value="<?= (int) $firstSite['id'] ?>">
                    <h3 id="scraperMappingFormTitle">Yeni eşleme</h3>
                    <div class="scraper-mapping-editor-fields">
                        <label class="scraper-mapping-editor-url">
                            <span class="ui-admin-form-label">Kaynak kategori URL’si</span>
                            <input type="url" name="remote_category_url" class="ui-admin-form-control" required placeholder="https://example.com/category/mods">
                        </label>
                        <label>
                            <span class="ui-admin-form-label">Kaynak kategori adı</span>
                            <input type="text" name="remote_category_name" class="ui-admin-form-control" maxlength="255" placeholder="URL’den alınır">
                        </label>
                        <label>
                            <span class="ui-admin-form-label">Türk Mod kategorisi</span>
                            <select name="local_category_id" class="ui-admin-form-select" required>
                                <?= $categoryOptionsHtml('Hedef kategori seç', includeGroups: true) ?>
                            </select>
                        </label>
                        <label>
                            <span class="ui-admin-form-label">Başlık ön eki</span>
                            <input type="text" name="title_prefix" class="ui-admin-form-control" maxlength="100" placeholder="Örn. ETS2 -">
                        </label>
                        <label>
                            <span class="ui-admin-form-label">Eşleme durumu</span>
                            <select name="status" class="ui-admin-form-select">
                                <option value="active">Aktif</option>
                                <option value="inactive">Pasif</option>
                            </select>
                        </label>
                    </div>
                    <div class="scraper-mapping-editor-actions">
                        <button type="button" class="ui-admin-btn ui-admin-btn-outline" data-scraper-action="reset-mapping-form">Vazgeç</button>
                        <button type="submit" class="ui-admin-btn ui-admin-btn-primary">Kaydet</button>
                    </div>
                </form>
                <?php endif; ?>

                <div class="scraper-mapping-toolbar" data-mapping-toolbar <?= empty($groupsBySite[(int) $firstSite['id']]) ? 'hidden' : '' ?>>
                    <label class="scraper-mapping-search">
                        <i class="bi bi-search" aria-hidden="true"></i>
                        <span class="visually-hidden">Eşlemelerde ara</span>
                        <input type="search" class="ui-admin-form-control" data-mapping-search placeholder="Kategori, URL veya başlık ön eki ara">
                    </label>
                    <span class="scraper-mapping-search-count" data-mapping-search-count role="status" hidden></span>
                </div>

                <?php foreach ($sites as $site):
                    $siteId = (int) $site['id'];
                    $groups = $groupsBySite[$siteId] ?? [];
                ?>
                    <div id="<?= $idPrefix ?>Site<?= $siteId ?>" class="scraper-mapping-site-panel" data-mapping-site-panel="<?= $siteId ?>"
                         data-site-name="<?= $escapeMapping($site['name']) ?>" data-site-total="<?= (int) $site['mapping_count'] ?>"
                         <?= $siteId !== (int) $firstSite['id'] ? 'hidden' : '' ?>>
                        <?php if (!$groups): ?>
                            <?= adminRenderEmptyState([
                                'size' => 'compact',
                                'icon' => 'bi-diagram-2',
                                'title' => 'Bu sitede eşleme yok',
                                'description' => $isBulkMapping
                                    ? 'Toplu çekim için Eşlemeler sekmesinden bu siteye bir kategori ekleyin.'
                                    : 'Başlamak için yeni bir eşleme ekleyin.',
                            ]) ?>
                        <?php endif; ?>
                        <?php foreach ($groups as $group):
                            $groupMeta = $group['meta'];
                        ?>
                            <details class="scraper-mapping-game" data-mapping-game>
                                <summary>
                                    <span class="scraper-game-badge scraper-game-badge-<?= $escapeMapping($groupMeta['game_tone']) ?>">
                                        <i class="bi <?= $escapeMapping($groupMeta['game_icon']) ?>" aria-hidden="true"></i>
                                        <?= $escapeMapping($groupMeta['game_code']) ?>
                                    </span>
                                    <span class="scraper-mapping-game-title"><?= $escapeMapping($groupMeta['category']) ?></span>
                                    <span class="scraper-mapping-count"><?= count($group['mappings']) ?><span class="visually-hidden"> eşleme</span></span>
                                    <i class="bi bi-chevron-down scraper-mapping-game-chevron" aria-hidden="true"></i>
                                </summary>
                                <div class="scraper-mapping-column-labels" aria-hidden="true">
                                    <span>Kaynak kategori</span><span>Türk Mod kategorisi</span><span><?= $isBulkMapping ? 'Sayfa aralığı' : 'İşlemler' ?></span>
                                </div>
                                <?php foreach ($group['mappings'] as $mapping):
                                    $id = (int) $mapping['id'];
                                    $remoteUrl = (string) ($mapping['remote_category_url'] ?? '');
                                    $remotePath = (string) parse_url($remoteUrl, PHP_URL_PATH);
                                    $remoteName = trim((string) ($mapping['remote_category_name'] ?? '')) ?: ($remotePath ?: $remoteUrl);
                                    $localName = trim((string) ($mapping['local_category_name'] ?? ''));
                                    $prefix = trim((string) ($mapping['title_prefix'] ?? ''));
                                    $status = (string) ($mapping['status'] ?? 'active');
                                    $linkable = in_array(strtolower((string) parse_url($remoteUrl, PHP_URL_SCHEME)), ['http', 'https'], true);
                                    $canScan = isset($activeSiteIds[$siteId]) && $status === 'active';
                                ?>
                                    <article class="scraper-mapping-record" data-mapping-record
                                        data-mapping-search-text="<?= $escapeMapping(implode(' ', [$remoteName, $remoteUrl, $localName, $groupMeta['category'], $prefix])) ?>">
                                        <div class="scraper-mapping-record-row">
                                            <div class="scraper-mapping-origin">
                                                <?php if ($linkable): ?>
                                                    <a href="<?= $escapeMapping($remoteUrl) ?>" target="_blank" rel="noopener noreferrer"><?= $escapeMapping($remoteName) ?> <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a>
                                                <?php else: ?>
                                                    <strong><?= $escapeMapping($remoteName) ?></strong>
                                                <?php endif; ?>
                                                <?php if ($remotePath !== '' && $remotePath !== $remoteName): ?>
                                                    <span class="scraper-mapping-path" title="<?= $escapeMapping($remoteUrl) ?>"><?= $escapeMapping($remotePath) ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="scraper-mapping-destination">
                                                <span class="scraper-mapping-mobile-label">Türk Mod kategorisi</span>
                                                <strong><?= $escapeMapping($localName ?: 'Kategori seçilmemiş') ?></strong>
                                                <?php if ($prefix !== ''): ?>
                                                    <span class="scraper-mapping-prefix" title="Başlık ön eki"><i class="bi bi-type" aria-hidden="true"></i> <?= $escapeMapping($prefix) ?></span>
                                                <?php endif; ?>
                                                <?php if ($status === 'inactive'): ?>
                                                    <span class="admin-badge admin-badge-secondary">Pasif</span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="scraper-mapping-record-actions">
                                                <?php if (!$canScan): ?>
                                                    <span class="scraper-mapping-prefix"><?= isset($activeSiteIds[$siteId]) ? 'Eşleme pasif' : 'Kaynak site pasif' ?></span>
                                                <?php elseif ($isBulkMapping): ?>
                                                    <div class="scraper-bulk-mapping-range" role="group" aria-label="Sayfa aralığı">
                                                        <label>
                                                            <span>Başlangıç</span>
                                                            <input type="number" inputmode="numeric" id="bulk-page-start-<?= $id ?>" class="ui-admin-form-control" value="1" min="1" max="999">
                                                        </label>
                                                        <label>
                                                            <span>Bitiş</span>
                                                            <input type="number" inputmode="numeric" id="bulk-page-end-<?= $id ?>" class="ui-admin-form-control" value="1" min="1" max="999">
                                                        </label>
                                                    </div>
                                                <?php endif; ?>
                                                <?php if ($canScan): ?>
                                                <button type="button" class="ui-admin-btn ui-admin-btn-sm <?= $isBulkMapping ? 'ui-admin-btn-primary' : 'ui-admin-btn-outline' ?>"
                                                    data-scraper-action="<?= $isBulkMapping ? 'list-bulk-mapping-topics' : 'list-mapping-topics' ?>"
                                                    data-mapping-id="<?= $id ?>" data-site-id="<?= $siteId ?>" data-category-url="<?= $escapeMapping($remoteUrl) ?>"
                                                    data-local-cat-id="<?= (int) ($mapping['local_category_id'] ?? 0) ?>">
                                                    <i class="bi bi-list-ul" aria-hidden="true"></i> Listele
                                                </button>
                                                <?php endif; ?>
                                                <?php if (!$isBulkMapping): ?>
                                                <button type="button" class="ui-admin-btn ui-admin-btn-sm ui-admin-btn-outline" data-scraper-action="edit-mapping" data-mapping-id="<?= $id ?>">
                                                    <i class="bi bi-pencil" aria-hidden="true"></i> Düzenle
                                                </button>
                                                <button type="button" class="ui-admin-btn ui-admin-btn-sm ui-admin-btn-danger-outline" data-scraper-action="delete-mapping"
                                                    data-mapping-id="<?= $id ?>" aria-label="Eşlemeyi sil" title="Eşlemeyi sil">
                                                    <i class="bi bi-trash" aria-hidden="true"></i>
                                                </button>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div id="<?= $resultPrefix ?>row-<?= $id ?>" class="scraper-mapping-results" hidden>
                                            <div class="scraper-subrow-head">
                                                <h3 class="scraper-subrow-title"><?= $isBulkMapping ? 'Toplu çekilecek konular' : 'Bulunan konular' ?></h3>
                                                <button type="button" class="ui-admin-btn ui-admin-btn-sm ui-admin-btn-outline" data-scraper-action="hide-target" data-target-id="<?= $resultPrefix ?>row-<?= $id ?>">
                                                    <i class="bi bi-x-lg" aria-hidden="true"></i> Kapat
                                                </button>
                                            </div>
                                            <div id="<?= $resultPrefix ?>loading-<?= $id ?>" class="scraper-loading" role="status" hidden>Konular aranıyor…</div>
                                            <div id="<?= $resultPrefix ?>content-<?= $id ?>" class="mapping-list-panel"></div>
                                        </div>
                                    </article>
                                <?php endforeach; ?>
                            </details>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
                <p class="scraper-mapping-no-results" data-mapping-no-results role="status" hidden>Eşleşen kategori bulunamadı.</p>
            </section>
        </div>
    <?php endif; ?>
</div>
