// Панель «Картинка»: загрузка файла на сервер, выбор из картинок статьи, описание и подпись.
// Не знает о режиме редактора: вставляет и обновляет картинку через функции, полученные от него.
(() => {
    const MAX_SIZE = 12_000_000;
    const TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    const create = ({panel, insert, update, isUsed, leave}) => {
        const find = (selector) => panel.querySelector(selector);
        const url = panel.dataset.url;
        const token = panel.dataset.token;
        const source = find('[data-image-source]');
        const input = find('[data-image-file]');
        const gallery = find('[data-image-gallery]');
        const list = find('[data-image-list]');
        const alt = find('[data-image-alt]');
        const caption = find('[data-image-caption]');
        const submit = find('[data-image-submit]');
        const errorText = find('[data-image-error]');
        const statusText = find('[data-image-status]');

        let items = [];
        let file = null;
        let chosen = null;
        // Картинка из текста, у которой меняют описание.
        let editing = null;
        let busy = false;
        let failed = false;

        const show = (element, text) => {
            element.textContent = text;
            element.hidden = !text;
        };
        const fail = (text, field = null) => {
            show(statusText, '');
            show(errorText, text);
            field?.focus();
        };
        const showFile = () => show(statusText, file ? `Выбран файл: ${file.name}` : '');
        const request = async (address, data) => {
            let response;
            try {
                response = await fetch(address, {
                    method: data ? 'POST' : 'GET',
                    body: data,
                    headers: {Accept: 'application/json'},
                    credentials: 'same-origin',
                    redirect: 'error',
                    // Список нужен до запуска редактора: зависший запрос не должен его задерживать.
                    signal: data ? undefined : AbortSignal.timeout?.(5000),
                });
            } catch {
                throw new Error('Нет связи с сервером, или сеанс завершён. Проверьте вход в админку и повторите.');
            }
            const json = response.headers.get('Content-Type')?.includes('application/json') ? await response.json() : {};
            if (!response.ok) throw new Error(json.message || 'Операция не выполнена. Обновите страницу и повторите.');
            return json;
        };
        const form = (values = {}) => {
            const data = new FormData();
            data.append('_token', token);
            Object.entries(values).forEach(([name, value]) => data.append(name, value));
            return data;
        };

        const render = () => {
            gallery.hidden = items.length === 0;
            find('[data-image-count]').textContent = String(items.length);
            list.replaceChildren(...items.map((item, index) => {
                const node = find('[data-image-item]').content.firstElementChild.cloneNode(true);
                const label = `Картинка ${index + 1}, ${item.width} × ${item.height}`;
                const choose = node.querySelector('[data-image-choose]');
                const image = choose.querySelector('img');
                image.src = item.thumbnail;
                image.alt = label;
                choose.setAttribute('aria-pressed', String(item === chosen));
                choose.addEventListener('click', () => {
                    chosen = item;
                    file = null;
                    input.value = '';
                    show(errorText, '');
                    render();
                    alt.focus();
                });
                const remove = node.querySelector('[data-image-delete]');
                remove.setAttribute('aria-label', `Удалить: ${label}`);
                remove.disabled = busy;
                remove.addEventListener('click', () => removeItem(item));
                return node;
            }));
        };
        const setBusy = (value) => {
            busy = value;
            submit.disabled = value || !url;
            render();
        };
        const take = (value) => {
            file = null;
            if (!value) return;
            if (!TYPES.includes(value.type)) {
                fail('Нужен файл JPEG, PNG или WebP.', input);
            } else if (value.size > MAX_SIZE) {
                fail('Файл больше 12 МБ.', input);
            } else {
                file = value;
                chosen = null;
                show(errorText, '');
                showFile();
                render();
            }
        };
        const removeItem = async (item) => {
            if (busy) return;
            if (isUsed(item.reference)) {
                fail('Картинка есть в тексте. Сначала уберите её оттуда.');
                return;
            }
            if (!window.confirm('Удалить картинку? Вернуть её будет нельзя.')) return;
            show(errorText, '');
            show(statusText, 'Удаляем…');
            setBusy(true);
            let error = null;
            try {
                await request(`${url}/${item.id}/delete`, form());
                items = items.filter((other) => other !== item);
                if (chosen === item) chosen = null;
            } catch (reason) {
                error = reason;
            }
            setBusy(false);
            if (panel.hidden || editing) return;
            // Нажатая кнопка перерисована вместе со списком: фокус возвращаем рядом.
            const next = gallery.hidden ? input : gallery.querySelector('summary');
            if (error) {
                fail(error.message, next);
            } else {
                show(statusText, 'Картинка удалена.');
                next.focus();
            }
        };
        // Незавершённая загрузка после закрытия ничего не вставит: файл уже не выбран.
        const close = () => {
            file = null;
            panel.hidden = true;
        };
        const fields = () => ({alt: alt.value.trim(), title: caption.value.trim()});
        // Панель закрываем только после успеха, иначе введённое описание пропало бы молча.
        const finish = (action, text) => {
            panel.hidden = true;
            if (action()) {
                close();
                return;
            }
            panel.hidden = false;
            fail(text, alt);
        };
        const checkAlt = () => {
            if (fields().alt) return true;
            fail('Опишите, что изображено: текст прочитает программа экранного доступа и поиск.', alt);
            return false;
        };
        const apply = async () => {
            if (busy) return;
            if (!editing && !file && !chosen) {
                fail('Выберите файл или картинку статьи.', input);
                return;
            }
            if (!checkAlt()) return;
            show(errorText, '');
            if (editing) {
                const original = editing;
                finish(() => update({original, ...fields()}), 'Этой картинки больше нет в тексте. Закройте панель и выделите картинку заново.');
                return;
            }
            if (file) {
                const sent = file;
                let item = null;
                let error = null;
                show(statusText, 'Загружаем картинку…');
                setBusy(true);
                try {
                    item = await request(url, form({image: sent}));
                    items = [item, ...items];
                } catch (reason) {
                    error = reason;
                }
                setBusy(false);
                // Пока файл загружался, панель закрыли или выбрали другую картинку: её не трогаем.
                if (file !== sent) {
                    showFile();
                    return;
                }
                if (error) {
                    fail(error.message, submit);
                    return;
                }
                // Файл уже на сервере: повтор после ошибки вставки не загрузит его снова.
                file = null;
                chosen = item;
                show(statusText, '');
                render();
                if (!checkAlt()) return;
            }
            const {reference} = chosen;
            finish(() => insert({src: reference, ...fields()}), 'Сюда картинку вставить нельзя. Поставьте курсор вне таблицы и повторите.');
        };

        ['input', 'change'].forEach((type) => panel.addEventListener(type, (event) => event.stopPropagation()));
        input.addEventListener('change', () => take(input.files?.[0] ?? null));
        submit.addEventListener('click', apply);
        find('[data-image-cancel]').addEventListener('click', () => {
            close();
            leave();
        });
        panel.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                close();
                leave();
            } else if (event.key === 'Enter' && (event.target === alt || event.target === caption)) {
                event.preventDefault();
                apply();
            }
        });

        return {
            close,
            load: async () => {
                if (!url) return;
                try {
                    const loaded = (await request(url)).items;
                    // Загруженное, пока шёл запрос, остаётся в списке.
                    items = [...items.filter((item) => !loaded.some((other) => other.id === item.id)), ...loaded];
                    failed = false;
                } catch (error) {
                    console.error(error);
                    failed = true;
                }
                render();
            },
            failed: () => failed,
            url: (reference) => items.find((item) => item.reference === reference)?.url ?? null,
            open: ({file: initial, selected}) => {
                editing = selected;
                file = null;
                chosen = null;
                input.value = '';
                alt.value = selected?.alt ?? '';
                caption.value = selected?.title ?? '';
                source.hidden = !!editing;
                find('[data-image-consent]').hidden = !!editing;
                submit.textContent = editing ? 'Сохранить описание' : 'Вставить';
                submit.disabled = busy || !url;
                show(errorText, url ? '' : 'Сначала сохраните черновик: картинка принадлежит статье.');
                show(statusText, '');
                panel.hidden = false;
                render();
                if (url && !editing) take(initial);
                (editing || file ? alt : input).focus();
                panel.scrollIntoView({block: 'nearest'});
            },
        };
    };

    window.AdminPostImages = {create};
})();
