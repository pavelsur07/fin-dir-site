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
    const markDirty = (event) => {
        if (event.target.closest('[data-admin-ai]')) return;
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
            // Картинки выводятся только у своей статьи.
            body.append('post', refresh.dataset.post || '');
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
    const load = async (event) => {
        const requestedCrop = event instanceof CustomEvent ? event.detail?.crop : null;
        const current = ++sequence;
        bitmap?.close();
        bitmap = null;
        drag = null;
        reset();
        if (typeof requestedCrop === 'string' && /^(?:100|[0-9]{1,2}),(?:100|[0-9]{1,2}),(?:100|[0-9]{1,2})$/.test(requestedCrop)) {
            [horizontal.value, vertical.value, zoom.value] = requestedCrop.split(',');
            position.value = requestedCrop;
        }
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

// Предложения ИИ остаются в отдельной панели до явного применения редактором.
(() => {
    const form = document.querySelector('form[data-admin-post-form]');
    const panel = form?.querySelector('[data-admin-ai]');
    if (!panel) return;

    const field = (name) => form.elements.namedItem(`post[${name}]`);
    const body = field('body');
    const base = panel.dataset.url;
    const find = (selector) => panel.querySelector(selector);
    const button = (selector) => find(selector).querySelector('button');
    const prepare = button('[data-ai-prepare]');
    const refresh = button('[data-ai-refresh]');
    const generate = button('[data-ai-generate]');
    const coverRefresh = button('[data-ai-cover-refresh]');
    const coverPrepare = button('[data-ai-cover-prepare]');
    const coverStatus = find('[data-ai-cover-status]');
    const coverError = find('[data-ai-cover-error]');
    const coverView = find('[data-ai-cover-view]');
    const applyAll = button('[data-ai-apply-all]');
    const allFeedback = find('[data-ai-all-feedback]');
    const result = find('[data-ai-result]');
    const stale = find('[data-ai-stale]');
    const status = find('[data-ai-status]');
    const error = find('[data-ai-error]');
    const select = find('[data-ai-select]');
    const plot = find('[data-ai-plot]');
    const attempts = find('[data-ai-attempts]');
    const fields = [...panel.querySelectorAll('[data-ai-field]')];
    const tab = document.getElementById('post-tab-ai');
    const open = document.querySelector('[data-admin-ai-open]');
    const labels = {queued: 'В очереди', processing: 'Выполняется', ready: 'Готово', failed: 'Ошибка', outcome_unknown: 'Исход неизвестен'};
    const failureLabel = (item) => item.status === 'outcome_unknown' ? 'Исход неизвестен. Возможна повторная оплата при новом запуске.' : item.status !== 'failed' ? labels[item.status] : ({
        rate_limited: 'Превышен лимит сервиса. Повторите позже.',
        unavailable: 'Сервис временно недоступен. Повторите запрос.',
        invalid_response: 'Получен некорректный результат. Повторите запрос.',
        expired: 'Срок подготовки истёк. Доступные обложки можно использовать.',
        budget_exceeded: 'Исчерпан бюджет генерации.',
        provider_auth: 'Проверьте подключение провайдера.',
    })[item.error_code] || (item.retryable ? 'Ошибка подготовки. Можно запустить новую попытку.' : 'Ошибка подготовки. Проверьте параметры или подключение.');
    const pending = new Map();
    const history = new Map();
    let current = null;
    let displayed = null;
    let displayedAttempts = '';
    let busy = false;
    let background = false;
    let operationKind = '';
    let loaded = false;
    let matching = false;
    let bodyMatching = false;
    let hashSequence = 0;
    let timer;
    let interval = 2000;
    let coverRevision = 0;
    let appliedTitle = null;
    let previousCover = null;
    let selectingCover = false;
    const coverInput = field('coverUpload');
    const cancelCover = form.querySelector('[data-ai-cancel-cover]');
    const coverChanged = () => {
        coverRevision++;
        if (!selectingCover) {
            previousCover = null;
            cancelCover.hidden = true;
        }
    };
    coverInput.addEventListener('change', coverChanged);
    field('coverAlt').addEventListener('input', () => coverRevision++);
    field('removeCover')?.addEventListener('change', () => coverRevision++);

    const normalize = (text) => text;
    const hash = async (text) => {
        try {
            if (!window.crypto?.subtle) return null;
            return Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256', new TextEncoder().encode(text))), value => value.toString(16).padStart(2, '0')).join('');
        } catch {
            return null;
        }
    };
    const commandKey = () => {
        if (typeof crypto.randomUUID === 'function') return crypto.randomUUID();
        const bytes = crypto.getRandomValues(new Uint8Array(16));
        bytes[6] = (bytes[6] & 15) | 64;
        bytes[8] = (bytes[8] & 63) | 128;
        const hex = Array.from(bytes, value => value.toString(16).padStart(2, '0')).join('');
        return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-');
    };
    const taskUrl = (id) => `${base}/${encodeURIComponent(id)}`;
    const imageUrl = (id, attempt) => `${taskUrl(id)}/covers/${encodeURIComponent(attempt)}/image`;
    const setError = (message) => {
        error.textContent = message;
        error.hidden = !message;
    };
    const active = (state) => state === 'queued' || state === 'processing';
    const hasWork = () => current && (active(current.status) || current.generations.some(item => active(item.status)));
    const activeCover = () => current && [...current.generations].reverse().find(item => active(item.status));
    const canApply = () => current?.status === 'ready' && (!busy || background || operationKind === 'generate' || operationKind === 'cover-use');
    let hashAvailable = true;

    const feedback = (element, message, invalid = false) => {
        element.textContent = message;
        element.toggleAttribute('data-error', invalid);
        element.hidden = !message;
    };
    const clearApplied = (row) => {
        if (row.dataset.aiField === 'title') appliedTitle = null;
        row.querySelector('button').textContent = 'Применить';
        feedback(row.querySelector('[data-ai-field-feedback]'), '');
        feedback(allFeedback, '');
    };
    const syncCoverStatus = () => {
        const latest = current?.generations[current.generations.length - 1];
        const working = activeCover();
        const sending = busy && operationKind === 'generate';
        generate.textContent = sending ? 'Отправляем запрос…' : working
            ? (working.status === 'queued' ? 'Обложка в очереди…' : 'Генерация выполняется…')
            : latest ? 'Создать ещё вариант' : 'Сгенерировать обложку';
        coverRefresh.parentElement.hidden = !latest && !current?.pending_covers?.length && coverError.hidden;
        coverRefresh.disabled = busy;
        coverPrepare.parentElement.hidden = !current || bodyMatching || !hashAvailable;
        coverPrepare.disabled = busy || hasWork();
        coverView.hidden = !latest;
        if (sending) {
            coverStatus.textContent = 'Отправляем утверждённый сюжет в сервис. Дождитесь подтверждения.';
        } else if (busy && operationKind === 'cover-use') {
            coverStatus.textContent = 'Загружаем выбранную обложку в форму статьи…';
        } else if (working && !coverError.hidden) {
            coverStatus.textContent = 'Последний известный статус: ' + labels[working.status] + '. Обновите статус обложки.';
        } else if (working) {
            coverStatus.textContent = working.status === 'queued'
                ? 'Запрос принят. Обложка ожидает в очереди. Статус обновляется автоматически.'
                : 'Сервис создаёт обложку. Статус обновляется автоматически.';
        } else if (current?.pending_covers?.length) {
            coverStatus.textContent = 'Отправка запроса ещё не подтверждена. Обновите статус или повторите сохранённую команду.';
        } else if (!coverError.hidden) {
            coverStatus.textContent = 'Не удалось завершить действие с обложкой. Проверьте сообщение ниже.';
        } else if (!hashAvailable) {
            coverStatus.textContent = 'Браузер не смог проверить исходный текст. Для новой генерации откройте страницу в актуальном браузере через HTTPS.';
        } else if (current && !bodyMatching) {
            coverStatus.textContent = latest?.status === 'ready'
                ? 'Текст изменился. Готовый вариант можно выбрать после проверки. Для новой генерации подготовьте актуальный текст.'
                : 'Текст изменился. Подготовьте актуальный текст для новой генерации.';
        } else if (latest) {
            coverStatus.textContent = latest.status === 'ready'
                ? 'Обложка готова. Выберите вариант ниже, затем сохраните статью.'
                : `Последняя генерация · ${failureLabel(latest)}`;
        } else {
            coverStatus.textContent = 'Обложка ещё не заказана. Запуск возможен после проверки сюжета.';
        }
    };

    const updateButtons = () => {
        prepare.disabled = busy || hasWork();
        prepare.textContent = busy && operationKind === 'prepare' ? 'Отправляем текст…'
            : current && active(current.status) ? 'Подготовка выполняется…' : 'Подготовить статью с ИИ';
        refresh.disabled = busy;
        select.disabled = busy;
        // Applying suggestions only edits the open form. The save operation still
        // validates the current article version and all field constraints.
        const applicable = canApply();
        applyAll.disabled = !applicable;
        fields.forEach(row => row.querySelector('button').disabled = !applicable);
        generate.disabled = !applicable || !bodyMatching || busy || hasWork();
        attempts.querySelectorAll('button').forEach(control => control.disabled = busy);
        find('[data-ai-pending]').querySelectorAll('button').forEach(control => control.disabled = busy);
        const title = field('title').value;
        find('[data-ai-context-changed]').hidden = !current || ((current.snapshot_title === title || appliedTitle === title) && current.snapshot_rubric === rubric());
        stale.hidden = !current || matching;
        if (current && !matching) {
            stale.textContent = !hashAvailable
                ? 'Не удалось проверить исходный текст в этом браузере. Готовые предложения можно применить вручную.'
                : bodyMatching
                    ? 'Версия статьи изменилась после подготовки, но текст совпадает. Предложения и генерация по согласованному сюжету доступны.'
                    : 'Текст отличается от исходного. Готовые предложения можно применить вручную. Для новой генерации обложки подготовьте актуальный текст.';
        }
        syncCoverStatus();
    };

    const rubric = () => field('rubric').selectedOptions[0]?.value ? field('rubric').selectedOptions[0].textContent : '';
    const snapshot = () => ({body: body.value, version: field('version').value, title: field('title').value, rubric: rubric()});
    const checkBody = async () => {
        const sequence = ++hashSequence;
        matching = false;
        bodyMatching = false;
        updateButtons();
        const text = normalize(body.value);
        const expected = current?.body_hash;
        const digest = expected ? await hash(text) : null;
        if (sequence !== hashSequence) return false;
        hashAvailable = !expected || digest !== null;
        bodyMatching = !!expected && digest === expected && normalize(body.value) === text;
        matching = bodyMatching && Number(field('version').value) === current.article_version;
        updateButtons();
        return matching;
    };

    const request = async (url, data) => {
        let response;
        let payload;
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 35000);
        try {
            response = await fetch(url, {
                method: data ? 'POST' : 'GET',
                body: data ? new URLSearchParams({...data, _token: panel.dataset.token}) : undefined,
                credentials: 'same-origin',
                headers: {Accept: 'application/json'},
                redirect: 'error',
                signal: controller.signal,
            });
            payload = await response.json();
        } catch {
            throw new Error('Не удалось получить ответ от сервера сайта.');
        } finally {
            clearTimeout(timeout);
        }
        if (!response.ok) {
            const failure = new Error(payload.message || 'Не удалось получить результат.');
            failure.reason = payload.error;
            throw failure;
        }
        return payload;
    };

    // Сохраняются только идентификаторы операций, без текста статьи и сюжета.
    const storageKey = (name) => `vf-post-ai:${base}:${name}`;
    const readKey = (name) => {
        try { return sessionStorage.getItem(storageKey(name)); } catch { return null; }
    };
    const storeKey = (name, value) => {
        try {
            if (value === null) sessionStorage.removeItem(storageKey(name));
            else sessionStorage.setItem(storageKey(name), value);
        } catch { /* Сессия браузера может быть недоступна. */ }
    };
    const reconcile = (item) => {
        const ids = new Set([item.operation_id, ...item.generations.map(attempt => attempt.operation_id)].filter(Boolean));
        for (const [fingerprint, key] of pending) {
            if (ids.has(key)) {
                pending.delete(fingerprint);
                storeKey(fingerprint, null);
            }
        }
        try {
            const prefix = storageKey('');
            const keys = Object.keys(sessionStorage).filter(key => key.startsWith(prefix) && ids.has(sessionStorage.getItem(key)));
            keys.forEach(key => sessionStorage.removeItem(key));
        } catch { /* Сессия браузера может быть недоступна. */ }
    };
    const submit = async (url, data) => {
        const fingerprint = await hash(JSON.stringify([url, data.image_plot !== undefined ? {image_plot: data.image_plot} : data]));
        if (!fingerprint) throw new Error('Не удалось подготовить безопасную отправку. Откройте страницу через HTTPS в актуальном браузере.');
        const existingKey = pending.get(fingerprint) || readKey(fingerprint);
        const unresolved = pending.size > 0 || [...history.values()].some(item => !item.preparation_id) || current?.pending_covers?.length;
        if (!existingKey && unresolved && !confirm('Есть запрос с неподтверждённой отправкой. Новый запрос создаст ещё одну операцию. Продолжить?')) {
            throw new Error('Восстановите предыдущую операцию или создайте новую.');
        }
        const key = existingKey || commandKey();
        pending.set(fingerprint, key);
        storeKey(fingerprint, key);
        let response;
        try {
            response = await request(url, {...data, key});
        } catch (failure) {
            if (['expired', 'invalid_input', 'idempotency_conflict', 'stale'].includes(failure.reason)) {
                pending.delete(fingerprint);
                storeKey(fingerprint, null);
            }
            throw failure;
        }
        pending.delete(fingerprint);
        storeKey(fingerprint, null);
        return response;
    };

    const syncCurrentFields = () => fields.forEach(row => {
        row.querySelector('[data-ai-current]').textContent = field(row.dataset.aiField).value || '—';
    });

    const renderHistory = () => {
        select.replaceChildren();
        const values = [...history.values()].filter(item => item.preparation_id);
        values.forEach((item, index) => {
            const option = new Option(item.created_at ? new Date(item.created_at).toLocaleString('ru-RU') : `Подготовка ${index + 1}`, item.preparation_id);
            select.append(option);
        });
        find('[data-ai-history]').hidden = values.length === 0;
        if (current && values.some(item => item.preparation_id === current.preparation_id)) select.value = current.preparation_id;
    };

    const renderPending = () => {
        const container = find('[data-ai-pending]');
        container.replaceChildren();
        const keys = [...history.values()].filter(item => !item.preparation_id).map(item => item.operation_id);
        keys.push(...(current?.pending_covers || []));
        keys.forEach(key => {
            const row = find('[data-ai-pending-template]').content.cloneNode(true);
            row.querySelector('button').addEventListener('click', () => run(async () => {
                const receipt = await request(`${base}/retry/${encodeURIComponent(key)}`, {});
                reconcile({operation_id: key, generations: []});
                storeKey('selected', receipt.preparation_id);
                current = null;
                await loadHistory();
            }));
            container.append(row);
        });
    };

    const renderAttempts = () => {
        const items = current?.generations || [];
        const signature = JSON.stringify([current?.preparation_id, items]);
        if (signature === displayedAttempts) return;
        displayedAttempts = signature;
        attempts.replaceChildren();
        [...items.entries()].reverse().forEach(([index, item]) => {
            const card = find('[data-ai-attempt-template]').content.cloneNode(true);
            card.querySelector('section').dataset.aiAttemptId = item.generation_id;
            card.querySelector('[data-ai-attempt-status]').textContent = `Обложка ${index + 1} · ${failureLabel(item)}`;
            card.querySelector('[data-ai-attempt-plot]').textContent = item.image_plot;
            if (item.status === 'ready') {
                const url = imageUrl(current.preparation_id, item.generation_id);
                const image = card.querySelector('img');
                image.src = url;
                image.hidden = false;
                const use = card.querySelector('[data-ai-use-cover]');
                use.hidden = false;
                use.querySelector('button').addEventListener('click', () => run(async () => {
                    const snapshot = normalize(body.value);
                    const input = coverInput;
                    const revision = coverRevision;
                    const crop = field('coverCrop').value;
                    const sameBody = await hash(snapshot) === current.body_hash;
                    if ((!sameBody || Number(field('version').value) !== current.article_version) && !confirm('Статья изменилась после подготовки. Использовать выбранную обложку?')) return;
                    const controller = new AbortController();
                    const timeout = setTimeout(() => controller.abort(), 35000);
                    let blob;
                    try {
                        const response = await fetch(url, {credentials: 'same-origin', redirect: 'error', signal: controller.signal});
                        if (!response.ok || response.headers.get('content-type') !== 'image/png') throw new Error('Не удалось получить обложку.');
                        blob = await response.blob();
                    } catch {
                        throw new Error('Не удалось загрузить обложку. Попробуйте выбрать её ещё раз.');
                    } finally {
                        clearTimeout(timeout);
                    }
                    if (blob.size > 12000000 || normalize(body.value) !== snapshot || coverRevision !== revision || field('coverCrop').value !== crop) {
                        throw new Error('Форма изменилась во время загрузки. Выберите обложку ещё раз.');
                    }
                    if (!previousCover) {
                        previousCover = {files: [...input.files], alt: field('coverAlt').value, crop: field('coverCrop').value, remove: field('removeCover')?.checked};
                    }
                    const transfer = new DataTransfer();
                    transfer.items.add(new File([blob], 'ai-cover.png', {type: 'image/png'}));
                    selectingCover = true;
                    input.files = transfer.files;
                    input.dispatchEvent(new Event('change', {bubbles: true}));
                    selectingCover = false;
                    cancelCover.hidden = false;
                    if (field('removeCover')) field('removeCover').checked = false;
                    field('coverAlt').value = item.alt || '';
                    field('coverAlt').dispatchEvent(new Event('input', {bubbles: true}));
                    document.getElementById('post-tab-cover').click();
                    field('coverAlt').focus();
                }, false, 'cover-use'));
            }
            attempts.append(card);
        });
    };

    const display = async (item) => {
        if (current?.preparation_id !== item.preparation_id) feedback(coverError, '');
        current = item;
        reconcile(item);
        history.set(item.operation_id, {...history.get(item.operation_id), ...item});
        storeKey('selected', item.preparation_id);
        renderHistory();
        status.textContent = `Подготовка статьи · ${failureLabel(item)}`;
        result.hidden = item.status !== 'ready';
        if (item.status === 'ready' && displayed !== item.preparation_id) {
            displayed = item.preparation_id;
            fields.forEach(row => {
                row.querySelector('[data-ai-value]').value = item.result[row.dataset.key];
                clearApplied(row);
            });
            plot.value = item.result.image_plot;
        }
        syncCurrentFields();
        renderAttempts();
        renderPending();
        await checkBody();
    };

    const loadHistory = async () => {
        const response = await request(base);
        history.clear();
        response.items.forEach(item => history.set(item.operation_id, item));
        const digest = await hash(normalize(body.value));
        const available = response.items.filter(item => item.preparation_id);
        const selected = available.find(item => item.preparation_id === (current?.preparation_id || readKey('selected')))
            || available.find(item => item.body_hash === digest) || available[0];
        renderHistory();
        renderPending();
        if (selected) await display(await request(taskUrl(selected.preparation_id)));
        else {
            current = null;
            result.hidden = true;
            matching = false;
            bodyMatching = false;
            displayed = null;
            status.textContent = 'Отправьте текст статьи для подготовки предложений.';
            renderHistory();
            renderPending();
        }
        loaded = true;
    };
    const reload = async () => {
        if (current) await display(await request(taskUrl(current.preparation_id)));
        else await loadHistory();
    };

    const schedule = () => {
        clearTimeout(timer);
        if (hasWork()) {
            timer = setTimeout(() => run(reload, true), interval);
            interval = Math.min(interval * 2, 15000);
        }
    };
    const run = async (operation, polling = false, kind = '') => {
        if (busy) return;
        clearTimeout(timer);
        busy = true;
        background = polling;
        operationKind = kind;
        const coverOperation = kind.startsWith('cover') || kind === 'generate' || (polling && !!activeCover());
        if (coverOperation || kind === 'refresh') feedback(coverError, '');
        let success = false;
        try {
            updateButtons();
            setError('');
            await operation();
            success = true;
        } catch (failure) {
            const message = failure instanceof Error ? failure.message : 'Нет связи с сервисом.';
            setError(message);
            if (coverOperation || kind === 'refresh') {
                feedback(coverError, `${message} Обновите статус обложки, чтобы проверить результат.`, true);
            }
        } finally {
            busy = false;
            background = false;
            operationKind = '';
            updateButtons();
            if (success) {
                if (!polling) interval = 2000;
                schedule();
            }
        }
    };

    const apply = (rows, all = false) => {
        const message = all ? allFeedback : rows[0].querySelector('[data-ai-field-feedback]');
        if (!canApply()) {
            feedback(message, 'Дождитесь получения предложений и попробуйте ещё раз.', true);
            return;
        }
        for (const row of rows) {
            const target = field(row.dataset.aiField);
            const value = row.querySelector('[data-ai-value]').value.trim();
            if (!target || target.disabled || !value || (row.dataset.aiField === 'slug' && !/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(value))) {
                feedback(message, 'Проверьте значения предложений. Адрес должен содержать латиницу, цифры и дефисы.', true);
                return;
            }
        }
        rows.forEach(row => {
            const target = field(row.dataset.aiField);
            target.value = row.querySelector('[data-ai-value]').value.trim();
            if (row.dataset.aiField === 'title') appliedTitle = target.value;
            target.dispatchEvent(new Event('input', {bubbles: true}));
            target.dispatchEvent(new Event('change', {bubbles: true}));
            row.querySelector('button').textContent = 'Применено';
            const targetTab = ['metaTitle', 'metaDescription'].includes(row.dataset.aiField) ? 'SEO' : 'Основное';
            feedback(row.querySelector('[data-ai-field-feedback]'), `Значение перенесено во вкладку «${targetTab}». Нажмите «Сохранить».`);
        });
        syncCurrentFields();
        if (all) feedback(allFeedback, 'Все предложения перенесены в форму. Нажмите «Сохранить».');
    };

    cancelCover.querySelector('button').addEventListener('click', () => {
        if (!previousCover) return;
        const saved = previousCover;
        const transfer = new DataTransfer();
        saved.files.forEach(file => transfer.items.add(file));
        coverInput.files = transfer.files;
        coverInput.dispatchEvent(new CustomEvent('change', {bubbles: true, detail: {crop: saved.crop}}));
        field('coverAlt').value = saved.alt;
        field('coverAlt').dispatchEvent(new Event('input', {bubbles: true}));
        if (field('removeCover')) field('removeCover').checked = saved.remove;
    });

    prepare.addEventListener('click', () => run(async () => {
        const text = normalize(body.value);
        if (!text.trim() || [...text].length > 100000) throw new Error('Введите текст статьи до 100 000 символов.');
        if (current?.status === 'outcome_unknown' && !confirm('Исход предыдущего запроса неизвестен. Новый запуск может привести к повторной оплате. Продолжить?')) return;
        await display(await submit(base, snapshot()));
    }, false, 'prepare'));
    generate.addEventListener('click', () => run(async () => {
        const text = normalize(body.value);
        const description = plot.value.trim();
        if (await hash(text) !== current.body_hash || normalize(body.value) !== text) throw new Error('Текст изменился. Подготовьте статью заново.');
        if (!description || [...description].length > 2000) throw new Error('Описание сюжета должно содержать до 2000 символов.');
        if (current.generations.some(item => item.status === 'outcome_unknown') && !confirm('Исход предыдущей генерации неизвестен. Новый запуск может привести к повторной оплате. Продолжить?')) return;
        const attempt = await submit(`${taskUrl(current.preparation_id)}/covers`, {...snapshot(), image_plot: description});
        const list = current.generations.filter(item => item.generation_id !== attempt.generation_id);
        await display({...current, generations: [...list, attempt]});
    }, false, 'generate'));
    refresh.addEventListener('click', () => run(loadHistory, false, 'refresh'));
    coverRefresh.addEventListener('click', () => run(loadHistory, false, 'cover-refresh'));
    coverPrepare.addEventListener('click', () => prepare.click());
    select.addEventListener('change', () => run(async () => display(await request(taskUrl(select.value)))));
    fields.forEach(row => {
        row.querySelector('button').addEventListener('click', () => apply([row]));
        row.querySelector('[data-ai-value]').addEventListener('input', () => clearApplied(row));
    });
    applyAll.addEventListener('click', () => apply(fields, true));
    body.addEventListener('input', checkBody);
    fields.forEach(row => field(row.dataset.aiField).addEventListener('input', () => {
        if (field(row.dataset.aiField).value !== row.querySelector('[data-ai-value]').value.trim()) clearApplied(row);
        syncCurrentFields();
        updateButtons();
    }));
    field('rubric').addEventListener('change', updateButtons);
    // Keyboard selection of the existing tab also starts history loading.
    new MutationObserver(() => {
        if (tab.getAttribute('aria-selected') === 'true' && !loaded && !busy) run(loadHistory);
    }).observe(tab, {attributes: true, attributeFilter: ['aria-selected']});
    open.hidden = false;
    open.querySelector('button').addEventListener('click', () => {
        tab.click();
        prepare.focus();
    });
    panel.hidden = false;
    updateButtons();
})();
