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
import {setBlockType, toggleMark} from '@milkdown/kit/prose/commands';
import {redo, undo} from '@milkdown/kit/prose/history';
import {Fragment, Slice} from '@milkdown/kit/prose/model';
import {EditorState, Plugin, Selection} from '@milkdown/kit/prose/state';
import {TableMap, deleteColumn, deleteRow, deleteTable, isInTable, moveTableColumn, moveTableRow, selectedRect} from '@milkdown/kit/prose/tables';
import {$prose} from '@milkdown/kit/utils';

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
    return {
        // "# " на сайте становится H2, поэтому уровень 1 показываем как H2.
        block: block.type.name === 'heading' ? (block.attrs.level <= 2 ? 'h2' : block.attrs.level === 3 ? 'h3' : 'other') : block.type.name,
        bold: has('strong'),
        italic: has('emphasis'),
        link: linkRange(state).href,
        bulletList: !!ancestor($from, 'bullet_list'),
        orderedList: !!ancestor($from, 'ordered_list'),
        quote: !!ancestor($from, 'blockquote'),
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
 * @param {{root: HTMLElement, markdown: string, attributes?: Record<string, string>, onChange?: () => void, onState?: (state: object) => void}} options
 */
export async function createEditor({root, markdown, attributes = {}, onChange = () => {}, onState = () => {}}) {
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
            // Картинки из буфера ссылаются на чужие сайты и файлы: MarkdownRenderer их не выводит.
            transformPasted: (slice) => {
                const clean = (fragment) => {
                    const nodes = [];
                    fragment.forEach((node) => {
                        if (node.type.name === 'image') return;
                        nodes.push(node.isLeaf ? node : node.copy(clean(node.content)));
                    });
                    return Fragment.from(nodes);
                };
                return new Slice(clean(slice.content), slice.openStart, slice.openEnd);
            },
        },
    }));

    const editor = await Editor.make()
        .config((ctx) => {
            ctx.set(rootCtx, root);
            ctx.set(defaultValueCtx, markdown);
            ctx.update(editorViewOptionsCtx, (options) => ({
                ...options,
                attributes,
                nodeViews: {
                    // Адрес не запрашиваем: сайт выводит вместо такой картинки её описание.
                    image: (node) => {
                        const dom = document.createElement('span');
                        dom.dataset.editorImage = '';
                        dom.textContent = `Картинка: ${node.attrs.alt || 'без описания'}`;
                        return {dom};
                    },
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

    const commands = {
        paragraph: () => apply(setBlockType(nodes.paragraph)),
        h2: () => apply(setBlockType(nodes.heading, {level: 2})),
        h3: () => apply(setBlockType(nodes.heading, {level: 3})),
        bold: () => apply(toggleMark(marks.strong)),
        italic: () => apply(toggleMark(marks.emphasis)),
        bulletList: () => call(toggleBulletListCommand),
        orderedList: () => call(toggleOrderedListCommand),
        quote: () => call(toggleBlockquoteCommand),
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
            const blocks = [];
            view.state.doc.forEach((node) => {
                if (node.type !== nodes.paragraph || node.childCount > 0) blocks.push(node);
            });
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
        view,
    };
}
