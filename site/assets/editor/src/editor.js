// Движок визуального режима: Markdown -> документ ProseMirror -> Markdown.
// Без оформления и без знания о форме. Набор элементов ограничен тем, что выводит MarkdownRenderer.
import {Editor, commandsCtx, defaultValueCtx, editorViewCtx, editorViewOptionsCtx, parserCtx, remarkStringifyOptionsCtx, rootCtx, serializerCtx} from '@milkdown/kit/core';
import {
    commonmark, remarkPreserveEmptyLinePlugin, syncHeadingIdPlugin, insertImageInputRule,
    toggleBlockquoteCommand, toggleBulletListCommand, toggleOrderedListCommand,
} from '@milkdown/kit/preset/commonmark';
import {
    addColAfterCommand, addColBeforeCommand, addRowAfterCommand, addRowBeforeCommand,
    gfm, insertTableCommand, remarkGFMPlugin,
} from '@milkdown/kit/preset/gfm';
import {clipboard} from '@milkdown/kit/plugin/clipboard';
import {cursor} from '@milkdown/kit/plugin/cursor';
import {history} from '@milkdown/kit/plugin/history';
import {trailing} from '@milkdown/kit/plugin/trailing';
import {lift, setBlockType, toggleMark} from '@milkdown/kit/prose/commands';
import {redo, undo} from '@milkdown/kit/prose/history';
import {Fragment, NodeRange, Slice} from '@milkdown/kit/prose/model';
import {EditorState, NodeSelection, Plugin, Selection} from '@milkdown/kit/prose/state';
import {TableMap, deleteColumn, deleteRow, deleteTable, isInTable, moveTableColumn, moveTableRow, selectedRect} from '@milkdown/kit/prose/tables';
import {Decoration, DecorationSet} from '@milkdown/kit/prose/view';
import {$prose} from '@milkdown/kit/utils';
import {CALLOUT_TITLES, calloutLabel} from './callout.js';
import {cleanPastedHtml} from './paste.js';

const without = (preset, ...removed) => {
    const drop = new Set(removed.flat());
    return preset.filter((plugin) => !drop.has(plugin));
};

const ancestor = ($pos, name) => {
    for (let depth = $pos.depth; depth > 0; depth--) {
        if ($pos.node(depth).type.name === name) return {node: $pos.node(depth), start: $pos.start(depth)};
    }
    return null;
};

// Границы ссылки под курсором: позволяет править ссылку, не выделяя её целиком.
const linkRange = (state) => {
    const type = state.schema.marks.link;
    const {$from, empty, from, to} = state.selection;
    if (!empty) {
        let href = null;
        state.doc.nodesBetween(from, to, (node) => {
            href ??= type.isInSet(node.marks)?.attrs.href ?? null;
        });
        return {from, to, href};
    }
    const mark = type.isInSet($from.marks()) || type.isInSet($from.nodeAfter?.marks ?? []);
    if (!mark) return {from, to, href: null};
    let start = $from.start();
    let found = null;
    $from.parent.forEach((node) => {
        const end = start + node.nodeSize;
        if (mark.isInSet(node.marks)) {
            if (found && found.to === start) found.to = end;
            else if (!found || found.to < from) found = {from: start, to: end};
        }
        start = end;
    });
    return {...(found ?? {from, to}), href: mark.attrs.href};
};

const describe = (state) => {
    const {$from, from, to, empty} = state.selection;
    const has = (name) => {
        const type = state.schema.marks[name];
        return empty ? !!type.isInSet(state.storedMarks || $from.marks()) : state.doc.rangeHasMark(from, to, type);
    };
    const block = $from.parent;
    const table = isInTable(state) ? selectedRect(state) : null;
    const quote = ancestor($from, 'blockquote');
    const callout = quote && calloutLabel(quote.node)?.kind;
    const selected = state.selection instanceof NodeSelection ? state.selection.node : null;
    return {
        // "# " на сайте становится H2, поэтому уровень 1 показываем как H2.
        block: block.type.name === 'heading' ? (block.attrs.level <= 2 ? 'h2' : block.attrs.level === 3 ? 'h3' : 'other') : block.type.name,
        bold: has('strong'),
        italic: has('emphasis'),
        link: linkRange(state).href,
        image: selected?.type.name === 'image' ? {...selected.attrs, position: from} : null,
        bulletList: !!ancestor($from, 'bullet_list'),
        orderedList: !!ancestor($from, 'ordered_list'),
        quote: !!quote && !callout,
        callout: callout || null,
        undo: undo(state),
        redo: redo(state),
        table: table && {
            header: table.top === 0,
            rows: table.map.height,
            columns: table.map.width,
            top: table.top,
            bottom: table.bottom - 1,
            left: table.left,
            right: table.right - 1,
            align: table.table.nodeAt(table.map.map[table.left])?.attrs.alignment ?? null,
        },
    };
};

/**
 * @param {{root: HTMLElement, markdown: string, attributes?: Record<string, string>, imageUrl?: (src: string) => ?string, onChange?: () => void, onImagesDropped?: () => void, onState?: (state: object) => void}} options
 */
export async function createEditor({root, markdown, attributes = {}, imageUrl = () => null, onChange = () => {}, onImagesDropped = () => {}, onState = () => {}}) {
    let ready = false;
    const observer = $prose(() => new Plugin({
        view: () => ({
            update: (view, previous) => {
                if (!ready) return;
                if (!view.state.doc.eq(previous.doc)) onChange();
                onState(describe(view.state));
            },
        }),
        props: {
            handleKeyDown: (view, event) => {
                // Перенос строки внутри ячейки в Markdown не сохраняется -- не даём его поставить.
                return event.key === 'Enter' && event.shiftKey && isInTable(view.state);
            },
            transformPastedHTML: (html) => {
                try {
                    return cleanPastedHtml(html);
                } catch (error) {
                    // Неожиданная разметка не должна отменять вставку: схема отбросит лишнее сама.
                    console.error(error);
                    return html;
                }
            },
            // Вид выноски виден в редакторе так же, как на сайте. В документ и Markdown он не пишется.
            decorations: (state) => {
                const decorations = [];
                state.doc.descendants((node, position) => {
                    const kind = node.type.name === 'blockquote' ? calloutLabel(node)?.kind : null;
                    if (kind) decorations.push(Decoration.node(position, position + node.nodeSize, {'data-editor-callout': kind}));
                    return !node.isTextblock;
                });
                return DecorationSet.create(state.doc, decorations);
            },
            // Чужие адреса MarkdownRenderer не выводит. Ссылку post-image: не проверяем по списку:
            // он мог не загрузиться, и перенос абзаца молча удалил бы картинку.
            transformPasted: (slice) => {
                let dropped = false;
                const clean = (fragment) => {
                    const nodes = [];
                    fragment.forEach((node) => {
                        if (node.type.name === 'image') {
                            // Без подписи схема читает из HTML вместо неё описание.
                            const {src, alt, title} = node.attrs;
                            if (src.startsWith('post-image:')) nodes.push(node.type.create({src, alt, title: title === alt ? '' : title}));
                            else dropped = true;
                            return;
                        }
                        nodes.push(node.isLeaf ? node : node.copy(clean(node.content)));
                    });
                    return Fragment.from(nodes);
                };
                const content = clean(slice.content);
                if (dropped) onImagesDropped();
                return new Slice(content, slice.openStart, slice.openEnd);
            },
        },
    }));

    const imageView = (node) => {
        const {src, alt, title} = node.attrs;
        const dom = document.createElement('span');
        const url = imageUrl(src);
        dom.dataset.editorImage = url ? 'own' : 'missing';
        if (!url) {
            // Адрес не запрашиваем: сайт выводит вместо такой картинки её описание.
            dom.textContent = `${src.startsWith('post-image:') ? 'Картинка не найдена' : 'Картинка не из этой статьи'}: ${alt || 'без описания'}`;
            return {dom};
        }
        const image = document.createElement('img');
        image.src = url;
        image.alt = alt;
        dom.append(image);
        if (title) {
            const caption = document.createElement('span');
            caption.dataset.editorCaption = '';
            caption.textContent = title;
            dom.append(caption);
        }
        return {dom};
    };

    const editor = await Editor.make()
        .config((ctx) => {
            ctx.set(rootCtx, root);
            ctx.set(defaultValueCtx, markdown);
            ctx.update(editorViewOptionsCtx, (options) => ({
                ...options,
                attributes,
                nodeViews: {
                    image: imageView,
                },
            }));
            ctx.update(remarkStringifyOptionsCtx, (options) => ({...options, bullet: '-', rule: '-'}));
            ctx.set(remarkGFMPlugin.options.key, {tablePipeAlign: false});
        })
        .use(observer)
        // Пустой абзац иначе сохраняется как "<br />", id заголовков строит сервер.
        .use(without(commonmark, remarkPreserveEmptyLinePlugin, syncHeadingIdPlugin, insertImageInputRule))
        .use(gfm)
        .use(history)
        .use(cursor)
        .use(trailing)
        .use(clipboard)
        .create();

    const view = editor.ctx.get(editorViewCtx);
    const call = (command, payload) => editor.ctx.get(commandsCtx).call(command.key, payload);
    const apply = (command) => command(view.state, view.dispatch, view);
    const {nodes, marks} = view.state.schema;

    // Строка заголовков в Markdown одна и всегда первая, а обычных строк не меньше одной.
    const onRows = (run) => {
        if (!isInTable(view.state)) return false;
        const rect = selectedRect(view.state);
        return run(rect);
    };
    // После удаления крайней строки или столбца курсор остаётся в таблице, а не уходит в текст под ней.
    const removeLine = (command) => onRows(({top, left, tableStart}) => {
        if (!apply(command)) return false;
        const table = view.state.doc.nodeAt(tableStart - 1);
        const map = TableMap.get(table);
        const cell = map.positionAt(Math.min(top, map.height - 1), Math.min(left, map.width - 1), table);
        view.dispatch(view.state.tr.setSelection(Selection.near(view.state.doc.resolve(tableStart + cell + 1))));
        return true;
    });
    const moveRow = (step) => onRows(({top, bottom, map}) => {
        const to = top + step;
        return top > 0 && bottom - top === 1 && to > 0 && to < map.height && apply(moveTableRow({from: top, to}));
    });
    const moveColumn = (step) => onRows(({left, right, map}) => {
        const to = left + step;
        return right - left === 1 && to >= 0 && to < map.width && apply(moveTableColumn({from: left, to}));
    });
    const align = (value) => onRows(({left, right, map, table, tableStart}) => {
        const {tr} = view.state;
        for (let row = 0; row < map.height; row++) {
            for (let column = left; column < right; column++) {
                const position = map.map[row * map.width + column];
                tr.setNodeMarkup(tableStart + position, undefined, {...table.nodeAt(position).attrs, alignment: value});
            }
        }
        view.dispatch(tr);
        return true;
    });

    const quoteAround = () => {
        const quote = ancestor(view.state.selection.$from, 'blockquote');
        return quote && {...quote, label: calloutLabel(quote.node)};
    };
    // Метка со знаком после неё: "Важно: текст" -> "текст". Отдельный абзац с одной меткой уходит целиком.
    const removeLabel = (tr, {node, start, label}) => {
        const paragraph = node.firstChild;
        const rest = paragraph.textContent.slice(label.length).replace(/^[\s:.]+/, '');
        if (!rest && node.childCount > 1) return tr.delete(start, start + paragraph.nodeSize);
        return tr.delete(start + 1, start + 1 + paragraph.textContent.length - rest.length);
    };
    const callout = (kind) => {
        if (isInTable(view.state)) return false;
        const quote = quoteAround();
        if (quote?.label?.kind === kind) {
            if (quote.label.length > 0) view.dispatch(removeLabel(view.state.tr, quote));
            return unquote();
        }
        const title = view.state.schema.text(CALLOUT_TITLES[kind], [marks.strong.create()]);
        const {tr} = view.state;
        if (quote?.label?.length > 0) {
            view.dispatch(tr.replaceWith(quote.start + 1, quote.start + 1 + quote.label.length, title));
            return true;
        }
        let start = quote?.start;
        if (!quote) {
            const {$from, $to} = view.state.selection;
            const from = $from.depth === 0 ? $from.pos : $from.before(1);
            const to = $to.depth === 0 ? $to.pos : $to.after(1);
            if (from === to) return false;
            tr.wrap(new NodeRange(tr.doc.resolve(from), tr.doc.resolve(to), 0), [{type: nodes.blockquote}]);
            start = from + 1;
        }
        // Метка -- отдельный абзац: на сайте она и есть заголовок выноски.
        const label = nodes.paragraph.create(null, title);
        tr.insert(start, label);
        // "Выделить всё" остаётся снаружи цитаты: повторное нажатие вложило бы её в ещё одну.
        if (tr.selection.$from.depth === 0) tr.setSelection(Selection.near(tr.doc.resolve(start + label.nodeSize)));
        view.dispatch(tr);
        return true;
    };
    // Снимает цитату со всего содержимого, а не только с абзаца под курсором.
    const unquote = () => {
        const quote = quoteAround();
        if (!quote) return false;
        const {tr} = view.state;
        const range = tr.doc.resolve(quote.start + 1).blockRange(tr.doc.resolve(quote.start + quote.node.content.size - 1), (node) => node.type === nodes.blockquote);
        if (!range) return apply(lift);
        view.dispatch(tr.lift(range, range.depth - 1));
        return true;
    };

    const commands = {
        paragraph: () => apply(setBlockType(nodes.paragraph)),
        h2: () => apply(setBlockType(nodes.heading, {level: 2})),
        h3: () => apply(setBlockType(nodes.heading, {level: 3})),
        bold: () => apply(toggleMark(marks.strong)),
        italic: () => apply(toggleMark(marks.emphasis)),
        bulletList: () => call(toggleBulletListCommand),
        orderedList: () => call(toggleOrderedListCommand),
        quote: () => {
            const quote = quoteAround();
            if (quote?.label?.length > 0) {
                view.dispatch(removeLabel(view.state.tr, quote));
                return true;
            }
            return quote ? unquote() : call(toggleBlockquoteCommand);
        },
        calloutSummary: () => callout('calloutSummary'),
        calloutInfo: () => callout('calloutInfo'),
        calloutTip: () => callout('calloutTip'),
        undo: () => apply(undo),
        redo: () => apply(redo),
        link: (href) => {
            const range = linkRange(view.state);
            const mark = marks.link.create({href});
            const tr = view.state.tr;
            if (range.from === range.to) {
                tr.insert(range.from, view.state.schema.text(href, [mark]));
            } else {
                tr.removeMark(range.from, range.to, marks.link).addMark(range.from, range.to, mark);
            }
            view.dispatch(tr);
            return true;
        },
        unlink: () => {
            const range = linkRange(view.state);
            view.dispatch(view.state.tr.removeMark(range.from, range.to, marks.link));
            return true;
        },
        // Картинка -- отдельный абзац: на сайте он становится figure с подписью.
        image: ({src, alt, title = ''}) => {
            if (isInTable(view.state)) return false;
            const {selection, doc, tr} = view.state;
            const {$from} = selection;
            const block = $from.depth > 0 ? $from.node(1) : null;
            const from = block ? $from.before(1) : selection.to;
            const to = block ? $from.after(1) : selection.to;
            const start = block?.type === nodes.paragraph && block.childCount === 0 ? from : to;
            const content = [nodes.paragraph.create(null, nodes.image.create({src, alt, title}))];
            // Курсору нужен абзац после картинки, иначе текст допишется к ней же.
            if (to === doc.content.size) content.push(nodes.paragraph.create());
            tr.replaceWith(start, to, content);
            view.dispatch(tr.setSelection(Selection.near(tr.doc.resolve(start + content[0].nodeSize + 1))).scrollIntoView());
            return true;
        },
        // original -- картинка из состояния на момент открытия панели: выделение с тех пор могло уйти,
        // а правка текста выше -- сдвинуть позицию. Из одинаковых картинок берём ближайшую.
        updateImage: ({original, alt, title = ''}) => {
            const {doc, tr} = view.state;
            const distance = (position) => Math.abs(position - original.position);
            let found = null;
            doc.descendants((node, position) => {
                if (node.type !== nodes.image || ['src', 'alt', 'title'].some((name) => node.attrs[name] !== original[name])) return;
                if (found === null || distance(position) < distance(found)) found = position;
            });
            if (found === null) return false;
            tr.setNodeMarkup(found, undefined, {src: original.src, alt, title});
            view.dispatch(tr.setSelection(NodeSelection.create(tr.doc, found)));
            return true;
        },
        table: ({rows, columns}) => !isInTable(view.state) && call(insertTableCommand, {row: rows, col: columns}),
        rowBefore: () => onRows(({top}) => top > 0 && call(addRowBeforeCommand)),
        rowAfter: () => call(addRowAfterCommand),
        rowUp: () => moveRow(-1),
        rowDown: () => moveRow(1),
        rowDelete: () => onRows(({top, bottom, map}) => top > 0 && map.height - (bottom - top) >= 2 && removeLine(deleteRow)),
        columnBefore: () => call(addColBeforeCommand),
        columnAfter: () => call(addColAfterCommand),
        columnLeft: () => moveColumn(-1),
        columnRight: () => moveColumn(1),
        columnDelete: () => onRows(({left, right, map}) => right - left < map.width && removeLine(deleteColumn)),
        alignLeft: () => align('left'),
        alignCenter: () => align('center'),
        alignRight: () => align('right'),
        tableDelete: () => apply(deleteTable),
    };

    ready = true;
    onState(describe(view.state));

    return {
        // Пустые абзацы нужны только курсору: на сайте их нет, в Markdown они дали бы лишние пустые строки.
        getMarkdown: () => {
            const filled = (parent) => {
                const content = [];
                parent.forEach((node) => {
                    if (node.type === nodes.paragraph && node.childCount === 0) return;
                    if (![nodes.blockquote, nodes.bullet_list, nodes.ordered_list, nodes.list_item].includes(node.type)) {
                        content.push(node);
                        return;
                    }
                    const inner = filled(node);
                    if (inner.length > 0) content.push(node.copy(Fragment.from(inner)));
                    // Пустой пункт списка виден на сайте, пустая цитата -- нет.
                    else if (node.type === nodes.list_item) content.push(node);
                });
                return content;
            };
            const blocks = filled(view.state.doc);
            return blocks.length === 0 ? '' : editor.ctx.get(serializerCtx)(view.state.doc.copy(Fragment.from(blocks)));
        },
        // Новый текст -- новое состояние: отмена не должна возвращать текст, который правили в другом режиме.
        setMarkdown: (value) => {
            const doc = editor.ctx.get(parserCtx)(value);
            ready = false;
            try {
                view.updateState(EditorState.create({doc, plugins: view.state.plugins}));
            } finally {
                ready = true;
            }
            onState(describe(view.state));
        },
        run: (name, payload) => {
            view.focus();
            return commands[name]?.(payload) ?? false;
        },
        focus: () => view.focus(),
        // Курсор в точку, куда отпустили файл.
        selectAt: (left, top) => {
            const target = view.posAtCoords({left, top});
            if (target) view.dispatch(view.state.tr.setSelection(Selection.near(view.state.doc.resolve(target.pos))));
        },
        // Адреса картинок стали известны позже текста. Новая функция заставляет ProseMirror перерисовать узлы.
        refreshImages: () => view.setProps({nodeViews: {image: (node) => imageView(node)}}),
        view,
    };
}
