/* Scraper Bot Admin JS */
function readScraperConfig() {
    const node = document.getElementById('adminScraperConfig');
    if (!node) {
        return {};
    }
    try {
        return JSON.parse(node.textContent || '{}') || {};
    } catch (error) {
        return {};
    }
}

function resolveScraperBaseUri(config) {
    return (
        (typeof baseUri !== 'undefined' && baseUri)
            || config.baseUri
            || document.querySelector('meta[name="app-base-uri"]')?.getAttribute('content')
            || ''
    ).replace(/\/$/, '');
}

const scraperConfig = readScraperConfig();
const scraperBaseUri = resolveScraperBaseUri(scraperConfig);
const API = scraperBaseUri + '/api/scraper.php';

function normalizeApiError(error) {
    const message = error && error.message ? error.message : 'İşlem tamamlanamadı.';
    return {
        success: false,
        ok: false,
        error: message,
        message,
        data: error && error.data ? error.data : null,
    };
}

function apiPost(action, data = {}, requestOptions = {}) {
    const csrfToken = document.querySelector('input[name="_token"]')?.value || '';
    const fd = new FormData();
    fd.append('action', action);
    fd.append('_token', csrfToken);
    Object.entries(data).forEach(([k, v]) => fd.append(k, typeof v === 'object' ? JSON.stringify(v) : v));
    return window.adminFetchJson(API, {
        ...requestOptions,
        method: 'POST',
        body: fd,
        notifyError: false,
    }).catch(error => ({
        ...normalizeApiError(error),
        aborted: error?.name === 'AbortError' || !!requestOptions?.signal?.aborted,
    }));
}
function apiGet(action, params = {}) {
    const qs = new URLSearchParams({ action, ...params });
    return window.adminFetchJson(API + '?' + qs, {
        notifyError: false,
    }).catch(normalizeApiError);
}

function runScraperAsync(button, loadingHtml, task) {
    if (window.adminAsync) {
        return window.adminAsync.run({ button, loadingHtml }, task);
    }
    return Promise.resolve().then(task);
}

function escapeHtml(value = '') {
    return String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function scraperToast(message, type = 'info', duration) {
    if (window.adminToast && typeof window.adminToast[type] === 'function') {
        window.adminToast[type](message, duration);
        return;
    }
    window.showToast(message, type, duration);
}

function scraperShow(el, visibleClass = 'is-visible') {
    if (!el) return;
    if (window.adminVisibility && typeof window.adminVisibility.show === 'function') {
        window.adminVisibility.show(el, {
            visibleClass,
            removeOnShow: 'scraper-hidden',
            aria: false,
        });
        return;
    }

    el.hidden = false;
    el.classList.remove('scraper-hidden');
    if (visibleClass) el.classList.add(visibleClass);
}

function scraperHide(el, visibleClass = 'is-visible') {
    if (!el) return;
    const removableClasses = ['is-visible', 'scraper-visible-inline', 'scraper-visible-block', 'scraper-visible-flex', 'scraper-visible-row', visibleClass]
        .filter(Boolean);
    if (window.adminVisibility && typeof window.adminVisibility.hide === 'function') {
        window.adminVisibility.hide(el, {
            removeOnHide: removableClasses,
            aria: false,
        });
        return;
    }

    removableClasses.forEach(className => el.classList.remove(className));
    el.hidden = true;
}

function escapeJsSingle(value = '') {
    return String(value)
        .replace(/\\/g, '\\\\')
        .replace(/'/g, "\\'")
        .replace(/\r?\n/g, ' ');
}

function normalizeDiscoveredTopic(item, index) {
    if (typeof item === 'string') {
        return {
            url: item,
            title: 'Link ' + (index + 1),
            image: '',
            alreadyImported: false,
            already_imported: false,
            importedStatus: '',
            imported_status: '',
            importedTopicId: 0,
            imported_topic_id: 0,
        };
    }

    const alreadyImp = !!(item?.already_imported || item?.alreadyImported);
    const impStatus = item?.imported_status || item?.importedStatus || '';
    const impTopicId = parseInt(item?.imported_topic_id || item?.importedTopicId || '0', 10) || 0;

    return {
        url: item?.url || '',
        title: item?.title || ('Link ' + (index + 1)),
        image: item?.image || '',
        alreadyImported: alreadyImp,
        already_imported: alreadyImp,
        importedStatus: impStatus,
        imported_status: impStatus,
        importedTopicId: impTopicId,
        imported_topic_id: impTopicId,
    };
}

function renderImportedWarning(topic) {
    if (!topic.alreadyImported) return '';
    const rawStatus = (topic.importedStatus || '').toLowerCase();
    const statusText = rawStatus === 'published'
        ? ' (Yayında)'
        : (rawStatus === 'draft' ? ' (Taslak)' : (topic.importedStatus ? ` (${escapeHtml(topic.importedStatus)})` : ''));
    return `<div class="bulk-imported-info" data-imported="1"><i class="bi bi-exclamation-triangle-fill"></i> Daha önce çekildi${statusText}</div>`;
}

function getScraperImageUrl(src = '') {
    if (!src) return '';
    if (src.startsWith('data:')) return src;
    const normalizedSrc = src.startsWith('//') ? `${window.location.protocol}${src}` : src;
    if (normalizedSrc.startsWith('http://') || normalizedSrc.startsWith('https://')) {
        try {
            const url = new URL(normalizedSrc, window.location.href);
            if (url.origin === window.location.origin) return url.href;
            return `${scraperBaseUri}/api/scraper-image.php?url=${encodeURIComponent(url.href)}`;
        } catch (error) {
            return '';
        }
    }
    return `${scraperBaseUri}/${src.replace(/^\/+/, '')}`;
}

function scraperIsSafeHtmlUrl(value = '', attributeName = '') {
    const raw = String(value || '').trim();
    if (!raw) return true;
    if (raw.startsWith('#') || raw.startsWith('/') || raw.startsWith('./') || raw.startsWith('../')) return true;
    if (/^(mailto|tel):/i.test(raw)) return true;
    if (/^data:image\/(?:png|jpe?g|gif|webp|avif);base64,/i.test(raw)) {
        return attributeName === 'src';
    }

    try {
        const url = new URL(raw, window.location.href);
        return url.protocol === 'http:' || url.protocol === 'https:';
    } catch (error) {
        return false;
    }
}

function hydrateScraperDeferredThumbs(root = document) {
    root.querySelectorAll('img[data-scraper-thumb][data-scraper-thumb-src]').forEach((img) => {
        if (img.dataset.scraperThumbHydrated === '1') return;

        const deferredSrc = (img.getAttribute('data-scraper-thumb-src') || '').trim();
        if (!deferredSrc) return;

        img.dataset.scraperThumbHydrated = '1';
        img.src = deferredSrc;
        img.removeAttribute('data-scraper-thumb-src');
    });
}

function scraperSanitizeHtml(value = '') {
    if (typeof document === 'undefined') {
        return escapeHtml(value);
    }

    const template = document.createElement('template');
    template.innerHTML = String(value || '');
    template.content.querySelectorAll('script, iframe, object, embed, link, meta, style, base, form').forEach(el => el.remove());

    template.content.querySelectorAll('*').forEach(el => {
        Array.from(el.attributes).forEach(attr => {
            const name = attr.name.toLowerCase();
            const attrValue = attr.value || '';

            if (name.startsWith('on') || name === 'style' || name === 'srcdoc' || name === 'srcset') {
                el.removeAttribute(attr.name);
                return;
            }

            if (['href', 'src', 'xlink:href', 'formaction'].includes(name) && !scraperIsSafeHtmlUrl(attrValue, name)) {
                el.removeAttribute(attr.name);
                return;
            }

            if (name === 'target') {
                const target = attrValue.toLowerCase();
                if (!['_blank', '_self', '_parent', '_top'].includes(target)) {
                    el.removeAttribute(attr.name);
                } else if (target === '_blank') {
                    el.setAttribute('rel', 'noopener noreferrer');
                }
            }
        });
    });

    return template.innerHTML;
}

function scraperSetTrustedHtml(target, html = '') {
    if (!target) return;
    target.innerHTML = scraperSanitizeHtml(html);
}

function scraperCreateImagePlaceholder(options = {}) {
    const placeholder = document.createElement('div');
    placeholder.className = 'crm-cover-placeholder';

    const icon = document.createElement('i');
    icon.className = `bi ${options.placeholderIcon || 'bi-image'}`;
    placeholder.appendChild(icon);

    const label = document.createElement('span');
    label.textContent = options.placeholderText || 'Görsel yok';
    placeholder.appendChild(label);

    return placeholder;
}

function scraperSetImagePreview(target, src = '', options = {}) {
    if (!target) return;
    target.textContent = '';

    const imageUrl = getScraperImageUrl(src);
    if (imageUrl) {
        const img = document.createElement('img');
        img.src = imageUrl;
        img.referrerPolicy = 'no-referrer';
        img.loading = 'eager';
        img.decoding = 'async';
        img.className = 'scraper-cover-image';
        img.addEventListener('error', () => {
            target.textContent = '';
            target.appendChild(scraperCreateImagePlaceholder({
                placeholderIcon: 'bi-image',
                placeholderText: 'Görsel yüklenemedi',
            }));
        }, { once: true });
        target.appendChild(img);

        if (options.badge) {
            const badge = document.createElement('span');
            badge.className = 'crm-cover-badge';
            badge.textContent = options.badge;
            target.appendChild(badge);
        }

        return;
    }

    const placeholder = document.createElement('div');
    placeholder.className = 'crm-cover-placeholder';

    const icon = document.createElement('i');
    icon.className = `bi ${options.placeholderIcon || 'bi-image'}`;
    placeholder.appendChild(icon);

    const label = document.createElement('span');
    label.textContent = options.placeholderText || 'Görsel yok';
    placeholder.appendChild(label);

    target.appendChild(placeholder);
}

function scraperSetGalleryPreview(target, images = []) {
    if (!target) return;
    target.textContent = '';

    const validImages = images.map(src => getScraperImageUrl(src)).filter(Boolean);
    if (validImages.length === 0) {
        const empty = window.adminEmptyState.create({ size: 'inline', icon: 'bi-images', title: 'Ek görsel yok', description: '' });
        target.appendChild(empty);
        return;
    }

    validImages.forEach(src => {
        const thumb = document.createElement('div');
        thumb.className = 'crm-gallery-thumb scraper-gallery-thumb-lg';

        const img = document.createElement('img');
        img.src = src;
        img.referrerPolicy = 'no-referrer';
        img.loading = 'lazy';
        img.decoding = 'async';
        img.className = 'scraper-gallery-image';
        img.addEventListener('error', () => {
            thumb.remove();
            if (!target.querySelector('.scraper-gallery-thumb-lg')) {
                const empty = window.adminEmptyState.create({ size: 'inline', icon: 'bi-image', tone: 'warning', title: 'Ek görsel yüklenemedi', description: '' });
                target.appendChild(empty);
            }
        }, { once: true });

        thumb.appendChild(img);
        target.appendChild(thumb);
    });
}

function getDisplayUrl(url = '') {
    return String(url).replace(/^https?:\/\//, '').replace(/\/$/, '');
}

function ensurePreviewSiteDefaults(data = {}) {
    if (!data.site_defaults || typeof data.site_defaults !== 'object') {
        data.site_defaults = {};
    }
    return data.site_defaults;
}

function renderDetectionBadge(enabled, label) {
    return enabled
        ? `<span class="bulk-imported-info scraper-detected-badge"><i class="bi bi-magic"></i> ${escapeHtml(label)} otomatik tespit edildi</span>`
        : '';
}

function renderTranslationErrors(errors = []) {
    if (!Array.isArray(errors) || errors.length === 0) return '';
    return `
        <div class="ui-admin-alert ui-admin-alert-error scraper-alert-spaced">
            <strong>DeepL çeviri uyarısı</strong>
            <div>${errors.map(error => escapeHtml(error)).join('<br>')}</div>
        </div>
    `;
}

function getPreviewPublishCategoryId() {
    return parseInt(document.getElementById('prevCategoryEdit').value, 10) || 0;
}

function getPreviewDefaultStatus(data) {
    const status = data.site_defaults?.status || data.publish_status || '';
    if (status === 'draft' || status === 'published') return status;
    if (typeof botDefaultStatus !== 'undefined' && (botDefaultStatus === 'draft' || botDefaultStatus === 'published')) {
        return botDefaultStatus;
    }
    return 'draft';
}

function renderMappingTopicCard(item, index, siteId, localCatId, mappingId = 0) {
    const topic = normalizeDiscoveredTopic(item, index);
    const safeUrl = escapeHtml(topic.url);
    const safeTitle = escapeHtml(topic.title);
    const safeImage = escapeHtml(getScraperImageUrl(topic.image));
    const displayUrl = escapeHtml(getDisplayUrl(topic.url));
    const jsUrl = escapeJsSingle(topic.url);
    const importedClass = topic.alreadyImported ? ' is-imported' : '';
    const importedInfo = renderImportedWarning(topic);
    const badge = item && typeof item === 'object' && item.page
        ? `Sayfa ${parseInt(item.page, 10) || item.page}`
        : `#${index + 1}`;
    // Harici resimler için proxy veya placeholder kullan
    const imageLoading = index < 6 ? 'eager' : 'lazy';
    const imagePriority = index < 4 ? ' fetchpriority="high"' : '';
    const thumbHtml = safeImage
        ? `<img src="${safeImage}" alt="${safeTitle}" width="300" height="150" loading="${imageLoading}" decoding="async"${imagePriority} referrerpolicy="no-referrer" data-remove-on-error>`
        : '<div class="mapping-topic-thumb-placeholder"><i class="bi bi-image"></i></div>';

    return `
        <article class="mapping-topic-card${importedClass}">
            <a class="mapping-topic-thumb" href="${safeUrl}" target="_blank" rel="noopener">
                ${thumbHtml}
                <span>${escapeHtml(badge)}</span>
            </a>
            <div class="mapping-topic-body">
                ${importedInfo}
                <h6 title="${safeTitle}">${safeTitle}</h6>
                <a class="mapping-topic-url" href="${safeUrl}" target="_blank" rel="noopener">${displayUrl}</a>
                <button type="button" class="ui-admin-btn ui-admin-btn-sm ui-admin-btn-primary mapping-topic-action" data-scraper-action="preview-topic" data-url="${safeUrl}" data-site-id="${siteId}" data-local-cat-id="${localCatId}" data-mapping-id="${parseInt(mappingId, 10) || 0}">
                    <i class="bi bi-cloud-download"></i> Önizle & Çek
                </button>
            </div>
        </article>
    `;
}

function renderBulkTopicCard(item, index, siteId, localCatId, mappingId) {
    const topic = normalizeDiscoveredTopic(item, index);
    const safeUrl = escapeHtml(topic.url);
    const safeTitle = escapeHtml(topic.title);
    const safeImage = escapeHtml(getScraperImageUrl(topic.image));
    const displayUrl = escapeHtml(getDisplayUrl(topic.url));
    const jsUrl = escapeJsSingle(topic.url);
    const safeMappingId = parseInt(mappingId, 10) || 0;
    const importedClass = topic.alreadyImported ? ' is-imported' : '';
    const importedInfo = renderImportedWarning(topic);
    const badge = item && typeof item === 'object' && item.page
        ? `Sayfa ${parseInt(item.page, 10) || item.page}`
        : `#${index + 1}`;
    const imageLoading = index < 6 ? 'eager' : 'lazy';
    const imagePriority = index < 4 ? ' fetchpriority="high"' : '';
    const thumbHtml = safeImage
        ? `<img src="${safeImage}" alt="${safeTitle}" width="300" height="150" loading="${imageLoading}" decoding="async"${imagePriority} referrerpolicy="no-referrer" data-remove-on-error>`
        : '<div class="mapping-topic-thumb-placeholder"><i class="bi bi-image"></i></div>';
    const isChecked = typeof botBulkDefaultSelected === 'undefined' || botBulkDefaultSelected === '1';
    const checked = isChecked ? 'checked' : '';

    return `
        <article class="mapping-topic-card${importedClass}">
            <a class="mapping-topic-thumb" href="${safeUrl}" target="_blank" rel="noopener">
                ${thumbHtml}
                <span>${escapeHtml(badge)}</span>
            </a>
            <div class="mapping-topic-body">
                ${importedInfo}
                <label class="bulk-topic-select">
                    <input type="checkbox" data-bulk-topic-checkbox="${safeMappingId}" data-imported="${topic.alreadyImported ? '1' : '0'}" value="${safeUrl}" ${checked}>
                    <span>Seçili</span>
                </label>
                <h6 title="${safeTitle}">${safeTitle}</h6>
                <a class="mapping-topic-url" href="${safeUrl}" target="_blank" rel="noopener">${displayUrl}</a>
                <button type="button" class="ui-admin-btn ui-admin-btn-sm ui-admin-btn-primary mapping-topic-action" data-scraper-action="preview-topic" data-url="${safeUrl}" data-site-id="${siteId}" data-local-cat-id="${localCatId}" data-mapping-id="${safeMappingId}">
                    <i class="bi bi-cloud-download"></i> Önizle & Çek
                </button>
            </div>
        </article>
    `;
}

function renderMappingPagination(state, mappingId) {
    const page = state?.page || 1;
    const safeMappingId = parseInt(mappingId, 10) || 0;
    const currentUrl = escapeHtml(getDisplayUrl(state?.currentUrl || ''));
    const prevDisabled = state?.prevUrl ? '' : 'disabled';
    const nextDisabled = state?.nextUrl ? '' : 'disabled';

    return `
        <div class="mapping-pagination-bar" data-mapping-pagination="${safeMappingId}">
            <div class="mapping-pagination-info">
                <strong>${page}. sayfa</strong>
                <span title="${escapeHtml(state?.currentUrl || '')}">${currentUrl}</span>
            </div>
            <div class="mapping-pagination-actions">
                <button type="button" class="ui-admin-btn ui-admin-btn-sm ui-admin-btn-outline" data-mapping-page-button data-direction="prev" data-mapping-id="${safeMappingId}" ${prevDisabled}>
                    <i class="bi bi-chevron-left"></i> Önceki
                </button>
                <button type="button" class="ui-admin-btn ui-admin-btn-sm ui-admin-btn-primary" data-mapping-page-button data-direction="next" data-mapping-id="${safeMappingId}" ${nextDisabled}>
                    Sonraki <i class="bi bi-chevron-right"></i>
                </button>
            </div>
        </div>
    `;
}

function renderBulkProgress(progress = {}) {
    const total = Math.max(parseInt(progress.total, 10) || 0, 0);
    const current = Math.max(parseInt(progress.current, 10) || 0, 0);
    const percent = total > 0 ? Math.min(100, Math.round((current / total) * 100)) : 0;
    const message = escapeHtml(progress.message || 'Hazır');
    const detail = escapeHtml(progress.detail || '');
    const unitLabel = escapeHtml(progress.unitLabel || '');
    const showOutcomeCounts = progress.showOutcomeCounts !== false;
    const success = Math.max(parseInt(progress.success, 10) || 0, 0);
    const failed = Math.max(parseInt(progress.failed, 10) || 0, 0);

    return `
        <div class="bulk-progress">
            <div class="bulk-progress-head">
                <strong>${message}</strong>
                <span>${percent}%</span>
            </div>
            <div class="bulk-progress-track">
                <progress class="bulk-progress-meter" max="100" value="${percent}" aria-label="Toplu çekim ilerlemesi"></progress>
            </div>
            <div class="bulk-progress-meta">
                <span>${current} / ${total}${unitLabel ? ` ${unitLabel}` : ''}</span>
                ${showOutcomeCounts ? `<span>${success} başarılı</span><span>${failed} hatalı</span>` : ''}
            </div>
            ${detail ? `<div class="bulk-progress-meta"><span>${detail}</span></div>` : ''}
        </div>
    `;
}

function applyScraperPresentation(root = document) {
    if (!root || !root.querySelectorAll) return;
}

/* ── Tab switching ── */
let siteForm = null;

function initScraperTabsAndSiteForm() {
const restorableTabs = ['mappings', 'scrape'];
document.querySelectorAll('.scraper-tab-link').forEach(link => {
    link.addEventListener('click', e => {
        e.preventDefault();
        const id = link.dataset.tab;
        document.querySelectorAll('.scraper-tab-link').forEach(l => l.classList.toggle('active', l.dataset.tab === id));
        document.querySelectorAll('.scraper-tab-pane').forEach(p => p.classList.toggle('active', p.id === 'tab-' + id));
        if (restorableTabs.includes(id)) {
            history.replaceState(history.state, '', '#' + id);
        } else if (restorableTabs.includes(location.hash.slice(1))) {
            history.replaceState(history.state, '', location.pathname + location.search);
        }
        if (id === 'imports') {
            const importsPane = document.getElementById('tab-imports');
            if (importsPane) {
                hydrateScraperDeferredThumbs(importsPane);
            }
        }
    });
});

const initialTab = location.hash.slice(1);
if (restorableTabs.includes(initialTab)) {
    document.querySelector('.scraper-tab-link[data-tab="' + initialTab + '"]')?.click();
}

const initialImportsPane = document.getElementById('tab-imports');
if (initialImportsPane && initialImportsPane.classList.contains('active')) {
    hydrateScraperDeferredThumbs(initialImportsPane);
}

document.querySelectorAll('.settings-subtab-link').forEach(link => {
    link.addEventListener('click', () => {
        const id = link.dataset.settingsTab;
        document.querySelectorAll('.settings-subtab-link').forEach(l => l.classList.toggle('active', l.dataset.settingsTab === id));
        document.querySelectorAll('.settings-subtab-pane').forEach(p => p.classList.toggle('active', p.id === 'settings-tab-' + id));
    });
});

document.querySelectorAll('.site-subtab-link').forEach(link => {
    link.addEventListener('click', () => {
        const id = link.dataset.siteTab;
        document.querySelectorAll('.site-subtab-link').forEach(l => l.classList.toggle('active', l.dataset.siteTab === id));
        document.querySelectorAll('.site-subtab-pane').forEach(p => p.classList.toggle('active', p.id === 'site-tab-' + id));
    });
});

/* ── Site Form ── */
siteForm = document.getElementById('siteForm');
if (siteForm) siteForm.addEventListener('submit', e => {
    e.preventDefault();
    const fd = new FormData(siteForm);
    const data = {};
    fd.forEach((v, k) => {
        if (k === '_token') return;
        if (k.endsWith('[]')) {
            const cleanKey = k.slice(0, -2);
            if (!Array.isArray(data[cleanKey])) data[cleanKey] = [];
            data[cleanKey].push(v);
        } else {
            data[k] = v;
        }
    });
    const submitButton = siteForm.querySelector('button[type="submit"]');
    runScraperAsync(submitButton, '<i class="bi bi-hourglass-split"></i> Kaydediliyor...', () => apiPost('save_site', data)).then(r => {
        if (r.success) { scraperToast(r.message, 'success'); setTimeout(() => location.reload(), 800); }
        else scraperToast(r.error || 'Hata', 'error');
    }).catch(() => scraperToast('Bağlantı hatası', 'error'));
});
}

function addReplaceRuleRow(rule = {}) {
    const container = document.getElementById('replaceRulesContainer');
    if (!container) return;
    const row = document.createElement('div');
    row.className = 'replace-rule-row';
    row.innerHTML = `
        <div>
            <label class="ui-admin-form-label">Bul</label>
            <input type="text" name="site_replace_find[]" class="ui-admin-form-control" value="${escapeHtml(rule.find || '')}" placeholder="Eski kelime">
        </div>
        <div>
            <label class="ui-admin-form-label">Değiştir</label>
            <input type="text" name="site_replace_replace[]" class="ui-admin-form-control" value="${escapeHtml(rule.replace || '')}" placeholder="Yeni kelime">
        </div>
        <div>
            <label class="ui-admin-form-label">Alan</label>
            <select name="site_replace_scope[]" class="ui-admin-form-select">
                <option value="all" ${(rule.scope || 'all') === 'all' ? 'selected' : ''}>Tümü</option>
                <option value="title" ${rule.scope === 'title' ? 'selected' : ''}>Başlık</option>
                <option value="content" ${rule.scope === 'content' ? 'selected' : ''}>İçerik</option>
                <option value="download_links" ${rule.scope === 'download_links' ? 'selected' : ''}>İndirme linkleri</option>
            </select>
        </div>
        <button type="button" class="ui-admin-btn ui-admin-btn-sm ui-admin-btn-danger-outline replace-rule-remove" data-ui-remove-closest=".replace-rule-row" title="Kaldır"><i class="bi bi-x-lg"></i></button>
    `;
    container.appendChild(row);
}

function setReplaceRules(rules = []) {
    const container = document.getElementById('replaceRulesContainer');
    if (!container) return;
    container.innerHTML = '';
    if (Array.isArray(rules) && rules.length) {
        rules.forEach(rule => addReplaceRuleRow(rule));
    } else {
        addReplaceRuleRow();
    }
}

function addRemoveTextRow(rule = {}) {
    const container = document.getElementById('removeTextsContainer');
    if (!container) return;
    const row = document.createElement('div');
    row.className = 'replace-rule-row';
    row.innerHTML = `
        <div><label class="ui-admin-form-label">Silinecek Metin</label><input type="text" name="remove_text_text[]" class="ui-admin-form-control" value="${escapeHtml(rule.text || '')}"></div>
        <div><label class="ui-admin-form-label">Yerine</label><input type="text" class="ui-admin-form-control" value="Tamamen silinir" disabled></div>
        <div><label class="ui-admin-form-label">Alan</label><select name="remove_text_scope[]" class="ui-admin-form-select"><option value="all" ${(rule.scope || 'all') === 'all' ? 'selected' : ''}>Tümü</option><option value="title" ${rule.scope === 'title' ? 'selected' : ''}>Başlık</option><option value="content" ${rule.scope === 'content' ? 'selected' : ''}>İçerik</option><option value="download_links" ${rule.scope === 'download_links' ? 'selected' : ''}>İndirme linkleri</option></select></div>
        <button type="button" class="ui-admin-btn ui-admin-btn-sm ui-admin-btn-danger-outline replace-rule-remove" data-ui-remove-closest=".replace-rule-row" title="Kaldır"><i class="bi bi-x-lg"></i></button>`;
    container.appendChild(row);
}

function addAutoTagRow(rule = {}) {
    const container = document.getElementById('autoTagsContainer');
    if (!container) return;
    const row = document.createElement('div');
    row.className = 'replace-rule-row';
    row.innerHTML = `
        <div><label class="ui-admin-form-label">İçerikte Geçerse</label><input type="text" name="auto_tag_keyword[]" class="ui-admin-form-control" value="${escapeHtml(rule.keyword || '')}"></div>
        <div><label class="ui-admin-form-label">Etiket</label><input type="text" name="auto_tag_tag[]" class="ui-admin-form-control" value="${escapeHtml(rule.tag || '')}"></div>
        <div></div>
        <button type="button" class="ui-admin-btn ui-admin-btn-sm ui-admin-btn-danger-outline replace-rule-remove" data-ui-remove-closest=".replace-rule-row" title="Kaldır"><i class="bi bi-x-lg"></i></button>`;
    container.appendChild(row);
}

function addDownloadLinkRuleRow(rule = {}) {
    const container = document.getElementById('downloadLinkRulesContainer');
    if (!container) return;
    const row = document.createElement('div');
    row.className = 'replace-rule-row';
    row.innerHTML = `
        <div><label class="ui-admin-form-label">Link Adında Bul</label><input type="text" name="download_link_find[]" class="ui-admin-form-control" value="${escapeHtml(rule.find || '')}"></div>
        <div><label class="ui-admin-form-label">Değiştir</label><input type="text" name="download_link_replace[]" class="ui-admin-form-control" value="${escapeHtml(rule.replace || '')}"></div>
        <div></div>
        <button type="button" class="ui-admin-btn ui-admin-btn-sm ui-admin-btn-danger-outline replace-rule-remove" data-ui-remove-closest=".replace-rule-row" title="Kaldır"><i class="bi bi-x-lg"></i></button>`;
    container.appendChild(row);
}

function setSimpleRows(containerId, rows, addFn) {
    const container = document.getElementById(containerId);
    if (!container) return;
    container.innerHTML = '';
    if (Array.isArray(rows) && rows.length) rows.forEach(row => addFn(row));
}

function initScraperSiteRuleRows() {
    setReplaceRules();
    setSimpleRows('removeTextsContainer', [], addRemoveTextRow);
    setSimpleRows('autoTagsContainer', [], addAutoTagRow);
    setSimpleRows('downloadLinkRulesContainer', [], addDownloadLinkRuleRow);
}

function editSite(id) {
    apiGet('get_site', { id }).then(r => {
        if (!r.success || !r.site) return scraperToast('Site bulunamadı', 'error');
        const s = r.site, sel = s.selectors || {}, set = s.settings || {};
        document.getElementById('site_id').value = s.id;
        document.getElementById('site_name').value = s.name || '';
        document.getElementById('site_base_url').value = s.base_url || '';
        document.getElementById('site_description').value = s.description || '';
        document.getElementById('site_status').value = s.status || 'active';
        document.getElementById('sel_topic_list').value = sel.topic_list || '';
        document.getElementById('sel_topic_link').value = sel.topic_link || '';
        document.getElementById('sel_title').value = sel.title || '';
        document.getElementById('sel_content').value = sel.content || '';
        document.getElementById('sel_images').value = sel.images || '';
        document.getElementById('sel_download_links').value = sel.download_links || '';
        document.getElementById('sel_pagination').value = sel.pagination || '';
        document.getElementById('max_images').value = set.max_images ?? 5;
        document.getElementById('source_lang').value = set.source_lang || 'EN';
        document.getElementById('target_lang').value = set.target_lang || 'TR';
        document.getElementById('translate').checked = !!set.translate;
        ['title_template','content_prepend','content_append','remove_selectors','trim_before_text','trim_after_text','site_default_category_id','site_default_status','site_default_author_id','skip_image_contains','allowed_image_domains','min_image_width','skip_download_domains','detect_author_labels','detect_version_pattern'].forEach(key => {
            const el = document.getElementById(key);
            if (el) el.value = set[key] || (key === 'min_image_width' ? '0' : '');
        });
        const detectAuthorEnabled = document.getElementById('detect_author_enabled');
        if (detectAuthorEnabled) detectAuthorEnabled.checked = set.detect_author_enabled !== false;
        const detectVersionEnabled = document.getElementById('detect_version_enabled');
        if (detectVersionEnabled) detectVersionEnabled.checked = set.detect_version_enabled !== false;
        setReplaceRules(set.replacements || []);
        setSimpleRows('removeTextsContainer', set.remove_texts || [], addRemoveTextRow);
        setSimpleRows('autoTagsContainer', set.auto_tags || [], addAutoTagRow);
        setSimpleRows('downloadLinkRulesContainer', set.download_link_replacements || [], addDownloadLinkRuleRow);
        // Switch to sites tab
        document.querySelector('[data-tab="sites"]')?.click();
        document.querySelector('[data-site-tab="basic"]')?.click();
        document.getElementById('siteFormTitle').textContent = 'Site Düzenle';
        siteForm.scrollIntoView({ behavior: 'smooth' });
    });
}

function deleteSite(id) {
    apiPost('delete_site', { id }).then(r => {
        if (r.success) { scraperToast(r.message, 'success'); setTimeout(() => location.reload(), 600); }
        else scraperToast(r.error || 'Hata', 'error');
    });
}

function resetSiteForm() {
    siteForm?.reset();
    document.getElementById('site_id').value = '';
    document.getElementById('siteFormTitle').textContent = 'Yeni Site Ekle';
    setReplaceRules();
    setSimpleRows('removeTextsContainer', [], addRemoveTextRow);
    setSimpleRows('autoTagsContainer', [], addAutoTagRow);
    setSimpleRows('downloadLinkRulesContainer', [], addDownloadLinkRuleRow);
    const detectAuthorEnabled = document.getElementById('detect_author_enabled');
    if (detectAuthorEnabled) detectAuthorEnabled.checked = true;
    const detectAuthorLabels = document.getElementById('detect_author_labels');
    if (detectAuthorLabels) detectAuthorLabels.value = 'author,authors,credit,credits';
    const detectVersionEnabled = document.getElementById('detect_version_enabled');
    if (detectVersionEnabled) detectVersionEnabled.checked = true;
    const detectVersionPattern = document.getElementById('detect_version_pattern');
    if (detectVersionPattern) detectVersionPattern.value = '1\\.(?:[3-9]\\d|[1-9]\\d{2,})';
    document.querySelector('[data-site-tab="basic"]')?.click();
}

/* ── Category mappings ── */
function initScraperMappingWorkspace(workspace) {
    const sources = [...workspace.querySelectorAll('[data-mapping-site]')];
    const panels = new Map([...workspace.querySelectorAll('[data-mapping-site-panel]')]
        .map(panel => [panel.dataset.mappingSitePanel, panel]));
    const siteSelect = workspace.querySelector('[data-mapping-site-select]');
    const siteName = workspace.querySelector('[data-mapping-site-name]');
    const siteTotal = workspace.querySelector('[data-mapping-site-total]');
    const toolbar = workspace.querySelector('[data-mapping-toolbar]');
    const search = workspace.querySelector('[data-mapping-search]');
    const searchCount = workspace.querySelector('[data-mapping-search-count]');
    const noResults = workspace.querySelector('[data-mapping-no-results]');
    const form = workspace.querySelector('#mappingForm');
    const formTitle = workspace.querySelector('#scraperMappingFormTitle');
    const newMapping = workspace.querySelector('[data-scraper-action="new-mapping"]');
    const sessionKey = 'scraper-mapping-site:' + location.pathname
        + (workspace.dataset.mappingsWorkspace === 'scrape' ? ':bulk' : '');
    const fold = value => value.toLocaleLowerCase('tr').normalize('NFD').replace(/\p{M}/gu, '').replace(/ı/g, 'i');
    const groupOpen = new Map();
    const searchableText = new WeakMap();
    let activePanel = panels.values().next().value;
    let editorOpener = null;
    let editorRequest = 0;
    let saving = false;

    for (const panel of panels.values()) {
        for (const row of panel.querySelectorAll('[data-mapping-record]')) {
            searchableText.set(row, fold(row.dataset.mappingSearchText));
        }
    }

    function filterMappings() {
        const terms = fold(search.value).trim().split(/\s+/).filter(Boolean);
        let matches = 0;
        for (const group of activePanel.querySelectorAll('[data-mapping-game]')) {
            let groupMatches = 0;
            for (const row of group.querySelectorAll('[data-mapping-record]')) {
                const matchesRow = terms.every(term => searchableText.get(row).includes(term));
                row.hidden = !matchesRow;
                if (matchesRow) groupMatches++;
            }
            group.hidden = groupMatches === 0;
            if (terms.length) {
                if (!groupOpen.has(group)) groupOpen.set(group, group.open);
                group.open = groupMatches > 0;
            } else if (groupOpen.has(group)) {
                group.open = groupOpen.get(group);
                groupOpen.delete(group);
            }
            matches += groupMatches;
        }
        searchCount.hidden = terms.length === 0;
        searchCount.textContent = terms.length ? matches + ' sonuç' : '';
        noResults.hidden = terms.length === 0 || matches > 0;
    }

    function closeEditor(restoreFocus = false) {
        editorRequest++;
        form.hidden = true;
        form.reset();
        newMapping.setAttribute('aria-expanded', 'false');
        if (restoreFocus) editorOpener?.focus();
        editorOpener = null;
    }

    function selectSite(id) {
        const panel = panels.get(id);
        if (!panel || saving) {
            siteSelect.value = activePanel.dataset.mappingSitePanel;
            return;
        }
        if (panel !== activePanel) {
            if (form) closeEditor();
            search.value = '';
            filterMappings();
            activePanel.hidden = true;
            activePanel = panel;
        }
        panel.hidden = false;
        for (const source of sources) {
            source.setAttribute('aria-pressed', String(source.dataset.mappingSite === id));
        }
        siteSelect.value = id;
        siteName.textContent = panel.dataset.siteName;
        siteTotal.textContent = panel.dataset.siteTotal + ' eşleme';
        toolbar.hidden = !panel.querySelector('[data-mapping-game]');
        try {
            sessionStorage.setItem(sessionKey, id);
        } catch {
            // The current selection remains usable without storage.
        }
    }

    function openEditor(opener, mapping = null) {
        form.reset();
        editorOpener = opener;
        form.elements.mapping_id.value = mapping?.id || '';
        form.elements.bot_site_id.value = activePanel.dataset.mappingSitePanel;
        form.elements.remote_category_url.value = mapping?.remote_category_url || '';
        form.elements.remote_category_name.value = mapping?.remote_category_name || '';
        form.elements.local_category_id.value = mapping?.local_category_id || '';
        form.elements.title_prefix.value = mapping?.title_prefix || '';
        form.elements.status.value = mapping?.status || 'active';
        formTitle.textContent = mapping ? 'Eşlemeyi düzenle' : 'Yeni eşleme';
        form.hidden = false;
        newMapping.setAttribute('aria-expanded', 'true');
        form.elements.remote_category_url.focus();
    }

    let initialSource = activePanel.dataset.mappingSitePanel;
    try {
        initialSource = sessionStorage.getItem(sessionKey) || initialSource;
    } catch {
        // Use the source rendered by the server.
    }
    selectSite(panels.has(initialSource) ? initialSource : activePanel.dataset.mappingSitePanel);

    siteSelect.addEventListener('change', () => selectSite(siteSelect.value));
    search.addEventListener('input', filterMappings);
    workspace.addEventListener('click', async event => {
        const button = event.target.closest('button');
        if (!button || saving) return;
        if (button.dataset.mappingSite) {
            selectSite(button.dataset.mappingSite);
            return;
        }
        if (!form) return;
        switch (button.dataset.scraperAction) {
            case 'new-mapping':
                if (editorOpener === button && !form.hidden) {
                    closeEditor(true);
                } else {
                    editorRequest++;
                    openEditor(button);
                }
                break;
            case 'reset-mapping-form':
                closeEditor(true);
                break;
            case 'edit-mapping': {
                const request = ++editorRequest;
                const result = await apiGet('get_mapping', { id: button.dataset.mappingId });
                if (request !== editorRequest || saving) return;
                if (!result.success || !result.mapping) {
                    scraperToast(result.error || 'Eşleme bulunamadı.', 'error');
                    return;
                }
                if (String(result.mapping.bot_site_id) === activePanel.dataset.mappingSitePanel) {
                    openEditor(button, result.mapping);
                }
                break;
            }
        }
    });

    form?.addEventListener('submit', async event => {
        event.preventDefault();
        if (saving) return;
        const { _token, ...data } = Object.fromEntries(new FormData(form));
        saving = true;
        const submit = form.querySelector('button[type="submit"]');
        const result = await runScraperAsync(submit, 'Kaydediliyor…', () => apiPost('save_mapping', data));
        if (result.success) {
            scraperToast(result.message, 'success');
            setTimeout(() => location.reload(), 600);
            return;
        }
        saving = false;
        scraperToast(result.error || 'Eşleme kaydedilemedi.', 'error');
    });
}

function deleteMapping(id) {
    apiPost('delete_mapping', { id }).then(r => {
        if (r.success) { scraperToast(r.message, 'success'); setTimeout(() => location.reload(), 600); }
        else scraperToast(r.error || 'Eşleme silinemedi.', 'error');
    });
}

/* ── Scrape Operations ── */
function testConnection() {
    const url = document.getElementById('site_base_url')?.value;
    if (!url) return scraperToast('URL girin', 'error');
    const btn = document.getElementById('btnTestConn');
    runScraperAsync(btn, '<i class="bi bi-hourglass-split"></i> Test...', () => apiPost('test_connection', { url })).then(r => {
        scraperToast(r.message, r.success ? 'success' : 'error');
    });
}

function setTranslationTestResult(message, type = '') {
    const result = document.getElementById('botTranslationTestResult');
    if (!result) return;

    result.textContent = message || '';
    result.hidden = !message;
    result.classList.toggle('is-success', type === 'success');
    result.classList.toggle('is-error', type === 'error');
}

function getBotSettingFormValue(form, name, fallback = '') {
    const field = form?.querySelector(`[name="${name}"]`);
    if (!field) return fallback;
    if (field.type === 'checkbox') {
        return field.checked ? '1' : '0';
    }
    return field.value || fallback;
}

function testTranslation() {
    const form = document.getElementById('botSettingsForm');
    const input = document.getElementById('botTranslationTestText');
    const text = (input?.value || '').trim();

    if (!text) {
        setTranslationTestResult('Çevrilecek metin girin.', 'error');
        return scraperToast('Çevrilecek metin girin', 'error');
    }

    const apiKey = getBotSettingFormValue(form, 'bot_deepl_api_key', '').trim();
    if (!apiKey) {
        setTranslationTestResult('DeepL API anahtarı gerekli.', 'error');
        return scraperToast('DeepL API anahtarı gerekli', 'error');
    }

    const btn = document.getElementById('btnTestTranslation');
    setTranslationTestResult('', '');
    runScraperAsync(btn, '<i class="bi bi-hourglass-split"></i> Çevriliyor...', () => apiPost('test_translation', {
        text,
        bot_deepl_api_key: apiKey,
        bot_source_lang: getBotSettingFormValue(form, 'bot_source_lang', 'EN'),
        bot_target_lang: getBotSettingFormValue(form, 'bot_target_lang', 'TR'),
        bot_ssl_verify: getBotSettingFormValue(form, 'bot_ssl_verify', '1'),
    })).then(r => {
        if (r.success) {
            setTranslationTestResult(r.translated_text || '', 'success');
            scraperToast(r.message || 'Çeviri başarılı.', 'success');
            return;
        }

        const message = r.error || r.message || 'Çeviri yapılamadı.';
        setTranslationTestResult(message, 'error');
        scraperToast(message, 'error');
    });
}

function discoverUrls() {
    const siteId = document.getElementById('scrape_site_id')?.value;
    const catUrl = document.getElementById('scrape_category_url')?.value;
    if (!siteId || !catUrl) return scraperToast('Site ve kategori URL seçin', 'error');
    const btn = document.getElementById('btnDiscover');
    const list = document.getElementById('discoveredUrls');
    const panel = document.getElementById('discoveredPanel');
    const count = document.getElementById('discoveredCount');
    if (!btn || !list || !panel) {
        return scraperToast('URL keşif paneli bu sayfada bulunamadı.', 'error');
    }
    runScraperAsync(btn, '<i class="bi bi-hourglass-split"></i> Taranıyor...', () => apiPost('discover_urls', { site_id: siteId, category_url: catUrl, cover_lookup_limit: 2 })).then(r => {
        if (r.success && r.urls && r.urls.length > 0) {
            list.classList.add('scraper-preview-url-grid');
            list.innerHTML = r.urls.map((u, i) => {
                const topic = normalizeDiscoveredTopic(u, i);
                const imgUrl = topic.image ? getScraperImageUrl(topic.image) : '';
                const safeTitle = escapeHtml(topic.title);
                const bgHtml = imgUrl
                    ? `<div class="scraper-url-thumb has-image"><img src="${escapeHtml(imgUrl)}" alt="${safeTitle}" width="300" height="150" loading="lazy" decoding="async" referrerpolicy="no-referrer"></div>`
                    : `<div class="scraper-url-thumb"><i class="bi bi-image"></i></div>`;
                const safeUrl = escapeHtml(topic.url);
                const importedInfo = renderImportedWarning(topic);
                const isChecked = typeof botBulkDefaultSelected === 'undefined' || botBulkDefaultSelected === '1';
                const checkedAttr = isChecked ? 'checked' : '';
                return `
                <label class="scraper-url-item${topic.alreadyImported ? ' is-imported' : ''}">
                    ${bgHtml}
                    <div class="scraper-url-body">
                        ${importedInfo}
                        <div class="scraper-url-checkrow">
                            <input type="checkbox" name="urls[]" value="${safeUrl}" data-imported="${topic.alreadyImported ? '1' : '0'}" ${checkedAttr}>
                            <div class="scraper-url-copy">
                                <strong class="scraper-url-title" title="${safeTitle}">${safeTitle}</strong>
                                <span class="scraper-url-link" title="${safeUrl}">${escapeHtml(getDisplayUrl(topic.url))}</span>
                            </div>
                        </div>
                    </div>
                </label>`;
            }).join('');
            applyScraperPresentation(list);
            if (count) count.textContent = r.count + ' Konu Bulundu';
            scraperShow(panel);
        } else {
            scraperShow(list, 'scraper-visible-block');
            list.innerHTML = window.adminEmptyState.render({ size: 'compact', icon: 'bi-search', title: 'Konu bulunamadı', description: 'Konu bağlantıları bulunamadı veya okunamadı.' });
            scraperShow(panel);
        }
    }).catch(() => scraperToast('Hata oluştu', 'error'));
}

function scrapeSingle() {
    const siteId = document.getElementById('single_scrape_site')?.value;
    const url = document.getElementById('single_scrape_url')?.value;
    if (!siteId || !url) return scraperToast('Site ve URL gerekli', 'error');
    const btn = document.getElementById('btnScrapeSingle');
    runScraperAsync(btn, '<i class="bi bi-hourglass-split"></i> Çekiliyor...', () => apiPost('scrape_single', { site_id: siteId, url })).then(r => {
        if (r.success) {
            if (r.warning) scraperToast(r.warning, 'warning');
            if (r.skipped) scraperToast('Bu konu daha önce çekilmiş; tekrar eden içerik ayarına göre tekrar çekilmedi.', 'warning');
            scraperToast('İçerik çekildi! Aktarım numarası: ' + r.import_id, 'success');
            setTimeout(() => location.reload(), 1200);
        } else scraperToast(r.error || 'Hata', 'error');
    });
}

function scrapeBatch() {
    const siteId = document.getElementById('scrape_site_id')?.value;
    const mappingId = document.getElementById('scrape_mapping_id')?.value || '';
    const checked = document.querySelectorAll('#discoveredUrls input[type="checkbox"]:checked');
    const urls = Array.from(checked).map(c => c.value);
    if (!urls.length) return scraperToast('Çekilecek URL seçin', 'error');
    warnAboutSelectedImportedTopics('#discoveredUrls input[type="checkbox"]');
    const btn = document.getElementById('btnScrapeBatch');
    runScraperAsync(btn, '<i class="bi bi-hourglass-split"></i> ' + urls.length + ' URL çekiliyor...', () => apiPost('scrape_batch', { site_id: siteId, mapping_id: mappingId, urls })).then(r => {
        if (r.success) {
            scraperToast(`Tamamlandı: ${r.imported} başarılı, ${r.failed} hatalı`, 'success');
            setTimeout(() => location.reload(), 1500);
        } else scraperToast(r.error || 'Hata', 'error');
    });
}

let pendingImportData = null;
const mappingTopicStates = {};
const bulkTopicStates = {};

function addPrevDownloadRow(name = '', url = '') {
    const container = document.getElementById('prevDownloadsContainer');
    const row = document.createElement('div');
    row.className = 'crm-dl-row';
    row.innerHTML = `
        <input type="text" class="crm-dl-name dl-name" placeholder="İsim (ör. Download)" value="${name.replace(/"/g, '&quot;')}">
        <input type="url" class="crm-dl-url dl-url" placeholder="https://..." value="${url.replace(/"/g, '&quot;')}">
        <button type="button" class="crm-dl-remove" data-ui-remove-closest=".crm-dl-row" title="Kaldır"><i class="bi bi-x-lg"></i></button>
    `;
    container.appendChild(row);
}

function ensureCenteredPreviewHtml(html = '') {
    const raw = String(html || '');
    const trimmed = raw.trim();
    if (!trimmed) return '';
    if (/^\s*<div[^>]*\b(?:scraper-content-centered|content-align-center|ql-align-center)\b[^>]*>/i.test(trimmed)) {
        return raw;
    }
    return `<div class="scraper-content-centered ql-align-center content-align-center">${raw}</div>`;
}

function forcePreviewQuillCenter(quill) {
    if (!quill || typeof quill.getLength !== 'function') return;
    try {
        const length = Math.max(1, quill.getLength() || 1);
        if (typeof quill.formatLine === 'function') {
            quill.formatLine(0, length, 'align', 'center', 'silent');
        } else if (typeof quill.formatText === 'function') {
            quill.formatText(0, length, 'align', 'center', 'silent');
        }
        if (typeof quill.format === 'function') quill.format('align', 'center', 'silent');
    } catch (_unusedQuillCenterError) {
        // no-op
    }
}

function getPreviewEditorHtml() {
    const contentEl = document.getElementById('prevContentEdit');
    if (!contentEl) return '';
    if (contentEl.quillInstance && contentEl.quillInstance.root) {
        forcePreviewQuillCenter(contentEl.quillInstance);
        if (typeof contentEl.quillInstance.update === 'function') {
            contentEl.quillInstance.update('silent');
        }
        return ensureCenteredPreviewHtml(contentEl.quillInstance.root.innerHTML || '');
    }
    return ensureCenteredPreviewHtml(contentEl.innerHTML || contentEl.value || '');
}

function setPreviewQuillHtml(quill, html = '') {
    if (!quill || !quill.root) return;
    const safeHtml = ensureCenteredPreviewHtml(html);
    const trimmedHtml = safeHtml.trim();

    try {
        if (quill.clipboard && typeof quill.clipboard.convert === 'function' && typeof quill.setContents === 'function') {
            let delta = null;
            try {
                delta = quill.clipboard.convert(safeHtml);
            } catch (_unusedConvertStringError) {
                delta = null;
            }

            const hasOps = !!(delta && Array.isArray(delta.ops) && delta.ops.length > 0);
            if (!hasOps && trimmedHtml !== '') {
                try {
                    delta = quill.clipboard.convert({ html: safeHtml });
                } catch (_unusedConvertObjectError) {
                    delta = null;
                }
            }

            const canSetDelta =
                !!delta &&
                (!Array.isArray(delta.ops) || delta.ops.length > 0 || trimmedHtml === '');

            if (canSetDelta) {
                quill.setContents(delta, 'silent');
            } else {
                quill.root.innerHTML = safeHtml;
            }
        } else {
            quill.root.innerHTML = safeHtml;
        }
    } catch (_unusedApplyError) {
        quill.root.innerHTML = safeHtml;
    }

    forcePreviewQuillCenter(quill);
    if (typeof quill.update === 'function') {
        quill.update('silent');
    }
}

function setPreviewEditorHtml(contentEl, html = '') {
    if (!contentEl) return;
    const safeContent = scraperSanitizeHtml(html);
    contentEl.dataset.previewEditorHtml = safeContent;
    contentEl.contentEditable = 'true';

    if (contentEl.quillInstance && contentEl.quillInstance.root) {
        setPreviewQuillHtml(contentEl.quillInstance, safeContent);
        return;
    }

    scraperSetTrustedHtml(contentEl, safeContent);
}

function schedulePreviewEditorUpgrade(contentEl) {
    if (!contentEl || typeof Quill === 'undefined' || contentEl.quillInstance || contentEl.dataset.previewEditorUpgradePending === '1') {
        return;
    }

    contentEl.dataset.previewEditorUpgradePending = '1';
    const run = () => {
        delete contentEl.dataset.previewEditorUpgradePending;
        if (contentEl.quillInstance || typeof Quill === 'undefined') return;

        try {
            if (!window.__scraperQuillAlignRegistered) {
                const AlignStyle = Quill.import('attributors/style/align');
                Quill.register(AlignStyle, true);
                window.__scraperQuillAlignRegistered = true;
            }

            const currentHtml = contentEl.dataset.previewEditorHtml || contentEl.innerHTML || '';
            const quill = new Quill(contentEl, {
                theme: 'snow',
                modules: {
                    toolbar: [
                        [{ 'header': [1, 2, 3, false] }],
                        ['bold', 'italic', 'underline', 'strike'],
                        ['blockquote', 'code-block'],
                        [{ 'list': 'ordered'}, { 'list': 'bullet' }],
                        ['link', 'image', 'video'],
                        ['clean'],
                        [{ 'align': [] }]
                    ]
                }
            });
            contentEl.quillInstance = quill;
            setPreviewQuillHtml(quill, currentHtml);
        } catch (error) {
            delete contentEl.dataset.previewEditorUpgradePending;
            window.__lastPreviewEditorError = error;
            console.error('Preview editor init failed', error);
        }
    };

    if ('requestIdleCallback' in window) {
        window.requestIdleCallback(run, { timeout: 800 });
    } else {
        window.setTimeout(run, 60);
    }
}

function getPreviewContentValue(imp = {}) {
    const candidates = [
        imp?.translated_content,
        imp?.source_content,
        imp?.content,
        imp?.translated_description,
        imp?.source_description,
        imp?.description,
        imp?.excerpt,
        imp?.summary,
    ];

    for (const candidate of candidates) {
        if (typeof candidate === 'string' && candidate.trim() !== '') {
            return candidate;
        }
        if (typeof candidate === 'number') {
            return String(candidate);
        }
        if (candidate && typeof candidate === 'object') {
            const nestedCandidates = [candidate.html, candidate.content, candidate.description];
            for (const nested of nestedCandidates) {
                if (typeof nested === 'string' && nested.trim() !== '') {
                    return nested;
                }
            }
        }
    }

    return '';
}

function populatePreviewModal(imp) {
    const modal = document.getElementById('previewModal');
    const transferButton = modal.querySelector('[data-scraper-action="publish-import"]');
    if (transferButton.getAttribute('aria-busy') !== 'true') transferButton.disabled = false;
    showPreviewTransferStatus();

    const authorVal = imp.author_topic || imp.author || imp.detected_author || imp.author_name || '';
    const versionVal = imp.topic_version || imp.version || imp.detected_version || '';

    // Set editable fields
    document.getElementById('prevTitleEdit').value = imp.translated_title || imp.source_title || imp.title || '';
    const categoryInput = document.getElementById('prevCategoryEdit');
    const statusInput = document.getElementById('prevPublishStatus');
    categoryInput.value = imp.site_defaults?.category_id || imp.category_id || '';
    statusInput.value = getPreviewDefaultStatus(imp);
    categoryInput.disabled = statusInput.disabled = Number(imp.topic_id) > 0;
    const duplicateWarning = document.getElementById('previewDuplicateWarning');
    duplicateWarning.textContent = imp.duplicate_warning || '';
    duplicateWarning.hidden = !imp.duplicate_warning;
    document.getElementById('prevAuthorTopicEdit').value = authorVal;
    document.getElementById('prevTopicVersionEdit').value = versionVal;

    const detectionMeta = imp.detection_meta || {};
    const isAuthorDetected = typeof detectionMeta.author_topic !== 'undefined' ? !!detectionMeta.author_topic : !!authorVal;
    const isVersionDetected = typeof detectionMeta.topic_version !== 'undefined' ? !!detectionMeta.topic_version : !!versionVal;

    const authorDetectedHtml = renderDetectionBadge(isAuthorDetected, 'Mod yapımcısı');
    const versionDetectedHtml = renderDetectionBadge(isVersionDetected, 'Oyun sürümü');
    const authorInput = document.getElementById('prevAuthorTopicEdit');
    const versionInput = document.getElementById('prevTopicVersionEdit');
    if (authorInput && !document.getElementById('prevAuthorTopicDetected')) {
        authorInput.insertAdjacentHTML('afterend', '<div id="prevAuthorTopicDetected" class="scraper-inline-slot"></div>');
    }
    if (versionInput && !document.getElementById('prevTopicVersionDetected')) {
        versionInput.insertAdjacentHTML('afterend', '<div id="prevTopicVersionDetected" class="scraper-inline-slot"></div>');
    }
    const authorBadge = document.getElementById('prevAuthorTopicDetected');
    const versionBadge = document.getElementById('prevTopicVersionDetected');
    if (authorBadge) authorBadge.innerHTML = authorDetectedHtml;
    if (versionBadge) versionBadge.innerHTML = versionDetectedHtml;

    const modalBody = modal?.querySelector('.crm-body');
    if (modalBody && !document.getElementById('prevTranslationErrors')) {
        modalBody.insertAdjacentHTML('afterbegin', '<div id="prevTranslationErrors"></div>');
    }
    const translationErrors = document.getElementById('prevTranslationErrors');
    if (translationErrors) {
        translationErrors.innerHTML = renderTranslationErrors(imp.translation_errors || []);
    }

    let content = ensureCenteredPreviewHtml(getPreviewContentValue(imp));

    // Download links
    let downloads = [];
    if (typeof imp.source_download_links === 'string') {
        downloads = imp.source_download_links.split('\n').filter(Boolean);
    } else if (typeof imp.download_links === 'string') {
        downloads = imp.download_links.split('\n').filter(Boolean);
    }

    document.getElementById('prevDownloadsContainer').innerHTML = '';
    if (downloads.length > 0) {
        downloads.forEach(l => {
            let parts = l.split('|');
            if (parts.length > 1) {
                addPrevDownloadRow(parts[0].trim(), parts.slice(1).join('|').trim());
            } else {
                addPrevDownloadRow('İndirme Bağlantısı', parts[0].trim());
            }
        });
    } else {
        addPrevDownloadRow('', '');
    }

    document.getElementById('prevSource').href = imp.source_url;
    document.getElementById('prevSource').textContent = imp.source_url;
    document.getElementById('prevImages').textContent = imp.images_count || 0;

    let imgList = [];
    if (Array.isArray(imp.downloaded_images) && imp.downloaded_images.length > 0) {
        imgList = imp.downloaded_images;
    } else if (typeof imp.downloaded_images === 'string' && imp.downloaded_images.trim() !== '') {
        imgList = imp.downloaded_images.split('\n').filter(Boolean);
    } else if (Array.isArray(imp.images) && imp.images.length > 0) {
        imgList = imp.images;
    } else if (typeof imp.images === 'string' && imp.images.trim() !== '') {
        imgList = imp.images.split('\n').filter(Boolean);
    } else if (Array.isArray(imp.source_images) && imp.source_images.length > 0) {
        imgList = imp.source_images;
    } else if (typeof imp.source_images === 'string' && imp.source_images.trim() !== '') {
        imgList = imp.source_images.split('\n').filter(Boolean);
    }
    
    imgList = imgList.filter(Boolean);
    
    document.getElementById('prevImages').textContent = (imgList.length > 1) ? (imgList.length - 1) : 0;
    
    scraperSetImagePreview(document.getElementById('prevCoverImage'), imgList[0] || '', {
        badge: 'Kapak',
        placeholderIcon: 'bi-image',
        placeholderText: 'Kapak yok',
    });

    scraperSetGalleryPreview(document.getElementById('prevImgList'), imgList.slice(1));
        
    // Init Quill Editor on a div element
    const contentEl = document.getElementById('prevContentEdit');
    if (contentEl) {
        setPreviewEditorHtml(contentEl, content);
    }
    
    // Hide go to topic button when modal opens
    const btnGo = document.getElementById('btnGoToTopic');
    if (btnGo) {
        scraperHide(btnGo);
        btnGo.href = '#';
    }

    openPreviewModalFrame();
    schedulePreviewEditorUpgrade(contentEl);
}

function openPreviewModalFrame() {
    const modal = document.getElementById('previewModal');
    if (!modal) {
        scraperToast('Önizleme penceresi bulunamadı.', 'error');
        return null;
    }

    if (modal.parentElement !== document.body) {
        document.body.appendChild(modal);
    }
    window.adminModal.open(modal, {
        bodyClass: 'ui-admin-dialog-open',
        initialFocus: '.crm-close',
        returnFocus: document.activeElement
    });
    return modal;
}

function showPreviewLoadingPopup(url = '') {
    const modal = openPreviewModalFrame();
    if (!modal) return;

    const importIdInput = document.getElementById('publish_import_id');
    if (importIdInput) importIdInput.value = '';

    const title = document.getElementById('prevTitleEdit');
    if (title) title.value = 'Önizleme hazırlanıyor...';

    const author = document.getElementById('prevAuthorTopicEdit');
    if (author) author.value = '';

    const version = document.getElementById('prevTopicVersionEdit');
    if (version) version.value = '';

    const downloads = document.getElementById('prevDownloadsContainer');
    if (downloads) downloads.innerHTML = '<div class="crm-gallery-empty">İndirme bağlantıları hazırlanıyor...</div>';

    const source = document.getElementById('prevSource');
    if (source) {
        source.href = url || '#';
        source.textContent = url || 'Kaynak hazırlanıyor...';
    }

    const images = document.getElementById('prevImages');
    if (images) images.textContent = '0';

    const cover = document.getElementById('prevCoverImage');
    if (cover) {
        cover.innerHTML = '<div class="crm-cover-placeholder"><i class="bi bi-hourglass-split"></i><span>Önizleme yükleniyor</span></div>';
    }

    const gallery = document.getElementById('prevImgList');
    if (gallery) gallery.innerHTML = '<span class="crm-gallery-empty">Görseller hazırlanıyor...</span>';

    const contentEl = document.getElementById('prevContentEdit');
    if (contentEl) {
        if (contentEl.quillInstance) {
            contentEl.quillInstance.root.innerHTML = '<p>İçerik çekiliyor, lütfen bekleyin...</p>';
        } else {
            contentEl.contentEditable = 'true';
            contentEl.innerHTML = '<p>İçerik çekiliyor, lütfen bekleyin...</p>';
        }
    }

    const btnGo = document.getElementById('btnGoToTopic');
    if (btnGo) {
        scraperHide(btnGo);
        btnGo.href = '#';
    }
}

function showPreviewErrorPopup(message = '') {
    const modal = openPreviewModalFrame();
    if (!modal) return;

    const title = document.getElementById('prevTitleEdit');
    if (title) title.value = 'Önizleme alınamadı';

    const cover = document.getElementById('prevCoverImage');
    if (cover) {
        cover.innerHTML = '<div class="crm-cover-placeholder"><i class="bi bi-exclamation-triangle"></i><span>Hata oluştu</span></div>';
    }

    const gallery = document.getElementById('prevImgList');
    if (gallery) gallery.innerHTML = '';

    const downloads = document.getElementById('prevDownloadsContainer');
    if (downloads) downloads.innerHTML = '';

    const contentEl = document.getElementById('prevContentEdit');
    if (contentEl) {
        const safeMessage = escapeHtml(message || 'İçerik çekilemedi.');
        if (contentEl.quillInstance) {
            contentEl.quillInstance.root.innerHTML = `<p>${safeMessage}</p>`;
        } else {
            contentEl.contentEditable = 'true';
            contentEl.innerHTML = `<p>${safeMessage}</p>`;
        }
    }
}

function showPreviewPopup(data) {
    try {
        pendingImportData = data || {};
        const importIdInput = document.getElementById('publish_import_id');
        if (importIdInput) importIdInput.value = '';
        ensurePreviewSiteDefaults(pendingImportData);
        populatePreviewModal(data);
    } catch (error) {
        window.__lastPreviewPopupError = error;
        console.error('Preview popup failed', error);
        scraperToast('Önizleme açıldı, bazı alanlar yüklenemedi.', 'error');
    }
}

function previewImport(id) {
    apiGet('get_import', { id }).then(r => {
        if (!r.success || !r.import) return scraperToast('İçerik bulunamadı', 'error');
        const imp = r.import;
        pendingImportData = imp;
        ensurePreviewSiteDefaults(pendingImportData);
        document.getElementById('publish_import_id').value = imp.id;
        populatePreviewModal(imp);
    });
}

function closePreview() {
    const modal = document.getElementById('previewModal');
    if (!modal) return;
    window.adminModal.close(modal);
}

function initScraperPreviewModalEvents() {
    document.addEventListener('click', function (event) {
        if (event.target && event.target.id === 'previewModal') {
            closePreview();
        }
    });
}

function listMappingTopics(mappingId, siteId, categoryUrl, localCatId, pageUrl = null, direction = 'start') {
    const row = document.getElementById('mapping-list-row-' + mappingId);
    const list = document.getElementById('mapping-list-content-' + mappingId);
    const loading = document.getElementById('mapping-list-loading-' + mappingId);
    if (!row || !list || !loading) {
        scraperToast('Listeleme alanı bulunamadı.', 'error');
        return;
    }
    const state = mappingTopicStates[mappingId] || {
        siteId,
        localCatId,
        history: [],
        page: 1,
        currentUrl: categoryUrl,
        nextUrl: '',
    };
    const targetUrl = pageUrl || categoryUrl;

    scraperShow(row);
    scraperHide(list);
    scraperShow(loading);

    apiPost('discover_urls', { site_id: siteId, mapping_id: mappingId, category_url: targetUrl, cover_lookup_limit: 0 }).then(r => {
        scraperHide(loading);
        if (r.success) {
            if (direction === 'next' && state.currentUrl !== targetUrl) {
                state.history.push(state.currentUrl);
                state.page += 1;
            } else if (direction === 'prev') {
                state.history.pop();
                state.page = Math.max(1, state.page - 1);
            } else if (direction === 'start') {
                state.history = [];
                state.page = 1;
            }
            state.siteId = siteId;
            state.localCatId = localCatId;
            state.currentUrl = r.current_url || targetUrl;
            state.nextUrl = r.next_url || '';
            state.prevUrl = state.history.length ? state.history[state.history.length - 1] : '';
            mappingTopicStates[mappingId] = state;

            if (r.urls.length) {
                list.innerHTML = `
                    ${renderMappingPagination(state, mappingId)}
                    <div class="mapping-topic-grid">${r.urls.map((u, i) => renderMappingTopicCard(u, i, siteId, localCatId, mappingId)).join('')}</div>
                `;
            } else {
                list.innerHTML = `
                    ${renderMappingPagination(state, mappingId)}
                    ${window.adminEmptyState.render({ size: 'compact', icon: 'bi-files', title: 'Bu kategoride içerik bulunamadı', description: 'Farklı bir kategori veya sayfa seçebilirsiniz.' })}
                `;
            }
            scraperShow(list, 'scraper-visible-block');
        } else {
            list.innerHTML = `<div class="ui-admin-alert ui-admin-alert-error">${escapeHtml(r.error || 'Hata')}</div>`;
            scraperShow(list, 'scraper-visible-block');
        }
    }).catch(() => {
        scraperHide(loading);
        list.innerHTML = `<div class="ui-admin-alert ui-admin-alert-error">Ağ bağlantısı hatası.</div>`;
        scraperShow(list, 'scraper-visible-block');
    });
}

function goMappingPage(mappingId, direction) {
    const state = mappingTopicStates[mappingId];
    if (!state) {
        scraperToast('Sayfa durumu bulunamadı. Lütfen tekrar Listele deyin.', 'error');
        return;
    }

    if (direction === 'next') {
        if (!state.nextUrl) return;
        listMappingTopics(mappingId, state.siteId, state.currentUrl, state.localCatId, state.nextUrl, 'next');
        return;
    }

    if (direction === 'prev') {
        if (!state.prevUrl) return;
        listMappingTopics(mappingId, state.siteId, state.currentUrl, state.localCatId, state.prevUrl, 'prev');
    }
}

function renderBulkActions(mappingId, totalTopics, pageRange = null) {
    const disabled = totalTopics > 0 ? '' : 'disabled';
    const safeMappingId = parseInt(mappingId, 10) || 0;
    const defaultSelected = typeof botBulkDefaultSelected === 'undefined' || botBulkDefaultSelected === '1';
    const selectAllChecked = defaultSelected ? 'checked' : '';
    const clearAllChecked = defaultSelected ? '' : 'checked';
    const pageText = pageRange
        ? `${pageRange.total} sayfa içerik çekilecek (${pageRange.start}-${pageRange.end})`
        : 'İçerikler sırayla çekilir ve Gelen Kutu\'ya eklenir.';
    return `
        <div class="bulk-actions">
            <div>
                <strong>${totalTopics} konu listelendi</strong>
                <span>${escapeHtml(pageText)}</span>
            </div>
            <div class="bulk-action-controls">
                <label class="bulk-action-check">
                    <input type="checkbox" id="bulk-select-all-${safeMappingId}" data-bulk-select-control="${safeMappingId}" data-select-state="true" ${disabled} ${selectAllChecked}>
                    <span>Tümünü seç</span>
                </label>
                <label class="bulk-action-check">
                    <input type="checkbox" id="bulk-clear-all-${safeMappingId}" data-bulk-select-control="${safeMappingId}" data-select-state="false" ${disabled} ${clearAllChecked}>
                    <span>Tümünü kaldır</span>
                </label>
                <button type="button" class="ui-admin-btn ui-admin-btn-primary" data-scraper-action="scrape-bulk" data-mapping-id="${safeMappingId}" ${disabled}>
                    <i class="bi bi-cloud-download"></i> Tümünü Çek
                </button>
            </div>
        </div>
    `;
}

function updateBulkSelectionControls(mappingId) {
    const checkboxes = Array.from(document.querySelectorAll(`[data-bulk-topic-checkbox="${mappingId}"]`));
    const selectAll = document.getElementById('bulk-select-all-' + mappingId);
    const clearAll = document.getElementById('bulk-clear-all-' + mappingId);
    if (!checkboxes.length || !selectAll || !clearAll) return;

    const checkedCount = checkboxes.filter(item => item.checked).length;
    selectAll.checked = checkedCount === checkboxes.length;
    clearAll.checked = checkedCount === 0;
}

function setBulkSelection(mappingId, selected) {
    document.querySelectorAll(`[data-bulk-topic-checkbox="${mappingId}"]`).forEach(item => {
        item.checked = selected;
    });

    const selectAll = document.getElementById('bulk-select-all-' + mappingId);
    const clearAll = document.getElementById('bulk-clear-all-' + mappingId);
    if (selectAll) selectAll.checked = selected;
    if (clearAll) clearAll.checked = !selected;
}

function getSelectedBulkTopics(mappingId, topics) {
    const checked = Array.from(document.querySelectorAll(`[data-bulk-topic-checkbox="${mappingId}"]:checked`));
    if (!checked.length) return [];
    const selectedUrls = new Set(checked.map(item => item.value));
    return topics.filter(topic => selectedUrls.has(topic.url));
}

function warnAboutSelectedImportedTopics(selector) {
    const selectedImported = Array.from(document.querySelectorAll(selector))
        .filter(item => item.checked && item.dataset.imported === '1');
    if (!selectedImported.length) return;

    const message = `${selectedImported.length} konu daha önce çekilmiş. Bot tekrar eden içerik ayarına göre atlanacak, güncellenecek veya taslak kopya oluşturulacak.`;
    scraperToast(message, 'warning');
}

function setBulkProgress(mappingId, progress) {
    const el = document.getElementById('bulk-progress-' + mappingId);
    if (el) {
        el.innerHTML = renderBulkProgress(progress);
        applyScraperPresentation(el);
    }
}

function getBulkPageRange(mappingId) {
    const startInput = document.getElementById('bulk-page-start-' + mappingId);
    const endInput = document.getElementById('bulk-page-end-' + mappingId);
    const range = normalizeScraperPageRange(startInput?.value, endInput?.value);
    if (startInput) startInput.value = String(range.start);
    if (endInput) endInput.value = String(range.end);
    return range;
}

async function listBulkMappingTopics(mappingId, siteId, categoryUrl, localCatId) {
    const row = document.getElementById('bulk-list-row-' + mappingId);
    const list = document.getElementById('bulk-list-content-' + mappingId);
    const loading = document.getElementById('bulk-list-loading-' + mappingId);
    if (!row || !list || !loading) {
        scraperToast('Toplu listeleme alanı bulunamadı.', 'error');
        return;
    }
    const pageRange = getBulkPageRange(mappingId);
    const pageCount = pageRange.total;
    const topics = [];
    const seen = new Set();
    let currentUrl = categoryUrl;
    let pagesInRangeFetched = 0;
    let errorMessage = '';
    const maxTopicsPerPage = typeof botBulkMaxTopicsPerPage !== 'undefined' ? (parseInt(botBulkMaxTopicsPerPage, 10) || 0) : 0;

    scraperShow(row);
    scraperShow(list, 'scraper-visible-block');
    scraperHide(loading);
    list.innerHTML = `<div id="bulk-progress-${mappingId}">${renderBulkProgress({ total: pageCount, current: 0, message: 'Sayfalar taranıyor', detail: `Aralık: ${pageRange.start}-${pageRange.end}` })}</div>`;
    applyScraperPresentation(list);

    for (let page = 1; page <= pageRange.end; page++) {
        const isInRange = page >= pageRange.start;
        const progressCurrent = Math.max(0, Math.min(pageCount, page - pageRange.start));
        setBulkProgress(mappingId, {
            total: pageCount,
            current: progressCurrent,
            message: `Kategori sayfası ${page} ${isInRange ? 'taranıyor' : 'geçiliyor'}`,
            detail: `Aralık: ${pageRange.start}-${pageRange.end}`,
        });

        let result;
        try {
            result = await apiPost('discover_urls', { site_id: siteId, mapping_id: mappingId, category_url: currentUrl, cover_lookup_limit: 0 });
        } catch (e) {
            errorMessage = 'Ağ bağlantısı hatası.';
            break;
        }

        if (!result.success) {
            errorMessage = result.error || 'Sayfa taranamadı.';
            break;
        }

        if (isInRange) {
            pagesInRangeFetched++;
            const pageItems = result.urls || [];
            const limitedItems = maxTopicsPerPage > 0 ? pageItems.slice(0, maxTopicsPerPage) : pageItems;
            limitedItems.forEach(item => {
                const topic = normalizeDiscoveredTopic(item, topics.length);
                if (topic.url && !seen.has(topic.url)) {
                    seen.add(topic.url);
                    topics.push({ ...topic, page });
                }
            });
        }

        setBulkProgress(mappingId, {
            total: pageCount,
            current: Math.max(0, Math.min(pageCount, page - pageRange.start + 1)),
            message: `Kategori sayfası ${page} tamamlandı`,
            detail: `Aralık: ${pageRange.start}-${pageRange.end}`,
        });

        if (!result.next_url || result.next_url === currentUrl || page === pageRange.end) break;
        currentUrl = result.next_url;
    }

    bulkTopicStates[mappingId] = {
        siteId,
        localCatId,
        topics,
        pageRange,
        pageCount: pagesInRangeFetched,
    };

    list.innerHTML = `
        <div id="bulk-progress-${mappingId}">${renderBulkProgress({ total: pageCount, current: pagesInRangeFetched, message: errorMessage || 'Listeleme tamamlandı', detail: `${pageRange.start}-${pageRange.end} aralığında ${topics.length} konu bulundu` })}</div>
        ${errorMessage ? `<div class="ui-admin-alert ui-admin-alert-error">${escapeHtml(errorMessage)}</div>` : ''}
        ${renderBulkActions(mappingId, topics.length, pageRange)}
        <div class="mapping-topic-grid">${topics.map((item, i) => renderBulkTopicCard(item, i, siteId, localCatId, mappingId)).join('')}</div>
    `;
    applyScraperPresentation(list);
}

async function transferBulkTopic(topic, siteId, mappingId, categoryId) {
    const result = await apiPost('scrape_single', { site_id: siteId, mapping_id: mappingId, url: topic.url });
    if (result.warning) scraperToast(result.warning, 'warning');
    if (!result.success || result.skipped || result.topic_url) return result;
    if (!result.import_id) return { success: false, error: 'Aktarım kaydı oluşturulamadı.' };

    return apiPost('publish_import', {
        import_id: result.import_id,
        category_id: categoryId,
        publish_status: result.data?.site_defaults?.status || (typeof botDefaultStatus !== 'undefined' ? botDefaultStatus : 'published'),
    });
}

async function scrapeBulkTopics(mappingId) {
    const state = bulkTopicStates[mappingId];
    if (!state || !state.topics || !state.topics.length) {
        scraperToast('Çekilecek konu bulunamadı. Önce listeleme yapın.', 'error');
        return;
    }
    if (!state.localCatId) {
        scraperToast('Yerel kategori bulunamadı. Eşleşmede kategori seçin.', 'error');
        return;
    }

    const selectedTopics = getSelectedBulkTopics(mappingId, state.topics);
    if (!selectedTopics.length) {
        scraperToast('Çekilecek konu seçin.', 'error');
        return;
    }

    warnAboutSelectedImportedTopics(`[data-bulk-topic-checkbox="${mappingId}"]`);

    let success = 0;
    let failed = 0;
    let skipped = 0;
    let stopped = false;
    const total = selectedTopics.length;
    const actionButton = document.querySelector(`[data-scraper-action="scrape-bulk"][data-mapping-id="${mappingId}"]`);
    const actionButtonState = actionButton && window.adminAsync ? window.adminAsync.setButtonLoading(actionButton, {
        loadingHtml: '<i class="bi bi-hourglass-split"></i> Çekiliyor...'
    }) : null;

    for (let i = 0; i < selectedTopics.length; i++) {
        const topic = selectedTopics[i];
        setBulkProgress(mappingId, {
            total,
            current: i,
            success,
            failed,
            message: `Kategori sayfası ${topic.page || '-'}: ${topic.title || topic.url} çekiliyor`,
            detail: state.pageRange ? `Aralık: ${state.pageRange.start}-${state.pageRange.end}` : '',
        });

        const result = await transferBulkTopic(topic, state.siteId, mappingId, state.localCatId).catch(normalizeApiError);
        if (result.skipped) {
            skipped++;
        } else if (result.success) {
            success++;
        } else {
            failed++;
            stopped = typeof botBulkContinueOnError !== 'undefined' && botBulkContinueOnError !== '1';
        }

        setBulkProgress(mappingId, {
            total,
            current: i + 1,
            success,
            failed,
            message: stopped ? 'Toplu çekim durdu' : `${i + 1}/${total} içerik işlendi`,
            detail: result.error || `${success} aktarıldı, ${skipped} atlandı, ${failed} hatalı`,
        });
        if (stopped) break;
    }

    if (window.adminAsync) window.adminAsync.restoreButton(actionButtonState);
    scraperToast(`Toplu çekim ${stopped ? 'durdu' : 'tamamlandı'}. ${success} aktarıldı, ${skipped} atlandı, ${failed} hatalı.`, failed ? 'warning' : 'success');
}

/* ── All Categories Scrape Operations ── */
let allCategoriesTopicState = {
    topics: [],
    pageRange: null,
    totalMappings: 0,
    mappingResults: [],
};
let allCategoriesScanController = null;
let allCategoriesScanRunId = 0;

function normalizeScraperPageRange(startValue, endValue) {
    const parsePage = (value, fallback) => {
        const parsed = parseInt(value, 10);
        const safeValue = Number.isFinite(parsed) ? parsed : fallback;
        return Math.max(1, Math.min(999, safeValue));
    };
    const parsedStart = parsePage(startValue, 1);
    const parsedEnd = parsePage(endValue, parsedStart);
    const start = Math.min(parsedStart, parsedEnd);
    const end = Math.max(parsedStart, parsedEnd);

    return { start, end, total: end - start + 1 };
}

function createAllCategoryScanResult(mapping, pageRange) {
    return {
        mappingId: parseInt(mapping.id, 10) || 0,
        siteId: parseInt(mapping.bot_site_id, 10) || 0,
        siteName: mapping.site_name || 'Site',
        localCategoryName: mapping.local_category_name || 'Kategori',
        localParentCategoryName: mapping.local_parent_category_name || '',
        requestedStart: pageRange.start,
        requestedEnd: pageRange.end,
        pagesScanned: 0,
        lastFetchedPage: 0,
        foundCount: 0,
        importedCount: 0,
        availableCount: 0,
        addedCount: 0,
        repeatedCount: 0,
        error: '',
        endedEarly: false,
        rangeUnreachable: false,
    };
}

function getAllCategoryTotals(mappingResults) {
    return (mappingResults || []).reduce((totals, result) => {
        totals.found += result.foundCount;
        totals.imported += result.importedCount;
        totals.available += result.availableCount;
        totals.added += result.addedCount;
        totals.repeated += result.repeatedCount;
        totals.errors += result.error ? 1 : 0;
        totals.pagesScanned += result.pagesScanned;
        return totals;
    }, {
        found: 0,
        imported: 0,
        available: 0,
        added: 0,
        repeated: 0,
        errors: 0,
        pagesScanned: 0,
    });
}

function renderAllCategoriesEmptyState(options = {}) {
    return window.adminEmptyState.render(Object.assign({
        icon: 'bi-inbox',
        title: 'İçerik bulunamadı',
        description: 'Seçilen ölçütlere uygun içerik bulunamadı.'
    }, options));
}

function getAllCategoryResultStatus(result) {
    if (result.error) {
        return { tone: 'danger', icon: 'bi-exclamation-triangle', label: 'Tarama hatası' };
    }
    if (result.rangeUnreachable) {
        return { tone: 'warning', icon: 'bi-signpost-split', label: 'Aralığa ulaşılamadı' };
    }
    if (result.addedCount > 0) {
        return { tone: 'success', icon: 'bi-check-circle', label: `${result.addedCount} yeni içerik` };
    }
    if (result.availableCount > 0 && result.repeatedCount === result.availableCount) {
        return { tone: 'info', icon: 'bi-intersect', label: 'Karma listede mevcut' };
    }
    if (result.importedCount > 0) {
        return { tone: 'secondary', icon: 'bi-clock-history', label: `${result.importedCount} daha önce çekilmiş` };
    }
    return { tone: 'secondary', icon: 'bi-inbox', label: 'İçerik yok' };
}

function renderAllCategoryResults(mappingResults, pageRange) {
    if (!mappingResults.length || !pageRange) return '';

    const rows = mappingResults.map(result => {
        const status = getAllCategoryResultStatus(result);
        const categoryName = `${result.localParentCategoryName ? result.localParentCategoryName + ' / ' : ''}${result.localCategoryName}`;
        const pageLabel = `${result.pagesScanned}/${pageRange.total} hedef sayfa`;
        let detail = pageLabel;
        if (result.error) {
            detail = result.error;
        } else if (result.rangeUnreachable) {
            detail = `Kategori ${result.lastFetchedPage || 1}. sayfada sona erdi; ${pageRange.start}. sayfaya ulaşılamadı.`;
        } else if (result.endedEarly) {
            detail = `${pageLabel} tarandı; kategori ${result.lastFetchedPage}. sayfada sona erdi.`;
        }

        return `
            <div class="scraper-category-result-row">
                <div class="scraper-category-result-copy">
                    <strong>${escapeHtml(categoryName)}</strong>
                    <span>${escapeHtml(result.siteName)} · ${escapeHtml(detail)}</span>
                </div>
                <div class="scraper-category-result-badges">
                    <span class="admin-badge admin-badge-${status.tone}"><i class="bi ${status.icon}"></i>${escapeHtml(status.label)}</span>
                    ${result.error && result.addedCount > 0 ? `<span class="admin-badge admin-badge-success">${result.addedCount} yeni içerik</span>` : ''}
                    ${result.importedCount > 0 && (result.addedCount > 0 || result.error || result.rangeUnreachable) ? `<span class="admin-badge admin-badge-secondary">${result.importedCount} çekilmiş</span>` : ''}
                    ${result.repeatedCount > 0 ? `<span class="admin-badge admin-badge-info">${result.repeatedCount} tekrar</span>` : ''}
                </div>
            </div>
        `;
    }).join('');

    return `
        <section class="scraper-category-results" aria-label="Hedef kategori tarama sonuçları">
            <div class="scraper-category-results-head">
                <div>
                    <strong>Hedef Kategori Sonuçları</strong>
                    <span>Her hedef kategoride ${pageRange.start}-${pageRange.end}. sayfalar</span>
                </div>
                <span class="admin-badge admin-badge-info"><i class="bi bi-layers"></i>${mappingResults.length} kategori</span>
            </div>
            <div class="scraper-category-results-list">${rows}</div>
        </section>
    `;
}

async function listAllCategoriesTopics() {
    const list = document.getElementById('all-categories-list-content');
    const loading = document.getElementById('all-categories-list-loading');
    const startInput = document.getElementById('scrape-all-page-start');
    const endInput = document.getElementById('scrape-all-page-end');
    const siteFilterSelect = document.getElementById('scrape-all-site-filter');

    if (!list || !loading) {
        scraperToast('Tüm kategoriler listeleme alanı bulunamadı.', 'error');
        return;
    }

    if (allCategoriesScanController) {
        allCategoriesScanController.abort();
    }
    const runId = ++allCategoriesScanRunId;
    const controller = typeof AbortController === 'function' ? new AbortController() : null;
    const requestOptions = controller ? { signal: controller.signal } : {};
    const isCurrentRun = () => runId === allCategoriesScanRunId && !controller?.signal.aborted;
    allCategoriesScanController = controller;

    const pageRange = normalizeScraperPageRange(startInput?.value, endInput?.value);
    const { start, end } = pageRange;
    const filterSiteId = parseInt(siteFilterSelect?.value || '0', 10) || 0;

    if (startInput) startInput.value = String(start);
    if (endInput) endInput.value = String(end);

    const availableMappings = typeof allMappings !== 'undefined' && Array.isArray(allMappings) ? allMappings : [];
    const activeMappings = availableMappings.filter(m => {
        if (filterSiteId > 0 && parseInt(m.bot_site_id, 10) !== filterSiteId) {
            return false;
        }
        return !!m.remote_category_url;
    });

    if (activeMappings.length === 0) {
        if (!isCurrentRun()) return;
        scraperHide(loading);
        scraperToast('Taranacak aktif kategori eşleşmesi bulunamadı.', 'warning');
        list.innerHTML = renderAllCategoriesEmptyState({
            tone: 'warning',
            icon: 'bi-diagram-2',
            title: 'Taranacak hedef kategori bulunamadı',
            description: 'Karma içerik çekmek için önce Eşlemeler sekmesinden aktif bir kategori eşlemesi ekleyin.',
        });
        allCategoriesScanController = null;
        return;
    }

    scraperShow(loading);
    list.innerHTML = '';

    const allTopics = [];
    const seenUrls = new Set();
    const mappingResults = [];

    for (let mIndex = 0; mIndex < activeMappings.length; mIndex++) {
        if (!isCurrentRun()) return;
        const mapping = activeMappings[mIndex];
        const mappingResult = createAllCategoryScanResult(mapping, pageRange);
        const mappingSeenUrls = new Set();
        let currentUrl = mapping.remote_category_url;

        loading.innerHTML = `<i class="bi bi-hourglass-split"></i> <strong>Kategori taranıyor (${mIndex + 1} / ${activeMappings.length}):</strong> ${escapeHtml(mapping.site_name)} - ${escapeHtml(mapping.local_category_name || 'Kategori')} · Hedef sayfalar: ${start}-${end} (Yeni konu: ${allTopics.length})...`;

        for (let page = 1; page <= end; page++) {
            if (!isCurrentRun()) return;
            const isInRange = page >= start;
            if (!currentUrl) break;

            let result;
            try {
                result = await apiPost('discover_urls', {
                    site_id: mapping.bot_site_id,
                    mapping_id: mapping.id,
                    category_url: currentUrl,
                    cover_lookup_limit: 0
                }, requestOptions);
            } catch (e) {
                if (!isCurrentRun()) return;
                console.error('Discover error for mapping', mapping.id, e);
                mappingResult.error = 'Ağ bağlantısı hatası.';
                break;
            }

            if (!isCurrentRun()) return;

            if (result && result.success && Array.isArray(result.urls)) {
                mappingResult.lastFetchedPage = page;
                if (isInRange) {
                    mappingResult.pagesScanned++;
                    result.urls.forEach(item => {
                        const topic = normalizeDiscoveredTopic(item, allTopics.length);
                        if (!topic.url || mappingSeenUrls.has(topic.url)) {
                            return;
                        }
                        mappingSeenUrls.add(topic.url);
                        mappingResult.foundCount++;
                        if (topic.alreadyImported) {
                            mappingResult.importedCount++;
                            return;
                        }
                        mappingResult.availableCount++;
                        if (seenUrls.has(topic.url)) {
                            mappingResult.repeatedCount++;
                            return;
                        }
                        seenUrls.add(topic.url);
                        mappingResult.addedCount++;
                        allTopics.push({
                            ...topic,
                            page,
                            mappingId: mapping.id,
                            siteId: mapping.bot_site_id,
                            siteName: mapping.site_name,
                            localCatId: mapping.local_category_id,
                            localCategoryName: mapping.local_category_name,
                            localParentCategoryName: mapping.local_parent_category_name,
                            gameCode: mapping.game_code,
                            gameTone: mapping.game_tone,
                            gameIcon: mapping.game_icon,
                        });
                    });
                }
                if (!result.next_url) {
                    mappingResult.endedEarly = page < end;
                    break;
                }
                if (result.next_url === currentUrl && page < end) {
                    mappingResult.error = 'Sonraki sayfa bağlantısı ilerlemiyor.';
                    break;
                }
                currentUrl = result.next_url;
            } else {
                mappingResult.error = result?.error || 'Kategori sayfası taranamadı.';
                break;
            }
        }

        mappingResult.rangeUnreachable = !mappingResult.error && mappingResult.lastFetchedPage < start;
        mappingResults.push(mappingResult);
    }

    if (!isCurrentRun()) return;
    scraperHide(loading);

    allCategoriesTopicState = {
        topics: allTopics,
        pageRange,
        totalMappings: activeMappings.length,
        mappingResults,
    };

    renderAllCategoriesTopicList();
    if (runId === allCategoriesScanRunId) {
        allCategoriesScanController = null;
    }
}

function renderAllCategoriesTopicList() {
    const list = document.getElementById('all-categories-list-content');
    if (!list) return;

    const topics = allCategoriesTopicState.topics || [];
    const pageRange = allCategoriesTopicState.pageRange;
    const mappingResults = allCategoriesTopicState.mappingResults || [];
    const totals = getAllCategoryTotals(mappingResults);
    const total = topics.length;
    const resultSummary = renderAllCategoryResults(mappingResults, pageRange);

    if (total === 0) {
        const allFailed = mappingResults.length > 0
            && mappingResults.every(result => result.error && result.pagesScanned === 0);
        let emptyOptions;
        if (allFailed) {
            emptyOptions = {
                tone: 'warning',
                icon: 'bi-exclamation-triangle',
                title: 'Kategori taraması tamamlanamadı',
                description: 'Seçilen hedef kategori sayfalarının hiçbiri taranamadı. Kategori sonuçlarındaki hata bilgilerini kontrol edin.',
            };
        } else if (totals.imported > 0) {
            emptyOptions = {
                tone: 'success',
                icon: 'bi-check2-circle',
                title: 'Çekilecek yeni içerik kalmadı',
                description: `Seçilen hedef kategori sayfalarında bulunan ${totals.imported} içerik daha önce çekilmiş.`,
            };
        } else {
            emptyOptions = {
                tone: 'info',
                icon: 'bi-inbox',
                title: 'Seçilen sayfalarda içerik bulunamadı',
                description: 'Hedef kategorilerin seçilen sayfa aralığında çekilebilecek bir konu bulunamadı.',
            };
        }

        emptyOptions.meta = [
            { icon: 'bi-file-earmark-text', label: `Hedef aralık: ${pageRange?.start || 1}-${pageRange?.end || 1}` },
            { icon: 'bi-diagram-3', label: `${mappingResults.length} kategori` },
            { icon: 'bi-clock-history', label: `${totals.imported} daha önce çekilmiş` },
        ];
        list.innerHTML = `
            ${resultSummary}
            ${renderAllCategoriesEmptyState(emptyOptions)}
        `;
        applyScraperPresentation(list);
        return;
    }

    const defaultSelected = typeof botBulkDefaultSelected === 'undefined' || botBulkDefaultSelected === '1';
    const selectAllChecked = defaultSelected ? 'checked' : '';
    const clearAllChecked = defaultSelected ? '' : 'checked';

    list.innerHTML = `
        ${resultSummary}
        <div id="all-scrape-progress" class="mb-3">${renderBulkProgress({
            total,
            current: total,
            unitLabel: 'konu',
            showOutcomeCounts: false,
            message: 'Tüm kategorilerden yeni konular karma listelendi',
            detail: `Her hedef kategoride ${pageRange.start}-${pageRange.end}. sayfalar · ${total} yeni, ${totals.imported} daha önce çekilmiş, ${totals.errors} hatalı kategori.`
        })}</div>

        <div class="bulk-actions mb-3">
            <div>
                <strong>${total} Yeni Konu Listelendi</strong>
                <span>Her hedef kategorinin ${pageRange.start}-${pageRange.end}. sayfalarından çekilmeye hazır içerikler</span>
            </div>
            <div class="bulk-action-controls">
                <label class="bulk-action-check">
                    <input type="checkbox" id="scrape-all-select-all" data-scraper-action="toggle-all-topics-selection" data-select-state="true" ${selectAllChecked}>
                    <span>Tümünü seç</span>
                </label>
                <label class="bulk-action-check">
                    <input type="checkbox" id="scrape-all-clear-all" data-scraper-action="toggle-all-topics-selection" data-select-state="false" ${clearAllChecked}>
                    <span>Tümünü kaldır</span>
                </label>
                <button type="button" class="ui-admin-btn ui-admin-btn-primary" data-scraper-action="scrape-all-selected-topics">
                    <i class="bi bi-cloud-download"></i> Seçilen Tüm Konuları Çek
                </button>
            </div>
        </div>

        <div class="mapping-topic-grid">
            ${topics.map((item, index) => renderAllCategoryTopicCard(item, index)).join('')}
        </div>
    `;
    applyScraperPresentation(list);
}

function renderAllCategoryTopicCard(topic, index) {
    const safeUrl = escapeHtml(topic.url);
    const safeTitle = escapeHtml(topic.title);
    const safeImage = escapeHtml(getScraperImageUrl(topic.image));
    const displayUrl = escapeHtml(getDisplayUrl(topic.url));
    const importedClass = topic.alreadyImported ? ' is-imported' : '';
    const importedInfo = renderImportedWarning(topic);

    const isChecked = typeof botBulkDefaultSelected === 'undefined' || botBulkDefaultSelected === '1';
    const checked = isChecked ? 'checked' : '';

    const gameTone = escapeHtml(topic.gameTone || 'generic');
    const gameIcon = escapeHtml(topic.gameIcon || 'bi-controller');
    const gameCode = escapeHtml(topic.gameCode || 'MOD');
    const siteName = escapeHtml(topic.siteName || 'Site');
    const localCatName = escapeHtml((topic.localParentCategoryName ? topic.localParentCategoryName + ' / ' : '') + (topic.localCategoryName || 'Kategori'));

    const imageLoading = index < 6 ? 'eager' : 'lazy';
    const imagePriority = index < 4 ? ' fetchpriority="high"' : '';
    const thumbHtml = safeImage
        ? `<img src="${safeImage}" alt="${safeTitle}" width="300" height="150" loading="${imageLoading}" decoding="async"${imagePriority} referrerpolicy="no-referrer" data-remove-on-error>`
        : '<div class="mapping-topic-thumb-placeholder"><i class="bi bi-image"></i></div>';

    return `
        <article class="mapping-topic-card${importedClass}" id="all-topic-card-${index}">
            <a class="mapping-topic-thumb" href="${safeUrl}" target="_blank" rel="noopener">
                ${thumbHtml}
                <span class="scraper-game-badge scraper-game-badge-${gameTone}">
                    <i class="bi ${gameIcon}"></i> ${gameCode}
                </span>
            </a>
            <div class="mapping-topic-body">
                <div class="mb-1 d-flex flex-wrap gap-1 align-items-center" style="font-size:0.75rem;">
                    <span class="admin-badge admin-badge-secondary"><i class="bi bi-globe2"></i> ${siteName}</span>
                    <span class="admin-badge admin-badge-info"><i class="bi bi-folder2"></i> ${localCatName}</span>
                </div>
                ${importedInfo}
                <label class="bulk-topic-select">
                    <input type="checkbox" data-all-topic-checkbox="1" data-topic-index="${index}" data-imported="${topic.alreadyImported ? '1' : '0'}" value="${safeUrl}" ${checked}>
                    <span>Seçili</span>
                </label>
                <h6 title="${safeTitle}">${safeTitle}</h6>
                <a class="mapping-topic-url" href="${safeUrl}" target="_blank" rel="noopener">${displayUrl}</a>
                <button type="button" class="ui-admin-btn ui-admin-btn-sm ui-admin-btn-primary mapping-topic-action" data-scraper-action="preview-topic" data-url="${safeUrl}" data-site-id="${topic.siteId}" data-local-cat-id="${topic.localCatId}" data-mapping-id="${topic.mappingId}">
                    <i class="bi bi-cloud-download"></i> Önizle & Çek
                </button>
            </div>
        </article>
    `;
}

function setAllTopicsSelection(selected) {
    document.querySelectorAll('[data-all-topic-checkbox="1"]').forEach(item => {
        item.checked = selected;
    });
    const selectAll = document.getElementById('scrape-all-select-all');
    const clearAll = document.getElementById('scrape-all-clear-all');
    if (selectAll) selectAll.checked = selected;
    if (clearAll) clearAll.checked = !selected;
}

function updateAllTopicsSelectionControls() {
    const checkboxes = Array.from(document.querySelectorAll('[data-all-topic-checkbox="1"]'));
    const selectAll = document.getElementById('scrape-all-select-all');
    const clearAll = document.getElementById('scrape-all-clear-all');
    if (!checkboxes.length || !selectAll || !clearAll) return;

    const checkedCount = checkboxes.filter(item => item.checked).length;
    selectAll.checked = checkedCount === checkboxes.length;
    clearAll.checked = checkedCount === 0;
}

async function scrapeAllSelectedTopics() {
    const topics = allCategoriesTopicState.topics || [];
    const checkedInputs = Array.from(document.querySelectorAll('[data-all-topic-checkbox="1"]:checked'));
    if (!checkedInputs.length) {
        scraperToast('Lütfen çekilecek konu seçin.', 'error');
        return;
    }

    const selectedTopics = checkedInputs.map(cb => {
        const idx = parseInt(cb.getAttribute('data-topic-index'), 10);
        return { index: idx, topic: topics[idx] };
    }).filter(item => item.topic);

    if (!selectedTopics.length) return;

    warnAboutSelectedImportedTopics('[data-all-topic-checkbox="1"]');

    let success = 0;
    let failed = 0;
    let skipped = 0;
    let stopped = false;
    const total = selectedTopics.length;

    const actionButton = document.querySelector('[data-scraper-action="scrape-all-selected-topics"]');
    const actionButtonState = actionButton && window.adminAsync ? window.adminAsync.setButtonLoading(actionButton, {
        loadingHtml: '<i class="bi bi-hourglass-split"></i> Çekiliyor...'
    }) : null;

    const progressEl = document.getElementById('all-scrape-progress');

    for (let i = 0; i < selectedTopics.length; i++) {
        const { index, topic } = selectedTopics[i];
        const cardEl = document.getElementById(`all-topic-card-${index}`);

        if (progressEl) {
            progressEl.innerHTML = renderBulkProgress({
                total,
                current: i,
                success,
                failed,
                message: `${i + 1}/${total}: ${topic.title || topic.url} çekiliyor...`,
                detail: `Site: ${topic.siteName} | Kategori: ${topic.localCategoryName}`,
            });
        }

        const result = await transferBulkTopic(topic, topic.siteId, topic.mappingId, topic.localCatId).catch(normalizeApiError);
        if (result.skipped) {
            skipped++;
            cardEl?.classList.add('is-imported');
        } else if (result.success) {
            success++;
            if (cardEl) {
                cardEl.classList.add('is-imported');
                const body = cardEl.querySelector('.mapping-topic-body');
                if (body && !cardEl.querySelector('.admin-badge-success')) {
                    body.insertAdjacentHTML('afterbegin', '<span class="admin-badge admin-badge-success mb-1"><i class="bi bi-check-circle"></i> Çekildi</span>');
                }
            }
        } else {
            failed++;
            stopped = typeof botBulkContinueOnError !== 'undefined' && botBulkContinueOnError !== '1';
        }

        if (progressEl) {
            progressEl.innerHTML = renderBulkProgress({
                total,
                current: i + 1,
                success,
                failed,
                message: stopped ? 'Toplu çekim durdu' : `${i + 1}/${total} konu işlendi`,
                detail: result.error || `${success} aktarıldı, ${skipped} atlandı, ${failed} hatalı`,
            });
        }
        if (stopped) break;
    }

    if (window.adminAsync) window.adminAsync.restoreButton(actionButtonState);
    scraperToast(`Tüm kategorilerden çekim ${stopped ? 'durdu' : 'tamamlandı'}. ${success} aktarıldı, ${skipped} atlandı, ${failed} hatalı.`, failed ? 'warning' : 'success');
}

function previewAndScrapeTopic(btnEl, url, siteId, localCatId, mappingId = 0) {
    const buttonState = window.adminAsync ? window.adminAsync.setButtonLoading(btnEl, {
        loadingHtml: '<i class="bi bi-hourglass-split"></i> Çekiliyor...'
    }) : null;

    scraperToast('İçerik çekiliyor, lütfen bekleyin...', 'info');
    apiPost('preview_url', { site_id: siteId, mapping_id: mappingId, url: url }).then(r => {
        if (window.adminAsync) window.adminAsync.restoreButton(buttonState);
        if (r.success) {
            const defaults = ensurePreviewSiteDefaults(r.data);
            if (localCatId) defaults.category_id = localCatId;
            r.data.duplicate_warning = r.warning || '';
            showPreviewPopup(r.data);
            scraperToast('Önizleme hazır!', 'success');
        } else {
            scraperToast(r.error || 'İçerik çekilemedi', 'error');
        }
    }).catch((error) => {
        window.__lastPreviewRequestError = error;
        console.error('Preview request failed', error);
        if (window.adminAsync) window.adminAsync.restoreButton(buttonState);
        scraperToast(error?.message || 'Bağlantı hatası oluştu', 'error');
    });
}

function showPreviewTransferStatus(message = '', isError = false) {
    const status = document.getElementById('previewTransferStatus');
    status.textContent = message;
    status.classList.toggle('is-error', isError);
    status.hidden = !message;
}

async function publishImport(button) {
    if (button.disabled) return;
    const importId = document.getElementById('publish_import_id')?.value;
    const categoryId = getPreviewPublishCategoryId();
    const status = document.getElementById('prevPublishStatus').value;
    const preview = pendingImportData;

    if (!importId && !preview) {
        showPreviewTransferStatus('Aktarılacak içerik bulunamadı.', true);
        return;
    }
    if (!categoryId) {
        showPreviewTransferStatus('İçeriği aktarmak için bir hedef kategori seçin.', true);
        document.getElementById('prevCategoryEdit').focus();
        return;
    }

    // Capture edited fields
    const editedTitle = document.getElementById('prevTitleEdit').value;
    const editedAuthorTopic = document.getElementById('prevAuthorTopicEdit').value;
    const editedTopicVersion = document.getElementById('prevTopicVersionEdit').value;
    const editedContent = getPreviewEditorHtml();

    const dlNames = document.querySelectorAll('#prevDownloadsContainer input.dl-name');
    const dlUrls = document.querySelectorAll('#prevDownloadsContainer input.dl-url');
    const editedDownloadsArr = [];
    dlNames.forEach((n, i) => {
        const u = dlUrls[i].value.trim();
        if (u) {
            editedDownloadsArr.push((n.value.trim() || 'Link') + '|' + u);
        }
    });
    const editedDownloads = editedDownloadsArr.join('\n');

    const edits = {
        title: editedTitle,
        author_topic: editedAuthorTopic,
        topic_version: editedTopicVersion,
        content: editedContent,
        download_links: editedDownloads,
    };
    const payload = { category_id: categoryId, publish_status: status };
    const action = importId ? 'publish_import' : 'save_and_publish_import';
    if (importId) {
        Object.assign(payload, edits, { import_id: importId });
    } else {
        payload.data = { ...preview, ...edits, translated_title: editedTitle, translated_content: editedContent };
    }

    showPreviewTransferStatus('İçerik aktarılıyor…');
    const result = await runScraperAsync(button, '<i class="bi bi-hourglass-split" aria-hidden="true"></i> Aktarılıyor…', () => apiPost(action, payload));
    if (preview !== pendingImportData) return;
    if (!result.success) {
        showPreviewTransferStatus(result.error || result.message || 'İçerik aktarılamadı.', true);
        return;
    }

    showPreviewTransferStatus(result.message || 'İçerik aktarıldı.');
    button.disabled = true;
    const btnGo = document.getElementById('btnGoToTopic');
    if (result.topic_url) {
        btnGo.href = result.topic_url;
        scraperShow(btnGo);
    } else {
        setTimeout(() => {
            if (preview === pendingImportData) location.reload();
        }, 800);
    }
}

function deleteImport(id) {
    apiPost('delete_import', { id }).then(r => {
        if (r.success) { scraperToast(r.message, 'success'); setTimeout(() => location.reload(), 600); }
        else scraperToast(r.error || 'Aktarım kaydı silinemedi.', 'error');
    });
}

/* ── Bot Settings ── */
function initScraperBotSettingsForm() {
const botForm = document.getElementById('botSettingsForm');
if (botForm) botForm.addEventListener('submit', e => {
    e.preventDefault();
    const fd = new FormData(botForm);
    const data = {};
    fd.forEach((v, k) => { if (k !== '_token') data[k] = v; });
    const submitButton = botForm.querySelector('button[type="submit"]');
    runScraperAsync(submitButton, '<i class="bi bi-hourglass-split"></i> Kaydediliyor...', () => apiPost('save_bot_settings', data)).then(r => {
        scraperToast(r.success ? r.message : (r.error || 'Hata'), r.success ? 'success' : 'error');
    });
});
}

function selectAllUrls(checked) {
    document.querySelectorAll('#discoveredUrls input[type="checkbox"]').forEach(c => c.checked = checked);
}

/* ── Bulk Import Operations ── */
function toggleAllImports(checked) {
    document.querySelectorAll('.import-checkbox').forEach(cb => cb.checked = checked);
    document.getElementById('selectAllImports').checked = checked;
    document.getElementById('selectAllImportsHeader').checked = checked;
    updateImportSelection();
}

function updateImportSelection() {
    const checkboxes = document.querySelectorAll('.import-checkbox');
    const checked = Array.from(checkboxes).filter(cb => cb.checked);
    const count = checked.length;
    
    document.getElementById('selectedImportsCount').textContent = count;
    document.getElementById('btnBulkPublish').disabled = count === 0;
    document.getElementById('btnBulkDelete').disabled = count === 0;
    
    const allChecked = count > 0 && count === checkboxes.length;
    const someChecked = count > 0 && count < checkboxes.length;
    
    document.getElementById('selectAllImports').checked = allChecked;
    document.getElementById('selectAllImportsHeader').checked = allChecked;
    document.getElementById('selectAllImports').indeterminate = someChecked;
    document.getElementById('selectAllImportsHeader').indeterminate = someChecked;
}

async function bulkPublishImports() {
    const checkboxes = document.querySelectorAll('.import-checkbox:checked');
    const ids = Array.from(checkboxes).map(cb => parseInt(cb.value));
    
    if (ids.length === 0) {
        scraperToast('Lütfen en az bir içerik seçin', 'warning');
        return;
    }
    
    const categoryId = parseInt(document.getElementById('bulkImportCategory').value);
    if (!categoryId) {
        scraperToast('Lütfen bir kategori seçin', 'warning');
        return;
    }

    const btn = document.getElementById('btnBulkPublish');
    const buttonState = window.adminAsync ? window.adminAsync.setButtonLoading(btn, {
        loadingHtml: '<i class="bi bi-hourglass-split"></i> Yayınlanıyor...'
    }) : null;
    
    let completed = 0;
    let failed = 0;
    
    const publishNext = (index) => {
        if (index >= ids.length) {
            if (window.adminAsync) window.adminAsync.restoreButton(buttonState);
            scraperToast(`Toplu yayınlama tamamlandı! Başarılı: ${completed}, Başarısız: ${failed}`, completed > 0 ? 'success' : 'error');
            setTimeout(() => location.reload(), 1500);
            return;
        }
        
        const importId = ids[index];
        btn.innerHTML = `<i class="bi bi-hourglass-split"></i> ${index + 1}/${ids.length} yayınlanıyor...`;
        
        apiPost('publish_import', { 
            import_id: importId, 
            category_id: categoryId,
            publish_status: botDefaultStatus || 'published'
        }).then(r => {
            if (r.success) {
                completed++;
            } else {
                failed++;
                console.error(`Import ${importId} failed:`, r.error);
            }
            publishNext(index + 1);
        }).catch(err => {
            failed++;
            console.error(`Import ${importId} error:`, err);
            publishNext(index + 1);
        });
    };
    
    publishNext(0);
}

async function bulkDeleteImports() {
    const checkboxes = document.querySelectorAll('.import-checkbox:checked');
    const ids = Array.from(checkboxes).map(cb => parseInt(cb.value));
    
    if (ids.length === 0) {
        scraperToast('Lütfen en az bir içerik seçin', 'warning');
        return;
    }

    const btn = document.getElementById('btnBulkDelete');
    const buttonState = window.adminAsync ? window.adminAsync.setButtonLoading(btn, {
        loadingHtml: '<i class="bi bi-hourglass-split"></i> Siliniyor...'
    }) : null;
    
    let completed = 0;
    let failed = 0;
    
    const deleteNext = (index) => {
        if (index >= ids.length) {
            if (window.adminAsync) window.adminAsync.restoreButton(buttonState);
            scraperToast(`Toplu silme tamamlandı! Başarılı: ${completed}, Başarısız: ${failed}`, completed > 0 ? 'success' : 'error');
            setTimeout(() => location.reload(), 1500);
            return;
        }
        
        const importId = ids[index];
        btn.innerHTML = `<i class="bi bi-hourglass-split"></i> ${index + 1}/${ids.length} siliniyor...`;
        
        apiPost('delete_import', { id: importId }).then(r => {
            if (r.success) {
                completed++;
            } else {
                failed++;
                console.error(`Import ${importId} failed:`, r.error);
            }
            deleteNext(index + 1);
        }).catch(err => {
            failed++;
            console.error(`Import ${importId} error:`, err);
            deleteNext(index + 1);
        });
    };
    
    deleteNext(0);
}

function initScraperDelegates() {
document.addEventListener('click', function(event) {
    const pageButton = event.target.closest('[data-mapping-page-button]');
    if (pageButton) {
        goMappingPage(pageButton.getAttribute('data-mapping-id'), pageButton.getAttribute('data-direction'));
        return;
    }

    const action = event.target.closest('[data-scraper-action]');
    if (!action) return;

    const actionName = action.getAttribute('data-scraper-action');
    if (actionName === 'preview-topic') {
        previewAndScrapeTopic(
            action,
            action.getAttribute('data-url') || '',
            parseInt(action.getAttribute('data-site-id'), 10) || 0,
            parseInt(action.getAttribute('data-local-cat-id'), 10) || 0,
            parseInt(action.getAttribute('data-mapping-id'), 10) || 0
        );
    } else if (actionName === 'scrape-bulk') {
        scrapeBulkTopics(action.getAttribute('data-mapping-id'));
    } else if (actionName === 'add-replace-rule') {
        addReplaceRuleRow();
    } else if (actionName === 'add-remove-text') {
        addRemoveTextRow();
    } else if (actionName === 'add-auto-tag') {
        addAutoTagRow();
    } else if (actionName === 'add-download-link-rule') {
        addDownloadLinkRuleRow();
    } else if (actionName === 'reset-site-form') {
        resetSiteForm();
    } else if (actionName === 'test-connection') {
        testConnection();
    } else if (actionName === 'test-translation') {
        testTranslation();
    } else if (actionName === 'edit-site') {
        editSite(action.getAttribute('data-site-id'));
    } else if (actionName === 'delete-site') {
        deleteSite(action.getAttribute('data-site-id'));
    } else if (actionName === 'list-mapping-topics') {
        listMappingTopics(
            action.getAttribute('data-mapping-id'),
            action.getAttribute('data-site-id'),
            action.getAttribute('data-category-url') || '',
            action.getAttribute('data-local-cat-id') || 0
        );
    } else if (actionName === 'delete-mapping') {
        deleteMapping(action.getAttribute('data-mapping-id'));
    } else if (actionName === 'hide-target') {
        const target = document.getElementById(action.getAttribute('data-target-id') || '');
        scraperHide(target);
    } else if (actionName === 'list-bulk-mapping-topics') {
        listBulkMappingTopics(
            action.getAttribute('data-mapping-id'),
            action.getAttribute('data-site-id'),
            action.getAttribute('data-category-url') || '',
            action.getAttribute('data-local-cat-id') || 0
        );
    } else if (actionName === 'filter-logs' && typeof window.filterLogs === 'function') {
        window.filterLogs(action.getAttribute('data-filter') || 'all');
    } else if (actionName === 'bulk-publish') {
        bulkPublishImports();
    } else if (actionName === 'bulk-delete') {
        bulkDeleteImports();
    } else if (actionName === 'preview-import') {
        previewImport(action.getAttribute('data-import-id'));
    } else if (actionName === 'delete-import') {
        deleteImport(action.getAttribute('data-import-id'));
    } else if (actionName === 'close-preview') {
        closePreview();
    } else if (actionName === 'add-prev-download') {
        addPrevDownloadRow();
    } else if (actionName === 'publish-import') {
        publishImport(action);
    } else if (actionName === 'list-all-categories-topics') {
        listAllCategoriesTopics();
    } else if (actionName === 'scrape-all-selected-topics') {
        scrapeAllSelectedTopics();
    } else if (actionName === 'toggle-all-topics-selection') {
        setAllTopicsSelection(action.getAttribute('data-select-state') === 'true');
    }
});

document.addEventListener('change', function(event) {
    const importSelectAll = event.target.closest('[data-import-select-all]');
    if (importSelectAll) {
        toggleAllImports(importSelectAll.checked);
        return;
    }

    if (event.target.closest('[data-import-checkbox]')) {
        updateImportSelection();
        return;
    }

    const bulkTopic = event.target.closest('[data-bulk-topic-checkbox]');
    if (bulkTopic) {
        updateBulkSelectionControls(bulkTopic.getAttribute('data-bulk-topic-checkbox'));
        return;
    }

    const allTopic = event.target.closest('[data-all-topic-checkbox]');
    if (allTopic) {
        updateAllTopicsSelectionControls();
        return;
    }

    const selectControl = event.target.closest('[data-bulk-select-control]');
    if (selectControl) {
        setBulkSelection(
            selectControl.getAttribute('data-bulk-select-control'),
            selectControl.getAttribute('data-select-state') === 'true'
        );
    }
});

document.addEventListener('error', function(event) {
    const target = event.target;
    if (target && target.matches && target.matches('[data-remove-on-error]')) {
        target.remove();
    }
}, true);
}

function initScraperPage() {
    initScraperTabsAndSiteForm();
    initScraperSiteRuleRows();
    document.querySelectorAll('[data-mappings-workspace]').forEach(initScraperMappingWorkspace);
    initScraperPreviewModalEvents();
    initScraperBotSettingsForm();
    initScraperDelegates();
    applyScraperPresentation(document);
}

window.adminPage.register('scraper', initScraperPage, {
    id: 'scraper-main',
    selector: '#adminScraperConfig'
});
