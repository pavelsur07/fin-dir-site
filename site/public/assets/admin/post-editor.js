// Редактор статьи: счётчики символов, сниппет поиска, предупреждение о несохранённых правках
// и предпросмотр текста без сохранения. Скрипт меняет только текст, атрибуты hidden/data-over
// и содержимое панели предпросмотра; оформление задают классы в Twig. Без скрипта форма работает.
(() => {
    const form = document.querySelector('form[data-admin-post-form]');
    if (!(form instanceof HTMLFormElement)) {
        return;
    }
    const field = (name) => form.elements.namedItem(`post[${name}]`);
    const value = (name) => {
        const element = field(name);
        return element instanceof HTMLInputElement || element instanceof HTMLTextAreaElement ? element.value.trim() : '';
    };
    // Длина в символах, как mb_strlen на сервере (эмодзи -- один символ).
    const length = (text) => [...text].length;

    // Счётчики символов.
    form.querySelectorAll('[data-admin-counter-for]').forEach((counter) => {
        const input = document.getElementById(counter.dataset.adminCounterFor);
        const max = Number(counter.dataset.max);
        if (!(input instanceof HTMLInputElement || input instanceof HTMLTextAreaElement) || !max) {
            return;
        }
        const sync = () => {
            const count = length(input.value);
            counter.textContent = `${count} / ${max}`;
            counter.toggleAttribute('data-over', count > max);
        };
        input.addEventListener('input', sync);
    });

    // Сниппет поиска: те же правила подстановки, что у страницы статьи.
    const snippet = form.querySelector('[data-admin-snippet]');
    if (snippet) {
        const title = snippet.querySelector('[data-admin-snippet-title]');
        const url = snippet.querySelector('[data-admin-snippet-url]');
        const description = snippet.querySelector('[data-admin-snippet-description]');
        const slugInput = field('slug');
        const initialSlug = url ? url.textContent.trim().slice((url.dataset.base || '').length) : '';
        const sync = () => {
            if (title) {
                title.textContent = `${value('metaTitle') || value('title') || title.dataset.empty} — Ваш Финдир`;
            }
            if (url && slugInput instanceof HTMLInputElement && !slugInput.disabled) {
                url.textContent = `${url.dataset.base}${value('slug') || initialSlug || url.dataset.empty}`;
            }
            if (description) {
                description.textContent = value('metaDescription') || value('excerpt') || description.dataset.empty;
            }
        };
        ['title', 'slug', 'excerpt', 'metaTitle', 'metaDescription'].forEach((name) => field(name)?.addEventListener('input', sync));
    }

    // Несохранённые правки: предупреждение браузера при уходе со страницы.
    const dirtyNote = form.querySelector('[data-admin-dirty]');
    let dirty = false;
    const markDirty = () => {
        if (!dirty) {
            dirty = true;
            if (dirtyNote) {
                dirtyNote.hidden = false;
            }
        }
    };
    form.addEventListener('input', markDirty);
    form.addEventListener('change', markDirty);
    form.addEventListener('submit', () => {
        dirty = false;
    });
    window.addEventListener('beforeunload', (event) => {
        if (dirty) {
            event.preventDefault();
            event.returnValue = '';
        }
    });

    // Предпросмотр текста без сохранения.
    const panel = form.querySelector('[data-admin-preview-panel]');
    const refresh = panel?.querySelector('[data-admin-preview-refresh]');
    const output = panel?.querySelector('[data-admin-preview]');
    if (panel && refresh instanceof HTMLButtonElement && output) {
        panel.hidden = false;
        refresh.addEventListener('click', async () => {
            const body = new FormData();
            body.append('_token', refresh.dataset.token || '');
            body.append('body', field('body') instanceof HTMLTextAreaElement ? field('body').value : '');
            refresh.disabled = true;
            output.setAttribute('aria-busy', 'true');
            try {
                const response = await fetch(refresh.dataset.url, {method: 'POST', body, credentials: 'same-origin'});
                const text = await response.text();
                if (response.ok) {
                    // Ответ -- HTML MarkdownRenderer: сырой HTML из текста вырезан сервером.
                    output.innerHTML = text;
                } else {
                    output.textContent = response.status === 422 ? text : 'Не удалось построить предпросмотр. Обновите страницу и попробуйте ещё раз.';
                }
            } catch {
                output.textContent = 'Нет связи с сервером. Проверьте подключение и попробуйте ещё раз.';
            } finally {
                refresh.disabled = false;
                output.removeAttribute('aria-busy');
            }
        });
    }
})();

// Предпросмотр кадра выполняется в canvas. Исходный файл и положение кадра
// отправляются той же формой, окончательная обработка всегда выполняется сервером.
(() => {
    const form = document.querySelector('form[data-admin-post-form]');
    const input = form?.querySelector('input[type="file"][name="post[coverUpload]"]');
    const position = form?.querySelector('input[name="post[coverCrop]"]');
    const editor = form?.querySelector('[data-admin-cover-editor]');
    const canvas = editor?.querySelector('[data-admin-cover-canvas]');
    const horizontal = editor?.querySelector('[data-admin-cover-x]');
    const vertical = editor?.querySelector('[data-admin-cover-y]');
    const zoom = editor?.querySelector('[data-admin-cover-zoom]');
    const drop = form?.querySelector('[data-admin-cover-drop]');
    const message = form?.querySelector('[data-admin-cover-message]');
    const previous = form?.querySelector('[data-admin-post-cover]');
    const context = canvas?.getContext('2d');
    if (!input || !position || !editor || !canvas || !context || !horizontal || !vertical || !zoom || !drop || !message) {
        return;
    }

    let bitmap = null;
    let sequence = 0;
    let drag = null;
    const setMessage = (text) => {
        message.textContent = text;
        message.hidden = !text;
    };
    const reset = () => {
        horizontal.value = '50';
        vertical.value = '50';
        zoom.value = '0';
        position.value = '50,50,0';
    };
    const rectangle = () => {
        // Тот же расчёт в целых блоках 16×9, что в PostCoverCrop на сервере.
        const maxUnits = Math.min(Math.floor(bitmap.width / 16), Math.floor(bitmap.height / 9));
        const units = Math.round(maxUnits - (maxUnits - 75) * Number(zoom.value) / 100);
        const width = units * 16;
        const height = units * 9;
        return {
            width,
            height,
            x: Math.round((bitmap.width - width) * Number(horizontal.value) / 100),
            y: Math.round((bitmap.height - height) * Number(vertical.value) / 100),
        };
    };
    const render = () => {
        if (!bitmap) return;
        const crop = rectangle();
        context.fillStyle = '#fff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.drawImage(bitmap, crop.x, crop.y, crop.width, crop.height, 0, 0, canvas.width, canvas.height);
        position.value = `${horizontal.value},${vertical.value},${zoom.value}`;
        horizontal.disabled = crop.width === bitmap.width;
        vertical.disabled = crop.height === bitmap.height;
        zoom.disabled = Math.min(Math.floor(bitmap.width / 16), Math.floor(bitmap.height / 9)) === 75;
    };
    const load = async () => {
        const current = ++sequence;
        bitmap?.close();
        bitmap = null;
        drag = null;
        reset();
        editor.hidden = true;
        if (previous) previous.hidden = false;
        setMessage('');
        const file = input.files?.[0];
        if (!file) return;
        if (file.size > 12000000) {
            setMessage('Файл больше 12 МБ. Выберите другое изображение.');
            return;
        }
        setMessage('Подготовка предпросмотра…');
        try {
            const decoded = await createImageBitmap(file, {imageOrientation: 'from-image'});
            if (current !== sequence) {
                decoded.close();
                return;
            }
            if (decoded.width < 1200 || decoded.height < 675 || decoded.width > 8192 || decoded.height > 8192 || decoded.width * decoded.height > 16000000) {
                decoded.close();
                setMessage('Нужен кадр не менее 1200 × 675 px, фото до 16 Мп и 8192 px на сторону.');
                return;
            }
            bitmap = decoded;
            editor.hidden = false;
            if (previous) previous.hidden = true;
            render();
            setMessage(`${bitmap.width} × ${bitmap.height} px · Обложка 1200 × 675 px`);
        } catch {
            if (current === sequence) {
                setMessage('Предпросмотр недоступен. При сохранении сервер проверит файл и обрежет его по центру.');
            }
        }
    };
    input.addEventListener('change', load);
    drop.querySelector('[data-admin-cover-drop-hint]').hidden = false;
    drop.addEventListener('dragover', (event) => {
        if (event.dataTransfer?.types.includes('Files')) event.preventDefault();
    });
    drop.addEventListener('drop', (event) => {
        const files = event.dataTransfer?.files;
        if (!files?.length) return;
        event.preventDefault();
        if (files.length !== 1) {
            setMessage('Выберите одну фотографию для обложки.');
            return;
        }
        input.files = files;
        input.dispatchEvent(new Event('change', {bubbles: true}));
    });
    [horizontal, vertical, zoom].forEach((range) => range.addEventListener('input', render));
    editor.querySelector('[data-admin-cover-reset]').addEventListener('click', () => {
        reset();
        render();
    });
    canvas.addEventListener('pointerdown', (event) => {
        if (!bitmap || event.button !== 0) return;
        const crop = rectangle();
        const bounds = canvas.getBoundingClientRect();
        drag = {id: event.pointerId, x: event.clientX, y: event.clientY, crop, bounds};
        canvas.setPointerCapture(event.pointerId);
    });
    canvas.addEventListener('pointermove', (event) => {
        if (!drag || drag.id !== event.pointerId || !bitmap) return;
        const percent = (start, delta, free) => free === 0 ? 50 : Math.max(0, Math.min(100, Math.round((start - delta) / free * 100)));
        horizontal.value = String(percent(drag.crop.x, (event.clientX - drag.x) * drag.crop.width / drag.bounds.width, bitmap.width - drag.crop.width));
        vertical.value = String(percent(drag.crop.y, (event.clientY - drag.y) * drag.crop.height / drag.bounds.height, bitmap.height - drag.crop.height));
        render();
    });
    canvas.addEventListener('lostpointercapture', () => { drag = null; });
    // Браузер может восстановить hidden-поле после ошибки, но файл всё равно нужно выбрать заново.
    reset();
})();
