// Визуальный режим поля «Текст». Источник данных -- textarea с Markdown: в неё пишет редактор,
// её отправляет форма, по ней считаются предпросмотр и актуальность подготовки ИИ.
// Движок -- markdown-editor.js (site/assets/editor). Не загрузился -- остаётся режим Markdown.
(() => {
    const host = document.querySelector('[data-admin-visual-editor]');
    const textarea = host?.querySelector('textarea');
    const form = textarea?.form;
    if (!host || !textarea || !form) return;

    const find = (selector) => host.querySelector(selector);
    const modes = find('[data-editor-modes]');
    const visual = find('[data-editor-visual]');
    const root = find('[data-editor-root]');
    const message = find('[data-editor-message]');
    const tableTools = find('[data-editor-table-tools]');
    const linkInput = find('[data-editor-link]');
    const linkError = find('[data-editor-link-error]');
    const toolbars = [...host.querySelectorAll('[data-editor-toolbar]')];
    const buttons = [...host.querySelectorAll('[data-editor-command]')];
    const panels = [...host.querySelectorAll('[data-editor-panel]')];
    const label = document.getElementById(`${textarea.id}_label`);

    let editor = null;
    let mode = 'markdown';
    let state = null;
    // Текст поля, которому соответствует документ, и его же запись редактором: пока правок нет,
    // поле сохраняет исходный текст буква в букву, а не нормализованный Markdown.
    let synced = textarea.value;
    let original = synced;
    let baseline = '';
    let timer = 0;
    let pending = false;
    let writing = false;

    const markdown = () => editor.getMarkdown().trimEnd();
    const flush = () => {
        clearTimeout(timer);
        if (!pending) return;
        pending = false;
        const text = markdown();
        synced = text === baseline ? original : text;
        if (synced === textarea.value) return;
        writing = true;
        textarea.value = synced;
        textarea.dispatchEvent(new Event('input', {bubbles: true}));
        writing = false;
    };
    const load = (text) => {
        clearTimeout(timer);
        pending = false;
        editor.setMarkdown(text);
        synced = original = text;
        baseline = markdown();
    };
    const say = (text) => {
        message.textContent = text;
        message.hidden = !text;
    };

    const closePanels = () => {
        panels.forEach((panel) => { panel.hidden = true; });
        images?.close();
    };
    const openPanel = (name) => {
        closePanels();
        const panel = panels.find((item) => item.dataset.editorPanel === name);
        panel.hidden = false;
        const input = panel.querySelector('input');
        input.focus();
        input.select();
    };

    const focusText = () => (mode === 'visual' ? editor.focus() : textarea.focus());
    // Любой знак разметки в описании и подписи остаётся обычным знаком.
    const escape = (text) => text.replace(/\s+/g, ' ').replace(/[\\`*_{}[\]<>&"!|~]/g, '\\$&');
    const insertImage = (image) => {
        if (mode === 'visual') {
            return editor.run('image', image);
        }
        // Выделенный текст не заменяем: картинка встаёт после него.
        const {selectionEnd: end, value} = textarea;
        const before = value.slice(0, end).trimEnd();
        const after = value.slice(end).trimStart();
        const markdownImage = `![${escape(image.alt)}](${image.src}${image.title ? ` "${escape(image.title)}"` : ''})`;
        const inserted = `${before ? '\n\n' : ''}${markdownImage}${after ? '\n\n' : ''}`;
        textarea.setRangeText(inserted, before.length, value.length - after.length, 'end');
        textarea.dispatchEvent(new Event('input', {bubbles: true}));
        textarea.focus();
        return true;
    };
    const images = window.AdminPostImages?.create({
        panel: find('[data-editor-images]'),
        insert: insertImage,
        update: (image) => editor.run('updateImage', image),
        isUsed: (reference) => {
            if (mode === 'visual') flush();
            return textarea.value.includes(reference);
        },
        leave: focusText,
    });
    const imagesNotice = () => {
        if (images?.failed()) return 'Картинки статьи не загрузились, вместо них видны описания. Текст не затронут. Чтобы повторить, откройте вставку картинки.';
        const missing = (textarea.value.match(/post-image:[a-f0-9]{32}/g) ?? []).some((reference) => !images?.url(reference));
        return missing ? 'В тексте есть картинка, которой нет у этой статьи. На сайте вместо неё будет описание: загрузите картинку заново или уберите её.' : '';
    };
    const openImage = (file = null) => {
        closePanels();
        say('');
        images.open({file, selected: mode === 'visual' && !file ? state.image : null});
        if (!images.failed()) return;
        images.load().then(() => {
            editor?.refreshImages();
            say(imagesNotice());
        });
    };
    // Место, куда отпустили файл, а не прежнее место курсора.
    const placeCursor = ({clientX, clientY}) => {
        if (mode === 'visual') {
            editor.selectAt(clientX, clientY);
            return;
        }
        const caret = document.caretPositionFromPoint?.(clientX, clientY);
        if (caret?.offsetNode === textarea) {
            textarea.setSelectionRange(caret.offset, caret.offset);
        } else {
            say('Картинка встанет туда, где стоит курсор.');
        }
    };
    // Снимок экрана из буфера или файл с диска. Word и Excel кладут рядом текст -- это обычная вставка.
    const takeFile = (event, transfer) => {
        const files = [...(transfer?.files ?? [])];
        // Картинку внутри текста перетаскивает сам редактор, хотя браузер прикладывает к ней файл.
        if (files.length === 0 || transfer.getData('text/plain').trim() || (mode === 'visual' && editor.view.dragging)) return;
        // Без отмены браузер открыл бы отпущенный файл вместо страницы.
        event.preventDefault();
        event.stopPropagation();
        const file = files.find((item) => item.type.startsWith('image/'));
        if (!file) {
            say('В текст можно добавить только картинку JPEG, PNG или WebP.');
            return;
        }
        const dropped = event.type === 'drop';
        if (dropped && mode === 'visual') placeCursor(event);
        if (mode === 'visual' && state.table) {
            say('В таблицу картинку вставить нельзя. Выберите место вне таблицы.');
            return;
        }
        openImage(file);
        if (dropped && mode !== 'visual') placeCursor(event);
    };
    const bindImages = () => {
        if (!images) return;
        find('[data-editor-image-open]').hidden = false;
        find('[data-editor-image-open]').addEventListener('click', () => openImage());
        [root, textarea].forEach((area) => {
            area.addEventListener('paste', (event) => takeFile(event, event.clipboardData), true);
            area.addEventListener('drop', (event) => takeFile(event, event.dataTransfer), true);
            area.addEventListener('dragover', (event) => {
                if (event.dataTransfer?.types.includes('Files')) event.preventDefault();
            });
        });
    };

    const showMode = (next) => {
        mode = next;
        // В визуальном режиме та же кнопка есть в панели.
        find('[data-editor-image-open]').hidden = !images || next === 'visual';
        visual.hidden = next !== 'visual';
        textarea.hidden = next === 'visual';
        modes.querySelectorAll('[data-editor-mode]').forEach((button) => {
            button.setAttribute('aria-pressed', String(button.dataset.editorMode === next));
        });
        closePanels();
    };
    const switchTo = (next) => {
        if (next === mode) return;
        say('');
        if (next === 'visual') {
            try {
                if (textarea.value !== synced) load(textarea.value);
            } catch (error) {
                console.error(error);
                say('Этот текст не удалось открыть визуально. Он не изменён, продолжайте в режиме Markdown.');
                return;
            }
        } else {
            flush();
        }
        showMode(next);
    };

    const isOn = (name) => {
        if (name.startsWith('align')) return state.table?.align === name.slice(5).toLowerCase();
        if (name.startsWith('callout')) return state.callout === name;
        return name === state.block || (['link', 'image'].includes(name) ? !!state[name] : state[name] === true);
    };
    const isAvailable = (command) => {
        const table = state.table;
        switch (command) {
            case 'undo': return state.undo;
            case 'redo': return state.redo;
            case 'open-table': return !table;
            case 'open-image': return !!images && (!table || !!state.image);
            // Внутри ячейки Markdown допускает только строку текста.
            case 'h2': case 'h3': case 'bulletList': case 'orderedList': case 'quote':
            case 'calloutSummary': case 'calloutInfo': case 'calloutTip': return !table;
            case 'rowBefore': return !!table && !table.header;
            case 'rowUp': return !!table && table.top > 1 && table.top === table.bottom;
            case 'rowDown': return !!table && !table.header && table.top === table.bottom && table.bottom < table.rows - 1;
            case 'rowDelete': return !!table && !table.header && table.rows - (table.bottom - table.top + 1) >= 2;
            case 'columnLeft': return !!table && table.left > 0 && table.left === table.right;
            case 'columnRight': return !!table && table.left === table.right && table.right < table.columns - 1;
            case 'columnDelete': return !!table && table.right - table.left + 1 < table.columns;
            default: return true;
        }
    };
    // Панель -- одна остановка Tab, внутри стрелки (WAI-ARIA Toolbar).
    const syncTabStops = () => toolbars.forEach((toolbar) => {
        const enabled = [...toolbar.querySelectorAll('button')].filter((button) => !button.disabled);
        const current = enabled.find((button) => button.tabIndex === 0) || enabled[0];
        toolbar.querySelectorAll('button').forEach((button) => { button.tabIndex = button === current ? 0 : -1; });
    });
    const onState = (next) => {
        state = next;
        buttons.forEach((button) => {
            button.disabled = !isAvailable(button.dataset.editorCommand);
            if (button.dataset.editorState) button.setAttribute('aria-pressed', String(isOn(button.dataset.editorState)));
        });
        tableTools.hidden = !state.table;
        syncTabStops();
    };
    const onChange = () => {
        pending = true;
        clearTimeout(timer);
        timer = setTimeout(flush, 150);
    };

    const linkAddress = (value) => {
        const text = value.trim();
        if (/^(https?:\/\/|mailto:|tel:)\S+$/i.test(text) || /^[/#]\S*$/.test(text)) return text;
        return /^[\p{L}\p{N}-]+(\.[\p{L}\p{N}-]+)+([/?#]\S*)?$/u.test(text) ? `https://${text}` : null;
    };
    const setLinkError = (text) => {
        linkError.textContent = text;
        linkError.hidden = !text;
        linkInput.toggleAttribute('aria-invalid', !!text);
    };
    const number = (selector) => {
        const input = find(selector);
        return Math.min(Number(input.max), Math.max(Number(input.min), Math.round(Number(input.value)) || Number(input.min)));
    };
    const apply = (action) => {
        if (action === 'link') {
            const address = linkAddress(linkInput.value);
            if (!address) {
                setLinkError('Укажите адрес: https://…, /раздел-сайта, mailto: или tel:.');
                linkInput.focus();
                return;
            }
            editor.run('link', address);
        } else if (action === 'table') {
            editor.run('table', {columns: number('[data-editor-columns]'), rows: number('[data-editor-rows]')});
        } else {
            editor.run(action);
        }
        closePanels();
    };
    const command = (name) => {
        if (name === 'open-link') {
            setLinkError('');
            linkInput.value = state.link || '';
            openPanel('link');
        } else if (name === 'open-table') {
            openPanel('table');
        } else if (name === 'open-image') {
            openImage();
        } else {
            closePanels();
            editor.run(name);
        }
    };

    const bind = () => {
        modes.addEventListener('click', (event) => {
            const button = event.target.closest('[data-editor-mode]');
            if (button) switchTo(button.dataset.editorMode);
        });
        toolbars.forEach((toolbar) => {
            // Нажатие мышью не забирает выделение у текста.
            toolbar.addEventListener('mousedown', (event) => event.preventDefault());
            toolbar.addEventListener('click', (event) => {
                const button = event.target.closest('[data-editor-command]');
                if (button) command(button.dataset.editorCommand);
            });
            toolbar.addEventListener('keydown', (event) => {
                const enabled = [...toolbar.querySelectorAll('button')].filter((button) => !button.disabled);
                const index = enabled.indexOf(document.activeElement);
                const target = {
                    ArrowRight: (index + 1) % enabled.length,
                    ArrowLeft: (index - 1 + enabled.length) % enabled.length,
                    Home: 0,
                    End: enabled.length - 1,
                }[event.key];
                if (index === -1 || target === undefined) return;
                event.preventDefault();
                enabled.forEach((button, position) => { button.tabIndex = position === target ? 0 : -1; });
                enabled[target].focus();
            });
        });
        panels.forEach((panel) => {
            // Поля панели не относятся к статье: форма не должна считать их правкой.
            ['input', 'change'].forEach((type) => panel.addEventListener(type, (event) => event.stopPropagation()));
            panel.addEventListener('click', (event) => {
                const action = event.target.closest('[data-editor-apply]');
                if (action) {
                    apply(action.dataset.editorApply);
                } else if (event.target.closest('[data-editor-close]')) {
                    closePanels();
                    editor.focus();
                }
            });
            panel.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') {
                    closePanels();
                    editor.focus();
                } else if (event.key === 'Enter' && event.target instanceof HTMLInputElement) {
                    event.preventDefault();
                    apply(panel.dataset.editorPanel);
                }
            });
        });
        root.addEventListener('keydown', (event) => {
            if (event.key === 'F10' && event.altKey) {
                event.preventDefault();
                toolbars[0].querySelector('button[tabindex="0"]')?.focus();
            }
        });
        root.addEventListener('focusout', flush);
        // Скрытое поле фокус не примет: щелчок по подписи ведёт в редактор.
        label?.addEventListener('click', (event) => {
            if (mode !== 'visual') return;
            event.preventDefault();
            editor.focus();
        });
        // Фаза capture: поле обновляется раньше, чем post-editor.js снимет отметку о правках или спросит об уходе.
        form.addEventListener('submit', flush, true);
        window.addEventListener('beforeunload', flush, true);
        // Поле изменил другой скрипт или восстановил браузер.
        const external = () => {
            if (writing || mode !== 'visual' || textarea.value === synced) return;
            try {
                load(textarea.value);
            } catch {
                showMode('markdown');
            }
        };
        textarea.addEventListener('input', external);
        window.addEventListener('pageshow', external);
    };

    const start = async () => {
        bindImages();
        await images?.load();
        if (!window.AdminMarkdownEditor) throw new Error('markdown-editor.js is not loaded');
        editor = await window.AdminMarkdownEditor.create({
            root,
            markdown: synced,
            attributes: {role: 'textbox', 'aria-multiline': 'true', 'aria-labelledby': `${textarea.id}_label`},
            imageUrl: (src) => images?.url(src) ?? null,
            onChange,
            onImagesDropped: () => say('Картинки из буфера не перенесены. Вставьте их в текст отдельно: кнопкой «Картинка» или перетащите файл.'),
            onState,
        });
        baseline = markdown();
        bind();
        modes.hidden = false;
        switchTo('visual');
        say(imagesNotice());
    };
    start().catch((error) => {
        console.error(error);
        say('Визуальный редактор не загрузился. Текст можно править в режиме Markdown.');
    });
})();
