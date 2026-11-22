async (page) => {
    const base = 'http://localhost/turkmod/output/playwright/messages-refinement/';
    const output = 'output/playwright/messages-refinement/';
    const checks = [];
    const require = (ok, name) => { checks.push({name,ok}); if (!ok) throw new Error(name); };
    const fresh = async (width, height, name = 'fixture.html?thread=101') => {
        await page.setViewportSize({width, height});
        await page.goto(base + name);
        await page.waitForFunction(() => document.querySelector('[data-messages-root]').dataset.messagesPageReady === '1');
        await page.evaluate(() => document.fonts.ready);
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(resolve)));
    };
    for (const [width,height,name] of [[1366,900,'desktop'],[1024,768,'tablet'],[768,1024,'tablet-portrait'],[390,844,'mobile'],[320,740,'mobile-small']]) {
        await fresh(width,height);
        require(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), name + ': no horizontal page overflow');
        const composer = await page.locator('.messages-composer').boundingBox();
        require(composer.y + composer.height <= height, name + ': composer fits visible viewport');
        await page.screenshot({path:output + 'after-' + name + '.png', animations:'disabled'});
    }
    await fresh(1366,900);
    await page.evaluate(() => {
        document.documentElement.setAttribute('data-theme','dark');
        document.documentElement.setAttribute('data-theme-mode','dark');
        document.documentElement.setAttribute('data-bs-theme','dark');
    });
    await page.screenshot({path:output + 'after-dark.png', animations:'disabled'});
    await page.locator('[data-messages-new-chat-toggle]').click();
    await page.locator('#newChatModal').waitFor({state:'visible'});
    await page.waitForFunction(() => document.querySelector('[data-messages-user-search]') === document.activeElement);
    require(await page.locator('[data-messages-user-search]').evaluate(el => el === document.activeElement), 'new message dialog: initial keyboard focus');
    require(await page.locator('#newChatModal').evaluate(el => getComputedStyle(el).getPropertyValue('--msg-bg').trim() === '#191d25'), 'new message dialog: dark theme variables apply outside message root');
    await page.screenshot({path:output + 'after-dark-dialog.png', animations:'disabled'});
    await page.keyboard.press('Escape');
    require(!await page.locator('#newChatModal').isVisible(), 'new message dialog: Escape closes');
    await fresh(390,844,'fixture-empty.html');
    require(await page.locator('.messages-empty-state').isVisible(), 'empty inbox: helpful first-conversation state');
    require(await page.locator('[data-messages-new-chat-toggle]').evaluate(el => el.scrollWidth <= el.clientWidth), 'mobile new message button: label is not clipped by shared icon-button styles');
    await page.locator('[data-messages-new-chat-toggle]').click();
    require(await page.locator('#newChatModal').isVisible(), 'empty inbox: new conversation remains reachable');
    await page.screenshot({path:output + 'after-mobile-dialog.png', animations:'disabled'});
    await page.keyboard.press('Escape');
    await page.screenshot({path:output + 'after-empty-inbox.png', animations:'disabled'});
    await fresh(390,844);
    await page.emulateMedia({reducedMotion:'reduce'});
    await page.evaluate(() => window.messageFixture.realtime({type:'typing',thread_id:101,user_id:2}));
    require(await page.locator('.typing-dots .dot').first().evaluate(el => getComputedStyle(el).animationName === 'none'), 'typing indicator: respects reduced motion');
    await page.emulateMedia({reducedMotion:'no-preference'});
    return {ok:true,total:checks.length,checks,screenshots:output};
}
