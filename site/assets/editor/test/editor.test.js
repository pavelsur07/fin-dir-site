// Главное свойство редактора: Markdown после визуального режима даёт на сайте тот же HTML.
// Здесь фиксируется сам Markdown, HTML пары "x.md" / "x.saved.md" сравнивает MarkdownEditorFixturesTest (PHP).
import assert from 'node:assert/strict';
import {readFileSync, writeFileSync} from 'node:fs';
import {test} from 'node:test';
import {JSDOM} from 'jsdom';

const dom = new JSDOM('<!doctype html><body></body>', {pretendToBeVisual: true, url: 'http://localhost'});
for (const key of Object.getOwnPropertyNames(dom.window)) {
    if (!(key in globalThis)) {
        try { globalThis[key] = dom.window[key]; } catch { /* недоступное свойство окна не нужно */ }
    }
}
Object.defineProperty(globalThis, 'navigator', {value: dom.window.navigator, configurable: true});
for (const key of ['Event', 'CustomEvent', 'EventTarget', 'Node', 'HTMLElement', 'MutationObserver']) globalThis[key] = dom.window[key];
globalThis.window = dom.window;
globalThis.document = dom.window.document;
// jsdom не считает геометрию, а ProseMirror прокручивает к курсору.
dom.window.Range.prototype.getClientRects = () => [];
dom.window.Range.prototype.getBoundingClientRect = () => ({left: 0, right: 0, top: 0, bottom: 0, width: 0, height: 0});

const {createEditor} = await import('../src/editor.js');
const open = async (markdown, options = {}) => {
    const root = document.createElement('div');
    document.body.append(root);
    const editor = await createEditor({root, markdown, ...options});
    return Object.assign(editor, {root});
};
const cellAt = (editor, text) => {
    let position = null;
    editor.view.state.doc.descendants((node, at) => {
        if (node.isText && node.text === text) position = at;
    });
    assert.notEqual(position, null, `${text}: нет в документе`);
    const {state} = editor.view;
    editor.view.dispatch(state.tr.setSelection(state.selection.constructor.near(state.doc.resolve(position))));
};
const TABLE = '| A | B |\n| - | - |\n| 1 | 2 |\n| 3 | 4 |\n';

for (const name of ['article', 'syntax']) {
    test(`${name}: текст после визуального режима совпадает с эталоном и устойчив`, async () => {
        const url = (suffix) => new URL(`./fixtures/${name}${suffix}.md`, import.meta.url);
        const saved = (await open(readFileSync(url(''), 'utf8'))).getMarkdown();
        if (process.env.UPDATE_FIXTURES) writeFileSync(url('.saved'), saved);
        assert.equal(saved, readFileSync(url('.saved'), 'utf8'));
        assert.equal((await open(saved)).getMarkdown(), saved);
    });
}

test('открытие и замена текста не считаются правкой', async () => {
    let changes = 0;
    const editor = await open(TABLE, {onChange: () => changes++});
    editor.setMarkdown('## Раздел\n\n# Верхний\n');
    assert.equal(changes, 0);
    assert.equal(editor.getMarkdown(), '## Раздел\n\n# Верхний\n');
    editor.run('bold');
    editor.view.dispatch(editor.view.state.tr.insertText('Новый ', 1));
    assert.ok(changes > 0);
    editor.run('undo');
    assert.equal(editor.getMarkdown(), '## Раздел\n\n# Верхний\n');
});

test('пустые абзацы не превращаются в HTML', async () => {
    const editor = await open('Первый\n\nВторой\n');
    const {state} = editor.view;
    editor.view.dispatch(state.tr.insert(state.doc.child(0).nodeSize, state.schema.nodes.paragraph.create()));
    assert.equal(editor.getMarkdown(), 'Первый\n\nВторой\n');
});

test('таблица вставляется с заголовком', async () => {
    const editor = await open('');
    editor.run('table', {rows: 2, columns: 2});
    editor.view.dispatch(editor.view.state.tr.insertText('Статья'));
    assert.match(editor.getMarkdown(), /^\| Статья \| +\|\n\| :?-+ \| :?-+ \|\n\| +\| +\|\n$/);
});

test('строки и столбцы добавляются, двигаются и удаляются', async () => {
    const editor = await open(TABLE);
    cellAt(editor, '3');
    assert.ok(editor.run('rowUp'));
    assert.equal(editor.getMarkdown(), '| A | B |\n| - | - |\n| 3 | 4 |\n| 1 | 2 |\n');
    cellAt(editor, '4');
    assert.ok(editor.run('columnLeft'));
    assert.equal(editor.getMarkdown(), '| B | A |\n| - | - |\n| 4 | 3 |\n| 2 | 1 |\n');
    cellAt(editor, '2');
    assert.ok(editor.run('rowDelete'));
    assert.ok(editor.run('columnAfter'));
    assert.equal(editor.getMarkdown().split('\n')[0].split('|').length, 5);
});

test('строка заголовков и последняя строка защищены', async () => {
    const editor = await open('| A |\n| - |\n| 1 |\n');
    cellAt(editor, 'A');
    for (const command of ['rowBefore', 'rowUp', 'rowDown', 'rowDelete', 'columnDelete']) assert.equal(editor.run(command), false, command);
    cellAt(editor, '1');
    for (const command of ['rowUp', 'rowDown', 'rowDelete']) assert.equal(editor.run(command), false, command);
    assert.equal(editor.getMarkdown(), '| A |\n| - |\n| 1 |\n');
});

test('выравнивание задаётся всему столбцу', async () => {
    const editor = await open(TABLE);
    cellAt(editor, '2');
    editor.run('alignRight');
    assert.equal(editor.getMarkdown(), '| A | B |\n| - | -: |\n| 1 | 2 |\n| 3 | 4 |\n');
});

test('ссылка под курсором меняется и снимается целиком', async () => {
    const editor = await open('Читать [наш **разбор**](https://a.example) и далее\n');
    cellAt(editor, 'наш ');
    editor.run('link', '/gazeta');
    assert.equal(editor.getMarkdown(), 'Читать [наш **разбор**](/gazeta) и далее\n');
    cellAt(editor, 'разбор');
    editor.run('unlink');
    assert.equal(editor.getMarkdown(), 'Читать наш **разбор** и далее\n');
});

test('картинка не запрашивается с чужого адреса и сохраняется в тексте', async () => {
    const source = '![Схема](https://example.com/a.png "Подпись")\n';
    const editor = await open(source);
    assert.equal(editor.root.querySelector('img[src]'), null);
    assert.match(editor.root.textContent, /Картинка не из этой статьи: Схема/);
    assert.equal(editor.getMarkdown(), source);
});

test('картинка статьи вставляется отдельным абзацем и меняет описание', async () => {
    const src = `post-image:${'a'.repeat(32)}`;
    const editor = await open('Первый\n\nВторой\n', {imageUrl: (value) => (value === src ? '/uploads/posts/a.webp' : null)});
    cellAt(editor, 'Первый');
    assert.ok(editor.run('image', {src, alt: 'Отчёт [ДДС]', title: 'Данные "условные"'}));
    const saved = editor.getMarkdown();
    assert.equal(saved, `Первый\n\n![Отчёт \\[ДДС\\]](${src} "Данные \\"условные\\"")\n\nВторой\n`);
    assert.equal(editor.root.querySelector('[data-editor-image] img').getAttribute('src'), '/uploads/posts/a.webp');
    assert.equal((await open(saved)).getMarkdown(), saved);

    // Правка относится к картинке, для которой открыли панель, а не к нынешнему выделению.
    const original = {src, alt: 'Отчёт [ДДС]', title: 'Данные "условные"', position: 9};
    cellAt(editor, 'Второй');
    assert.equal(editor.run('updateImage', {original: {...original, alt: 'Другая'}, alt: 'x'}), false);
    assert.ok(editor.run('updateImage', {original, alt: 'Отчёт', title: ''}));
    assert.equal(editor.getMarkdown(), `Первый\n\n![Отчёт](${src})\n\nВторой\n`);
});

test('картинка в конце пустой статьи оставляет место для текста', async () => {
    const editor = await open('');
    editor.run('image', {src: 'post-image:a', alt: 'Отчёт'});
    editor.view.dispatch(editor.view.state.tr.insertText('Дальше'));
    assert.equal(editor.getMarkdown(), '![Отчёт](post-image:a)\n\nДальше\n');
});

test('без списка картинок ссылка статьи переживает перенос, чужая картинка отбрасывается', async () => {
    let url = null;
    const editor = await open('Текст ![Отчёт](post-image:a) ![Чужая](https://example.com/a.png) дальше\n', {imageUrl: () => url});
    assert.match(editor.root.textContent, /Картинка не найдена: Отчёт/);
    const {doc} = editor.view.state;
    let slice = doc.slice(0, doc.content.size);
    editor.view.someProp('transformPasted', (transform) => { slice = transform(slice, editor.view, false); });
    const sources = [];
    slice.content.descendants((node) => { if (node.type.name === 'image') sources.push(node.attrs.src); });
    assert.deepEqual(sources, ['post-image:a']);

    url = '/uploads/posts/a.webp';
    editor.refreshImages();
    assert.equal(editor.root.querySelector('[data-editor-image] img').getAttribute('src'), url);
});

const cursor = (editor, text) => {
    editor.view.state.doc.descendants((node, at) => {
        if (node.isText && node.text.includes(text)) {
            editor.view.dispatch(editor.view.state.tr.setSelection(editor.view.state.selection.constructor.near(editor.view.state.doc.resolve(at + 1))));
        }
    });
};

test('выноска ставится, меняет вид и снимается без потери текста', async () => {
    let state;
    const editor = await open('Срок не продлевается.\n\nДальше\n', {onState: (next) => { state = next; }});
    cursor(editor, 'Срок');
    assert.ok(editor.run('calloutInfo'));
    assert.equal(editor.getMarkdown(), '> **Важно**\n>\n> Срок не продлевается.\n\nДальше\n');
    assert.deepEqual([state.callout, state.quote], ['calloutInfo', false]);
    assert.equal(editor.root.querySelector('blockquote').dataset.editorCallout, 'calloutInfo');
    editor.run('calloutTip');
    assert.equal(editor.getMarkdown(), '> **Совет**\n>\n> Срок не продлевается.\n\nДальше\n');
    editor.run('quote');
    assert.equal(editor.getMarkdown(), '> Срок не продлевается.\n\nДальше\n');
    assert.deepEqual([state.callout, state.quote], [null, true]);
    editor.run('calloutSummary');
    editor.run('calloutSummary');
    assert.equal(editor.getMarkdown(), 'Срок не продлевается.\n\nДальше\n');
});

test('метка в строке с текстом: вид меняется, слова автора остаются', async () => {
    const editor = await open('> **Важно:** срок **30 дней**.\n>\n> - Пункт\n');
    cursor(editor, 'Пункт');
    editor.run('calloutTip');
    assert.equal(editor.getMarkdown(), '> **Совет:** срок **30 дней**.\n>\n> - Пункт\n');
    editor.run('calloutTip');
    assert.equal(editor.getMarkdown(), 'срок **30 дней**.\n\n- Пункт\n');

    const phrase = await open('> **Важные сроки** и даты\n');
    phrase.run('calloutTip');
    assert.equal(phrase.getMarkdown(), '> **Совет**\n>\n> **Важные сроки** и даты\n');
});

test('пустая выноска не оставляет мусора в Markdown', async () => {
    const editor = await open('');
    editor.run('calloutInfo');
    assert.equal(editor.getMarkdown(), '> **Важно**\n');
    editor.view.dispatch(editor.view.state.tr.insertText('Текст'));
    assert.equal(editor.getMarkdown(), '> **Важно**\n>\n> Текст\n');
});

const paste = async (html, options) => {
    const editor = await open('', options);
    // Настоящее событие: вставку завершает плагин буфера Milkdown, а не только ProseMirror.
    const event = new dom.window.Event('paste', {bubbles: true, cancelable: true});
    event.clipboardData = {files: [], getData: (type) => ({'text/html': html, 'text/plain': 'x'})[type] ?? ''};
    editor.view.dom.dispatchEvent(event);
    return editor.getMarkdown();
};
const item = (level, marker, text, list = 'l0') => `<p class=MsoListParagraph style='margin-left:36.0pt;text-indent:-18.0pt;mso-list:${list} level${level} lfo1'><![if !supportLists]><span style='font-family:Symbol'><span style='mso-list:Ignore'>${marker}<span style='font:7.0pt "Times New Roman"'>&nbsp;&nbsp;&nbsp; </span></span></span><![endif]>${text}<o:p></o:p></p>`;

test('Word: списки, заголовки, таблица и служебные символы', async () => {
    const html = `<html xmlns:o="urn:schemas-microsoft-com:office:office"><head><style>p{color:red}</style></head><body><!--StartFragment-->
<h1><b>Доходы<o:p></o:p></b></h1><p class=MsoNormal>Выручка<span style='mso-spacerun:yes'>&nbsp; </span>100&nbsp;000 ₽, <b>прибыль</b><o:p></o:p></p><p class=MsoNormal><o:p>&nbsp;</o:p></p>
${item(1, '·', 'Аренда')}${item(2, 'o', 'Офис')}${item(2, 'o', 'Склад')}${item(1, '·', 'Налоги')}
<h1>Расходы</h1><h2>По статьям</h2>${item(1, '3.', 'Третий', 'l1')}${item(1, '4.', 'Четвёртый', 'l1')}
<p class=MsoNormal>См. <a href="#_Toc1">оглавление</a> и <a href="https://example.com/a">сайт</a></p>
<table class=MsoTableGrid><tr><td rowspan=2><p>Статья</p></td><td colspan=2><p align=center><b>2026</b></p></td></tr><tr><td><p>План</p></td><td><p>Факт</p></td></tr><tr><td><p>Аренда</p><p>офиса</p></td><td><p>1<br>2</p></td><td><p><o:p>&nbsp;</o:p></p></td></tr></table><!--EndFragment--></body></html>`;
    assert.equal(await paste(html), `## Доходы

Выручка 100\u00A0000 ₽, **прибыль**

- Аренда
  - Офис
  - Склад
- Налоги

## Расходы

### По статьям

3. Третий
4. Четвёртый

См. оглавление и [сайт](https://example.com/a)

| Статья | **2026** | |
| :- | :- | :- |
| | План | Факт |
| Аренда офиса | 1 2 | |
`);
});

test('Google Docs и Word Online: списки, полужирный, ссылки', async () => {
    assert.equal(await paste('<meta charset="utf-8"><b style="font-weight:normal;" id="docs-internal-guid-1"><p dir="ltr"><span style="font-weight:400">Обычный </span><span style="font-weight:700;font-style:normal">важный</span></p><br><ul><li dir="ltr" aria-level="1"><p dir="ltr" role="presentation"><span>Один</span></p></li><ul><li dir="ltr" aria-level="2"><p dir="ltr"><span>Вложенный</span></p></li></ul></ul><br><p dir="ltr"><a href="https://www.google.com/url?q=https://example.com/x?a%3D1&amp;sa=D"><span>Источник</span></a></p></b>'),
        'Обычный **важный**\n\n- Один\n  - Вложенный\n\n[Источник](https://example.com/x?a=1)\n');
    const online = (level, text) => `<div class="ListContainerWrapper"><ul role="list"><li data-leveltext="" data-aria-posinset="1" data-aria-level="${level}" role="listitem"><p class="Paragraph"><span class="TextRun" style="font-weight:bold">${text}</span><span class="EOP">&nbsp;</span></p></li></ul></div>`;
    assert.equal(await paste(`<div class="OutlineElement"><p class="Paragraph" role="heading" aria-level="2"><span>Раздел</span></p></div>${online(1, 'Один')}${online(2, 'Два')}${online(1, 'Три')}`),
        '## Раздел\n\n- **Один**\n  - **Два**\n- **Три**\n');
});

test('картинки из документа не вставляются, редактор о них сообщает', async () => {
    let dropped = 0;
    const onImagesDropped = () => { dropped++; };
    assert.equal(await paste('<p>Текст<img src="file:///C:/a.png" alt="x"></p>', {onImagesDropped}), 'Текст\n');
    assert.equal(dropped, 1);
    assert.equal(await paste('<p>Просто текст</p>', {onImagesDropped}), 'Просто текст\n');
    assert.equal(dropped, 1);
});

test('вставка: переносы, зачёркивание, вложенная таблица и рамка', async () => {
    assert.equal(await paste('Первый<br>строка<br><br>Второй'), 'Первый\\\nстрока\n\nВторой\n');
    assert.equal(await paste('<p><s>Старая</s> цена</p>'), '~~Старая~~ цена\n');
    assert.equal(await paste('<table><tr><td>A</td><td><table><tr><td>1</td><td>2</td></tr></table></td></tr><tr><td>B</td></tr></table>'), '| A | 1 2 |\n| :- | :- |\n| B | |\n');
    assert.equal(await paste('<table><tr><td><p>Рамка</p></td></tr></table>'), 'Рамка\n');
});

test('выноска ставится на весь выделенный текст один раз', async () => {
    const {AllSelection} = await import('@milkdown/kit/prose/state');
    const editor = await open('Один\n\nДва\n');
    editor.view.dispatch(editor.view.state.tr.setSelection(new AllSelection(editor.view.state.doc)));
    editor.run('calloutInfo');
    assert.equal(editor.getMarkdown(), '> **Важно**\n>\n> Один\n>\n> Два\n');
    editor.run('calloutInfo');
    assert.equal(editor.getMarkdown(), 'Один\n\nДва\n');
});

test('цитата внутри пункта списка остаётся в нём', async () => {
    const editor = await open('- > Цитата\n- \n- Пункт\n');
    assert.equal(editor.getMarkdown(), '- > Цитата\n-\n- Пункт\n');
});
