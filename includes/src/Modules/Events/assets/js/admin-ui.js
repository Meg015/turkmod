/**
 * Admin UI Interactive Elements
 * Table sorting, filtering, inline editing, modals
 */

(function() {
    'use strict';

    // Table Sorting
    function initTableSorting() {
        document.querySelectorAll('.admin-table th.sortable').forEach(header => {
            header.addEventListener('click', function() {
                const table = this.closest('.admin-table');
                const tbody = table.querySelector('tbody');
                const rows = Array.from(tbody.querySelectorAll('tr'));
                const columnIndex = Array.from(this.parentNode.children).indexOf(this);
                const isAsc = this.classList.contains('sort-asc');

                // Remove sort classes from all headers
                table.querySelectorAll('th').forEach(h => {
                    h.classList.remove('sort-asc', 'sort-desc');
                });

                // Sort rows
                rows.sort((a, b) => {
                    const aVal = a.children[columnIndex].textContent.trim();
                    const bVal = b.children[columnIndex].textContent.trim();

                    // Try numeric sort
                    const aNum = parseFloat(aVal);
                    const bNum = parseFloat(bVal);

                    if (!isNaN(aNum) && !isNaN(bNum)) {
                        return isAsc ? bNum - aNum : aNum - bNum;
                    }

                    // String sort
                    return isAsc ? bVal.localeCompare(aVal) : aVal.localeCompare(bVal);
                });

                // Update table
                rows.forEach(row => tbody.appendChild(row));
                this.classList.add(isAsc ? 'sort-desc' : 'sort-asc');
            });
        });
    }

    // Table Row Selection
    function initRowSelection() {
        const selectAllCheckbox = document.querySelector('.table-select-all');
        const rowCheckboxes = document.querySelectorAll('.table-checkbox');

        if (selectAllCheckbox) {
            selectAllCheckbox.addEventListener('change', function() {
                rowCheckboxes.forEach(checkbox => {
                    checkbox.checked = this.checked;
                    checkbox.closest('tr').classList.toggle('selected', this.checked);
                });
                updateBulkActions();
            });
        }

        rowCheckboxes.forEach(checkbox => {
            checkbox.addEventListener('change', function() {
                this.closest('tr').classList.toggle('selected', this.checked);
                updateBulkActions();
            });
        });
    }

    // Update Bulk Actions Display
    function updateBulkActions() {
        const selected = document.querySelectorAll('.table-checkbox:checked').length;
        const bulkActions = document.querySelector('.bulk-actions');

        if (bulkActions) {
            if (selected > 0) {
                bulkActions.style.display = 'flex';
                bulkActions.querySelector('.bulk-actions-count').textContent =
                    `${selected} öğe seçildi`;
            } else {
                bulkActions.style.display = 'none';
            }
        }
    }

    // Expandable Rows
    function initExpandableRows() {
        document.querySelectorAll('.table-row-expandable').forEach(row => {
            row.addEventListener('click', function(e) {
                if (e.target.closest('.table-action-btn')) return;

                const detailsRow = this.nextElementSibling;
                if (detailsRow && detailsRow.classList.contains('table-row-details')) {
                    this.classList.toggle('expanded');
                    detailsRow.classList.toggle('visible');
                }
            });
        });
    }

    // Inline Editing
    function initInlineEditing() {
        document.querySelectorAll('.table-cell-editable').forEach(cell => {
            cell.addEventListener('click', function(e) {
                if (this.classList.contains('editing')) return;

                const originalValue = this.textContent.trim();
                const input = document.createElement('input');
                input.type = 'text';
                input.value = originalValue;

                this.classList.add('editing');
                this.innerHTML = '';
                this.appendChild(input);
                input.focus();
                input.select();

                const saveEdit = () => {
                    this.classList.remove('editing');
                    this.textContent = input.value || originalValue;
                    // Trigger save event
                    this.dispatchEvent(new CustomEvent('edited', {
                        detail: { value: input.value }
                    }));
                };

                input.addEventListener('blur', saveEdit);
                input.addEventListener('keydown', (e) => {
                    if (e.key === 'Enter') saveEdit();
                    if (e.key === 'Escape') {
                        this.classList.remove('editing');
                        this.textContent = originalValue;
                    }
                });
            });
        });
    }

    // Modal Management
    window.showModal = function(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.classList.add('visible');
            document.body.style.overflow = 'hidden';
        }
    };

    window.closeModal = function(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.classList.remove('visible');
            document.body.style.overflow = '';
        }
    };

    // Close modal on overlay click
    document.addEventListener('click', function(e) {
        if (e.target.classList.contains('modal-overlay')) {
            e.target.classList.remove('visible');
            document.body.style.overflow = '';
        }
    });

    // Close modal on close button
    document.querySelectorAll('.modal-close-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const modal = this.closest('.modal-overlay');
            if (modal) {
                modal.classList.remove('visible');
                document.body.style.overflow = '';
            }
        });
    });

    // Tab Navigation
    function initTabs() {
        document.querySelectorAll('.tab-button').forEach(button => {
            button.addEventListener('click', function() {
                const tabGroup = this.closest('[data-tab-group]');
                if (!tabGroup) return;

                const tabName = this.getAttribute('data-tab');

                // Deactivate all tabs in group
                tabGroup.querySelectorAll('.tab-button').forEach(b => {
                    b.classList.remove('active');
                });
                tabGroup.querySelectorAll('.tab-content').forEach(c => {
                    c.classList.remove('active');
                });

                // Activate selected tab
                this.classList.add('active');
                const content = tabGroup.querySelector(`[data-tab-content="${tabName}"]`);
                if (content) {
                    content.classList.add('active');
                }
            });
        });
    }

    function shouldHandleEventsAdminTab(tab) {
        const href = tab.getAttribute('href');
        if (!href) return true;
        const normalizedHref = href.trim().toLowerCase();
        if (normalizedHref === '' || normalizedHref === '#') return true;
        if (normalizedHref.indexOf('javascript:') === 0) return true;
        if (href.charAt(0) === '#') return true;
        return false;
    }

    function activateEventsAdminTab(root, target) {
        if (!root || !target) return;

        root.querySelectorAll('[data-ui-events-tab]').forEach(button => {
            const active = button.getAttribute('data-ui-events-tab') === target;
            button.classList.toggle('is-active', active);
            button.setAttribute('aria-selected', active ? 'true' : 'false');
        });

        root.querySelectorAll('[data-ui-events-tab-panel]').forEach(panel => {
            const active = panel.getAttribute('data-ui-events-tab-panel') === target;
            panel.classList.toggle('is-active', active);
            panel.hidden = !active;
        });
    }

    function activateEventsAdminTabFromQuery(root) {
        let requestedTab = '';
        try {
            requestedTab = new URLSearchParams(window.location.search).get('tab') || '';
        } catch (error) {
            requestedTab = '';
        }
        if (!requestedTab) return;

        const requestedButton = Array.from(root.querySelectorAll('[data-ui-events-tab]')).find(button => {
            return button.getAttribute('data-ui-events-tab') === requestedTab;
        });
        if (requestedButton && shouldHandleEventsAdminTab(requestedButton)) {
            activateEventsAdminTab(root, requestedTab);
        }
    }

    function initEventsAdminTabs() {
        document.querySelectorAll('.ui-events-admin-page [data-ui-events-tabs-root]').forEach(root => {
            activateEventsAdminTabFromQuery(root);
        });

        document.addEventListener('click', function(event) {
            const tabButton = event.target.closest('.ui-events-admin-page [data-ui-events-tabs-root] [data-ui-events-tab]');
            if (!tabButton || !shouldHandleEventsAdminTab(tabButton)) return;

            const root = tabButton.closest('[data-ui-events-tabs-root]');
            if (!root) return;

            event.preventDefault();
            activateEventsAdminTab(root, tabButton.getAttribute('data-ui-events-tab'));
        });
    }

    function initEventsMasterModal(config) {
        document.querySelectorAll(config.rootSelector).forEach(root => {
            const boundKey = config.boundKey || 'eventsModalBound';
            if (root.dataset[boundKey] === 'true') return;
            root.dataset[boundKey] = 'true';

            const rows = Array.from(root.querySelectorAll(config.targetSelector));
            const panels = Array.from(root.querySelectorAll(config.panelSelector));
            const modal = root.querySelector(config.modalSelector);
            const closeButtons = modal ? Array.from(modal.querySelectorAll(config.closeSelector)) : [];
            let lastFocused = null;
            let dialog = null;

            const closeAdminModal = () => {
                if (!modal || modal.hidden) return;
                dialog?.close();
            };

            const activate = panelKey => {
                rows.forEach(row => {
                    row.classList.toggle('is-selected', row.getAttribute(config.targetAttr) === panelKey);
                });

                panels.forEach(panel => {
                    const active = panel.getAttribute(config.panelAttr) === panelKey;
                    panel.classList.toggle('is-active', active);
                    panel.hidden = !active;
                });

                const activePanel = panels.find(panel => panel.getAttribute(config.panelAttr) === panelKey);
                if (activePanel) {
                    activePanel.scrollTop = 0;
                    const activeBody = activePanel.querySelector('.ui-events-rule-detail-body');
                    if (activeBody) {
                        activeBody.scrollTop = 0;
                    }
                }

                if (modal) {
                    modal.scrollTop = 0;
                }
            };

            const open = panelKey => {
                activate(panelKey);
                if (!modal) return;

                trackEventsDirtyForm(panels.find(panel => panel.getAttribute(config.panelAttr) === panelKey));
                lastFocused = document.activeElement;
                dialog = window.adminModal.open(modal, {
                    initialFocus: config.initialFocus,
                    returnFocus: lastFocused,
                    onClose: () => {
                        if (lastFocused?.isConnected) lastFocused.focus({ preventScroll: true });
                    }
                });
                modal.querySelector(config.initialFocus)?.focus({ preventScroll: true });
            };

            const close = () => {
                closeAdminModal();
            };

            rows.forEach(row => {
                row.addEventListener('click', () => {
                    open(row.getAttribute(config.targetAttr));
                });
            });

            (config.openButtons || []).forEach(buttonConfig => {
                document.querySelectorAll(buttonConfig.selector).forEach(button => {
                    const buttonBoundKey = buttonConfig.boundKey || (boundKey + 'Button');
                    if (button.dataset[buttonBoundKey] === 'true') return;
                    button.dataset[buttonBoundKey] = 'true';
                    button.addEventListener('click', () => {
                        open(button.getAttribute(buttonConfig.attr) || buttonConfig.fallback || '');
                    });
                });
            });

            closeButtons.forEach(button => {
                button.addEventListener('click', close);
            });

            if (modal) {
                modal.addEventListener('keydown', event => {
                    if (event.key !== 'Escape') return;
                    event.preventDefault();
                    event.stopPropagation();
                    close();
                });
                modal.addEventListener('click', event => {
                    if (event.target !== modal) return;
                    event.stopImmediatePropagation();
                    close();
                });
            }
            const initial = config.initialAttr ? root.getAttribute(config.initialAttr) : '';
            if (initial) {
                activate(initial);
                if (config.openInitialAttr && root.getAttribute(config.openInitialAttr) === 'true') {
                    open(initial);
                }
                if (config.openOnHash && window.location.hash === config.openOnHash) {
                    open(initial);
                }
            }
        });
    }

    function initEventsRewardFilters() {
        const searchInput = document.getElementById('ui-events-rewards-search');
        const statusFilter = document.getElementById('ui-events-rewards-status-filter');
        const typeFilter = document.getElementById('ui-events-rewards-type-filter');
        if (!searchInput || !statusFilter || !typeFilter) return;
        if (searchInput.dataset.eventsRewardFiltersBound === 'true') return;
        searchInput.dataset.eventsRewardFiltersBound = 'true';

        const filterRows = () => {
            const searchTerm = searchInput.value.toLowerCase();
            const statusValue = statusFilter.value;
            const typeValue = typeFilter.value.toLowerCase();

            document.querySelectorAll('.ui-events-reward-row').forEach(row => {
                const textContent = row.textContent.toLowerCase();
                const rowStatus = (row.getAttribute('data-reward-status') || '').toLowerCase();
                const rowSource = (row.getAttribute('data-reward-source') || '').toLowerCase();
                let show = true;

                if (searchTerm && !textContent.includes(searchTerm)) {
                    show = false;
                }
                if (statusValue !== 'all' && rowStatus !== statusValue) {
                    show = false;
                }
                if (typeValue !== 'all' && rowSource !== typeValue) {
                    show = false;
                }

                row.classList.toggle('ui-events-admin-hidden', !show);
            });

            document.dispatchEvent(new CustomEvent('events:reward-filtered'));
        };

        searchInput.addEventListener('input', filterRows);
        statusFilter.addEventListener('change', filterRows);
        typeFilter.addEventListener('change', filterRows);
        filterRows();
    }

    function initEventsWheelHistoryTabs() {
        const root = document.querySelector('[data-ui-events-wheel-history-tabs]');
        if (!root || root.dataset.eventsWheelHistoryBound === 'true') return;
        root.dataset.eventsWheelHistoryBound = 'true';

        const buttons = Array.from(root.querySelectorAll('[data-ui-events-wheel-history-tab]'));
        const panels = Array.from(document.querySelectorAll('[data-ui-events-wheel-history-panel]'));

        const activatePanel = panelId => {
            buttons.forEach(button => {
                const active = button.getAttribute('data-ui-events-wheel-history-tab') === panelId;
                button.classList.toggle('ui-admin-btn-primary', active);
                button.classList.toggle('ui-admin-btn-outline', !active);
                button.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            panels.forEach(panel => {
                const active = panel.id === panelId;
                panel.hidden = !active;
                panel.classList.toggle('is-active', active);
            });
        };

        buttons.forEach(button => {
            button.addEventListener('click', () => {
                activatePanel(button.getAttribute('data-ui-events-wheel-history-tab'));
            });
        });
    }

    function initEventsSettingsTabs() {
        const form = document.querySelector('[data-ui-events-settings-form]');
        if (!form || form.dataset.eventsSettingsBound === 'true') return;
        form.dataset.eventsSettingsBound = 'true';

        const tablist = form.querySelector('.ui-events-settings-tabs');
        const tabs = Array.from(tablist.querySelectorAll('[role="tab"]'));
        const panels = Array.from(form.querySelectorAll('.ui-events-settings-panel'));
        const search = form.querySelector('[data-ui-events-settings-search]');
        const empty = form.querySelector('[data-ui-events-settings-empty-search]');
        const storageKey = 'ui-events-settings-active-tab';
        const normalize = value => value.trim().toLocaleLowerCase('tr-TR');
        const entries = panels.map(panel => ({
            panel,
            sections: Array.from(panel.querySelectorAll('[data-ui-events-settings-section]'), section => ({
                section,
                rows: Array.from(section.querySelectorAll('[data-ui-events-setting-row]'), row => ({
                    row,
                    text: normalize(row.dataset.uiEventsSettingText || '')
                }))
            }))
        }));
        let activeTab = tabs[0];

        const update = () => {
            const query = normalize(search.value);
            const searching = query !== '';
            let hasResults = false;
            tablist.hidden = searching;
            entries.forEach(({panel, sections}) => {
                let panelMatches = false;
                sections.forEach(({section, rows}) => {
                    let sectionMatches = false;
                    rows.forEach(({row, text}) => {
                        row.hidden = searching && !text.includes(query);
                        sectionMatches ||= !row.hidden;
                    });
                    section.hidden = searching && !sectionMatches;
                    panelMatches ||= sectionMatches;
                });
                panel.hidden = searching ? !panelMatches : panel.dataset.tab !== activeTab.dataset.tab;
                hasResults ||= panelMatches;
            });
            empty.hidden = !searching || hasResults;
        };

        const selectTab = (tab, focus = false) => {
            activeTab = tab;
            tabs.forEach(button => {
                const selected = button === tab;
                button.classList.toggle('active', selected);
                button.setAttribute('aria-selected', String(selected));
                button.tabIndex = selected ? 0 : -1;
            });
            if (focus) tab.focus();
            try {
                localStorage.setItem(storageKey, tab.dataset.tab);
            } catch (error) {}
            update();
        };

        tabs.forEach((tab, index) => {
            tab.addEventListener('click', () => selectTab(tab));
            tab.addEventListener('keydown', event => {
                const indexByKey = {
                    ArrowLeft: (index + tabs.length - 1) % tabs.length,
                    ArrowRight: (index + 1) % tabs.length,
                    Home: 0,
                    End: tabs.length - 1
                };
                if (!Object.hasOwn(indexByKey, event.key)) return;
                event.preventDefault();
                selectTab(tabs[indexByKey[event.key]], true);
            });
        });
        search.addEventListener('input', update);

        let savedTab = '';
        try {
            savedTab = localStorage.getItem(storageKey) || '';
        } catch (error) {}
        const invalidPanel = form.querySelector('[aria-invalid="true"]')?.closest('.ui-events-settings-panel');
        const requestedTab = invalidPanel?.dataset.tab || savedTab;
        selectTab(tabs.find(tab => tab.dataset.tab === requestedTab) || activeTab);
    }

    let eventsSettingsNumberFormatter = null;

    function formatEventsSettingsNumber(number) {
        if (!eventsSettingsNumberFormatter && typeof Intl !== 'undefined' && Intl.NumberFormat) {
            eventsSettingsNumberFormatter = new Intl.NumberFormat('tr-TR', {
                maximumFractionDigits: 2
            });
        }

        if (eventsSettingsNumberFormatter) {
            return eventsSettingsNumberFormatter.format(number);
        }

        return String(Math.round(number * 100) / 100);
    }

    function formatEventsSettingsDuration(seconds, zeroLabel) {
        let remaining = Math.max(0, Math.round(seconds));
        if (remaining === 0) {
            return zeroLabel || '0 sn';
        }

        const units = [
            ['gün', 86400],
            ['saat', 3600],
            ['dk', 60],
            ['sn', 1]
        ];
        const parts = [];
        units.forEach(([label, unitSeconds]) => {
            if (parts.length >= 2) return;
            const amount = Math.floor(remaining / unitSeconds);
            if (amount <= 0) return;
            parts.push(amount + ' ' + label);
            remaining %= unitSeconds;
        });

        return parts.join(' ');
    }

    function formatEventsSettingsDays(value, zeroLabel) {
        const days = Math.max(0, Math.round(value));
        if (days === 0) {
            return zeroLabel || '0 gün';
        }

        if (days >= 365) {
            const years = Math.floor(days / 365);
            const remainingDays = days % 365;
            return remainingDays > 0
                ? years + ' yıl ' + remainingDays + ' gün'
                : years + ' yıl';
        }

        if (days >= 7 && days % 7 === 0) {
            return Math.floor(days / 7) + ' hafta';
        }

        return days + ' gün';
    }

    function readableNumberFromInput(input) {
        const rawValue = String(input.value || '').trim().replace(',', '.');
        if (rawValue === '') {
            return input.dataset.uiEventsReadableZeroLabel || 'Değer girilmedi';
        }

        let number = Number(rawValue);
        if (!Number.isFinite(number)) {
            return 'Geçerli sayı girin';
        }

        const min = input.hasAttribute('min') ? Number(input.getAttribute('min')) : NaN;
        const max = input.hasAttribute('max') ? Number(input.getAttribute('max')) : NaN;
        if (Number.isFinite(min)) {
            number = Math.max(min, number);
        }
        if (Number.isFinite(max)) {
            number = Math.min(max, number);
        }

        const format = input.dataset.uiEventsReadableFormat || 'count';
        const zeroLabel = input.dataset.uiEventsReadableZeroLabel || '';
        const unit = input.dataset.uiEventsReadableUnit || '';
        const suffix = input.dataset.uiEventsReadableSuffix || '';

        if (number === 0 && zeroLabel !== '') {
            return zeroLabel;
        }

        if (format === 'duration_seconds') {
            return formatEventsSettingsDuration(number, zeroLabel || '0 sn');
        }
        if (format === 'duration_minutes') {
            return formatEventsSettingsDuration(number * 60, zeroLabel || '0 dk');
        }
        if (format === 'days') {
            return formatEventsSettingsDays(number, zeroLabel || '0 gün');
        }
        if (format === 'percent') {
            return '%' + formatEventsSettingsNumber(number) + (suffix ? ' ' + suffix : '');
        }
        if (format === 'level') {
            return formatEventsSettingsNumber(number) + '. seviye';
        }

        return (formatEventsSettingsNumber(number) + (unit ? ' ' + unit : '')).trim();
    }

    function initEventsSettingsReadableValues() {
        const inputs = Array.from(document.querySelectorAll('[data-ui-events-readable-input]'));
        if (inputs.length === 0) return;

        const updateInput = input => {
            const row = input.closest('[data-ui-events-setting-row], .ui-events-rule-field');
            const target = row ? row.querySelector('[data-ui-events-readable-value]') : null;
            if (target) {
                target.textContent = readableNumberFromInput(input);
            }
        };

        inputs.forEach(input => {
            if (input._eventsReadableValuesBound !== true) {
                input._eventsReadableValuesBound = true;
                input.addEventListener('input', () => updateInput(input));
                input.addEventListener('change', () => updateInput(input));
            }
            input.dataset.eventsReadableValuesBound = 'true';
            updateInput(input);
        });
    }

    function initEventsPageLocalUi() {
        initEventsRewardFilters();
        initEventsWheelHistoryTabs();
        initEventsSettingsTabs();
        initEventsSettingsReadableValues();
        initEventsPendingRewardBulkActions();

        initEventsMasterModal({
            rootSelector: '[data-ui-events-rule-master]',
            targetSelector: '[data-ui-events-rule-target]',
            targetAttr: 'data-ui-events-rule-target',
            panelSelector: '[data-ui-events-rule-panel]',
            panelAttr: 'data-ui-events-rule-panel',
            modalSelector: '[data-ui-events-rule-modal]',
            closeSelector: '[data-ui-events-rule-close]',
            initialFocus: '.ui-events-rule-detail-form.is-active [data-ui-events-rule-close]',
            boundKey: 'eventsRuleModalBound'
        });

        initEventsMasterModal({
            rootSelector: '[data-ui-events-wheel-master]',
            targetSelector: '[data-ui-events-wheel-target]',
            targetAttr: 'data-ui-events-wheel-target',
            panelSelector: '[data-ui-events-wheel-panel]',
            panelAttr: 'data-ui-events-wheel-panel',
            modalSelector: '[data-ui-events-wheel-modal]',
            closeSelector: '[data-ui-events-wheel-close]',
            initialFocus: '.ui-events-wheel-detail-form.is-active [data-ui-events-wheel-close]',
            initialAttr: 'data-ui-events-wheel-initial',
            openInitialAttr: 'data-ui-events-wheel-open-initial',
            boundKey: 'eventsWheelModalBound',
            openButtons: [
                { selector: '[data-ui-events-wheel-settings]', attr: 'data-ui-events-wheel-settings', fallback: 'settings' },
                { selector: '[data-ui-events-wheel-new]', attr: 'data-ui-events-wheel-new', fallback: 'new' }
            ]
        });

        initEventsMasterModal({
            rootSelector: '[data-ui-events-item-master]',
            targetSelector: '[data-ui-events-item-target]',
            targetAttr: 'data-ui-events-item-target',
            panelSelector: '[data-ui-events-item-panel]',
            panelAttr: 'data-ui-events-item-panel',
            modalSelector: '[data-ui-events-item-modal]',
            closeSelector: '[data-ui-events-item-close]',
            initialFocus: '.ui-events-item-detail-form.is-active [data-ui-events-item-close]',
            initialAttr: 'data-ui-events-item-initial',
            openOnHash: '#edit',
            boundKey: 'eventsItemModalBound',
            openButtons: [
                { selector: '[data-ui-events-item-new]', attr: 'data-ui-events-item-new', fallback: 'new' }
            ]
        });

        initEventsMasterModal({
            rootSelector: '[data-ui-events-task-master]',
            targetSelector: '[data-ui-events-task-target]',
            targetAttr: 'data-ui-events-task-target',
            panelSelector: '[data-ui-events-task-panel]',
            panelAttr: 'data-ui-events-task-panel',
            modalSelector: '[data-ui-events-task-modal]',
            closeSelector: '[data-ui-events-task-close]',
            initialFocus: '.ui-events-task-detail-form.is-active [data-ui-events-task-close]',
            initialAttr: 'data-ui-events-task-initial',
            boundKey: 'eventsTaskModalBound',
            openButtons: [
                { selector: '[data-ui-events-task-new]', attr: 'data-ui-events-task-new', fallback: 'new' }
            ]
        });

        initEventsMasterModal({
            rootSelector: '[data-ui-events-raffle-master]',
            targetSelector: '[data-ui-events-raffle-target]',
            targetAttr: 'data-ui-events-raffle-target',
            panelSelector: '[data-ui-events-raffle-panel]',
            panelAttr: 'data-ui-events-raffle-panel',
            modalSelector: '[data-ui-events-raffle-modal]',
            closeSelector: '[data-ui-events-raffle-close]',
            initialFocus: '.ui-events-raffle-detail-form.is-active [data-ui-events-raffle-close]',
            initialAttr: 'data-ui-events-raffle-initial',
            boundKey: 'eventsRaffleModalBound',
            openButtons: [
                { selector: '[data-ui-events-raffle-new]', attr: 'data-ui-events-raffle-new', fallback: 'new' }
            ]
        });
    }

    // Search/Filter
    function initSearch() {
        document.querySelectorAll('.search-bar-input').forEach(input => {
            input.addEventListener('input', function() {
                const query = this.value.toLowerCase();
                const table = this.closest('.table-container')?.querySelector('.admin-table');

                if (table) {
                    table.querySelectorAll('tbody tr').forEach(row => {
                        const text = row.textContent.toLowerCase();
                        row.style.display = text.includes(query) ? '' : 'none';
                    });
                }
            });
        });
    }

    function eventsToast(message, type = 'info', duration) {
        window.showToast(message, type, duration);
    }

    window.EventsToast = window.EventsToast || {};
    window.EventsToast.show = eventsToast;

    function formActionLabel(form) {
        const action = form.querySelector('input[name="_events_action"]')?.value || '';
        const labels = {
            save_config: 'Ayarlar kaydedildi.',
            save_reward: 'Ödül kaydedildi.',
            save_item: 'Ödül kaydedildi.',
            save_task: 'Görev kaydedildi.',
            save_raffle: 'Çekiliş kaydedildi.',
            manual_reward: 'Ödül işlemi tamamlandı.',
            apply_reward: 'Ödül teslim edildi.',
            cancel_reward: 'Ödül iptal edildi.'
        };

        return labels[action] || 'İşlem tamamlandı.';
    }

    function showFormInlineStatus(form, message, type) {
        if (!form) return;
        form.querySelectorAll(':scope > .ui-events-form-status').forEach(status => status.remove());
    }

    function formErrorFromHtml(html) {
        if (!html || typeof DOMParser === 'undefined') return '';
        const doc = new DOMParser().parseFromString(html, 'text/html');
        const error = doc.querySelector('.ui-events-error-list, .alert-danger, .form-error, .ui-events-field-error');
        return error ? error.textContent.trim().replace(/\s+/g, ' ') : '';
    }

    function setFormBusy(form, isBusy) {
        form.classList.toggle('is-ajax-loading', isBusy);
        form.querySelectorAll('button, input[type="submit"]').forEach(control => {
            if (isBusy) {
                control.dataset.eventsWasDisabled = control.disabled ? '1' : '0';
                control.disabled = true;
            } else if (control.dataset.eventsWasDisabled !== '1') {
                control.disabled = false;
            }
        });
    }

    function shouldAjaxSubmit(form) {
        if (!form || !form.closest('.ui-events-admin-page')) return false;
        if ((form.dataset.eventsAjax || '').toLowerCase() === 'off') return false;
        if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') return false;
        if ((form.enctype || '').toLowerCase() === 'multipart/form-data') return false;
        return Boolean(form.querySelector('input[name="_events_action"]'));
    }

    async function submitEventsAjaxForm(form, submitter) {
        const formData = new FormData(form);
        if (submitter && submitter.name && !formData.has(submitter.name)) {
            formData.append(submitter.name, submitter.value || '');
        }

        const url = submitter?.formAction || form.action || window.location.href;
        const method = (submitter?.formMethod || form.method || 'POST').toUpperCase();

        setFormBusy(form, true);
        try {
            if (typeof window.adminFetchText !== 'function') {
                throw new Error('Admin API helper yuklenemedi.');
            }

            const result = await window.adminFetchText(url, {
                method,
                body: formData,
                headers: {
                    'Accept': 'application/json, text/html;q=0.9',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin',
                errorMessage: 'İşlem tamamlanamadı.',
                notifyError: false
            });

            const contentType = result.contentType || '';
            if (contentType.includes('application/json')) {
                const data = result.data || {};

                const successMessage = data.message || formActionLabel(form);
                showFormInlineStatus(form, successMessage, 'success');
                eventsToast(successMessage, 'success');
                window.setTimeout(() => {
                    window.location.href = data.redirect || result.url || window.location.href;
                }, 450);
                return;
            }

            const html = result.text;
            const htmlError = formErrorFromHtml(html);
            if (htmlError) {
                throw new Error(htmlError || 'İşlem tamamlanamadı.');
            }

            const successMessage = formActionLabel(form);
            showFormInlineStatus(form, successMessage, 'success');
            eventsToast(successMessage, 'success');
            window.setTimeout(() => {
                window.location.href = result.url || window.location.href;
            }, 450);
        } catch (error) {
            const errorMessage = error.message || 'İşlem tamamlanamadı.';
            showFormInlineStatus(form, errorMessage, 'error');
            eventsToast(errorMessage, 'error');
            setFormBusy(form, false);
        }
    }

    async function submitEventsDrawForm(form) {
        const button = form.querySelector('button[type="submit"], button:not([type])');
        const formData = new FormData(form);

        if (button?.disabled) return;
        if (button) button.disabled = true;
        try {
            if (typeof window.adminFetchJson !== 'function') {
                throw new Error('Admin API helper yuklenemedi.');
            }
            const data = await window.adminFetchJson(form.action, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': formData.get('_token') || '',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin',
                body: {
                    _token: formData.get('_token') || '',
                    raffle_id: formData.get('raffle_id'),
                    notes: formData.get('notes') || ''
                },
                notifyError: false
            });

            const successMessage = data.message || 'Çekiliş çekildi.';
            eventsToast(successMessage, 'success');
            window.setTimeout(() => {
                window.location.reload();
            }, 650);
        } catch (error) {
            eventsToast(error.message || 'Çekim tamamlanamadı.', 'error');
            if (button) button.disabled = false;
        }
    }

    function initEventsDrawForms() {
        document.addEventListener('submit', function(event) {
            const form = event.target.closest('.ui-events-admin-page .ui-events-draw-form');
            if (!form) return;

            event.preventDefault();
            submitEventsDrawForm(form);
        });
    }

    function selectedPendingRewardIds() {
        return Array.from(document.querySelectorAll('.ui-events-reward-checkbox:checked'))
            .filter(checkbox => {
                const row = checkbox.closest('.ui-events-reward-row');
                return row && !row.classList.contains('ui-events-admin-hidden');
            })
            .map(checkbox => checkbox.closest('.ui-events-reward-row')?.dataset?.rewardId || '')
            .filter(Boolean);
    }

    function pendingBulkToken() {
        return document.querySelector('.ui-events-admin-page[data-ui-events-admin-page="pending"] input[name="_token"]')?.value || '';
    }

    async function submitPendingBulkAction(action, rewardIds, button) {
        const formData = new FormData();
        formData.append('_events_action', action);
        formData.append('_token', pendingBulkToken());
        rewardIds.forEach(id => formData.append('reward_ids[]', id));

        if (button) button.disabled = true;
        try {
            if (typeof window.adminFetchJson !== 'function') {
                throw new Error('Admin API helper yuklenemedi.');
            }
            const data = await window.adminFetchJson(window.location.href, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                body: formData,
                notifyError: false
            });

            eventsToast(data.message || 'İşlem tamamlandı.', 'success');
            window.setTimeout(() => window.location.reload(), 650);
        } catch (error) {
            eventsToast(error.message || 'İşlem tamamlanamadı.', 'error');
            if (button) button.disabled = false;
        }
    }

    function initEventsPendingRewardBulkActions() {
        const page = document.querySelector('.ui-events-admin-page[data-ui-events-admin-page="pending"]');
        if (!page) return;
        if (page.dataset.eventsPendingBulkBound === 'true') return;
        page.dataset.eventsPendingBulkBound = 'true';

        const selectAllControls = page.querySelectorAll('#ui-events-rewards-select-all, .ui-events-rewards-checkbox-header');
        const rewardCheckboxes = Array.from(page.querySelectorAll('.ui-events-reward-checkbox'));
        const applyAllButton = page.querySelector('#ui-events-rewards-apply-all');
        const cancelAllButton = page.querySelector('#ui-events-rewards-cancel-all');

        if (rewardCheckboxes.length === 0) return;

        const visibleRewardCheckboxes = () => rewardCheckboxes.filter(checkbox => {
            const row = checkbox.closest('.ui-events-reward-row');
            return row && !row.classList.contains('ui-events-admin-hidden');
        });

        const updateBulkButtons = () => {
            const checkedCount = selectedPendingRewardIds().length;
            const visibleCount = visibleRewardCheckboxes().length;
            [applyAllButton, cancelAllButton].forEach(button => {
                if (!button) return;
                button.hidden = checkedCount === 0;
                button.disabled = checkedCount === 0;
            });
            selectAllControls.forEach(control => {
                control.checked = visibleCount > 0 && checkedCount === visibleCount;
                control.indeterminate = checkedCount > 0 && checkedCount < visibleCount;
            });
        };

        selectAllControls.forEach(control => {
            control.addEventListener('change', () => {
                visibleRewardCheckboxes().forEach(checkbox => {
                    checkbox.checked = control.checked;
                });
                updateBulkButtons();
            });
        });

        rewardCheckboxes.forEach(checkbox => {
            checkbox.addEventListener('change', updateBulkButtons);
        });

        if (applyAllButton) {
            applyAllButton.addEventListener('click', () => {
                if (applyAllButton.disabled) return;
                const rewardIds = selectedPendingRewardIds();
                if (rewardIds.length === 0) return;

                submitPendingBulkAction('bulk_apply_rewards', rewardIds, applyAllButton);
            });
        }

        if (cancelAllButton) {
            cancelAllButton.addEventListener('click', () => {
                if (cancelAllButton.disabled) return;
                const rewardIds = selectedPendingRewardIds();
                if (rewardIds.length === 0) return;

                submitPendingBulkAction('bulk_cancel_rewards', rewardIds, cancelAllButton);
            });
        }

        document.addEventListener('events:reward-filtered', updateBulkButtons);
        updateBulkButtons();
    }

    function copyEventsText(value) {
        const text = String(value || '');
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text);
        }

        return new Promise((resolve, reject) => {
            const input = document.createElement('textarea');
            input.value = text;
            input.setAttribute('readonly', '');
            input.style.position = 'fixed';
            input.style.left = '-9999px';
            input.style.top = '0';
            document.body.appendChild(input);
            input.select();
            try {
                document.execCommand('copy') ? resolve() : reject(new Error('Kopyalanamadı.'));
            } catch (error) {
                reject(error);
            } finally {
                input.remove();
            }
        });
    }

    function initEventsPrizeCodeControls() {
        if (window.__eventsPrizeCodeControlsBound) return;
        window.__eventsPrizeCodeControlsBound = true;

        document.addEventListener('click', event => {
            const toggleButton = event.target.closest('[data-ui-events-prize-code-toggle]');
            if (toggleButton) {
                event.preventDefault();
                event.stopPropagation();
                const root = toggleButton.closest('[data-ui-events-prize-code]');
                const mask = root?.querySelector('[data-ui-events-prize-code-mask]');
                if (!root || !mask) return;

                const nextVisible = root.getAttribute('data-code-visible') !== '1';
                root.setAttribute('data-code-visible', nextVisible ? '1' : '0');
                toggleButton.setAttribute('aria-pressed', nextVisible ? 'true' : 'false');
                toggleButton.textContent = nextVisible ? 'Gizle' : 'Göster';
                mask.textContent = nextVisible ? (root.getAttribute('data-code-value') || '') : (root.getAttribute('data-code-mask') || '');
                return;
            }

            const copyButton = event.target.closest('[data-ui-events-prize-code-copy]');
            if (!copyButton) return;

            event.preventDefault();
            event.stopPropagation();
            const root = copyButton.closest('[data-ui-events-prize-code]');
            const value = root?.getAttribute('data-code-value') || '';
            if (!value) return;

            copyEventsText(value).then(() => {
                const original = copyButton.textContent;
                copyButton.textContent = 'Kopyalandı';
                copyButton.disabled = true;
                window.setTimeout(() => {
                    copyButton.textContent = original || 'Kopyala';
                    copyButton.disabled = false;
                }, 1100);
            }).catch(() => {
                eventsToast('Kod kopyalanamadı.', 'error');
            });
        });
    }

    function initEventsAjaxForms() {
        document.addEventListener('submit', function(event) {
            const form = event.target.closest('form');
            if (!shouldAjaxSubmit(form)) return;

            event.preventDefault();
            submitEventsAjaxForm(form, event.submitter || null);
        });
    }

    function formSnapshot(form) {
        const data = new FormData(form);
        const pairs = [];
        data.forEach((value, key) => {
            if (key === '_token') return;
            pairs.push(key + '=' + String(value));
        });
        return pairs.sort().join('&');
    }

    function updateDirtySavebar(form, isDirty) {
        const savebar = form.querySelector('.ui-events-settings-savebar, .ui-events-rule-savebar');
        if (!savebar) return;
        const message = savebar.querySelector('[data-ui-events-savebar-message]') || savebar.querySelector('span');
        if (!message) return;

        if (!Object.hasOwn(savebar.dataset, 'eventsDefaultMessage')) {
            savebar.dataset.eventsDefaultMessage = message.textContent.trim();
        }

        savebar.classList.toggle('ui-events-savebar-dirty', isDirty);
        message.textContent = isDirty
            ? (savebar.dataset.uiEventsDirtyMessage || 'Kaydedilmemiş değişiklikler var.')
            : savebar.dataset.eventsDefaultMessage;
    }

    function trackEventsDirtyForm(form) {
        if (!(form instanceof HTMLFormElement) || form.dataset.eventsDirtyBound === 'true') return;
        if (!form.querySelector('.ui-events-settings-savebar, .ui-events-rule-savebar')) return;

        form.dataset.eventsDirtyBound = 'true';
        const initialSnapshot = formSnapshot(form);
        const update = () => {
            const isDirty = formSnapshot(form) !== initialSnapshot;
            form.classList.toggle('is-dirty', isDirty);
            updateDirtySavebar(form, isDirty);
        };
        form.addEventListener('input', update);
        form.addEventListener('change', update);
    }

    function initEventsDirtyForms() {
        const page = document.querySelector('.ui-events-admin-page');
        if (!page) return;

        page.querySelectorAll('form').forEach(form => {
            if (!form.closest('[hidden]')) trackEventsDirtyForm(form);
        });
        page.addEventListener('focusin', event => {
            trackEventsDirtyForm(event.target.closest('form'));
        });
    }

    // Loading State
    window.setLoading = function(element, isLoading) {
        if (isLoading) {
            element.classList.add('loading');
            element.disabled = true;
        } else {
            element.classList.remove('loading');
            element.disabled = false;
        }
    };

    function initEventsActionDropdowns() {
        document.addEventListener('click', function(event) {
            const btn = event.target.closest('.ui-events-action-dropdown-btn:not([popovertarget])');
            if (btn) {
                event.preventDefault();
                event.stopPropagation();
                const dropdown = btn.closest('.ui-events-action-dropdown');
                const isOpen = dropdown.classList.contains('is-open');
                
                document.querySelectorAll('.ui-events-action-dropdown.is-open').forEach(d => {
                    if (d !== dropdown) d.classList.remove('is-open');
                });
                
                dropdown.classList.toggle('is-open', !isOpen);
                return;
            }
            
            const isDropdownMenuClick = event.target.closest('.ui-events-action-dropdown-menu');
            if (!isDropdownMenuClick) {
                document.querySelectorAll('.ui-events-action-dropdown.is-open').forEach(d => {
                    d.classList.remove('is-open');
                });
            }
        });
    }

    function initEventsAdminUi() {
        if (window.__eventsAdminUiInitialized) return;
        window.__eventsAdminUiInitialized = true;

        initTableSorting();
        initRowSelection();
        initExpandableRows();
        initInlineEditing();
        initTabs();
        initEventsAdminTabs();
        initSearch();
        initEventsDirtyForms();
        initEventsDrawForms();
        initEventsPageLocalUi(document);
        initEventsPrizeCodeControls();
        initEventsAjaxForms();
        initEventsActionDropdowns();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initEventsAdminUi);
    } else {
        initEventsAdminUi();
    }

})();
