// Закрытие сообщений после действия. Без скрипта сообщение остаётся видимым, кнопка скрыта.
// После закрытия фокус переходит в основное содержимое, чтобы не потеряться.
(() => {
    document.querySelectorAll('[data-admin-flash]').forEach((flash) => {
        const button = flash.querySelector('[data-admin-flash-close]');
        if (!(button instanceof HTMLButtonElement)) {
            return;
        }
        button.hidden = false;
        button.addEventListener('click', () => {
            flash.remove();
            document.getElementById('main')?.focus();
        });
    });
})();
