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
    assert.match(editor.root.textContent, /Картинка: Схема/);
    assert.equal(editor.getMarkdown(), source);
});
