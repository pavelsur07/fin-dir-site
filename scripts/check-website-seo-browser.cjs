// Только dev: POST /lead и внешняя Метрика перехватываются, заявки не сохраняются.
const assert = require('node:assert/strict');
const puppeteer = require('/usr/src/app/node_modules/puppeteer');

(async () => {
    const browser = await puppeteer.launch({headless: true, args: ['--no-sandbox', '--disable-dev-shm-usage']});
    try {
        const page = await browser.newPage();
        let leadStatus = 422;
        await page.setRequestInterception(true);
        page.on('request', request => {
            const url = new URL(request.url());
            if (url.hostname !== 'localhost') {
                if (url.href === 'https://mc.yandex.ru/metrika/tag.js') {
                    return request.respond({status: 200, contentType: 'application/javascript', body: ''});
                }
                return request.abort();
            }
            if (url.pathname === '/lead' && request.method() === 'POST') {
                return request.respond({status: leadStatus, contentType: 'application/json', body: JSON.stringify(
                    leadStatus === 201 ? {id: 'browser-check'} : {errors: {name: 'Укажите имя'}},
                )});
            }
            request.continue();
        });
        for (const width of [320, 375, 768, 1024, 1440]) {
            await page.setViewport({width, height: 900});
            const response = await page.goto('http://localhost:8001/', {waitUntil: 'networkidle0'});
            assert.equal(response.status(), 200);
            await page.evaluate(() => document.fonts.ready);
            await page.$eval('[aria-labelledby="home-team-title"]', node => node.scrollIntoView());
            await page.waitForFunction(() => [...document.querySelectorAll('[aria-labelledby="home-team-title"] img')].every(img => img.complete && img.naturalWidth > 0));
            const result = await page.evaluate(() => {
                const heading = document.querySelector('#home-hero-title');
                const phrase = document.createRange();
                phrase.selectNodeContents(heading.querySelector('span'));
                return {
                    headingRight: heading.getBoundingClientRect().right,
                    phraseRects: [...phrase.getClientRects()].map(rect => ({top: rect.top, left: rect.left, right: rect.right})),
                    overflow: document.documentElement.scrollWidth > innerWidth,
                    images: [...document.querySelectorAll('[aria-labelledby="home-team-title"] img')].map(img => img.currentSrc),
                    hero: document.querySelector('#home-hero-title').closest('section').querySelector('img').currentSrc,
                    canonical: document.querySelector('link[rel="canonical"]').href,
                    metrika: (window.ym?.a || []).some(args => args[0] === '105455340' && args[1] === 'init'),
                };
            });
            assert.equal(result.overflow, false);
            assert.ok(result.headingRight <= width, `Заголовок выходит за экран ${width}px`);
            const phraseLines = new Set(result.phraseRects.map(rect => Math.round(rect.top))).size;
            // Первый заголовок из текущего макета.
            assert.ok(phraseLines >= 1 && phraseLines <= (width < 768 ? 2 : 1), `Неверный перенос фразы на ${width}px: ${phraseLines}`);
            assert.ok(result.phraseRects.every(rect => rect.left >= 0 && rect.right <= result.headingRight + 1), `Фраза выходит за колонку заголовка ${width}px`);
            assert.equal(result.canonical, 'https://vashfindir.ru/');
            assert.equal(result.metrika, false, "Метрика до согласия");
            assert.equal(result.images.length, 4);
            assert.ok(result.images.every(src => src.endsWith('.webp')));
            assert.ok(/\.(avif|webp)$/.test(result.hero));
            console.log(`Главная ${width}px: layout, responsive images, SEO, no Metrika before consent OK`);
        }
        for (const [width, height] of [[320, 568], [375, 667], [1366, 768]]) {
            await page.setViewport({width, height, isMobile: width < 768, hasTouch: width < 768});
            await page.goto('http://localhost:8001/', {waitUntil: 'networkidle0'});
            await page.evaluate(() => localStorage.clear());
            await page.reload({waitUntil: 'networkidle0'});
            const notice = await page.evaluate(() => {
                const cookie = document.getElementById('cookieNotice');
                const card = cookie.firstElementChild.getBoundingClientRect();
                const cta = document.querySelector('main [data-vf-lead-modal-open]').getBoundingClientRect();
                const necessary = document.getElementById('cookieNecessary').getBoundingClientRect();
                const accept = document.getElementById('cookieAccept').getBoundingClientRect();
                return {
                    visible: !cookie.hidden,
                    position: getComputedStyle(cookie).position,
                    overlaps: card.top < cta.bottom && card.bottom > cta.top && card.left < cta.right && card.right > cta.left,
                    equalButtons: necessary.width === accept.width && necessary.height === accept.height,
                    ctaVisible: cta.top >= 0 && cta.bottom <= innerHeight,
                };
            });
            assert.equal(notice.visible, true);
            assert.equal(notice.overlaps, false, `Cookie перекрывает CTA: ${width}px`);
            assert.equal(notice.equalButtons, true);
            if (width < 768) {
                assert.equal(notice.position, 'static');
                assert.equal(notice.ctaVisible, true, 'Кнопка записи видна до выбора cookie');
            }

            await page.click('#cookieNecessary');
            await page.waitForFunction(() => document.getElementById('cookieNotice').hidden);
            assert.equal(await page.evaluate(() => window.VF_CONSENT.choice()), 'necessary');
            assert.equal(await page.evaluate(() => typeof window.ym), 'undefined');
            await page.click('main a[href="#home-team-title"]');
            await page.waitForFunction(() => {
                const title = document.getElementById('home-team-title').getBoundingClientRect();
                const header = document.querySelector('[data-vf-component="navbar"]').getBoundingClientRect();
                return title.top >= header.bottom && title.bottom < innerHeight;
            });
            assert.equal(await page.$eval('[data-vf-lead-modal]', node => node.open), false);
            await page.click('main [data-vf-lead-modal-open]');
            await page.waitForFunction(() => document.querySelector('[data-vf-lead-modal]').open);
            const modal = await page.evaluate(() => {
                const dialog = document.querySelector('[data-vf-lead-modal]');
                const scroller = dialog.querySelector('[data-vf-lead-modal-scroll]');
                const close = dialog.querySelector(':scope > button[data-vf-lead-modal-close]');
                const before = close.getBoundingClientRect().top;
                scroller.scrollTop = scroller.scrollHeight;
                const after = close.getBoundingClientRect();
                return {before, top: after.top, bottom: after.bottom, overflow: dialog.scrollWidth > dialog.clientWidth};
            });
            assert.ok(Math.abs(modal.before - modal.top) < 1 && modal.top >= 0 && modal.bottom <= height, 'Закрытие окна доступно при прокрутке');
            assert.equal(modal.overflow, false);
            await page.click('dialog[open] label:has(input[name="contact_type"][value="telegram"])');
            assert.equal(await page.$eval('#lead-modal-contact', node => node.placeholder), '@username');
            assert.ok((await page.$eval('[data-vf-lead-modal-response-time]', node => node.textContent)).includes('Свяжемся'));
            await page.click('dialog[open] > button[data-vf-lead-modal-close]');
            await page.waitForFunction(() => !document.querySelector('[data-vf-lead-modal]').open);
            assert.ok(await page.evaluate(() => [...document.querySelectorAll('form[data-vf-lead-form]')].every(form => {
                const agreement = form.querySelector('input[name="agreement"]');
                const submit = form.querySelector('button[type="submit"]');
                return agreement.required && !agreement.checked && Boolean(agreement.compareDocumentPosition(submit) & Node.DOCUMENT_POSITION_FOLLOWING);
            })));
            await page.click('[data-vf-cookie-settings]');
            await page.waitForFunction(() => !document.getElementById('cookieNotice').hidden);
            await page.click('#cookieNecessary');
            await page.waitForFunction(() => document.getElementById('cookieNotice').hidden);
            assert.ok(await page.evaluate(() => document.activeElement.matches('[data-vf-cookie-settings]')));
            await page.reload({waitUntil: 'networkidle0'});
            assert.equal(await page.$eval('#cookieNotice', node => node.hidden), true);
            console.log(`Заявки и cookie ${width}×${height}: OK`);
        }
        await page.setViewport({width: 375, height: 900, isMobile: true, hasTouch: true});
        await page.goto('http://localhost:8001/', {waitUntil: 'networkidle0'});
        await page.click('[data-vf-menu-open]');
        assert.equal(await page.$eval('[data-vf-menu-dialog]', node => node.open), true);
        await page.click('[data-vf-menu-close]');
        await page.waitForFunction(() => !document.querySelector('[data-vf-menu-dialog]').open);
        await page.click('[data-vf-cookie-settings]');
        await page.click('#cookieAccept');
        await page.waitForFunction(() => document.querySelector('#cookieNotice').hidden && window.ym?.a?.length);
        assert.equal(await page.evaluate(() => window.VF_CONSENT.choice()), 'all');
        // Проверяем вызов цели в браузере, без передачи событий в production-счётчик.
        await page.evaluate(() => {
            window.seoGoals = [];
            window.ym = (...args) => window.seoGoals.push(args);
            document.querySelector('[data-vf-lead-form]').dispatchEvent(new Event('submit', {cancelable: true}));
        });
        await page.waitForFunction(() => !document.querySelector('[data-vf-lead-error]').hidden);
        assert.equal(await page.evaluate(() => window.seoGoals.length), 0);
        assert.equal(await page.$eval('[name="name"]', node => node.getAttribute('aria-invalid')), 'true');
        leadStatus = 201;
        await page.evaluate(() => document.querySelector('[data-vf-lead-form]').dispatchEvent(new Event('submit', {cancelable: true})));
        await page.waitForFunction(() => !document.querySelector('[data-vf-lead-success]').hidden);
        assert.deepEqual(await page.evaluate(() => window.seoGoals), [['105455340', 'reachGoal', 'lead_form_submit']]);
        console.log('Меню, cookie, цель заявки после 201 и отсутствие цели после 422: OK');
        for (const [path, status] of [['/about', 200], ['/services', 200], ['/services/finansovyy-direktor-na-autsorsinge', 200], ['/gazeta', 200], ['/privacy', 200], ['/seo-check-missing-page', 404]]) {
            const response = await page.goto('http://localhost:8001' + path, {waitUntil: 'domcontentloaded'});
            assert.equal(response.status(), status, path);
            console.log(`${path}: HTTP ${status}`);
        }
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
