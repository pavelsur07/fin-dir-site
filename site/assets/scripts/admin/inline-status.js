// Смена статуса в строке списка обращений. Без скрипта кнопка «Применить» видна всегда.
// Со скриптом кнопка появляется, только когда выбран статус, отличный от текущего:
// стрелки клавиатуры и колесо мыши по select не отправляют форму случайно.
(() => {
    document.querySelectorAll('form[data-admin-inline-status]').forEach((form) => {
        const select = form.querySelector('select[name="status"]');
        const submit = form.querySelector('[data-admin-inline-status-submit]');
        if (!(select instanceof HTMLSelectElement) || !(submit instanceof HTMLButtonElement)) {
            return;
        }
        const initial = select.value;
        const sync = () => {
            submit.hidden = select.value === initial;
        };
        select.addEventListener('change', sync);
        sync();
    });
})();
