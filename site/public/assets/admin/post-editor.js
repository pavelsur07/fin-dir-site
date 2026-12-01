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
