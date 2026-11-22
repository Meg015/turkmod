// Fixture-only API boundary: no requests reach real users or the application API.
window.messageFixture = {
    ...window.messageFixtureData,
    sent: [], searchRequests: [], listRequests: [], deferSearch: false, failSend: false, threadRequests: 0,
    realtime: null,
};
window.publicTopbarRealtime = {
    subscribe(callback) { window.messageFixture.realtime = callback; return () => {}; },
};
window.showToast = () => {};
window.publicFetchJson = async function (url, options = {}) {
    const fixture = window.messageFixture;
    const body = options.body;
    const params = new URL(url, location.origin).searchParams;
    const action = body ? body.get('action') : params.get('action');
    if (action === 'list') {
        fixture.listRequests.push(params.get('active_thread_id'));
        return { ok: true, threads: fixture.threads, unread_count: 3 };
    }
    if (action === 'thread') {
        fixture.threadRequests++;
        return { ok: true, thread: fixture.thread, messages: [...fixture.messages], unread_count: 3 };
    }
    if (action === 'history') return { ok: true, messages: [] };
    if (action === 'search') {
        const query = params.get('q');
        if (fixture.deferSearch) return new Promise(resolve => fixture.searchRequests.push({ query, resolve }));
        return { ok: true, users: [{ id: 2, name: 'Eren Yılmaz', avatar: fixture.thread.with_user_avatar }] };
    }
    if (action === 'send') {
        fixture.sent.push(body.get('body'));
        if (fixture.failSend) throw new Error('Örnek bağlantı hatası');
        const id = fixture.messages.length + 1;
        fixture.messages.push({ ...fixture.messages.at(-1), id, body: body.get('body'), is_read_by_recipient: false });
        return { ok: true, message_id: id, thread_id: 101 };
    }
    return { ok: true };
};
