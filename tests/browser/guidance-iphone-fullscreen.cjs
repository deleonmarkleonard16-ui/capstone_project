// Run: node tests/browser/guidance-iphone-fullscreen.cjs
const { chromium } = require('../../storage/app/testing-browser/node_modules/playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const script = fs.readFileSync(path.join(__dirname, '../../public/js/guidance-assessment.js'), 'utf8');

async function setup(browser, { iphone, fullscreen, deny = false }) {
    const page = await browser.newPage({ userAgent: iphone ? 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1' : 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/130.0.0.0 Safari/537.36' });
    const calls = [];
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('http://guidance.test/**', route => {
        const url = new URL(route.request().url());
        calls.push({ path: url.pathname, body: route.request().postDataJSON() });
        if (url.pathname === '/submit') return route.fulfill({ json: { status: 'Under review' } });
        return route.fulfill({ json: { status: 'In-Progress', section_index: 0, answers: {} } });
    });
    await page.goto('http://guidance.test/exam');
    await page.setContent(`<div id="security-blackout" hidden></div><div id="assessment-lock"><h1 id="lock-title"></h1><p id="fullscreen-rule"></p><p id="fullscreen-security-rule"></p><p id="lock-message"></p><button id="start-assessment">Start</button></div>
        <section id="assessment-content" inert><span id="current-step-label"></span><form id="assessment-form" action="/submit" data-start="/start" data-progress="/progress" data-state="/state" data-strikes="/strikes" data-token="abc" data-started="false"><input name="_token" value="test"><fieldset id="answer-fields" disabled><div class="assessment-step" data-test="gad7"><div class="item-card"><label><input type="radio" name="answers[gad7][1]" value="2">Answer</label></div><button type="submit">Submit</button></div></fieldset></form><p id="submission-message"></p></section><section id="assessment-complete" hidden></section>`);
    await page.evaluate(({ fullscreen, deny }) => {
        Object.defineProperty(document, 'fullscreenEnabled', { configurable: true, value: fullscreen });
        Object.defineProperty(document, 'fullscreenElement', { configurable: true, writable: true, value: null });
        Object.defineProperty(document.documentElement, 'requestFullscreen', { configurable: true, value: fullscreen ? function () {
            if (deny) return Promise.reject(new Error('Fullscreen denied'));
            document.fullscreenElement = document.documentElement;
            return Promise.resolve();
        } : undefined });
    }, { fullscreen, deny });
    await page.addScriptTag({ content: script });
    return { page, calls, errors };
}

(async () => {
    const browser = await chromium.launch({ headless: true, channel: 'chrome' });
    try {
        const mobile = await setup(browser, { iphone: true, fullscreen: false });
        assert.equal(await mobile.page.locator('#start-assessment').textContent(), 'Start Assessment');
        assert.match(await mobile.page.locator('#fullscreen-rule').textContent(), /unavailable/);
        await mobile.page.locator('#start-assessment').click();
        await mobile.page.waitForFunction(() => document.getElementById('assessment-lock').hidden);
        await mobile.page.locator('input[type=radio]').check();
        await mobile.page.waitForFunction(() => document.getElementById('submission-message').textContent === 'Answers saved.');
        assert.equal(mobile.calls.find(c => c.path === '/progress').body.answers.gad7['1'], 2);
        await mobile.page.evaluate(() => document.dispatchEvent(new Event('fullscreenchange')));
        assert.equal(await mobile.page.locator('#answer-fields').evaluate(el => el.disabled), false);
        await mobile.page.evaluate(() => window.dispatchEvent(new Event('blur')));
        await mobile.page.waitForFunction(() => !document.getElementById('assessment-lock').hidden);
        await mobile.page.waitForTimeout(100);
        assert.ok(mobile.calls.some(c => c.path === '/strikes' && c.body.incident_type === 'focus_loss'));
        await mobile.page.locator('#start-assessment').click();
        await mobile.page.waitForFunction(() => document.getElementById('assessment-lock').hidden);
        await mobile.page.locator('button[type=submit]').click();
        await mobile.page.waitForFunction(() => !document.getElementById('assessment-complete').hidden);
        assert.equal(mobile.calls.find(c => c.path === '/submit').body.answers.gad7['1'], 2);
        assert.deepEqual(mobile.errors, []);
        await mobile.page.close();

        const desktop = await setup(browser, { iphone: false, fullscreen: true });
        await desktop.page.locator('#start-assessment').click();
        await desktop.page.waitForFunction(() => document.getElementById('assessment-lock').hidden);
        await desktop.page.evaluate(() => { document.fullscreenElement = null; document.dispatchEvent(new Event('fullscreenchange')); });
        await desktop.page.waitForFunction(() => !document.getElementById('assessment-lock').hidden);
        assert.equal(await desktop.page.locator('#answer-fields').evaluate(el => el.disabled), true);
        assert.deepEqual(desktop.errors, []);
        await desktop.page.close();

        const unsupportedDesktop = await setup(browser, { iphone: false, fullscreen: false });
        await unsupportedDesktop.page.locator('#start-assessment').click();
        await unsupportedDesktop.page.waitForFunction(() => document.getElementById('lock-message').textContent.includes('Fullscreen is required'));
        assert.equal(unsupportedDesktop.calls.filter(c => c.path === '/start').length, 0);
        assert.equal(await unsupportedDesktop.page.locator('#answer-fields').evaluate(el => el.disabled), true);
        await unsupportedDesktop.page.close();

        const denied = await setup(browser, { iphone: true, fullscreen: true, deny: true });
        await denied.page.locator('#start-assessment').click();
        await denied.page.waitForFunction(() => document.getElementById('lock-message').textContent.includes('Fullscreen denied'));
        assert.equal(denied.calls.filter(c => c.path === '/start').length, 0);
        assert.equal(await denied.page.locator('#answer-fields').evaluate(el => el.disabled), true);
        assert.deepEqual(denied.errors, []);
        await denied.page.close();
        console.log('PASS iPhone fallback, autosave, focus lock, resume and submit; desktop and denied fullscreen stay protected');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
