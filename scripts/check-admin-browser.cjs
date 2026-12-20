// Реальный браузер + HTML, отрендеренный Symfony на откатываемых тестовых данных.
// Не отправляет формы и не обращается к production. Запуск: make admin-browser-check.
const fs = require('node:fs');
const assert = require('node:assert/strict');
const {crc32} = require('node:zlib');
const {createHash} = require('node:crypto');
const {chromium} = require('playwright');

const root = '/workspace/site/var/tests/admin-browser';
const names = ['login', 'dashboard', 'posts', 'cases', 'leads', 'post-form', 'case-form', 'lead-card', 'settings-bitrix24', 'users', 'user-form', 'password'];
const origin = 'http://127.0.0.1:8001';

async function load(page, name) {
    await page.goto(`${origin}/__admin_fixture/${name}`, {waitUntil: 'networkidle'});
    await page.evaluate(() => document.fonts.ready);
}

async function checkPage(page, name) {
    const state = await page.evaluate(() => ({
        width: innerWidth,
        scroll: document.documentElement.scrollWidth,
        styles: [...document.querySelectorAll('link[rel="stylesheet"]')].map(el => el.getAttribute('href')),
        scripts: [...document.querySelectorAll('script[src]')].map(el => el.getAttribute('src')),
    }));
    assert.ok(state.scroll <= state.width + 1, `${name}: horizontal overflow ${JSON.stringify(state)}`);
    assert.ok(state.styles.length === 1 && state.styles[0].startsWith('/assets/admin/'), `${name}: CSS isolation`);
    assert.ok(state.scripts.every(src => src.startsWith('/assets/admin/')), `${name}: JS isolation`);
}

async function checkControlScale(page, name, scale = 1) {
    const controls = await page.locator('.admin-content input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"]), .admin-content select, .admin-content textarea, .admin-content button[type="submit"], .admin-content a.inline-flex, .admin-content h1, .admin-checkbox label').evaluateAll(elements => elements.filter(el => el.getClientRects().length).map(el => {
        const style = getComputedStyle(el);
        return {tag: el.tagName, font: parseFloat(style.fontSize), line: parseFloat(style.lineHeight), height: el.getBoundingClientRect().height, checkbox: el.matches('.admin-checkbox label'), chip: !!el.closest('[data-admin-filter-tabs]')};
    }));
    for (const control of controls) {
        if (control.tag === 'H1') {
            assert.equal(control.font, 24 * scale, `${name}: page heading size`);
            assert.equal(control.line, 32 * scale, `${name}: page heading line height`);
            continue;
        }
        // Компактная шкала ADMIN_RULES.md: контролы 36px, чипы-фильтры 32px (WCAG 2.2 AA -- от 24px).
        assert.ok(control.height >= (control.chip ? 32 : 36) * scale - 1, `${name}: control target ${JSON.stringify(control)}`);
        assert.equal(control.font, 14 * scale, `${name}: control font ${JSON.stringify(control)}`);
        // Нативный select в Chromium сообщает normal вместо числового line-height.
        if (control.tag !== 'SELECT') assert.equal(control.line, 20 * scale, `${name}: control line height`);
        if (control.tag === 'TEXTAREA') assert.ok(control.height >= 96 * scale, `${name}: textarea size`);
    }
}

async function clickMenuButton(page, button) {
    await button.scrollIntoViewIfNeeded();
    await button.focus();
    // Даём завершиться прокрутке, вызванной автоматизацией, до открытия меню.
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    await button.click();
}

async function checkMenu(page, name) {
    const table = page.locator('table');
    assert.ok(await table.evaluate(el => el.getBoundingClientRect().width >= 719), `${name}: readable table width`);
    const button = page.locator('button[data-admin-menu-toggle]').last();
    await button.scrollIntoViewIfNeeded();
    const id = await button.getAttribute('popovertarget');
    const menu = page.locator(`[id="${id}"]`);
    assert.equal(await menu.isVisible(), false, `${name}: menu initially hidden`);
    await button.focus();
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    await page.keyboard.press('Enter');
    await menu.waitFor({state: 'visible'});
    await page.waitForFunction(id => {
        const box = document.getElementById(id).getBoundingClientRect();
        return box.left >= 15 && box.top >= 15 && box.right <= innerWidth - 15 && box.bottom <= innerHeight - 15;
    }, id, {timeout: 3000}).catch(async error => {
        console.error(name, await menu.evaluate(el => ({box: el.getBoundingClientRect().toJSON(), width: innerWidth, height: innerHeight, style: el.getAttribute("style"), display: getComputedStyle(el).display, position: getComputedStyle(el).position})));
        throw error;
    });
    await menu.evaluate(el => { el.scrollTop = el.scrollHeight; });
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    assert.ok(await menu.evaluate(el => el.matches(':popover-open')), `${name}: internal scrolling keeps menu open`);
    await menu.evaluate(el => { el.scrollTop = 0; });
    const itemStyles = await menu.locator('a, button').evaluateAll(items => items.map(item => {
        const style = getComputedStyle(item);
        return {
            text: item.textContent.trim(),
            border: style.borderTopWidth,
            align: style.textAlign,
            decoration: style.textDecorationLine,
            height: item.getBoundingClientRect().height,
        };
    }));
    for (const item of itemStyles) {
        assert.equal(item.border, '0px', `${name}: ${item.text} should look like a menu item`);
        assert.equal(item.align, 'left', `${name}: ${item.text} alignment`);
        assert.equal(item.decoration, 'none', `${name}: ${item.text} decoration`);
        assert.ok(item.height >= 35, `${name}: ${item.text} target`);
    }
    const topLayer = await menu.evaluate(el => {
        const box = el.getBoundingClientRect();
        const hit = document.elementFromPoint(box.left + box.width / 2, box.top + Math.min(25, box.height / 2));
        return el.matches(':popover-open') && (hit === el || el.contains(hit));
    });
    assert.ok(topLayer, `${name}: menu clipped or covered`);
    if (fs.existsSync('/artifacts') && name === 'leads 320x900') {
        await page.screenshot({path: '/artifacts/leads-menu-320.png'});
    }
    await page.keyboard.press('Tab');
    assert.ok(await menu.evaluate(el => el.contains(document.activeElement)), `${name}: Tab enters menu`);
    await page.keyboard.press('Escape');
    await menu.waitFor({state: 'hidden'});
    assert.ok(await button.evaluate(el => el === document.activeElement), `${name}: Escape restores focus`);
    await clickMenuButton(page, button);
    await menu.waitFor({state: 'visible'});
    const firstButton = page.locator('button[data-admin-menu-toggle]').first();
    await firstButton.focus();
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    await page.keyboard.press('Enter');
    await menu.waitFor({state: 'hidden'});
    await page.locator('[data-admin-row-menu]:popover-open').waitFor({state: 'visible'});
    assert.equal(await page.locator('[data-admin-row-menu]:popover-open').count(), 1, `${name}: only one menu open`);
    await page.keyboard.press('Escape');
    await clickMenuButton(page, button);
    await menu.waitFor({state: 'visible'});
    await page.mouse.click(1, 1);
    await menu.waitFor({state: 'hidden'});
    await clickMenuButton(page, button);
    await menu.waitFor({state: 'visible'});
    // Scroll события таблицы закрывают меню даже если оно находится в top layer.
    await page.locator('.overflow-x-auto').evaluate(el => el.dispatchEvent(new Event('scroll')));
    await menu.waitFor({state: 'hidden'});
    await clickMenuButton(page, button);
    await menu.waitFor({state: 'visible'});
    const viewport = page.viewportSize();
    await page.setViewportSize({width: viewport.width, height: viewport.height + 1});
    await menu.waitFor({state: 'hidden'});
}

// Визуальный редактор: текст не меняется без правки, Markdown остаётся источником данных.
async function checkTextEditor(page, name, scale = 1) {
    const body = page.locator('textarea[name="post[body]"]');
    const mode = value => page.locator(`[data-editor-mode="${value}"]`);
    const button = command => page.locator(`[data-editor-command="${command}"]`);
    const editor = page.locator('[data-editor-root] .ProseMirror');
    const dirty = page.locator('[data-admin-dirty]');
    const save = () => page.locator('form[data-admin-post-form]').dispatchEvent('submit');
    const paste = (types) => editor.evaluate((element, data) => {
        const transfer = new DataTransfer();
        Object.entries(data).forEach(([type, value]) => transfer.setData(type, value));
        element.dispatchEvent(new ClipboardEvent('paste', {clipboardData: transfer, bubbles: true, cancelable: true}));
    }, types);
    const write = async text => {
        await mode('markdown').click();
        await body.fill(text);
        await mode('visual').click();
    };
    const read = async () => {
        await mode('markdown').click();
        const text = await body.inputValue();
        await mode('visual').click();
        return text;
    };

    await page.locator('#post-tab-body').click();
    await editor.waitFor({state: 'visible'});
    assert.equal(await body.isVisible(), false);
    assert.equal(await mode('visual').getAttribute('aria-pressed'), 'true');
    const initial = await body.inputValue();
    assert.equal(await read(), initial, `${name}: opening keeps the text`);
    assert.equal(await dirty.isVisible(), false, `${name}: switching modes is not an edit`);
    await checkPage(page, `${name} editor`);
    await checkControlScale(page, `${name} editor`, scale);

    // Нетронутый текст сохраняет запись автора, включая невыровненную таблицу и "*".
    const source = '## Раздел\n\nФормула: a * b\n\n|Статья|Сумма|\n|---|---:|\n|Аренда|100|\n|Налоги|20|';
    await write(source);
    assert.equal(await editor.locator('h2').textContent(), 'Раздел');
    assert.equal(await editor.locator('table tr').count(), 3);
    assert.equal(await read(), source, `${name}: untouched text`);
    await checkPage(page, `${name} editor table`);

    // Действия с таблицей доступны только внутри неё, строка заголовков защищена.
    await editor.locator('h2').click();
    assert.equal(await page.locator('[data-editor-table-tools]').isVisible(), false);
    assert.equal(await button('h2').getAttribute('aria-pressed'), 'true');
    await editor.locator('th').first().click();
    await page.locator('[data-editor-table-tools]').waitFor({state: 'visible'});
    assert.equal(await button('rowDelete').isDisabled(), true);
    assert.equal(await button('open-table').isDisabled(), true);
    await checkPage(page, `${name} table tools`);
    for (const box of await page.locator('[data-editor-toolbar] button:visible').evaluateAll(items => items.map(item => item.getBoundingClientRect().toJSON()))) {
        assert.ok(box.height >= 35 * scale && box.width >= 35 * scale, `${name}: toolbar target ${JSON.stringify(box)}`);
    }
    await editor.locator('td', {hasText: 'Налоги'}).click();
    await button('rowUp').click();
    await button('rowAfter').click();
    await button('rowDelete').click();
    assert.equal(await read(), '## Раздел\n\nФормула: a \\* b\n\n| Статья | Сумма |\n| - | -: |\n| | |\n| Аренда | 100 |');
    assert.equal(await dirty.isVisible(), true);

    // Правка сразу после ввода попадает в отправляемую форму.
    await write('Текст');
    await editor.click();
    await page.keyboard.press('Control+End');
    await page.keyboard.type(' дальше');
    await save();
    assert.equal(await body.inputValue(), 'Текст дальше', `${name}: submit flushes the editor`);
    assert.equal(await dirty.evaluate(() => {
        const event = new Event('beforeunload', {cancelable: true});
        window.dispatchEvent(event);
        return event.defaultPrevented;
    }), false, `${name}: no leave warning after submit`);

    // Форматирование, ссылка и вставка таблицы.
    await write('Отчёт');
    await editor.locator('p').first().dblclick();
    await button('bold').click();
    await button('open-link').click();
    await page.locator('[data-editor-link]').fill('не адрес');
    await page.keyboard.press('Enter');
    await page.locator('[data-editor-link-error]').waitFor({state: 'visible'});
    await checkPage(page, `${name} link panel`);
    await page.locator('[data-editor-link]').fill('vashfindir.ru/gazeta');
    await page.keyboard.press('Enter');
    assert.equal(await read(), '**[Отчёт](https://vashfindir.ru/gazeta)**');
    await write('Начало');
    await editor.click();
    await page.keyboard.press('Control+End');
    await page.keyboard.press('Enter');
    await button('open-table').click();
    await page.locator('[data-editor-columns]').fill('2');
    await page.locator('[data-editor-rows]').fill('2');
    await page.locator('[data-editor-apply="table"]').click();
    await page.keyboard.type('Статья');
    await page.keyboard.press('Tab');
    await page.keyboard.type('Сумма');
    await button('alignRight').click();
    assert.match(await read(), /^Начало\n\n\| Статья \| Сумма \|\n\| :?-+ \| -+: \|\n\| +\| +\|$/);

    // Excel и Google Sheets: таблица без <th>, объединённые ячейки, картинка и стили.
    await write('');
    await editor.click();
    await paste({
        'text/plain': 'Месяц\tВыручка\nМарт\t100',
        'text/html': '<html><head><style>td{color:red}</style></head><body><!--StartFragment--><table><colgroup><col width="64"></colgroup><tr><td class="xl65" style="font-weight:700">Месяц</td><td>Выручка</td></tr><tr><td>Март</td><td align="right">100</td></tr></table><!--EndFragment--></body></html>',
    });
    const sheet = await read();
    assert.match(sheet, /^\| \**Месяц\** \| Выручка \|\n\| [:-]+ \| [:-]+ \|\n\| Март \| 100 \|$/, `${name}: ${sheet}`);
    await write('');
    await editor.click();
    await paste({
        'text/plain': 'Заголовок',
        'text/html': '<b id="docs-internal-guid-1" style="font-weight:normal"><h2 dir="ltr"><span style="color:#000">Заголовок</span></h2><p>Текст <span onclick="x()">абзаца</span><img src="https://example.com/a.png" alt="x"></p><script>window.pasted = 1</script></b>',
    });
    await page.getByText(/Картинки из буфера не перенесены/).waitFor({state: 'visible'});
    assert.equal(await read(), '## Заголовок\n\nТекст абзаца');
    assert.equal(await page.evaluate(() => window.pasted), undefined);

    // Word: список абзацами с mso-list, скрипт и обработчики не выполняются.
    const point = (level, marker, text) => `<p class=MsoListParagraph style='mso-list:l0 level${level} lfo1'><![if !supportLists]><span style='mso-list:Ignore'>${marker}<span>&nbsp;&nbsp; </span></span><![endif]>${text}<o:p></o:p></p>`;
    await write('');
    await editor.click();
    await paste({
        'text/plain': 'Расходы',
        'text/html': `<html><body><!--StartFragment--><h1><b>Расходы</b></h1>${point(1, '·', 'Аренда')}${point(2, 'o', 'Офис')}<p class=MsoNormal><o:p>&nbsp;</o:p></p><p class=MsoNormal onclick="window.pasted=1" style="color:red">Итого<img src=x onerror="window.pasted=1"></p><!--EndFragment--></body></html>`,
    });
    assert.equal(await read(), '## Расходы\n\n- Аренда\n  - Офис\n\nИтого');
    assert.equal(await page.evaluate(() => window.pasted), undefined);

    // Выноска: вид показан кнопкой и в тексте, повторное нажатие снимает её.
    await write('Срок не продлевается.');
    await editor.locator('p').first().click();
    await button('calloutInfo').click();
    assert.equal(await button('calloutInfo').getAttribute('aria-pressed'), 'true');
    assert.equal(await button('quote').getAttribute('aria-pressed'), 'false');
    await editor.locator('[data-editor-callout="calloutInfo"]').waitFor({state: 'visible'});
    await checkPage(page, `${name} callout`);
    assert.equal(await read(), '> **Важно**\n>\n> Срок не продлевается.');
    await editor.locator('blockquote p').last().click();
    await button('calloutInfo').click();
    assert.equal(await read(), 'Срок не продлевается.');

    // Панель -- одна остановка Tab, внутри стрелки; из текста -- Alt+F10.
    await editor.click();
    await page.keyboard.press('Alt+F10');
    const first = await page.evaluate(() => document.activeElement.dataset.editorCommand);
    await page.keyboard.press('ArrowRight');
    assert.notEqual(await page.evaluate(() => document.activeElement.dataset.editorCommand), first);

    // Остальные проверки формы работают с полем напрямую.
    await mode('markdown').click();
    await body.fill(initial);
    await save();
}

// Картинки статьи: загрузка, вставка в обоих режимах, правка описания, удаление.
async function checkPostImages(page, name, scale = 1) {
    const body = page.locator('textarea[name="post[body]"]');
    const mode = value => page.locator(`[data-editor-mode="${value}"]`);
    const editor = page.locator('[data-editor-root] .ProseMirror');
    const panel = page.locator('[data-editor-images]');
    const id = number => String(number).repeat(32);
    const item = number => ({id: id(number), reference: `post-image:${id(number)}`, url: `/uploads/posts/${id(number)}.webp`, thumbnail: `/uploads/posts/${id(number)}-480.webp`, width: 1600, height: 800});
    const png = Buffer.from(await page.evaluate(() => {
        const canvas = document.createElement('canvas');
        canvas.width = 40;
        canvas.height = 20;
        return canvas.toDataURL('image/png').split(',')[1];
    }), 'base64');
    const calls = [];
    let reject = true;
    let failList = false;
    let hold = null;
    await page.route('**/uploads/posts/*', route => route.fulfill({contentType: 'image/png', body: png}));
    await page.route(/\/admin\/posts\/\d+\/images(?:\/.*)?$/, async route => {
        const path = new URL(route.request().url()).pathname;
        calls.push(`${route.request().method()} ${path.split('/').slice(4).join('/')}`);
        if (route.request().method() === 'GET') return failList ? route.fulfill({status: 500, body: ''}) : route.fulfill({json: {items: [item(1)]}});
        if (path.endsWith('/delete')) return route.fulfill({json: {}});
        if (reject) {
            reject = false;
            return route.fulfill({status: 422, json: {message: 'Не удалось обработать файл.'}});
        }
        if (hold) await hold;
        return route.fulfill({status: 201, json: item(2)});
    });
    await load(page, 'post-form');
    await page.locator('#post-tab-body').click();
    await editor.waitFor({state: 'visible'});

    // Визуальный режим: без описания не загружаем, ошибка сервера видна, повтор вставляет.
    await mode('markdown').click();
    await body.fill('Первый абзац');
    await mode('visual').click();
    await editor.locator('p').first().click();
    await page.locator('[data-editor-command="open-image"]').click();
    await panel.waitFor({state: 'visible'});
    await checkPage(page, `${name} image panel`);
    await checkControlScale(page, `${name} image panel`, scale);
    await page.locator('[data-image-submit]').click();
    assert.match(await page.locator('[data-image-error]').textContent(), /Выберите файл/);
    await page.locator('[data-image-file]').setInputFiles({name: 'report.png', mimeType: 'image/png', buffer: png});
    await page.locator('[data-image-submit]').click();
    assert.match(await page.locator('[data-image-error]').textContent(), /Опишите/);
    assert.deepEqual(calls, ['GET images']);
    await page.locator('[data-image-alt]').fill('Отчёт');
    await page.locator('[data-image-submit]').click();
    await page.getByText('Не удалось обработать файл.').waitFor({state: 'visible'});
    await page.locator('[data-image-caption]').fill('Данные условные');
    await page.keyboard.press('Enter');
    await panel.waitFor({state: 'hidden'});
    assert.deepEqual(calls.slice(1), ['POST images', 'POST images']);
    await page.keyboard.type('Дальше');
    const image = editor.locator('[data-editor-image] img');
    assert.equal(await image.getAttribute('src'), item(2).url);
    await checkPage(page, `${name} image in text`);

    // Описание выделенной картинки.
    await image.click();
    await page.locator('[data-editor-command="open-image"][aria-pressed="true"]').click();
    assert.equal(await page.locator('[data-image-alt]').inputValue(), 'Отчёт');
    assert.equal(await page.locator('[data-image-source]').isVisible(), false);
    await page.locator('[data-image-alt]').fill('Отчёт ДДС');
    await page.locator('[data-image-submit]').click();
    await mode('markdown').click();
    assert.equal(await body.inputValue(), `Первый абзац\n\n![Отчёт ДДС](post-image:${id(2)} "Данные условные")\n\nДальше`);

    // Режим Markdown: картинка из списка, спецсимволы описания экранируются.
    await body.fill('Начало конец');
    await body.evaluate(element => element.setSelectionRange(6, 6));
    await page.locator('[data-editor-image-open]').click();
    await page.locator('[data-image-gallery] summary').click();
    await checkPage(page, `${name} image gallery`);
    await page.locator('[data-image-choose]').nth(1).click();
    await page.locator('[data-image-alt]').fill('План [1]');
    await page.locator('[data-image-submit]').click();
    assert.equal(await body.inputValue(), `Начало\n\n![План \\[1\\]](post-image:${id(1)})\n\nконец`);

    // Используемую картинку удалить нельзя, лишнюю -- можно после подтверждения.
    await page.locator('[data-editor-image-open]').click();
    const deleteButton = page.locator('[data-image-delete]');
    if (!await deleteButton.first().isVisible()) await page.locator('[data-image-gallery] summary').click();
    await deleteButton.nth(1).click();
    assert.match(await page.locator('[data-image-error]').textContent(), /есть в тексте/);
    page.once('dialog', dialog => dialog.accept());
    await deleteButton.nth(0).click();
    await page.getByText('Картинка удалена.').waitFor({state: 'visible'});
    assert.equal(calls.at(-1), `POST images/${id(2)}/delete`);
    assert.equal(await deleteButton.count(), 1);
    await page.locator('[data-image-cancel]').click();

    // Снимок из буфера открывает ту же панель в обоих режимах.
    for (const [value, target] of [['markdown', body], ['visual', editor]]) {
        await mode(value).click();
        await target.evaluate((element, bytes) => {
            const transfer = new DataTransfer();
            transfer.items.add(new File([new Uint8Array(bytes)], 'image.png', {type: 'image/png'}));
            element.dispatchEvent(new ClipboardEvent('paste', {clipboardData: transfer, bubbles: true, cancelable: true}));
        }, [...png]);
        await panel.waitFor({state: 'visible'});
        assert.match(await page.locator('[data-image-status]').textContent(), /image\.png/);
        await page.keyboard.press('Escape');
        assert.equal(await panel.isVisible(), false);
    }

    const dropFile = (target, position) => target.evaluate((element, {bytes, x, y}) => {
        const transfer = new DataTransfer();
        transfer.items.add(new File([new Uint8Array(bytes)], 'drop.png', {type: 'image/png'}));
        element.dispatchEvent(new DragEvent('drop', {dataTransfer: transfer, clientX: x, clientY: y, bubbles: true, cancelable: true}));
    }, {bytes: [...png], ...position});
    const insert = async alt => {
        await page.locator('[data-image-alt]').fill(alt);
        await page.locator('[data-image-submit]').click();
        await panel.waitFor({state: 'hidden'});
    };
    const text = async value => {
        await mode('markdown').click();
        await body.fill(value);
        await mode('visual').click();
    };
    const saved = async () => {
        await mode('markdown').click();
        return body.inputValue();
    };

    // Отпущенный файл встаёт под абзац, на который его перетащили, а не к прежнему курсору.
    await text('Один\n\nДва\n\nТри');
    await editor.locator('p').first().click();
    await editor.locator('p').nth(1).scrollIntoViewIfNeeded();
    const box = await editor.locator('p').nth(1).boundingBox();
    await dropFile(editor.locator('p').nth(1), {x: box.x + 5, y: box.y + box.height / 2});
    await insert('Новая');
    assert.equal(await saved(), `Один\n\nДва\n\n![Новая](post-image:${id(2)})\n\nТри`);

    // Выделение ушло на другую картинку: описание получает та, для которой открыли панель.
    await text(`![Первая](post-image:${id(1)})\n\nТекст\n\n![Вторая](post-image:${id(1)})`);
    await image.first().click();
    await page.locator('[data-editor-command="open-image"][aria-pressed="true"]').click();
    await image.nth(1).click();
    await insert('Исправлена');
    assert.equal(await saved(), `![Исправлена](post-image:${id(1)})\n\nТекст\n\n![Вторая](post-image:${id(1)})`);

    // Перетаскивание картинки внутри текста -- перенос, а не новая загрузка.
    await text(`![Первая](post-image:${id(1)})\n\nСередина\n\nКонец`);
    await image.first().scrollIntoViewIfNeeded();
    await image.first().dragTo(editor.locator('p', {hasText: 'Конец'}));
    assert.equal(await panel.isVisible(), false);
    const moved = await saved();
    assert.equal(moved.split('post-image:').length, 2, moved);
    // На низком экране картинка и место назначения не видны одновременно: мышью их не соединить.
    if (page.viewportSize().height > 400) assert.ok(moved.indexOf('post-image:') > moved.indexOf('Середина'), moved);

    // Закрытая во время загрузки панель не подменяет файл, выбранный после повторного открытия.
    await text('Текст');
    let release;
    hold = new Promise(resolve => { release = resolve; });
    await editor.locator('p').first().click();
    await page.locator('[data-editor-command="open-image"]').click();
    await page.locator('[data-image-file]').setInputFiles({name: 'a.png', mimeType: 'image/png', buffer: png});
    await page.locator('[data-image-alt]').fill('A');
    await page.locator('[data-image-submit]').click();
    await page.locator('[data-image-cancel]').click();
    await page.locator('[data-editor-command="open-image"]').click();
    await page.locator('[data-image-file]').setInputFiles({name: 'b.png', mimeType: 'image/png', buffer: png});
    const submitImage = page.locator('[data-image-submit]');
    assert.equal(await submitImage.isDisabled(), true);
    release();
    hold = null;
    await page.waitForFunction(() => !document.querySelector('[data-image-submit]').disabled);
    assert.match(await page.locator('[data-image-status]').textContent(), /b\.png/);
    assert.equal(await page.locator('[data-image-choose][aria-pressed="true"]').count(), 0);
    await page.locator('[data-image-cancel]').click();

    // Список не загрузился: текст цел, причина видна, повтор возвращает картинки.
    await text(`![Первая](post-image:${id(1)})`);
    await mode('markdown').click();
    const source = await body.inputValue();
    await page.locator('form[data-admin-post-form]').dispatchEvent('submit');
    failList = true;
    await load(page, 'post-form');
    await page.locator('#post-tab-body').click();
    await editor.waitFor({state: 'visible'});
    await page.getByText(/Картинки статьи не загрузились/).waitFor({state: 'visible'});
    await text(source);
    await editor.getByText('Картинка не найдена: Первая').waitFor({state: 'visible'});
    failList = false;
    await editor.locator('p').last().click();
    await page.locator('[data-editor-command="open-image"]').click();
    await image.first().waitFor({state: 'visible'});
    await page.locator('[data-image-cancel]').click();
    assert.equal(await saved(), source);

    await page.locator('form[data-admin-post-form]').dispatchEvent('submit');
    await load(page, 'post-form');
}

async function checkPostAssistant(page, viewport, scale = 1) {
    const body = page.locator('textarea[name="post[body]"]');
    const text = 'Актуальный текст статьи для подготовки';
    let preparation = null;
    const commands = [];
    let releasePoll;
    let markPolling;
    const polling = new Promise(resolve => { markPolling = resolve; });
    const resumePoll = new Promise(resolve => { releasePoll = resolve; });
    const images = await page.evaluate(() => ['red', 'blue'].map(color => {
        const canvas = document.createElement('canvas');
        canvas.width = 1200;
        canvas.height = 675;
        const context = canvas.getContext('2d');
        context.fillStyle = color;
        context.fillRect(0, 0, canvas.width, canvas.height);
        return canvas.toDataURL('image/png').split(',')[1];
    }));
    const result = {
        meta_title: 'SEO для статьи', meta_description: 'Описание для поиска',
        title: 'Предложенный заголовок', excerpt: 'Предложенный анонс',
        slug: 'ai-post', image_plot: 'Предложенный сюжет обложки',
    };
    await page.route(/\/admin\/posts\/\d+\/ai(?:\/.*)?$/, async route => {
        const url = new URL(route.request().url());
        if (route.request().method() === 'POST') {
            const data = new URLSearchParams(route.request().postData());
            commands.push({path: url.pathname, data});
            if (url.pathname.endsWith('/ai')) {
                assert.equal(data.get('body'), text);
                preparation = {
                    preparation_id: 'p-1', post_id: Number(url.pathname.split('/')[3]),
                    status: 'ready', body_hash: createHash('sha256').update(text).digest('hex'), article_version: Number(data.get('version')), snapshot_title: data.get('title'), snapshot_rubric: data.get('rubric'), pending_covers: [],
                    result, generations: [], operation_id: data.get('key'), error_code: null,
                };
                await route.fulfill({status: 202, json: preparation});
            } else {
                assert.equal(data.get('image_plot'), 'Сюжет, исправленный редактором');
                const attempt = {generation_id: String(preparation.generations.length + 1), status: 'ready', image_plot: data.get('image_plot'), operation_id: data.get('key'), error_code: null};
                preparation.generations.push(attempt);
                if (viewport.width === 1440 && preparation.generations.length === 1) {
                    // Бот принял команду, но HTTP-ответ потерялся.
                    await route.abort();
                    return;
                }
                if (viewport.width === 1440 && preparation.generations.length === 2) attempt.status = 'queued';
                await route.fulfill({status: 202, json: attempt});
            }
        } else if (url.pathname.endsWith('/image')) {
            const index = Number(url.pathname.split('/').at(-2)) - 1;
            await route.fulfill({contentType: 'image/png', body: Buffer.from(images[index], 'base64')});
        } else if (url.pathname.endsWith('/ai')) {
            await route.fulfill({json: {items: preparation ? [preparation] : []}});
        } else {
            const second = preparation.generations[1];
            if (second?.status === 'queued') second.status = 'processing';
            else if (second?.status === 'processing') {
                markPolling();
                await resumePoll;
                second.status = 'ready';
            }
            await route.fulfill({json: preparation});
        }
    });
    await page.locator('#post-tab-body').click();
    await page.locator('[data-editor-mode="markdown"]').click();
    await body.fill(text);
    await page.locator('#post-tab-ai').click();
    await page.locator('[data-ai-prepare] button').click();
    await page.locator('[data-ai-result]').waitFor({state: 'visible'});
    assert.equal(commands.length, 1, 'Image generation requires explicit confirmation');
    await checkPage(page, 'AI suggestions');
    await checkControlScale(page, 'AI suggestions', scale);
    const title = page.locator('input[name="post[title]"]');
    const oldTitle = await title.inputValue();
    const seo = page.locator('[data-ai-field="metaTitle"]');
    await seo.locator('[data-ai-value]').fill('Принятый SEO Title');
    await seo.locator('button').click();
    assert.equal(await page.locator('input[name="post[metaTitle]"]').inputValue(), 'Принятый SEO Title');
    assert.equal(await title.inputValue(), oldTitle);
    await seo.locator('[data-ai-field-feedback]').getByText('Значение перенесено во вкладку «SEO». Нажмите «Сохранить».').waitFor();
    assert.equal(await seo.locator('button').textContent(), 'Применено');
    const titleRow = page.locator('[data-ai-field="title"]');
    await titleRow.locator('[data-ai-value]').fill('Принятый заголовок');
    await titleRow.locator('button').click();
    await titleRow.locator('[data-ai-field-feedback]').getByText('Значение перенесено во вкладку «Основное». Нажмите «Сохранить».').waitFor();
    assert.equal(await title.inputValue(), 'Принятый заголовок');
    assert.equal(await page.locator('[data-ai-context-changed]').isVisible(), false);
    await page.locator('#post-tab-body').click();
    await body.fill('Изменённый текст');
    await page.locator('#post-tab-ai').click();
    assert.equal(await page.locator('[data-ai-generate] button').isDisabled(), true);
    await titleRow.locator('[data-ai-value]').fill('Заголовок после изменения текста');
    await titleRow.locator('button').click();
    assert.equal(await title.inputValue(), 'Заголовок после изменения текста');
    await page.locator('#post-tab-body').click();
    await body.fill(text);
    await page.locator('#post-tab-ai').click();
    await page.locator('[data-ai-plot]').fill('Сюжет, исправленный редактором');

    if (viewport.width === 1440) {
        // Эмулируем повторное открытие статьи после сохранения заголовка.
        await page.locator('input[name="post[version]"]').evaluate(input => { input.value = '2'; });
        await page.locator('[data-ai-refresh] button').click();
        await page.locator('[data-ai-stale]').filter({hasText: 'Версия статьи изменилась после подготовки'}).waitFor();
        await titleRow.locator('[data-ai-value]').fill('Заголовок после сохранения');
        await titleRow.locator('button').click();
        assert.equal(await title.inputValue(), 'Заголовок после сохранения');
        const generate = page.locator('[data-ai-generate] button');
        await generate.click();
        await page.locator('[data-ai-cover-error]').waitFor({state: 'visible'});
        await page.locator('[data-ai-cover-refresh] button').click();
        await page.locator('[data-ai-attempt-id="1"] [data-ai-use-cover] button').waitFor({state: 'visible'});
        await generate.click();
        await page.locator('[data-ai-cover-status]').getByText('Запрос принят. Обложка ожидает в очереди. Статус обновляется автоматически.').waitFor();
        await page.locator('[data-ai-cover-status]').getByText('Сервис создаёт обложку. Статус обновляется автоматически.').waitFor();
        let pollingTimeout;
        try {
            await Promise.race([polling, new Promise((_, reject) => {
                pollingTimeout = setTimeout(() => reject(new Error('AI background polling did not resume')), 15000);
            })]);
            await titleRow.locator('[data-ai-value]').fill('Заголовок во время генерации');
            await titleRow.locator('button').click();
            await titleRow.locator('[data-ai-field-feedback]').getByText('Значение перенесено во вкладку «Основное». Нажмите «Сохранить».').waitFor();
            assert.equal(await title.inputValue(), 'Заголовок во время генерации');
        } finally {
            clearTimeout(pollingTimeout);
            releasePoll();
        }
        await page.locator('[data-ai-attempt-id="2"] [data-ai-use-cover] button').waitFor({state: 'visible'});
        await page.locator('[data-ai-cover-status]').getByText('Обложка готова. Выберите вариант ниже, затем сохраните статью.').waitFor();
        assert.equal(commands.length, 3);
        assert.notEqual(commands[1].data.get('key'), commands[2].data.get('key'));
        assert.equal(commands[1].data.get('version'), '2');
        assert.equal(commands[2].data.get('version'), '2');
        page.once('dialog', dialog => dialog.accept());
        await page.locator('[data-ai-attempt-id="1"] [data-ai-use-cover] button').click();
        await page.locator('[data-admin-cover-editor]').waitFor({state: 'visible'});
        assert.equal(await page.locator('#post-panel-cover').isVisible(), true);
        assert.equal(await page.locator('input[name="post[coverAlt]"]').inputValue(), '');
        const color = await page.locator('[data-admin-cover-canvas]').evaluate(canvas => Array.from(canvas.getContext('2d').getImageData(10, 10, 1, 1).data));
        assert.deepEqual(color, [255, 0, 0, 255]);
        await page.locator('#post-tab-ai').click();
        page.once('dialog', dialog => dialog.accept());
        await page.locator('[data-ai-attempt-id="2"] [data-ai-use-cover] button').click();
        await page.waitForFunction(() => {
            const canvas = document.querySelector('[data-admin-cover-canvas]');
            return canvas.getContext('2d').getImageData(10, 10, 1, 1).data[2] === 255;
        });
        await page.locator('[data-ai-cancel-cover] button').click();
        assert.equal(await page.locator('input[name="post[coverUpload]"]').evaluate(input => input.files.length), 0);
        // Задание восстанавливается после повторной загрузки формы.
        await page.locator('form[data-admin-post-form]').dispatchEvent('submit');
        await load(page, 'post-form');
        await page.locator('#post-tab-body').click();
        await page.locator('[data-editor-mode="markdown"]').click();
        await page.locator('textarea[name="post[body]"]').fill(text);
        await page.locator('#post-tab-ai').click();
        await page.locator('[data-ai-attempt-id="2"] [data-ai-use-cover] button').waitFor({state: 'visible'});
        assert.equal(commands.length, 3);
    }
    await page.locator('#post-tab-seo').click();
}

(async () => {
    const browser = await chromium.launch({headless: true, args: ['--no-sandbox']});
    let checks = 0;
    try {
        for (const viewport of [
            ...[320, 375, 768, 1024, 1440].map(width => ({width, height: 900})),
            {width: 375, height: 320},
        ]) {
            const context = await browser.newContext({viewport});
            if (viewport.width === 1440) {
                // Older WebViews may lack these methods even when Web Crypto is available.
                await context.addInitScript(() => {
                    delete Array.prototype.at;
                    delete Array.prototype.findLast;
                    Object.defineProperty(Crypto.prototype, 'randomUUID', {value: undefined, configurable: true});
                });
            }
            const page = await context.newPage();
            const errors = [];
            page.on('pageerror', error => errors.push(error.message));
            page.on('response', response => {
                if (response.url().includes('/assets/') && response.status() >= 400) errors.push(`Asset HTTP ${response.status()}: ${response.url()}`);
            });
            await page.route('**/__admin_fixture/*', route => route.fulfill({
                contentType: 'text/html', body: fs.readFileSync(`${root}/${route.request().url().split('/').pop()}.html`, 'utf8'),
            }));
            for (const name of names) {
                await load(page, name);
                await checkPage(page, name);
                await checkControlScale(page, name);
                if (['posts', 'cases', 'leads'].includes(name)) {
                    await checkMenu(page, `${name} ${viewport.width}x${viewport.height}`);
                }
                if (name === 'post-form') {
                    await checkTextEditor(page, `${viewport.width}x${viewport.height}`);
                    await checkPostImages(page, `${viewport.width}x${viewport.height}`);
                    await checkPostAssistant(page, viewport);
                    await page.locator('[role="tab"]').first().focus();
                    await page.keyboard.press('End');
                    assert.equal(await page.locator('#post-tab-ai').getAttribute('aria-selected'), 'true');
                    await page.locator('#post-tab-seo').click();
                    assert.equal(await page.locator('#post-tab-seo').getAttribute('aria-selected'), 'true');
                    assert.equal(await page.locator('#post-panel-seo').isVisible(), true);
                    assert.equal(await page.locator('#post-panel-main').isVisible(), false);
                    await page.locator('#post-tab-cover').click();
                    const png = await page.evaluate(() => {
                        const canvas = document.createElement('canvas');
                        canvas.width = 2400;
                        canvas.height = 1200;
                        const context = canvas.getContext('2d');
                        context.fillStyle = 'red';
                        context.fillRect(0, 0, 1200, 1200);
                        context.fillStyle = 'blue';
                        context.fillRect(1200, 0, 1200, 1200);
                        return canvas.toDataURL('image/png').split(',')[1];
                    });
                    await page.locator('input[name="post[coverUpload]"]').setInputFiles({
                        name: 'cover.png', mimeType: 'image/png', buffer: Buffer.from(png, 'base64'),
                    });
                    await page.locator('[data-admin-cover-editor]').waitFor({state: 'visible'});
                    await page.locator('[data-admin-cover-zoom]').press('End');
                    await page.locator('[data-admin-cover-x]').press('End');
                    assert.equal(await page.locator('input[name="post[coverCrop]"]').inputValue(), '100,50,100');
                    const color = await page.locator('[data-admin-cover-canvas]').evaluate(canvas => Array.from(canvas.getContext('2d').getImageData(10, 10, 1, 1).data));
                    assert.deepEqual(color, [0, 0, 255, 255]);
                    await checkPage(page, 'cover editor');
                    await checkControlScale(page, 'cover editor');
                    await page.locator('[data-admin-cover-reset]').click();
                    assert.equal(await page.locator('input[name="post[coverCrop]"]').inputValue(), '50,50,0');
                    if (viewport.width === 1440) {
                        // PNG с EXIF Orientation 6: браузер должен повернуть исходник до кадрирования.
                        const original = Buffer.from(png, 'base64');
                        const tiff = Buffer.from('49492a0008000000010012010300010000000600000000000000', 'hex');
                        const exif = Buffer.concat([Buffer.from('eXIf'), tiff]);
                        const size = Buffer.alloc(4);
                        size.writeUInt32BE(tiff.length);
                        const crc = Buffer.alloc(4);
                        crc.writeUInt32BE(crc32(exif));
                        const oriented = Buffer.concat([original.subarray(0, 33), size, exif, crc, original.subarray(33)]);
                        await page.locator('input[name="post[coverUpload]"]').setInputFiles({
                            name: 'oriented.png', mimeType: 'image/png', buffer: oriented,
                        });
                        await page.locator('[data-admin-cover-editor]').waitFor({state: 'visible'});
                        assert.match(await page.locator('[data-admin-cover-message]').textContent(), /1200 × 2400 px/);
                        await page.locator('[data-admin-cover-y]').press('End');
                        const orientedColor = await page.locator('[data-admin-cover-canvas]').evaluate(canvas => Array.from(canvas.getContext('2d').getImageData(10, 10, 1, 1).data));
                        assert.deepEqual(orientedColor, [0, 0, 255, 255]);
                    }
                    // Сбросить предупреждение редактора перед переходом к следующему fixture без отправки формы.
                    await page.locator('form[data-admin-post-form]').dispatchEvent('submit');
                }
                if (name === 'dashboard' && viewport.height === 320) {
                    const navigation = page.locator('[data-admin-mobile-menu]');
                    await navigation.locator('summary').click();
                    assert.ok(await navigation.evaluate(el => el.getBoundingClientRect().height <= innerHeight + 1));
                    await navigation.locator('button[type="submit"]').scrollIntoViewIfNeeded();
                    assert.ok(await navigation.locator('button[type="submit"]').isVisible());
                }
                if (fs.existsSync('/artifacts') && (
                    (viewport.width === 320 && ['login', 'posts', 'lead-card'].includes(name)) ||
                    (viewport.width === 1440 && name === 'post-form')
                )) await page.screenshot({path: `/artifacts/${name}-${viewport.width}.png`, fullPage: true});
                checks++;
            }
            console.log(`Admin ${viewport.width}x${viewport.height}: ${names.length} pages passed`);
            assert.deepEqual(errors, [], `Browser errors at ${viewport.width}x${viewport.height}`);
            await context.close();
        }

        // Удвоенный базовый размер текста: элементы растут, действия доступны.
        const enlarged = await browser.newContext({viewport: {width: 375, height: 900}});
        const enlargedPage = await enlarged.newPage();
        await enlargedPage.route('**/__admin_fixture/*', route => route.fulfill({
            contentType: 'text/html', body: fs.readFileSync(`${root}/${route.request().url().split('/').pop()}.html`, 'utf8'),
        }));
        for (const name of names) {
            await load(enlargedPage, name);
            await enlargedPage.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
            await checkPage(enlargedPage, name);
            await checkControlScale(enlargedPage, name, 2);
            if (name === 'post-form') {
                await checkTextEditor(enlargedPage, 'text 200%', 2);
                await checkPostImages(enlargedPage, 'text 200%');
                await enlargedPage.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
                await checkPostAssistant(enlargedPage, {width: 375}, 2);
                await enlargedPage.locator('form[data-admin-post-form]').dispatchEvent('submit');
            }
            if (name === 'login') await enlargedPage.screenshot({path: '/artifacts/login-text-200.png', fullPage: true});
            checks++;
        }
        await enlarged.close();

        // Без JS раскрытие остаётся в потоке, доступно клавиатурой и не обрезается.
        for (const javaScriptEnabled of [false, true]) {
            const fallback = await browser.newContext({javaScriptEnabled, viewport: {width: 320, height: 600}});
            if (javaScriptEnabled) await fallback.addInitScript(() => { delete HTMLElement.prototype.popover; });
            const page = await fallback.newPage();
            await page.route('**/__admin_fixture/*', route => route.fulfill({
                contentType: 'text/html', body: fs.readFileSync(`${root}/${route.request().url().split('/').pop()}.html`, 'utf8'),
            }));
            for (const name of ['posts', 'cases', 'leads']) {
                await load(page, name);
                const summary = page.locator('summary[data-admin-menu-toggle]').last();
                await summary.focus();
                await page.keyboard.press('Enter');
                const details = summary.locator('..');
                assert.notEqual(await details.getAttribute('open'), null, `${name}: details fallback`);
                const menu = details.locator('[data-admin-row-menu]');
                assert.equal(await menu.isVisible(), true);
                const geometry = await menu.evaluate(el => ({
                    position: getComputedStyle(el).position,
                    bottom: el.getBoundingClientRect().bottom,
                    containerBottom: el.closest('.overflow-x-auto').getBoundingClientRect().bottom,
                }));
                assert.equal(geometry.position, 'static');
                assert.ok(geometry.bottom <= geometry.containerBottom + 1, `${name}: fallback clipping`);
                checks++;
            }
            if (!javaScriptEnabled) {
                await load(page, 'post-form');
                assert.equal(await page.locator('textarea[name="post[body]"]').isVisible(), true);
                assert.equal(await page.locator('[data-admin-save-bar] button[type="submit"]').isVisible(), true);
                assert.equal(await page.locator('[data-admin-ai]').isVisible(), false);
            }
            await fallback.close();
        }
        // Движок редактора не загрузился: остаётся поле Markdown с объяснением.
        const offline = await browser.newContext({viewport: {width: 375, height: 900}});
        const offlinePage = await offline.newPage();
        await offlinePage.route('**/__admin_fixture/*', route => route.fulfill({
            contentType: 'text/html', body: fs.readFileSync(`${root}/post-form.html`, 'utf8'),
        }));
        await offlinePage.route('**/markdown-editor.js*', route => route.abort());
        await load(offlinePage, 'post-form');
        await offlinePage.locator('#post-tab-body').click();
        assert.equal(await offlinePage.locator('textarea[name="post[body]"]').isVisible(), true);
        assert.equal(await offlinePage.locator('[data-editor-message]').isVisible(), true);
        assert.equal(await offlinePage.locator('[data-editor-modes]').isVisible(), false);
        await offline.close();

        console.log(`Admin browser: ${checks} page/viewport checks passed; menus, keyboard, isolation, tabs, low screen, no-JS fallback, text editor.`);
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
