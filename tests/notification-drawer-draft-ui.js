async (activePage) => {
    const page = await activePage.context().newPage();
    const origin = 'http://localhost';
    const path = '/turkmod/output/playwright/notification-draft-fixture';
    const version = '?draft_test=' + Date.now();
    const script = origin + '/turkmod/admin/assets/notifications-page.js' + version;
    const styles = '<link rel="stylesheet" href="/turkmod/admin/assets/admin.css"><link rel="stylesheet" href="/turkmod/admin/assets/notification-workspace.css' + version + '">';
    const editor = channel => `${path}?tab=content&channel=${channel}`;
    let rejectReset = true;
    let savedMessage = 'Varsayılan mesaj';
    let browserConfirmations = 0;
    await page.route('**/notification-draft-fixture*', async route => {
        const url = new URL(route.request().url());
        const channel = url.searchParams.get('channel');
        const bootstrap = '<script>window.adminPage={register(){}};</script><script src="' + script + '"></script>';
        const html = channel ? `
            <section class="notification-control-center">
                <nav class="notification-content-tabs"><a href="${editor('site')}&drawer=1">Site içi</a><a href="${editor('email')}&drawer=1">E-posta</a></nav>
                <form data-notification-content-form action="${editor(channel)}&drawer=1" method="post">
                    <div class="notification-editor-tabs"></div>
                    <input type="hidden" name="action" value="save_content">
                    <textarea name="message">${channel === 'site' ? savedMessage : 'Varsayılan e-posta'}</textarea>
                    <div class="notification-editor-footer">
                        <span role="status" data-content-status></span>
                        <button type="submit" name="action" value="save_content">İçeriği kaydet</button>
                        <button type="submit" name="action" value="reset_content">Varsayılana dön</button>
                        <button type="button" class="ui-admin-btn" data-content-discard-draft hidden>Taslağı sil</button>
                    </div>
                </form>
            </section>
            ${bootstrap}
            <script>window.adminFetchJson = (url, {body}) => window.parent.postDraftFixture(String(url), body.get('action'), body.get('message')); initNotificationContentDraft(document.querySelector('form'), document.querySelector('textarea')); document.body.dataset.ready = '1';</script>` : `
            <a class="notification-rule-edit" href="${editor('site')}">Düzenle</a>
            <dialog id="notificationEditorDrawer"><section>
                <h2 id="notificationEditorDrawerTitle"></h2>
                <button type="button" data-editor-drawer-close>Kapat</button>
                <span data-editor-drawer-loading>Yükleniyor</span>
                <iframe data-editor-drawer-frame title="Bildirim içeriğini düzenle"></iframe>
            </section></dialog>
            ${bootstrap}<script>initNotificationEditorDrawer({});</script>`;
        await route.fulfill({contentType:'text/html; charset=utf-8', body:'<!doctype html><html lang="tr"><head>' + styles + '</head><body>' + html + '</body></html>'});
    });
    await page.exposeFunction('postDraftFixture', (url, action, message) => {
        if (new URL(url).searchParams.get('drawer') !== '1') throw new Error('İstek düzenleyicinin form adresine gönderilmedi.');
        if (action === 'reset_content' && rejectReset) throw new Error('Sıfırlama başarısız');
        savedMessage = action === 'reset_content' ? 'Varsayılan mesaj' : message;
        return {message:'İşlem tamamlandı.'};
    });
    page.on('dialog', dialog => {
        browserConfirmations++;
        return dialog.accept();
    });
    await page.goto(origin + path);
    const open = page.getByRole('link', {name:'Düzenle'});
    const close = page.getByRole('button', {name:'Kapat'});
    const frame = page.frameLocator('[data-editor-drawer-frame]');
    const message = frame.locator('[name="message"]');
    const expectValue = async expected => {
        await frame.locator('body[data-ready="1"]').waitFor();
        const actual = await message.inputValue();
        if (actual !== expected) throw new Error(`Beklenen taslak: ${expected}. Ekrandaki: ${actual}`);
    };
    await open.click();
    await expectValue('Varsayılan mesaj');
    const discard = frame.locator('[data-content-discard-draft]');
    if (await discard.isVisible()) {
        const state = await discard.evaluate(button => ({hidden:button.hidden,display:getComputedStyle(button).display,styles:[...document.styleSheets].map(sheet => [sheet.href, sheet.cssRules.length])}));
        throw new Error('Düzenleme başlamadan taslak düğmesi görünüyor. ' + JSON.stringify(state));
    }
    await message.fill('Kaydedilmemiş site taslağı');
    await close.click();
    if (browserConfirmations) throw new Error('Panel kapanırken tarayıcı onayı açıldı.');
    await open.click();
    await expectValue('Kaydedilmemiş site taslağı');
    await frame.getByRole('link', {name:'E-posta'}).click();
    await expectValue('Varsayılan e-posta');
    await message.fill('Kaydedilmemiş e-posta taslağı');
    await frame.getByRole('link', {name:'Site içi'}).click();
    await expectValue('Kaydedilmemiş site taslağı');
    await frame.getByRole('button', {name:'Varsayılana dön'}).click();
    await frame.getByRole('status').filter({hasText:'Sıfırlama başarısız'}).waitFor();
    await expectValue('Kaydedilmemiş site taslağı');
    rejectReset = false;
    await frame.getByRole('button', {name:'Varsayılana dön'}).click();
    await frame.locator('textarea').filter({hasText:'Varsayılan mesaj'}).waitFor();
    await expectValue('Varsayılan mesaj');
    await frame.getByRole('link', {name:'E-posta'}).click();
    await expectValue('Kaydedilmemiş e-posta taslağı');
    await frame.getByRole('button', {name:'Taslağı sil'}).click();
    await expectValue('Varsayılan e-posta');
    await frame.getByRole('link', {name:'Site içi'}).click();
    await message.fill('Sunucuya kaydedilecek içerik');
    await frame.getByRole('button', {name:'İçeriği kaydet'}).click();
    await frame.getByRole('status').filter({hasText:'İşlem tamamlandı.'}).waitFor();
    await close.click();
    await open.click();
    await expectValue('Sunucuya kaydedilecek içerik');
    if (await frame.getByRole('button', {name:'Taslağı sil'}).isVisible()) throw new Error('Kaydedilen içerik hâlâ taslak olarak görünüyor.');
    if (browserConfirmations) throw new Error('Editör tarayıcı onayı açtı.');
    return {ok:true, checks:['drawer reopen','channel isolation','failed reset preserves draft','successful reset clears draft','explicit discard','saved content clears draft','no browser confirmation']};
}
