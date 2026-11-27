function initLogsClearModal() {
    function openClearLogsModal(trigger) {
        const dialog = document.getElementById(trigger.dataset.clearLogsOpen || 'clearLogsModal');
        if (!dialog) return;
        window.adminModal.open(dialog, {
            bodyClass: 'ui-admin-dialog-open',
            initialFocus: '[data-clear-logs-cancel]',
            returnFocus: trigger
        });
    }

    async function clearLogsInBatches(form) {
        const progress = form.querySelector('[data-clear-logs-progress]');
        const numberFormat = new Intl.NumberFormat('tr-TR');
        progress.hidden = false;
        progress.textContent = 'Günlükler temizleniyor…';

        while (true) {
            const data = await window.adminAsync.submitForm(form, {
                notify: false,
                notifyError: false,
                prepareBody(body) {
                    body.set('operation', form.dataset.clearLogsOperation || '');
                }
            });

            if (!data?.ok || !data.operation) {
                throw new Error(data?.message || 'Temizleme ilerlemesi alınamadı.');
            }

            form.dataset.clearLogsOperation = data.operation;
            if (data.complete) return data;
            progress.textContent = numberFormat.format(data.deleted) + ' kayıt silindi. Temizleme devam ediyor…';
        }
    }

    function submitClearLogs(event) {
        event.preventDefault();
        const form = event.target;

        const button = form.querySelector('button[type="submit"]');
        if (form.dataset.clearLogsPending === '1' || button?.disabled) return false;
        form.dataset.clearLogsPending = '1';

        const dialog = form.closest('.log-clear-overlay');
        const usesBatches = form.hasAttribute('data-clear-logs-batches');
        const dismissButtons = form.querySelectorAll('[data-clear-logs-close]');
        if (usesBatches) {
            dialog.setAttribute('data-ui-modal-dismiss-locked', '');
            dismissButtons.forEach((control) => { control.disabled = true; });
        }

        const options = {
            button: button,
            loadingHtml: '<i class="bi bi-hourglass-split"></i> Siliniyor...',
            notify: false,
            notifyError: false
        };
        const cleanup = usesBatches
            ? window.adminAsync.run(options, () => clearLogsInBatches(form))
            : window.adminAsync.submitForm(form, options);

        cleanup
            .finally(() => {
                if (usesBatches) {
                    dialog.removeAttribute('data-ui-modal-dismiss-locked');
                    dismissButtons.forEach((control) => { control.disabled = false; });
                }
                delete form.dataset.clearLogsPending;
            })
            .then((data) => {
                if (!data) return;
                if (data.ok || data.success) {
                    window.adminModal.close(dialog);
                    window.location.reload();
                    return;
                }
                adminAlert(data.message || 'Bir hata oluştu.', { title: 'Hata', tone: 'danger' });
            })
            .catch((error) => {
                const message = error && error.message ? error.message : 'Bir bağlantı hatası oluştu. Lütfen tekrar deneyin.';
                const progress = form.querySelector('[data-clear-logs-progress]');
                if (progress) progress.textContent = message;
                adminAlert(message, { title: 'Hata', tone: 'danger' });
            });
        return false;
    }

    document.addEventListener('click', function (event) {
        const trigger = event.target.closest('[data-clear-logs-open]');
        if (trigger) {
            openClearLogsModal(trigger);
            return;
        }
        const close = event.target.closest('[data-clear-logs-close]');
        if (close) {
            const dialog = close.closest('.log-clear-overlay');
            if (dialog && !dialog.hasAttribute('data-ui-modal-dismiss-locked')) {
                window.adminModal.close(dialog);
            }
        }
    });

    document.querySelectorAll('[data-clear-logs-form], #clearLogsForm').forEach((form) => {
        form.addEventListener('submit', submitClearLogs);
    });
}

window.adminPage.register('*', initLogsClearModal, {
    id: 'logs-clear-modal',
    selector: '[data-clear-logs-form], #clearLogsForm, [data-clear-logs-open]'
});
