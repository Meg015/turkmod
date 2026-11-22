async (page) => {
    const base = 'http://localhost/turkmod/output/playwright/messages-refinement/';
    const results = [];
    const check = (value, message) => { if (!value) throw new Error(message); };
    const fresh = async (width = 1366, height = 900, suffix = 'fixture.html') => {
        await page.setViewportSize({ width, height });
        const url = new URL(suffix, base);
        url.searchParams.set('test_run', String(Date.now()));
        await page.goto(url.href);
        await page.locator('[data-messages-root]').waitFor();
        if (!suffix.includes('nojs')) await page.waitForFunction(() => !!window.messageFixture?.realtime);
    };
    const test = async (name, run) => {
        try { await run(); results.push({ name, ok: true }); }
        catch (error) { results.push({ name, ok: false, error: error.message }); }
    };
    await test('Turkish conversation search and explicit no-results state', async () => {
        await fresh();
        const search = page.locator('[data-messages-sidebar-search-input]');
        await search.fill('ipek');
        check(await page.locator('[data-thread-item]:visible').count() === 1, 'ipek must find İpek Işık');
        await search.fill('bulunmayan-sohbet');
        check(await page.locator('[data-messages-no-results]').isVisible(), 'No-results feedback must be visible');
        await search.fill('');
        check(await page.locator('[data-thread-item]:visible').count() === 7, 'Clearing search restores all conversations');
    });
    await test('Deleting the only filtered conversation immediately shows no results', async () => {
        await fresh();
        await page.addScriptTag({ url: '/turkmod/assets/js/ui.js' });
        await page.evaluate(() => {
            const fetchFixture = window.publicFetchJson;
            window.publicFetchJson = (url, options) => {
                if (options?.body?.get('action') !== 'delete_thread') return fetchFixture(url, options);
                const id = Number(options.body.get('thread_id'));
                window.messageFixture.threads = window.messageFixture.threads.filter(thread => thread.thread_id !== id);
                return Promise.resolve({ ok: true, unread_count: 1 });
            };
        });
        const search = page.locator('[data-messages-sidebar-search-input]');
        await search.fill('ipek');
        const remove = page.locator('[data-thread-id="102"] [data-messages-thread-delete]');
        await remove.click();
        await page.getByRole('button', { name: 'Vazgeç' }).click();
        await page.locator('.app-dialog-overlay').waitFor({ state: 'detached' });
        check(await remove.isVisible(), 'Cancel must leave the conversation in place');
        await remove.click();
        await page.getByRole('button', { name: 'Kalıcı olarak sil' }).click();
        await remove.waitFor({ state: 'detached' });
        check(await page.locator('[data-messages-no-results]').isVisible(), 'The filtered list must show no results after deletion');
        await search.fill('');
        check(await page.locator('[data-thread-item]:visible').count() === 6, 'Other conversations must remain after deletion');
    });
    await test('Mobile inbox/chat navigation preserves draft and fits viewport', async () => {
        await fresh(390, 844);
        check(await page.locator('.messages-sidebar').isVisible(), 'Inbox must be the initial mobile view');
        check(!await page.locator('.messages-panel').isVisible(), 'Mobile must show only one pane');
        await page.locator('[data-thread-id="101"] a').click();
        check(!await page.locator('.messages-sidebar').isVisible(), 'Conversation must replace the list');
        await page.locator('.messages-composer-textarea').fill('Kaybolmayan taslak');
        const composer = await page.locator('.messages-composer').boundingBox();
        check(composer.y + composer.height <= 844, 'Composer must fit the viewport');
        await page.locator('[data-messages-back]').click();
        check(await page.locator('.messages-sidebar').isVisible(), 'Back must restore inbox');
        await page.locator('[data-thread-id="101"] a').click();
        check(await page.locator('.messages-composer-textarea').inputValue() === 'Kaybolmayan taslak', 'Draft must survive pane navigation');
    });
    await test('Mobile inbox does not acknowledge hidden messages; first reveal starts at latest message', async () => {
        await fresh(390, 844);
        check(await page.evaluate(() => window.messageFixture.threadRequests === 0), 'Initial hidden conversation must not be opened through the read-mutating endpoint');
        check(await page.evaluate(() => window.messageFixture.listRequests.every(id => id === '0')), 'Inbox requests must not acknowledge a hidden active thread');
        await page.evaluate(() => {
            const fixture = window.messageFixture;
            fixture.messages = Array.from({length:40}, (_,i) => ({...fixture.messages.at(-1),id:i+1,body:'Geçmiş sohbet mesajı ' + i}));
        });
        await page.locator('[data-thread-id="101"] a').click();
        await page.waitForFunction(() => document.querySelectorAll('article.msg').length === 40);
        check(await page.locator('[data-messages-stream]').evaluate(el => el.scrollHeight - el.scrollTop - el.clientHeight < 5), 'First reveal must land at latest message');
        await page.locator('[data-messages-back]').click();
        await page.evaluate(() => {
            window.previousThreadRequests = window.messageFixture.threadRequests;
            window.messageFixture.realtime({type:'new_message',thread_id:101});
        });
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(resolve)));
        check(await page.evaluate(() => window.messageFixture.threadRequests === window.previousThreadRequests), 'Incoming hidden messages must not trigger read-mutating thread requests');
        check(await page.evaluate(() => window.messageFixture.listRequests.at(-1) === '0'), 'Returning to inbox must stop acknowledging the active thread');
    });
    await test('Unchanged polling preserves message elements and keyboard focus', async () => {
        await fresh();
        await page.waitForFunction(() => !!document.querySelector('.msg-options-btn'));
        await page.evaluate(() => {
            window.savedMessageNode = document.querySelector('article.msg');
            document.querySelector('.msg-options-btn').focus();
            window.savedMenuButton = document.activeElement;
            window.messageFixture.realtime({ type: 'new_message', thread_id: 101 });
        });
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(resolve)));
        check(await page.evaluate(() => window.savedMessageNode === document.querySelector('article.msg')), 'Unchanged polling replaced the message DOM');
        check(await page.evaluate(() => document.activeElement === window.savedMenuButton), 'Polling lost keyboard focus');
    });
    await test('Typing updates keep an open message menu and its focus', async () => {
        await fresh();
        const menu = page.locator('[data-message-id="5"] .msg-options-btn');
        await menu.focus();
        await menu.press('Enter');
        check(await menu.getAttribute('aria-expanded') === 'true', 'Message menu must be open before the typing event');
        await page.evaluate(() => window.messageFixture.realtime({type:'typing',thread_id:101,user_id:2}));
        await page.getByRole('status').filter({ hasText: 'yazıyor' }).waitFor({ timeout: 2000 });
        check(await menu.getAttribute('aria-expanded') === 'true', 'Typing closed the open menu');
        check(await menu.evaluate(el => el === document.activeElement), 'Typing stole keyboard focus');
        await page.evaluate(() => window.messageFixture.realtime({type:'stop_typing',thread_id:101,user_id:2}));
        check(await page.getByRole('status').filter({ hasText: 'yazıyor' }).count() === 0, 'Typing indicator must disappear after stop');
        check(await menu.getAttribute('aria-expanded') === 'true', 'Ending typing closed the open menu');
    });
    await test('The first conversation message can show a typing indicator', async () => {
        await fresh(390, 844);
        await page.evaluate(() => { window.messageFixture.messages = []; });
        await page.locator('[data-thread-id="101"] a').click();
        await page.locator('.messages-stream-empty').waitFor();
        await page.evaluate(() => window.messageFixture.realtime({type:'typing',thread_id:101,user_id:2}));
        check(await page.getByRole('status').filter({ hasText: 'yazıyor' }).isVisible(), 'Typing feedback is missing from a conversation with no messages');
    });
    await test('Loading older messages preserves where the reader moved during the request', async () => {
        await fresh();
        await page.evaluate(() => {
            const fixture = window.messageFixture;
            const sample = fixture.messages.at(-1);
            fixture.messages = Array.from({length:40}, (_, index) => ({...sample,id:51+index,body:'Mevcut mesaj ' + index}));
            const fetchFixture = window.publicFetchJson;
            window.publicFetchJson = (url, options) => {
                if (new URL(url).searchParams.get('action') !== 'history') return fetchFixture(url, options);
                return new Promise(resolve => {
                    fixture.finishHistory = () => resolve({ok:true,messages:Array.from({length:20}, (_, index) => ({...sample,id:31+index,body:'Eski mesaj ' + index}))});
                });
            };
            fixture.realtime({type:'new_message',thread_id:101});
        });
        await page.locator('[data-message-id="90"]').waitFor();
        await page.locator('[data-messages-stream]').evaluate(el => {
            el.scrollTop = 0;
            el.dispatchEvent(new Event('scroll'));
        });
        await page.waitForFunction(() => !!window.messageFixture.finishHistory, null, {timeout: 2000});
        const anchor = page.locator('[data-message-id="60"]');
        const before = await anchor.evaluate(el => {
            const stream = el.closest('[data-messages-stream]');
            stream.scrollTop += el.getBoundingClientRect().top - stream.getBoundingClientRect().top - 20;
            return el.getBoundingClientRect().top;
        });
        await page.evaluate(() => window.messageFixture.finishHistory());
        await page.locator('[data-message-id="31"]').waitFor();
        const after = await anchor.evaluate(el => el.getBoundingClientRect().top);
        check(Math.abs(after - before) < 2, 'History load moved the reader away from the current message');
    });
    await test('Initial server rendering separates same-sender messages across dates', async () => {
        await fresh(1366, 900, 'fixture-nojs.html');
        check(await page.locator('[data-message-id="1"]').evaluate(el => el.classList.contains('msg-group-last')), 'Previous day must end a group');
        check(await page.locator('[data-message-id="2"]').evaluate(el => el.classList.contains('msg-group-first')), 'New day must start a group');
        check(await page.locator('.msg-options-btn').count() > 0, 'Initial recent messages need accessible actions before polling');
    });
    await test('Delayed user-search response cannot overwrite a newer query', async () => {
        await fresh();
        await page.locator('[data-messages-new-chat-toggle]').click();
        await page.evaluate(() => { window.messageFixture.deferSearch = true; });
        const search = page.locator('[data-messages-user-search]');
        await search.fill('Eren');
        await page.waitForFunction(() => window.messageFixture.searchRequests.length === 1);
        await search.fill('Mert');
        await page.waitForFunction(() => window.messageFixture.searchRequests.length === 2);
        await page.evaluate(() => window.messageFixture.searchRequests[1].resolve({ users: [{id:3,name:'Mert Kaya'}] }));
        await page.locator('.messages-search-item').filter({ hasText: 'Mert Kaya' }).waitFor();
        await page.evaluate(() => window.messageFixture.searchRequests[0].resolve({ users: [{id:2,name:'Eren Yılmaz'}] }));
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(resolve)));
        check((await page.locator('[data-messages-search-results]').innerText()).includes('Mert Kaya'), 'Stale Eren response replaced Mert results');
    });
    await test('Rejected first message reopens the form with the unchanged draft', async () => {
        await fresh(390, 844, 'fixture-failed-start.html');
        const dialog = page.getByRole('dialog', {name:'Yeni Mesaj'});
        check(await dialog.isVisible(), 'The new message dialog must reopen after a server rejection');
        check(await dialog.getByRole('textbox', {name:'Mesajınız'}).inputValue() === '\nİlk mesaj <örnek>\nİkinci satır', 'The first-message draft lost or changed text');
        check(await dialog.getByRole('textbox', {name:'Kullanıcı Ara'}).inputValue() === 'Eren "Yılmaz"', 'Recipient search text must be restored');
        check(await dialog.getByRole('alert').isVisible(), 'Retry must display the server error in the open dialog');
        check(await dialog.locator('[data-messages-target-user-id]').inputValue() === '', 'Recipient must be selected again after the server rejected the previous choice');
    });
    await test('IME Enter does not submit; successful send clears text and disables empty send', async () => {
        await fresh();
        const textarea = page.locator('.messages-composer-textarea');
        await textarea.fill('Tamamlanmamış metin');
        await textarea.dispatchEvent('keydown', { key: 'Enter', code: 'Enter', isComposing: true });
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(resolve)));
        check(await page.evaluate(() => window.messageFixture.sent.length) === 0, 'IME confirmation sent an unfinished message');
        await textarea.fill('Yeni mesaj');
        await textarea.press('Enter');
        await page.waitForFunction(() => document.querySelector('.messages-composer-textarea').value === '');
        check(await page.locator('.messages-composer button[type="submit"]').isDisabled(), 'Empty composer should disable send');
    });
    await test('Failed send preserves draft and allows retry', async () => {
        await fresh();
        await page.evaluate(() => { window.messageFixture.failSend = true; });
        const textarea = page.locator('.messages-composer-textarea');
        await textarea.fill('Tekrar gönderilecek metin');
        await textarea.press('Enter');
        await page.waitForFunction(() => window.messageFixture.sent.length === 1 && !document.querySelector('.messages-composer button').disabled);
        check(await textarea.inputValue() === 'Tekrar gönderilecek metin', 'Failed send discarded draft');
    });
    await test('320px viewport wraps unbroken text and exposes mobile actions', async () => {
        await fresh(320, 740, 'fixture.html?thread=101');
        await page.evaluate(() => {
            window.messageFixture.messages.at(-1).body = 'https://example.com/' + 'long-url-segment'.repeat(30);
            window.messageFixture.realtime({ type:'new_message',thread_id:101 });
        });
        await page.waitForFunction(() => document.querySelector('[data-message-id="5"] .msg-body').textContent.length > 300);
        check(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), 'Horizontal page overflow at 320px');
        check(await page.locator('.messages-composer').isVisible(), 'Composer must remain available');
        const menu = page.locator('.msg-options-btn').last();
        check(await menu.evaluate(el => Number(getComputedStyle(el.parentElement).opacity) > 0), 'Actions must not require hover on a phone');
    });
    for (const result of results) console.log((result.ok ? 'PASS ' : 'FAIL ') + result.name + (result.error ? ': ' + result.error : ''));
    return { ok: results.every(r => r.ok), passed: results.filter(r => r.ok).length, total: results.length, results };
}
