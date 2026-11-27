function getAdminNotificationsPageData() {
    const node = document.getElementById('adminNotificationsPageData');
    if (!node) {
        return {};
    }
    try {
        return JSON.parse(node.textContent || '{}') || {};
    } catch (error) {
        return {};
    }
}

function initNotificationComposerTemplates(adminNotificationsPageData) {
    const templates = adminNotificationsPageData.composerTemplates || {};
    const picker = document.getElementById('notificationTemplatePicker');
    if (!picker) {
        return;
    }

    const form = picker.closest('form');
    if (!form) {
        return;
    }

    picker.addEventListener('change', function () {
        const template = templates[this.value];
        if (!template) {
            return;
        }

        const title = form.querySelector('[name="title"]');
        const message = form.querySelector('[name="message"]');
        const link = form.querySelector('[name="link"]');
        const type = form.querySelector('[name="type"]');

        if (title) {
            title.value = template.title || '';
        }
        if (message) {
            message.value = template.message || '';
        }
        if (link) {
            link.value = template.link || '';
        }
        if (type && template.type) {
            type.value = template.type;
        }

        [title, message, link].forEach(function (field) {
            field?.dispatchEvent(new Event('input', { bubbles: true }));
        });
        type?.dispatchEvent(new Event('change', { bubbles: true }));
    });
}

function initNotificationTemplatePreviews(adminNotificationsPageData) {
    const payloads = adminNotificationsPageData.templatePreviewPayloads || {};
    const typeMeta = adminNotificationsPageData.typeMeta || {};
    const modal = document.getElementById('notificationPreviewModal');
    const modalContent = modal?.querySelector('[data-notification-preview-content]');
    const modalTitle = modal?.querySelector('#notificationPreviewTitle');
    const modalChannel = modal?.querySelector('[data-notification-preview-channel]');
    const closeButton = modal?.querySelector('button[data-notification-preview-close]');
    const closeControls = modal ? Array.from(modal.querySelectorAll('[data-notification-preview-close]')) : [];
    let activeForm = null;
    let restoreFocus = null;

    const renderTemplate = function (template, payload) {
        return String(template || '').replace(/{{\s*([a-zA-Z0-9_]+)\s*}}/g, function (_, key) {
            const value = Object.prototype.hasOwnProperty.call(payload, key) ? payload[key] : '';
            return value === null || typeof value === 'undefined' ? '' : String(value);
        }).trim();
    };

    const fieldValue = function (form, names) {
        for (const name of names) {
            const field = form.querySelector('[name="' + name + '"]');
            if (field) {
                return field.value || '';
            }
        }

        return '';
    };

    const parseFieldNames = function (value) {
        return String(value || '')
            .split(',')
            .map(function (name) { return name.trim(); })
            .filter(Boolean);
    };

    const uniqueFieldNames = function (names) {
        return names.filter(function (name, index, list) {
            return name && list.indexOf(name) === index;
        });
    };

    const previewFieldNames = function (form, datasetKey, defaults) {
        return uniqueFieldNames(parseFieldNames(form.dataset[datasetKey] || '').concat(defaults || []));
    };

    const previewWatchFieldNames = function (form) {
        return uniqueFieldNames([
            'title_template',
            'message_template',
            'link_template',
            'title',
            'message',
            'link',
            'email_subject_template',
            'email_body_template',
            'email_link_template',
            'email_preview_template',
            'type'
        ].concat(
            previewFieldNames(form, 'previewTypeFields', []),
            previewFieldNames(form, 'previewTitleFields', []),
            previewFieldNames(form, 'previewMessageFields', []),
            previewFieldNames(form, 'previewLinkFields', [])
        ));
    };

    const buildPreview = function (form) {
        const payload = payloads[form.dataset.templateKey || '__new'] || payloads.__new || {};
        const type = fieldValue(form, previewFieldNames(form, 'previewTypeFields', ['type'])) || 'info';
        const meta = typeMeta[type] || typeMeta.info || { icon: 'bi-info-circle', class: 'info' };
        const channel = form.dataset.channelPreview || 'site';
        const emailWarning = form.querySelector('.notification-email-warning')?.textContent?.trim() || '';
        const titleTemplate = fieldValue(form, previewFieldNames(form, 'previewTitleFields', ['title_template', 'title']));
        const messageTemplate = fieldValue(form, previewFieldNames(form, 'previewMessageFields', ['message_template', 'message']));
        const linkTemplate = fieldValue(form, previewFieldNames(form, 'previewLinkFields', ['link_template', 'link']));

        return {
            channel,
            type,
            meta,
            title: renderTemplate(titleTemplate, payload) || 'Başlık önizlemesi',
            message: renderTemplate(messageTemplate, payload) || 'Mesaj önizlemesi',
            link: renderTemplate(linkTemplate, payload),
            emailSubject: renderTemplate(form.querySelector('[name="email_subject_template"]')?.value, payload) || 'E-posta konusu',
            emailBody: renderTemplate(form.querySelector('[name="email_body_template"]')?.value, payload) || 'E-posta gövdesi',
            emailLink: renderTemplate(form.querySelector('[name="email_link_template"]')?.value, payload),
            emailPreview: renderTemplate(form.querySelector('[name="email_preview_template"]')?.value, payload),
            emailWarning
        };
    };

    const appendPreviewLink = function (parent, link) {
        if (!link) {
            return;
        }

        const anchor = document.createElement('a');
        anchor.href = link;
        anchor.target = '_blank';
        anchor.rel = 'noopener';

        const icon = document.createElement('i');
        icon.className = 'bi bi-link-45deg';
        icon.setAttribute('aria-hidden', 'true');

        const label = document.createElement('span');
        label.textContent = link;

        anchor.append(icon, label);
        parent.appendChild(anchor);
    };

    const renderSitePreview = function (preview) {
        const title = document.createElement('strong');
        title.className = 'notification-preview-title';

        const icon = document.createElement('i');
        icon.className = 'bi ' + (preview.meta.icon || 'bi-info-circle') + ' type-' + (preview.meta.class || 'info');
        icon.setAttribute('aria-hidden', 'true');

        const titleText = document.createElement('span');
        titleText.textContent = preview.title;
        title.append(icon, titleText);

        const message = document.createElement('p');
        message.textContent = preview.message;

        modalContent.append(title, message);
        appendPreviewLink(modalContent, preview.link);
    };

    const renderEmailPreview = function (preview) {
        const label = document.createElement('small');
        label.textContent = 'Önizleme';

        const subject = document.createElement('strong');
        subject.textContent = preview.emailSubject;

        const preheader = document.createElement('span');
        preheader.textContent = preview.emailPreview || 'Önizleme metni eklenmemiş.';

        const body = document.createElement('p');
        body.textContent = preview.emailBody;

        modalContent.append(label, subject, preheader, body);
        appendPreviewLink(modalContent, preview.emailLink);

        if (preview.emailWarning) {
            const warning = document.createElement('div');
            warning.className = 'notification-email-warning';

            const icon = document.createElement('i');
            icon.className = 'bi bi-exclamation-triangle';
            icon.setAttribute('aria-hidden', 'true');

            const text = document.createElement('span');
            text.textContent = preview.emailWarning;
            warning.append(icon, text);
            modalContent.appendChild(warning);
        }
    };

    const renderModalPreview = function (form) {
        if (!modalContent || !modalTitle || !modalChannel) {
            return;
        }

        const preview = buildPreview(form);
        modalTitle.textContent = preview.channel === 'email' ? 'E-Posta Önizlemesi' : 'Site İçi Önizleme';
        modalChannel.textContent = preview.channel === 'email' ? 'E-Posta Bildirimleri' : 'Site İçi Bildirimleri';
        modalContent.className = 'notification-template-preview notification-preview-modal-content ' + (preview.channel === 'email' ? 'notification-email-preview' : 'notification-site-preview');
        modalContent.replaceChildren();

        if (preview.channel === 'email') {
            renderEmailPreview(preview);
            return;
        }

        renderSitePreview(preview);
    };

    const openPreview = function (form, trigger) {
        if (!modal || !modalContent) {
            return;
        }

        activeForm = form;
        restoreFocus = trigger || null;
        renderModalPreview(form);
        window.adminModal.open(modal, {
            bodyClass: 'notification-preview-modal-open',
            returnFocus: restoreFocus,
            initialFocus: '[data-notification-preview-close]',
            onClose: function () {
                activeForm = null;
            }
        });
    };

    const closePreview = function () {
        if (!modal || modal.hidden) {
            return;
        }

        window.adminModal.close(modal);
        activeForm = null;
    };

    const keepFocusInsideModal = function (event) {
        if (!modal || modal.hidden || event.key !== 'Tab') {
            return;
        }

        const focusable = Array.from(modal.querySelectorAll('a[href], button:not([disabled]), textarea:not([disabled]), input:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])'))
            .filter(function (node) {
                return Boolean(node.offsetWidth || node.offsetHeight || node.getClientRects().length);
            });

        if (focusable.length === 0) {
            return;
        }

        const first = focusable[0];
        const last = focusable[focusable.length - 1];

        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
            return;
        }

        if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    };

    if (!modal || !modalContent) {
        return;
    }

    document.querySelectorAll('[data-notification-preview-open]').forEach(function (button) {
        if (button.dataset.notificationPreviewBound === '1') {
            return;
        }
        button.dataset.notificationPreviewBound = '1';
        button.addEventListener('click', function () {
            const form = button.closest('form[data-live-template-preview="1"]');
            if (form) {
                openPreview(form, button);
            }
        });
    });

    closeControls.forEach(function (control) {
        if (control.dataset.notificationPreviewCloseBound === '1') {
            return;
        }
        control.dataset.notificationPreviewCloseBound = '1';
        control.addEventListener('click', closePreview);
    });

    if (modal.dataset.notificationPreviewEscapeBound !== '1') {
        modal.dataset.notificationPreviewEscapeBound = '1';
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && modal && !modal.hidden) {
                closePreview();
            }
        });
    }

    document.querySelectorAll('form[data-live-template-preview="1"]').forEach(function (form) {
        previewWatchFieldNames(form).forEach(function (name) {
            const field = form.querySelector('[name="' + name + '"]');
            if (field) {
                if (field.dataset.notificationPreviewFieldBound === '1') {
                    return;
                }
                field.dataset.notificationPreviewFieldBound = '1';
                field.addEventListener('input', function () {
                    if (activeForm === form && !modal.hidden) {
                        renderModalPreview(form);
                    }
                });
                field.addEventListener('change', function () {
                    if (activeForm === form && !modal.hidden) {
                        renderModalPreview(form);
                    }
                });
            }
        });
    });
}

let accountEmailEditorInitStarted = false;

function parseAccountEmailDocument(value) {
    value = String(value || '');
    if (!/<(?:!doctype|html|body)\b/i.test(value)) {
        return null;
    }
    const parsed = new DOMParser().parseFromString(value, 'text/html');
    let editable = parsed.querySelector('[data-account-email-editable="1"]');
    if (!editable && parsed.body) {
        editable = parsed.body.querySelector('div[style*="background:#fff"], div[style*="background: #fff"]');
    }
    if (!editable) {
        editable = parsed.body;
    }
    return { document: parsed, editable, hasDoctype: /<!doctype\s+html/i.test(value) };
}

function accountEmailEditableHtml(value) {
    const parsed = parseAccountEmailDocument(value);
    return parsed && parsed.editable ? parsed.editable.innerHTML : String(value || '');
}

function composeAccountEmailDocument(template, editorHtml) {
    const parsed = parseAccountEmailDocument(template);
    if (!parsed || !parsed.editable) {
        return String(editorHtml || '');
    }
    parsed.editable.innerHTML = String(editorHtml || '');
    return (parsed.hasDoctype ? '<!doctype html>' : '') + parsed.document.documentElement.outerHTML;
}

function setAccountEmailEditorValue(textarea, value) {
    if (!textarea) {
        return;
    }
    const documentValue = String(value || '');
    const editableValue = accountEmailEditableHtml(documentValue);
    textarea.value = documentValue;
    textarea.accountEmailDocumentTemplate = documentValue;
    textarea.accountEmailInitialEditorHtml = editableValue;
    if (textarea.quillInstance) {
        textarea.quillInstance.clipboard.dangerouslyPasteHTML(editableValue, 'silent');
        textarea.accountEmailInitialEditorHtml = textarea.quillInstance.root.innerHTML;
    }
}

function syncAccountEmailEditor(textarea) {
    if (!textarea || !textarea.quillInstance) {
        return;
    }
    const editorHtml = textarea.quillInstance.root.innerHTML;
    const originalDocument = textarea.accountEmailDocumentTemplate ?? textarea.value;
    textarea.value = editorHtml === textarea.accountEmailInitialEditorHtml
        ? originalDocument
        : composeAccountEmailDocument(originalDocument, editorHtml);
}

function initAccountEmailQuill(textarea) {
    if (!textarea || textarea.dataset.accountEmailEditorInit === '1' || typeof window.Quill === 'undefined') {
        return;
    }
    textarea.dataset.accountEmailEditorInit = '1';

    const wrapper = document.createElement('div');
    wrapper.className = 'quill-container account-email-quill-container';
    const editor = document.createElement('div');
    wrapper.appendChild(editor);
    textarea.insertAdjacentElement('afterend', wrapper);
    textarea.classList.add('ui-admin-hidden');

    const quill = new Quill(editor, {
        theme: 'snow',
        modules: {
            toolbar: [
                [{ header: [1, 2, 3, false] }],
                ['bold', 'italic', 'underline', 'strike'],
                ['blockquote'],
                [{ list: 'ordered' }, { list: 'bullet' }],
                [{ align: [] }],
                ['link', 'image', 'video'],
                ['clean']
            ]
        }
    });

    const sourceDocument = textarea.value || '';
    const editableHtml = accountEmailEditableHtml(sourceDocument);
    textarea.accountEmailDocumentTemplate = sourceDocument;
    if (editableHtml) {
        try {
            quill.setContents(quill.clipboard.convert(editableHtml), 'silent');
        } catch (error) {
            quill.clipboard.dangerouslyPasteHTML(editableHtml, 'silent');
        }
    }
    textarea.accountEmailInitialEditorHtml = quill.root.innerHTML;
    textarea.quillInstance = quill;
    quill.on('text-change', function () {
        syncAccountEmailEditor(textarea);
        textarea.dispatchEvent(new Event('input', { bubbles: true }));
    });
}

function ensureAccountEmailRichEditors(attempt) {
    if (accountEmailEditorInitStarted && document.querySelector('textarea.account-email-body[data-account-email-editor-init="1"]')) {
        return;
    }
    attempt = Number(attempt || 0);
    if (typeof window.Quill === 'undefined' && attempt < 8) {
        window.setTimeout(function () {
            ensureAccountEmailRichEditors(attempt + 1);
        }, 150);
        return;
    }

    accountEmailEditorInitStarted = true;
    document.querySelectorAll('textarea.account-email-body').forEach(initAccountEmailQuill);
}

function initAccountEmailTemplates(adminNotificationsPageData) {
    const modal = document.getElementById('notificationPreviewModal');
    const modalContent = modal?.querySelector('[data-notification-preview-content]');
    const modalTitle = modal?.querySelector('#notificationPreviewTitle');
    const modalChannel = modal?.querySelector('[data-notification-preview-channel]');
    const closeButton = modal?.querySelector('button[data-notification-preview-close]');
    const closeControls = modal ? Array.from(modal.querySelectorAll('[data-notification-preview-close]')) : [];
    const samplePayload = adminNotificationsPageData.accountEmailPreviewPayload || {};
    let activeCard = null;
    let restoreFocus = null;

    const renderTemplate = function (template, payload) {
        return String(template || '').replace(/{{\s*([a-zA-Z0-9_]+)\s*}}/g, function (_, key) {
            const value = Object.prototype.hasOwnProperty.call(payload, key) ? payload[key] : '';
            return value === null || typeof value === 'undefined' ? '' : String(value);
        }).trim();
    };

    const refreshAccountModal = function (card) {
        if (!modalContent || !modalTitle || !modalChannel || !card) {
            return;
        }

        const body = card.querySelector('.account-email-body');
        const subject = card.querySelector('input[name$="_subject"]');
        syncAccountEmailEditor(body);

        const subjectText = renderTemplate(subject ? subject.value : '', samplePayload) || 'E-posta konusu';
        const html = renderTemplate(body ? body.value : '', samplePayload) || '<p>Önizleme içeriği bulunamadı.</p>';
        modalTitle.textContent = 'Hesap E-Posta Önizlemesi';
        modalChannel.textContent = 'Hesap E-Posta Şablonları';
        modalContent.className = 'notification-template-preview notification-preview-modal-content account-email-preview-modal';
        modalContent.replaceChildren();

        const label = document.createElement('small');
        label.textContent = 'Konu';

        const subjectNode = document.createElement('strong');
        subjectNode.textContent = subjectText;

        const frame = document.createElement('iframe');
        frame.className = 'account-email-preview-frame';
        frame.setAttribute('sandbox', '');
        frame.setAttribute('title', 'Hesap e-posta şablonu önizlemesi');
        frame.srcdoc = html;

        modalContent.append(label, subjectNode, frame);
    };

    const openAccountPreview = function (card, trigger) {
        if (!modal || !modalContent) {
            return;
        }

        activeCard = card;
        restoreFocus = trigger || null;
        refreshAccountModal(card);
        window.adminModal.open(modal, {
            bodyClass: 'notification-preview-modal-open',
            returnFocus: restoreFocus,
            initialFocus: '[data-notification-preview-close]',
            onClose: function () {
                activeCard = null;
            }
        });
    };

    const closeAccountPreview = function () {
        const shouldRestore = activeCard !== null;
        if (!modal) {
            return;
        }
        window.adminModal.close(modal);
        activeCard = null;
    };

    ensureAccountEmailRichEditors();

    document.querySelectorAll('[data-account-email-card]').forEach(function (card) {
        const body = card.querySelector('.account-email-body');
        const subject = card.querySelector('input[name$="_subject"]');
        const previewButton = card.querySelector('.account-email-preview-button');
        const resetButton = card.querySelector('.account-email-reset');

        card.addEventListener('submit', function () {
            syncAccountEmailEditor(body);
        });

        [body, subject].forEach(function (field) {
            if (!field) {
                return;
            }
            field.addEventListener('input', function () {
                if (activeCard === card && modal && !modal.hidden) {
                    refreshAccountModal(card);
                }
            });
        });

        if (previewButton) {
            previewButton.addEventListener('click', function () {
                openAccountPreview(card, previewButton);
            });
        }

        card.querySelectorAll('.account-email-token').forEach(function (button) {
            button.addEventListener('click', function () {
                if (!body) {
                    return;
                }
                const token = String(button.getAttribute('data-token') || '');
                if (body.quillInstance) {
                    const range = body.quillInstance.getSelection(true);
                    const index = range ? range.index : Math.max(0, body.quillInstance.getLength() - 1);
                    body.quillInstance.insertText(index, token, 'user');
                    body.quillInstance.setSelection(index + token.length, 0, 'silent');
                    syncAccountEmailEditor(body);
                    body.dispatchEvent(new Event('input', { bubbles: true }));
                    if (activeCard === card && modal && !modal.hidden) {
                        refreshAccountModal(card);
                    }
                    return;
                }

                const start = body.selectionStart || body.value.length;
                const end = body.selectionEnd || body.value.length;
                body.value = body.value.slice(0, start) + token + body.value.slice(end);
                body.focus();
                body.selectionStart = body.selectionEnd = start + token.length;
                body.dispatchEvent(new Event('input', { bubbles: true }));
                if (activeCard === card && modal && !modal.hidden) {
                    refreshAccountModal(card);
                }
            });
        });

        if (resetButton) {
            resetButton.addEventListener('click', function () {
                const defaultBody = card.querySelector('.account-email-default-body');
                if (subject) {
                    subject.value = String(resetButton.getAttribute('data-default-subject') || '');
                }
                if (body && defaultBody) {
                    setAccountEmailEditorValue(body, defaultBody.value);
                }
                card.dispatchEvent(new CustomEvent('notification-variable-refresh', { bubbles: true }));
                if (activeCard === card && modal && !modal.hidden) {
                    refreshAccountModal(card);
                }
            });
        }
    });

    closeControls.forEach(function (control) {
        if (control.dataset.accountEmailPreviewCloseBound === '1') {
            return;
        }
        control.dataset.accountEmailPreviewCloseBound = '1';
        control.addEventListener('click', closeAccountPreview);
    });

    if (modal && modal.dataset.accountEmailPreviewEscapeBound !== '1') {
        modal.dataset.accountEmailPreviewEscapeBound = '1';
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                closeAccountPreview();
            }
        });
    }
}

function parseNotificationDataList(value) {
    try {
        const parsed = JSON.parse(value || '[]');
        return Array.isArray(parsed) ? parsed.map(String) : [];
    } catch (error) {
        return [];
    }
}

function extractNotificationVariables(value) {
    const variables = [];
    String(value || '').replace(/{{\s*([a-zA-Z0-9_]+)\s*}}/g, function (_, key) {
        if (!variables.includes(key)) {
            variables.push(key);
        }
        return '';
    });
    return variables;
}

function findFormFieldByName(form, name) {
    const matches = Array.from(form.elements || []).filter(function (field) {
        return field && field.name === name;
    });
    return matches.find(function (field) {
        return field.type === 'checkbox' || field.type === 'radio';
    }) || matches[0] || null;
}

function notificationVariableReport(form) {
    const fields = String(form.dataset.variableFields || '')
        .split(',')
        .map(function (field) { return field.trim(); })
        .filter(Boolean);
    const allowed = parseNotificationDataList(form.dataset.variableAllowed);
    const required = parseNotificationDataList(form.dataset.variableRequired);
    let source = '';

    fields.forEach(function (name) {
        const field = findFormFieldByName(form, name);
        if (!field) {
            return;
        }
        if (field.classList && field.classList.contains('account-email-body')) {
            syncAccountEmailEditor(field);
        }
        source += '\n' + String(field.value || '');
    });

    const used = extractNotificationVariables(source);
    return {
        used,
        unknown: used.filter(function (name) { return !allowed.includes(name); }),
        missing: required.filter(function (name) { return !used.includes(name); })
    };
}

function shouldEnforceNotificationVariables(form, submitter) {
    const mode = form.dataset.variableEnforceRequired || '0';
    if (mode === '1') {
        return true;
    }
    if (mode !== 'conditional') {
        return false;
    }
    const action = submitter && submitter.name === 'action' ? String(submitter.value || '') : '';
    if (action.indexOf('test') !== -1) {
        return true;
    }
    const toggleName = form.dataset.variableRequiredToggle || '';
    const toggle = toggleName ? findFormFieldByName(form, toggleName) : null;
    return Boolean(toggle && toggle.checked);
}

function renderNotificationVariableStatus(form) {
    const status = form.querySelector('[data-variable-status]');
    if (!status) {
        return notificationVariableReport(form);
    }

    const report = notificationVariableReport(form);
    status.replaceChildren();
    status.className = 'is-wide notification-variable-status';
    if (report.unknown.length > 0) {
        status.classList.add('is-danger');
    } else if (report.missing.length > 0) {
        status.classList.add('is-warning');
    } else {
        status.classList.add('is-ok');
    }

    const summary = document.createElement('div');
    summary.className = 'notification-variable-summary';

    const icon = document.createElement('i');
    icon.className = report.unknown.length > 0
        ? 'bi bi-x-circle'
        : (report.missing.length > 0 ? 'bi bi-exclamation-triangle' : 'bi bi-check2-circle');
    icon.setAttribute('aria-hidden', 'true');

    const text = document.createElement('span');
    text.textContent = report.unknown.length > 0
        ? 'Bilinmeyen değişken var'
        : (report.missing.length > 0 ? 'Zorunlu değişken eksik' : 'Değişkenler uygun');
    summary.append(icon, text);
    status.appendChild(summary);

    const details = [];
    if (report.used.length > 0) {
        details.push('Kullanılan: ' + report.used.map(function (name) { return '{{' + name + '}}'; }).join(', '));
    } else {
        details.push('Kullanılan değişken yok.');
    }
    if (report.missing.length > 0) {
        details.push('Eksik: ' + report.missing.map(function (name) { return '{{' + name + '}}'; }).join(', '));
    }
    if (report.unknown.length > 0) {
        details.push('Bilinmeyen: ' + report.unknown.map(function (name) { return '{{' + name + '}}'; }).join(', '));
    }

    const detail = document.createElement('small');
    detail.textContent = details.join(' ');
    status.appendChild(detail);

    return report;
}

function initNotificationVariableControls() {
    document.querySelectorAll('form[data-variable-control="1"]').forEach(function (form) {
        if (form.dataset.variableControlBound === '1') {
            return;
        }
        form.dataset.variableControlBound = '1';

        const refresh = function () {
            renderNotificationVariableStatus(form);
        };
        const fields = String(form.dataset.variableFields || '')
            .split(',')
            .map(function (field) { return field.trim(); })
            .filter(Boolean);

        fields.forEach(function (name) {
            const field = findFormFieldByName(form, name);
            if (!field) {
                return;
            }
            field.addEventListener('input', refresh);
            field.addEventListener('change', refresh);
        });

        const toggleName = form.dataset.variableRequiredToggle || '';
        const toggle = toggleName ? findFormFieldByName(form, toggleName) : null;
        if (toggle) {
            toggle.addEventListener('change', refresh);
        }

        form.addEventListener('notification-variable-refresh', refresh);
        form.addEventListener('submit', function (event) {
            const submitter = event.submitter || null;
            const action = submitter && submitter.name === 'action' ? String(submitter.value || '') : '';
            if (['reset_template', 'delete_template', 'reset_admin_registration_site_template', 'reset_content'].includes(action)) {
                return;
            }

            const report = renderNotificationVariableStatus(form);
            const enforceRequired = shouldEnforceNotificationVariables(form, submitter);
            if (report.unknown.length > 0 || (enforceRequired && report.missing.length > 0)) {
                event.preventDefault();
                form.querySelector('[data-variable-status]')?.scrollIntoView({ block: 'center', behavior: 'smooth' });
            }
        });

        refresh();
    });
}

function initAdminEmailTemplates(adminNotificationsPageData) {
    const modal = document.getElementById('notificationPreviewModal');
    const modalContent = modal?.querySelector('[data-notification-preview-content]');
    const modalTitle = modal?.querySelector('#notificationPreviewTitle');
    const modalChannel = modal?.querySelector('[data-notification-preview-channel]');
    const closeButton = modal?.querySelector('button[data-notification-preview-close]');
    const closeControls = modal ? Array.from(modal.querySelectorAll('[data-notification-preview-close]')) : [];
    const samplePayload = adminNotificationsPageData.adminEmailPreviewPayload || {};
    let activeCard = null;
    let restoreFocus = null;

    const renderTemplate = function (template, payload) {
        return String(template || '').replace(/{{\s*([a-zA-Z0-9_]+)\s*}}/g, function (_, key) {
            const value = Object.prototype.hasOwnProperty.call(payload, key) ? payload[key] : '';
            return value === null || typeof value === 'undefined' ? '' : String(value);
        }).trim();
    };

    const escapeHtml = function (value) {
        return String(value || '').replace(/[&<>"']/g, function (char) {
            return {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            }[char] || char;
        });
    };

    const plainTextToPreviewHtml = function (value) {
        const lines = String(value || '').replace(/\r\n|\r/g, '\n').split(/\n{2,}/);
        return lines.map(function (block) {
            const text = block.trim();
            if (!text) {
                return '';
            }
            return '<p style="margin:0 0 14px;color:#344054;font-size:15px;line-height:1.65;">' + escapeHtml(text).replace(/\n/g, '<br>') + '</p>';
        }).join('');
    };

    const previewDocument = function (html) {
        if (/<(?:!doctype|html|body)\b/i.test(html)) {
            return html;
        }
        const content = /<[a-z][a-z0-9:-]*(?:\s[^>]*)?>/i.test(html) ? html : plainTextToPreviewHtml(html);
        return '<!doctype html><html lang="tr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;padding:20px;background:#f3f5f8;color:#172033;font-family:Segoe UI,Roboto,sans-serif;"><div style="max-width:640px;margin:0 auto;background:#fff;border:1px solid #e4e8ef;border-radius:14px;padding:24px;">' + content + '</div></body></html>';
    };

    const refreshAdminModal = function (card) {
        if (!modalContent || !modalTitle || !modalChannel || !card) {
            return;
        }

        const body = card.querySelector('.admin-email-body');
        const subject = card.querySelector('input[name$="_subject"]');
        const actionLabel = card.querySelector('input[name$="_action_label"]');
        const subjectText = renderTemplate(subject ? subject.value : '', samplePayload) || 'E-posta konusu';
        const bodyHtml = renderTemplate(body ? body.value : '', samplePayload) || '<p>Önizleme içeriği bulunamadı.</p>';
        const actionText = renderTemplate(actionLabel ? actionLabel.value : '', samplePayload);

        modalTitle.textContent = 'Yönetici E-Posta Önizlemesi';
        modalChannel.textContent = 'Yönetici E-Postaları';
        modalContent.className = 'notification-template-preview notification-preview-modal-content account-email-preview-modal admin-email-preview-modal';
        modalContent.replaceChildren();

        const label = document.createElement('small');
        label.textContent = 'Konu';
        const subjectNode = document.createElement('strong');
        subjectNode.textContent = subjectText;
        const action = document.createElement('span');
        action.className = 'admin-email-preview-action';
        action.textContent = actionText ? 'Buton: ' + actionText : 'Buton metni eklenmemiş.';
        const frame = document.createElement('iframe');
        frame.className = 'account-email-preview-frame';
        frame.setAttribute('sandbox', '');
        frame.setAttribute('title', 'Yönetici e-posta şablonu önizlemesi');
        frame.srcdoc = previewDocument(bodyHtml);

        modalContent.append(label, subjectNode, action, frame);
    };

    const openAdminPreview = function (card, trigger) {
        if (!modal || !modalContent) {
            return;
        }
        activeCard = card;
        restoreFocus = trigger || null;
        refreshAdminModal(card);
        window.adminModal.open(modal, {
            bodyClass: 'notification-preview-modal-open',
            returnFocus: restoreFocus,
            initialFocus: '[data-notification-preview-close]',
            onClose: function () {
                activeCard = null;
            }
        });
    };

    const closeAdminPreview = function () {
        const shouldRestore = activeCard !== null;
        if (!modal) {
            return;
        }
        window.adminModal.close(modal);
        activeCard = null;
    };

    document.querySelectorAll('[data-admin-email-card]').forEach(function (card) {
        const body = card.querySelector('.admin-email-body');
        const subject = card.querySelector('input[name$="_subject"]');
        const actionLabel = card.querySelector('input[name$="_action_label"]');
        const previewButton = card.querySelector('.admin-email-preview-button');
        const resetButton = card.querySelector('.admin-email-reset');

        [body, subject, actionLabel].forEach(function (field) {
            if (!field) {
                return;
            }
            field.addEventListener('input', function () {
                if (activeCard === card && modal && !modal.hidden) {
                    refreshAdminModal(card);
                }
            });
        });

        card.querySelectorAll('.admin-email-token').forEach(function (button) {
            button.addEventListener('click', function () {
                if (!body) {
                    return;
                }
                const token = String(button.getAttribute('data-token') || '');
                const start = body.selectionStart || body.value.length;
                const end = body.selectionEnd || body.value.length;
                body.value = body.value.slice(0, start) + token + body.value.slice(end);
                body.focus();
                body.selectionStart = body.selectionEnd = start + token.length;
                body.dispatchEvent(new Event('input', { bubbles: true }));
            });
        });

        if (previewButton) {
            previewButton.addEventListener('click', function () {
                openAdminPreview(card, previewButton);
            });
        }

        if (resetButton) {
            resetButton.addEventListener('click', function () {
                const defaultBody = card.querySelector('.admin-email-default-body');
                if (subject) {
                    subject.value = String(resetButton.getAttribute('data-default-subject') || '');
                    subject.dispatchEvent(new Event('input', { bubbles: true }));
                }
                if (actionLabel) {
                    actionLabel.value = String(resetButton.getAttribute('data-default-action-label') || '');
                    actionLabel.dispatchEvent(new Event('input', { bubbles: true }));
                }
                if (body && defaultBody) {
                    body.value = defaultBody.value;
                    body.dispatchEvent(new Event('input', { bubbles: true }));
                }
                card.dispatchEvent(new CustomEvent('notification-variable-refresh', { bubbles: true }));
                if (activeCard === card && modal && !modal.hidden) {
                    refreshAdminModal(card);
                }
            });
        }
    });

    closeControls.forEach(function (control) {
        if (control.dataset.adminEmailPreviewCloseBound === '1') {
            return;
        }
        control.dataset.adminEmailPreviewCloseBound = '1';
        control.addEventListener('click', closeAdminPreview);
    });

    if (modal && modal.dataset.adminEmailPreviewEscapeBound !== '1') {
        modal.dataset.adminEmailPreviewEscapeBound = '1';
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                closeAdminPreview();
            }
        });
    }
}

function notificationStatusCards(group) {
    return Array.from(document.querySelectorAll('[data-notification-status-card]')).filter(function (card) {
        return String(card.dataset.notificationStatusGroup || '') === group;
    });
}

function notificationStatusCountTargets(group, state) {
    return Array.from(document.querySelectorAll('[data-notification-status-count]')).filter(function (target) {
        return String(target.dataset.notificationStatusGroup || '') === group
            && String(target.dataset.notificationStatusCount || '') === state;
    });
}

function setNotificationStatusBadge(badge, enabled) {
    if (!badge) {
        return;
    }

    const label = badge.querySelector('[data-notification-status-label]');
    const icon = badge.querySelector('i');
    const labelText = enabled ? badge.dataset.activeLabel : badge.dataset.inactiveLabel;
    const iconClass = enabled ? badge.dataset.activeIcon : badge.dataset.inactiveIcon;

    badge.classList.toggle('notif-badge-global', enabled);
    badge.classList.toggle('notif-badge-user', !enabled);
    badge.setAttribute('aria-label', String(labelText || (enabled ? 'Aktif' : 'Kapalı')));
    if (label) {
        label.textContent = String(labelText || (enabled ? 'Aktif' : 'Kapalı'));
    }
    if (icon && iconClass) {
        icon.className = 'bi ' + String(iconClass);
    }
}

function syncNotificationStatusGroup(group) {
    const cards = notificationStatusCards(group);
    if (!group || cards.length === 0) {
        return;
    }

    let active = 0;
    cards.forEach(function (card) {
        const toggle = card.querySelector('[data-notification-status-toggle]');
        if (!toggle) {
            return;
        }
        const enabled = Boolean(toggle.checked);
        const emailToggle = card.querySelector('[data-notification-email-toggle]');
        if (enabled && (!emailToggle || emailToggle.checked)) {
            active += 1;
        }
        card.classList.toggle('is-notification-disabled', !enabled);
        setNotificationStatusBadge(card.querySelector('[data-notification-status-badge]'), enabled);
    });

    const counts = {
        active,
        inactive: Math.max(0, cards.length - active)
    };
    Object.keys(counts).forEach(function (state) {
        notificationStatusCountTargets(group, state).forEach(function (target) {
            const valueTarget = target.querySelector('.stat-value') || target;
            valueTarget.textContent = String(counts[state]) + String(target.dataset.notificationStatusCountSuffix || '');
        });
    });
}

function syncNotificationStatusMirrors() {
    document.querySelectorAll('[data-notification-status-mirror-toggle]').forEach(function (toggle) {
        const key = String(toggle.dataset.notificationStatusMirrorToggle || '');
        if (!key) {
            return;
        }
        document.querySelectorAll('[data-notification-status-mirror-target]').forEach(function (target) {
            if (String(target.dataset.notificationStatusMirrorTarget || '') !== key) {
                return;
            }
            setNotificationStatusBadge(target, Boolean(toggle.checked));
        });
    });
}

function syncNotificationStatusUi() {
    const groups = new Set();
    document.querySelectorAll('[data-notification-status-card]').forEach(function (card) {
        const group = String(card.dataset.notificationStatusGroup || '');
        if (group) {
            groups.add(group);
        }
    });
    groups.forEach(syncNotificationStatusGroup);
    syncNotificationStatusMirrors();
}

function initNotificationStatusUi() {
    if (document.documentElement.dataset.notificationStatusUiBound === '1') {
        syncNotificationStatusUi();
        return;
    }
    document.documentElement.dataset.notificationStatusUiBound = '1';

    document.addEventListener('change', function (event) {
        const toggle = event.target.closest('[data-notification-status-toggle], [data-notification-email-toggle]');
        if (toggle) {
            const card = toggle.closest('[data-notification-status-card]');
            syncNotificationStatusGroup(String(card?.dataset.notificationStatusGroup || ''));
        }
        if (event.target.closest('[data-notification-status-mirror-toggle]')) {
            syncNotificationStatusMirrors();
        }
    });
    window.addEventListener('pageshow', syncNotificationStatusUi);
    syncNotificationStatusUi();
}

function notificationSubmissionAction(form, submitter) {
    if (submitter && submitter.name === 'action') {
        return String(submitter.value || '');
    }
    const actionField = Array.from(form.elements || []).find(function (field) {
        return field && field.name === 'action';
    });
    return actionField ? String(actionField.value || '') : '';
}

function initNotificationSubmissionState() {
    if (document.documentElement.dataset.notificationSubmissionRestoreBound !== '1') {
        document.documentElement.dataset.notificationSubmissionRestoreBound = '1';
        window.addEventListener('pageshow', function () {
            document.querySelectorAll('[data-notification-busy-submit]').forEach(function (button) {
                button.disabled = false;
                delete button.dataset.notificationBusySubmit;
                if (button.dataset.originalHtml !== undefined) {
                    button.innerHTML = button.dataset.originalHtml;
                    delete button.dataset.originalHtml;
                }
                button.removeAttribute('aria-busy');
            });
            document.querySelectorAll('[data-notification-submit-action]').forEach(function (input) {
                input.remove();
            });
        });
    }

    document.querySelectorAll('form').forEach(function (form) {
        if (!form.closest('.notification-template-page, .notification-control-center') || form.dataset.notificationSubmitStateBound === '1') {
            return;
        }
        form.dataset.notificationSubmitStateBound = '1';
        form.addEventListener('submit', function (event) {
            if (event.defaultPrevented) {
                return;
            }
            const submitter = event.submitter || null;
            const action = notificationSubmissionAction(form, submitter);
            if (!/^(?:save_|test_content$|send_.*(?:test|email)|send_site_test)/.test(action)) {
                return;
            }

            // Disabled submit buttons are omitted from native form submission.
            // Keep the selected action before applying the busy state.
            if (submitter && submitter.name === 'action') {
                let actionInput = form.querySelector('input[type="hidden"][name="action"]');
                if (!actionInput) {
                    actionInput = document.createElement('input');
                    actionInput.type = 'hidden';
                    actionInput.name = 'action';
                    actionInput.dataset.notificationSubmitAction = '1';
                    form.appendChild(actionInput);
                }
                actionInput.value = action;
            }

            const buttons = Array.from(form.querySelectorAll('button[type="submit"], input[type="submit"]'));
            buttons.forEach(function (button) {
                if (!button.disabled) {
                    button.dataset.notificationBusySubmit = '1';
                    button.disabled = true;
                }
            });
            if (submitter && submitter.tagName === 'BUTTON') {
                submitter.dataset.originalHtml = submitter.innerHTML;
                const sending = action.includes('send_') || action === 'test_content';
                submitter.innerHTML = '<i class="bi bi-arrow-repeat"></i> ' + (sending ? 'Gönderiliyor...' : 'Kaydediliyor...');
                submitter.setAttribute('aria-busy', 'true');
            }
        });
    });
}

function initBulkEmailCampaigns(adminNotificationsPageData) {
    const root = document.querySelector('[data-bulk-email-root]');
    const form = root?.querySelector('[data-bulk-composer]');
    if (!root || !form || root.dataset.bulkEmailBound === '1') {
        return;
    }
    root.dataset.bulkEmailBound = '1';

    const config = adminNotificationsPageData.bulkEmail || {};
    const api = String(config.api || '');
    const requestJson = function (url, options) {
        if (typeof window.adminFetchJson !== 'function') {
            return Promise.reject(new Error('Admin API yardımcısı yüklenemedi.'));
        }
        return window.adminFetchJson(url, Object.assign({ notifyError: false }, options || {}));
    };
    const subject = form.querySelector('[name="subject"]');
    const body = form.querySelector('[name="body_html"]');
    const campaignIdField = form.querySelector('[data-bulk-campaign-id]');
    const testEmail = root.querySelector('[data-bulk-test-email]');
    const frame = form.querySelector('[data-bulk-preview-frame]');
    const stage = form.querySelector('[data-bulk-preview-stage]');
    const loading = form.querySelector('[data-bulk-preview-loading]');
    const previewSubject = form.querySelector('[data-bulk-preview-subject]');
    const errorBox = form.querySelector('[data-bulk-error]');
    const saveState = form.querySelector('[data-bulk-save-state]');
    const progressCard = root.querySelector('[data-bulk-progress-card]');
    const startButtons = Array.from(root.querySelectorAll('[data-bulk-start]'));
    const controlStatus = root.querySelector('[data-bulk-control-status]');
    const operationalNodes = {
        worker: root.querySelector('[data-bulk-operational="worker-status"]'),
        cron: root.querySelector('[data-bulk-operational="cron-status"]'),
        cronTime: root.querySelector('[data-bulk-operational="cron-time"]'),
        pending: root.querySelector('[data-bulk-operational="queue-pending"]'),
        processing: root.querySelector('[data-bulk-operational="queue-processing"]'),
        failed: root.querySelector('[data-bulk-operational="queue-failed"]')
    };
    let csrf = String(config.csrf || form.querySelector('[name="_token"]')?.value || '');
    let previewTimer = 0;
    let previewRequest = 0;
    let pollTimer = 0;
    let operationalTimer = 0;
    let quill = null;
    let currentCampaign = config.activeCampaign || null;
    let startPending = false;

    const statusLabels = {
        draft: 'Taslak', preparing: 'Alıcılar hazırlanıyor', queued: 'Sırada', sending: 'Gönderiliyor',
        paused: 'Duraklatıldı', completed: 'Tamamlandı', cancelled: 'İptal edildi'
    };
    const cronStatusLabels = { success: 'Başarılı', warning: 'Uyarı', error: 'Hatalı', missing: 'Henüz çalışmadı' };

    const syncStartAvailability = function () {
        const allowed = Boolean(config.canDispatch) && Boolean(config.workerEnabled) && !startPending;
        startButtons.forEach(function (button) {
            if (!button.matches('[aria-busy="true"]')) {
                button.disabled = !allowed;
            }
            button.title = !config.workerEnabled
                ? 'Gönderimi başlatmak için worker ayarını açın.'
                : (!config.canDispatch ? 'Gönderim yetkiniz bulunmuyor.' : '');
        });
    };

    const updateOperational = function (data) {
        const queue = data.queue_snapshot || {};
        const cron = data.cron_snapshot || {};
        const workerEnabled = data.worker_enabled === undefined ? Boolean(config.workerEnabled) : Boolean(data.worker_enabled);
        config.workerEnabled = workerEnabled;
        if (operationalNodes.worker) {
            operationalNodes.worker.textContent = workerEnabled ? 'Aktif' : 'Kapalı';
        }
        if (operationalNodes.pending) {
            operationalNodes.pending.textContent = Number(queue.pending || 0).toLocaleString('tr-TR');
        }
        if (operationalNodes.processing) {
            operationalNodes.processing.textContent = Number(queue.processing || 0).toLocaleString('tr-TR');
        }
        if (operationalNodes.failed) {
            operationalNodes.failed.textContent = Number(queue.failed || 0).toLocaleString('tr-TR');
        }
        if (operationalNodes.cron) {
            const status = String(cron.status || 'missing');
            operationalNodes.cron.textContent = cronStatusLabels[status] || status;
            operationalNodes.cron.dataset.status = status;
        }
        if (operationalNodes.cronTime) {
            operationalNodes.cronTime.textContent = cron.found ? String(cron.created_at || '') : 'Çalışma kaydı yok';
        }
        const audience = root.querySelector('.bulk-email-audience strong');
        if (audience && data.eligible_recipient_count !== undefined) {
            audience.textContent = Number(data.eligible_recipient_count || 0).toLocaleString('tr-TR');
        }
        syncStartAvailability();
    };

    const refreshOperational = async function () {
        if (document.hidden) {
            scheduleOperationalRefresh();
            return;
        }
        try {
            const data = await requestJson(api, { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            updateOperational(data);
            if (data.active_campaign) {
                updateProgress(data.active_campaign);
            }
        } catch (error) {
            // Campaign polling remains authoritative; transient overview failures are retried.
        } finally {
            scheduleOperationalRefresh();
        }
    };

    const scheduleOperationalRefresh = function () {
        window.clearTimeout(operationalTimer);
        operationalTimer = window.setTimeout(refreshOperational, 15000);
    };

    const syncBody = function () {
        if (quill && body) {
            body.value = quill.root.innerHTML;
        }
        return String(body?.value || '');
    };

    const setBusy = function (button, busy, label) {
        if (!button) {
            return;
        }
        if (busy) {
            button.dataset.originalHtml = button.innerHTML;
            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
            button.innerHTML = '<i class="bi bi-arrow-repeat"></i> ' + label;
            return;
        }
        button.disabled = false;
        button.removeAttribute('aria-busy');
        if (button.dataset.originalHtml) {
            button.innerHTML = button.dataset.originalHtml;
            delete button.dataset.originalHtml;
        }
    };

    const showError = function (message) {
        if (!errorBox) {
            return;
        }
        errorBox.textContent = String(message || 'İşlem tamamlanamadı.');
        errorBox.hidden = false;
    };

    const clearError = function () {
        if (errorBox) {
            errorBox.hidden = true;
            errorBox.textContent = '';
        }
    };

    const request = async function (action, values) {
        const payload = new FormData();
        payload.set('action', action);
        payload.set('_token', csrf);
        Object.entries(values || {}).forEach(function (entry) {
            payload.set(entry[0], String(entry[1] ?? ''));
        });
        const data = await requestJson(api, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
            body: payload
        });
        if (data.csrfToken) {
            csrf = String(data.csrfToken);
            const token = form.querySelector('[name="_token"]');
            if (token) {
                token.value = csrf;
            }
        }
        return data;
    };

    const renderPreview = async function (subjectValue, bodyValue) {
        const requestId = ++previewRequest;
        const normalizedSubject = String(subjectValue || '').trim();
        const normalizedBody = String(bodyValue || '').trim();
        if (!normalizedSubject || !normalizedBody) {
            if (frame) {
                frame.srcdoc = '';
            }
            if (previewSubject) {
                previewSubject.textContent = 'Önizleme için konu ve içerik girin';
            }
            clearError();
            loading?.setAttribute('hidden', '');
            return;
        }
        loading?.removeAttribute('hidden');
        try {
            const data = await request('preview', {
                subject: subjectValue,
                body_html: bodyValue
            });
            if (requestId !== previewRequest) {
                return;
            }
            const preview = data.preview || {};
            if (frame) {
                frame.srcdoc = String(preview.html || '');
            }
            if (previewSubject) {
                previewSubject.textContent = String(preview.subject || 'Önizleme');
            }
            clearError();
        } catch (error) {
            if (requestId === previewRequest) {
                // Empty composer state is expected on first load; reserve errors for explicit actions.
                clearError();
                if (frame) {
                    frame.srcdoc = '';
                }
                if (previewSubject) {
                    previewSubject.textContent = 'Önizleme için konu ve içerik girin';
                }
            }
        } finally {
            if (requestId === previewRequest && loading) {
                loading.setAttribute('hidden', '');
            }
        }
    };

    const schedulePreview = function () {
        window.clearTimeout(previewTimer);
        previewTimer = window.setTimeout(function () {
            renderPreview(String(subject?.value || ''), syncBody());
        }, 420);
    };

    const setEditorValue = function (value) {
        if (!body) {
            return;
        }
        body.value = String(value || '');
        if (quill) {
            quill.clipboard.dangerouslyPasteHTML(body.value, 'silent');
        }
        schedulePreview();
    };

    const initEditor = function () {
        if (!body || typeof window.Quill === 'undefined') {
            body?.addEventListener('input', schedulePreview);
            return;
        }
        const host = document.createElement('div');
        host.className = 'bulk-email-quill';
        body.insertAdjacentElement('afterend', host);
        body.hidden = true;
        quill = new window.Quill(host, {
            theme: 'snow',
            modules: {
                toolbar: {
                    container: [
                        [{ header: [1, 2, 3, false] }],
                        ['bold', 'italic', 'underline', 'strike'],
                        [{ list: 'ordered' }, { list: 'bullet' }],
                        ['blockquote', 'code-block'],
                        [{ align: [] }],
                        ['link', 'image'],
                        ['clean']
                    ],
                    handlers: {
                        image: function () {
                            const prompt = typeof window.adminPrompt === 'function'
                                ? window.adminPrompt('Görsel adresi', { input: 'url', placeholder: 'https://...', ok: 'Ekle', icon: 'bi-image' })
                                : Promise.resolve(null);
                            prompt.then(function (url) {
                                url = String(url || '').trim();
                                if (!/^https?:\/\//i.test(url)) {
                                    return;
                                }
                                const range = quill.getSelection(true);
                                quill.insertEmbed(range ? range.index : quill.getLength() - 1, 'image', url, 'user');
                            });
                        }
                    }
                }
            }
        });
        quill.clipboard.dangerouslyPasteHTML(body.value, 'silent');
        quill.on('text-change', function () {
            syncBody();
            schedulePreview();
        });
    };

    const updateLifecycleControls = function (campaign) {
        const status = String(campaign?.status || '');
        if (controlStatus) {
            controlStatus.textContent = campaign
                ? (statusLabels[status] || status)
                : 'Yeni kampanya hazır';
        }
        root.querySelectorAll('[data-bulk-action]').forEach(function (button) {
            const action = button.dataset.bulkAction;
            const enabled = (action === 'pause' && ['preparing', 'queued', 'sending'].includes(status))
                || (action === 'resume' && status === 'paused')
                || (action === 'cancel' && ['preparing', 'queued', 'sending', 'paused'].includes(status))
                || (action === 'retry' && status !== '' && status !== 'cancelled'
                    && Number(campaign?.failed_count || 0) > Number(campaign?.unconfirmed_count || 0));
            button.hidden = false;
            if (!button.matches('[aria-busy="true"]')) {
                button.disabled = !enabled;
            }
        });
    };

    const updateProgress = function (campaign) {
        if (!progressCard || !campaign) {
            currentCampaign = null;
            updateLifecycleControls(null);
            return;
        }
        currentCampaign = campaign;
        progressCard.hidden = false;
        progressCard.classList.remove('bulk-email-progress-empty');
        progressCard.dataset.campaignId = String(campaign.id || '');
        progressCard.dataset.status = String(campaign.status || '');
        const percent = Math.max(0, Math.min(100, Number(campaign.progress_percent || 0)));
        const status = String(campaign.status || 'draft');
        const statusNode = progressCard.querySelector('[data-bulk-status]');
        const percentNode = progressCard.querySelector('[data-bulk-percent]');
        const bar = progressCard.querySelector('[data-bulk-progress-bar]');
        const track = progressCard.querySelector('.bulk-email-progress-track');
        const title = progressCard.querySelector('[data-bulk-progress-subject]');
        const unconfirmed = progressCard.querySelector('[data-bulk-unconfirmed]');
        if (unconfirmed) {
            const count = Number(campaign.unconfirmed_count || 0);
            unconfirmed.hidden = count === 0;
            unconfirmed.textContent = count > 0
                ? count.toLocaleString('tr-TR') + ' gönderimin sonucu doğrulanamadı. SMTP kayıtlarını kontrol edin.'
                : '';
        }
        if (statusNode) {
            statusNode.textContent = statusLabels[status] || status;
        }
        if (percentNode) {
            percentNode.textContent = percent + '%';
        }
        if (bar) {
            bar.style.width = percent + '%';
        }
        track?.setAttribute('aria-valuenow', String(percent));
        if (title) {
            title.textContent = String(campaign.subject_template || 'Toplu e-posta kampanyası');
        }
        progressCard.querySelectorAll('[data-bulk-count]').forEach(function (node) {
            node.textContent = Number(campaign[node.dataset.bulkCount] || 0).toLocaleString('tr-TR');
        });
        updateLifecycleControls(campaign);
        if (['completed', 'cancelled'].includes(status)) {
            window.clearTimeout(pollTimer);
        } else {
            schedulePoll(Number(campaign.id || 0));
        }
        syncStartAvailability();
    };

    const poll = async function (campaignId) {
        if (!campaignId || document.hidden) {
            schedulePoll(campaignId);
            return;
        }
        try {
            const data = await requestJson(api + '?campaign_id=' + encodeURIComponent(campaignId), {
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (data.campaign) {
                updateProgress(data.campaign);
            }
        } catch (error) {
            schedulePoll(campaignId);
        }
    };

    const schedulePoll = function (campaignId) {
        window.clearTimeout(pollTimer);
        if (campaignId > 0) {
            pollTimer = window.setTimeout(function () { poll(campaignId); }, 4000);
        }
    };

    const submitContentAction = async function (action, button, extra) {
        if (action === 'start') {
            if (startPending) {
                return null;
            }
            startPending = true;
            syncStartAvailability();
        }
        clearError();
        setBusy(button, true, action === 'test' ? 'Gönderiliyor...' : 'Kaydediliyor...');
        try {
            const data = await request(action, Object.assign({
                campaign_id: campaignIdField?.value || '',
                subject: subject?.value || '',
                body_html: syncBody()
            }, extra || {}));
            if (data.campaign) {
                if (action === 'save' && campaignIdField) {
                    campaignIdField.value = String(data.campaign.id || '');
                    if (saveState) {
                        saveState.textContent = 'Taslak #' + data.campaign.id + ' kaydedildi';
                    }
                }
                updateProgress(data.campaign);
                if (action === 'start' && campaignIdField) {
                    campaignIdField.value = '';
                    if (saveState) {
                        saveState.textContent = 'Yeni taslak';
                    }
                }
            }
            window.showToast(String(data.message || 'İşlem tamamlandı.'), 'success');
            return data;
        } catch (error) {
            showError(error.message);
            window.showToast(error.message, 'error');
            return null;
        } finally {
            if (action === 'start') {
                startPending = false;
            }
            setBusy(button, false);
            syncStartAvailability();
        }
    };

    initEditor();
    subject?.addEventListener('input', schedulePreview);
    form.querySelectorAll('[data-bulk-token]').forEach(function (button) {
        button.addEventListener('click', function () {
            const token = String(button.dataset.bulkToken || '');
            if (quill) {
                const range = quill.getSelection(true);
                const index = range ? range.index : Math.max(0, quill.getLength() - 1);
                quill.insertText(index, token, 'user');
                quill.setSelection(index + token.length, 0, 'silent');
            } else if (body) {
                const start = body.selectionStart || body.value.length;
                body.value = body.value.slice(0, start) + token + body.value.slice(body.selectionEnd || start);
                schedulePreview();
            }
        });
    });
    form.querySelectorAll('[data-bulk-device]').forEach(function (button) {
        button.addEventListener('click', function () {
            form.querySelectorAll('[data-bulk-device]').forEach(function (item) { item.classList.toggle('is-active', item === button); });
            stage?.classList.toggle('is-mobile', button.dataset.bulkDevice === 'mobile');
        });
    });
    form.querySelector('[data-bulk-save]')?.addEventListener('click', function (event) {
        submitContentAction('save', event.currentTarget);
    });
    root.querySelector('[data-bulk-test]')?.addEventListener('click', function (event) {
        if (testEmail && !testEmail.checkValidity()) {
            testEmail.reportValidity();
            return;
        }
        const bodyText = syncBody().replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
        if (!String(subject?.value || '').trim() || !bodyText) {
            showError('Test göndermeden önce e-posta konusu ve içeriğini tamamlayın.');
            form.scrollIntoView({ behavior: 'smooth', block: 'start' });
            subject?.focus({ preventScroll: true });
            return;
        }
        submitContentAction('test', event.currentTarget, { test_email: testEmail?.value || '' });
    });
    startButtons.forEach(function (startButton) {
        startButton.addEventListener('click', function (event) {
            const button = event.currentTarget;
            const subjectValue = String(subject?.value || '').trim();
            const bodyValue = syncBody();
            const bodyText = bodyValue.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
            if (!subjectValue || !bodyText) {
                showError('Gönderimi başlatmadan önce e-posta konusu ve içeriğini tamamlayın.');
                form.scrollIntoView({ behavior: 'smooth', block: 'start' });
                subject?.focus({ preventScroll: true });
                return;
            }
            submitContentAction('start', button);
        });
    });
    root.addEventListener('click', async function (event) {
        const actionButton = event.target.closest('[data-bulk-action]');
        if (actionButton && progressCard) {
            const action = String(actionButton.dataset.bulkAction || '');
            setBusy(actionButton, true, 'İşleniyor...');
            try {
                const data = await request(action, { campaign_id: progressCard.dataset.campaignId || '' });
                updateProgress(data.campaign);
                window.showToast(String(data.message || 'Kampanya güncellendi.'), 'success');
            } catch (error) {
                showError(error.message);
                window.showToast(error.message, 'error');
            } finally {
                setBusy(actionButton, false);
                updateLifecycleControls(currentCampaign);
            }
            return;
        }

        const loadButton = event.target.closest('[data-bulk-edit], [data-bulk-history-preview]');
        if (!loadButton) {
            return;
        }
        const id = Number(loadButton.dataset.bulkEdit || loadButton.dataset.bulkHistoryPreview || 0);
        if (!id) {
            return;
        }
        setBusy(loadButton, true, 'Yükleniyor...');
        try {
            const data = await requestJson(api + '?campaign_id=' + encodeURIComponent(id), { credentials: 'same-origin', headers: { Accept: 'application/json' } });
            if (!data.campaign) {
                throw new Error(String(data.message || 'Kampanya yüklenemedi.'));
            }
            if (loadButton.hasAttribute('data-bulk-edit')) {
                subject.value = String(data.campaign.subject_template || '');
                setEditorValue(data.campaign.body_html_template || '');
                campaignIdField.value = String(data.campaign.id || '');
                if (saveState) {
                    saveState.textContent = 'Taslak #' + data.campaign.id;
                }
                form.scrollIntoView({ behavior: 'smooth', block: 'start' });
            } else {
                updateProgress(data.campaign);
                await renderPreview(String(data.campaign.subject_template || ''), String(data.campaign.body_html_template || ''));
                progressCard?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        } catch (error) {
            showError(error.message);
        } finally {
            setBusy(loadButton, false);
        }
    });

    updateOperational({
        worker_enabled: config.workerEnabled,
        queue_snapshot: config.queueSnapshot || {},
        cron_snapshot: config.cronSnapshot || {},
        eligible_recipient_count: config.eligibleCount
    });
    updateProgress(config.activeCampaign || null);
    scheduleOperationalRefresh();
    schedulePreview();
}

function initNotificationSenderPicker() {
    const picker = document.querySelector('[data-notification-sender-picker]');
    if (!picker || picker.dataset.initialized === '1') return;
    picker.dataset.initialized = '1';
    const input = picker.querySelector('[data-sender-search]');
    const selectedId = picker.querySelector('[data-sender-id]');
    const results = picker.querySelector('[data-sender-results]');
    const status = picker.querySelector('[data-sender-status]');
    const form = picker.closest('form');
    const enabled = form.querySelector('[name="notif_welcome_pm_enabled"]');
    let timer;
    let revision = 0;
    let activeIndex = -1;
    let options = [];

    const close = function () {
        results.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        activeIndex = -1;
    };
    const choose = function (user) {
        revision++;
        clearTimeout(timer);
        selectedId.value = String(user.id);
        input.value = user.username;
        input.setCustomValidity('');
        status.textContent = 'Seçili hesap: ' + user.username;
        close();
        input.focus();
        selectedId.dispatchEvent(new Event('input', {bubbles: true}));
    };
    const search = async function (query, requestRevision) {
        status.textContent = 'Aranıyor…';
        try {
            const data = await window.adminFetchJson(picker.dataset.searchUrl + '?q=' + encodeURIComponent(query), { notifyError: false });
            if (requestRevision !== revision || document.activeElement !== input) return;
            options = Array.isArray(data.users) ? data.users : [];
            results.replaceChildren();
            options.forEach(function (user, index) {
                const option = document.createElement('button');
                option.type = 'button';
                option.className = 'notification-sender-option';
                option.id = 'welcomePmSenderOption' + index;
                option.setAttribute('role', 'option');
                option.setAttribute('aria-selected', 'false');
                option.tabIndex = -1;
                option.textContent = user.username;
                option.addEventListener('mousedown', function (event) { event.preventDefault(); });
                option.addEventListener('click', function () { choose(user); });
                results.appendChild(option);
            });
            results.hidden = options.length === 0;
            input.setAttribute('aria-expanded', options.length > 0 ? 'true' : 'false');
            status.textContent = options.length ? 'Gönderen hesabı listeden seçin.' : 'Uygun kullanıcı bulunamadı.';
        } catch (error) {
            if (requestRevision !== revision || document.activeElement !== input) return;
            close();
            status.textContent = 'Arama yapılamadı. Lütfen tekrar deneyin.';
        }
    };
    const scheduleSearch = function () {
        clearTimeout(timer);
        const currentRevision = ++revision;
        close();
        const query = input.value.trim();
        if (Array.from(query).length < 2) {
            status.textContent = 'Aramak için en az 2 harf yazın.';
            return;
        }
        timer = setTimeout(function () { search(query, currentRevision); }, 250);
    };
    input.addEventListener('input', function () {
        selectedId.value = '0';
        input.setCustomValidity('');
        scheduleSearch();
    });
    input.addEventListener('focus', function () {
        if (Number(selectedId.value) <= 0) scheduleSearch();
    });
    input.addEventListener('blur', function () {
        revision++;
        clearTimeout(timer);
        close();
    });
    input.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !results.hidden) {
            event.preventDefault();
            event.stopPropagation();
            revision++;
            clearTimeout(timer);
            close();
        } else if (!results.hidden && (event.key === 'ArrowDown' || event.key === 'ArrowUp')) {
            event.preventDefault();
            activeIndex = activeIndex < 0
                ? (event.key === 'ArrowDown' ? 0 : options.length - 1)
                : (activeIndex + (event.key === 'ArrowDown' ? 1 : -1) + options.length) % options.length;
            Array.from(results.children).forEach(function (option, index) {
                option.setAttribute('aria-selected', String(index === activeIndex));
                if (index === activeIndex) {
                    input.setAttribute('aria-activedescendant', option.id);
                    option.scrollIntoView({ block: 'nearest' });
                }
            });
        } else if (event.key === 'Enter' && !results.hidden) {
            event.preventDefault();
            if (activeIndex >= 0) choose(options[activeIndex]);
        }
    });
    enabled?.addEventListener('change', function () { input.setCustomValidity(''); });
    form.addEventListener('submit', function (event) {
        if (event.submitter?.value === 'reset_content') return;
        if ((enabled?.checked || picker.dataset.senderRequired === '1' || input.value.trim()) && Number(selectedId.value) <= 0) {
            event.preventDefault();
            event.stopImmediatePropagation();
            input.setCustomValidity('Gönderen hesabı arama sonuçlarından seçin.');
            input.reportValidity();
        }
    }, true);
}

function initNotificationControlCenter(adminNotificationsPageData) {
    const rules = document.querySelector('[data-notification-rules-form]');
    if (rules) {
        const rows = Array.from(rules.querySelectorAll('[data-rule-row]'));
        const status = rules.querySelector('[data-rules-status]');
        const labels = {site: 'site içi', email: 'e-posta', pm: 'özel mesaj'};
        const summarize = function (row) {
            const selected = Array.from(row.querySelectorAll('input[type="checkbox"]:checked')).map(function (input) {
                return labels[input.name.match(/\[(site|email|pm)\]$/)?.[1]] || '';
            }).filter(Boolean);
            row.querySelector('[data-rule-row-summary]').textContent = selected.length ? '· ' + selected.join(' + ') : '· gönderim kapalı';
        };
        rows.forEach(summarize);
        rules.addEventListener('change', function (event) {
            const row = event.target.closest('[data-rule-row]');
            if (row) summarize(row);
            status.textContent = 'Kaydedilmemiş kanal değişiklikleri var.';
        });
        document.querySelector('[data-rule-search]')?.addEventListener('input', function (event) {
            const query = event.target.value.trim().toLocaleLowerCase('tr-TR');
            rows.forEach(function (row) { row.hidden = !row.dataset.ruleLabel.toLocaleLowerCase('tr-TR').includes(query); });
            rules.querySelectorAll('[data-rule-group]').forEach(function (group) {
                group.hidden = !Array.from(group.querySelectorAll('[data-rule-row]')).some(function (row) { return !row.hidden; });
            });
            rules.querySelector('[data-rule-empty]').hidden = rows.some(function (row) { return !row.hidden; });
        });
    }
    const content = document.querySelector('[data-notification-content-form]');
    if (!content) return;
    const body = content.querySelector('[name="message"]');
    const subject = content.querySelector('[name="subject"]');
    const preview = content.querySelector('[data-content-preview]');
    const previewPanel = preview.closest('[role="tabpanel"]');
    const samples = Object.assign({username: 'Örnek Üye', recipient_name: 'Örnek Üye', site_name: 'Türk Mod'}, adminNotificationsPageData.templatePreviewPayloads?.__new || {}, adminNotificationsPageData.accountEmailPreviewPayload || {});
    const render = function (value) {
        return String(value || '').replace(/{{\s*([a-zA-Z0-9_]+)\s*}}/g, function (token, key) { return String(samples[key] ?? token); });
    };
    const updatePreview = function () {
        if (previewPanel?.hidden) return;
        syncAccountEmailEditor(body);
        preview.replaceChildren();
        if (subject && subject.value) {
            const heading = document.createElement('strong');
            heading.textContent = render(subject.value);
            preview.appendChild(heading);
        }
        const value = render(body.value);
        if (content.dataset.contentChannel === 'email' && /<[a-z][\s\S]*>/i.test(value)) {
            const frame = document.createElement('iframe');
            frame.setAttribute('sandbox', '');
            frame.setAttribute('title', 'E-posta içeriği önizlemesi');
            frame.setAttribute('referrerpolicy', 'no-referrer');
            frame.srcdoc = '<!doctype html><html><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'; img-src data:"></head><body>' + value + '</body></html>';
            preview.appendChild(frame);
        } else {
            const paragraph = document.createElement('p');
            paragraph.textContent = value;
            preview.appendChild(paragraph);
        }
    };
    content.addEventListener('input', function (event) {
        if (event.target.matches('[data-content-test-recipient]')) return;
        updatePreview();
    });
    previewPanel?.addEventListener('notification-section-shown', updatePreview);
    content.addEventListener('submit', function () { syncAccountEmailEditor(body); });
    content.querySelectorAll('[data-content-token]').forEach(function (button) {
        button.addEventListener('click', function () {
            const token = button.dataset.contentToken;
            if (body.quillInstance) {
                const range = body.quillInstance.getSelection(true);
                body.quillInstance.insertText(range?.index ?? body.quillInstance.getLength() - 1, token, 'user');
                syncAccountEmailEditor(body);
            } else {
                body.setRangeText(token, body.selectionStart, body.selectionEnd, 'end');
                body.focus();
            }
            body.dispatchEvent(new Event('input', {bubbles: true}));
        });
    });
    updatePreview();
    initNotificationContentDraft(content, body);
    initNotificationContentTest(content, body);
}

function initNotificationContentDraft(form, body) {
    const drawer = Boolean(form.querySelector('.notification-editor-tabs'));
    const status = form.querySelector('[data-content-status]');
    const senderSearch = form.querySelector('[data-sender-search]');
    const discard = form.querySelector('[data-content-discard-draft]');
    // The parent keeps drafts alive when this iframe changes channel or closes.
    const drafts = drawer ? window.frameElement?.notificationContentDrafts : null;
    // The form's controls are named "action", so read the endpoint attribute directly.
    const endpoint = new URL(form.getAttribute('action'), document.baseURI).href;
    const editableFields = new Set(['subject', 'message', 'link', 'preview', 'action_label', 'sender_name', 'sender_id']);
    const snapshot = function (fields = new FormData(form)) {
        return JSON.stringify([
            Array.from(fields).filter(function ([name]) { return editableFields.has(name); }),
            senderSearch?.value || ''
        ]);
    };
    let saved = snapshot();
    const showStatus = function (message, state = '') {
        status.textContent = message;
        status.dataset.state = state;
    };
    const updateDirty = function () {
        const current = snapshot();
        const dirty = current !== saved;
        if (dirty) drafts?.set(endpoint, {saved, current});
        else drafts?.delete(endpoint);
        if (discard) discard.hidden = !dirty;
        return dirty;
    };
    const restore = function (value) {
        const [fields, senderName] = JSON.parse(value);
        for (const [name, text] of fields) {
            const field = form.elements.namedItem(name);
            if (field === body && body.matches('.account-email-body')) setAccountEmailEditorValue(body, text);
            else if (field) field.value = text;
        }
        if (senderSearch) {
            senderSearch.value = senderName;
            senderSearch.setCustomValidity('');
            const selected = Number(form.elements.namedItem('sender_id')?.value) > 0;
            form.querySelector('[data-sender-status]').textContent = selected
                ? 'Seçili hesap: ' + senderName
                : 'Gönderen hesabını arayıp seçin.';
        }
        body.dispatchEvent(new Event('input', {bubbles: true}));
    };
    const draftNotice = 'Kaydedilmemiş içerik değişiklikleri var.';
    form.addEventListener('input', function (event) {
        if (event.target.name === 'test_recipient') return;
        syncAccountEmailEditor(body);
        const dirty = updateDirty();
        if (form.dataset.editorSaving !== '1') showStatus(dirty ? draftNotice : '');
    });
    if (!drawer) return;

    const storedDraft = drafts?.get(endpoint);
    if (storedDraft?.saved === saved) restore(storedDraft.current);
    else drafts?.delete(endpoint);
    discard?.addEventListener('click', function () {
        restore(saved);
        showStatus('Taslak silindi.');
        form.querySelector('button[value="save_content"]')?.focus();
    });
    form.closest('.notification-control-center')?.querySelector('.notification-content-tabs')?.addEventListener('click', function (event) {
        const link = event.target.closest('a');
        if (!link || event.defaultPrevented || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0) return;
        if (link.getAttribute('aria-current') === 'page' || form.dataset.editorSaving === '1') event.preventDefault();
    });
    form.addEventListener('submit', async function (event) {
        if (event.defaultPrevented) return;
        const action = notificationSubmissionAction(form, event.submitter);
        const resetting = action === 'reset_content';
        if ((!resetting && action !== 'save_content') || typeof window.adminFetchJson !== 'function') return;
        event.preventDefault();
        if (form.dataset.editorSaving === '1') return;
        syncAccountEmailEditor(body);
        const payload = new FormData(form);
        const submitted = snapshot(payload);
        payload.set('action', action);
        const buttons = Array.from(form.querySelectorAll('[type="submit"]:enabled'));
        form.dataset.editorSaving = '1';
        buttons.forEach(function (button) { button.disabled = true; });
        if (discard) discard.disabled = true;
        showStatus(resetting ? 'Varsayılan içerik yükleniyor…' : 'İçerik kaydediliyor…');
        try {
            const result = await window.adminFetchJson(endpoint, {method: 'POST', body: payload, notifyError: false});
            if (resetting) {
                drafts?.delete(endpoint);
                window.location.reload();
                return;
            }
            saved = submitted;
            const message = result.message || 'Bildirim içeriği kaydedildi.';
            showStatus(updateDirty() ? message + ' ' + draftNotice : message);
        } catch (error) {
            showStatus(error.message || (resetting ? 'Varsayılan içerik yüklenemedi.' : 'Bildirim içeriği kaydedilemedi.'), 'error');
        } finally {
            delete form.dataset.editorSaving;
            buttons.forEach(function (button) { button.disabled = false; });
            if (discard) discard.disabled = false;
        }
    });
}

function initNotificationContentTest(form, body) {
    const button = form.querySelector('[data-content-test]');
    if (!button) return;
    const recipient = form.querySelector('[data-content-test-recipient]');
    const feedback = form.querySelector('[data-content-test-feedback]');
    const emailCheck = document.createElement('input');
    emailCheck.type = 'email';
    emailCheck.required = true;
    const showFeedback = function (message, state) {
        feedback.textContent = message;
        feedback.dataset.state = state;
    };
    recipient?.addEventListener('input', function () {
        recipient.removeAttribute('aria-invalid');
        if (!button.disabled) showFeedback('', '');
    });
    button.addEventListener('click', async function () {
        if (recipient) {
            emailCheck.value = recipient.value.trim();
            if (!emailCheck.validity.valid) {
                showFeedback('Geçerli bir e-posta adresi girin.', 'error');
                recipient.setAttribute('aria-invalid', 'true');
                recipient.focus();
                return;
            }
        }
        if (!form.reportValidity()) return;
        syncAccountEmailEditor(body);
        if (renderNotificationVariableStatus(form).unknown.length) {
            form.querySelector('[data-variable-status]').focus();
            return;
        }
        const payload = new FormData(form);
        payload.set('action', 'test_content');
        button.disabled = true;
        showFeedback('Test gönderiliyor…', '');
        try {
            const result = await window.adminFetchJson(form.getAttribute('action'), {method: 'POST', body: payload, notifyError: false});
            showFeedback(result.message, 'success');
        } catch (error) {
            showFeedback(error.message || 'Test gönderilemedi.', 'error');
        } finally {
            button.disabled = false;
        }
    });
}

function initNotificationsPage() {
    const adminNotificationsPageData = getAdminNotificationsPageData();
    initNotificationEditorDrawer(adminNotificationsPageData);
    document.querySelectorAll('[data-notification-tablist]').forEach(initNotificationSectionTabs);
    initSiteBroadcastPreview();
    initNotificationComposerTemplates(adminNotificationsPageData);
    initNotificationTemplatePreviews(adminNotificationsPageData);
    initAccountEmailTemplates(adminNotificationsPageData);
    initAdminEmailTemplates(adminNotificationsPageData);
    initNotificationVariableControls();
    initNotificationStatusUi();
    initNotificationSenderPicker();
    initNotificationControlCenter(adminNotificationsPageData);
    initNotificationSubmissionState();
    initBulkEmailCampaigns(adminNotificationsPageData);
}

function initNotificationSectionTabs(list) {
    const form = list.closest('form');
    const tabs = Array.from(list.querySelectorAll('[role="tab"]'));
    const panels = tabs.map(function (tab) { return document.getElementById(tab.getAttribute('aria-controls')); });
    if (!form || !tabs.length || panels.some(function (panel) { return !form.contains(panel); })) return;
    if (list.dataset.initialized === '1') return;
    list.dataset.initialized = '1';
    const activate = function (index, focus) {
        tabs.forEach(function (tab, position) {
            const active = position === index;
            tab.classList.toggle('is-active', active);
            tab.setAttribute('aria-selected', String(active));
            tab.tabIndex = active ? 0 : -1;
            panels[position].hidden = !active;
        });
        if (focus) tabs[index].focus();
        panels[index].dispatchEvent(new Event('notification-section-shown'));
    };
    const selected = tabs.findIndex(function (tab) { return tab.getAttribute('aria-selected') === 'true'; });
    activate(Math.max(0, selected), false);
    list.hidden = false;
    tabs.forEach(function (tab, index) {
        tab.addEventListener('click', function () { activate(index, false); });
        tab.addEventListener('keydown', function (event) {
            let next;
            if (['ArrowRight', 'ArrowDown'].includes(event.key)) next = (index + 1) % tabs.length;
            if (['ArrowLeft', 'ArrowUp'].includes(event.key)) next = (index + tabs.length - 1) % tabs.length;
            if (event.key === 'Home') next = 0;
            if (event.key === 'End') next = tabs.length - 1;
            if (next !== undefined) { event.preventDefault(); activate(next, true); }
        });
    });
    form.addEventListener('invalid', function (event) {
        // Native validation reports the first invalid control, which must be visible.
        if (event.target !== form.querySelector(':is(input, select, textarea):invalid')) return;
        const index = panels.findIndex(function (panel) { return panel.hidden && panel.contains(event.target); });
        if (index !== -1) activate(index, false);
    }, true);
}

function initSiteBroadcastPreview() {
    const form = document.querySelector('[data-site-broadcast-form]');
    if (!form) return;
    const target = form.elements.namedItem('target_user_id');
    const audience = document.querySelector('[data-site-audience]');
    const update = function () {
        const value = function (name) { return form.querySelector('[name="' + name + '"]')?.value.trim() || ''; };
        const userId = target.value.replace(/^0+/, '');
        const recipient = userId ? 'Kullanıcı #' + userId : 'Tüm kullanıcılar';
        form.querySelector('[data-site-preview-recipient]').textContent = target.validity.valid ? recipient : 'Geçersiz kullanıcı ID';
        audience.textContent = target.validity.valid ? recipient + ' · site içi bildirim merkezinde görünür' : 'Geçerli bir kullanıcı ID girin.';
        form.querySelector('[data-site-preview-title]').textContent = value('title') || 'Bildirim başlığı';
        form.querySelector('[data-site-preview-message]').textContent = value('message') || 'İçeriği yazdığınızda bildirim burada görünür.';
        const link = form.querySelector('[data-site-preview-link]');
        link.textContent = value('link');
        link.hidden = !link.textContent;
    };
    form.addEventListener('input', update);
    form.addEventListener('change', update);
    update();
}

function initNotificationEditorDrawer(pageData) {
    if (pageData.editorDrawer) {
        return;
    }
    const modal = document.getElementById('notificationEditorDrawer');
    if (!modal || typeof modal.showModal !== 'function' || modal.dataset.initialized === '1') return;
    modal.dataset.initialized = '1';
    const frame = modal.querySelector('[data-editor-drawer-frame]');
    frame.notificationContentDrafts = new Map();
    const loading = modal.querySelector('[data-editor-drawer-loading]');
    let trigger = null;
    modal.addEventListener('close', function () {
        if (modal.open) return;
        frame.removeAttribute('src');
        if (trigger?.isConnected) trigger.focus({preventScroll: true});
    });
    const requestClose = function () {
        const form = frame.contentDocument?.querySelector('[data-notification-content-form]');
        if (form?.dataset.editorSaving === '1') return false;
        modal.close();
        return true;
    };
    modal.querySelector('[data-editor-drawer-close]').addEventListener('click', requestClose);
    modal.addEventListener('click', function (event) { if (event.target === modal) requestClose(); });
    modal.addEventListener('cancel', function (event) {
        event.preventDefault();
        requestClose();
    });
    frame.addEventListener('load', function () {
        if (!modal.open) return;
        loading.hidden = true;
        // Escape events inside an iframe do not bubble to its containing dialog.
        frame.contentDocument?.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !event.defaultPrevented && modal.open) {
                event.preventDefault();
                if (!requestClose()) event.target.focus?.({preventScroll: true});
            }
        });
    });
    document.addEventListener('click', function (event) {
        const link = event.target.closest('.notification-rule-edit');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0) return;
        const url = new URL(link.href, window.location.href);
        if (url.origin !== window.location.origin || url.searchParams.get('tab') !== 'content') return;
        event.preventDefault();
        trigger = link;
        const title = link.closest('[data-rule-row]')?.querySelector('strong')?.textContent || 'İçeriği düzenle';
        modal.querySelector('#notificationEditorDrawerTitle').textContent = title;
        url.searchParams.set('drawer', '1');
        loading.hidden = false;
        frame.src = url.toString();
        modal.showModal();
    });
}

window.adminPage.register('notifications', initNotificationsPage, {
    id: 'notifications-page',
    selector: '#adminNotificationsPageData'
});
